<?php

namespace DevCarl\Admin\Modules\Hotel\Controllers;

use DevCarl\Extensions\Multiresorts\Admin\PropertyForm;
use DevCarl\Extensions\Multiresorts\Admin\SingleProperty;
use DevCarl\Extensions\Multiresorts\Edition;

/**
 * The form of a property. Panda Resort sells one: a second one is refused, its form opens the existing property and
 * says that Panda Multi Resorts sells several.
 */
class FormController extends PropertyForm
{
    public function form($action, $display = '', $autorender = true)
    {
        if (Edition::isResort()) {
            $requested = $_POST['id'] ?? ($_GET['id'] ?? null);
            $adding = isset($_POST['add']) || isset($_POST['add_back']) || (is_numeric($requested) && (int) $requested === 0);
            $property = SingleProperty::id($this->pms_db);
            if ($adding && $property > 0) {
                $_SESSION['msg_notice'][] = $this->adminContext->texts['MR_RESORT_ONE_PROPERTY']
                    ?? 'Panda Resort manages one property, yours. To sell several on this site, add Panda Multi Resorts: its add-on keeps your data.';
                header('Location: module=hotel&view=form&id=' . $property);
                exit;
            }
        }
        parent::form($action, $display, $autorender);
    }

    /**
     * Once the property exists, its form offers neither a new one nor a copy. "My property" opens it, without a list
     * to go back to: neither "Back to list" nor "Save and exit", with a DevCarl CMS that has AdminContext::$listAllowed
     * (after 8.2.1).
     */
    protected function beforeRender(int $property): void
    {
        if ($property > 0) {
            $this->adminContext->addAllowed = false;
        }
        if (property_exists($this->adminContext, 'listAllowed')) {
            $this->adminContext->listAllowed = false;
        }
    }
}
