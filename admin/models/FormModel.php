<?php

namespace DevCarl\Admin\Models;

use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\FileUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Services\UploadService;
use DevCarl\Admin\Core\Helpers;
use DevCarl\Admin\Models\DTO\ModuleFormData;
use DevCarl\Services\WidgetCatalog;
use DevCarl\Common\Services\Ownership;

class FormModel
{
    protected $pms_db;
    protected $module;
    protected $adminContext;
    protected $mediaModel;
    protected $moduleModel;
    private $legacyWidgetType = '';
    private $legacyWidgetSlot = '';
    private $pendingMediaLanguages = [];
    private $pendingLangCompletion = false;

    public $tableName;
    public $itemId = 0;
    public $languages = [];
    public $fields = [];
    public $medias = [];
    public $uploadedFiles = [];
    public $tmpFiles = [];
    public $file = [];
    public $img = [];
    public $img_label = [];
    public $file_label = [];
    public $fields_checked = true;
    public $total_lang = 1;
    public $rank = 0;
    public $old_rank = 0;
    public $home = 0;
    public $checked = 0;
    public $add_date;
    public $edit_date;
    public $publish_date;
    public $unpublish_date;
    public $users = [];
    public $hide_langs = [];
    public $show_langs = [];
    public $filesData = [];
    public $usersIn = [];
    public $usersNotIn = [];
    public $mediasCounter = [];

    /**
     * FormModel constructor. Initializes a FormModel object with the provided parameters.
     *
     * @param object $db Database connection object.
     * @param object $module The module object.
     * @param object $moduleModel The module model object.
     *
     */
    public function __construct($db, $module, $moduleModel)
    {
        $this->pms_db = $db;
        $this->module = $module;
        if (!is_string($module->name) || !preg_match('/^[a-z][a-z0-9_]*$/', $module->name)) {
            throw new \InvalidArgumentException('Invalid module name.');
        }
        $this->tableName = 'pm_' . $module->name;
        DbUtils::quoteIdentifier($this->tableName);
        $this->adminContext = AdminContext::get();
        $this->edit_date = time();
        $this->publish_date = time();
        $this->users = array($_SESSION['user']['id']);
        $this->languages = $moduleModel->languages ?? [];
        $this->mediaModel = new MediaModel($db, $this->languages);
        $this->moduleModel = $moduleModel;
        $this->total_lang = count($this->languages);
    }

    /**
     * Set data from the database for the item with the given ID.
     *
     * @param int $id The ID of the item.
     *
     */
    public function setDataFromDB($id)
    {
        $this->itemId = max(0, (int) $id);

        // An item owned through its parent stays with the owners of the parent.
        if (
            $this->itemId > 0
            && $this->pms_db !== false
            && Ownership::relation($this->tableName) !== null
            && !$this->adminContext->ownsItem($this->pms_db, $this->tableName, $this->itemId)
        ) {
            $this->leaveItem();
        }

        // Last rank selection
        if (RANKING && $this->pms_db != false) {
            $result_rank = $this->pms_db->query(
                'SELECT COALESCE(MAX(`rank`), 0) + 1 FROM ' . DbUtils::quoteIdentifier($this->tableName)
            );
            $this->rank = $result_rank ? (int) $result_rank->fetchColumn() : 1;
        }

        $fields = $this->getFields();
        if (is_null($fields)) $fields = [];
        $this->fields = $fields;

        // Getting datas in the database
        $result = $this->pms_db->prepare(
            'SELECT * FROM ' . DbUtils::quoteIdentifier($this->tableName) . ' WHERE `id` = :id'
        );
        if ($result->execute([':id' => $this->itemId])) {
            
            // Datas of the module

            foreach ($result as $row) {

                $id_lang = (MULTILINGUAL) ? $row['lang'] : 0;

                foreach ($fields[MODULE]['fields'] as $fieldName => $field) {
                    if ($field->type != 'separator') {
                        $field->setValue($row[$fieldName], 0, $id_lang);
                    }
                }

                if ($id_lang == PMS_DEFAULT_LANG || $id_lang == 0) {

                    $this->home = HOME ? $row['home'] : NULL;
                    $this->checked = VALIDATION ? $row['checked'] : NULL;
                    $this->old_rank = RANKING ? $row['rank'] : NULL;
                    $this->add_date = DATES ? $row['add_date'] : NULL;
                    if (RELEASE) {
                        $this->publish_date = $row['publish_date'];
                        $this->unpublish_date = $row['unpublish_date'];
                    } else {
                        $this->publish_date = NULL;
                        $this->unpublish_date = NULL;
                    }

                    $this->show_langs = DbUtils::dbColumnExists($this->pms_db, $this->tableName, 'show_langs') ? explode(',', $row['show_langs']) : NULL;
                    $this->hide_langs = DbUtils::dbColumnExists($this->pms_db, $this->tableName, 'hide_langs') ? explode(',', $row['hide_langs']) : NULL;

                    if (DbUtils::dbColumnExists($this->pms_db, 'pm_' . MODULE, 'users')) {
                        $users = explode(',', $row['users']);
                        $this->users = array_values(array_filter(array_unique(array_map('intval', $users)), static function ($userId) {
                            return $userId > 0;
                        }));
                        if (!in_array($_SESSION['user']['type'], array('administrator', 'manager', 'editor')) && !in_array($_SESSION['user']['id'], $users) && Ownership::relation($this->tableName) === null) {
                            $this->leaveItem();
                        }else{
                            $result_user = $this->pms_db->query('SELECT * FROM pm_user ORDER BY login');
                            if ($result_user !== false) {
                                // Only an account of the administration manages an item: a customer (registered) is
                                // not offered, and one already named owner is kept, flagged, so that it can be removed.
                                $adminRoles = AuthHandler::adminRoles();
                                foreach ($result_user as $row_user){
                                    $row_user['admin_access'] = in_array((string) $row_user['type'], $adminRoles, true) && (int) ($row_user['checked'] ?? 1) === 1;
                                    if (in_array($row_user['id'], $users)) 
                                        $this->usersIn[] = $row_user;
                                    elseif ($row_user['admin_access'])
                                        $this->usersNotIn[] = $row_user;
                                }
                            }
                        }
                    }
                }
            }
        }

        $this->preserveLegacyWidgetOptions();

        // Datas of the module's tables
        foreach ($this->fields as $tableName => $fields_table) {

            $n = 0;

            if ($tableName != MODULE) {

                $qualifiedTable = 'pm_' . $tableName;
                $fieldRef = $fields_table['table']['fieldRef'];
                $orderBy = isset($fields_table['fields']['rank'])
                    && DbUtils::dbColumnExists($this->pms_db, $qualifiedTable, 'rank')
                    ? '`rank`, `id`'
                    : '`id`';
                $result = $this->pms_db->prepare(
                    'SELECT * FROM ' . DbUtils::quoteIdentifier($qualifiedTable)
                    . ' WHERE ' . DbUtils::quoteIdentifier($fieldRef) . ' = :item_id ORDER BY ' . $orderBy
                );
                if ($result->execute([':item_id' => $this->itemId])) {
                    $prev_id = 0;
                    foreach ($result as $row) {
                        $id_lang = ($fields_table['table']['multi'] == 1 && isset($row['lang'])) ? $row['lang'] : 0;
                        if ($prev_id != 0 && $prev_id != $row['id']) $n++;
                        foreach ($fields_table['fields'] as $fieldName => $field) {
                            if ($field->type != 'separator')
                                $field->setValue($row[$fieldName], $n, $id_lang);
                        }
                        $prev_id = $row['id'];
                    }
                }
            }
            foreach ($fields_table['fields'] as $fieldName => $field) {
                if ($field->type != 'separator') {
                    $id_lang = (isset($fields_table['table']['multi']) && $fields_table['table']['multi'] == 1) ? PMS_DEFAULT_LANG : 0;
                    $inputName = $tableName.'_'.$fieldName.'_'.$id_lang;
                    if (isset($_GET[$inputName]) && empty($_POST) && is_scalar($_GET[$inputName])) {
                        $prefillValue = mb_substr((string) $_GET[$inputName], 0, 2000, 'UTF-8');
                        $field->setValue($prefillValue, $n, $id_lang);
                    }
                }
            }

            $this->setNumMaxRows($tableName);
        }
    }

    /**
     * Set file data from the database for the item with the given ID.
     *
     * @param int $id The ID of the item.
     *
     */
    public function setFilesDataFromDB($id)
    {
        $this->filesData = (NB_FILES > 0) ? $this->mediaModel->getFilesData($id) : [];
    }

    /**
     * Save the item to the database, handling add or edit actions.
     *
     * @param string $action The action to perform ('add' or 'edit').
     *
     */
    public function saveItem($action, ModuleFormData $formData)
    {
        $inputValid = true;
        $originalWidgetPlacement = $this->getWidgetPlacement();
        $readScalar = static function ($value) {
            return is_scalar($value) ? (string) $value : '';
        };

        // Getting POST values
        foreach ($this->languages as $lang_tag => $language) {

            $id_lang = $language['id'];

            foreach ($this->fields as $tableName => $fields_table) {

                foreach ($fields_table['fields'] as $fieldName => $field) {

                    if ($id_lang == PMS_DEFAULT_LANG || $field->multilingual || $id_lang == 0) {

                        $fieldName = $tableName.'_'.$fieldName.'_';
                        $fieldLanguage = $id_lang;

                        if ($tableName == MODULE)
                            $fieldName .= (MULTILINGUAL && !$field->multilingual) ? PMS_DEFAULT_LANG : $fieldLanguage;
                        else {
                            $fieldLanguage = ($fields_table['table']['multi'] == 1) ? $fieldLanguage : 0;
                            $fieldName .= ($fields_table['table']['multi'] == 1 && !$field->multilingual) ? PMS_DEFAULT_LANG : $fieldLanguage;
                        }

                        $submittedValues = $formData->arrayValue($fieldName);
                        if ($submittedValues !== null) {

                            foreach (array_slice($submittedValues, 0, 1000, true) as $index => $value) {
                                if (!ctype_digit((string) $index) || (int) $index > 999) {
                                    continue;
                                }
                                $index = (int) $index;

                                switch ($field->type) {
                                    case 'date':
                                        $date = is_array($value) ? $readScalar($value['date'] ?? '') : '';
                                        if (
                                            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dateParts)
                                            && checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
                                        ) {
                                            $date = DateUtils::gmStrtotime($date.' 00:00:00');
                                        } else {
                                            $date = false;
                                        }
                                        if (is_numeric($date) && $date !== false)
                                            $field->setValue($date, $index, $fieldLanguage);
                                        else
                                            $field->setValue(NULL, $index, $fieldLanguage);
                                        break;
                                    case 'datetime':
                                        $date = is_array($value) ? $readScalar($value['date'] ?? '') : '';
                                        $hour = is_array($value) ? $readScalar($value['hour'] ?? '') : '';
                                        $minute = is_array($value) ? $readScalar($value['minute'] ?? '') : '';
                                        if (
                                            !empty($date)
                                            && ctype_digit($hour)
                                            && ctype_digit($minute)
                                            && (int) $hour <= 23
                                            && (int) $minute <= 59
                                            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dateParts)
                                            && checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
                                        ) {
                                            $date = DateUtils::gmStrtotime($date.' '.$hour.':'.$minute.':00');
                                        } else {
                                            $date = false;
                                        }
                                        if (is_numeric($date) && $date !== false)
                                            $field->setValue($date, $index, $fieldLanguage);
                                        else
                                            $field->setValue(NULL, $index, $fieldLanguage);
                                        break;
                                    case 'password':
                                        $value = $readScalar($value);
                                        if ($value !== '' && (mb_strlen($value, 'UTF-8') < 12 || mb_strlen($value, 'UTF-8') > 1024)) {
                                            $this->addValidationError(
                                                $field,
                                                $this->adminContext->texts['PASSWORD_TOO_SHORT'],
                                                $index,
                                                $fieldLanguage
                                            );
                                            $inputValid = false;
                                            $value = '';
                                        }
                                        $value = ($value != '') ? password_hash($value, PASSWORD_DEFAULT) : '';
                                        if ($value == '') $value = $field->getValue(false, $index, $fieldLanguage);
                                        $field->setValue($value, $index, $fieldLanguage);
                                        break;
                                    case 'checkbox':
                                    case 'multiselect':
                                        $choices = [];
                                        $allowedChoices = is_array($field->options)
                                            ? array_map('strval', array_keys($field->options))
                                            : [];
                                        if (is_array($value)) {
                                            foreach (array_slice($value, 0, 1000) as $choice) {
                                                if (is_scalar($choice)) {
                                                    $choice = mb_substr((string) $choice, 0, 255, 'UTF-8');
                                                    if ($field->type === 'checkbox' && $choice === '0') {
                                                        continue;
                                                    }
                                                    if ($allowedChoices !== [] && !in_array($choice, $allowedChoices, true)) {
                                                        $this->addValidationError($field, $this->adminContext->texts['FORM_ERRORS'], $index);
                                                        $inputValid = false;
                                                        continue;
                                                    }
                                                    $choices[] = $choice;
                                                }
                                            }
                                        }
                                        $field->setValue(implode(',', $choices), $index, $fieldLanguage);
                                        break;
                                    case 'alias':
                                        $value = StrUtils::textFormat($readScalar($value));
                                        $field->setValue($value, $index, $fieldLanguage);
                                        break;
                                    default:
                                        $value = $readScalar($value);
                                        if (
                                            in_array($field->type, ['filelist', 'radio', 'select'], true)
                                            && $value !== ''
                                            && is_array($field->options)
                                        ) {
                                            $allowedOptions = array_map('strval', array_keys($field->options));
                                            if ($allowedOptions !== [] && !in_array($value, $allowedOptions, true)) {
                                                $this->addValidationError($field, $this->adminContext->texts['FORM_ERRORS'], $index);
                                                $inputValid = false;
                                                $value = '';
                                            }
                                        }
                                        $field->setValue($value, $index, $fieldLanguage);
                                        break;
                                }
                            }
                        }
                    }
                }
            }
        }

        foreach (array_keys($this->fields) as $tableName) {
            $this->setNumMaxRows($tableName);
        }

        // Remove row if (all fields = empty) and if (tableName != MODULE)
        foreach ($this->fields as $tableName => $fields_table) {
            if ($tableName != MODULE) {

                $id_lang_table = ($fields_table['table']['multi'] == 1) ? PMS_DEFAULT_LANG : 0;

                $max_rows = $this->fields[$tableName]['maxRows'];

                for ($index = 0; $index < $max_rows; $index++) {

                    $id_row = 0;
                    $rowIds = $formData->arrayValue($tableName.'_id_'.$id_lang_table);
                    if (isset($rowIds[$index]))
                        $id_row = $rowIds[$index];

                    if ($id_row == 0 || $id_row == '') {
                        if (!$this->relatedRowHasContent($fields_table, $index, $id_lang_table)) {
                            foreach ($fields_table['fields'] as $fieldName => $field) {
                                $field->removeValue($index);
                            }
                        }
                    }
                }

                $this->normalizeRelatedTableRanks($tableName);
            }
        }

        if (!$this->prepareFormBuilderFieldNames()) {
            $inputValid = false;
        }

        if (
            VALIDATION
            && $formData->has('checked')
            && in_array($formData->scalar('checked'), ['0', '1', '2', '3'], true)
        ) {
            $this->checked = (int) $formData->scalar('checked');
        }
        // The home page of the site is chosen in the list of the pages only (ModuleModel::displayHome()).
        if (
            HOME
            && $this->tableName !== ModuleModel::HOME_PAGE_TABLE
            && $formData->has('home')
            && in_array($formData->scalar('home'), ['0', '1'], true)
        ) {
            $this->home = (int) $formData->scalar('home');
        }
        if (DATES && (!is_numeric($this->add_date) || $this->add_date == 0)) $this->add_date = time();
        if (RELEASE) {
            $day = $formData->scalar('publish_date_day');
            $month = $formData->scalar('publish_date_month');
            $year = $formData->scalar('publish_date_year');
            $hour = $formData->scalar('publish_date_hour');
            $minute = $formData->scalar('publish_date_minute');
            if (
                ctype_digit((string) $day)
                && ctype_digit((string) $month)
                && ctype_digit((string) $year)
                && ctype_digit((string) $hour)
                && ctype_digit((string) $minute)
                && checkdate((int) $month, (int) $day, (int) $year)
                && (int) $hour <= 23
                && (int) $minute <= 59
            ) {
                $this->publish_date = mktime((int) $hour, (int) $minute, 0, (int) $month, (int) $day, (int) $year);
            } else {
                $this->publish_date = NULL;
            }

            $day = $formData->scalar('unpublish_date_day');
            $month = $formData->scalar('unpublish_date_month');
            $year = $formData->scalar('unpublish_date_year');
            $hour = $formData->scalar('unpublish_date_hour');
            $minute = $formData->scalar('unpublish_date_minute');
            if (
                ctype_digit((string) $day)
                && ctype_digit((string) $month)
                && ctype_digit((string) $year)
                && ctype_digit((string) $hour)
                && ctype_digit((string) $minute)
                && checkdate((int) $month, (int) $day, (int) $year)
                && (int) $hour <= 23
                && (int) $minute <= 59
            ) {
                $this->unpublish_date = mktime((int) $hour, (int) $minute, 0, (int) $month, (int) $day, (int) $year);
            } else {
                $this->unpublish_date = NULL;
            }
        }
        if (($_SESSION['user']['type'] ?? '') === 'administrator' && $formData->has('users')) {
            $this->users = $formData->value('users');
        }
        if (!is_array($this->users)) $this->users = explode(',', $this->users);

        if ($formData->has('show_langs')) $this->show_langs = $formData->value('show_langs');
        if (!is_array($this->show_langs)) $this->show_langs = explode(',', $this->show_langs);
        if ($formData->has('hide_langs')) $this->hide_langs = $formData->value('hide_langs');
        if (!is_array($this->hide_langs)) $this->hide_langs = explode(',', $this->hide_langs);

        $normalizeIds = static function (array $values) {
            $ids = [];
            foreach (array_slice($values, 0, 1000) as $value) {
                if (is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0) {
                    $ids[(int) $value] = (int) $value;
                }
            }
            return array_values($ids);
        };
        $this->users = $normalizeIds($this->users);
        $this->show_langs = $normalizeIds($this->show_langs);
        $this->hide_langs = $normalizeIds($this->hide_langs);

        $allowedLanguageIds = array_values(array_filter(array_unique(array_map(
            'intval',
            array_column($this->languages, 'id')
        )), static function ($languageId) {
            return $languageId > 0;
        }));
        $this->show_langs = array_values(array_intersect($this->show_langs, $allowedLanguageIds));
        $this->hide_langs = array_values(array_intersect($this->hide_langs, $allowedLanguageIds));
        // A language cannot be both explicitly shown and explicitly hidden.
        $this->show_langs = array_values(array_diff($this->show_langs, $this->hide_langs));

        if (DbUtils::dbColumnExists($this->pms_db, $this->tableName, 'users')) {
            $allowedUsers = [];
            $userStatement = $this->pms_db->query('SELECT `id` FROM pm_user');
            if ($userStatement !== false) {
                $allowedUsers = array_map('intval', $userStatement->fetchAll(\PDO::FETCH_COLUMN));
            }
            $this->users = array_values(array_intersect($this->users, $allowedUsers));
        }

        $fieldsValid = $this->checkFields();
        $widgetPlacementValid = $this->checkWidgetPlacement($action, $originalWidgetPlacement);
        $parentValid = $this->checkOwnedParent();
        if ($inputValid && $fieldsValid && $widgetPlacementValid && $parentValid) {

            $languagesForSave = $this->languages;
            uasort($languagesForSave, static function ($languageA, $languageB) {
                $aIsDefault = (int) ($languageA['id'] ?? 0) === (int) PMS_DEFAULT_LANG;
                $bIsDefault = (int) ($languageB['id'] ?? 0) === (int) PMS_DEFAULT_LANG;
                return $bIsDefault <=> $aIsDefault;
            });

            // Every language row and related row is written atomically. Media
            // finalization owns its own transaction and runs after the commit.
            $itemIdBeforeSave = $this->itemId;
            $rowIdSnapshots = [];
            foreach ($this->fields as $tableName => $fields_table) {
                if ($tableName != MODULE && isset($fields_table['fields']['id'])) {
                    $rowIdSnapshots[$tableName] = clone $fields_table['fields']['id'];
                }
            }
            $successCountBeforeSave = count((array) ($_SESSION['msg_success'] ?? []));
            $errorCountBeforeSave = count((array) ($_SESSION['msg_error'] ?? []));
            $this->pendingMediaLanguages = [];
            $this->pendingLangCompletion = false;

            $saved = false;
            try {
                if ($this->pms_db->inTransaction() || !$this->pms_db->beginTransaction()) {
                    throw new \RuntimeException('Unable to start the item transaction.');
                }
                $saved = $this->persistItemLanguages($action, $languagesForSave)
                    && $this->pms_db->commit();
            } catch (\Throwable $exception) {
                error_log('Module save failed for ' . $this->tableName . ': ' . $exception->getMessage());
            }

            if (!$saved) {
                if ($this->pms_db->inTransaction()) {
                    $this->pms_db->rollBack();
                }
                $this->itemId = $itemIdBeforeSave;
                foreach ($rowIdSnapshots as $tableName => $idField) {
                    $this->fields[$tableName]['fields']['id'] = $idField;
                }
                $this->pendingMediaLanguages = [];
                $this->pendingLangCompletion = false;
                // Nothing was persisted: success notices from the rolled-back
                // statements would contradict the actual database state.
                $_SESSION['msg_success'] = array_slice(
                    (array) ($_SESSION['msg_success'] ?? []),
                    0,
                    $successCountBeforeSave
                );
                if (count((array) ($_SESSION['msg_error'] ?? [])) === $errorCountBeforeSave) {
                    $_SESSION['msg_error'][] = $this->adminContext->texts['UPDATE_ERROR'];
                }
                return false;
            }

            $this->finalizePendingMedia();
            return $this->itemId;

        } else {
            $_SESSION['msg_error'][] = $this->adminContext->texts['FORM_ERRORS'];
            return false;
        }
    }

    /**
     * Write the item and its related rows for every language. The caller owns
     * the transaction; returning false rolls every statement back.
     */
    private function persistItemLanguages($action, array $languagesForSave)
    {
            foreach ($languagesForSave as $lang_tag => $language) {

                $id_lang = $language['id'];

                // Add / Edit item in the table of the module
                $data = [];
                $data['id'] = $this->itemId > 0 ? $this->itemId : null;
                $data['lang'] = $id_lang;
                $data['rank'] = $this->rank;
                $data['home'] = $this->home;
                $data['checked'] = $this->checked;
                $data['add_date'] = $this->add_date;
                $data['edit_date'] = $this->edit_date;
                $data['publish_date'] = $this->publish_date;
                $data['unpublish_date'] = $this->unpublish_date;
                $data['show_langs'] = implode(',', $this->show_langs);
                $data['hide_langs'] = implode(',', $this->hide_langs);
                $data['users'] = implode(',', $this->users);

                foreach ($this->fields[MODULE]['fields'] as $fieldName => $field){
                    $data[$fieldName] = ($field->multilingual) ? $field->getValue(false, 0, $id_lang) : $field->getValue(false, 0, PMS_DEFAULT_LANG);
                }

                if ($action == 'add' && $this->adminContext->addAllowed) {

                    $result_insert = DbUtils::dbPrepareInsert($this->pms_db, 'pm_' . MODULE, $data);

                    if (!$this->addItem($result_insert, $id_lang)) {
                        return false;
                    }

                } elseif ($action == 'edit' && $this->adminContext->editAllowed) {

                    $query_exist = 'SELECT 1 FROM ' . DbUtils::quoteIdentifier($this->tableName) . ' WHERE `id` = :id';
                    $existParams = [':id' => (int) $this->itemId];
                    if (MULTILINGUAL) {
                        $query_exist .= ' AND `lang` = :lang';
                        $existParams[':lang'] = (int) $id_lang;
                    }
                    $query_exist .= ' LIMIT 1';
                    $result_exist = $this->pms_db->prepare($query_exist);
                    if (!$result_exist || !$result_exist->execute($existParams)) {
                        error_log('Unable to read the item row of ' . $this->tableName . '.');
                        return false;
                    }

                    $data['rank'] = $this->old_rank;

                    if ($result_exist !== false) {
                        if ($result_exist->fetchColumn() !== false) {

                            $result_update = DbUtils::dbPrepareUpdate($this->pms_db, 'pm_' . MODULE, $data);

                            if (!$this->editItem($result_update, $id_lang)) {
                                return false;
                            }
                        } else {
                            $result_insert = DbUtils::dbPrepareInsert($this->pms_db, 'pm_' . MODULE, $data);

                            if (!$this->addItem($result_insert, $id_lang)) {
                                return false;
                            }
                        }
                    }
                }

                // Add / Edit items in other tables
                if (empty($_SESSION['msg_error']) && $this->itemId > 0) {

                    foreach ($this->fields as $tableName => $fields_table) {

                        if ($tableName != MODULE) {

                            $max_rows = $this->fields[$tableName]['maxRows'];

                            $id_lang_table = ($fields_table['table']['multi'] == 1) ? $id_lang : 0;
                            for ($index = 0; $index < $max_rows; $index++) {

                                if (
                                    $action == 'add'
                                    && ($id_lang_table == 0 || $id_lang_table == PMS_DEFAULT_LANG)
                                ) {
                                    $fields_table['fields']['id']->setValue(null, $index, $id_lang_table);
                                }

                                $id_row = $fields_table['fields']['id']->getValue(false, $index, $id_lang_table);
                                if (
                                    empty($id_row)
                                    && $fields_table['table']['multi'] == 1
                                    && $id_lang_table != PMS_DEFAULT_LANG
                                ) {
                                    $id_row = $fields_table['fields']['id']->getValue(
                                        false,
                                        $index,
                                        PMS_DEFAULT_LANG
                                    );
                                }
                                if (
                                    empty($id_row)
                                    && !$this->relatedRowHasContent($fields_table, $index, $id_lang_table)
                                ) {
                                    continue;
                                }

                                $data = [];
                                $data['lang'] = $id_lang_table;
                                $data[$fields_table['table']['fieldRef']] = $this->itemId;

                                foreach ($fields_table['fields'] as $fieldName => $field) {
                                    $valueLanguage = $fields_table['table']['multi'] == 1 && !$field->multilingual
                                        ? (int) PMS_DEFAULT_LANG
                                        : $id_lang_table;
                                    $data[$fieldName] = $field->getValue(false, $index, $valueLanguage);
                                }

                                if (($id_lang_table == 0 || $id_lang_table == PMS_DEFAULT_LANG) && empty($id_row) && ($this->adminContext->addAllowed)) {

                                    $result_insert = DbUtils::dbPrepareInsert($this->pms_db, 'pm_' . $tableName, $data);
                                    if ($result_insert->execute() === false) {
                                        $this->logStatementFailure($result_insert, 'pm_' . $tableName);
                                        return false;
                                    }
                                    $id_item = $this->pms_db->lastInsertId();
                                    $fields_table['fields']['id']->setValue($id_item, $index, $id_lang_table);

                                    if ($id_lang_table > 0) {
                                        foreach ($this->languages as $language) {
                                            $lang2 = $language['id'];
                                            if ($lang2 != $id_lang_table) {
                                                $fields_table['fields']['id']->setValue($id_item, $index, $lang2);
                                            }
                                        }
                                    }
                                } elseif ($id_row > 0 && ($this->adminContext->editAllowed)) {

                                    $qualifiedTable = 'pm_' . $tableName;
                                    $query_exist = 'SELECT 1 FROM ' . DbUtils::quoteIdentifier($qualifiedTable) . ' WHERE `id` = :id';
                                    $existParams = [':id' => (int) $id_row];
                                    if ($fields_table['table']['multi'] == 1) {
                                        $query_exist .= ' AND `lang` = :lang';
                                        $existParams[':lang'] = (int) $id_lang_table;
                                    }
                                    $query_exist .= ' LIMIT 1';
                                    $result_exist = $this->pms_db->prepare($query_exist);
                                    if (!$result_exist || !$result_exist->execute($existParams)) {
                                        error_log('Unable to read the related row of ' . $qualifiedTable . '.');
                                        return false;
                                    }

                                    if ($result_exist->fetchColumn() !== false) {
                                        $result_update = DbUtils::dbPrepareUpdate($this->pms_db, 'pm_'.$tableName, $data);
                                        if ($result_update->execute() === false) {
                                            $this->logStatementFailure($result_update, $qualifiedTable);
                                            return false;
                                        }
                                    } else {
                                        $result_insert = DbUtils::dbPrepareInsert($this->pms_db, 'pm_'.$tableName, $data);
                                        if ($result_insert->execute() === false) {
                                            $this->logStatementFailure($result_insert, $qualifiedTable);
                                            return false;
                                        }
                                        $fields_table['fields']['id']->setValue($id_row, $index, $id_lang_table);
                                    }
                                }
                            }
                        }
                    }
                }
            }
            return true;
    }

    /**
     * Process uploads, labels and language completion only once the item rows
     * are committed, in the same default-language-first order as the save.
     */
    private function finalizePendingMedia()
    {
        foreach (array_keys($this->pendingMediaLanguages) as $id_lang) {
            $dir = SYSBASE . 'public/medias/' . MODULE . '/tmp/' . $_SESSION['token'] . '/' . $id_lang;
            $this->uploadFiles($id_lang, $dir);
            $this->updateFileLabel($id_lang);
        }
        $this->pendingMediaLanguages = [];

        if ($this->pendingLangCompletion) {
            $this->pendingLangCompletion = false;
            $this->moduleModel->completeLang($this->itemId);
        }
    }

    private function logStatementFailure($statement, $tableName)
    {
        $errorInfo = is_object($statement) ? $statement->errorInfo() : null;
        $errorMessage = is_array($errorInfo) && isset($errorInfo[2])
            ? (string) $errorInfo[2]
            : 'unknown database error';
        error_log('Module save failed for ' . $tableName . ': ' . $errorMessage);
    }

    private function addValidationError(Field $field, $notice, $index = 0, $id_lang = null)
    {
        $field->setNotice($notice, $index, $id_lang);
    }

    /**
     * Back to the list of the module, for an item of another owner. A
     * relative "view=list" led to /admin/view=list, a page not found.
     *
     * @return never
     */
    private function leaveItem()
    {
        $_SESSION['msg_error'][] = $this->adminContext->texts['ACCESS_DENIED'] ?? 'Access denied';
        header('Location: module=' . rawurlencode(MODULE) . '&view=list');
        exit;
    }

    /**
     * An item owned through its parent is saved with a parent, else a role
     * limited to its own items would give it to every owner, or lose it.
     */
    private function checkOwnedParent()
    {
        $relation = Ownership::relation($this->tableName);
        if (
            $relation === null
            || in_array($_SESSION['user']['type'] ?? '', AdminContext::ALL_ITEMS_ROLES, true)
            || !defined('MODULE')
            || !isset($this->fields[MODULE]['fields'][$relation['column']])
        ) {
            return true;
        }

        $field = $this->fields[MODULE]['fields'][$relation['column']];
        $value = trim((string) $field->getValue(false, 0, PMS_DEFAULT_LANG));
        if ($value !== '' && $value !== '0') {
            return true;
        }
        $this->addValidationError(
            $field,
            $this->adminContext->texts['OWNER_PARENT_REQUIRED'] ?? 'Choose at least one of your items.',
            0,
            PMS_DEFAULT_LANG
        );

        return false;
    }

    private function getWidgetPlacement()
    {
        if (
            !defined('MODULE')
            || MODULE !== 'widget'
            || !isset($this->fields[MODULE]['fields']['type'], $this->fields[MODULE]['fields']['pos'])
        ) {
            return ['type' => '', 'slot' => ''];
        }

        return [
            'type' => trim((string) $this->fields[MODULE]['fields']['type']->getValue(false, 0, PMS_DEFAULT_LANG)),
            'slot' => trim((string) $this->fields[MODULE]['fields']['pos']->getValue(false, 0, PMS_DEFAULT_LANG))
        ];
    }

    /**
     * Keep safe historical widget values visible in the edit form. They are
     * accepted only while the original type/position combination is unchanged.
     */
    private function preserveLegacyWidgetOptions()
    {
        if (
            $this->itemId <= 0
            || !defined('MODULE')
            || MODULE !== 'widget'
            || !isset($this->fields[MODULE]['fields']['type'], $this->fields[MODULE]['fields']['pos'])
        ) {
            return;
        }

        $legacyLabel = $this->adminContext->texts['WIDGET_LEGACY_VALUE'] ?? 'historical value';
        foreach (['type' => 'legacyWidgetType', 'pos' => 'legacyWidgetSlot'] as $fieldName => $property) {
            $field = $this->fields[MODULE]['fields'][$fieldName];
            $value = trim((string) $field->getValue(false, 0, PMS_DEFAULT_LANG));
            if (
                $value === ''
                || !preg_match('/^[a-z0-9_-]+$/i', $value)
                || array_key_exists($value, $field->options)
            ) {
                continue;
            }

            $field->options[$value] = $value . " \u{2014} " . $legacyLabel;
            $this->{$property} = $value;
        }
    }

    private function checkWidgetPlacement($action, array $originalPlacement)
    {
        $placement = $this->getWidgetPlacement();
        if ($placement['type'] === '' || $placement['slot'] === '') {
            return true;
        }

        $unchanged = $action === 'edit'
            && $placement['type'] === ($originalPlacement['type'] ?? '')
            && $placement['slot'] === ($originalPlacement['slot'] ?? '');
        $usesLegacyType = $this->legacyWidgetType !== '' && $placement['type'] === $this->legacyWidgetType;
        $usesLegacySlot = $this->legacyWidgetSlot !== '' && $placement['slot'] === $this->legacyWidgetSlot;
        if (($usesLegacyType || $usesLegacySlot) && !$unchanged) {
            $field = $usesLegacyType
                ? $this->fields[MODULE]['fields']['type']
                : $this->fields[MODULE]['fields']['pos'];
            $this->addValidationError(
                $field,
                $this->adminContext->texts['WIDGET_LEGACY_VALUE_READ_ONLY']
                    ?? 'This historical value can only be preserved unchanged. Select an available value.',
                0,
                PMS_DEFAULT_LANG
            );

            return false;
        }

        $catalog = new WidgetCatalog();
        if ($catalog->isSlotAllowed($placement['type'], $placement['slot'])) {
            return true;
        }

        // Existing combinations remain editable until the type or position is
        // deliberately changed. This preserves historical theme integrations.
        if (
            $unchanged
        ) {
            return true;
        }

        $this->addValidationError(
            $this->fields[MODULE]['fields']['pos'],
            $this->adminContext->texts['WIDGET_SLOT_NOT_ALLOWED']
                ?? 'The selected position is not available for this widget type.',
            0,
            PMS_DEFAULT_LANG
        );

        return false;
    }

    private function normalizeRelatedTableRanks($tableName)
    {
        $fieldsTable = $this->fields[$tableName] ?? null;
        if (
            !is_array($fieldsTable)
            || !isset($fieldsTable['fields']['rank'], $fieldsTable['fields']['id'])
        ) {
            return;
        }

        $languageId = (int) (($fieldsTable['table']['multi'] ?? 0) == 1 ? PMS_DEFAULT_LANG : 0);
        $rows = [];
        for ($index = 0; $index < (int) ($fieldsTable['maxRows'] ?? 0); $index++) {
            $rowId = (int) $fieldsTable['fields']['id']->getValue(false, $index, $languageId);
            if ($rowId <= 0 && !$this->relatedRowHasContent($fieldsTable, $index, $languageId)) {
                continue;
            }

            $submittedRank = $fieldsTable['fields']['rank']->getValue(false, $index, $languageId);
            $rows[] = [
                'index' => $index,
                'rank' => is_numeric($submittedRank) && (int) $submittedRank > 0
                    ? (int) $submittedRank
                    : PHP_INT_MAX
            ];
        }

        usort($rows, static function ($left, $right) {
            $rankComparison = $left['rank'] <=> $right['rank'];
            return $rankComparison !== 0
                ? $rankComparison
                : $left['index'] <=> $right['index'];
        });

        foreach ($rows as $position => $row) {
            $fieldsTable['fields']['rank']->setValue($position + 1, $row['index'], $languageId);
        }
    }

    private function relatedRowHasContent(array $fieldsTable, $index, $languageId)
    {
        foreach ($fieldsTable['fields'] as $fieldName => $field) {
            if (
                in_array($fieldName, ['id', 'rank'], true)
                || in_array($field->type, ['hidden', 'separator'], true)
            ) {
                continue;
            }
            $valueLanguage = ($fieldsTable['table']['multi'] ?? 0) == 1 && !$field->multilingual
                ? (int) PMS_DEFAULT_LANG
                : (int) $languageId;
            $value = $field->getValue(false, $index, $valueLanguage);
            if ((is_array($value) && $value !== []) || (!is_array($value) && trim((string) $value) !== '')) {
                return true;
            }
        }
        return false;
    }

    private function prepareFormBuilderFieldNames()
    {
        if (
            MODULE !== 'form'
            || !isset(
                $this->fields['form_field']['fields']['name'],
                $this->fields['form_field']['fields']['label']
            )
        ) {
            return true;
        }

        $fieldsTable = $this->fields['form_field'];
        $nameField = $fieldsTable['fields']['name'];
        $labelField = $fieldsTable['fields']['label'];
        $languageId = (int) (($fieldsTable['table']['multi'] ?? 0) == 1 ? PMS_DEFAULT_LANG : 0);
        $names = [];
        $valid = true;

        for ($index = 0; $index < (int) ($fieldsTable['maxRows'] ?? 0); $index++) {
            if (!$this->relatedRowHasContent($fieldsTable, $index, $languageId)) {
                continue;
            }

            $label = trim((string) $labelField->getValue(false, $index, $languageId));
            $name = substr(StrUtils::textFormat($label, true, '_'), 0, 100);
            $name = trim($name, '_');
            if ($name !== '' && !preg_match('/^[a-z]/', $name)) {
                $name = substr('field_' . $name, 0, 100);
            }
            $nameField->setValue($name, $index, $languageId);

            if ($label !== '' && $name === '') {
                $this->addValidationError(
                    $labelField,
                    $this->adminContext->texts['FORM_ERRORS'],
                    $index,
                    $languageId
                );
                $valid = false;
            }
            if ($name !== '' && isset($names[$name])) {
                $this->addValidationError(
                    $labelField,
                    $this->adminContext->texts['VALUE_ALREADY_EXISTS'],
                    $index,
                    $languageId
                );
                $valid = false;
            }
            if ($name !== '') {
                $names[$name] = true;
            }
        }

        return $valid;
    }

    /**
     * Check the form fields submitted via POST.
     *
     * @return bool True if all fields are valid, false otherwise.
     */
    private function checkFields()
    {
        $valid = true;
        $seenUniqueValues = [];

        foreach ($this->fields as $tableName => $fields_table) {
            $tableIsMultilingual = $tableName == MODULE
                ? MULTILINGUAL
                : ((int) ($fields_table['table']['multi'] ?? 0) === 1);
            $defaultLang = $tableIsMultilingual ? (int) PMS_DEFAULT_LANG : 0;

            foreach ($fields_table['fields'] as $fieldName => $field) {
                $values = $field->getAllValues();

                foreach ($values as $index => $valuesByLang) {
                    $languageIds = [$defaultLang];
                    if ($field->multilingual && $tableIsMultilingual && is_array($valuesByLang)) {
                        $languageIds = array_keys($valuesByLang);
                    }

                    foreach ($languageIds as $id_lang) {
                        $id_lang = (int) $id_lang;
                        $value = $field->getValue(false, $index, $id_lang);
                        $requiredInLanguage = !$tableIsMultilingual
                            || !$field->multilingual
                            || $id_lang === $defaultLang;

                        if ($field->required && $requiredInLanguage && $value == '') {
                            $this->addValidationError($field, $this->adminContext->texts['REQUIRED_FIELD'], $index, $id_lang);
                            $valid = false;
                        }

                        switch ($field->validation) {
                            case 'mail':
                                if (!filter_var($value, FILTER_VALIDATE_EMAIL) && $value != '') {
                                    $this->addValidationError($field, $this->adminContext->texts['INVALID_EMAIL'], $index, $id_lang);
                                    $valid = false;
                                }
                                break;

                            case 'numeric':
                                if (!is_numeric($value)) {
                                    if ($value != '') {
                                        $this->addValidationError($field, $this->adminContext->texts['NUMERIC_EXPECTED'], $index, $id_lang);
                                        $valid = false;
                                    }
                                    $field->setValue(0, $index, $id_lang);
                                }
                                break;
                        }

                        if ($field->unique && $field->type !== 'id' && $value != '') {
                            $qualifiedTable = 'pm_' . $tableName;
                            $rowId = ($tableName == MODULE)
                                ? $this->itemId
                                : $fields_table['fields']['id']->getValue(false, $index, $id_lang);
                            $scopeColumn = '';
                            $scopeValue = null;
                            if (
                                $field->uniqueWith !== ''
                                && isset($fields_table['fields'][$field->uniqueWith])
                            ) {
                                $scopeField = $fields_table['fields'][$field->uniqueWith];
                                $scopeLanguage = $scopeField->multilingual ? $id_lang : PMS_DEFAULT_LANG;
                                $scopeColumn = $field->uniqueWith;
                                $scopeValue = $scopeField->getValue(false, $index, $scopeLanguage);
                            } elseif (
                                $tableName != MODULE
                                && $field->uniqueWith !== ''
                                && $field->uniqueWith === ($fields_table['table']['fieldRef'] ?? '')
                            ) {
                                $scopeColumn = $field->uniqueWith;
                                $scopeValue = (int) $this->itemId;
                            }

                            $uniqueKey = implode('|', [
                                $tableName,
                                $fieldName,
                                $id_lang,
                                (string) $scopeValue,
                                mb_strtolower((string) $value, 'UTF-8')
                            ]);
                            if (isset($seenUniqueValues[$uniqueKey])) {
                                $this->addValidationError($field, $this->adminContext->texts['VALUE_ALREADY_EXISTS'], $index, $id_lang);
                                $valid = false;
                                continue;
                            }
                            $seenUniqueValues[$uniqueKey] = true;

                            if ($this->pms_db == false) {
                                continue;
                            }

                            $query_unique = 'SELECT 1 FROM ' . DbUtils::quoteIdentifier($qualifiedTable)
                                . ' WHERE ' . DbUtils::quoteIdentifier($fieldName) . ' = :value AND `id` != :id';
                            $params = [':value' => $value, ':id' => (int) $rowId];
                            if (DbUtils::dbColumnExists($this->pms_db, $qualifiedTable, 'lang')) {
                                $query_unique .= ' AND `lang` = :lang';
                                $params[':lang'] = $id_lang;
                            }
                            if (
                                $scopeColumn !== ''
                                && DbUtils::dbColumnExists($this->pms_db, $qualifiedTable, $scopeColumn)
                            ) {
                                $query_unique .= ' AND ' . DbUtils::quoteIdentifier($scopeColumn) . ' = :unique_scope';
                                $params[':unique_scope'] = $scopeValue;
                            }
                            $query_unique .= ' LIMIT 1';
                            $res_unique = $this->pms_db->prepare($query_unique);
                            $res_unique->execute($params);
                            if ($res_unique->fetchColumn() !== false) {
                                $this->addValidationError($field, $this->adminContext->texts['VALUE_ALREADY_EXISTS'], $index, $id_lang);
                                $valid = false;
                            }
                        }
                    }
                }
            }
        }

        return $valid;
    }

    /**
     * Get fields from a DOMNodeList and return a collection of Field objects.
     *
     * @param DOMNodeList $itemList The list of DOM nodes to process.
     *
     * @return array A collection of Field objects.
     */
    private function getFieldsFromNode($itemList)
    {
        $fields = [];
                
        foreach($itemList as $item){
            
            $type = trim((string) $item->getAttribute('type'));
            $label = Helpers::getTranslation(htmlentities($item->getAttribute('label'), ENT_QUOTES, 'UTF-8'), $this->adminContext->texts);
            $name = trim((string) $item->getAttribute('name'));
            if (
                !preg_match('/^[a-z][a-z0-9_]*$/', $name)
                || !in_array($type, ['alias', 'checkbox', 'date', 'datetime', 'filelist', 'hidden', 'multiselect', 'password', 'radio', 'select', 'separator', 'text', 'textarea'], true)
            ) {
                continue;
            }
            $required = htmlentities($item->getAttribute('required'), ENT_QUOTES, 'UTF-8');
            $multilingual = htmlentities($item->getAttribute('multi'), ENT_QUOTES, 'UTF-8');
            $editor = htmlentities($item->getAttribute('editor'), ENT_QUOTES, 'UTF-8');
            $options = [];
            $optFilters = [];
            $validation = htmlentities($item->getAttribute('validation'), ENT_QUOTES, 'UTF-8');
            $unique = htmlentities($item->getAttribute('unique'), ENT_QUOTES, 'UTF-8');
            $uniqueWith = trim((string) $item->getAttribute('unique_with'));
            $comment = Helpers::getTranslation(htmlentities($item->getAttribute('comment'), ENT_QUOTES, 'UTF-8'), $this->adminContext->texts);
            $active = htmlentities($item->getAttribute('active'), ENT_QUOTES, 'UTF-8');
            $optionTable = '';
            $roles = htmlentities($item->getAttribute('roles'), ENT_QUOTES, 'UTF-8');
            if($roles == '') $roles = 'all';
            $roles = explode(',', str_replace(' ', '', $roles));
            $filterName = '';
            $itemOptions = $item->getElementsByTagName('options')->item(0);
            
            if(in_array($_SESSION['user']['type'], $roles) || in_array('all', $roles)){

                if($comment != '') $comment = str_ireplace('{currency}', PMS_DEFAULT_CURRENCY_SIGN, $comment);

                if(!empty($itemOptions)){
                    $optionList = $itemOptions->getElementsByTagName('option');
                    $optionTable = htmlentities($itemOptions->getAttribute('table'), ENT_QUOTES, 'UTF-8');
                    $fieldLabel = htmlentities($itemOptions->getAttribute('fieldlabel'), ENT_QUOTES, 'UTF-8');
                    $fieldValue = htmlentities($itemOptions->getAttribute('fieldvalue'), ENT_QUOTES, 'UTF-8');
                    $filterName = htmlentities($itemOptions->getAttribute('filtername'), ENT_QUOTES, 'UTF-8');
                    $optFilter = htmlentities($itemOptions->getAttribute('optfilter'), ENT_QUOTES, 'UTF-8');
                    
                    if($this->pms_db !== false && $optionTable != '' && $fieldLabel != '' && $fieldValue != ''){
                        if($optionList->length > 0){
                            foreach($optionList as $option)
                                $options[htmlentities($option->getAttribute('value'), ENT_QUOTES, 'UTF-8')] = htmlentities($option->nodeValue, ENT_QUOTES, 'UTF-8');
                        }
                        
                        $order = htmlentities($itemOptions->getAttribute('order'), ENT_QUOTES, 'UTF-8');
                        
                        $optionRepository = new OptionRepository($this->pms_db);
                        foreach ($optionRepository->fetch($optionTable, $fieldLabel, $fieldValue, $order, $optFilter) as $row_option) {
                            $optionValue = $row_option[$fieldValue];
                            $options[$optionValue] = OptionRepository::formatLabel($row_option, $fieldLabel);
                            if ($optFilter != '') {
                                $optFilters[$optionValue] = $row_option[$optFilter];
                            }
                        }
                        
                    }elseif($optionList->length > 0){
                        foreach($optionList as $option)
                            $options[htmlentities($option->getAttribute('value'), ENT_QUOTES, 'UTF-8')] = Helpers::getTranslation(htmlentities(str_ireplace('{currency}', PMS_DEFAULT_CURRENCY_SIGN, $option->nodeValue), ENT_QUOTES, 'UTF-8'), $this->adminContext->texts);
                    
                    }elseif($itemOptions->getElementsByTagName('min')->length == 1 && $itemOptions->getElementsByTagName('max')->length == 1){
                        $min = htmlentities($itemOptions->getElementsByTagName('min')->item(0)->nodeValue, ENT_QUOTES, 'UTF-8');
                        $max = htmlentities($itemOptions->getElementsByTagName('max')->item(0)->nodeValue, ENT_QUOTES, 'UTF-8');
                        if(is_numeric($min) && is_numeric($max)){
                            for($i = $min; $i <= $max; $i++)
                                $options[$i] = $i;
                        }
                    }
                }
                // Users may also get the administration roles of the extensions.
                if (MODULE === 'user' && $name === 'type') {
                    foreach (AuthHandler::extensionRoles() as $role => $roleLabel) {
                        $options[$role] = Helpers::getTranslation(htmlentities($roleLabel, ENT_QUOTES, 'UTF-8'), $this->adminContext->texts);
                    }
                }
                $catalogName = $itemOptions ? trim((string) $itemOptions->getAttribute('catalog')) : '';
                if ($catalogName === 'widget-slots') {
                    $options = $this->getWidgetSlotOptions($options);
                }
                if ($type == 'filelist' && $catalogName === 'widgets') {
                    $options = $this->getWidgetTypeOptions();
                } elseif($type == 'filelist'){
                    $itemOptions = $item->getElementsByTagName('options')->item(0);
                    $options = array_replace($options, self::collectPhpFileOptions(
                        self::filelistDirectories($itemOptions->getAttribute('directory'))
                    ));
                }
                $fields[$name] = new Field($name, $label, $type, $required, $validation, $options, $multilingual, $unique, $uniqueWith, $comment, $active, $editor, $optionTable, $roles, $filterName, $optFilters);
            }
        }
        return $fields;
    }

    /**
     * Directories listed by a filelist field: its pattern resolved for the
     * default and active themes and, for a theme pattern, the same
     * subdirectory of the templates of the loaded extensions.
     *
     * @param string $directoryPattern e.g. "templates/{template}/views".
     * @return string[]
     */
    private static function filelistDirectories($directoryPattern)
    {
        $directoryPattern = trim((string) $directoryPattern, '/');
        $template = preg_match('/^[a-z0-9_-]+$/i', PMS_TEMPLATE) ? PMS_TEMPLATE : 'default';
        $templateRoot = realpath(SYSBASE . 'templates');
        $directories = [];

        if ($templateRoot !== false) {
            foreach (array_unique(['default', $template]) as $candidate) {
                $relativeDirectory = str_replace('{template}', $candidate, $directoryPattern);
                $optionDirectory = realpath(SYSBASE . trim($relativeDirectory, '/'));
                if (
                    $optionDirectory !== false
                    && strpos($optionDirectory, $templateRoot . DIRECTORY_SEPARATOR) === 0
                    && is_dir($optionDirectory)
                ) {
                    $directories[] = $optionDirectory;
                }
            }
        }

        $themePrefix = 'templates/{template}/';
        if (strpos($directoryPattern, $themePrefix) === 0) {
            $subdirectory = substr($directoryPattern, strlen($themePrefix));
            foreach (UrlUtils::getExtensionTemplateRoots() as $root) {
                $extensionRoot = realpath($root);
                $optionDirectory = realpath($root . $subdirectory);
                if (
                    $extensionRoot !== false
                    && $optionDirectory !== false
                    && strpos($optionDirectory . DIRECTORY_SEPARATOR, $extensionRoot . DIRECTORY_SEPARATOR) === 0
                    && is_dir($optionDirectory)
                ) {
                    $directories[] = $optionDirectory;
                }
            }
        }

        return $directories;
    }

    private static function collectPhpFileOptions(array $directories)
    {
        $options = [];

        foreach ($directories as $directory) {
            if (!is_string($directory) || !is_dir($directory)) {
                continue;
            }
            foreach (scandir($directory) ?: [] as $entry) {
                if (preg_match('/^([a-z0-9_-]+)\.php$/i', $entry, $matches) && is_file($directory . '/' . $entry)) {
                    $options[$matches[1]] = $matches[1];
                }
            }
        }

        uksort($options, 'strnatcasecmp');
        return $options;
    }

    private function getWidgetTypeOptions()
    {
        $catalog = new WidgetCatalog();
        $options = [];
        $unavailableLabel = $this->adminContext->texts['WIDGET_INTEGRATION_UNAVAILABLE']
            ?? 'optional integration unavailable';

        foreach ($catalog->getTypes() as $type => $metadata) {
            $label = Helpers::getTranslation((string) ($metadata['label'] ?? $type), $this->adminContext->texts);
            if ($label === '' || strpos($label, '[') !== false) {
                $label = ucwords(str_replace(['_', '-'], ' ', $type));
            }
            if ($catalog->getMissingRequirements($type)) {
                $label .= " \u{2014} " . $unavailableLabel;
            }
            $options[$type] = $label;
        }

        return $options;
    }

    private function getWidgetSlotOptions(array $configuredOptions)
    {
        $catalog = new WidgetCatalog();
        if (!$catalog->hasSlotManifest()) {
            return $configuredOptions;
        }

        $slots = $catalog->getSlots();
        $warning = $this->adminContext->texts['WIDGET_SLOT_NOT_RENDERED']
            ?? 'not rendered by the current theme';
        $options = [];

        foreach ($configuredOptions as $slot => $configuredLabel) {
            $metadata = $slots[$slot] ?? null;
            $label = is_array($metadata)
                ? Helpers::getTranslation((string) ($metadata['label'] ?? $configuredLabel), $this->adminContext->texts)
                : $configuredLabel;
            if ($label === '' || strpos($label, '[') !== false) {
                $label = ucwords(str_replace(['_', '-'], ' ', $slot));
            }
            if (!is_array($metadata) || empty($metadata['rendered'])) {
                $label .= " \u{2014} " . $warning;
            }
            $options[$slot] = $label;
        }

        foreach ($slots as $slot => $metadata) {
            if (isset($options[$slot]) || empty($metadata['rendered'])) {
                continue;
            }
            $label = Helpers::getTranslation((string) ($metadata['label'] ?? $slot), $this->adminContext->texts);
            $options[$slot] = strpos($label, '[') === false
                ? $label
                : ucwords(str_replace(['_', '-'], ' ', $slot));
        }

        return $options;
    }

    /**
     * Get fields from the module configuration and return a collection of Field objects.
     *
     * @return array A collection of Field objects.
     */
    private function getFields()
    {
        $dom = $this->module->configDom;
            
        $root = $dom->getElementsByTagName('module')->item(0);
        $form = $root ? $root->getElementsByTagName('form')->item(0) : null;
        if (!$form) {
            throw new \RuntimeException('Missing module form configuration.');
        }
        
        $fields = [];
        
        $tables = $form->getElementsByTagName('table');
        foreach($tables as $table){
            $tableName = $table->getAttribute('name');
            $tableLabel = Helpers::getTranslation($table->getAttribute('label'), $this->adminContext->texts);
            $fieldRef = $table->getAttribute('fieldref');
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $tableName) || !preg_match('/^[a-z][a-z0-9_]*$/', $fieldRef)) {
                throw new \RuntimeException('Invalid related-table configuration.');
            }
            DbUtils::quoteIdentifier('pm_' . $tableName);
            DbUtils::quoteIdentifier($fieldRef);
            $multi = $table->getAttribute('multi');
            $itemList = $table->getElementsByTagName('field');
            
            $tmp_fields = [];
            $tmp_fields['id'] = new Field('id', 'ID', 'id', 0, 'numeric', null, 0, 0, '', '', 0, 0, '', 'all', '', null);
            $tmp_fields += $this->getFieldsFromNode($itemList);
            
            $fields[$tableName] = array('table' => array('tableLabel' => $tableLabel, 'fieldRef' => $fieldRef, 'multi' => $multi), 'fields' => $tmp_fields);
        }
        
        $moduleFields = [];
        foreach ($form->childNodes as $node) {
            if ($node->nodeType === XML_ELEMENT_NODE && $node->nodeName === 'field') {
                $moduleFields[] = $node;
            }
        }
        // Never mutate the shared configuration DOM while extracting fields.
        $fields = [
            MODULE => ['table' => null, 'fields' => $this->getFieldsFromNode($moduleFields)]
        ] + $fields;
        
        return $fields;
    }

    /**
     * Display a field in the form.
     *
     * @param Field $field The field object.
     * @param string $table The name of the table.
     * @param int $index The index of the field.
     * @param int $id_lang The ID of the current language.
     *
     */
    public function displayField($field, $table, $index, $id_lang)
    {
        $name = $field->name;
        $type = $field->type;
        $options = is_array($field->options) ? $field->options : [];
        $editor = $field->editor;
        $notice = $field->getNotice($index, $id_lang);
        $active = $field->active;
        $optFilters = $field->optFilters;
        $filterName = $field->filterName;
        
        $value = $field->getValue(false, $index, $id_lang);
        
        $str_active = ($active == 0) ? ' readonly="readonly"' : '';
        
        $str_filter = ($filterName != '') ? ' data-filter="'.$filterName.'_'.$id_lang.'['.$index.']"' : '';
        
        $class = '';
        if($notice != '') $class .= ' is-invalid';

        $inputdescr = $table.'_'.$name.'_'.$id_lang;
        $input_id = $inputdescr.'_'.$index;
        $inputname = $inputdescr.'['.$index.']';
                    
        switch($type){
            case 'id' :
                $numericValue = max(0, (int) $value);
                if ($numericValue > 0) echo $numericValue;
                echo '<input type="hidden"'.$str_active.' name="'.$inputname.'" id="'.$input_id.'" value="'.$numericValue.'">'."\n";
            break;
            case 'hidden' :
                echo '<input type="hidden"'.$str_active.' name="'.$inputname.'" id="'.$input_id.'" value="'.HtmlUtils::escape($value).'">'."\n";
            break;
            case 'text' :
            case 'alias' :
                echo '<input type="text"'.$str_active.' name="'.$inputname.'" id="'.$input_id.'" value="'.HtmlUtils::escape($value).'" rel="'.$inputdescr.'" class="form-control'.$class.' typeahead">'."\n";
                if(!empty($options) && $index == 0){
                    $dataset = json_encode(
                        array_values(array_map('strval', $options)),
                        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
                    );
                    echo '
                    <script>
                        var dataset_'.$inputdescr.' = new Bloodhound({
                            datumTokenizer: Bloodhound.tokenizers.whitespace,
                            queryTokenizer: Bloodhound.tokenizers.whitespace,
                            local: '.$dataset.'
                        });
                        function search_'.$inputdescr.'(q, sync){
                            if(q === \'\')
                                sync(dataset_'.$inputdescr.'.index.all());
                            else
                                dataset_'.$inputdescr.'.search(q, sync);
                        }
                        typeahead_opts[\''.$inputdescr.'\'] = {
                            name: \''.$inputdescr.'\',
                            source: search_'.$inputdescr.'
                        };
                    </script>';
                }
            break;
            case 'password' :
                echo '<div class="input-group">'
                    . '<input type="password"'.$str_active.' name="'.$inputname.'" value="" size="30" autocomplete="new-password" class="form-control pr-password'.$class.'">'
                    . '<span class="input-group-text toggle-password"></span>'
                    . '</div>'."\n";
                if ($this->itemId > 0) {
                    echo '<small class="form-text text-muted">'
                        . HtmlUtils::escape($this->adminContext->texts['PASSWORD_KEEP_EMPTY'] ?? 'Keep empty to preserve the current password.')
                        . '</small>';
                }
            break;
            case 'textarea' :
                if($editor == 1 && EDITOR_TYPE == 'builder') {
                    $pageflowClass = 'pageflow pflow-compact' . ($notice != '' ? ' is-invalid' : '');
                    echo '<div class="'.$pageflowClass.'" rel="#'.$input_id.'"></div>';
                }
                echo '<textarea name="'.$inputname.'"'.$str_active.' id="'.$input_id.'" cols="40" rows="5" class="form-control'.$class.'" data-editor="'.(int) $editor.'">'.HtmlUtils::escape($value).'</textarea>'."\n";
            break;
            case 'select' :
            case 'filelist' :
                echo '<select name="'.$inputname.'"'.$str_active.' id="'.$input_id.'" class="form-select'.$class.'"'.$str_filter.'>'."\n";
                
                $selected = ($value == '') ? ' selected="selected"' : '';
                echo '<option value=""'.$selected.'>-</option>'."\n";
                
                foreach($options as $option){
                    $key = key($options);
                    $selected = (strval($value) == strval($key)) ? ' selected="selected"' : '';
                    $rel = (is_array($optFilters) && isset($optFilters[$key])) ? ' rel="'.HtmlUtils::escape($optFilters[$key]).'"' : '';
                    echo '<option value="'.HtmlUtils::escape($key).'"'.$rel.' '.$selected.'>'.HtmlUtils::escape($options[$key]).'</option>'."\n";
                    next($options);
                }
                echo '</select>'."\n";
            break;
            case 'multiselect' :
                $size = (count($options) > 4) ? 8 : 4;
                $selected = [];
                $value = explode(',', $value);
                
                echo '<select name="'.$inputname.'_tmp[]" multiple="multiple" id="'.$input_id.'_tmp" size="'.$size.'"'.$str_active.' class="form-select'.$class.'">'."\n";
                
                foreach($options as $key => $option){
                    if((is_array($value) && !in_array($key, $value)) || (!is_array($value) && $key != $value))
                        echo '<option value="'.HtmlUtils::escape($key).'">'.HtmlUtils::escape($options[$key]).'</option>'."\n";
                }
                echo '</select>';
                
                echo '<div class="text-center">
                    <a href="#" class="btn btn-circle btn-secondary remove_option mb-2" rel="'.$input_id.'"><i class="fa fa-fw fa-arrow-left"></i></a>
                    <a href="#" class="btn btn-circle btn-secondary add_option" rel="'.$input_id.'"><i class="fa fa-fw fa-arrow-right"></i></a>
                    </div>
                    <select name="'.$inputname.'[]" multiple="multiple" id="'.$input_id.'" size="'.$size.'"'.$str_active.' class="form-select">'."\n";
                    foreach($options as $key => $option){
                        if(((is_array($value) && in_array($key, $value)) || (!is_array($value) && $key == $value)) && $key != '')
                            echo '<option value="'.HtmlUtils::escape($key).'" selected="selected">'.HtmlUtils::escape($options[$key]).'</option>'."\n";
                    }
                    echo '</select>'."\n";
            break;
            case 'checkbox' :
                foreach($options as $option){
                    $key = key($options);
                    $checked = (in_array($key, explode(',', $value))) ? ' checked="checked"' : '';     
                    $switch = (count($options) == 1) ? ' form-switch' : '';        
                    echo '<div class="form-check'.$switch.' form-check-inline"><label class="form-check-label"><input name="'.$inputname.'[]" type="checkbox"'.$str_active.' class="form-check-input'.$class.'" value="'.HtmlUtils::escape($key).'"'.$checked.'>&nbsp;'.HtmlUtils::escape($options[$key]).'</label></div>'."\n";
                    next($options);
                }
            break;
            case 'radio' :
                foreach($options as $option){
                    $key = key($options);
                    $checked = ($value == $key) ? ' checked="checked"' : '';        
                    echo '<div class="form-check form-check-inline"><label class="form-check-label"><input name="'.$inputname.'" type="radio"'.$str_active.' class="form-check-input'.$class.'" value="'.HtmlUtils::escape($key).'"'.$checked.'>&nbsp;'.HtmlUtils::escape($options[$key]).'</label></div>'."\n";
                    next($options);
                }
            break;
            case 'date' :
            case 'datetime' :
                    
                if($type == 'datetime'){
                    $date = is_numeric($value) ? gmdate('Y-m-d', $value) : '';
                    if(is_numeric($value)){
                        $hour = gmdate('H', $value);
                        $minute = gmdate('i', $value);
                    }else{
                        $hour = '';
                        $minute = 0;
                    }
                }else
                    $date = is_numeric($value) ? gmdate('Y-m-d', $value) : '';
                    
                
                echo '
                <div class="input-group">
                    <div class="input-group-text"><i class="fa fa-fw fa-calendar"></i></div>
                    <input type="text" class="form-control datepicker'.$class.'" name="'.$inputname.'[date]"'.$str_active.' value="'.$date.'">
                </div>';
                
                if($type == 'datetime'){
                    echo '&nbsp;&nbsp;<select name="'.$inputname.'[hour]"'.$str_active.' class="form-control'.$class.'"'.$str_active.'>'."\n";
                    $selected = ($hour == '') ? ' selected="selected"' : '';
                    echo '<option value=""'.$selected.'>-</option>'."\n";
                    for($i = 0; $i <= 23; $i++){
                        $selected = (strval($i) == strval($hour)) ? ' selected="selected"' : '';
                        echo '<option value="'.$i.'"'.$selected.'>'.$i.'</option>'."\n";
                    }
                    echo '</select>&nbsp;:&nbsp;'."\n";
                    
                    echo '<select name="'.$inputname.'[minute]"'.$str_active.' class="form-control'.$class.'"'.$str_active.'>'."\n";
                    $selected = ($minute == '') ? ' selected="selected"' : '';
                    echo '<option value=""'.$selected.'>-</option>'."\n";
                    for($i = 0; $i <= 59; $i++){
                        $selected = (strval($i) == strval($minute)) ? ' selected="selected"' : '';
                        $zero = ($i < 10) ? '0' : '';
                        echo '<option value="'.$i.'"'.$selected.'>'.$zero.$i.'</option>'."\n";
                    }
                    echo '</select>'."\n";
                }
            break;
        }
    }

    /**
     * Generate the class name attribute for a field.
     *
     * @param string $type The type of the field.
     * @param string $validation The validation rule for the field.
     * @param string $notice The notice message for the field.
     * @param int $id_lang The ID of the current language.
     *
     * @return string The generated class name attribute.
     */
    public function getClassAttr($type, $validation, $notice, $id_lang)
    {
        $class = '';
        if(($type == 'text' || $type == 'select') && $validation == 'numeric')
            $class .= ' numeric';
        if(($type == 'text' && $validation == 'numeric')
            || $type == 'select'
            || $type == 'filelist'
            || $type == 'multiselect'
            || $type == 'date'
            || $type == 'datetime')
            $class .= ' form-inline';
        if($notice != '')
            $class .= ' is-invalid';
        return $class;
    }

    /**
     * Set the maximum number of rows for a table in the form.
     *
     * @param string $tableName The name of the table.
     *
     */
    private function setNumMaxRows($tableName)
    {
        $maxRows = 0;
        foreach($this->fields[$tableName]['fields'] as $fieldName => $field){
            $numRows = count($field->getAllValues());
            if($numRows > $maxRows) $maxRows = $numRows;
        }
        $this->fields[$tableName]['maxRows'] = $maxRows;
    }

    /**
     * Browse the media directory and retrieve all files.
     *
     * @param string $dir The directory containing the files.
     * @param array $files The array to store the file data.
     *
     * @return array The array of file data.
     */
    public function browseFiles($dir, $files = array(), $root = null)
    {
        $rootPath = realpath($root ?? $dir);
        $dirPath = realpath($dir);
        if ($rootPath === false || $dirPath === false || !is_dir($dirPath)) {
            return $files;
        }
        $rootPrefix = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($dirPath !== $rootPath && strpos($dirPath, $rootPrefix) !== 0) {
            return $files;
        }

        $rep = opendir($dirPath);
        if ($rep !== false) {
        
            while($entry = readdir($rep)){
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dirPath . DIRECTORY_SEPARATOR . $entry;
                if (is_link($path)) {
                    continue;
                }
                if(is_dir($path)) {
                    $files = $this->browseFiles($path, $files, $rootPath);
                } else {
                    if(is_file($path)){
                        
                        $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                        if ($ext === '' || !in_array($ext, array_keys($this->adminContext->allowableExts), true)) {
                            continue;
                        }
                        $weight = FileUtils::fileSizeConvert(filesize($path));
                        $dim = @getimagesize($path);
                        
                        if(is_array($dim) && $dim[0] > 0 && $dim[1] > 0){
                            $w = $dim[0];
                            $h = $dim[1];
                        }else{
                            $w = '';
                            $h = '';
                        }
                        $filename = pathinfo($entry, PATHINFO_FILENAME);
                        
                        $files[] = array($path, $filename, $ext, $weight, $w, $h);
                    }
                }
            }
            closedir($rep);
        }
        return $files;
    }

    /**
     * Upload files and insert file records into the database.
     *
     * @param int $id_lang The ID of the current language.
     * @param string $dir The directory containing the files.
     *
     */
    public function uploadFiles($id_lang, $dir)
    {
        if($id_lang == 0 || $id_lang == PMS_DEFAULT_LANG || FILE_MULTI){

            $tokenRoot = dirname(rtrim($dir, '/\\'));
            $lockHandle = @fopen($tokenRoot . '/.upload.lock', 'c');
            if ($lockHandle === false || !flock($lockHandle, LOCK_EX)) {
                if (is_resource($lockHandle)) {
                    fclose($lockHandle);
                }
                error_log('Unable to lock the module media upload queue.');
                return;
            }

            $browsed_files = $this->browseFiles($dir);
            if (empty($browsed_files)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
                return;
            }

            $fileTable = $this->tableName . '_file';
            $quotedFileTable = DbUtils::quoteIdentifier($fileTable);
            $createdFileIds = [];
            $uploadedFilesOffset = count($this->uploadedFiles);
            $transactionStarted = false;
            $finalizationCompleted = false;

            try {
                if ($this->pms_db->inTransaction()) {
                    throw new \RuntimeException('A database transaction is already active.');
                }
                if (!$this->pms_db->beginTransaction()) {
                    throw new \RuntimeException('Unable to start the module media transaction.');
                }
                $transactionStarted = true;

                $parentSql = 'SELECT `id` FROM ' . DbUtils::quoteIdentifier($this->tableName)
                    . ' WHERE `id` = :item_id';
                $parentParams = [':item_id' => (int) $this->itemId];
                if (MULTILINGUAL) {
                    $parentSql .= ' AND `lang` = :lang';
                    $parentParams[':lang'] = (int) $id_lang;
                }
                $parentSql .= ' LIMIT 1 FOR UPDATE';
                $parentStmt = $this->pms_db->prepare($parentSql);
                if (!$parentStmt || !$parentStmt->execute($parentParams) || $parentStmt->fetchColumn() === false) {
                    throw new \RuntimeException('Unable to lock the module media scope.');
                }

                $scopeSql = '`id_item` = :item_id';
                $scopeParams = [':item_id' => (int) $this->itemId];
                if (MULTILINGUAL) {
                    $scopeSql .= ' AND `lang` = :lang';
                    $scopeParams[':lang'] = (int) $id_lang;
                }

                $countStmt = $this->pms_db->prepare(
                    'SELECT COUNT(*) FROM ' . $quotedFileTable
                    . ' WHERE ' . $scopeSql . ' AND `file` != \'\''
                );
                if (!$countStmt || !$countStmt->execute($scopeParams)) {
                    throw new \RuntimeException('Unable to count the module media files.');
                }
                $remaining = max(0, (int) NB_FILES - (int) $countStmt->fetchColumn());

                $rankStmt = $this->pms_db->prepare(
                    'SELECT COALESCE(MAX(`rank`), 0) FROM ' . $quotedFileTable . ' WHERE ' . $scopeSql
                );
                if (!$rankStmt || !$rankStmt->execute($scopeParams)) {
                    throw new \RuntimeException('Unable to read the module media rank.');
                }
                $rank = (int) $rankStmt->fetchColumn();
                $storedFiles = 0;
                $discardedForLimit = 0;
                $processingFailures = 0;

                foreach($browsed_files as $file){
                    if ($storedFiles >= $remaining) {
                        $discardedForLimit++;
                        continue;
                    }

                    $data = [];
                    $type = ($file[4] == '' && $file[5] == '') ? 'other' : 'image';

                    $data['id'] = null;
                    $data['lang'] = $id_lang;
                    $filename = basename($file[1] . '.' . $file[2]);
                    $data['file'] = $filename;
                    $data['id_item'] = $this->itemId;
                    $data['type'] = $type;
                    $data['checked'] = 1;
                    $data['home'] = 0;
                    $data['rank'] = $rank + 1;

                    $id_file = 0;
                    try {
                        $result = DbUtils::dbPrepareInsert($this->pms_db, $fileTable, $data);
                        if ($result->execute() === false) {
                            throw new \RuntimeException('Unable to insert the module media record.');
                        }

                        $id_file = (int) $this->pms_db->lastInsertId();
                        if ($id_file <= 0) {
                            throw new \RuntimeException('No module media identifier was returned.');
                        }
                        $createdFileIds[$id_file] = $id_file;

                        $success = false;
                        if($type == 'other'){
                            $destination = SYSBASE . 'public/medias/' . MODULE . '/other/' . $id_file;
                            UploadService::ensureDirectory($destination);
                            $target = $destination . '/' . $filename;
                            if(copy($file[0], $target)) {
                                chmod($target, 0644);
                                $success = true;
                            }
                        }elseif($type == 'image'){
                            $originalDirectory = SYSBASE . 'public/medias/' . MODULE . '/original/' . $id_file;
                            UploadService::ensureDirectory($originalDirectory);
                            $originalTarget = $originalDirectory . '/' . $filename;
                            if (!copy($file[0], $originalTarget)) {
                                throw new \RuntimeException('Unable to preserve the original module image.');
                            }
                            chmod($originalTarget, 0644);

                            $sizes = [['big', (int) MAX_W_BIG, (int) MAX_H_BIG]];
                            if (RESIZING == 1) {
                                $sizes[] = ['medium', (int) MAX_W_MEDIUM, (int) MAX_H_MEDIUM];
                                $sizes[] = ['small', (int) MAX_W_SMALL, (int) MAX_H_SMALL];
                            }
                            $success = true;
                            foreach ($sizes as [$size, $maxWidth, $maxHeight]) {
                                $destination = SYSBASE . 'public/medias/' . MODULE . '/' . $size . '/' . $id_file;
                                UploadService::ensureDirectory($destination);
                                if (!FileUtils::imgResize($file[0], $destination, $maxWidth, $maxHeight, null, $filename)) {
                                    $success = false;
                                    break;
                                }
                            }
                        }

                        if (!$success) {
                            throw new \RuntimeException('Unable to create the module media files.');
                        }

                        $data['id'] = $id_file;
                        $this->uploadedFiles[] = $data;
                        $rank++;
                        $storedFiles++;
                    } catch (\Throwable $exception) {
                        if (!$this->removeModuleMediaDirectories($id_file)) {
                            throw new \RuntimeException(
                                'Unable to remove incomplete module media files.',
                                0,
                                $exception
                            );
                        }
                        if ($id_file > 0) {
                            $deleteSql = 'DELETE FROM ' . $quotedFileTable . ' WHERE `id` = :id';
                            $deleteParams = [':id' => $id_file];
                            if (MULTILINGUAL) {
                                $deleteSql .= ' AND `lang` = :lang';
                                $deleteParams[':lang'] = (int) $id_lang;
                            }
                            $deleteStmt = $this->pms_db->prepare($deleteSql);
                            if (!$deleteStmt || !$deleteStmt->execute($deleteParams)) {
                                throw new \RuntimeException(
                                    'Unable to compensate the module media record.',
                                    0,
                                    $exception
                                );
                            }
                            unset($createdFileIds[$id_file]);
                        }
                        $processingFailures++;
                        error_log('Media processing failed: ' . $exception->getMessage());
                    }
                }

                if (!$this->pms_db->commit()) {
                    throw new \RuntimeException('Unable to commit the module media transaction.');
                }
                $transactionStarted = false;
                $finalizationCompleted = true;

                if ($discardedForLimit > 0) {
                    error_log('Module media limit reached; excess temporary uploads were discarded.');
                }
                if ($processingFailures > 0) {
                    $errorMessage = $this->getLanguagePrefix($id_lang)
                        . $this->adminContext->texts['UPDATE_ERROR'];
                    if (!in_array($errorMessage, $_SESSION['msg_error'], true)) {
                        $_SESSION['msg_error'][] = $errorMessage;
                    }
                }
            } catch (\Throwable $exception) {
                if ($transactionStarted && $this->pms_db->inTransaction()) {
                    $this->pms_db->rollBack();
                }
                foreach ($createdFileIds as $createdFileId) {
                    if (!$this->removeModuleMediaDirectories($createdFileId)) {
                        error_log('Unable to remove rolled-back module media files for #' . (int) $createdFileId . '.');
                    }
                }
                $this->uploadedFiles = array_slice($this->uploadedFiles, 0, $uploadedFilesOffset);
                $errorMessage = $this->getLanguagePrefix($id_lang)
                    . $this->adminContext->texts['UPDATE_ERROR'];
                if (!in_array($errorMessage, $_SESSION['msg_error'], true)) {
                    $_SESSION['msg_error'][] = $errorMessage;
                }
                error_log('Module media finalization failed: ' . $exception->getMessage());
            } finally {
                if ($finalizationCompleted) {
                    foreach ($browsed_files as $file) {
                        if (is_file($file[0])) {
                            if (!@unlink($file[0])) {
                                error_log('Unable to remove a finalized temporary module media file.');
                            }
                        }
                        if (!$this->cleanupEmptyUploadDirectories($file[0], $dir)) {
                            error_log('Unable to clean an empty temporary module media directory.');
                        }
                    }
                }
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }else{
            foreach($this->uploadedFiles as $file){
                $file['lang'] = $id_lang;
                $result = DbUtils::dbPrepareInsert($this->pms_db, 'pm_' . MODULE . '_file', $file);
                $result->execute();
            }
        }
    }

    private function removeModuleMediaDirectories($fileId)
    {
        $fileId = (int) $fileId;
        if ($fileId <= 0) {
            return true;
        }

        $success = true;
        $mediaRoot = SYSBASE . 'public/medias/' . MODULE . '/';
        foreach (['other', 'original', 'big', 'medium', 'small'] as $size) {
            $directory = $mediaRoot . $size . '/' . $fileId;
            if (!is_dir($directory)) {
                continue;
            }
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($iterator as $entry) {
                    if ($entry->isDir() && !$entry->isLink()) {
                        if (!@rmdir($entry->getPathname()) && is_dir($entry->getPathname())) {
                            $success = false;
                        }
                    } else {
                        if (!@unlink($entry->getPathname()) && file_exists($entry->getPathname())) {
                            $success = false;
                        }
                    }
                }
                if (!@rmdir($directory) && is_dir($directory)) {
                    $success = false;
                }
            } catch (\Throwable $exception) {
                $success = false;
            }
        }
        return $success;
    }

    private function cleanupEmptyUploadDirectories($filePath, $languageRoot)
    {
        try {
            $languageRoot = rtrim(str_replace('\\', '/', (string) $languageRoot), '/');
            $tokenRoot = str_replace('\\', '/', dirname($languageRoot));
            $current = str_replace('\\', '/', dirname((string) $filePath));
            if ($languageRoot === '' || $tokenRoot === '' || $current === '') {
                return false;
            }

            while ($current !== $tokenRoot
                && ($current === $languageRoot || strpos($current, $languageRoot . '/') === 0)
            ) {
                if (is_dir($current)) {
                    $entries = @scandir($current);
                    if ($entries === false || count(array_diff($entries, ['.', '..'])) > 0 || !@rmdir($current)) {
                        break;
                    }
                }
                if ($current === $languageRoot) {
                    break;
                }
                $current = str_replace('\\', '/', dirname($current));
            }
            return true;
        } catch (\Throwable $exception) {
            return false;
        }
    }

    /**
     * Insert an item into the database and handle file updates.
     *
     * @param PDOStatement $result_insert The prepared query for insertion.
     * @param int $id_lang The ID of the current language.
     *
     * @return bool True when the row was inserted and its identifier is usable.
     */
    public function addItem($result_insert, $id_lang)
    {
        $lang = $this->getLanguagePrefix($id_lang);

        try {
            $success = $result_insert->execute() !== false;
        } catch (\PDOException $exception) {
            error_log('Module insert failed for ' . $this->tableName . ': ' . $exception->getMessage());
            $_SESSION['msg_error'][] = $lang.' '.$this->adminContext->texts['UPDATE_ERROR'];
            return false;
        }

        if (!$success) {
            $errorInfo = $result_insert->errorInfo();
            $errorMessage = is_array($errorInfo) && isset($errorInfo[2])
                ? (string) $errorInfo[2]
                : 'unknown database error';
            error_log('Module insert failed for ' . $this->tableName . ': ' . $errorMessage);
            $_SESSION['msg_error'][] = $lang.' '.$this->adminContext->texts['UPDATE_ERROR'];
            return false;
        }

        if ($this->itemId == 0) {
            $this->itemId = (int) $this->pms_db->lastInsertId();
            if ($this->itemId <= 0) {
                error_log('Module insert failed for ' . $this->tableName . ': no auto-generated identifier was returned.');
                $_SESSION['msg_error'][] = $lang.' '.$this->adminContext->texts['UPDATE_ERROR'];
                return false;
            }
        }

        $_SESSION['msg_success'][] = $lang.' '.$this->adminContext->texts['ADD_SUCCESS'];

        if(NB_FILES > 0 && $this->adminContext->uploadAllowed){
            $this->pendingMediaLanguages[$id_lang] = true;
        }

        if(MODULE == 'lang') $this->pendingLangCompletion = true;

        return true;
    }

    /**
     * Update an item in the database and handle file updates.
     *
     * @param PDOStatement $result_update The prepared query for updating.
     * @param int $id_lang The ID of the current language.
     *
     */
    public function editItem($result_update, $id_lang)
    {
        $lang = $this->getLanguagePrefix($id_lang);

        $success = false;
        try {
            if ($result_update->execute() !== false) {
                $success = true;
                $_SESSION['msg_success'][] = $lang . ' ' . $this->adminContext->texts['UPDATE_SUCCESS'];
            } else {
                $this->logStatementFailure($result_update, $this->tableName);
                $_SESSION['msg_error'][] = $lang . ' ' . $this->adminContext->texts['UPDATE_ERROR'];
            }
        } catch (\PDOException $e) {
            error_log('Module update failed: ' . $e->getMessage());
            $_SESSION['msg_error'][] = $lang . ' ' . $this->adminContext->texts['UPDATE_ERROR'];
        }

        if($success && NB_FILES > 0 && $this->adminContext->uploadAllowed){
            $this->pendingMediaLanguages[$id_lang] = true;
        }

        return $success;
    }

    /**
     * Update the label of a media file in the database.
     *
     * @param int $id_lang The ID of the current language.
     *
     */
    public function updateFileLabel($id_lang)
    {
        $fileTable = $this->tableName . '_file';
        $query_file = 'SELECT `id` FROM ' . DbUtils::quoteIdentifier($fileTable) . ' WHERE `id_item` = :item_id';
        $params = [':item_id' => (int) $this->itemId];
        if(MULTILINGUAL) {
            $query_file .= ' AND `lang` = :lang';
            $params[':lang'] = (int) $id_lang;
        }

        $result_file = $this->pms_db->prepare($query_file);
        if($result_file->execute($params)){
            foreach($result_file as $row){
                
                $file_id = (int) $row['id'];
                
                if(isset($_POST['file_'.$file_id.'_'.$id_lang.'_label'])){
                    $query = 'UPDATE ' . DbUtils::quoteIdentifier($fileTable) . ' SET `label` = :label WHERE `id` = :id';
                    $updateParams = [
                        ':label' => mb_substr(trim((string) $_POST['file_'.$file_id.'_'.$id_lang.'_label']), 0, 250, 'UTF-8'),
                        ':id' => $file_id
                    ];
                    if(MULTILINGUAL) {
                        $query .= ' AND `lang` = :lang';
                        $updateParams[':lang'] = (int) $id_lang;
                    }
                    $this->pms_db->prepare($query)->execute($updateParams);
                }
            }
        }
    }

    /**
     * Delete a row from a table in the form.
     *
     * @param int $id The ID of the item.
     * @param int $id_row The ID of the row to delete.
     * @param string $table The name of the table.
     * @param string $fieldref The foreign key column name.
     *
     */
    public function deleteRow($id, $id_row, $table, $fieldref)
    {
        if (
            !is_string($table)
            || $table === MODULE
            || !isset($this->fields[$table]['table'])
            || $this->fields[$table]['table']['fieldRef'] !== $fieldref
            || (int) $id <= 0
            || (int) $id_row <= 0
        ) {
            return false;
        }

        $qualifiedTable = 'pm_' . $table;
        $stmt = $this->pms_db->prepare(
            'DELETE FROM ' . DbUtils::quoteIdentifier($qualifiedTable)
            . ' WHERE `id` = :row_id AND ' . DbUtils::quoteIdentifier($fieldref) . ' = :item_id'
        );
        return $stmt->execute([':row_id' => (int) $id_row, ':item_id' => (int) $id]);
    }

    /**
     * Set temporary files for the current session.
     *
     */
    public function setTmpFiles()
    {
        $tmpFiles = [];
        
        foreach ($this->languages as $lang) {

            if (!empty($_SESSION['msg_error']) && empty($_SESSION['msg_success'])) {
                $tmpFiles[$lang['id']] = $this->browseFiles(SYSBASE . 'public/medias/' . MODULE . '/tmp/' . $_SESSION['token'] . '/' . $lang['id']);
            }
        }
        $this->tmpFiles = $tmpFiles;
    }

    /**
     * Set the media counter for uploaded and available files.
     *
     */
    public function setMediasCounter()
    {
        $count = [];

        foreach ($this->languages as $lang) {

            $count[$lang['id']]['num_files'] = count($this->filesData[$lang['id']] ?? []);
            $count[$lang['id']]['num_uploaded'] = count($this->tmpFiles[$lang['id']] ?? []) + $count[$lang['id']]['num_files'];
            $count[$lang['id']]['max_files'] = NB_FILES - $count[$lang['id']]['num_uploaded'];
        }
        $this->mediasCounter = $count;
    }

    /**
     * Build the optional language prefix used in administration messages.
     */
    private function getLanguagePrefix($id_lang)
    {
        if (!MULTILINGUAL) {
            return '';
        }

        foreach ($this->languages as $language) {
            if ((int) ($language['id'] ?? 0) === (int) $id_lang) {
                $title = trim((string) ($language['title'] ?? ''));
                return $title === '' ? '' : $title . ' -';
            }
        }

        return '';
    }
}
