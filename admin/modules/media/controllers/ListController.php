<?php

namespace DevCarl\Admin\Modules\Media\Controllers;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;

class ListController extends ModuleController
{
    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $mediaCss = PMS_ADMIN_FOLDER . '/assets/css/media-library.css';
        $mediaJs = PMS_ADMIN_FOLDER . '/assets/js/media-library.js';
        $this->assets['assets_css'][] = DOCBASE . $mediaCss . '?v=' . (int) @filemtime(SYSBASE . $mediaCss);
        $this->assets['assets_js'][] = DOCBASE . $mediaJs . '?v=' . (int) @filemtime(SYSBASE . $mediaJs);
    }

    public function list($action = '', $display = '')
    {
        $folderId = max(0, (int) ($_GET['folder'] ?? 0));
        $this->viewData = array_merge($this->viewData, [
            'folderId' => $folderId,
            'uploadLimitsNotice' => $this->getUploadLimitsNotice(),
            'csrf_token' => Csrf::generateToken(),
            'display' => $display
        ]);
        $this->render('list', 'module', $this->module->name);
    }
}
