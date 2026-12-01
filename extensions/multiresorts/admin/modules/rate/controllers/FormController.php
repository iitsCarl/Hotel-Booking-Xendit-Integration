<?php

namespace Pandao\Admin\Modules\Rate\Controllers;

use Pandao\Admin\Controllers\Controller;

/**
 * Rate periods are edited from the rates screen: the generic form redirects
 * there.
 */
class FormController extends Controller
{
    public function form($action = '', $display = '')
    {
        header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=rate&view=list');
        exit;
    }
}
