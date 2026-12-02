<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Admin\Models\AdminContext;
use DevCarl\Admin\Core\Helpers;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\UploadService;
use DevCarl\Common\Utils\FileUtils;

class Controller
{
    protected $pms_db;  
    protected $viewData = [];
    protected $modulePath;
    protected $adminContext;
    protected $assets;

    public function __construct($db, $modulePath = null)
    {
        $this->pms_db = $db;
        $this->assets = ['assets_css' => [], 'assets_js' => []];
        $this->adminContext = AdminContext::get();
        $this->modulePath = $modulePath;
    }

    /**
     * Build the shared upload-limit notice displayed next to upload controls.
     */
    protected function getUploadLimitsNotice()
    {
        $limits = UploadService::getUploadLimits();
        $formatLimit = static function ($bytes) {
            return $bytes > 0 ? FileUtils::fileSizeConvert($bytes) : '∞';
        };
        $template = $this->adminContext->texts['UPLOAD_LIMITS_NOTICE']
            ?? 'Effective maximum per file: %s. Server limits: file %s, request %s.';

        return sprintf(
            $template,
            $formatLimit($limits['effective_max']),
            $formatLimit($limits['server_file_max']),
            $formatLimit($limits['server_request_max'])
        );
    }
    
    /**
     * Load and render a system or module view with partials.
     *
     * @param string $view View file to load.
     * @param string $type 'system' or 'module'. Defaults to 'system'.
     * @param string|null $moduleName Module name if applicable. Defaults to null.
     * 
     */
    public function render($view, $type = 'system', $moduleName = null)
    {
        $this->viewData['action'] = '';
        $this->viewData['adminContext'] = AdminContext::get();
        $this->viewData['csrf_token'] = $this->viewData['csrf_token'] ?? Csrf::generateToken();
        
        extract($this->viewData);
        extract($this->assets);
        
        if ($type === 'system') {
            
            switch ($view) {
                case 'login' : $title = $adminContext->texts['LOGIN'];
                break;
                case 'dashboard' : $title = $adminContext->texts['DASHBOARD'];
                break;
                case 'settings' : $title = $adminContext->texts['SETTINGS'];
                break;
                case 'trash' : $title = $adminContext->texts['TRASH'] ?? 'Trash';
                break;
                case 'diagnostic' : $title = $adminContext->texts['DIAGNOSTIC'] ?? 'Diagnostic';
                break;
                case 'import' : $title = $adminContext->texts['IMPORT_TITLE'] ?? 'Import a DevCarl CMS 7 site';
                break;
                case 'extensions' :
                case 'extension_settings' : $title = $adminContext->texts['EXTENSIONS'] ?? 'Extensions';
                break;
                default : $title = '';
                break;
            }
            define("TITLE_ELEMENT", $title);
            
            $viewPath = ($view == 'setup') ? __DIR__ . '/../../setup/views/' . $view . '.php' : __DIR__ . '/../../'. PMS_ADMIN_FOLDER .'/views/' . $view . '.php';
            
        } elseif ($type === 'module' && $moduleName !== null) {
            // Extension modules live outside admin/modules/.
            $module = $this->adminContext->getModule($moduleName);
            $moduleDir = $module
                ? rtrim(str_replace('\\', '/', (string) $module->dir), '/') . '/'
                : $this->modulePath . $moduleName . '/';
            $viewPath = $moduleDir . 'views/' . $view . '.php';
            
            if (!is_file($viewPath))
                $viewPath = __DIR__ . '/../modules/default/views/' . $view . '.php';

            $headPaths = [__DIR__ . '/../modules/default/views/partials/head_' . $view . '.php'];

            $headModulePath = $moduleDir . 'views/partials/head_' . $view . '.php';
            if (is_file($headModulePath))
                $headPaths[] = $headModulePath;

        } else {
            Helpers::err404('Invalid view or module');
            return;
        }
        
        if (is_file($viewPath)) {
            $partialPath = __DIR__ . '/../../'. PMS_ADMIN_FOLDER .'/views/partials/';
            require_once $partialPath . 'head.php';

            if($type == 'module' && !empty($headPaths)) {
                foreach ($headPaths as $path)
                    if(is_file($path)) require_once $path;
            }

            if($view != 'login' && $view != 'setup') require_once $partialPath . 'header.php';
            require_once $viewPath;
            if($view != 'login' && $view != 'setup') require_once $partialPath . 'footer.php';

        } else {
            Helpers::err404('View ' . $view . ' not found');
        }

        $_SESSION['redirect'] = false;
        $_SESSION['msg_error'] = array();
        $_SESSION['msg_success'] = array();
        $_SESSION['msg_notice'] = array();
    }
}
