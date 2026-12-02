<?php

namespace DevCarl\Common\Utils;

/**
 * Class UrlUtils
 * - checkURI
 * - err404
 * - getUrl
 * - checkReferer
 * - isXhr
 * - getFromTemplate
 */

class UrlUtils
{
    /** @var string[] Template directories of the loaded extensions, in load order. */
    private static $extensionTemplateRoots = [];

    /** @var callable|null Renders the 404 page of the site, true when done; set by the front router once the language is known. */
    private static $notFoundRenderer = null;

    /**
     * The sites allowed to show this one in a frame, read from PMS_FRAME_ANCESTORS
     * (a demo in the live preview of a marketplace, https://preview.codecanyon.net):
     * https origins only, without path or wildcard; anything else is dropped.
     *
     * @param mixed $value Origins separated by spaces or commas.
     * @return string[]
     */
    public static function frameAncestors($value): array
    {
        $origins = [];
        foreach (preg_split('/[\s,]+/', is_string($value) ? strtolower(trim($value)) : '') ?: [] as $origin) {
            if (preg_match('~^https://[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+(?::\d{1,5})?$~', $origin) === 1) {
                $origins[$origin] = $origin;
            }
        }
        return array_values($origins);
    }

    /**
     * Use the 404 page of the site (page model "404", written by the client)
     * for the addresses that do not exist, instead of the static page.
     *
     * @param callable():bool|null $renderer
     */
    public static function useNotFoundRenderer(?callable $renderer): void
    {
        self::$notFoundRenderer = $renderer;
    }

    /**
     * Ensures the current URI matches the expected value, exiting if not.
     *
     * @param string $uri The expected URI.
     * @return void
     */
    public static function checkURI($uri)
    {
        if ($_SERVER['REQUEST_URI'] != $uri) {
            exit;
        }
    }

    /**
     * Triggers a 404 error and redirects to a custom 404 page.
     *
     * @param string $message The error message to log.
     * @param string|null $url The URL to redirect to (optional).
     * @return void
     */
    public static function err404($message = '', $url = null)
    {
        if ($message !== '') {
            error_log($message);
        }

        if (is_string($url) && $url !== '') {
            self::redirectLocal($url, 302);
        }

        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');

        // The page of the site, once: a 404 while rendering it falls back to the static page.
        $renderer = self::$notFoundRenderer;
        self::$notFoundRenderer = null;
        if ($renderer !== null && !headers_sent()) {
            $level = ob_get_level();
            ob_start();
            try {
                if ($renderer() === true) {
                    while (ob_get_level() > $level) {
                        ob_end_flush();
                    }
                    exit;
                }
            } catch (\Throwable $exception) {
                error_log('The 404 page of the site failed: ' . $exception->getMessage());
            }
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            http_response_code(404);
        }

        $errorPage = defined('SYSBASE') ? SYSBASE . 'public/404.html' : null;
        $html = is_string($errorPage) && is_file($errorPage) ? file_get_contents($errorPage) : false;
        if (is_string($html)) {
            // Its addresses start from the root of the site, whatever the address that failed.
            echo strtr($html, ['{BASE}' => htmlspecialchars(defined('DOCBASE') ? DOCBASE : '/', ENT_QUOTES, 'UTF-8')]);
        } else {
            echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>404 Not Found</title><h1>404 Not Found</h1></html>';
        }
        exit;
    }
    
    /**
     * Returns the current URL, optionally including the request URI.
     * Escape the returned value for its output context before rendering it.
     *
     * @param bool $host_only Whether to return only the host or the full URL.
     * @return string The current URL.
     */
    public static function getUrl($host_only = false)
    {
        $url = self::getOrigin();

        if ($host_only === false) {
            $url .= self::getSafeRequestTarget($_SERVER['REQUEST_URI'] ?? '/');
        }

        return $url;
    }

    /**
     * Build the canonical URL for a local content path.
     *
     * The configured origin is always used, even if an absolute or malformed
     * path is supplied. The caller explicitly controls whether the application
     * root keeps its trailing slash.
     */
    public static function canonical($path, $keepTrailingSlash = false)
    {
        $origin = self::getOrigin();
        if ($origin === '') {
            return '';
        }

        $path = (string) (parse_url((string) $path, PHP_URL_PATH) ?? '');
        $path = preg_replace('/[\x00-\x1F\x7F]/', '', $path);
        $path = '/' . ltrim((string) $path, '/');

        if ($keepTrailingSlash || $path === '/') {
            return $origin . rtrim($path, '/') . '/';
        }

        return $origin . rtrim($path, '/');
    }

    /**
     * Return the fixed canonical target when the request uses another origin.
     */
    public static function canonicalRedirectTarget($requestUri = null)
    {
        $origin = self::getOrigin();
        if ($origin === '' || hash_equals($origin, self::getCurrentRequestOrigin())) {
            return '';
        }

        return $origin . self::getSafeRequestTarget($requestUri ?? ($_SERVER['REQUEST_URI'] ?? '/'));
    }

    /**
     * Redirect requests to the configured public origin without reflecting the
     * incoming host in the Location header.
     */
    public static function enforceCanonicalOrigin()
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        $target = self::canonicalRedirectTarget();
        if ($target === '') {
            return;
        }

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $status = in_array($method, ['GET', 'HEAD'], true) ? 301 : 308;
        header('Location: ' . $target, true, $status);
        exit;
    }

    /**
     * Convert a local application path into an absolute URL.
     */
    public static function absolute($path)
    {
        $path = trim((string) $path);
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }

        return self::getOrigin() . '/' . ltrim($path, '/');
    }

    /**
     * Normalize a configured public origin.
     *
     * The site path belongs to DOCBASE, so the configured value must contain
     * only the scheme, host and optional port.
     */
    public static function normalizeOrigin($url)
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\x00-\x20\x7F]/', $url)) {
            return '';
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        $path = (string) ($parts['path'] ?? '');
        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        if (
            !in_array($scheme, ['http', 'https'], true)
            || !self::isValidHost($host)
            || ($path !== '' && $path !== '/')
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || ($port !== null && ($port < 1 || $port > 65535))
        ) {
            return '';
        }

        $displayHost = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
            ? '[' . trim($host, '[]') . ']'
            : $host;

        if (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) {
            $port = null;
        }

        return $scheme . '://' . $displayHost . ($port !== null ? ':' . $port : '');
    }

    /**
     * Require HTTPS for public origins while keeping local development usable.
     */
    public static function isSecureOrigin($url)
    {
        $origin = self::normalizeOrigin($url);
        $parts = $origin !== '' ? parse_url($origin) : false;
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim(strtolower((string) ($parts['host'] ?? '')), '[]');
        return $scheme === 'https' || in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * Detect the request origin for the installer only.
     *
     * Runtime URLs must use PMS_CANONICAL_URL instead of request headers.
     */
    public static function getRequestOrigin()
    {
        $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
            ? 'https'
            : 'http';
        $host = (string) ($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost');

        if (self::trustsProxyHeaders()) {
            $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
            if (in_array($forwardedProto, ['http', 'https'], true)) {
                $scheme = $forwardedProto;
            }

            $forwardedHost = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ''))[0]);
            if ($forwardedHost !== '') {
                $host = $forwardedHost;
            }
        }

        return self::normalizeOrigin($scheme . '://' . preg_replace('/[\x00-\x20\x7F]/', '', $host));
    }

    /**
     * Redirect only to a local path or to the configured application origin.
     */
    public static function redirectLocal($path, $status = 302)
    {
        $target = self::absolute($path);
        $targetParts = parse_url($target);
        $originParts = parse_url(self::getOrigin());

        if (
            !is_array($targetParts)
            || !is_array($originParts)
            || strtolower((string) ($targetParts['scheme'] ?? '')) !== strtolower((string) ($originParts['scheme'] ?? ''))
            || strtolower((string) ($targetParts['host'] ?? '')) !== strtolower((string) ($originParts['host'] ?? ''))
            || (int) ($targetParts['port'] ?? 0) !== (int) ($originParts['port'] ?? 0)
        ) {
            $target = self::getOrigin() . '/';
        }

        header('Location: ' . $target, true, (int) $status);
        exit;
    }

    /**
     * Validates if the request's referer matches the current host.
     *
     * @return bool True if the referer matches the host, otherwise false.
     */
    public static function checkReferer()
    {
        if (empty($_SERVER['HTTP_REFERER'])) {
            return false;
        }

        $referer = parse_url((string) $_SERVER['HTTP_REFERER']);
        $origin = parse_url(self::getOrigin());

        return is_array($referer)
            && is_array($origin)
            && strtolower((string) ($referer['scheme'] ?? '')) === strtolower((string) ($origin['scheme'] ?? ''))
            && strtolower((string) ($referer['host'] ?? '')) === strtolower((string) ($origin['host'] ?? ''))
            && (int) ($referer['port'] ?? 0) === (int) ($origin['port'] ?? 0);
    }

    /**
     * Add the templates/ directory of a loaded extension to the lookup of
     * getFromTemplate(), after the active and default themes.
     */
    public static function addExtensionTemplateRoot($directory)
    {
        $realDirectory = is_string($directory) ? realpath($directory) : false;
        if ($realDirectory === false || !is_dir($realDirectory)) {
            return;
        }

        $root = rtrim(str_replace('\\', '/', $realDirectory), '/') . '/';
        if (!in_array($root, self::$extensionTemplateRoots, true)) {
            self::$extensionTemplateRoots[] = $root;
        }
    }

    /**
     * @return string[] Template directories of the loaded extensions, with a trailing slash.
     */
    public static function getExtensionTemplateRoots()
    {
        return self::$extensionTemplateRoots;
    }

    /**
     * Versioned URL of a file of the public/ directory of an extension,
     * published at /extensions/{extension}/.
     *
     * @param string $extension Extension name.
     * @param string $path Path inside the public/ directory of the extension.
     * @return string Empty when the name or the path is invalid.
     */
    public static function extensionAsset($extension, $path)
    {
        if (
            !is_string($extension)
            || !preg_match('/^[a-z][a-z0-9_]{1,39}$/', $extension)
            || !is_string($path)
            || !preg_match('~^[a-z0-9_./-]+$~i', $path)
        ) {
            return '';
        }

        $path = trim($path, '/');
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return '';
            }
        }

        $url = DOCBASE . 'extensions/' . $extension . '/' . $path;
        $file = SYSBASE . 'public/extensions/' . $extension . '/' . $path;
        $modified = is_file($file) ? @filemtime($file) : false;

        return $modified ? $url . '?v=' . $modified : $url;
    }

    /**
     * Retrieves the path to a template file, considering fallbacks: the active
     * theme, the default theme, then the templates of the loaded extensions.
     * Extension templates are only resolved as files ($docbase = false): they
     * are not served from the web root.
     *
     * @param string $path The relative path of the template.
     * @param bool $docbase Whether to include the document base in the path.
     * @return string The full path to the template file.
     */
    public static function getFromTemplate($path, $docbase = true)
    {
        if (!is_string($path) || !preg_match('~^[a-z0-9_./-]+$~i', $path)) {
            return '';
        }

        $path = trim(str_replace('\\', '/', $path), '/');
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return '';
            }
        }

        $template = defined('PMS_TEMPLATE') && preg_match('/^[a-z0-9_-]+$/i', PMS_TEMPLATE)
            ? PMS_TEMPLATE
            : 'default';
        $candidates = array_unique([$template, 'default']);

        foreach ($candidates as $candidate) {
            $relativePath = 'templates/' . $candidate . '/' . $path;
            if (is_file(SYSBASE . $relativePath)) {
                return ($docbase ? DOCBASE : SYSBASE) . $relativePath;
            }
        }

        if (!$docbase) {
            foreach (self::$extensionTemplateRoots as $root) {
                if (is_file($root . $path)) {
                    return $root . $path;
                }
            }
        }

        return '';
    }

    /**
     * Whether the site serves the pages of a model: the active theme, the
     * default theme or a loaded extension has its view. The pages of an
     * extension that is disabled answer 404: their entries leave the menus,
     * the sitemap and the search.
     *
     * @param string $model Page model (page_model).
     */
    public static function servesPageModel($model)
    {
        return is_string($model) && preg_match('/^[a-z0-9_-]{1,64}$/i', $model) === 1
            && self::getFromTemplate('views/' . $model . '.php', false) !== '';
    }

    /**
     * Append a version of the resolved file to a public asset URL: template
     * assets (assets/) and shared front/admin assets (common/). Both are
     * served with a one-year cache lifetime. Other URLs are returned unchanged.
     */
    public static function withTemplateAssetVersion($url)
    {
        if (!is_string($url) || trim($url) === '') {
            return '';
        }

        $url = trim($url);
        if (strpos($url, '//') === 0 || preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
            return $url;
        }

        $fragmentPosition = strpos($url, '#');
        $fragment = $fragmentPosition === false ? '' : substr($url, $fragmentPosition);
        $urlWithoutFragment = $fragmentPosition === false ? $url : substr($url, 0, $fragmentPosition);
        $path = parse_url($urlWithoutFragment, PHP_URL_PATH);
        if (!is_string($path)) {
            return $url;
        }

        $docbase = defined('DOCBASE') ? '/' . trim((string) DOCBASE, '/') : '/';
        $docbase = $docbase === '/' ? '/' : $docbase . '/';
        $assetPrefix = $docbase . 'assets/';
        $commonPrefix = $docbase . 'common/';
        if (strpos($path, $assetPrefix) === 0) {
            $relativeAsset = 'assets/' . substr($path, strlen($assetPrefix));
            $source = self::getFromTemplate($relativeAsset, false);
        } elseif (strpos($path, $commonPrefix) === 0 && strpos($path, '..') === false && defined('SYSBASE')) {
            $relativeAsset = substr($path, strlen($commonPrefix));
            $source = SYSBASE . 'public/common/' . $relativeAsset;
        } else {
            return $url;
        }

        if ($source === '' || !is_file($source) || preg_match('~(?:^|[?&])v=~', $urlWithoutFragment)) {
            return $url;
        }

        clearstatcache(true, $source);
        $version = (string) ((int) @filemtime($source));

        // custom.css is commonly replaced over FTP, which may preserve its
        // modification time. Its content fingerprint prevents stale clients.
        if (strtolower(basename($relativeAsset)) === 'custom.css') {
            $contentHash = @hash_file('sha256', $source);
            if (is_string($contentHash) && $contentHash !== '') {
                $version = substr($contentHash, 0, 12);
            }
        }

        if ($version === '' || $version === '0') {
            return $url;
        }

        $separator = strpos($urlWithoutFragment, '?') === false ? '?' : '&';
        return $urlWithoutFragment . $separator . 'v=' . $version . $fragment;
    }

    /**
     * Determines if the request is an AJAX (XHR) request.
     *
     * @return bool True if the request is an AJAX request, otherwise false.
     */
    public static function isXhr()
    {
        return ((isset($_SERVER['HTTP_SEC_FETCH_MODE']) && $_SERVER['HTTP_SEC_FETCH_MODE'] === 'cors') ||
            (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'));
    }

    private static function getOrigin()
    {
        return defined('PMS_CANONICAL_URL')
            ? self::normalizeOrigin((string) PMS_CANONICAL_URL)
            : '';
    }

    private static function getCurrentRequestOrigin()
    {
        $scheme = defined('HTTP') && in_array(strtolower((string) HTTP), ['http', 'https'], true)
            ? strtolower((string) HTTP)
            : ((!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
                || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
                    ? 'https'
                    : 'http');
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        if (self::trustsProxyHeaders()) {
            $forwardedHost = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ''))[0]);
            if ($forwardedHost !== '') {
                $host = $forwardedHost;
            }
        }

        return self::normalizeOrigin($scheme . '://' . $host);
    }

    private static function getSafeRequestTarget($requestUri)
    {
        $requestUri = (string) $requestUri;
        $path = parse_url($requestUri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $path = preg_replace('/[\x00-\x20\x7F]/', '', $path);
        $path = '/' . ltrim((string) $path, '/');
        $path = strtr($path, [
            '\\' => '%5C',
            '"' => '%22',
            "'" => '%27',
            '<' => '%3C',
            '>' => '%3E',
            '`' => '%60'
        ]);

        $rawQuery = parse_url($requestUri, PHP_URL_QUERY);
        $query = is_string($rawQuery) ? preg_replace('/[\x00-\x20\x7F]/', '', $rawQuery) : '';
        $query = strtr((string) $query, [
            '\\' => '%5C',
            '"' => '%22',
            "'" => '%27',
            '<' => '%3C',
            '>' => '%3E',
            '`' => '%60'
        ]);

        return $path . ($query !== '' ? '?' . $query : '');
    }

    private static function isValidHost($host)
    {
        $host = trim((string) $host, '[]');
        if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        return (bool) preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $host);
    }

    /**
     * Return the visitor's IP address. Behind configured trusted proxies, the
     * X-Forwarded-For chain is read from the right and the first address that
     * is not a trusted proxy wins, so a client cannot spoof it by prepending
     * values. Returns an empty string when no valid address is known.
     */
    public static function clientIp()
    {
        $remoteAddress = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if (!filter_var($remoteAddress, FILTER_VALIDATE_IP)) {
            return '';
        }
        if (!self::trustsProxyHeaders()) {
            return $remoteAddress;
        }

        $trusted = self::trustedProxies();
        $chain = array_reverse(array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))));
        foreach ($chain as $address) {
            if (!filter_var($address, FILTER_VALIDATE_IP)) {
                break;
            }
            if (!in_array($address, $trusted, true)) {
                return $address;
            }
        }

        return $remoteAddress;
    }

    private static function trustsProxyHeaders()
    {
        if (!defined('PMS_TRUST_PROXY_HEADERS') || !PMS_TRUST_PROXY_HEADERS) {
            return false;
        }

        $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        return $remoteAddress !== '' && in_array($remoteAddress, self::trustedProxies(), true);
    }

    private static function trustedProxies()
    {
        return defined('PMS_TRUSTED_PROXIES')
            ? array_values(array_filter(array_map('trim', explode(',', (string) PMS_TRUSTED_PROXIES))))
            : [];
    }
}
