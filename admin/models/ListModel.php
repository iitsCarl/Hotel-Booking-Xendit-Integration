<?php

namespace DevCarl\Admin\Models;

use DevCarl\Admin\Core\Helpers;
use DevCarl\Common\Services\Ownership;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\HtmlUtils;

class ListModel
{
    /** Name of the filter of the owners, offered to the roles that see every item. */
    public const OWNERS_FILTER = 'owners';

    protected $pms_db;
    protected $module;
    protected $cols;
    protected $filters;
    protected $adminContext;
    protected $moduleModel;
    protected $relatedRows = [];
    protected $imagePathsByItem = [];

    public $tableName;

    /**
     * ListModel constructor. Initializes a ListModel object with the provided parameters.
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
        $this->cols = $this->getCols();
        $this->filters = $this->getFilters();
        $this->moduleModel = $moduleModel;
    }

    /**
     * Get the columns defined in the module configuration file.
     *
     * @return array A collection of Column objects.
     */
    public function getCols()
    {
        $dom = $this->module->configDom;
        
        $root = $dom->getElementsByTagName('module')->item(0);
        $list = $root->getElementsByTagName('list')->item(0);
        $itemList = $list->getElementsByTagName('col');

        $columns = array();
        
        foreach ($itemList as $item){
            
            $label = Helpers::getTranslation($item->getAttribute('label'), $this->adminContext->texts);
            $name = $item->getAttribute('name');
            $type = htmlentities($item->getAttribute('type'), ENT_QUOTES, 'UTF-8');
            $link = $item->getAttribute('link');
            $table = $item->getAttribute('table');
            $fieldRef = $item->getAttribute('fieldref');
            $fieldValue = $item->getAttribute('fieldvalue');

            if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                continue;
            }
            if ($table !== '') {
                if (
                    !preg_match('/^pm_[a-z][a-z0-9_]*$/', $table)
                    || !preg_match('/^[a-z][a-z0-9_]*$/', $fieldRef)
                    || $fieldValue === ''
                    || !DbUtils::dbTableExists($this->pms_db, $table)
                ) {
                    error_log('Ignoring an invalid related column in an administration module.');
                    continue;
                }
            }
            
            $caseValues = array();
            $itemValues = $item->getElementsByTagName('values')->item(0);
            if(!empty($itemValues)){
                $valueList = $itemValues->getElementsByTagName('value');
                if($valueList->length > 0){
                    foreach($valueList as $value)
                        $caseValues[htmlentities($value->getAttribute('case'), ENT_QUOTES, 'UTF-8')] = Helpers::getTranslation($value->nodeValue, $this->adminContext->texts);
                }
            }
            
            if($fieldValue != '' && $table != '') $key = $table.'.'.$fieldValue; else $key = $name;
            
            $columns[$key] = new Column($name, $label, $type, $link, $table, $fieldRef, $fieldValue, $caseValues);
        }
        return $columns;
    }
    
    /**
     * Set and return the values of columns based on the current database row.
     *
     * @param array $row The current row in the database.
     * @param int $i The index of the current row.
     *
     * @return array A collection of Column objects.
     */
    public function getColsValues($row, $i)
    {
        foreach($this->cols as $col){
            $table = $col->table;
            $colname = $col->name;

            if($table != ''){
                $value = $row[$colname] ?? '';
                
                if($this->pms_db !== false && DbUtils::dbTableExists($this->pms_db, $table)){
                    
                    if(preg_match('/.*(int).*/i', DbUtils::dbColumnType($this->pms_db, $table, $col->fieldRef)) === false || !empty($value)){
                        
                        if($value == 0) $value = '-';
                        else{
                            $ids = array_filter(array_map('intval', explode(',', (string) $value)), function ($id) {
                                return $id > 0;
                            });
                            $relationKey = $this->relationKey($col);
                            $rows = [];
                            foreach ($ids as $id) {
                                if (isset($this->relatedRows[$relationKey][$id])) {
                                    $rows[] = $this->relatedRows[$relationKey][$id];
                                }
                            }
                            if (!array_key_exists($relationKey, $this->relatedRows) && $ids) {
                                $rows = (new OptionRepository($this->pms_db))->fetchByIds($table, $col->fieldRef, $ids);
                            }
                            if($rows){
                                $value = '';
                                $nb_values = count($rows);
                                
                                foreach($rows as $j => $row_table){
                                    $value .= OptionRepository::formatLabel($row_table, $col->fieldValue);
                                    if($j+1 < $nb_values) $value .= ', ';
                                }
                            }
                        }
                    }
                } else {
                    $value = '';
                }
            }else{

                $arr_colname = preg_split('/([^a-z0-9_]+)/i', $colname);
                $lgt1 = count($arr_colname);
                
                if($lgt1 > 1){
                    $arr_seps = array_values(array_filter(preg_split('/([a-z0-9_]+)/i', $colname)));
                    $value = '';
                    $n1 = 0;
                    foreach($arr_colname as $str_colname){

                        $curr_value = $row[$str_colname] ?? '';
                        
                        if(!is_null($curr_value) && $curr_value != '' && isset($arr_seps[$n1-1])) $value .= $arr_seps[$n1-1].$curr_value;
                        else $value .= $curr_value;
                        
                        $n1++;
                    }
                }else{
                    $value = $row[$colname] ?? '';
                    if(!is_null($value)){
                        switch($col->type){
                            // An optional date left empty shows an empty cell.
                            case 'date' :
                                $value = is_numeric($value) ? DateUtils::strftime(PMS_DATE_FORMAT, (int) $value, true) : '';
                            break;
                            case 'datetime' :
                                $value = is_numeric($value) ? DateUtils::strftime(PMS_DATE_FORMAT.' '.PMS_TIME_FORMAT, (int) $value, true) : '';
                            break;
                            case 'price' :
                                $value = StrUtils::formatPrice($value, PMS_DEFAULT_CURRENCY_SIGN, PMS_DEFAULT_CURRENCY_CODE);
                            break;
                            case 'case' :
                                $value = $col->getCaseValue($value);
                            break;
                            default :
                                $value = preg_replace('/\s\s+/', ' ', preg_replace('/([\n\r])/', ' ', $value));
                            break;
                        }
                        $value = StrUtils::strtrunc($value, 50);
                    }else
                        $value = '';
                }
            }
            if(!empty($col->link)) {
                $href = HtmlUtils::sanitizeUrl(str_replace('{id}', (int) ($row['id'] ?? 0), $col->link));
                $value = '<a href="' . HtmlUtils::escape($href) . '"><b>' . HtmlUtils::escape($value) . '</b></a>';
            }
            $col->setValue($i, $value);
        }
        return $this->cols;
    }

    /**
     * Set the values of the filters defined in the module configuration file.
     *
     * @param array A collection of Filter objects.
     */
    public function setFilters($filters)
    {
        $this->filters = $filters;
    }

    /**
     * Get the filters defined in the module configuration file.
     *
     * @return array A collection of Filter objects.
     */
    public function getFilters()
    {
        $dom = $this->module->configDom;
        
        $root = $dom->getElementsByTagName('module')->item(0);
        $list = $root->getElementsByTagName('list')->item(0);
        $itemList = $list->getElementsByTagName('filter');

        $filters = array();
        
        foreach($itemList as $item){
            
            $label = Helpers::getTranslation($item->getAttribute('label'), $this->adminContext->texts);
            $name = $item->getAttribute('name');
            $type = htmlentities($item->getAttribute('type'), ENT_QUOTES, 'UTF-8');
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                continue;
            }
            $options = array();
            $optFilters = array();
            $optionList = null;
            $optionTable = '';
            $order = '';
            $filterName = '';
            
            $itemOptions = $item->getElementsByTagName('options')->item(0);
            if(!empty($itemOptions)) {
                $optionList = $itemOptions->getElementsByTagName('option');
                $optionTable = htmlentities($itemOptions->getAttribute('table'), ENT_QUOTES, 'UTF-8');
                $fieldLabel = htmlentities($itemOptions->getAttribute('fieldlabel'), ENT_QUOTES, 'UTF-8');
                $fieldValue = htmlentities($itemOptions->getAttribute('fieldvalue'), ENT_QUOTES, 'UTF-8');
                $filterName = htmlentities($itemOptions->getAttribute('filtername'), ENT_QUOTES, 'UTF-8');
                $optFilter = htmlentities($itemOptions->getAttribute('optfilter'), ENT_QUOTES, 'UTF-8');

                if($optionTable != '' && $fieldLabel != '' && $fieldValue != ''){
                    if($optionList->length > 0){
                        foreach($optionList as $option)
                            $options[htmlentities($option->getAttribute('value'), ENT_QUOTES, 'UTF-8')] = Helpers::getTranslation($option->nodeValue, $this->adminContext->texts);
                    }
                    $order = htmlentities($itemOptions->getAttribute('order'), ENT_QUOTES, 'UTF-8');
                    $optionRepository = new OptionRepository($this->pms_db);
                    foreach ($optionRepository->fetch($optionTable, $fieldLabel, $fieldValue, $order, $optFilter) as $row_option) {
                            $optionValue = $row_option[$fieldValue];
                            $options[$optionValue] = OptionRepository::formatLabel($row_option, $fieldLabel);
                            if($optFilter != '')
                                $optFilters[$optionValue] = $row_option[$optFilter];
                    }
                }elseif($optionList->length > 0){
                    foreach($optionList as $option)
                        $options[htmlentities($option->getAttribute('value'), ENT_QUOTES, 'UTF-8')] = Helpers::getTranslation($option->nodeValue, $this->adminContext->texts);
                }
            }
            $filters[$name] = new Filter($name, $label, $type, $options, $filterName, $optFilters);
        }
        if (!isset($filters[self::OWNERS_FILTER])) {
            $owners = $this->ownersFilter();
            if ($owners !== null) {
                $filters[self::OWNERS_FILTER] = $owners;
            }
        }
        return $filters;
    }

    /**
     * Filter of the owners of the items, for the roles that see every item:
     * the accounts owning items of the module, directly or through their
     * parent (the rooms of a hotel follow its owners), when choosing one
     * changes the list; null otherwise.
     *
     * @return Filter|null
     */
    private function ownersFilter()
    {
        // A role limited to its own items has no other owner to choose.
        if ($this->pms_db === false || $this->adminContext->ownerCondition($this->pms_db, $this->tableName) !== '') {
            return null;
        }
        $lang = MULTILINGUAL && DbUtils::dbColumnExists($this->pms_db, $this->tableName, 'lang') ? '`lang` = ' . (int) PMS_DEFAULT_LANG : '';
        $owners = Ownership::owners($this->pms_db, $this->tableName, $lang);
        if ($owners === []) {
            return null;
        }
        $total = $this->pms_db->query('SELECT COUNT(*) FROM ' . DbUtils::quoteIdentifier($this->tableName) . ($lang !== '' ? ' WHERE ' . $lang : ''));
        // One account owning every item: choosing it would change nothing.
        if (count($owners) === 1 && $total !== false && reset($owners) >= (int) $total->fetchColumn()) {
            return null;
        }

        $options = [];
        foreach ((new OptionRepository($this->pms_db))->fetchByIds('pm_user', 'id', array_keys($owners)) as $row) {
            $name = trim($row['firstname'] . ' ' . $row['lastname']);
            $options[(string) $row['id']] = $name !== '' ? $name . ' (' . $row['login'] . ')' : (string) $row['login'];
        }
        if ($options === []) {
            return null;
        }
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return new Filter(self::OWNERS_FILTER, $this->adminContext->texts['ITEM_OWNERS'] ?? 'Owners', 'owners', $options, '', []);
    }

    /**
     * Display the filter fields in the listing.
     *
     * @return string HTML output for the filter fields.
     */
    public function getFilterInputs()
    {
        $html = '';
        foreach($this->filters as $filter) {
            
            $label = HtmlUtils::escape($filter->label);
            $name = HtmlUtils::escape($filter->name);
            $type = $filter->type;
            $options = $filter->options;
            $value = $filter->value;
            $optFilters = $filter->optFilters;
            $filterName = HtmlUtils::escape($filter->filterName);
            
            $str_filter = ($filterName != '') ? ' data-filter="'.$filterName.'"' : '';

            if($type == 'date') {
                
                $html .= '<div class="input-group input-group-sm">'."\n";
                $html .= '<span class="input-group-text"><i class="fa-light fa-calendar" aria-hidden="true"></i></span>'."\n";
                $startDate = isset($value[0]) ? gmdate('Y-m-d', $value[0]) : '';
                $fromDate = HtmlUtils::escape($this->adminContext->texts['FROM_DATE']);
                $html .= '<input type="text" name="' . $name . '_start" id="' . $name . '_start" class="form-control form-control-sm datepicker" placeholder="' . $fromDate . '" aria-label="' . $label . ' - ' . $fromDate . '" value="' . HtmlUtils::escape($startDate) . '">'."\n";
                $html .= '<span class="input-group-text"><i class="fa-light fa-angle-right" aria-hidden="true"></i></span>'."\n";
                $endDate = isset($value[1]) ? gmdate('Y-m-d', $value[1]) : '';
                $toDate = HtmlUtils::escape($this->adminContext->texts['TO_DATE']);
                $html .= '<input type="text" name="' . $name . '_end" id="' . $name . '_end" class="form-control form-control-sm datepicker" placeholder="' . $toDate . '" aria-label="' . $label . ' - ' . $toDate . '" value="' . HtmlUtils::escape($endDate) . '">'."\n";
                $html .= '</div>'."\n";

            } else {
            
                $html .= '<select name="'.$name.'" id="'.$name.'" class="form-select form-select-sm" aria-label="'.$label.'"'.$str_filter.'>'."\n";
                $html .= '<option value="">- '.$label.' -</option>'."\n";
                foreach($options as $key => $option){
                    $selected = ($value == $key) ? ' selected="selected"' : '';
                    $rel = (is_array($optFilters) && isset($optFilters[$key])) ? ' rel="'.HtmlUtils::escape($optFilters[$key]).'"' : '';
                    $html .= '<option value="'.HtmlUtils::escape($key).'"'.$rel.' '.$selected.'>'.HtmlUtils::escape($option).'</option>'."\n";
                }
                $html .= '</select>'."\n";
            }
        }
        return $html;
    }

    /**
     * Get the list of searchable fields in the listing.
     *
     * @return array An array of column names.
     */
    public function getSearchFieldsList()
    {
        $list = [];
        $databaseColumns = DbUtils::dbListColumns($this->pms_db, $this->tableName) ?: [];
        foreach($this->cols as $col){
            if ($col->table == '' && in_array($col->name, $databaseColumns, true)) {
                $list[] = $col->name;
            }
        }
        return $list ?: ['id'];
    }

    public function getSortableFields()
    {
        return DbUtils::dbListColumns($this->pms_db, $this->tableName) ?: ['id'];
    }

    /**
     * Get the value of the "order" attribute from the module configuration.
     *
     * @return string The value of the "order" attribute.
     */
    public function getOrder()
    {
        $dom = $this->module->configDom;

        $root = $dom->getElementsByTagName('module')->item(0);
        $list = $root->getElementsByTagName('list')->item(0);

        $order = $list->getAttribute('order');
        
        return $order;
    }

    /**
     * Retrieve the items of the module based on filters and pagination parameters.
     *
     * @param array $filters Filters to apply.
     * @param string $q_search The search query.
     * @param string $order The column to sort by.
     * @param string $sort The sort order (asc, desc).
     * @param int $limit The number of items per page.
     * @param int $offset The pagination offset.
     *
     * @return array The list of items.
     */
    public function getItems($filters = [], $q_search = '', $order = 'id', $sort = 'asc', $limit = 50, $offset = 0)
    {
        $condition = $this->buildFilterCondition($filters);

        if(MULTILINGUAL) $condition .= ' AND lang = ' . PMS_DEFAULT_LANG;
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, $this->module->name, $this->tableName);
        if ($trashExclusion !== '') {
            $condition .= ' AND ' . $trashExclusion;
        }
        $parentTrashExclusion = $this->parentTrashExclusion();
        if ($parentTrashExclusion !== '') {
            $condition .= ' AND ' . $parentTrashExclusion;
        }
        // Roles limited to their own items only list them.
        $ownerCondition = $this->adminContext->ownerCondition($this->pms_db, $this->tableName);
        if ($ownerCondition !== '') {
            $condition .= ' AND ' . $ownerCondition;
        }

        $colsNames = $this->getSearchFieldsList();

        $query = DbUtils::dbGetSearchRequest($this->pms_db, $this->tableName, $colsNames, $q_search, $limit, $offset, $condition, '', $order, $sort);
        
        $stmt = $this->pms_db->query($query);
        if ($stmt === false) {
            return [];
        }
        $items = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $this->preloadRelations($items);
        if (NB_FILES > 0) {
            $this->preloadImagePaths($items);
        }
        return $items;
    }

    /**
     * Build the SQL condition based on the applied filters.
     *
     * @param array $filters The applied filters.
     *
     * @return string The SQL condition.
     */
    protected function buildFilterCondition($filters)
    {
        $condition = '';
        $databaseColumns = DbUtils::dbListColumns($this->pms_db, $this->tableName) ?: [];
        foreach ($filters as $filter) {
            // The owners of the items: the rule that limits an owner to his own items.
            if ($filter->type === 'owners') {
                $owned = (int) $filter->value > 0 ? Ownership::condition($this->pms_db, $this->tableName, (int) $filter->value) : '';
                if ($owned !== '') {
                    $condition .= ' AND ' . $owned;
                }
                continue;
            }
            $fieldName = $filter->name;
            $fieldValue = $filter->value;
            if (!in_array($fieldName, $databaseColumns, true)) {
                continue;
            }
            $quotedField = DbUtils::quoteIdentifier($fieldName);
            if ($fieldValue != '') {
                if (is_array($fieldValue)) {
                    $start = $fieldValue[0];
                    $end = $fieldValue[1];
                    // Both dates are included; either one may be left empty.
                    if (is_numeric($start)) {
                        $condition .= ' AND ' . $quotedField . ' >= ' . (int) $start;
                    }
                    if (is_numeric($end)) {
                        $condition .= ' AND ' . $quotedField . ' <= ' . (int) $end;
                    }
                } else {
                    $condition .= ' AND ' . $quotedField . ' = ' . $this->pms_db->quote($fieldValue);
                }
            }
        }
        return $condition;
    }

    /**
     * Get the total number of items for pagination.
     *
     * @param array $filters Filters to apply.
     *
     * @return int The total number of items.
     */
    public function getTotalItems($filters = [], $qSearch = '')
    {
        $condition = $this->buildFilterCondition($filters);
        if (MULTILINGUAL) {
            $condition .= ' AND `lang` = ' . (int) PMS_DEFAULT_LANG;
        }
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, $this->module->name, $this->tableName);
        if ($trashExclusion !== '') {
            $condition .= ' AND ' . $trashExclusion;
        }
        $parentTrashExclusion = $this->parentTrashExclusion();
        if ($parentTrashExclusion !== '') {
            $condition .= ' AND ' . $parentTrashExclusion;
        }
        // Roles limited to their own items only list them.
        $ownerCondition = $this->adminContext->ownerCondition($this->pms_db, $this->tableName);
        if ($ownerCondition !== '') {
            $condition .= ' AND ' . $ownerCondition;
        }

        $search = StrUtils::formatSearch($qSearch, 0);
        $words = $search[1];
        if ($words) {
            $parts = [];
            foreach ($this->getSearchFieldsList() as $column) {
                foreach ($words as $word) {
                    $parts[] = 'UPPER(' . DbUtils::quoteIdentifier($column) . ') LIKE '
                        . $this->pms_db->quote('%' . $word . '%');
                }
            }
            if ($parts) {
                $condition .= ' AND (' . implode(' OR ', $parts) . ')';
            }
        }

        $query = 'SELECT COUNT(`id`) FROM ' . DbUtils::quoteIdentifier($this->tableName)
            . ' WHERE 1 ' . $condition;
        $stmt = $this->pms_db->query($query);
        return $stmt === false ? 0 : (int) $stmt->fetchColumn();
    }

    /**
     * Get the paths of image files associated with an item.
     *
     * @param int $itemId The ID of the item.
     *
     * @return array An array with preview and zoom paths.
     */
    public function getImagePaths($itemId)
    {
        $itemId = (int) $itemId;
        if ($itemId <= 0) {
            return ['preview' => '', 'zoom' => ''];
        }
        if (!array_key_exists($itemId, $this->imagePathsByItem)) {
            $this->preloadImagePaths([['id' => $itemId]]);
        }

        return $this->imagePathsByItem[$itemId] ?? ['preview' => '', 'zoom' => ''];
    }

    /**
     * Delete an item and its associated files.
     *
     * @param int $id The ID of the item to delete.
     *
     * @return bool True if deletion was successful, false otherwise.
     */
    public function deleteItem($id)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return false;
        }
        if(NB_FILES > 0) $this->deleteFiles($id);
        $stmt = $this->pms_db->prepare('DELETE FROM ' . DbUtils::quoteIdentifier($this->tableName) . ' WHERE `id` = :id');
        $stmt->bindValue(':id', $id, \PDO::PARAM_INT);
        return $stmt->execute();
    }

    /**
     * Articles and slides belong to a page. Hide them from their own listings
     * while that parent page is in the trash, without creating child markers.
     */
    private function parentTrashExclusion()
    {
        if (
            !in_array($this->module->name, ['article', 'slide'], true)
            || DbUtils::dbTrashExclusion($this->pms_db, 'page', $this->tableName) === ''
            || !DbUtils::dbColumnExists($this->pms_db, $this->tableName, 'id_page')
        ) {
            return '';
        }

        return 'NOT EXISTS (SELECT 1 FROM `pm_trash` `_pms_parent_trash`'
            . ' WHERE `_pms_parent_trash`.`module` = ' . $this->pms_db->quote('page')
            . ' AND `_pms_parent_trash`.`item_id` = '
            . DbUtils::quoteIdentifier($this->tableName) . '.`id_page`)';
    }

    /**
     * Delete the files associated with an item.
     *
     * @param int $id The ID of the item.
     *
     */
    public function deleteFiles($id)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return;
        }
        $stmt = $this->pms_db->prepare(
            'SELECT `id` FROM ' . DbUtils::quoteIdentifier($this->tableName . '_file') . ' WHERE `id_item` = :id'
        );
        $stmt->bindParam(':id', $id, \PDO::PARAM_INT);
        if ($stmt->execute()) {
            $files = $stmt->fetchAll();
            foreach ($files as $row) {
                $this->moduleModel->deleteFile($row['id'], false);
            }
        }
    }

    /**
     * Set an item as the main item (column 'main').
     *
     * @param int $id The ID of the item.
     *
     * @return bool True if the operation was successful, false otherwise.
     */
    public function defineMain($id)
    {
        $id = (int) $id;
        if ($id <= 0 || !DbUtils::dbColumnExists($this->pms_db, $this->tableName, 'main')) {
            return false;
        }

        $table = DbUtils::quoteIdentifier($this->tableName);
        try {
            $this->pms_db->beginTransaction();
            $this->pms_db->exec('UPDATE ' . $table . ' SET `main` = 0');
            $stmt = $this->pms_db->prepare('UPDATE ' . $table . ' SET `main` = 1 WHERE `id` = :id');
            $success = $stmt->execute([':id' => $id]) && $stmt->rowCount() > 0;
            if (!$success) {
                $this->pms_db->rollBack();
                return false;
            }
            $this->pms_db->commit();
        } catch (\Throwable $e) {
            if ($this->pms_db->inTransaction()) {
                $this->pms_db->rollBack();
            }
            error_log('Unable to define the main module item: ' . $e->getMessage());
            return false;
        }

        if(MODULE == 'lang') {
            $this->moduleModel->completeLang($id);
        }
        return true;
    }

    private function preloadRelations(array $items)
    {
        $repository = new OptionRepository($this->pms_db);
        foreach ($this->cols as $col) {
            if ($col->table === '') {
                continue;
            }

            $ids = [];
            foreach ($items as $item) {
                foreach (explode(',', (string) ($item[$col->name] ?? '')) as $id) {
                    $id = (int) $id;
                    if ($id > 0) {
                        $ids[$id] = $id;
                    }
                }
            }

            $key = $this->relationKey($col);
            $this->relatedRows[$key] = [];
            foreach ($repository->fetchByIds($col->table, $col->fieldRef, array_values($ids)) as $row) {
                $id = (int) ($row[$col->fieldRef] ?? 0);
                if ($id > 0) {
                    $this->relatedRows[$key][$id] = $row;
                }
            }
        }
    }

    /**
     * Batch-load the first image for every visible item to avoid one query per row.
     */
    private function preloadImagePaths(array $items)
    {
        $itemIds = [];
        foreach ($items as $item) {
            $itemId = (int) ($item['id'] ?? 0);
            if ($itemId > 0) {
                $itemIds[$itemId] = $itemId;
                $this->imagePathsByItem[$itemId] = ['preview' => '', 'zoom' => ''];
            }
        }
        if (!$itemIds) {
            return;
        }

        $fileTableName = $this->tableName . '_file';
        if (!DbUtils::dbTableExists($this->pms_db, $fileTableName)) {
            return;
        }

        $params = [];
        $placeholders = [];
        foreach (array_values($itemIds) as $index => $itemId) {
            $placeholder = ':item_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $itemId;
        }
        $query = 'SELECT `id`, `id_item`, `file` FROM ' . DbUtils::quoteIdentifier($fileTableName)
            . ' WHERE `type` = \'image\' AND `file` != \'\''
            . ' AND `id_item` IN (' . implode(', ', $placeholders) . ')';
        if (DbUtils::dbColumnExists($this->pms_db, $fileTableName, 'lang')) {
            $query .= ' AND `lang` = :lang';
            $params[':lang'] = (int) PMS_DEFAULT_LANG;
        }
        $query .= ' ORDER BY `id_item`, `rank`, `id`';

        $statement = $this->pms_db->prepare($query);
        if (!$statement->execute($params)) {
            return;
        }
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $itemId = (int) ($row['id_item'] ?? 0);
            if (
                $itemId <= 0
                || !isset($itemIds[$itemId])
                || $this->imagePathsByItem[$itemId]['zoom'] !== ''
            ) {
                continue;
            }
            $this->imagePathsByItem[$itemId] = $this->buildImagePaths($row);
        }
    }

    private function buildImagePaths(array $row)
    {
        $paths = ['preview' => '', 'zoom' => ''];
        $filename = basename((string) ($row['file'] ?? ''));
        $fileId = (int) ($row['id'] ?? 0);
        if ($filename === '' || $fileId <= 0) {
            return $paths;
        }

        $sizes = [];
        foreach (['big', 'medium', 'small'] as $size) {
            $relativePath = 'medias/' . MODULE . '/' . $size . '/' . $fileId . '/' . $filename;
            if (is_file(SYSBASE . 'public/' . $relativePath)) {
                $sizes[$size] = '../' . $relativePath;
            }
        }
        if (RESIZING == 0 && isset($sizes['big'])) {
            $paths['preview'] = $sizes['big'];
        } elseif (RESIZING == 1 && isset($sizes['medium'])) {
            $paths['preview'] = $sizes['medium'];
        } else {
            $paths['preview'] = $sizes['small'] ?? $sizes['medium'] ?? $sizes['big'] ?? '';
        }
        $paths['zoom'] = $sizes['big'] ?? $sizes['medium'] ?? $sizes['small'] ?? '';
        return $paths;
    }

    private function relationKey($col)
    {
        return $col->table . '|' . $col->fieldRef . '|' . $col->fieldValue;
    }
}
