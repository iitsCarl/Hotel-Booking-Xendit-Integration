<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Admin\Models\ListModel;
use DevCarl\Admin\Services\TrashService;
use DevCarl\Common\Services\Csrf;

class ListController extends ModuleController
{
    protected $listModel;

    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $this->listModel = new ListModel($db, $this->module, $this->moduleModel);
    }

    /**
     * List module items with columns, filters, and pagination.
     *
     * @param string $action The action to perform.
     *
     */
    public function list($action, $display = '', $render = true)
    {
        if(isset($_POST['complete_lang'])) $action = 'complete_lang';

        if ($action) {
            $this->handleAction($action);
        }

        $cols = $this->listModel->getCols();
        $filters = $this->listModel->getFilters();

        // Manage the sessions of the research : filters, searched text
        if (isset($_SESSION['module_referer']) && $_SESSION['module_referer'] !== MODULE) {
            unset($_SESSION['filters']);
            unset($_SESSION['q_search']);
        }

        // Handle the research
        if (isset($_POST['search'])) {
            if (!Csrf::verifyToken('post')) {
                http_response_code(403);
                exit('Invalid CSRF token');
            }
            $parseDate = static function ($value) {
                if (!is_string($value) || $value === '') {
                    return null;
                }
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
                    return null;
                }
                if (!checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                    return null;
                }
                // Date fields are stored at midnight UTC (FormModel).
                return gmmktime(0, 0, 0, (int) $parts[2], (int) $parts[3], (int) $parts[1]);
            };
            foreach ($filters as &$filter) {
                $fieldName = $filter->name;
            
                if (isset($_POST[$fieldName . '_start']) && isset($_POST[$fieldName . '_end'])) {
                    $value = [
                                $parseDate($_POST[$fieldName . '_start']),
                                $parseDate($_POST[$fieldName . '_end'])
                            ];
                } else {
                    $rawValue = $_POST[$fieldName] ?? '';
                    $value = is_scalar($rawValue)
                        ? mb_substr((string) $rawValue, 0, 255, 'UTF-8')
                        : '';
                    if (
                        $value !== ''
                        && is_array($filter->options)
                        && $filter->options
                        && !array_key_exists($value, $filter->options)
                    ) {
                        $value = '';
                    }
                }
                $filter->setValue($value);
            }
            unset($filter);
            $rawSearch = $_POST['q_search'] ?? '';
            $q_search = is_scalar($rawSearch)
                ? mb_substr(trim((string) $rawSearch), 0, 200, 'UTF-8')
                : '';
            $_SESSION['filters'] = $filters;
            $_SESSION['q_search'] = $q_search;
            $offset = 0;
            $_SESSION['offset'] = $offset;
        } else {
            if (isset($_SESSION['filters'])) {
                $filters = is_array($_SESSION['filters']) ? $_SESSION['filters'] : $filters;
            }
            $q_search = $_SESSION['q_search'] ?? '';
        }

        $this->listModel->setFilters($filters);
        
        // Manage the order and sorting based on user selection.
        $sortableFields = $this->listModel->getSortableFields();
        if (isset($_GET['order'])) {
            $order = (string) $_GET['order'];
        } elseif (isset($_SESSION['order']) && $_SESSION['order'] != '' && isset($_SESSION['module_referer']) && $_SESSION['module_referer'] == $this->module->name) {
            $order = $_SESSION['order'];
        } else {
            $order = $this->listModel->getOrder();
        }

        $sort = (strtolower(substr($order, -5)) == ' desc') ? 'desc' : 'asc';
        $order = trim(str_ireplace($sort, '', $order));
        if (!in_array($order, $sortableFields, true)) {
            $order = in_array('rank', $sortableFields, true) ? 'rank' : 'id';
        }

        if (isset($_GET['sort'])) {
            $sort = strtolower((string) $_GET['sort']);
        } elseif (isset($_SESSION['sort']) && $_SESSION['sort'] != '' && isset($_SESSION['module_referer']) && $_SESSION['module_referer'] == $this->module->name) {
            $sort = $_SESSION['sort'];
        } else {
            $sort = 'asc';
        }
        $sort = $sort === 'desc' ? 'desc' : 'asc';

        $sort_class = ($sort == 'asc') ? 'up' : 'down';
        $_SESSION['order'] = $order;
        $_SESSION['sort'] = $sort;

        $rsort = ($sort == 'asc') ? 'desc' : 'asc';

        // Manage the pagination based on user selection.
        if (isset($_GET['offset']) && is_numeric($_GET['offset'])) {
            $offset = max(0, min(1000000, (int) $_GET['offset']));
        } elseif (isset($_SESSION['offset']) && isset($_SESSION['module_referer']) && $_SESSION['module_referer'] == $this->module->name) {
            $offset = $_SESSION['offset'];
        } else {
            $offset = 0;
        }

        if (isset($_GET['limit']) && is_numeric($_GET['limit'])) {
            $requestedLimit = (int) $_GET['limit'];
            $limit = in_array($requestedLimit, [50, 100, 200], true) ? $requestedLimit : 50;
            $offset = 0;
        } elseif (isset($_SESSION['limit']) && isset($_SESSION['module_referer']) && $_SESSION['module_referer'] == $this->module->name) {
            $limit = $_SESSION['limit'];
        } else {
            $limit = 50;
        }

        $offset = max(0, min(1000000, (int) $offset));
        $limit = in_array((int) $limit, [50, 100, 200], true) ? (int) $limit : 50;

        $_SESSION['limit'] = $limit;
        $_SESSION['offset'] = $offset;

        // Getting items from the database
        $items = [];
        if($this->pms_db !== false) $items = $this->listModel->getItems($filters, $q_search, $order, $sort, $limit, $offset);

        foreach ($items as $i => $item) {
            $items[$i]['cols'] = $this->listModel->getColsValues($item, $i);
            if (NB_FILES > 0) $items[$i]['images'] = $this->listModel->getImagePaths($item['id']);
        }

        // Getting the total number of elements for the pagination
        $total = 0;
        if($this->pms_db !== false ) $total = $this->listModel->getTotalItems($filters, $q_search);
        $num_pages = ceil($total / $limit);

        $this->viewData = array_merge($this->viewData, [
            'languages' => $this->moduleModel->languages ?? [],
            'items' => $items,
            'cols' => $cols,
            'filters' => $filters,
            'q_search' => $q_search,
            'total' => $total,
            'limit' => $limit,
            'num_pages' => $num_pages,
            'offset' => $offset,
            'order' => $order,
            'sort' => $sort,
            'rsort' => $rsort,
            'sort_class' => $sort_class,
            'csrf_token' => Csrf::generateToken(),
            'filtersHtml' => $this->listModel->getFilterInputs(),
            'permissions' => $this->module->permissions,
            'trashEnabled' => !in_array(MODULE, ['media', 'lang'], true),
            'permanentDeleteEnabled' => MODULE === 'lang',
            'display' => $display
        ]);

        $_SESSION['module_referer'] = MODULE;

        // Render the listing
        if($render) $this->render('list', 'module', $this->module->name);
    }

    /**
     * Handle actions such as add, edit, check, uncheck, delete, etc.
     *
     * @param string $action The action to perform.
     *
     */
    protected function handleAction($action)
    {
        if ($action != '' && defined('PMS_DEMO') && PMS_DEMO == 1) {
            $action = '';
            $_SESSION['msg_error'][] = 'This action is disabled in the demo mode';
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }

        $id = $_POST['id'] ?? ($_GET['id'] ?? 0);

        if (!Csrf::verifyToken('post')) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }

        switch ($action) {
            case 'check':
            case 'uncheck':
                $this->updateStatus($this->listModel->tableName, $id, $action === 'check' ? 1 : 2);
                break;
        
            case 'check_multi':
            case 'uncheck_multi':
                $this->updateMultipleStatus($this->listModel->tableName, $action === 'check_multi' ? 1 : 2, $_POST['multiple_item'] ?? null);
                break;
        
            case 'archive':
                $this->updateStatus($this->listModel->tableName, $id, 3);
                break;
        
            case 'delete':
                $this->deleteItem($id);
                break;
        
            case 'delete_multi':
                $this->deleteMultipleItems($_POST['multiple_item'] ?? null);
                break;
        
            case 'display_home':
            case 'remove_home':
                $this->toggleHome($this->listModel->tableName, $id, $action === 'display_home' ? 1 : 0);
                break;
        
            case 'display_home_multi':
            case 'remove_home_multi':
                $this->toggleMultipleHome($this->listModel->tableName, $action === 'display_home_multi' ? 1 : 0, $_POST['multiple_item'] ?? null);
                break;
        
            case 'complete_lang':
                $this->completeLang($_POST['languages'] ?? null);
                break;
        
            case 'define_main':
                $this->defineMain($id);
                break;
        }

        $this->refresh();
    }

    /**
     * Delete an item by its ID.
     *
     * @param int $id The ID of the item to delete.
     *
     */
    protected function deleteItem($id)
    {
        if (!$this->adminContext->deleteAllowed || !$this->ownsItem($this->listModel->tableName, (int) $id)) {
            return;
        }
        if (MODULE === 'lang') {
            $result = $this->deleteLanguagePermanently($id);
            if ($result === 'success') {
                $_SESSION['msg_success'][] = $this->adminContext->texts['DELETE_SUCCESS'];
            } elseif ($result === 'protected') {
                $_SESSION['msg_error'][] = $this->adminContext->texts['LANG_DELETE_PROTECTED']
                    ?? 'The main language cannot be deleted.';
            } else {
                $_SESSION['msg_error'][] = $this->adminContext->texts['DELETE_ERROR'];
            }
            return;
        }
        if (MODULE === 'media') {
            $_SESSION['msg_error'][] = $this->adminContext->texts['TRASH_UNSUPPORTED']
                ?? 'The trash is not available for this module.';
            return;
        }

        $trash = new TrashService($this->pms_db);
        if ($trash->moveToTrash($this->module, (int) $id, (int) ($_SESSION['user']['id'] ?? 0))) {
            $_SESSION['msg_success'][] = $this->adminContext->texts['TRASH_MOVE_SUCCESS']
                ?? 'The item was moved to the trash.';
        } else {
            $_SESSION['msg_error'][] = $this->trashErrorMessage($trash->getLastError());
        }
    }

    /**
     * Set an item as the main one by its ID.
     *
     * @param int $id The ID of the item to set as main.
     *
     */
    protected function defineMain($id)
    {
        if ($this->adminContext->editAllowed) {
            $trash = new TrashService($this->pms_db);
            if ($trash->isTrashed(MODULE, (int) $id)) {
                $_SESSION['msg_error'][] = $this->adminContext->texts['TRASH_ITEM_UNAVAILABLE']
                    ?? 'This item is in the trash. Restore it before changing it.';
                return;
            }
            if ($this->listModel->defineMain($id)) {
                $_SESSION['msg_success'][] = $this->adminContext->texts['UPDATE_SUCCESS'];
            } else {
                $_SESSION['msg_error'][] = $this->adminContext->texts['UPDATE_ERROR'];
            }
        }
    }

    /**
     * Delete multiple items by their IDs.
     *
     * @param array $multiple_items The array of item IDs to delete.
     *
     */
    protected function deleteMultipleItems($multiple_items)
    {
        if (!$this->adminContext->deleteAllowed) {
            return;
        }
        if (MODULE === 'lang') {
            $success = 0;
            $failure = 0;
            $protected = false;
            foreach ($this->normalizeIds($multiple_items) as $id) {
                $result = $this->deleteLanguagePermanently($id);
                if ($result === 'success') {
                    $success++;
                } else {
                    $failure++;
                    $protected = $protected || $result === 'protected';
                }
            }
            if ($success > 0) {
                $_SESSION['msg_success'][] = sprintf(
                    $this->adminContext->texts['LANG_DELETE_MULTI_SUCCESS']
                        ?? '%d language(s) were permanently deleted.',
                    $success
                );
            }
            if ($failure > 0) {
                $_SESSION['msg_error'][] = sprintf(
                    $this->adminContext->texts['LANG_DELETE_MULTI_ERROR']
                        ?? '%d language(s) could not be deleted.',
                    $failure
                );
            }
            if ($protected) {
                $_SESSION['msg_error'][] = $this->adminContext->texts['LANG_DELETE_PROTECTED']
                    ?? 'The main language cannot be deleted.';
            }
            return;
        }
        if (MODULE === 'media') {
            $_SESSION['msg_error'][] = $this->adminContext->texts['TRASH_UNSUPPORTED']
                ?? 'The trash is not available for this module.';
            return;
        }

        $trash = new TrashService($this->pms_db);
        $success = 0;
        $failure = 0;
        foreach ($this->normalizeIds($multiple_items) as $id) {
            if (!$this->adminContext->ownsItem($this->pms_db, $this->listModel->tableName, $id)) {
                $failure++;
            } elseif ($trash->moveToTrash($this->module, $id, (int) ($_SESSION['user']['id'] ?? 0))) {
                $success++;
            } else {
                $failure++;
            }
        }
        if ($success > 0) {
            $_SESSION['msg_success'][] = sprintf(
                $this->adminContext->texts['TRASH_MOVE_MULTI_SUCCESS'] ?? '%d item(s) were moved to the trash.',
                $success
            );
        }
        if ($failure > 0) {
            $_SESSION['msg_error'][] = sprintf(
                $this->adminContext->texts['TRASH_MOVE_MULTI_ERROR'] ?? '%d item(s) could not be moved to the trash.',
                $failure
            );
        }
    }

    /**
     * Language deletion intentionally keeps its legacy permanent behaviour:
     * removing a language cascades to every translated row in the database.
     *
     * @return string success, protected or error
     */
    private function deleteLanguagePermanently($id)
    {
        $id = (int) $id;
        if (
            $id <= 0
            || $this->pms_db === false
            || $this->pms_db->inTransaction()
        ) {
            return 'error';
        }

        try {
            if (!$this->pms_db->beginTransaction()) {
                return 'error';
            }
            $stmt = $this->pms_db->prepare(
                'SELECT `main` FROM `pm_lang` WHERE `id` = :id LIMIT 1 FOR UPDATE'
            );
            if (!$stmt || !$stmt->execute([':id' => $id])) {
                $this->pms_db->rollBack();
                return 'error';
            }
            $main = $stmt->fetchColumn();
            if ($main === false) {
                $this->pms_db->rollBack();
                return 'error';
            }
            if ((int) $main === 1) {
                $this->pms_db->rollBack();
                return 'protected';
            }

            if (!$this->listModel->deleteItem($id)) {
                $this->pms_db->rollBack();
                return 'error';
            }
            if (!$this->pms_db->commit()) {
                throw new \RuntimeException('Unable to commit the language deletion.');
            }
            return 'success';
        } catch (\Throwable $exception) {
            if ($this->pms_db->inTransaction()) {
                $this->pms_db->rollBack();
            }
            error_log('Unable to permanently delete a language: ' . $exception->getMessage());
            return 'error';
        }
    }

    private function trashErrorMessage($error)
    {
        $keys = [
            'unavailable' => 'TRASH_UNAVAILABLE',
            'system_protected' => 'TRASH_PROTECTED',
            'home_protected' => 'TRASH_PROTECTED',
            'main_protected' => 'TRASH_PROTECTED',
            'self_protected' => 'TRASH_PROTECTED',
            'last_admin_protected' => 'TRASH_PROTECTED',
            'locked' => 'TRASH_LOCKED',
            'already_trashed' => 'TRASH_ALREADY',
            'item_missing' => 'TRASH_NOT_FOUND',
            'entry_missing' => 'TRASH_NOT_FOUND',
            'dependencies' => 'TRASH_DEPENDENCIES'
        ];
        $key = $keys[(string) $error] ?? 'TRASH_ACTION_ERROR';

        return $this->adminContext->texts[$key] ?? 'The item could not be moved to the trash.';
    }

    /**
     * Complete the fields of a language in the database with corresponding values from the default language.
     *
     * @param array $lang_ids The array of language IDs to complete.
     *
     */
    protected function completeLang($lang_ids)
    {
        if ($this->adminContext->allAccess) {
            $allowedLanguageIds = array_map(
                'intval',
                array_column($this->moduleModel->languages ?? [], 'id')
            );
            $languageIds = array_intersect(
                $this->normalizeIds($lang_ids, count($allowedLanguageIds) ?: 1),
                $allowedLanguageIds
            );
            foreach ($languageIds as $id_lang) {
                $this->moduleModel->completeLangModule('pm_'.MODULE, $id_lang);
            }
        }
    }
}
