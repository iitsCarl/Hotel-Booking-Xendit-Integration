<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Admin\Models\FormModel;
use DevCarl\Admin\Models\MediaModel;
use DevCarl\Admin\Models\DTO\ModuleFormData;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\FileUtils;
use DevCarl\Common\Services\UploadService;
use DevCarl\Admin\Services\EditLockService;
use DevCarl\Admin\Services\AutosaveService;
use DevCarl\Admin\Services\ActivityService;
use DevCarl\Admin\Services\TrashService;
use DevCarl\Common\Services\RedirectService;

class FormController extends ModuleController
{
    protected $formModel;
    private $autosaveService;
    private $autosaveItemKey = '';
    private $activityService;

    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $this->formModel = new FormModel($db, $this->module, $this->moduleModel);
        $this->assets['assets_css'][] = DOCBASE . 'common/js/plugins/validate-password/css/jquery.validate-password.css';
        $this->assets['assets_js'][] = DOCBASE . 'common/js/plugins/validate-password/js/jquery.validate-password.min.js';
        $mediaCss = PMS_ADMIN_FOLDER . '/assets/css/media-library.css';
        $mediaJs = PMS_ADMIN_FOLDER . '/assets/js/media-library.js';
        $this->assets['assets_css'][] = DOCBASE . $mediaCss . '?v=' . (int) @filemtime(SYSBASE . $mediaCss);
        $this->assets['assets_js'][] = DOCBASE . $mediaJs . '?v=' . (int) @filemtime(SYSBASE . $mediaJs);
        $_SESSION['redirect'] = false;
    }

    /**
     * Display the form to add or edit an item.
     *
     * @param string $action The action to perform ('add' or 'edit').
     * @param bool $autorender Whether to auto-render the form. Defaults to true.
     *
     */
    public function form($action, $display = '', $autorender = true)
    {
        $formData = new ModuleFormData($_POST);

        // Get item ID
        if (isset($_GET['id']) && is_numeric($_GET['id'])) $id = $_GET['id'];
        elseif (isset($_POST['id']) && is_numeric($_POST['id'])) $id = $_POST['id'];
        else {
            header('Location: module='. MODULE .'&view=list');
            exit;
        }
        
        $requestedFile = $_POST['file'] ?? ($_GET['file'] ?? null);
        $requestedRow = $_POST['row'] ?? ($_GET['row'] ?? null);
        $id_file = is_numeric($requestedFile) ? (int) $requestedFile : 0;
        $id_row = is_numeric($requestedRow) ? (int) $requestedRow : 0;

        // Action to perform
        $action = is_string($action) ? $action : '';
        if (isset($_POST['edit']) || isset($_POST['edit_back'])) {
            $action = 'edit';
        }
        if (isset($_POST['add']) || isset($_POST['add_back'])) {
            $action = 'add';
            $id = 0;
        }
        if ($action != '' && defined('PMS_DEMO') && PMS_DEMO == 1) {
            $action = '';
            $_SESSION['msg_error'][] = 'This action is disabled in the demo mode';
        }
        $this->action = $action;

        if ((int) $id > 0 && $this->pms_db !== false) {
            $trashService = new TrashService($this->pms_db);
            if ($trashService->isUnavailable(MODULE, (int) $id)) {
                $_SESSION['msg_error'][] = $this->adminContext->texts['TRASH_ITEM_UNAVAILABLE']
                    ?? 'This item is in the trash. Restore it before editing it.';
                header('Location: module=' . rawurlencode(MODULE) . '&view=list');
                exit;
            }
        }

        $editLock = [
            'enabled' => false,
            'owned' => true,
            'owner' => '',
            'token' => ''
        ];
        if ((int) $id > 0 && $this->adminContext->editAllowed && $this->pms_db !== false) {
            $lockKey = MODULE . ':' . (int) $id;
            // A token belongs to this rendered form, not to the whole session. This prevents
            // a delayed release beacon from deleting the lock acquired by a newer page load.
            $_SESSION['edit_lock_tokens'][$lockKey] = bin2hex(random_bytes(32));

            $lockService = new EditLockService($this->pms_db);
            $editLock['enabled'] = $lockService->isAvailable();
            $editLock['token'] = $_SESSION['edit_lock_tokens'][$lockKey];
            if ($editLock['enabled']) {
                $lockState = $lockService->acquire(
                    MODULE,
                    (int) $id,
                    (int) ($_SESSION['user']['id'] ?? 0),
                    $editLock['token']
                );
                $editLock['owned'] = (bool) $lockState['owned'];
                $editLock['owner'] = (string) $lockState['owner'];
            }
        }

        if($this->pms_db !== false ){

            $this->formModel->setDataFromDB($id);

            $this->autosaveService = new AutosaveService($this->pms_db);
            $this->activityService = new ActivityService($this->pms_db);
            if ((int) $id > 0) {
                $this->autosaveItemKey = 'item:' . (int) $id;
            } else {
                if (!isset($_SESSION['autosave_new_keys'][MODULE])
                    || !is_string($_SESSION['autosave_new_keys'][MODULE])
                    || !preg_match('/^new:[a-f0-9]{64}$/', $_SESSION['autosave_new_keys'][MODULE])
                ) {
                    $_SESSION['autosave_new_keys'][MODULE] = 'new:' . bin2hex(random_bytes(32));
                }
                $this->autosaveItemKey = $_SESSION['autosave_new_keys'][MODULE];
            }

            // Insert/update only when the permission matches the requested action.
            $maySave = ($action === 'add' && $this->adminContext->addAllowed)
                || ($action === 'edit' && $this->adminContext->editAllowed);
            if ($maySave && !$editLock['owned']) {
                $owner = $editLock['owner'] !== '' ? $editLock['owner'] : 'another user';
                $_SESSION['msg_error'][] = sprintf(
                    $this->adminContext->texts['EDIT_LOCKED_SAVE'] ?? 'This item is currently being edited by %s. Your changes were not saved.',
                    $owner
                );
            } elseif ($maySave && Csrf::verifyToken('post')) {
                $this->saveItem($action, $autorender, $formData);
            } elseif ($maySave && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
                // The submitted values are not persisted; the server-side
                // autosave, if any, remains available for restoration.
                $_SESSION['msg_error'][] = $this->adminContext->texts['BAD_TOKEN1'];
            }

            // Handle other actions
            if($editLock['owned'] && !empty($action) && $action != 'edit' && $action != 'add') $this->handleAction($action, $id, $id_row, $id_file);
        }

        $mediaSizeNotice = NB_FILES > 0
            ? $this->adminContext->texts['EXPECTED_IMAGES_SIZE'] . ' ' . MAX_W_BIG . ' x ' . MAX_H_BIG . 'px'
            : '';
        // Also used by the shared CKEditor/Pageflow media-library modal.
        $uploadLimitsNotice = $this->getUploadLimitsNotice();

        // Server-generated secret used to isolate this session's temporary files.
        if (!isset($_SESSION['upload_token']) || !is_string($_SESSION['upload_token'])) {
            $_SESSION['upload_token'] = bin2hex(random_bytes(32));
        }
        $_SESSION['token'] = $_SESSION['upload_token'];
        unset($_SESSION['uniqid'], $_SESSION['timestamp']);

        // Uploaded medias
        $default_lang = (MULTILINGUAL) ? $this->moduleModel->languages[0]['id'] ?? 0 : 0;

        $upload_allowed = $this->prepareMediasFolders();
        $this->formModel->setTmpFiles();
        $this->formModel->setFilesDataFromDb($id);
        $this->formModel->setMediasCounter();

        // Users management ?
        $is_users_field = (isset($_SESSION['user']['type']) 
            && $_SESSION['user']['type'] == 'administrator' 
            && $this->pms_db !== false && DbUtils::dbColumnExists($this->pms_db, 'pm_' . MODULE, 'users'));

        $this->viewData = array_merge($this->viewData, [
            'model' => $this->formModel,
            'languages' => $this->moduleModel->languages ?? [],
            'fields' => $this->formModel->fields,
            'filesData' => $this->formModel->filesData,
            'upload_allowed' => $upload_allowed,
            'tmpFiles' => $this->formModel->tmpFiles,
            'mediasCounter' => $this->formModel->mediasCounter,
            'mediaSizeNotice' => $mediaSizeNotice,
            'uploadLimitsNotice' => $uploadLimitsNotice,
            'csrf_token' => Csrf::generateToken(),
            'is_users_field' => $is_users_field,
            'usersIn' => $this->formModel->usersIn,
            'usersNotIn' => $this->formModel->usersNotIn,
            'directory' => $this->module->dir,
            'id' => $id,
            'display' => $display,
            'show_langs' => PMS_LANG_ENABLED && DbUtils::dbColumnExists($this->pms_db, $this->formModel->tableName, 'show_langs'),
            'hide_langs' => PMS_LANG_ENABLED && DbUtils::dbColumnExists($this->pms_db, $this->formModel->tableName, 'hide_langs'),
            'editLock' => $editLock,
            'editLocked' => $editLock['enabled'] && !$editLock['owned'],
            'autosave' => [
                'enabled' => $this->autosaveService instanceof AutosaveService
                    && $this->autosaveService->isAvailable()
                    && $editLock['owned']
                    && (((int) $id > 0 && $this->adminContext->editAllowed)
                        || ((int) $id === 0 && $this->adminContext->addAllowed)),
                'itemKey' => $this->autosaveItemKey,
                'schemaHash' => $this->moduleSchemaHash(),
                'draft' => $this->autosaveService instanceof AutosaveService
                    ? $this->autosaveService->find(MODULE, $this->autosaveItemKey)
                    : null
            ],
            'lastActivity' => $this->activityService instanceof ActivityService && (int) $id > 0
                ? $this->activityService->findLastChange(MODULE, (int) $id)
                : null,
            'db_access' => ($this->pms_db !== false)
        ]);

        // Form render
        if($autorender) $this->render('form', 'module', $this->module->name);
    }

    /**
     * Prepare the media folders for the module, create them if they do not exist, and grant write permissions.
     *
     */
    private function prepareMediasFolders()
    {
        if (NB_FILES <= 0 || !$this->adminContext->uploadAllowed) {
            return false;
        }

        $mediaPath = SYSBASE . 'public/medias/' . MODULE . '/';
        $directories = ['tmp', 'other', 'original'];
        if (RESIZING == 0 || RESIZING == 1) {
            $directories[] = 'big';
        }
        if (RESIZING == 1) {
            $directories[] = 'medium';
            $directories[] = 'small';
        }

        try {
            foreach ($directories as $directory) {
                UploadService::ensureDirectory($mediaPath . $directory);
            }
            return true;
        } catch (\Throwable $exception) {
            error_log('Unable to prepare module media directories: ' . $exception->getMessage());
            if (empty($_SESSION['redirect'])) {
                $_SESSION['msg_notice'][] = '/medias/' . MODULE . '/ '
                    . $this->adminContext->texts['NO_WRITING'];
            }
            return false;
        }
    }

    /**
     * Main method to handle actions.
     *
     * @param string $action The action to perform.
     * @param int $id The ID of the item.
     * @param int|null $id_row Optional. The ID of the row, if applicable.
     * @param int|null $id_file Optional. The ID of the file, if applicable.
     *
     */
    public function handleAction($action, $id, $id_row = null, $id_file = null)
    {
        if ($action != '' && defined('PMS_DEMO') && PMS_DEMO == 1) {
            $action = '';
            $_SESSION['msg_error'][] = 'This action is disabled in the demo mode';
        }
        
        $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($action === 'download') {
            if ($requestMethod !== 'GET') {
                http_response_code(405);
                exit('Method Not Allowed');
            }
            $this->downloadFile($id_file);
            return;
        }

        if ($requestMethod !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }
        if (!Csrf::verifyToken('post')) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }

        switch ($action) {
            case 'delete_row':
                $this->deleteRow(
                    $id,
                    $id_row,
                    $_POST['table'] ?? ($_GET['table'] ?? null),
                    $_POST['fieldref'] ?? ($_GET['fieldref'] ?? null)
                );
                break;

            case 'delete_file':
                $this->deleteFile($id_file);
                break;

            case 'delete_multi_file':
                $this->deleteMultiFiles($_POST['multiple_file'] ?? null);
                break;

            case 'check_file':
            case 'uncheck_file':
                $this->updateStatus($this->formModel->tableName . '_file', $id_file, $action === 'check_file' ? 1 : 2);
                break;

            case 'check_multi_file':
            case 'uncheck_multi_file':
            case 'check_file_multi': // Backward-compatible aliases.
            case 'uncheck_file_multi':
                $this->updateMultipleStatus(
                    $this->formModel->tableName . '_file',
                    in_array($action, ['check_multi_file', 'check_file_multi'], true) ? 1 : 2,
                    $_POST['multiple_file'] ?? []
                );
                break;

            case 'display_home_file':
            case 'remove_home_file':
                $this->toggleHome($this->formModel->tableName . '_file', $id_file, $action === 'display_home_file' ? 1 : 0);
                break;

            case 'display_home_multi_file':
            case 'remove_home_multi_file':
            case 'display_home_file_multi': // Backward-compatible aliases.
            case 'remove_home_file_multi':
                $this->toggleMultipleHome(
                    $this->formModel->tableName . '_file',
                    in_array($action, ['display_home_multi_file', 'display_home_file_multi'], true) ? 1 : 0,
                    $_POST['multiple_file'] ?? []
                );
                break;
                
        }
        
        $this->refresh();
    }

    /**
     * Download the specified file by its ID and send the appropriate headers.
     *
     * @param int $id_file The ID of the file to download.
     *
     */
    private function downloadFile($id_file)
    {
        $type = is_string($_GET['type'] ?? null) ? $_GET['type'] : '';
        if ($id_file <= 0 || !in_array($type, ['image', 'other'], true)) {
            http_response_code(404);
            exit('Not Found');
        }

        $mediaModel = new MediaModel($this->pms_db);
        $filepath = $mediaModel->getFilePath($id_file, $type);
        if (!is_string($filepath) || !is_file($filepath)) {
            http_response_code(404);
            exit('Not Found');
        }

        $filename = basename($filepath);
        $mime = FileUtils::getFileMimeType($filepath) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="download"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Content-Length: ' . (string) filesize($filepath));
        header('Cache-Control: private, no-store');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        readfile($filepath);
        exit;
    }

    // Méthode pour supprimer une ligne
    protected function deleteRow($id, $id_row, $table, $fieldref)
    {
        if ($this->adminContext->deleteAllowed && $id_row > 0 && isset($table) && isset($fieldref)) {
            if ($this->formModel->deleteRow($id, $id_row, $table, $fieldref)) {
                $_SESSION['msg_success'][] = $this->adminContext->texts['DELETE_SUCCESS'];
            } else {
                $_SESSION['msg_error'][] = $this->adminContext->texts['DELETE_ERROR'];
            }
        }
    }
    
    private function saveItem($action, $autorender, ModuleFormData $formData)
    {
        $errorCountBeforeSave = count((array) ($_SESSION['msg_error'] ?? []));
        $redirectService = null;
        $redirectSnapshot = [];

        if ($this->pms_db !== false && in_array(MODULE, ['page', 'article'], true)) {
            try {
                $redirectService = new RedirectService($this->pms_db);
                if ($redirectService->isAvailable() && $action === 'edit' && (int) $this->formModel->itemId > 0) {
                    $redirectSnapshot = $redirectService->capture(MODULE, (int) $this->formModel->itemId);
                }
            } catch (\Throwable $exception) {
                $redirectService = null;
                error_log('Unable to capture URL history: ' . $exception->getMessage());
            }
        }

        $id_item = $this->formModel->saveItem($action, $formData);

        $back = false;
        if ($formData->has('add_back')) $back = true;
        if ($formData->has('edit_back')) $back = true;

        if($id_item !== false) {
            $saveCompletedWithoutError = count((array) ($_SESSION['msg_error'] ?? [])) === $errorCountBeforeSave;

            if ($saveCompletedWithoutError && $redirectService instanceof RedirectService) {
                try {
                    if ($action === 'edit') {
                        $redirectResult = $redirectService->recordChanges(
                            MODULE,
                            (int) $id_item,
                            $redirectSnapshot
                        );
                        if (!empty($redirectResult['maintenance_skipped'])) {
                            $notice = $this->adminContext->texts['REDIRECT_SKIPPED_MAINTENANCE']
                                ?? 'The public URL was changed while maintenance mode was active. No automatic redirect was created.';
                            if (!in_array($notice, (array) ($_SESSION['msg_notice'] ?? []), true)) {
                                $_SESSION['msg_notice'][] = $notice;
                            }
                        }
                    } elseif ($action === 'add') {
                        $redirectService->forgetCurrentPaths(MODULE, (int) $id_item);
                    }
                } catch (\Throwable $exception) {
                    error_log('Unable to update URL history: ' . $exception->getMessage());
                }
            }

            if ($this->activityService instanceof ActivityService
                && $this->activityService->isAvailable()
                && $saveCompletedWithoutError
            ) {
                try {
                    $this->activityService->record(
                        MODULE,
                        (int) $id_item,
                        (int) ($_SESSION['user']['id'] ?? 0),
                        $action === 'add' ? 'create' : 'update'
                    );
                } catch (\Throwable $exception) {
                    error_log('Unable to record content activity: ' . $exception->getMessage());
                }
            }
            if ($saveCompletedWithoutError) {
                $this->afterItemSaved($action, (int) $id_item, $formData);
            }
            // saveItem() only returns an identifier once every language row is
            // committed, so the backup is no longer the sole copy of the content.
            if ($this->autosaveService instanceof AutosaveService && $this->autosaveItemKey !== '') {
                $this->autosaveService->delete(MODULE, $this->autosaveItemKey);
            }
            if ($action === 'add') {
                unset($_SESSION['autosave_new_keys'][MODULE]);
            }
        
            if ($back === true) {
                header('Location: module=' . MODULE . '&view=list');
                exit;
            } else {
                if($autorender) $this->refresh($id_item);
            }
        }
    }

    /**
     * Allow a module controller to run its own logic after a successful save
     * and before a possible redirect to the listing.
     */
    protected function afterItemSaved($action, $itemId, ModuleFormData $formData)
    {
    }

    private function moduleSchemaHash()
    {
        $configPath = rtrim((string) ($this->module->dir ?? ''), '/\\') . '/config.xml';
        if ($configPath !== '/config.xml' && is_file($configPath)) {
            $hash = hash_file('sha256', $configPath);
            if (is_string($hash)) {
                return $hash;
            }
        }
        return hash('sha256', MODULE);
    }
}
