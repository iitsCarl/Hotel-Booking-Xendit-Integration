<?php

namespace DevCarl\Admin\Services;

use DevCarl\Common\Utils\DbUtils;
use PDO;
use DevCarl\Common\Services\Ownership;

/**
 * Build the administration dashboard from modules already authorised by
 * AdminContext. Optional tables deliberately degrade to empty dashboard blocks.
 */
class DashboardService
{
    private const MAX_RESULTS = 30;
    private const DEFAULT_ACTIVITY_LIMIT = 8;
    private const DEFAULT_DRAFT_LIMIT = 8;
    private const DEFAULT_MESSAGE_LIMIT = 5;

    private $db;
    private $adminContext;
    private $labelResolver;
    private $modules = [];
    private $tableCache = [];
    private $columnCache = [];

    public function __construct($db, $adminContext, ContentLabelResolver $labelResolver = null)
    {
        $this->db = $db;
        $this->adminContext = $adminContext;
        $this->labelResolver = $labelResolver ?: new ContentLabelResolver();
        $this->modules = $this->allowedDashboardModules();
    }

    public function getData()
    {
        return [
            'modules' => $this->getModuleSummaries(),
            'activity' => $this->getRecentActivity(),
            'drafts' => $this->getDrafts(),
            'messages' => $this->getRecentMessages(),
            'messages_visible' => $this->hasModule('message')
        ];
    }

    private function getModuleSummaries()
    {
        if (!$this->isReady()) {
            return [];
        }

        $summaries = [];
        foreach ($this->modules as $moduleName => $module) {
            try {
                $tableName = 'pm_' . $moduleName;
                $columns = $this->columns($tableName);
                if (!$columns || !in_array('id', $columns, true)) {
                    continue;
                }

                $dateExpression = $this->dateExpression('d', $columns);
                $select = 'COUNT(DISTINCT `d`.`id`) AS `item_count`';
                if ($dateExpression !== '0') {
                    $select .= ', MAX(' . $dateExpression . ') AS `last_change`';
                }

                $scope = $this->scope($module, 'd', $columns);
                if (
                    !empty($module->multi)
                    && in_array('lang', $columns, true)
                    && defined('PMS_DEFAULT_LANG')
                ) {
                    $scope['clauses'][] = '`d`.`lang` = :dashboard_default_lang';
                    $scope['params'][':dashboard_default_lang'] = (int) PMS_DEFAULT_LANG;
                }
                $query = 'SELECT ' . $select
                    . ' FROM ' . DbUtils::quoteIdentifier($tableName) . ' `d`'
                    . $this->where($scope['clauses']);
                $statement = $this->db->prepare($query);
                $statement->execute($scope['params']);
                $row = $statement->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) {
                    $row = [];
                }

                $summaries[] = [
                    'name' => $moduleName,
                    'title' => (string) ($module->title ?? $moduleName),
                    'icon' => (string) ($module->icon ?? 'puzzle-piece'),
                    'count' => max(0, (int) ($row['item_count'] ?? 0)),
                    'last_change' => max(0, (int) ($row['last_change'] ?? 0)),
                    'can_add' => $this->supportsCreation($moduleName)
                        && $this->can($module, 'add'),
                    'list_url' => $this->listUrl($moduleName),
                    'form_url' => $this->formUrl($moduleName)
                ];
            } catch (\Throwable $exception) {
                $this->logFailure('module summary', $moduleName, $exception);
            }
        }

        return $summaries;
    }

    private function getRecentActivity($limit = self::DEFAULT_ACTIVITY_LIMIT)
    {
        $limit = $this->limit($limit);
        if (
            !$this->isReady()
            || !$this->tableExists('pm_activity')
            || $limit === 0
        ) {
            return [];
        }

        $moduleNames = array_values(array_filter(
            array_keys($this->modules),
            static function ($moduleName) {
                return !in_array($moduleName, ['media', 'message'], true);
            }
        ));
        if (!$moduleNames) {
            return [];
        }

        try {
            $params = [];
            $placeholders = [];
            foreach ($moduleNames as $index => $moduleName) {
                $placeholder = ':activity_module_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $moduleName;
            }

            $userSelect = ', NULL AS `login`, NULL AS `firstname`, NULL AS `lastname`';
            $userJoin = '';
            if ($this->tableExists('pm_user')) {
                $userSelect = ', `u`.`login`, `u`.`firstname`, `u`.`lastname`';
                $userJoin = ' LEFT JOIN `pm_user` `u` ON `u`.`id` = `a`.`user_id`';
            }

            $scanLimit = min(500, max(250, $limit * 50));
            $query = 'SELECT `a`.`id`, `a`.`module`, `a`.`item_id`, `a`.`user_id`,'
                . ' `a`.`action`, `a`.`created_at`' . $userSelect
                . ' FROM `pm_activity` `a`'
                . $userJoin
                . " WHERE `a`.`action` IN ('create', 'update')"
                . ' AND `a`.`module` IN (' . implode(', ', $placeholders) . ')'
                . ' ORDER BY `a`.`id` DESC'
                . ' LIMIT ' . $scanLimit;
            $statement = $this->db->prepare($query);
            $statement->execute($params);
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($rows) || !$rows) {
                return [];
            }

            $itemIds = [];
            $latestRows = [];
            $seenItems = [];
            foreach ($rows as $row) {
                $moduleName = (string) ($row['module'] ?? '');
                $itemId = (int) ($row['item_id'] ?? 0);
                $identity = $moduleName . ':' . $itemId;
                if (
                    !isset($this->modules[$moduleName])
                    || $itemId <= 0
                    || isset($seenItems[$identity])
                ) {
                    continue;
                }
                $seenItems[$identity] = true;
                $itemIds[$moduleName][$itemId] = $itemId;
                $latestRows[] = $row;
            }
            $rows = $latestRows;

            $items = [];
            foreach ($itemIds as $moduleName => $ids) {
                $module = $this->modules[$moduleName];
                $items[$moduleName] = $this->hydrateItems($module, array_values($ids));
            }

            $activity = [];
            foreach ($rows as $row) {
                $moduleName = (string) ($row['module'] ?? '');
                $itemId = (int) ($row['item_id'] ?? 0);
                if (!isset($items[$moduleName][$itemId])) {
                    continue;
                }
                $module = $this->modules[$moduleName];
                $activity[] = [
                    'module_title' => (string) ($module->title ?? $moduleName),
                    'module_icon' => (string) ($module->icon ?? 'puzzle-piece'),
                    'label' => $items[$moduleName][$itemId]['label'],
                    'action' => (string) ($row['action'] ?? ''),
                    'owner' => $this->activityOwner($row),
                    'timestamp' => max(0, (int) ($row['created_at'] ?? 0)),
                    'url' => $this->can($module, 'edit')
                        ? $this->formUrl($moduleName, $itemId)
                        : $this->listUrl($moduleName)
                ];
                if (count($activity) >= $limit) {
                    break;
                }
            }

            return $activity;
        } catch (\Throwable $exception) {
            $this->logFailure('recent activity', '', $exception);
            return [];
        }
    }

    private function getDrafts($limit = self::DEFAULT_DRAFT_LIMIT)
    {
        $limit = $this->limit($limit);
        if (!$this->isReady() || $limit === 0) {
            return [];
        }

        $drafts = [];
        foreach ($this->modules as $moduleName => $module) {
            if (
                $moduleName === 'comment'
                || empty($module->validation)
                || !$this->can($module, 'edit')
            ) {
                continue;
            }

            try {
                $tableName = 'pm_' . $moduleName;
                $columns = $this->columns($tableName);
                if (
                    !$columns
                    || !in_array('id', $columns, true)
                    || !in_array('checked', $columns, true)
                ) {
                    continue;
                }

                $dateExpression = $this->dateExpression('d', $columns);
                $activityJoin = '';
                $changedExpression = $dateExpression;
                $params = [];
                if ($this->tableExists('pm_activity')) {
                    $activityJoin = ' LEFT JOIN `pm_activity` `draft_activity`'
                        . ' ON `draft_activity`.`module` = :draft_activity_module'
                        . ' AND `draft_activity`.`item_id` = `d`.`id`'
                        . " AND `draft_activity`.`action` IN ('create', 'update')";
                    $changedExpression = 'GREATEST('
                        . $dateExpression
                        . ', COALESCE(`draft_activity`.`created_at`, 0))';
                    $params[':draft_activity_module'] = $moduleName;
                }

                $scope = $this->scope($module, 'd', $columns);
                $params = array_merge($params, $scope['params']);
                $clauses = array_merge(['`d`.`checked` = 0'], $scope['clauses']);
                $query = 'SELECT `d`.`id`, MAX(' . $changedExpression . ') AS `changed_at`'
                    . ' FROM ' . DbUtils::quoteIdentifier($tableName) . ' `d`'
                    . $activityJoin
                    . $this->where($clauses)
                    . ' GROUP BY `d`.`id`'
                    . ' ORDER BY `changed_at` DESC, `d`.`id` DESC'
                    . ' LIMIT ' . $limit;
                $statement = $this->db->prepare($query);
                $statement->execute($params);
                $identifiers = $statement->fetchAll(PDO::FETCH_ASSOC);
                if (!is_array($identifiers) || !$identifiers) {
                    continue;
                }

                $timestamps = [];
                foreach ($identifiers as $identifier) {
                    $itemId = (int) ($identifier['id'] ?? 0);
                    if ($itemId > 0) {
                        $timestamps[$itemId] = max(
                            0,
                            (int) ($identifier['changed_at'] ?? 0)
                        );
                    }
                }
                $items = $this->hydrateItems($module, array_keys($timestamps));
                foreach ($timestamps as $itemId => $timestamp) {
                    if (!isset($items[$itemId])) {
                        continue;
                    }
                    $drafts[] = [
                        'module_title' => (string) ($module->title ?? $moduleName),
                        'module_icon' => (string) ($module->icon ?? 'puzzle-piece'),
                        'item_id' => $itemId,
                        'label' => $items[$itemId]['label'],
                        'timestamp' => $timestamp,
                        'url' => $this->formUrl($moduleName, $itemId)
                    ];
                }
            } catch (\Throwable $exception) {
                $this->logFailure('drafts', $moduleName, $exception);
            }
        }

        usort($drafts, static function (array $left, array $right) {
            $byDate = ((int) $right['timestamp']) <=> ((int) $left['timestamp']);
            if ($byDate !== 0) {
                return $byDate;
            }
            return ((int) $right['item_id']) <=> ((int) $left['item_id']);
        });

        return array_slice($drafts, 0, $limit);
    }

    private function getRecentMessages($limit = self::DEFAULT_MESSAGE_LIMIT)
    {
        $limit = $this->limit($limit);
        if (
            !$this->isReady()
            || !$this->hasModule('message')
            || $limit === 0
        ) {
            return [];
        }

        try {
            $module = $this->modules['message'];
            $tableName = 'pm_message';
            $columns = $this->columns($tableName);
            if (!$columns || !in_array('id', $columns, true)) {
                return [];
            }

            $selected = array_values(array_intersect(
                ['id', 'name', 'email', 'subject', 'msg', 'add_date', 'edit_date'],
                $columns
            ));
            $select = [];
            foreach ($selected as $column) {
                if ($column === 'msg') {
                    $select[] = 'LEFT(`m`.`msg`, 1000) AS `msg`';
                } else {
                    $select[] = '`m`.' . DbUtils::quoteIdentifier($column);
                }
            }
            $scope = $this->scope($module, 'm', $columns);
            $orderColumn = in_array('add_date', $columns, true)
                ? '`m`.`add_date`'
                : '`m`.`id`';
            $query = 'SELECT ' . implode(', ', $select)
                . ' FROM `pm_message` `m`'
                . $this->where($scope['clauses'])
                . ' ORDER BY ' . $orderColumn . ' DESC, `m`.`id` DESC'
                . ' LIMIT ' . $limit;
            $statement = $this->db->prepare($query);
            $statement->execute($scope['params']);
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                return [];
            }

            $messages = [];
            foreach ($rows as $row) {
                $itemId = (int) ($row['id'] ?? 0);
                if ($itemId <= 0) {
                    continue;
                }
                $sender = $this->cleanText($row['name'] ?? '', 100);
                $email = $this->cleanText($row['email'] ?? '', 100);
                if ($sender === '') {
                    $sender = $email;
                }
                $subject = $this->cleanText($row['subject'] ?? '', 160);
                $excerpt = $this->cleanText($row['msg'] ?? '', 180);
                if ($subject === '') {
                    $subject = $excerpt !== '' ? $excerpt : '#' . $itemId;
                }

                $messages[] = [
                    'sender' => $sender,
                    'subject' => $subject,
                    'excerpt' => $excerpt,
                    'timestamp' => max(0, (int) ($row['add_date'] ?? 0)),
                    'url' => $this->can($module, 'edit')
                        ? $this->formUrl('message', $itemId)
                        : $this->listUrl('message')
                ];
            }
            return $messages;
        } catch (\Throwable $exception) {
            $this->logFailure('recent messages', '', $exception);
            return [];
        }
    }

    private function allowedDashboardModules()
    {
        if (!is_object($this->adminContext)) {
            return [];
        }

        $allowed = [];
        foreach ((array) ($this->adminContext->modules ?? []) as $module) {
            if (!is_object($module)) {
                continue;
            }
            $moduleName = (string) ($module->name ?? '');
            if (
                !preg_match('/^[a-z][a-z0-9_]{0,63}$/', $moduleName)
                || empty($module->dashboard)
                || !$this->canReadModule($module)
            ) {
                continue;
            }
            $allowed[$moduleName] = $module;
        }
        return $allowed;
    }

    private function hydrateItems($module, array $itemIds)
    {
        $moduleName = (string) ($module->name ?? '');
        $tableName = 'pm_' . $moduleName;
        $columns = $this->columns($tableName);
        $itemIds = array_values(array_unique(array_filter(
            array_map('intval', $itemIds),
            static function ($itemId) {
                return $itemId > 0;
            }
        )));
        if (!$columns || !$itemIds || !in_array('id', $columns, true)) {
            return [];
        }

        $selected = ['id'];
        if (in_array('lang', $columns, true)) {
            $selected[] = 'lang';
        }
        $selected = array_merge(
            $selected,
            $this->labelResolver->candidateColumns($module, $columns)
        );
        if ($moduleName === 'user') {
            foreach (['firstname', 'lastname'] as $name) {
                if (in_array($name, $columns, true)) {
                    $selected[] = $name;
                }
            }
        }
        $selected = array_values(array_unique($selected));

        $select = [];
        foreach ($selected as $column) {
            if (in_array($column, ['msg', 'legend'], true)) {
                $select[] = 'LEFT(`d`.' . DbUtils::quoteIdentifier($column)
                    . ', 1000) AS ' . DbUtils::quoteIdentifier($column);
            } else {
                $select[] = '`d`.' . DbUtils::quoteIdentifier($column);
            }
        }
        $params = [];
        $placeholders = [];
        foreach ($itemIds as $index => $itemId) {
            $placeholder = ':dashboard_item_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $itemId;
        }
        $scope = $this->scope($module, 'd', $columns);
        $params = array_merge($params, $scope['params']);
        $clauses = array_merge(
            ['`d`.`id` IN (' . implode(', ', $placeholders) . ')'],
            $scope['clauses']
        );
        $query = 'SELECT ' . implode(', ', $select)
            . ' FROM ' . DbUtils::quoteIdentifier($tableName) . ' `d`'
            . $this->where($clauses)
            . ' ORDER BY `d`.`id`'
            . (in_array('lang', $columns, true) ? ', `d`.`lang`' : '');
        $statement = $this->db->prepare($query);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            return [];
        }

        $grouped = [];
        foreach ($rows as $row) {
            $itemId = (int) ($row['id'] ?? 0);
            if ($itemId > 0) {
                $grouped[$itemId][] = $row;
            }
        }

        $items = [];
        foreach ($grouped as $itemId => $itemRows) {
            $items[$itemId] = [
                'label' => $this->labelResolver->resolve(
                    $module,
                    $itemId,
                    $itemRows,
                    $columns
                )
            ];
        }
        return $items;
    }

    private function scope($module, $alias, array $columns)
    {
        $moduleName = (string) ($module->name ?? '');
        $clauses = [];
        $params = [];

        $trashExclusion = DbUtils::dbTrashExclusion(
            $this->db,
            $moduleName,
            $alias
        );
        if ($trashExclusion !== '') {
            $clauses[] = $trashExclusion;
        }

        if (
            in_array($moduleName, ['article', 'slide'], true)
            && in_array('id_page', $columns, true)
            && $this->tableExists('pm_trash')
        ) {
            $clauses[] = "NOT EXISTS (
                SELECT 1 FROM `pm_trash` `_pms_parent_trash`
                WHERE `_pms_parent_trash`.`module` = 'page'
                  AND `_pms_parent_trash`.`item_id` = "
                . DbUtils::quoteIdentifier($alias) . '.`id_page`)';
        }

        $ownedThroughParent = preg_match('/^[a-z][a-z0-9_]*$/', $moduleName) && Ownership::relation('pm_' . $moduleName) !== null;
        if (!$this->hasUnrestrictedContentAccess() && $ownedThroughParent) {
            // Items owned through their parent (ExtensionRegistry::adminOwnership()).
            $ownerCondition = Ownership::condition($this->db, 'pm_' . $moduleName, (int) ($_SESSION['user']['id'] ?? 0), $alias);
            if ($ownerCondition !== '') {
                $clauses[] = $ownerCondition;
            }
        } elseif (
            !$this->hasUnrestrictedContentAccess()
            && in_array('users', $columns, true)
        ) {
            $clauses[] = 'FIND_IN_SET(:dashboard_user_id, '
                . DbUtils::quoteIdentifier($alias) . '.`users`)';
            $params[':dashboard_user_id'] = max(
                0,
                (int) ($_SESSION['user']['id'] ?? 0)
            );
        }

        return ['clauses' => $clauses, 'params' => $params];
    }

    private function dateExpression($alias, array $columns)
    {
        $dates = [];
        foreach (['add_date', 'edit_date'] as $column) {
            if (in_array($column, $columns, true)) {
                $dates[] = 'COALESCE('
                    . DbUtils::quoteIdentifier($alias)
                    . '.'
                    . DbUtils::quoteIdentifier($column)
                    . ', 0)';
            }
        }
        if (!$dates) {
            return '0';
        }
        if (count($dates) === 1) {
            return $dates[0];
        }
        return 'GREATEST(' . implode(', ', $dates) . ')';
    }

    private function columns($tableName)
    {
        if (!array_key_exists($tableName, $this->columnCache)) {
            if (!$this->tableExists($tableName)) {
                $this->columnCache[$tableName] = [];
            } else {
                $columns = DbUtils::dbListColumns($this->db, $tableName);
                $this->columnCache[$tableName] = is_array($columns)
                    ? $columns
                    : [];
            }
        }
        return $this->columnCache[$tableName];
    }

    private function tableExists($tableName)
    {
        if (!$this->isReady()) {
            return false;
        }
        if (!array_key_exists($tableName, $this->tableCache)) {
            try {
                $this->tableCache[$tableName] = DbUtils::dbTableExists(
                    $this->db,
                    $tableName
                );
            } catch (\Throwable $exception) {
                $this->tableCache[$tableName] = false;
            }
        }
        return $this->tableCache[$tableName];
    }

    private function can($module, $permission)
    {
        $permissions = is_object($module) && is_array($module->permissions ?? null)
            ? $module->permissions
            : [];
        return in_array('all', $permissions, true)
            || in_array($permission, $permissions, true);
    }

    /**
     * Follow the router's current module visibility rule while keeping it
     * explicit for future role changes.
     */
    private function canReadModule($module)
    {
        $permissions = is_object($module) && is_array($module->permissions ?? null)
            ? $module->permissions
            : [];
        if (!$permissions || in_array('no_access', $permissions, true)) {
            return false;
        }
        return (bool) array_intersect(
            $permissions,
            ['all', 'view', 'edit', 'add', 'delete', 'publish', 'upload']
        );
    }

    private function supportsCreation($moduleName)
    {
        return !in_array($moduleName, ['comment', 'media', 'message'], true);
    }

    private function hasUnrestrictedContentAccess()
    {
        return in_array(
            (string) ($_SESSION['user']['type'] ?? ''),
            ['administrator', 'manager', 'editor'],
            true
        );
    }

    private function activityOwner(array $row)
    {
        $fullName = trim(
            (string) ($row['firstname'] ?? '')
            . ' '
            . (string) ($row['lastname'] ?? '')
        );
        if ($fullName !== '') {
            return $fullName;
        }
        $login = trim((string) ($row['login'] ?? ''));
        if ($login !== '') {
            return $login;
        }
        return '#' . max(0, (int) ($row['user_id'] ?? 0));
    }

    private function cleanText($value, $maxLength)
    {
        if (!is_scalar($value) && $value !== null) {
            return '';
        }
        $value = html_entity_decode(
            strip_tags((string) $value),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        $value = preg_replace('/\s+/u', ' ', trim($value));
        if (!is_string($value) || $value === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, max(1, (int) $maxLength), 'UTF-8');
        }
        return substr($value, 0, max(1, (int) $maxLength));
    }

    private function listUrl($moduleName)
    {
        return 'module=' . rawurlencode($moduleName) . '&view=list';
    }

    private function formUrl($moduleName, $itemId = 0)
    {
        $url = 'module=' . rawurlencode($moduleName) . '&view=form';
        if ((int) $itemId > 0) {
            $url .= '&id=' . (int) $itemId;
        }
        return $url;
    }

    private function where(array $clauses)
    {
        return $clauses ? ' WHERE ' . implode(' AND ', $clauses) : '';
    }

    private function limit($limit)
    {
        return min(self::MAX_RESULTS, max(0, (int) $limit));
    }

    private function hasModule($moduleName)
    {
        return isset($this->modules[$moduleName])
            && $this->tableExists('pm_' . $moduleName);
    }

    private function isReady()
    {
        return $this->db !== false
            && is_object($this->db)
            && is_object($this->adminContext);
    }

    private function logFailure($operation, $moduleName = '', $exception = null)
    {
        $message = 'Dashboard ' . $operation . ' failed'
            . ($moduleName !== '' ? ' for module ' . $moduleName : '');
        if ($exception instanceof \Throwable) {
            $message .= ': ' . get_class($exception) . ' - ' . $exception->getMessage();
        }
        error_log($message . '.');
    }
}
