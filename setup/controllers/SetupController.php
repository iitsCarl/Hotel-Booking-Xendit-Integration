<?php

namespace DevCarl\Setup\Controllers;

use DevCarl\Common\Services\Csrf;
use DevCarl\Admin\Controllers\Controller;
use DevCarl\Common\Core\Extensions\BundledExtensions;
use DevCarl\Common\Core\Database;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\UrlUtils;

class SetupController extends Controller
{
    private $field_notice = [];
    private $config_tmp = [];
    private $db_success = false;
    private $installed = false;

    /**
     * Paths of the temporary installation files.
     * The directory "/setup/" and its content can be
     * removed or moved or renamed after the successful installation
     */
    private $db_sql_file = __DIR__ . "/../../setup/db.sql";
    private $tmp_config_file = __DIR__ . "/../../setup/config-tmp.php";
    private $tmp_robots_file = __DIR__ . "/../../setup/robots.txt";

    // Paths of the required configuration files.
    private $config_file = __DIR__ . "/../../config/config.php";
    private $robots_file = __DIR__ . "/../../public/robots.txt";
    private $user_data;

    /**
     * Constructor to initialize the database connection.
     *
     * @param Database $db The database connection instance.
     */
    public function __construct($db)
    {
        parent::__construct($db);
        $this->pms_db = $db;
    }

    /**
     * Entry point of the setup process. 
     * Loads default values, checks if the system is already installed, 
     * and handles the installation form submission.
     */
    public function index()
    {
        // Default values
        $this->config_tmp = [
            'pms_site_title' => "",
            'pms_canonical_url' => $this->installationOrigin(),
            'pms_db_name' => "",
            'pms_db_host' => "localhost",
            'pms_db_port' => "3306",
            'pms_db_user' => "",
            'pms_db_pass' => "",
            'pms_email' => ""
        ];
        $this->user_data = [
            'login' => "",
            'password' => ""
        ];

        if ($this->pms_db !== false && DbUtils::dbTablePrefixExists($this->pms_db, "pm_")) {
            $this->installed = true;
            $_SESSION['msg_notice'][] = "It seems that DevCarl CMS is already installed.<br>Remove your former tables from your database to make a fresh install.";
        }
        if ($this->pms_db === false && file_exists($this->config_file)) {
            $_SESSION['msg_notice'][] = "It seems that a configuration file exists, but DevCarl CMS is unable to connect to the database using settings in the file config/config.php. You can retry to make an installation here.";
        }

        // Handle installation form
        if (isset($_POST['install']) && !$this->installed) {
            $this->install();
        }

        $displayConfig = $this->config_tmp;
        $displayConfig['pms_db_pass'] = '';
        $displayUser = $this->user_data;
        $displayUser['password'] = '';
        $this->viewData = array_merge($this->viewData, [
            'installed' => $this->installed,
            'field_notice' => $this->field_notice,
            'config_tmp' => $displayConfig,
            'user_data' => $displayUser,
            'csrf_token' => Csrf::generateToken()
        ]);

        $this->assets['assets_css'][] = DOCBASE . 'common/js/plugins/validate-password/css/jquery.validate-password.css';
        $this->assets['assets_js'][] = DOCBASE . 'common/js/plugins/validate-password/js/jquery.validate-password.min.js';

        $this->render('setup', 'system', $this->viewData);
    }

    /**
     * Processes the installation by validating form input, 
     * setting up the database connection, and finalizing the installation.
     */
    private function install()
    {
        if (!Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = 'Invalid security token. Please reload the page and try again.';
            return;
        }

        $post = static function ($key, $maxLength = 16384, $trim = true) {
            $value = $_POST[$key] ?? '';
            if (!is_scalar($value)) {
                return '';
            }
            $value = (string) $value;
            if ($trim) {
                $value = trim($value);
            }
            return mb_substr($value, 0, $maxLength, 'UTF-8');
        };

        // Get setup post data from the form
        $this->config_tmp = array_merge($this->config_tmp, [
            'pms_site_title' => $post('site_title', 151),
            'pms_canonical_url' => $post('canonical_url', 2048),
            'pms_db_name' => $post('db_name', 65),
            'pms_db_host' => $post('db_host', 254),
            'pms_db_port' => $post('db_port', 6),
            'pms_db_user' => $post('db_user', 101),
            'pms_db_pass' => $post('db_pass', 16384, false),
            'pms_email' => $post('email', 255)
        ]);

        $this->user_data = array_merge($this->user_data, [
            'login' => $post('user', 51),
            'password' => $post('password', 1025, false)
        ]);
        $passwordConfirmation = $post('password2', 1025, false);

        // Validation of the fields of the form
        if ($this->config_tmp['pms_db_name'] == "") $this->field_notice['db_name'] = "Required field";
        if ($this->config_tmp['pms_db_host'] == "") $this->field_notice['db_host'] = "Required field";
        if ($this->config_tmp['pms_db_port'] == "") $this->field_notice['db_port'] = "Required field";
        if ($this->config_tmp['pms_db_user'] == "") $this->field_notice['db_user'] = "Required field";
        if ($this->config_tmp['pms_db_pass'] == "") $this->field_notice['db_pass'] = "Required field";
        $canonicalOrigin = UrlUtils::normalizeOrigin($this->config_tmp['pms_canonical_url']);
        if ($this->config_tmp['pms_canonical_url'] === '') {
            $this->field_notice['canonical_url'] = 'Required field';
        } elseif ($canonicalOrigin === '' || !UrlUtils::isSecureOrigin($canonicalOrigin)) {
            $this->field_notice['canonical_url'] = 'Enter an absolute site URL without a path, for example https://www.example.com';
        } else {
            $this->config_tmp['pms_canonical_url'] = $canonicalOrigin;
        }
        
        if ($this->user_data['login'] == "") $this->field_notice['user'] = "Required field";
        if ($this->user_data['password'] == "") $this->field_notice['password'] = "Required field";
        elseif ($this->user_data['password'] !== $passwordConfirmation) $this->field_notice['password'] = "The passwords don't match";
        elseif (mb_strlen($this->user_data['password'], "UTF-8") < 12) $this->field_notice['password'] = "The password must contain at least 12 characters";
        if ($this->config_tmp['pms_email'] == "" || !filter_var($this->config_tmp['pms_email'], FILTER_VALIDATE_EMAIL)) $this->field_notice['email'] = "Invalid email address";

        if ($this->config_tmp['pms_db_name'] !== '' && !Database::isValidName($this->config_tmp['pms_db_name'])) $this->field_notice['db_name'] = 'Use up to 64 letters, numbers, underscores (_) or hyphens (-)';
        if (
            !filter_var($this->config_tmp['pms_db_host'], FILTER_VALIDATE_IP)
            && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $this->config_tmp['pms_db_host'])
        ) $this->field_notice['db_host'] = 'Invalid database host';
        if (!ctype_digit($this->config_tmp['pms_db_port']) || (int) $this->config_tmp['pms_db_port'] < 1 || (int) $this->config_tmp['pms_db_port'] > 65535) $this->field_notice['db_port'] = 'Invalid database port';
        if (mb_strlen($this->config_tmp['pms_site_title'], 'UTF-8') > 150) $this->field_notice['site_title'] = 'The site title is too long';
        if (!preg_match('/^[a-z0-9_.@-]{3,50}$/i', $this->user_data['login'])) $this->field_notice['user'] = 'Use 3 to 50 letters, numbers or . _ @ -';

        if (count($this->field_notice) == 0) {
            if (!$this->installationFilesAreWritable()) {
                $_SESSION['msg_error'][] = 'The installation cannot write its configuration files. Make the config and public directories writable, then retry.';
                return;
            }

            try {
                $this->pms_db = new Database($this->config_tmp['pms_db_host'], $this->config_tmp['pms_db_name'], $this->config_tmp['pms_db_port'], $this->config_tmp['pms_db_user'], $this->config_tmp['pms_db_pass']);
                if($this->pms_db->isConnected)
                    $this->pms_db->exec("SET NAMES 'utf8mb4'");
            } catch (\PDOException $e) {
                error_log('Setup database connection failed: ' . $e->getMessage());
                $_SESSION['msg_error'][] = 'Unable to connect to the database. Please check the database connection parameters.';
            }

            if ($this->pms_db->isConnected) {
                if (!DbUtils::dbTablePrefixExists($this->pms_db, "pm_")) {
                    $this->db_success = $this->executeSqlFile();
                }else
                    $this->db_success = true;

                if ($this->db_success === true) {
                    // A package whose extension writes its content in several languages opens in them.
                    if (BundledExtensions::multilingual(dirname(__DIR__, 2) . '/extensions')) {
                        $this->config_tmp['pms_lang_enabled'] = '1';
                    }
                    if ($this->finalizeInstallation()) {
                        Csrf::rotateToken();
                        $this->installed = true;
                        $_SESSION['msg_success'][] = "Congratulations! You have successfully finished the quick installation of your website. Click on login to begin.";
                        // The extensions shipped with the site are enabled at the first login.
                        $bundled = BundledExtensions::note($this->pms_db, dirname(__DIR__, 2) . '/extensions');
                        if ($bundled !== []) {
                            $_SESSION['msg_success'][] = htmlspecialchars(implode(', ', $bundled), ENT_QUOTES, 'UTF-8')
                                . ', shipped with the site, will be enabled when you log in, in a few seconds.';
                        }
                    } else {
                        $_SESSION['msg_error'][] = 'The database was created, but the configuration files could not be written. Fix the directory permissions and retry.';
                    }
                } else {
                    $_SESSION['msg_error'][] = "Unable to create or edit database.";
                }
            }
        } else {
            $_SESSION['msg_error'][] = "The following form contains some errors.";
        }
    }

    /**
     * Executes the SQL script file to set up the database.
     *
     * @return bool Returns true if the SQL execution is successful, false otherwise.
     */
    private function executeSqlFile()
    {
        $pms_dbsql = file_get_contents($this->db_sql_file);
        if ($pms_dbsql === false) {
            return false;
        }

        $replacements = [
            'MY_DATABASE' => $this->sqlLiteralContent($this->config_tmp['pms_db_name']),
            'MY_DB_USER' => $this->sqlLiteralContent($this->config_tmp['pms_db_user']),
            'MY_DB_PASS' => $this->sqlLiteralContent($this->config_tmp['pms_db_pass']),
            'USER_LOGIN' => $this->sqlLiteralContent($this->user_data['login']),
            'USER_EMAIL' => $this->sqlLiteralContent($this->config_tmp['pms_email']),
            'USER_PASS_HASH' => $this->sqlLiteralContent(password_hash($this->user_data['password'], PASSWORD_DEFAULT)),
            'INSTALL_DATE' => (string) time()
        ];
        $pms_dbsql = strtr($pms_dbsql, $replacements);

        foreach ($this->splitSqlStatements($pms_dbsql) as $statement) {
            $result = $this->pms_db->exec($statement);

            if ($result === false) {
                error_log('Setup schema import failed: ' . implode(' | ', $this->pms_db->errorInfo()));
                $_SESSION['msg_error'][] = 'The database schema could not be imported.';
                return false;
            }
        }

        return true;
    }

    private function splitSqlStatements($sql)
    {
        $statements = [];
        $statement = '';
        $quote = null;
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($quote === null && $char === '-' && $next === '-') {
                while ($i < $length && !in_array($sql[$i], ["\n", "\r"], true)) {
                    $i++;
                }
                continue;
            }

            if ($quote === null && $char === '#') {
                while ($i < $length && !in_array($sql[$i], ["\n", "\r"], true)) {
                    $i++;
                }
                continue;
            }

            if ($quote === null && $char === '/' && $next === '*') {
                $i += 2;
                while ($i < $length - 1 && !($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                    $i++;
                }
                $i++;
                continue;
            }

            if ($quote !== null) {
                $statement .= $char;

                if ($char === '\\' && $next !== '') {
                    $statement .= $next;
                    $i++;
                    continue;
                }

                if ($char === $quote) {
                    if ($next === $quote) {
                        $statement .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;
                $statement .= $char;
                continue;
            }

            if ($char === ';') {
                $statement = trim($statement);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $statement = '';
                continue;
            }

            $statement .= $char;
        }

        $statement = trim($statement);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }

    private function sqlLiteralContent($value)
    {
        $quoted = $this->pms_db->quote((string) $value);
        return substr($quoted, 1, -1);
    }

    /**
     * Finalizes the installation by writing configuration files and 
     * creating necessary system files like .htaccess.
     *
     * @return bool
     */
    private function finalizeInstallation()
    {
        $config_str = file_get_contents($this->tmp_config_file);
        if ($config_str === false) {
            $_SESSION['msg_error'][] = 'The configuration template cannot be read.';
            return false;
        }

        // The base path of this installation, for the command line, which has no request to tell it.
        $this->config_tmp['pms_base_path'] = preg_match('~^/(?:[A-Za-z0-9._\~-]+/)*$~', DOCBASE) ? DOCBASE : '/';
        foreach ($this->config_tmp as $key => $value) {
            $key = mb_strtoupper($key, "UTF-8");
            if ($value != "") {
                if (!preg_match('/^PMS_[A-Z0-9_]+$/', $key)) {
                    continue;
                }
                $pattern = '/^(\s*)define\(\s*(["\'])' . preg_quote($key, '/')
                    . '\2\s*,.*\);\s*(\/\/[^\r\n]*)?\s*$/mi';
                $replacement = "define('" . $key . "', " . var_export($value, true) . ');';
                $config_str = preg_replace_callback(
                    $pattern,
                    static function ($matches) use ($replacement) {
                        $indent = (string) ($matches[1] ?? '');
                        $comment = trim((string) ($matches[3] ?? ''));
                        return $indent . $replacement . ($comment !== '' ? ' ' . $comment : '');
                    },
                    $config_str,
                    1,
                    $replacementCount
                );
                if ($config_str === null || $replacementCount !== 1) {
                    error_log('Setup configuration key is missing from the template: ' . $key);
                    return false;
                }
            }
        }

        if (!$this->atomicWrite($this->config_file, $config_str, 0640)) {
            error_log('Setup could not write config/config.php.');
            return false;
        }

        // The .htaccess files are the same on every site and are never rewritten:
        // the base path is computed by Apache, the canonical origin enforced by PHP.

        $robotsContent = file_get_contents($this->tmp_robots_file);
        if ($robotsContent === false) {
            error_log('Setup could not read setup/robots.txt.');
            return false;
        }
        $basePath = '/' . trim((string) DOCBASE, '/');
        $basePath = $basePath === '/' ? '/' : $basePath . '/';
        $adminFolder = defined('PMS_ADMIN_FOLDER') && preg_match('/^[a-z0-9_-]+$/i', (string) PMS_ADMIN_FOLDER)
            ? trim((string) PMS_ADMIN_FOLDER, '/')
            : 'admin';
        $origin = rtrim((string) ($this->config_tmp['pms_canonical_url'] ?? $this->installationOrigin()), '/');
        $robotsContent = strtr($robotsContent, [
            '{ADMIN_PATH}' => $basePath . $adminFolder . '/',
            '{SITEMAP_URL}' => $origin . $basePath . 'sitemap.xml'
        ]);
        if (!$this->atomicWrite($this->robots_file, $robotsContent, 0644)) {
            error_log('Setup could not write public/robots.txt.');
            return false;
        }

        return true;
    }

    private function installationOrigin()
    {
        $origin = rtrim(UrlUtils::getRequestOrigin(), '/');
        if (UrlUtils::isSecureOrigin($origin)) {
            return $origin;
        }
        // Production installations are HTTPS-only; keep generated canonical and
        // robots URLs consistent even if setup was reached through HTTP first.
        return preg_replace('~^http://~i', 'https://', $origin);
    }

    /**
     * Check filesystem requirements before importing any database table. This
     * keeps a permissions error recoverable from the installation form.
     */
    private function installationFilesAreWritable()
    {
        $templates = [$this->tmp_config_file, $this->tmp_robots_file];
        foreach ($templates as $template) {
            if (!is_file($template) || !is_readable($template)) {
                error_log('Setup template is unavailable: ' . basename($template));
                return false;
            }
        }

        foreach (array_unique([
            dirname($this->config_file),
            dirname($this->robots_file)
        ]) as $directory) {
            if (!is_dir($directory) || !is_writable($directory)) {
                error_log('Setup directory is not writable: ' . $directory);
                return false;
            }
        }

        return true;
    }

    private function atomicWrite($path, $content, $permissions)
    {
        $directory = dirname($path);
        if (!is_dir($directory) || !is_writable($directory)) {
            return false;
        }
        $temporary = tempnam($directory, '.pms-');
        if ($temporary === false) {
            return false;
        }

        $success = file_put_contents($temporary, $content, LOCK_EX) !== false;
        if ($success) {
            chmod($temporary, $permissions);
            $success = rename($temporary, $path);
        }
        if (is_file($temporary)) {
            unlink($temporary);
        }
        return $success;
    }
}
