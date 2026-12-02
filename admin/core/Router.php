<?php

namespace DevCarl\Admin\Core;

use DevCarl\Admin\Core\Helpers;
use DevCarl\Admin\Models\AdminContext;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Admin\Controllers\ListController;
use DevCarl\Admin\Controllers\FormController;
use DevCarl\Common\Core\Extensions\ExtensionManager;

class Router
{
    private const SYSTEM_ROUTES = [
        'Dashboard' => ['index' => 'index'],
        'Diagnostic' => ['index' => 'index'],
        'Extensions' => ['index' => 'index', 'settings' => 'settings'],
        'Import' => ['index' => 'index'],
        'Login' => ['index' => 'index'],
        'Settings' => ['index' => 'index'],
        'Trash' => ['index' => 'index'],
        'Setup' => ['index' => 'index']
    ];

    private const XHR_ROUTES = [
        'autosave' => ['file' => 'autosave.php', 'permission' => ['add', 'edit']],
        'clear_tmp' => ['file' => 'clear_tmp.php', 'permission' => 'upload'],
        'edit_lock' => ['file' => 'edit_lock.php', 'permission' => 'edit'],
        'media_library' => ['file' => 'media_library.php', 'permission' => 'upload'],
        'module_media_replace' => ['file' => 'module_media_replace.php', 'permission' => 'upload'],
        'order_item' => ['file' => 'order_item.php', 'permission' => 'edit'],
        'order_medias' => ['file' => 'order_medias.php', 'permission' => 'upload'],
        'pflow_media_uploader' => ['file' => 'pflow_media_uploader.php', 'permission' => 'upload'],
        'remover' => ['file' => 'remover.php', 'permission' => 'upload'],
        'seo_check' => ['file' => 'seo_check.php', 'permission' => ['add', 'edit']],
        'uploader' => ['file' => 'uploader.php', 'permission' => 'upload'],
        'uploadifive' => ['file' => 'uploadifive.php', 'permission' => 'upload']
    ];

    private const MODULE_ROUTES = [
        'list' => ['controller' => 'ListController', 'method' => 'list'],
        'form' => ['controller' => 'FormController', 'method' => 'form'],
        'preview' => ['controller' => 'PreviewController', 'method' => 'preview']
    ];

    protected $pms_db;

    private $modulePath = __DIR__ . '/../../'. PMS_ADMIN_FOLDER .'/modules/';
    private $controllerPath = __DIR__ . '/../../'. PMS_ADMIN_FOLDER .'/controllers/';
    private $controllerPrefix = "\\DevCarl\\Admin\\Controllers\\";
    private $modulePrefix = "\\DevCarl\\Admin\\Modules\\";
    private $jsonBody;
    private $extensionViews = [];
    private $extensionXhr = [];
    /** @var ExtensionManager|null Extensions loaded for the request. */
    private $extensions;

    /**
     * Initialize the Router with the database connection.
     *
     * @param Database $db The database connection.
     * @param ExtensionManager|null $extensions Extensions loaded for the request.
     */
    public function __construct($db, $extensions = null)
    {
        $this->pms_db = $db;
        if ($extensions instanceof ExtensionManager) {
            $this->extensions = $extensions;
            $registry = $extensions->getRegistry();
            $this->extensionViews = $registry->getAdminViews();
            // Core handlers keep their names.
            $this->extensionXhr = array_diff_key($registry->getAdminXhr(), self::XHR_ROUTES);
        }
    }

    /**
     * Route the request based on whether it's XHR or HTTP.
     */
    public function route()
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $isXhrPath = is_string($path) && preg_match('~/xhr/[a-z0-9_]+/*$~i', $path);
        if (UrlUtils::isXhr() || $isXhrPath)
            $this->handleXhr();
        else
            $this->handleHttp();
    }

    /**
     * Handle XHR (AJAX) requests.
     */
    private function handleXhr()
    {
        header('Content-Type: application/json; charset=UTF-8');

        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->jsonError(405, 'Method not allowed');
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if (!is_string($path) || !preg_match('~/xhr/([a-z0-9_]+)/*$~i', $path, $matches)) {
            $this->jsonError(404, 'Unknown action');
        }

        $action = strtolower($matches[1]);
        $route = self::XHR_ROUTES[$action] ?? null;
        $extensionRoute = $route === null ? ($this->extensionXhr[$action] ?? null) : null;
        if ($route === null && $extensionRoute === null) {
            $this->jsonError(404, 'Unknown action');
        }

        if (!AuthHandler::isAdmin()) {
            $this->jsonError(403, 'Access denied');
        }
        if (!Csrf::verifyToken('post')) {
            $this->jsonError(403, 'Invalid CSRF token');
        }

        if ($extensionRoute !== null) {
            // The module is fixed by the declaration, never taken from the request.
            if (!AdminContext::get()->can($extensionRoute['module'], $extensionRoute['permission'])) {
                $this->jsonError(403, 'Insufficient module permissions');
            }
            [$handlerClass, $method] = $extensionRoute['handler'];
            if (!class_exists($handlerClass) || !method_exists($handlerClass, $method)) {
                $this->jsonError(404, 'Unknown action');
            }
            define('PMS_ROUTED_HANDLER', true);
            define('PMS_HANDLER_MODULE', $extensionRoute['module']);
            (new $handlerClass($this->pms_db))->$method();
            return;
        }

        $moduleName = $this->getHandlerModuleName();
        if ($moduleName === null) {
            $this->jsonError(403, 'Insufficient module permissions');
        }
        $allowed = false;
        foreach ((array) $route['permission'] as $permission) {
            if (AdminContext::get()->can($moduleName, $permission)) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            $this->jsonError(403, 'Insufficient module permissions');
        }

        $actionScript = __DIR__ . '/../handlers/' . $route['file'];
        if (!is_file($actionScript)) {
            $this->jsonError(404, 'Unknown action');
        }

        define('PMS_ROUTED_HANDLER', true);
        define('PMS_HANDLER_MODULE', $moduleName);
        require $actionScript;
    }

    public function getJsonBody()
    {
        if ($this->jsonBody === null) {
            $decoded = json_decode(file_get_contents('php://input'), true);
            $this->jsonBody = is_array($decoded) ? $decoded : [];
        }

        return $this->jsonBody;
    }

    private function getHandlerModuleName()
    {
        $json = $this->getJsonBody();
        $moduleName = $_POST['module']
            ?? $_POST['dir']
            ?? $_GET['module']
            ?? $_GET['table']
            ?? ($json['module'] ?? null);

        if (!is_string($moduleName)) {
            return null;
        }

        $moduleName = preg_replace('/_file$/', '', strtolower($moduleName));
        return preg_match('/^[a-z][a-z0-9_]*$/', $moduleName) ? $moduleName : null;
    }

    private function jsonError($status, $message)
    {
        http_response_code((int) $status);
        echo json_encode(['error' => ['message' => $message]]);
        exit;
    }

    /**
     * Handle HTTP requests.
     */
    public function handleHttp()
    {
        $url = $this->parseUrl();
        
        if (empty($url['module']) && empty($url['view']) && empty($url['action']) && $this->isMainEntry()) {
            if (AuthHandler::isAuthenticated())
                header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=dashboard');
            else
                header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=login');
            exit;
        }
        
        if($url['module'] === null){
            Helpers::err404("Page or module not found");
        }
        
        $moduleName = ucfirst($url['module'] ?? '');
        $view = $url['view'] ?? 'index';
        $action = $url['action'] ?? '';
        $display = $url['display'] ?? '';

        if($moduleName == 'Setup'){
            $this->controllerPath = __DIR__ . '/../../setup/controllers/';
            $this->controllerPrefix = "\\DevCarl\\Setup\\Controllers\\";
        }

        if ($this->isSystemPage($moduleName)) {
            $this->loadSystemPage($moduleName, $view, $action, $display);
        } elseif (($modulePath = $this->resolveModulePath($moduleName)) !== null) {
            $this->modulePath = $modulePath;
            $extensionView = strtolower($moduleName) . '/' . $view;
            if (isset(self::MODULE_ROUTES[$view])) {
                $this->loadModuleController($moduleName, $view, $action, $display);
            } elseif (isset($this->extensionViews[$extensionView])) {
                $this->loadExtensionView(strtolower($moduleName), $this->extensionViews[$extensionView], $action, $display);
            } else {
                Helpers::err404('Unknown module route');
            }
        } else {
            Helpers::err404("Page or module not found");
        }
    }

    /**
     * Check if the request is for the main entry point.
     *
     * @return bool True if it is the main entry point.
     */
    private function isMainEntry()
    {
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';

        return ($requestUri === '/' || basename($scriptName) === 'index.php') && empty($_GET);
    }

    /**
     * Parse the URL to retrieve module, view, and action.
     *
     * @return array Parsed URL components.
     */
    private function parseUrl()
    {
        $url = [
            'module' => $_GET['module'] ?? null,
            'view' => $_GET['view'] ?? null,
            'action' => $_POST['action'] ?? ($_GET['action'] ?? null),
            'display' => $_GET['display'] ?? null
        ];

        foreach (array_keys($url) as $key) {
            if (
                $url[$key] !== null
                && (!is_string($url[$key]) || !preg_match('/^[a-z][a-z0-9_]*$/i', $url[$key]))
            ) {
                $url[$key] = null;
            }
        }

        return $url;
    }

    /**
     * Check if a system page exists.
     *
     * @param string $page The page name.
     * 
     * @return bool True if the system page exists.
     */
    private function isSystemPage($page)
    {
        return isset(self::SYSTEM_ROUTES[$page]);
    }

    /**
     * Load a system page controller and call the appropriate view method.
     *
     * @param string $moduleName The name of the system module.
     * @param string $view The view method.
     * @param string $action The action to pass to the view.
     */
    private function loadSystemPage($moduleName, $view, $action, $display)
    {
        $view = $view ?: 'index';
        $method = self::SYSTEM_ROUTES[$moduleName][$view] ?? null;
        if ($method === null) {
            Helpers::err404('Unknown system route');
        }

        $controllerClass = $this->controllerPrefix . "{$moduleName}Controller";
        if (class_exists($controllerClass)) {
            $controller = new $controllerClass($this->pms_db);
            if ($this->extensions !== null && method_exists($controller, 'useLoadedExtensions')) {
                $controller->useLoadedExtensions($this->extensions);
            }
            if (method_exists($controller, $method)) {
                $controller->$method($action, $display);
            } else {
                Helpers::err404('System action not found');
            }
        } else {
            Helpers::err404('System page not found');
        }
    }

    /**
     * Check if a module exists in the modules directory.
     *
     * @param string $moduleName The module name.
     * 
     * @return bool True if the module exists.
     */
    /**
     * Directory containing the module, which may belong to an extension, or
     * null when the module does not exist.
     *
     * @param string $moduleName The module name.
     * @return string|null Parent directory of the module, with a trailing slash.
     */
    private function resolveModulePath($moduleName)
    {
        $module = AdminContext::get()->getModule(strtolower($moduleName));
        if ($module !== null) {
            return rtrim(str_replace('\\', '/', dirname((string) $module->dir)), '/') . '/';
        }

        // Core modules hidden from the current role answer through their
        // controllers, which reject the request.
        return is_dir($this->modulePath . strtolower($moduleName)) ? $this->modulePath : null;
    }

    /**
     * Call an administration screen declared by an extension, once the
     * permission it requires on the module is granted.
     *
     * @param string $moduleName The module name.
     * @param array $route Declared handler and permission.
     */
    private function loadExtensionView($moduleName, array $route, $action, $display)
    {
        if (!AdminContext::get()->can($moduleName, $route['permission'])) {
            http_response_code(403);
            exit('Access denied');
        }

        [$controllerClass, $method] = $route['handler'];
        if (!class_exists($controllerClass) || !method_exists($controllerClass, $method)) {
            Helpers::err404('Unknown module route');
        }

        $controller = new $controllerClass($this->pms_db, $this->modulePath);
        $controller->$method($action, $display);
    }

    /**
     * Load the controller for a module or fall back to the default controllers.
     *
     * @param string $moduleName The module name.
     * @param string $view The view method.
     * @param string $action The action to pass to the view.
     */
    private function loadModuleController($moduleName, $view, $action, $display)
    {
        $route = self::MODULE_ROUTES[$view] ?? null;
        if ($route === null) {
            Helpers::err404('Unknown module route');
        }

        $moduleControllerClass = $this->modulePrefix . ucfirst($moduleName)
            . "\\Controllers\\" . $route['controller'];

        if (class_exists($moduleControllerClass)) {
            $controller = new $moduleControllerClass($this->pms_db, $this->modulePath);
            if (method_exists($controller, $route['method'])) {
                $controller->{$route['method']}($action, $display);
            } else {
                $this->loadDefaultController($view, $action, $moduleName);
            }
        } else {
            $this->loadDefaultController($view, $action, $moduleName);
        }
    }

    /**
     * Load the default ListController or FormController.
     *
     * @param string $view The view method (list or form).
     * @param string $action The action to pass to the controller.
     * @param string $moduleName The module name.
     */
    private function loadDefaultController($view, $action, $moduleName)
    {
        switch ($view) {
            case 'list':
                $moduleListControllerClass = $this->modulePrefix . ucfirst($moduleName) . "\\Controllers\\ListController";
                if (class_exists($moduleListControllerClass)) {
                    $controller = new $moduleListControllerClass($this->pms_db, $this->modulePath);
                } else {
                    $controller = new ListController($this->pms_db, $this->modulePath);
                }
                $controller->list($action);
                break;

            case 'form':
                $moduleFormControllerClass = $this->modulePrefix . ucfirst($moduleName) . "\\Controllers\\FormController";
                if (class_exists($moduleFormControllerClass)) {
                    $controller = new $moduleFormControllerClass($this->pms_db, $this->modulePath);
                } else {
                    $controller = new FormController($this->pms_db, $this->modulePath);
                }
                $controller->form($action);
                break;

            default:
                Helpers::err404("Action {$view} not found for the module {$moduleName}");
                break;
        }
    }
}
