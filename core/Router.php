<?php

namespace DevCarl\Core;

use DevCarl\Controllers\ArticleListController;
use DevCarl\Services\SiteContext;
use DevCarl\Models\Page;
use DevCarl\Models\ContentItem;
use DevCarl\Common\Core\Bootstrap;
use DevCarl\Common\Core\Extensions\ExtensionException;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\RedirectService;
use DevCarl\Common\Services\SiteUpdateNotice;
use DevCarl\Common\Utils\UrlUtils;

class Router
{
    private const XHR_ACTIONS = [
        'send_comment' => 'send_comment.php'
    ];

    private const XHR_VIEWS = [
        'get_articles' => [ArticleListController::class, 'grid'],
        'get_articles_blog' => [ArticleListController::class, 'blog']
    ];

    protected $pms_db;
    private $routes = [];
    private $systemRoutes = [];
    private $extensionXhrActions = [];
    private $extensionXhrViews = [];
    private $bootstrap;

    /**
     * Router constructor. Initializes the router with the database and bootstrap.
     *
     * @param Database $db Database connection
     * @param Bootstrap $bootstrap Bootstrap instance
     */
    public function __construct($db, $bootstrap)
    {
        $this->pms_db = $db;
        $routeJson = file_get_contents(__DIR__ . '/../config/routes.json');
        $allRoutes = is_string($routeJson) ? json_decode($routeJson, true) : null;
        if (!is_array($allRoutes) || !isset($allRoutes['front']) || !is_array($allRoutes['front'])) {
            throw new \RuntimeException('Invalid route configuration.');
        }
        $this->routes = $allRoutes['front'];
        $this->systemRoutes = $allRoutes['system'] ?? [];
        $this->bootstrap = $bootstrap;

        // Extension declarations never replace a core route.
        $extensions = method_exists($bootstrap, 'getExtensions') ? $bootstrap->getExtensions() : null;
        if ($extensions instanceof ExtensionManager) {
            $registry = $extensions->getRegistry();
            $this->routes += $registry->getFrontRoutes();
            $this->systemRoutes += $registry->getSystemRoutes();
            $this->extensionXhrActions = array_diff_key($registry->getXhrActions(), self::XHR_ACTIONS);
            $this->extensionXhrViews = array_diff_key($registry->getXhrViews(), self::XHR_VIEWS);
        }
    }

    /**
     * Main routing logic that handles both XHR and HTTP requests.
     */
    public function route()
    {
        $this->handleUri();

        if ($this->handleSystemRoute())
            return;

        $route = $this->setLanguageSettings();

        if (PMS_MAINTENANCE_MODE != 0 && !$this->mayBypassMaintenance()) {
            $this->renderMaintenance();
        }

        SiteContext::get(
            $this->pms_db,
            $this->bootstrap->getLangManager(),
            $this->bootstrap->getCurrencies()
        );

        if (UrlUtils::isXhr())
            $this->handleXhr();
        else
            $this->handleHttp($route);
    }

    /**
     * Handle XHR (AJAX) requests.
     */
    private function handleXhr()
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }

        $url = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if (!is_string($url) || !preg_match('~/xhr/(action|views)/([a-z0-9_]+)/*$~i', $url, $matches)) {
            $this->unknownXhr();
            return;
        }

        $type = strtolower($matches[1]);
        $action = strtolower($matches[2]);
        if ($type === 'views') {
            $this->callXhrHandler(self::XHR_VIEWS[$action] ?? $this->extensionXhrViews[$action] ?? null);
            return;
        }

        if (!isset(self::XHR_ACTIONS[$action]) && isset($this->extensionXhrActions[$action])) {
            // Extension actions may change state: the token is checked here
            // rather than trusted to every handler.
            if (!Csrf::verifyToken('post')) {
                http_response_code(403);
                echo json_encode(['error' => 'Invalid CSRF token']);
                return;
            }
            $this->callXhrHandler($this->extensionXhrActions[$action]);
            return;
        }

        $filename = self::XHR_ACTIONS[$action] ?? null;
        $actionScript = $filename ? __DIR__ . '/../handlers/' . $filename : null;
        if (!is_string($actionScript) || !is_file($actionScript)) {
            $this->unknownXhr();
            return;
        }

        $siteContext = SiteContext::get();
        define('PMS_ROUTED_FRONT_HANDLER', true);
        require $actionScript;
    }

    /**
     * Resolve the alias following a page alias with the resolver declared by
     * the route of the page's article model.
     *
     * @param array $resolver [class, method] pair.
     * @param Page $myPage Current page.
     * @param string $alias Requested alias.
     * @return ContentItem|null
     */
    private function resolveItem(array $resolver, $myPage, $alias)
    {
        $resolverClass = $resolver[0] ?? '';
        $method = $resolver[1] ?? '';
        if (!is_string($resolverClass) || !class_exists($resolverClass) || !is_string($method) || !method_exists($resolverClass, $method)) {
            UrlUtils::err404('Configured item resolver is unavailable.');
        }

        $item = (new $resolverClass($this->pms_db))->$method($myPage, $alias);
        if ($item === null) {
            return null;
        }
        if (!$item instanceof ContentItem) {
            UrlUtils::err404('The item resolver must return a ' . ContentItem::class . ' or null.');
        }

        if ((string) $item->path === '') {
            $itemAlias = (string) $item->alias !== '' ? (string) $item->alias : (string) $alias;
            $item->path = rtrim((string) $myPage->path, '/') . '/' . rawurlencode($itemAlias);
        }

        return $item;
    }

    /**
     * Call a [class, method] XHR handler instantiated with the database.
     *
     * @param array|null $route
     */
    private function callXhrHandler($route)
    {
        if (!is_array($route) || count($route) !== 2) {
            $this->unknownXhr();
            return;
        }

        $controllerClass = $route[0];
        $method = $route[1];
        if (!class_exists($controllerClass) || !method_exists($controllerClass, $method)) {
            http_response_code(404);
            echo json_encode(['error' => 'Unknown action']);
            return;
        }

        $controller = new $controllerClass($this->pms_db);
        call_user_func([$controller, $method]);
    }

    /**
     * Handle standard HTTP requests.
     *
     * @param array|null $route Route information
     */
    public function handleHttp($route)
    {
        $this->routeLanguage($route);
        
        $siteContext = SiteContext::get();
        // An address that does not exist answers with the 404 page of the site, in its language.
        UrlUtils::useNotFoundRenderer(function () use ($siteContext): bool {
            return $this->renderNotFoundPage($siteContext);
        });

        $request_uri = REQUEST_URI;

        $uri_parts = preg_split('#[\\\\/]#', $request_uri);
        $count_uri = count($uri_parts);

        $page_alias = '';
        $article_alias = '';
        $ishome = false;

        if ((PMS_LANG_ENABLED && $count_uri == 1) || (!PMS_LANG_ENABLED && empty($uri_parts[0]))) {
            $page_alias = 'home';
            $ishome = true;
            
            if (PMS_LANG_ENABLED && !array_key_exists($uri_parts[0], $this->bootstrap->languages)) {
                UrlUtils::err404('');
            }
        } else {
            $i = (PMS_LANG_ENABLED) ? 1 : 0;

            if ($count_uri > $i + 2) {
                UrlUtils::err404();
            }

            $page_alias = rawurldecode(trim($uri_parts[$i], '/\\'));
            if (isset($uri_parts[$i + 1])) {
                $article_alias = rawurldecode(trim($uri_parts[$i + 1], '/\\'));
            }
        }

        foreach ([$page_alias, $article_alias] as $alias) {
            if ($alias !== '' && !preg_match('/^[a-z0-9_-]+$/i', $alias)) {
                UrlUtils::err404('Invalid route alias');
            }
        }

        $myPage = new Page($this->pms_db, $siteContext);
        $pageLoaded = $myPage->loadPage($page_alias, $ishome);
        
        if (!$pageLoaded) {
            $this->redirectHistoricalUrlOr404(
                "Page not found for alias: $page_alias",
                $siteContext,
                strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'))
            );
        }

        $siteContext->currentPage = $myPage;

        $methodType = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $myArticle = null;
        $myItem = null;
        $itemResolver = $this->routes[(string) ($myPage->article_model ?? '')]['resolve'] ?? null;

        if (!empty($article_alias) && is_array($itemResolver)) {
            $myItem = $this->resolveItem($itemResolver, $myPage, $article_alias);
            if (!$myItem) {
                $this->redirectHistoricalUrlOr404(
                    "Item not found for alias: $article_alias",
                    $siteContext,
                    $methodType
                );
            }
            $siteContext->currentItem = $myItem;
        } elseif (!empty($article_alias)) {
            $myArticle = $siteContext->getArticleByAlias($article_alias, $myPage->id);
            if (!$myArticle) {
                $this->redirectHistoricalUrlOr404(
                    "Article not found for alias: $article_alias",
                    $siteContext,
                    $methodType
                );
            }
        }

        $formBuilder = $siteContext->getFormBuilderService();
        if ($methodType === 'POST' && $formBuilder->isSubmission($_POST)) {
            $sourcePath = (string) parse_url($_SERVER['REQUEST_URI'] ?? DOCBASE, PHP_URL_PATH);
            if ($sourcePath === '') {
                $sourcePath = DOCBASE;
            }
            $formBuilder->handleSubmission($_POST, $sourcePath);
            UrlUtils::redirectLocal($sourcePath, 303);
        }

        if ($myArticle && (int) $myArticle->comment === 1) {
            $myArticle->loadComments();
        }
        $this->callController($myPage, $myArticle, $methodType, $myItem);
    }

    /**
     * An XHR action or view that no one declares. While an extension waits for
     * its update, the one asked is probably its own: the page is told to try
     * again later rather than that the action does not exist.
     */
    private function unknownXhr(): void
    {
        if ($this->extensionAwaitsUpdate()) {
            $this->renderMaintenance(null, SiteUpdateNotice::RETRY_AFTER);
        }
        http_response_code(404);
        echo json_encode(['error' => 'Unknown action']);
    }

    /**
     * Whether an enabled extension waits for an administrator to apply its
     * update: its new files are there, its database not yet, and it is not
     * loaded until then, so that its pages, items and routes are missing.
     */
    private function extensionAwaitsUpdate(): bool
    {
        $extensions = method_exists($this->bootstrap, 'getExtensions') ? $this->bootstrap->getExtensions() : null;

        return $extensions instanceof ExtensionManager
            && in_array(ExtensionException::UPDATE_REQUIRED, $extensions->getBootIssues(), true);
    }

    /**
     * The published page of model "404" of the current language, rendered by
     * its controller; false when the site has none.
     *
     * While an extension waits for its update, what it serves is missing for a
     * few minutes, not gone: visitors, search engines and the platforms that
     * read a calendar are told to come back (503), not that the page no longer
     * exists.
     */
    private function renderNotFoundPage($siteContext): bool
    {
        if ($this->extensionAwaitsUpdate()) {
            $this->renderMaintenance(SiteUpdateNotice::html(defined('PMS_LANG_TAG') ? (string) PMS_LANG_TAG : 'en'), SiteUpdateNotice::RETRY_AFTER);
        }

        foreach ($siteContext->allPages as $page) {
            if ((string) ($page->page_model ?? '') !== '404' || (int) ($page->checked ?? 0) !== 1) {
                continue;
            }
            $myPage = new Page($this->pms_db, $siteContext);
            if (!$myPage->loadPage((string) $page->alias)) {
                return false;
            }
            $siteContext->currentPage = $myPage;
            $this->callController($myPage, null, 'GET');

            return true;
        }

        return false;
    }

    /**
     * Answer every URL with a temporary 503 instead of redirecting to the
     * home page, so crawlers keep the URLs and retry later.
     *
     * @param string|null $message Rich text shown instead of the maintenance message of the settings.
     * @param int $retryAfter Seconds after which the address may be asked again.
     */
    private function renderMaintenance(?string $message = null, int $retryAfter = 3600)
    {
        if (!headers_sent()) {
            http_response_code(503);
            header('Retry-After: ' . max(1, $retryAfter));
            header('Cache-Control: no-store');
        }

        if (UrlUtils::isXhr()) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['error' => 'Service temporarily unavailable']);
            exit;
        }

        header('Content-Type: text/html; charset=UTF-8');
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
            // Read by the template; a theme that ignores it shows the message of the settings.
            $maintenanceMessage = $message ?? PMS_MAINTENANCE_MSG;
            require SYSBASE . 'templates/' . PMS_TEMPLATE . '/maintenance.php';
        }
        exit;
    }

    /**
     * Historical URLs are considered only after normal content resolution has
     * failed, so a newly published URL always takes precedence over history.
     */
    private function redirectHistoricalUrlOr404($message, $siteContext, $methodType)
    {
        if (in_array((string) $methodType, ['GET', 'HEAD'], true)) {
            try {
                $redirectService = new RedirectService($this->pms_db);
                if ($redirectService->isAvailable()) {
                    $target = $redirectService->resolve(REQUEST_URI, (int) PMS_LANG_ID, $siteContext);
                    if (is_string($target) && $target !== '') {
                        UrlUtils::redirectLocal($target, 301);
                    }
                }
            } catch (\Throwable $exception) {
                error_log('Unable to resolve URL history: ' . $exception->getMessage());
            }
        }

        UrlUtils::err404($message);
    }

    private function handleSystemRoute(): bool
    {
        $requestUri = REQUEST_URI;
        $methodType = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if (!isset($this->systemRoutes[$requestUri])) {
            return false;
        }

        if (!isset($this->systemRoutes[$requestUri][$methodType])) {
            http_response_code(405);
            exit('Method Not Allowed');
        }

        $route = $this->systemRoutes[$requestUri][$methodType];
        $controllerClass = $route[0];
        $method = $route[1];

        if (!class_exists($controllerClass)) {
            error_log('Configured system controller is unavailable.');
            http_response_code(404);
            exit('Not Found');
        }

        $controller = new $controllerClass($this->pms_db);

        if (!method_exists($controller, $method)) {
            error_log('Configured system route method is unavailable.');
            http_response_code(404);
            exit('Not Found');
        }

        call_user_func([$controller, $method]);

        return true;
    }

    /**
     * Call the appropriate controller for the current route.
     *
     * @param Models\Page $myPage Page object
     * @param Models\Article|null $myArticle Article object (optional)
     * @param string $methodType HTTP method (GET, POST, etc.)
     */
    private function callController($myPage, $myArticle = null, $methodType = 'GET', $myItem = null)
    {
        $controller = ($myArticle || $myItem) ? $myPage->article_model : $myPage->page_model ?? 'page';

        // Item routes (with a resolver) only answer resolved item URLs.
        if (!isset($this->routes[$controller]) || (!$myItem && isset($this->routes[$controller]['resolve']))) {
            // A content model does not require its own controller: template-only
            // front modules intentionally fall back to the generic page flow.
            $controller = $myArticle ? 'article' : 'page';
        }

        // HEAD is answered like GET; the SAPI discards the body.
        $routeMethod = $methodType === 'HEAD' ? 'GET' : $methodType;
        if (
            !in_array($routeMethod, ['GET', 'POST'], true)
            || !isset($this->routes[$controller][$routeMethod])
            || !is_array($this->routes[$controller][$routeMethod])
        ) {
            $allowed = array_values(array_intersect(array_keys($this->routes[$controller]), ['GET', 'POST']));
            if (in_array('GET', $allowed, true)) {
                $allowed[] = 'HEAD';
            }
            http_response_code(405);
            header('Allow: ' . implode(', ', $allowed));
            exit('Method Not Allowed');
        }

        $route = $this->routes[$controller][$routeMethod];
        $controllerClass = $route[0];
        $method = $route[1];

        if (class_exists($controllerClass)) {
            $controller = new $controllerClass($this->pms_db);
            if (method_exists($controller, $method)) {

                if ($myItem) {
                    call_user_func_array([$controller, $method], [$myPage, $myItem]);
                } elseif ($myArticle) {
                    call_user_func_array([$controller, $method], [$myPage, $myArticle]);
                } else {
                    call_user_func_array([$controller, $method], [$myPage]);
                }
            } else {
                UrlUtils::err404('Configured front controller method is unavailable.');
            }
        } else {
            UrlUtils::err404('Configured front controller is unavailable.');
        }
    }

    /**
     * Handle the URI and define the REQUEST_URI constant.
     */
    public function handleUri()
    {
        $request_uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (DOCBASE != '/') {
            $docPath = '/' . trim(DOCBASE, '/');
            if ($request_uri === $docPath || strpos($request_uri, $docPath . '/') === 0) {
                $request_uri = substr($request_uri, strlen($docPath));
            }
        }
        $request_uri = trim($request_uri, '/');
        
        if (!defined('REQUEST_URI')) {
            define('REQUEST_URI', $request_uri);
        }
    }

    /**
     * Handle language settings for the route.
     *
     * @param array|null $route Route information
     */
    public function routeLanguage($route)
    {
        if (!empty($route)) {
            $target = DOCBASE . ltrim((string) $route['url'], '/');
            $query = $this->contentFilterQuery();
            if ($query !== '') {
                $target .= '?' . $query;
            }
            UrlUtils::redirectLocal($target, 302);
        }
    }

    /**
     * Preserve only validated public content filters during language redirects.
     */
    private function contentFilterQuery()
    {
        $readInt = static function ($name) {
            $value = $_GET[$name] ?? null;
            return is_string($value) && ctype_digit($value) ? (int) $value : 0;
        };

        $month = $readInt('month');
        $year = $readInt('year');
        if ($month < 1 || $month > 12 || $year < 1970 || $year > 2100) {
            $month = 0;
            $year = 0;
        }
        $tag = $readInt('tag');

        return http_build_query(array_filter([
            'month' => $month ?: null,
            'year' => $year ?: null,
            'tag' => $tag > 0 ? $tag : null
        ], static function ($value) {
            return $value !== null;
        }), '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Set language settings based on the current request.
     *
     * @return array|null Route redirection or error information
     */
    public function setLanguageSettings()
    {
        $route = null;
        if (PMS_MAINTENANCE_MODE == 0 || $this->mayBypassMaintenance()) {
            if (PMS_LANG_ENABLED == 1) {
                if (empty($this->bootstrap->languages)) {
                    http_response_code(503);
                    exit('No language is configured');
                }
                $segments = REQUEST_URI === '' ? [] : explode('/', REQUEST_URI);
                $requestedTag = $segments[0] ?? '';
                if (isset($this->bootstrap->languages[$requestedTag])) {
                    $this->bootstrap->env_variables['lang_tag'] = $requestedTag;
                    setcookie('PMS_LANG_TAG', $requestedTag, Bootstrap::siteCookie(time() + 2592000));
                    $_SESSION['PMS_LANG_TAG'] = $requestedTag;
                } else {
                    $sessionTag = is_string($_SESSION['PMS_LANG_TAG'] ?? null)
                        ? $_SESSION['PMS_LANG_TAG']
                        : '';
                    $cookieTag = is_string($_COOKIE['PMS_LANG_TAG'] ?? null)
                        ? $_COOKIE['PMS_LANG_TAG']
                        : '';
                    if (isset($this->bootstrap->languages[$sessionTag])) {
                        $fallbackTag = $sessionTag;
                    } elseif (isset($this->bootstrap->languages[$cookieTag])) {
                        $fallbackTag = $cookieTag;
                    } else {
                        $fallbackTag = (string) $this->bootstrap->default_env_variables['lang_tag'];
                    }
                    if (!isset($this->bootstrap->languages[$fallbackTag])) {
                        $fallbackTag = (string) array_key_first($this->bootstrap->languages);
                    }

                    $this->bootstrap->env_variables['lang_tag'] = $fallbackTag;
                    $remainingPath = REQUEST_URI === 'index.php' ? '' : trim(REQUEST_URI, '/');
                    $route = [
                        'error' => $requestedTag === ''
                            ? 'Access without language tag'
                            : 'Access with an unknown language tag',
                        'url' => $fallbackTag . ($remainingPath !== '' ? '/' . $remainingPath : '')
                    ];
                }

                if (isset($this->bootstrap->languages[$this->bootstrap->env_variables['lang_tag']])) {
                    $this->bootstrap->env_variables['lang_id'] = $this->bootstrap->languages[$this->bootstrap->env_variables['lang_tag']]['lang_id'];
                    $this->bootstrap->env_variables['locale'] = $this->bootstrap->languages[$this->bootstrap->env_variables['lang_tag']]['locale'];
                    $this->bootstrap->env_variables['rtl_dir'] = $this->bootstrap->languages[$this->bootstrap->env_variables['lang_tag']]['rtl'];
                }

                $sublocale = substr((string) $this->bootstrap->env_variables['locale'], 0, 2);
                if ($sublocale == 'tr' || $sublocale == 'az') $this->bootstrap->env_variables['locale'] = 'en_GB';
            }
        }
        $this->bootstrap->defineLocaleConstants();
        return $route;
    }

    private function mayBypassMaintenance()
    {
        return AuthHandler::isAdmin()
            && in_array($_SESSION['user']['type'] ?? '', ['administrator', 'manager'], true);
    }
}
