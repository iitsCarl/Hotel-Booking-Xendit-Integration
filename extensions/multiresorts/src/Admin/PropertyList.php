<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Admin\Controllers\ListController;
use DevCarl\Admin\Models\AdminContext;
use DevCarl\Extensions\Multiresorts\Edition;

/**
 * The list of a module whose items belong to a property. In Multi Resorts, the list of DevCarl CMS as it is. In
 * Panda Resort, without the filter and the column of the property (SingleProperty).
 */
class PropertyList extends ListController
{
    public function __construct($db, $modulePath = null)
    {
        // The list reads its columns and filters in config.xml as it is built: they are adapted before.
        $module = AdminContext::get()->currModule ?? null;
        if (Edition::isResort() && $module !== null && $module->configDom instanceof \DOMDocument) {
            SingleProperty::adaptList($module->configDom, (string) $module->name);
        }
        parent::__construct($db, $modulePath);
    }
}
