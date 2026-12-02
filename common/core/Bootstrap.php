<?php

namespace DevCarl\Common\Core;

use DevCarl\Common\Utils\AuthUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Models\LangManager;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Services\Ownership;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Core\Extensions\CronFallback;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Services\WidgetCatalog;

class Bootstrap
{
    protected $pms_db;
    protected $langManager;
    protected $extensions;

    private $currencies = [];

    public $languages = [];
    public $env_variables = [];
    public $default_env_variables = [];

    public $config_file;

    /**
     * Bootstrap constructor. Initializes global settings and config paths.
     */
    function __construct()
    {
        $this->initializeGlobals();
        $this->config_file = SYSBASE . 'config/config.php';
        $this->pms_db = false;
    }

    /**
     * Initialize the application, start session, and handle database connection.
     */
    public function init()
    {
        $this->registerErrorHandlers();

        $vendorAutoloader = __DIR__ . '/../../vendor/autoload.php';
        if (is_file($vendorAutoloader)) {
            require_once $vendorAutoloader;
        }

        if (is_file($this->config_file)) {
            require_once $this->config_file;
            UrlUtils::enforceCanonicalOrigin();
        }

        $this->startSession();
        $this->sendSecurityHeaders();

        if (is_file($this->config_file)) {
            $this->connectDatabase();
        }

        // Resolve module and parameters from REQUEST_URI if not populated in $_GET (e.g. Nginx, IIS without query rewrite)
        if (!isset($_GET['module'])) {
            $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
            if (preg_match('~/(?:setup)/?$~i', $requestPath)) {
                if (!ADMIN) {
                    header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=setup');
                    exit;
                }
                $_GET['module'] = 'setup';
            } elseif (preg_match('~/(module=[^/?#]+)~', $requestPath, $matches)) {
                parse_str($matches[1], $parsedParams);
                foreach ($parsedParams as $k => $v) {
                    if (!isset($_GET[$k])) {
                        $_GET[$k] = $v;
                    }
                }
            }
        }

        // If not in setup mode
        if (!isset($_GET['module']) || $_GET['module'] != 'setup') {
            // If not installed
            if (!$this->checkSetup()) {
                
                // HTTP request
                if (!UrlUtils::isXhr()) {
                    header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=setup');
                    exit;
                } else {
                    exit;
                }
            } else {
                // Installed but failed database connection
                if ($this->pms_db === false) {
                    http_response_code(503);
                    exit('Unable to connect to the database. Please contact the webmaster or try again later.');
                }
            }
        }
        
        RateLimiter::useDatabase($this->pms_db);

        $this->langManager = new LangManager($this->pms_db);
        $this->default_env_variables = $this->langManager->default_env_variables;
        $this->env_variables = $this->langManager->env_variables;
        $this->languages = $this->langManager->languages;

        $this->extensions = new ExtensionManager($this->pms_db);
        if ($this->pms_db !== false) {
            $this->extensions->boot();
            AuthHandler::useExtensionRoles($this->extensions->getRegistry()->getAdminRoles());
            WidgetCatalog::useExtensionTypes($this->extensions->getRegistry()->getWidgetTypes());
            Ownership::useRelations($this->extensions->getRegistry()->getOwnerships());
            // Scheduled tasks late because the server has no cron run after the response.
            CronFallback::afterResponse($this->pms_db, $this->extensions->getRegistry());
        }

        if (!ADMIN) $this->createAssetsLinks();
    }

    /**
     * Initialize global constants and paths.
     */
    private function initializeGlobals()
    {
        if (!defined('SYSBASE')) define('SYSBASE', str_replace('\\', '/', realpath(dirname(__FILE__).'/../../').'/'));

        // Set by the .htaccess files (REDIRECT_BASE after one of their rewrites); guessed otherwise (nginx, IIS).
        $base = $_SERVER['BASE'] ?? getenv('BASE');
        if ($base === false || $base === '' || $base === null) {
            $base = $_SERVER['REDIRECT_BASE'] ?? getenv('REDIRECT_BASE');
        }
        if ($base === false || $base === '' || $base === null) {
            $decodedUri = rawurldecode((string) ($_SERVER['REQUEST_URI'] ?? '/'));
            $request_uri = explode('/', trim($decodedUri, '/'));
            $firstSegment = $request_uri[0] ?? '';
            $pos = $firstSegment !== '' ? strrpos(SYSBASE, '/'.$firstSegment.'/') : false;
            $base = ($pos !== false) ? substr(SYSBASE, $pos) : '/';
        }
        $base = preg_replace('/[\x00-\x1F\x7F]/', '', str_replace('\\', '/', (string) $base));
        $base = '/' . trim($base, '/');
        $base = $base === '/' ? '/' : $base . '/';
        define('DOCBASE', $base);

        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        $trustedProxies = defined('PMS_TRUSTED_PROXIES')
            ? array_filter(array_map('trim', explode(',', (string) PMS_TRUSTED_PROXIES)))
            : [];
        $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (
            defined('PMS_TRUST_PROXY_HEADERS')
            && PMS_TRUST_PROXY_HEADERS
            && $remoteAddress !== ''
            && in_array($remoteAddress, $trustedProxies, true)
        ) {
            $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
            if (in_array($forwardedProto, ['http', 'https'], true)) {
                $isHttps = $forwardedProto === 'https';
            }
        }
        define('HTTP', $isHttps ? 'https' : 'http');
    }

    /**
     * Start the session with a hashed session name.
     */
    private function startSession()
    {
        $secure = HTTP === 'https';
        $partitioned = self::partitionedCookies();
        // A partitioned cookie has a name of its own: a cookie of the same name that is not
        // partitioned, left by an earlier visit, would be sent with it, first, at each request.
        $session_name = hash('sha256', realpath(dirname(__FILE__))) . ($partitioned ? '_psession' : '_session');
        session_name($session_name);

        if (!AuthUtils::isSessionStarted()) {
            $cookiePath = defined('DOCBASE') && DOCBASE !== '' ? DOCBASE : '/';

            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_strict_mode', '1');
            ini_set('session.cookie_httponly', '1');
            $cookieParams = ['lifetime' => 0] + self::cookieParams($cookiePath, $secure, $partitioned);
            ini_set('session.cookie_samesite', $cookieParams['samesite']);

            session_set_cookie_params($cookieParams);
            session_start();
        }

        foreach (['success', 'notice', 'error'] as $alertType) {
            if (!isset($_SESSION['msg_' . $alertType]) || !is_array($_SESSION['msg_' . $alertType])) {
                $_SESSION['msg_' . $alertType] = array();
            } else {
                $_SESSION['msg_' . $alertType] = array_unique($_SESSION['msg_' . $alertType]);
            }
        }
    }

    /**
     * Last-resort handlers: log the failure and answer with a generic 500
     * instead of a blank page or a message exposing server paths. Details
     * are displayed only when PMS_DEBUG is enabled in config/config.php.
     */
    private function registerErrorHandlers()
    {
        if (!defined('PMS_DEBUG') || !PMS_DEBUG) {
            ini_set('display_errors', '0');
        }
        ini_set('log_errors', '1');

        set_exception_handler(static function (\Throwable $exception) {
            error_log(sprintf(
                'Uncaught %s: %s in %s:%d',
                get_class($exception),
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine()
            ));
            self::renderServerError($exception->getMessage());
        });

        register_shutdown_function(static function () {
            $error = error_get_last();
            if (
                is_array($error)
                && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)
            ) {
                // PHP has already logged the fatal error.
                self::renderServerError((string) $error['message']);
            }
        });
    }

    /**
     * Replace any partial output with a generic error response.
     */
    public static function renderServerError($detail = '')
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $isXhr = UrlUtils::isXhr();
        if (!headers_sent()) {
            http_response_code(500);
            header('Cache-Control: no-store');
            header('Content-Type: ' . ($isXhr ? 'application/json' : 'text/html') . '; charset=UTF-8');
        }

        if ($isXhr) {
            echo json_encode(['error' => 'Internal server error']);
            return;
        }

        $debug = defined('PMS_DEBUG') && PMS_DEBUG
            ? '<pre>' . htmlspecialchars((string) $detail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>'
            : '';
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="robots" content="noindex">'
            . '<title>Server error</title><h1>Server error</h1>'
            . '<p>The page could not be displayed. Please try again later.</p>' . $debug . '</html>';
    }

    /**
     * The attributes of the cookies of the site: sent over HTTPS only when the
     * site is, never read by scripts, and SameSite=Lax. A site shown in the
     * frame of another one (the live preview of a marketplace,
     * PMS_FRAME_ANCESTORS) marks them SameSite=None, so that the browser sends
     * them to the frame, and Partitioned (CHIPS), kept apart for the site
     * around it: Safari and the private windows refuse any other cookie there,
     * and the choice of a room or a sign-in was lost from one page to the next.
     * PHP before 8.5 has no option for it, and writes the value of SameSite as
     * it is given.
     *
     * @return array{path:string,secure:bool,httponly:bool,samesite:string,partitioned?:bool}
     */
    public static function cookieParams(string $path, bool $secure, bool $partitioned, int $phpVersion = PHP_VERSION_ID): array
    {
        $params = ['path' => $path, 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'];
        if ($secure && $partitioned) {
            if ($phpVersion >= 80500) {
                $params['samesite'] = 'None';
                $params['partitioned'] = true;
            } else {
                $params['samesite'] = 'None; Partitioned';
            }
        }

        return $params;
    }

    /**
     * The options of setcookie() for a cookie of the site, kept until $expires.
     *
     * @return array{expires:int,path:string,secure:bool,httponly:bool,samesite:string,partitioned?:bool}
     */
    public static function siteCookie(int $expires): array
    {
        $path = defined('DOCBASE') && DOCBASE !== '' ? DOCBASE : '/';

        return ['expires' => $expires] + self::cookieParams($path, defined('HTTP') && HTTP === 'https', self::partitionedCookies());
    }

    /**
     * Whether the cookies of the site are partitioned: over HTTPS, when another
     * site may show this one in a frame (PMS_FRAME_ANCESTORS).
     */
    public static function partitionedCookies(): bool
    {
        return defined('HTTP') && HTTP === 'https'
            && UrlUtils::frameAncestors(defined('PMS_FRAME_ANCESTORS') ? PMS_FRAME_ANCESTORS : '') !== [];
    }

    /**
     * The sites allowed to show this one in a frame (PMS_FRAME_ANCESTORS), none by default.
     *
     * @return string[]
     */
    private function frameAncestors(): array
    {
        return UrlUtils::frameAncestors(defined('PMS_FRAME_ANCESTORS') ? PMS_FRAME_ANCESTORS : '');
    }

    /**
     * Send headers that are safe for both the public site and the administration.
     */
    private function sendSecurityHeaders()
    {
        if (headers_sent()) {
            return;
        }

        header('X-Content-Type-Options: nosniff');
        // Framing by another site stays refused, unless config.php names it in
        // PMS_FRAME_ANCESTORS (the live preview of a demo on a marketplace).
        $ancestors = $this->frameAncestors();
        if ($ancestors === []) {
            header('X-Frame-Options: SAMEORIGIN');
        }
        // Script sources are not restricted: the analytics field accepts any
        // third-party snippet. These directives block <base> hijacking, form
        // exfiltration, plugins and framing without affecting such snippets.
        header("Content-Security-Policy: base-uri 'self'; form-action 'self'; frame-ancestors " . implode(' ', array_merge(["'self'"], $ancestors)) . "; object-src 'none'");
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
        header('X-Permitted-Cross-Domain-Policies: none');
        header('Cache-Control: private, no-cache, max-age=0, must-revalidate');
        header('Pragma: no-cache');
        if (HTTP === 'https') {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    /**
     * Connect to the database.
     */
    private function connectDatabase()
    {
        $db = new Database(PMS_DB_HOST, PMS_DB_NAME, PMS_DB_PORT, PMS_DB_USER, PMS_DB_PASS);
        $this->pms_db = $db->isConnected ? $db : false;
    }

    /**
     * Check if the system setup is complete.
     *
     * @return bool True if setup is complete, false otherwise.
     */
    protected function checkSetup()
    {
        if (($this->pms_db !== false && !DbUtils::dbTablePrefixExists($this->pms_db, 'pm_')) || !is_file(SYSBASE . 'config/config.php')) {
            return false;
        }
        return true;
    }

    /**
     * Get the database connection instance.
     *
     * @return mixed Database connection or false if not connected.
     */
    public function getDb()
    {
        return $this->pms_db;
    }

    /**
     * Extensions loaded for this request.
     */
    public function getExtensions()
    {
        return $this->extensions;
    }

    /**
     * Reuse the language catalogue loaded during bootstrap.
     */
    public function getLangManager()
    {
        return $this->langManager;
    }

    /**
     * Return the validated currency catalogue loaded with the locale constants.
     */
    public function getCurrencies()
    {
        return array_values($this->currencies);
    }

    /**
     * Create symbolic links for assets from the template directory to the public directory.
     */
    private function createAssetsLinks()
    {
        $template = defined('PMS_TEMPLATE') && preg_match('/^[a-z0-9_-]+$/i', PMS_TEMPLATE)
            ? PMS_TEMPLATE
            : 'default';
        $templatesRoot = realpath(__DIR__ . '/../../templates');
        $defaultSourcePath = realpath(__DIR__ . '/../../templates/default/assets');

        if (
            $templatesRoot === false
            || $defaultSourcePath === false
            || strpos($defaultSourcePath, $templatesRoot . DIRECTORY_SEPARATOR) !== 0
            || !is_dir($defaultSourcePath)
        ) {
            return;
        }

        $sourcePath = realpath(__DIR__ . '/../../templates/' . $template . '/assets');
        if (
            $sourcePath === false
            || strpos($sourcePath, $templatesRoot . DIRECTORY_SEPARATOR) !== 0
            || !is_dir($sourcePath)
        ) {
            $sourcePath = $defaultSourcePath;
        }

        $this->ensureAssetsLink($sourcePath, __DIR__ . '/../../public/assets', 'active');
        $this->ensureAssetsLink(
            $defaultSourcePath,
            __DIR__ . '/../../public/assets-default',
            'fallback'
        );
    }

    private function ensureAssetsLink($sourcePath, $destPath, $label)
    {
        if (is_link($destPath)) {
            if (realpath($destPath) === $sourcePath) {
                return;
            }
            if (!@unlink($destPath)) {
                error_log('Unable to replace the public ' . $label . ' template assets symlink.');
                return;
            }
        } elseif (file_exists($destPath)) {
            error_log('The public ' . $label . ' template assets path is not a symbolic link.');
            return;
        }

        if (!@symlink($sourcePath, $destPath)) {
            error_log('Unable to create the public ' . $label . ' template assets symlink.');
        }
    }

    /**
     * Define locale-related constants for the application, such as language, currency, and timezone.
     */
    public function defineLocaleConstants()
    {
        // Currency settings
        $this->currencies = [];
        if ($this->pms_db !== false) {
            $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'currency', 'pm_currency');
            $result_currency = $this->pms_db->query(
                'SELECT id, code, sign, `main`, `rank` FROM pm_currency'
                . ($trashExclusion !== '' ? ' WHERE ' . $trashExclusion : '')
                . ' ORDER BY `rank`, id'
            );
            if ($result_currency !== false) {
                foreach ($result_currency as $row) {
                    $code = strtoupper(trim((string) ($row['code'] ?? '')));
                    $sign = trim((string) ($row['sign'] ?? ''));
                    if (!preg_match('/^[A-Z]{3,5}$/', $code) || $sign === '' || mb_strlen($sign) > 8) {
                        continue;
                    }

                    $currency = [
                        'id' => (int) ($row['id'] ?? 0),
                        'code' => $code,
                        'sign' => $sign,
                        'main' => (int) ($row['main'] ?? 0) === 1 ? 1 : 0,
                        'rank' => (int) ($row['rank'] ?? 0)
                    ];
                    if ($currency['id'] <= 0) {
                        continue;
                    }

                    if ($currency['main'] === 1) {
                        $this->default_env_variables['currency_code'] = $code;
                        $this->default_env_variables['currency_sign'] = $sign;
                    }
                    $this->currencies[$code] = $currency;
                }
            }
        }

        $selectedCode = is_string($_SESSION['currency']['code'] ?? null)
            ? strtoupper(trim($_SESSION['currency']['code']))
            : '';
        if (!isset($this->currencies[$selectedCode])) {
            $selectedCode = (string) $this->default_env_variables['currency_code'];
            unset($_SESSION['currency']);
        }
        $selectedCurrency = $this->currencies[$selectedCode] ?? [
            'code' => (string) $this->default_env_variables['currency_code'],
            'sign' => (string) $this->default_env_variables['currency_sign']
        ];

        // Never trust a client-side/session-provided sign or conversion multiplier.
        $this->env_variables['currency_code'] = $selectedCurrency['code'];
        $this->env_variables['currency_sign'] = $selectedCurrency['sign'];
        $this->env_variables['currency_rate'] = 1;

        define('PMS_DEFAULT_LANG', $this->default_env_variables['lang_id']);
        define('PMS_LANG_ID', $this->env_variables['lang_id']);
        define('PMS_LANG_TAG', $this->env_variables['lang_tag']);
        define('PMS_LOCALE', $this->env_variables['locale']);
        define('PMS_DEFAULT_CURRENCY_CODE', $this->default_env_variables['currency_code']);
        define('PMS_DEFAULT_CURRENCY_SIGN', $this->default_env_variables['currency_sign']);
        define('PMS_DEFAULT_CURRENCY_RATE', $this->default_env_variables['currency_rate']);
        define('PMS_CURRENCY_CODE', $this->env_variables['currency_code']);
        define('PMS_CURRENCY_SIGN', $this->env_variables['currency_sign']);
        define('PMS_CURRENCY_RATE', $this->env_variables['currency_rate']);
        define('PMS_RTL_DIR', $this->env_variables['rtl_dir']);

        // Timezone and locale
        if (defined('PMS_TIME_ZONE')) {
            date_default_timezone_set(PMS_TIME_ZONE);
            if (setlocale(LC_ALL, PMS_LOCALE . '.UTF-8', PMS_LOCALE) === false) {
                setlocale(LC_ALL, 'en_GB.UTF-8', 'en_GB');
            }
        }
    }
}
