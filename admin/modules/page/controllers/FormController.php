<?php

namespace DevCarl\Admin\Modules\Page\Controllers;

use DevCarl\Common\Utils\DbUtils;
use DevCarl\Admin\Controllers\FormController as CoreFormController;
use DevCarl\Admin\Models\DTO\ModuleFormData;

class FormController extends CoreFormController
{
    /**
     * Display the form for adding or editing an item.
     * @param string $action The action to perform (add or edit).
     * @param bool $autorender Whether to automatically render the view.
     */
    public function form($action, $display = '', $autorender = true)
    {
        parent::form($action, $display, false);

        $this->viewData['isNav'] = true;
        $activeMenuCondition = $this->activeMenuCondition();

        if (($this->action == 'add' || $this->action == 'edit') && empty($_SESSION['msg_error'])) {

            $id_item = $this->formModel->itemId;
            if($id_item > 0) $this->refresh($id_item);
        }
        
        // Check if the page is already in the navigation
        if($this->adminContext->addAllowed) {
            $result = $this->pms_db->prepare(
                "SELECT 1 FROM `pm_menu` WHERE `item_type` = 'page' AND `main` = 1 AND `id_item` = :id"
                . $activeMenuCondition
                . ' LIMIT 1'
            );
            $result->execute([':id' => (int) $this->formModel->itemId]);
            if ($result->fetchColumn() === false) {
                $this->viewData['isNav'] = false;
            }
        }
        
        $this->render('form', 'module', $this->module->name);
    }

    protected function afterItemSaved($action, $itemId, ModuleFormData $formData)
    {
        if (
            $formData->scalar('add_to_menu') !== '1'
            || !$this->adminContext->addAllowed
            || $itemId <= 0
        ) {
            return;
        }

        $nextId = null;
        $activeMenuCondition = $this->activeMenuCondition();
        $resultParent = $this->pms_db->prepare(
            "SELECT `id` FROM `pm_menu` WHERE `item_type` = 'page' AND `id_item` = :id_parent"
            . $activeMenuCondition
            . ' LIMIT 1'
        );

        $result = $this->pms_db->prepare(
            'SELECT * FROM `pm_page` WHERE `id` = :id ORDER BY `lang`'
        );
        $result->execute([':id' => $itemId]);
        foreach ($result->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $resultParent->execute([':id_parent' => (int) $row['id_parent']]);
            $parentId = $resultParent->fetchColumn();

            $data = [
                'id' => $nextId,
                'name' => $row['name'],
                'lang' => $row['lang'],
                'item_type' => 'page',
                'id_item' => $itemId,
                'id_parent' => $parentId === false ? null : (int) $parentId,
                'main' => 1,
                'footer' => 0,
                'checked' => $this->formModel->checked
            ];

            $resultInsert = DbUtils::dbPrepareInsert($this->pms_db, 'pm_menu', $data);
            if ($resultInsert->execute() === false) {
                break;
            }
            if (empty($nextId)) {
                $nextId = $this->pms_db->lastInsertId();
            }
        }
    }

    private function activeMenuCondition()
    {
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'menu', 'pm_menu');
        return $trashExclusion !== '' ? ' AND ' . $trashExclusion : '';
    }
}
