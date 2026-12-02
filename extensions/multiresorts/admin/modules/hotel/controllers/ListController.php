<?php

namespace DevCarl\Admin\Modules\Hotel\Controllers;

use DevCarl\Extensions\Multiresorts\Admin\PropertyList;
use DevCarl\Extensions\Multiresorts\Admin\SingleProperty;
use DevCarl\Extensions\Multiresorts\Edition;

/**
 * The list of the properties, in Multi Resorts. Panda Resort has one: "My property" opens its form, or the form of
 * a new one while there is none yet. An action sent to the list (from its form, for instance) is still done there.
 */
class ListController extends PropertyList
{
    public function list($action, $display = '', $render = true)
    {
        if (Edition::isResort() && (string) $action === '' && empty($_POST)) {
            header('Location: module=hotel&view=form&id=' . SingleProperty::id($this->pms_db));
            exit;
        }

        return parent::list($action, $display, $render);
    }
}
