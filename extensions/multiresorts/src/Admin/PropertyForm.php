<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Admin\Controllers\FormController;
use DevCarl\Admin\Models\AdminContext;
use DevCarl\Extensions\Multiresorts\Edition;

/**
 * The form of a module whose items belong to a property (room, offer, service, tax…). In Multi Resorts, the form
 * of DevCarl CMS as it is. In Panda Resort, the field of the property is hidden and holds the property, the owners
 * are not offered (one property has none), and the form of the property loses the fields of several properties
 * (SingleProperty).
 */
class PropertyForm extends FormController
{
    public function __construct($db, $modulePath = null)
    {
        // The form reads the fields of config.xml once it starts: they are adapted before.
        $module = AdminContext::get()->currModule ?? null;
        if (Edition::isResort() && $module !== null && $module->configDom instanceof \DOMDocument) {
            SingleProperty::adaptForm($module->configDom, (string) $module->name);
        }
        parent::__construct($db, $modulePath);
    }

    public function form($action, $display = '', $autorender = true)
    {
        if (!Edition::isResort()) {
            parent::form($action, $display, $autorender);

            return;
        }
        $property = SingleProperty::id($this->pms_db);
        $_POST = SingleProperty::postedToProperty($_POST, $this->module->name, $property);
        parent::form($action, $display, false);
        foreach (SingleProperty::FIELDS as $name) {
            $field = $this->formModel->fields[$this->module->name]['fields'][$name] ?? null;
            if ($field !== null && $property > 0) {
                foreach (array_unique([0, (int) PMS_DEFAULT_LANG]) as $language) {
                    $field->setValue((string) $property, 0, $language);
                }
            }
        }
        $this->viewData['fields'] = $this->formModel->fields;
        $this->viewData['is_users_field'] = false;
        $this->beforeRender($property);
        if ($autorender) {
            $this->render('form', 'module', $this->module->name);
        }
    }

    /** What a module of Panda Resort changes in its form before it is shown. */
    protected function beforeRender(int $property): void
    {
    }
}
