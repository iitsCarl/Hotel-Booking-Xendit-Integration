<?php

namespace DevCarl\Admin\Services;

use DevCarl\Common\Utils\DbUtils;
use PDO;

/**
 * Store content in a generic trash without deleting its database rows or media.
 *
 * Permissions deliberately remain the controller's responsibility: this service
 * only accepts trusted module definitions (or strictly validated module names)
 * and enforces content-level safety rules.
 */
class TrashService
{
    private const TABLE = 'pm_trash';
    private const MAX_LIST_ENTRIES = 1000;
    private const LOCK_TIMEOUT = 120;

    private $db;
    private $available = false;
    private $lockAvailable = false;
    private $autosaveAvailable = false;
    private $activityAvailable = false;
    private $urlHistoryAvailable = false;
    private $lastError = '';
    private $tableCache = [];

    public function __construct($db)
    {
        $this->db = $db;
        if ($db === false || !is_object($db)) {
            return;
        }

        $this->available = $this->tableExists(self::TABLE);
        $this->lockAvailable = $this->tableExists('pm_edit_lock');
        $this->autosaveAvailable = $this->tableExists('pm_autosave');
        $this->activityAvailable = $this->tableExists('pm_activity');
        $this->urlHistoryAvailable = $this->tableExists('pm_url_history');
    }

    public function isAvailable()
    {
        return $this->available;
    }

    /**
     * Return a stable, untranslated error code for the last failed operation.
     */
    public function getLastError()
    {
        return $this->lastError;
    }

    public function isTrashed($module, $itemId)
    {
        $this->lastError = '';
        $moduleName = $this->moduleName($module);
        $itemId = (int) $itemId;
        if (!$this->available) {
            return $this->fail('unavailable');
        }
        if ($moduleName === null) {
            return $this->fail('invalid_module');
        }
        if ($itemId <= 0) {
            return $this->fail('invalid_item');
        }

        try {
            $stmt = $this->prepare(
                'SELECT 1 FROM `' . self::TABLE . '`
                 WHERE `module` = :module AND `item_id` = :item_id LIMIT 1'
            );
            $this->execute($stmt, [':module' => $moduleName, ':item_id' => $itemId]);
            return $stmt->fetchColumn() !== false;
        } catch (\Throwable $exception) {
            $this->logFailure('lookup', $exception);
            return $this->fail('database_error');
        }
    }

    /**
     * An article or slide is also unavailable while its owning page is in the
     * trash, even though it intentionally has no separate trash marker.
     */
    public function isUnavailable($module, $itemId)
    {
        $moduleName = $this->moduleName($module);
        $itemId = (int) $itemId;
        if ($moduleName === null || $itemId <= 0 || !$this->available) {
            return false;
        }
        if ($this->isTrashed($moduleName, $itemId)) {
            return true;
        }
        if ($this->lastError === 'database_error') {
            return true;
        }
        if (!in_array($moduleName, ['article', 'slide'], true)) {
            return false;
        }

        $tableName = 'pm_' . $moduleName;
        if (
            !$this->tableExists($tableName)
            || !DbUtils::dbColumnExists($this->db, $tableName, 'id_page')
        ) {
            return false;
        }
        try {
            $stmt = $this->prepare(
                'SELECT `id_page` FROM ' . DbUtils::quoteIdentifier($tableName)
                . ' WHERE `id` = :item_id LIMIT 1'
            );
            $this->execute($stmt, [':item_id' => $itemId]);
            $parentId = (int) $stmt->fetchColumn();
            return $parentId > 0 && $this->isTrashed('page', $parentId);
        } catch (\Throwable $exception) {
            $this->logFailure('parent lookup', $exception);
            $this->lastError = 'database_error';
            return true;
        }
    }

    /**
     * Move one whole item (all languages) to the trash.
     *
     * The original checked values are stored in status_data, then every row is
     * unpublished (2). The content and its attached files remain intact.
     */
    public function moveToTrash($module, $itemId, $userId)
    {
        $this->lastError = '';
        $moduleName = $this->moduleName($module);
        $itemId = (int) $itemId;
        $userId = (int) $userId;

        if (!$this->available) {
            return $this->fail('unavailable');
        }
        if ($moduleName === null) {
            return $this->fail('invalid_module');
        }
        if ($itemId <= 0) {
            return $this->fail('invalid_item');
        }
        if ($userId <= 0) {
            return $this->fail('invalid_user');
        }

        $tableName = 'pm_' . $moduleName;
        if (!$this->tableExists($tableName)) {
            return $this->fail('table_missing');
        }
        if ($this->transactionAlreadyActive()) {
            return $this->fail('transaction_active');
        }

        try {
            if (!$this->db->beginTransaction()) {
                throw new \RuntimeException('Unable to start the trash transaction.');
            }

            if ($this->trashMarkerExists($moduleName, $itemId, true)) {
                $this->rollback();
                return $this->fail('already_trashed');
            }
            $rows = $this->fetchItemRows($tableName, $itemId, true);
            if (!$rows) {
                $this->rollback();
                return $this->fail('item_missing');
            }

            $columns = DbUtils::dbListColumns($this->db, $tableName);
            if (!is_array($columns) || !in_array('id', $columns, true)) {
                throw new \RuntimeException('The content table has no valid schema.');
            }

            $protection = $this->protectedItemReason($module, $moduleName, $itemId, $userId, $rows, $columns);
            if ($protection !== '') {
                $this->rollback();
                return $this->fail($protection);
            }
            if ($moduleName === 'page' && $this->hasVisiblePageChildren($itemId)) {
                $this->rollback();
                return $this->fail('dependencies');
            }
            if ($this->hasForeignActiveLock($moduleName, $itemId, $userId)) {
                $this->rollback();
                return $this->fail('locked');
            }
            if ($moduleName === 'page') {
                foreach ($this->dependentItems($moduleName, $itemId) as $dependentModule => $dependentIds) {
                    foreach ($dependentIds as $dependentId) {
                        if ($this->hasForeignActiveLock($dependentModule, $dependentId, $userId)) {
                            $this->rollback();
                            return $this->fail('locked');
                        }
                    }
                }
            }

            $statusData = $this->encodeStatusData($rows, $columns);
            $label = $this->itemLabel($module, $moduleName, $itemId, $rows, $columns);
            $insert = $this->prepare(
                'INSERT INTO `' . self::TABLE . '`
                    (`module`, `item_id`, `label`, `status_data`, `deleted_by`, `deleted_at`)
                 VALUES
                    (:module, :item_id, :label, :status_data, :deleted_by, :deleted_at)'
            );
            $this->execute($insert, [
                ':module' => $moduleName,
                ':item_id' => $itemId,
                ':label' => $label,
                ':status_data' => $statusData,
                ':deleted_by' => $userId,
                ':deleted_at' => time()
            ]);

            if (in_array('checked', $columns, true)) {
                $update = $this->prepare(
                    'UPDATE ' . DbUtils::quoteIdentifier($tableName)
                    . ' SET `checked` = 2 WHERE `id` = :item_id'
                );
                $this->execute($update, [':item_id' => $itemId]);
            }

            $this->clearOperationalData($moduleName, $itemId);
            $this->recordActivity($moduleName, $itemId, $userId, 'trash');

            if (!$this->db->commit()) {
                throw new \RuntimeException('Unable to commit the trash transaction.');
            }
            return true;
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->logFailure('move', $exception);
            if ($this->isIntegrityConflict($exception)) {
                return $this->fail('already_trashed');
            }
            return $this->fail('database_error');
        }
    }

    /**
     * Restore an entry and its exact checked values for every existing language.
     */
    public function restore($trashId, $userId)
    {
        $this->lastError = '';
        $trashId = (int) $trashId;
        $userId = (int) $userId;
        if (!$this->available) {
            return $this->fail('unavailable');
        }
        if ($trashId <= 0) {
            return $this->fail('invalid_entry');
        }
        if ($userId <= 0) {
            return $this->fail('invalid_user');
        }
        if ($this->transactionAlreadyActive()) {
            return $this->fail('transaction_active');
        }

        try {
            if (!$this->db->beginTransaction()) {
                throw new \RuntimeException('Unable to start the restore transaction.');
            }
            $entry = $this->fetchEntry($trashId, true);
            if ($entry === null) {
                $this->rollback();
                return $this->fail('entry_missing');
            }

            $moduleName = $this->moduleName($entry['module'] ?? null);
            $itemId = (int) ($entry['item_id'] ?? 0);
            if ($moduleName === null || $itemId <= 0) {
                throw new \RuntimeException('The trash entry contains an invalid identity.');
            }
            $tableName = 'pm_' . $moduleName;
            if (!$this->tableExists($tableName)) {
                $this->rollback();
                return $this->fail('table_missing');
            }

            $rows = $this->fetchItemRows($tableName, $itemId, true);
            if (!$rows) {
                $this->rollback();
                return $this->fail('item_missing');
            }
            $columns = DbUtils::dbListColumns($this->db, $tableName);
            if (!is_array($columns) || !in_array('id', $columns, true)) {
                throw new \RuntimeException('The content table has no valid schema.');
            }

            if ($moduleName === 'page' && in_array('id_parent', $columns, true)) {
                $parentId = 0;
                foreach ($rows as $row) {
                    $parentId = max($parentId, (int) ($row['id_parent'] ?? 0));
                }
                if ($parentId > 0 && $this->trashMarkerExists('page', $parentId, true)) {
                    $this->rollback();
                    return $this->fail('parent_trashed');
                }
            }

            if (in_array('checked', $columns, true)) {
                $statuses = $this->decodeStatusData((string) ($entry['status_data'] ?? ''));
                if ($statuses === null) {
                    $this->rollback();
                    return $this->fail('invalid_status_data');
                }
                $this->restoreStatuses($tableName, $itemId, $statuses, in_array('lang', $columns, true));
            }

            $delete = $this->prepare('DELETE FROM `' . self::TABLE . '` WHERE `id` = :id');
            $this->execute($delete, [':id' => $trashId]);
            if ($delete->rowCount() !== 1) {
                throw new \RuntimeException('The trash entry could not be removed.');
            }
            $this->recordActivity($moduleName, $itemId, $userId, 'restore');

            if (!$this->db->commit()) {
                throw new \RuntimeException('Unable to commit the restore transaction.');
            }
            return true;
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->logFailure('restore', $exception);
            return $this->fail('database_error');
        }
    }

    /**
     * Permanently delete an entry, then remove attached media from disk.
     *
     * Database deletion is committed before best-effort filesystem cleanup so a
     * filesystem permission issue cannot leave a visible half-deleted DB item.
     */
    public function purge($trashId, $userId)
    {
        $this->lastError = '';
        $trashId = (int) $trashId;
        $userId = (int) $userId;
        if (!$this->available) {
            return $this->fail('unavailable');
        }
        if ($trashId <= 0) {
            return $this->fail('invalid_entry');
        }
        if ($userId <= 0) {
            return $this->fail('invalid_user');
        }
        if ($this->transactionAlreadyActive()) {
            return $this->fail('transaction_active');
        }

        $mediaRowsByModule = [];
        $dependentItems = [];
        $moduleName = '';
        $itemId = 0;

        try {
            if (!$this->db->beginTransaction()) {
                throw new \RuntimeException('Unable to start the purge transaction.');
            }
            $entry = $this->fetchEntry($trashId, true);
            if ($entry === null) {
                $this->rollback();
                return $this->fail('entry_missing');
            }

            $moduleName = $this->moduleName($entry['module'] ?? null);
            $itemId = (int) ($entry['item_id'] ?? 0);
            if ($moduleName === null || $itemId <= 0) {
                throw new \RuntimeException('The trash entry contains an invalid identity.');
            }
            $tableName = 'pm_' . $moduleName;
            if (!$this->tableExists($tableName)) {
                $this->rollback();
                return $this->fail('table_missing');
            }
            if ($moduleName === 'media' && $this->mediaIsUsed($itemId)) {
                $this->rollback();
                return $this->fail('media_in_use');
            }
            if ($this->hasBlockingChildren($moduleName, $itemId)) {
                $this->rollback();
                return $this->fail('dependencies');
            }

            $rows = $this->fetchItemRows($tableName, $itemId, true);
            if ($rows) {
                $columns = DbUtils::dbListColumns($this->db, $tableName);
                if (!is_array($columns) || !in_array('id', $columns, true)) {
                    throw new \RuntimeException('The content table has no valid schema.');
                }
                $protection = $this->protectedItemReason(
                    $moduleName,
                    $moduleName,
                    $itemId,
                    $userId,
                    $rows,
                    $columns
                );
                if ($protection !== '') {
                    $this->rollback();
                    return $this->fail($protection);
                }
                if ($this->hasForeignActiveLock($moduleName, $itemId, $userId)) {
                    $this->rollback();
                    return $this->fail('locked');
                }
            }

            $dependentItems = $this->dependentItems($moduleName, $itemId);
            foreach ($dependentItems as $dependentModule => $dependentIds) {
                foreach ($dependentIds as $dependentId) {
                    if ($this->hasForeignActiveLock($dependentModule, $dependentId, $userId)) {
                        $this->rollback();
                        return $this->fail('locked');
                    }
                }
            }
            if ($this->hasBlockingMenuReferences($moduleName, $itemId, $dependentItems)) {
                $this->rollback();
                return $this->fail('dependencies');
            }
            $mediaRowsByModule[$moduleName] = $this->attachedMediaRows($moduleName, $itemId);
            foreach ($dependentItems as $dependentModule => $dependentIds) {
                foreach ($dependentIds as $dependentId) {
                    $mediaRowsByModule[$dependentModule] = array_merge(
                        $mediaRowsByModule[$dependentModule] ?? [],
                        $this->attachedMediaRows($dependentModule, $dependentId)
                    );
                    $this->deleteAttachedMediaRows($dependentModule, $dependentId);
                }
            }
            $this->deleteAttachedMediaRows($moduleName, $itemId);
            $this->removeLooseReferences($moduleName, $itemId, $dependentItems);
            $deleteItem = $this->prepare(
                'DELETE FROM ' . DbUtils::quoteIdentifier($tableName) . ' WHERE `id` = :item_id'
            );
            $this->execute($deleteItem, [':item_id' => $itemId]);

            $deleteEntry = $this->prepare('DELETE FROM `' . self::TABLE . '` WHERE `id` = :id');
            $this->execute($deleteEntry, [':id' => $trashId]);
            if ($deleteEntry->rowCount() !== 1) {
                throw new \RuntimeException('The trash entry could not be removed.');
            }

            $this->clearOperationalData($moduleName, $itemId);
            foreach ($dependentItems as $dependentModule => $dependentIds) {
                foreach ($dependentIds as $dependentId) {
                    $this->clearOperationalData($dependentModule, $dependentId);
                }
                $this->deleteDependentTrashMarkers($dependentModule, $dependentIds);
            }
            if ($this->urlHistoryAvailable) {
                $deleteHistory = $this->prepare(
                    'DELETE FROM `pm_url_history` WHERE `module` = :module AND `item_id` = :item_id'
                );
                $this->execute($deleteHistory, [':module' => $moduleName, ':item_id' => $itemId]);
                foreach ($dependentItems as $dependentModule => $dependentIds) {
                    foreach ($dependentIds as $dependentId) {
                        $this->execute($deleteHistory, [
                            ':module' => $dependentModule,
                            ':item_id' => $dependentId
                        ]);
                    }
                }
            }
            $this->recordActivity($moduleName, $itemId, $userId, 'delete');

            if (!$this->db->commit()) {
                throw new \RuntimeException('Unable to commit the purge transaction.');
            }
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->logFailure('purge', $exception);
            return $this->fail('database_error');
        }

        foreach ($mediaRowsByModule as $mediaModule => $mediaRows) {
            $this->removeAttachedMedia($mediaModule, $mediaRows);
        }
        return true;
    }

    /**
     * List trash entries for modules the caller has already authorized.
     */
    public function listEntries(array $allowedModules)
    {
        $this->lastError = '';
        if (!$this->available) {
            $this->fail('unavailable');
            return [];
        }
        $moduleNames = $this->moduleNames($allowedModules);
        if (!$moduleNames) {
            return [];
        }

        try {
            $params = [];
            $placeholders = [];
            foreach ($moduleNames as $index => $moduleName) {
                $placeholder = ':module_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $moduleName;
            }

            $hasUsers = $this->tableExists('pm_user');
            $sql = 'SELECT t.`id`, t.`module`, t.`item_id`, t.`label`, t.`status_data`,'
                . ' t.`deleted_by`, t.`deleted_at`';
            if ($hasUsers) {
                $sql .= ', u.`login`, u.`firstname`, u.`lastname`';
            }
            $sql .= ' FROM `' . self::TABLE . '` t';
            if ($hasUsers) {
                $sql .= ' LEFT JOIN `pm_user` u ON u.`id` = t.`deleted_by`';
            }
            $sql .= ' WHERE t.`module` IN (' . implode(', ', $placeholders) . ')'
                . ' ORDER BY t.`deleted_at` DESC, t.`id` DESC'
                . ' LIMIT ' . self::MAX_LIST_ENTRIES;

            $stmt = $this->prepare($sql);
            $this->execute($stmt, $params);
            $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($entries)) {
                return [];
            }
            foreach ($entries as &$entry) {
                $entry['id'] = (int) ($entry['id'] ?? 0);
                $entry['item_id'] = (int) ($entry['item_id'] ?? 0);
                $entry['deleted_by'] = (int) ($entry['deleted_by'] ?? 0);
                $entry['deleted_at'] = (int) ($entry['deleted_at'] ?? 0);
                $entry['deleted_by_name'] = $this->ownerName($entry);
                unset($entry['login'], $entry['firstname'], $entry['lastname']);
            }
            unset($entry);
            return $entries;
        } catch (\Throwable $exception) {
            $this->logFailure('list', $exception);
            $this->fail('database_error');
            return [];
        }
    }

    public function find($trashId)
    {
        $this->lastError = '';
        $trashId = (int) $trashId;
        if (!$this->available) {
            $this->fail('unavailable');
            return null;
        }
        if ($trashId <= 0) {
            $this->fail('invalid_entry');
            return null;
        }

        try {
            return $this->fetchEntry($trashId, false);
        } catch (\Throwable $exception) {
            $this->logFailure('find', $exception);
            $this->fail('database_error');
            return null;
        }
    }

    private function fetchEntry($trashId, $forUpdate)
    {
        $sql = 'SELECT `id`, `module`, `item_id`, `label`, `status_data`, `deleted_by`, `deleted_at`'
            . ' FROM `' . self::TABLE . '` WHERE `id` = :id LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->prepare($sql);
        $this->execute($stmt, [':id' => (int) $trashId]);
        $entry = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($entry) ? $entry : null;
    }

    private function fetchItemRows($tableName, $itemId, $forUpdate)
    {
        $sql = 'SELECT * FROM ' . DbUtils::quoteIdentifier($tableName) . ' WHERE `id` = :item_id';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->prepare($sql);
        $this->execute($stmt, [':item_id' => (int) $itemId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    private function trashMarkerExists($moduleName, $itemId, $forUpdate)
    {
        $sql = 'SELECT `id` FROM `' . self::TABLE . '`'
            . ' WHERE `module` = :module AND `item_id` = :item_id LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->prepare($sql);
        $this->execute($stmt, [':module' => $moduleName, ':item_id' => (int) $itemId]);
        return $stmt->fetchColumn() !== false;
    }

    private function protectedItemReason($module, $moduleName, $itemId, $userId, array $rows, array $columns)
    {
        if ($moduleName === 'user' && $itemId === $userId) {
            return 'self_protected';
        }
        if ($moduleName === 'user') {
            foreach ($rows as $row) {
                if (($row['type'] ?? '') !== 'administrator') {
                    continue;
                }
                $stmt = $this->prepare(
                    "SELECT COUNT(*) FROM `pm_user`
                     WHERE `id` <> :item_id AND `type` = 'administrator' AND `checked` = 1"
                );
                $this->execute($stmt, [':item_id' => (int) $itemId]);
                if ((int) $stmt->fetchColumn() === 0) {
                    return 'last_admin_protected';
                }
                break;
            }
        }
        if (in_array('system', $columns, true) && $this->rowsContainFlag($rows, 'system')) {
            return 'system_protected';
        }
        if ($moduleName === 'page'
            && in_array('home', $columns, true)
            && $this->rowsContainFlag($rows, 'home')
        ) {
            return 'home_protected';
        }
        if ($this->moduleHasMainItem($module, $moduleName)
            && in_array('main', $columns, true)
            && $this->rowsContainFlag($rows, 'main')
        ) {
            return 'main_protected';
        }
        return '';
    }

    private function moduleHasMainItem($module, $moduleName)
    {
        if (is_object($module) && property_exists($module, 'main')) {
            return $this->truthy($module->main);
        }
        return in_array($moduleName, ['lang', 'currency'], true);
    }

    private function rowsContainFlag(array $rows, $column)
    {
        foreach ($rows as $row) {
            if ((int) ($row[$column] ?? 0) === 1) {
                return true;
            }
        }
        return false;
    }

    private function hasForeignActiveLock($moduleName, $itemId, $userId)
    {
        if (!$this->lockAvailable) {
            return false;
        }
        $stmt = $this->prepare(
            'SELECT 1 FROM `pm_edit_lock`
             WHERE `module` = :module AND `item_id` = :item_id
               AND `user_id` <> :user_id AND `last_seen` >= :expires
             LIMIT 1'
        );
        $this->execute($stmt, [
            ':module' => $moduleName,
            ':item_id' => (int) $itemId,
            ':user_id' => (int) $userId,
            ':expires' => time() - self::LOCK_TIMEOUT
        ]);
        return $stmt->fetchColumn() !== false;
    }

    private function encodeStatusData(array $rows, array $columns)
    {
        $statuses = [];
        if (in_array('checked', $columns, true)) {
            $hasLang = in_array('lang', $columns, true);
            foreach ($rows as $row) {
                $value = (int) ($row['checked'] ?? 0);
                if (!in_array($value, [0, 1, 2, 3], true)) {
                    $value = 0;
                }
                $statuses[] = [
                    'lang' => $hasLang ? (int) ($row['lang'] ?? 0) : null,
                    'value' => $value
                ];
            }
        }
        $json = json_encode(
            ['version' => 1, 'checked' => $statuses],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if (!is_string($json)) {
            throw new \RuntimeException('Unable to encode the item status.');
        }
        return $json;
    }

    private function decodeStatusData($statusData)
    {
        $decoded = json_decode($statusData, true);
        if (!is_array($decoded) || !isset($decoded['checked']) || !is_array($decoded['checked'])) {
            return null;
        }
        $statuses = [];
        foreach ($decoded['checked'] as $status) {
            if (!is_array($status) || !array_key_exists('value', $status)) {
                return null;
            }
            $value = filter_var($status['value'], FILTER_VALIDATE_INT);
            if ($value === false || !in_array((int) $value, [0, 1, 2, 3], true)) {
                return null;
            }
            $lang = null;
            if (array_key_exists('lang', $status) && $status['lang'] !== null) {
                $lang = filter_var($status['lang'], FILTER_VALIDATE_INT);
                if ($lang === false || (int) $lang < 0) {
                    return null;
                }
                $lang = (int) $lang;
            }
            $statuses[] = ['lang' => $lang, 'value' => (int) $value];
        }
        return $statuses;
    }

    private function restoreStatuses($tableName, $itemId, array $statuses, $hasLang)
    {
        if (!$statuses) {
            return;
        }
        $quotedTable = DbUtils::quoteIdentifier($tableName);
        if (!$hasLang) {
            $status = (int) $statuses[0]['value'];
            $stmt = $this->prepare(
                'UPDATE ' . $quotedTable . ' SET `checked` = :checked WHERE `id` = :item_id'
            );
            $this->execute($stmt, [':checked' => $status, ':item_id' => (int) $itemId]);
            return;
        }

        $stmt = $this->prepare(
            'UPDATE ' . $quotedTable
            . ' SET `checked` = :checked WHERE `id` = :item_id AND `lang` = :lang'
        );

        $fallback = $statuses[0];
        if (defined('PMS_DEFAULT_LANG')) {
            foreach ($statuses as $status) {
                if ($status['lang'] !== null && (int) $status['lang'] === (int) PMS_DEFAULT_LANG) {
                    $fallback = $status;
                    break;
                }
            }
        }
        $allRows = $this->prepare(
            'UPDATE ' . $quotedTable . ' SET `checked` = :checked WHERE `id` = :item_id'
        );
        $this->execute($allRows, [
            ':checked' => (int) $fallback['value'],
            ':item_id' => (int) $itemId
        ]);

        foreach ($statuses as $status) {
            if ($status['lang'] === null) {
                continue;
            }
            $this->execute($stmt, [
                ':checked' => (int) $status['value'],
                ':item_id' => (int) $itemId,
                ':lang' => (int) $status['lang']
            ]);
        }
    }

    private function itemLabel($module, $moduleName, $itemId, array $rows, array $columns)
    {
        $row = $this->preferredLanguageRow($rows, in_array('lang', $columns, true));
        if ($moduleName === 'user') {
            $fullName = trim((string) ($row['firstname'] ?? '') . ' ' . (string) ($row['lastname'] ?? ''));
            if ($fullName !== '') {
                return $this->cleanLabel($fullName, $itemId);
            }
        }

        $candidates = ['title', 'name', 'subject', 'label', 'login', 'email', 'alias', 'value'];
        if (is_object($module) && isset($module->configDom) && $module->configDom instanceof \DOMDocument) {
            $lists = $module->configDom->getElementsByTagName('list');
            if ($lists->length > 0) {
                foreach ($lists->item(0)->getElementsByTagName('col') as $column) {
                    $name = trim((string) $column->getAttribute('name'));
                    if (preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                        $candidates[] = $name;
                    }
                }
            }
        }
        foreach (array_unique($candidates) as $candidate) {
            if (!in_array($candidate, $columns, true)) {
                continue;
            }
            $label = $this->cleanLabel($row[$candidate] ?? '', $itemId, false);
            if ($label !== '') {
                return $label;
            }
        }
        return '#' . (int) $itemId;
    }

    private function preferredLanguageRow(array $rows, $hasLang)
    {
        if (!$rows) {
            return [];
        }
        if ($hasLang && defined('PMS_DEFAULT_LANG')) {
            foreach ($rows as $row) {
                if ((int) ($row['lang'] ?? 0) === (int) PMS_DEFAULT_LANG) {
                    return $row;
                }
            }
        }
        return $rows[0];
    }

    private function cleanLabel($value, $itemId, $fallback = true)
    {
        if (!is_scalar($value) && $value !== null) {
            return $fallback ? '#' . (int) $itemId : '';
        }
        $value = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', trim($value));
        if (!is_string($value) || $value === '') {
            return $fallback ? '#' . (int) $itemId : '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, 250, 'UTF-8');
        }
        return substr($value, 0, 250);
    }

    private function clearOperationalData($moduleName, $itemId)
    {
        if ($this->lockAvailable) {
            $stmt = $this->prepare(
                'DELETE FROM `pm_edit_lock` WHERE `module` = :module AND `item_id` = :item_id'
            );
            $this->execute($stmt, [':module' => $moduleName, ':item_id' => (int) $itemId]);
        }
        if ($this->autosaveAvailable) {
            $stmt = $this->prepare(
                'DELETE FROM `pm_autosave` WHERE `module` = :module AND `item_key` = :item_key'
            );
            $this->execute($stmt, [':module' => $moduleName, ':item_key' => 'item:' . (int) $itemId]);
        }
    }

    private function recordActivity($moduleName, $itemId, $userId, $action)
    {
        if (!$this->activityAvailable
            || !in_array($action, ['trash', 'restore', 'delete'], true)
        ) {
            return;
        }
        try {
            $stmt = $this->prepare(
                'INSERT INTO `pm_activity` (`module`, `item_id`, `user_id`, `action`, `created_at`)
                 VALUES (:module, :item_id, :user_id, :action, :created_at)'
            );
            $this->execute($stmt, [
                ':module' => $moduleName,
                ':item_id' => (int) $itemId,
                ':user_id' => (int) $userId,
                ':action' => $action,
                ':created_at' => time()
            ]);
        } catch (\Throwable $exception) {
            error_log('Trash activity recording failed.');
        }
    }

    private function attachedMediaRows($moduleName, $itemId)
    {
        $fileTable = 'pm_' . $moduleName . '_file';
        if (!$this->tableExists($fileTable)) {
            return [];
        }
        $columns = DbUtils::dbListColumns($this->db, $fileTable);
        if (!is_array($columns)
            || !in_array('id', $columns, true)
            || !in_array('id_item', $columns, true)
            || !in_array('file', $columns, true)
            || !in_array('type', $columns, true)
        ) {
            return [];
        }
        $stmt = $this->prepare(
            'SELECT `id`, `file`, `type` FROM ' . DbUtils::quoteIdentifier($fileTable)
            . ' WHERE `id_item` = :item_id'
        );
        $this->execute($stmt, [':item_id' => (int) $itemId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            return [];
        }

        $unique = [];
        foreach ($rows as $row) {
            $fileId = (int) ($row['id'] ?? 0);
            $filename = basename((string) ($row['file'] ?? ''));
            $type = (string) ($row['type'] ?? '');
            if ($fileId <= 0 || $filename === '' || !in_array($type, ['image', 'other'], true)) {
                continue;
            }
            $unique[$fileId . ':' . $type . ':' . $filename] = [
                'id' => $fileId,
                'file' => $filename,
                'type' => $type
            ];
        }
        return array_values($unique);
    }

    private function deleteAttachedMediaRows($moduleName, $itemId)
    {
        $fileTable = 'pm_' . $moduleName . '_file';
        if (
            !$this->tableExists($fileTable)
            || !DbUtils::dbColumnExists($this->db, $fileTable, 'id_item')
        ) {
            return;
        }
        $delete = $this->prepare(
            'DELETE FROM ' . DbUtils::quoteIdentifier($fileTable) . ' WHERE `id_item` = :item_id'
        );
        $this->execute($delete, [':item_id' => (int) $itemId]);
    }

    /**
     * A hierarchy cannot be restored coherently after its parent has been
     * permanently removed. The editor must move/delete children first.
     */
    private function hasBlockingChildren($moduleName, $itemId)
    {
        $tableName = $moduleName === 'page' ? 'pm_page' : ($moduleName === 'menu' ? 'pm_menu' : '');
        if (
            $tableName === ''
            || !$this->tableExists($tableName)
            || !DbUtils::dbColumnExists($this->db, $tableName, 'id_parent')
        ) {
            return false;
        }

        $stmt = $this->prepare(
            'SELECT 1 FROM ' . DbUtils::quoteIdentifier($tableName)
            . ' WHERE `id_parent` = :item_id LIMIT 1'
        );
        $this->execute($stmt, [':item_id' => (int) $itemId]);
        return $stmt->fetchColumn() !== false;
    }

    private function hasVisiblePageChildren($itemId)
    {
        if (!$this->tableExists('pm_page')) {
            return false;
        }
        $stmt = $this->prepare(
            "SELECT 1 FROM `pm_page` p
             WHERE p.`id_parent` = :item_id
               AND NOT EXISTS (
                   SELECT 1 FROM `pm_trash` t
                   WHERE t.`module` = 'page' AND t.`item_id` = p.`id`
               )
             LIMIT 1"
        );
        $this->execute($stmt, [':item_id' => (int) $itemId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Items deleted by an existing foreign-key cascade. Their physical files
     * and technical records are not covered by that cascade.
     *
     * @return array<string,int[]>
     */
    private function dependentItems($moduleName, $itemId)
    {
        if ($moduleName !== 'page') {
            return [];
        }

        $dependents = [];
        foreach (['article', 'slide'] as $dependentModule) {
            $tableName = 'pm_' . $dependentModule;
            if (
                !$this->tableExists($tableName)
                || !DbUtils::dbColumnExists($this->db, $tableName, 'id_page')
            ) {
                continue;
            }
            $stmt = $this->prepare(
                'SELECT DISTINCT `id` FROM ' . DbUtils::quoteIdentifier($tableName)
                . ' WHERE `id_page` = :item_id'
            );
            $this->execute($stmt, [':item_id' => (int) $itemId]);
            $ids = array_values(array_filter(array_unique(array_map(
                'intval',
                $stmt->fetchAll(PDO::FETCH_COLUMN)
            )), static function ($id) {
                return $id > 0;
            }));
            if ($ids) {
                $dependents[$dependentModule] = $ids;
            }
        }

        return $dependents;
    }

    private function removeLooseReferences($moduleName, $itemId, array $dependentItems)
    {
        $targets = [$moduleName => [(int) $itemId]];
        foreach ($dependentItems as $dependentModule => $dependentIds) {
            $targets[$dependentModule] = $dependentIds;
        }

        if ($this->tableExists('pm_comment')) {
            $deleteComment = $this->prepare(
                'DELETE FROM `pm_comment` WHERE `item_type` = :module AND `id_item` = :item_id'
            );
            foreach ($targets as $targetModule => $targetIds) {
                if (!in_array($targetModule, ['page', 'article'], true)) {
                    continue;
                }
                foreach ($targetIds as $targetId) {
                    $this->execute($deleteComment, [
                        ':module' => $targetModule,
                        ':item_id' => (int) $targetId
                    ]);
                }
            }
        }

    }

    private function hasBlockingMenuReferences($moduleName, $itemId, array $dependentItems)
    {
        if (!$this->tableExists('pm_menu')) {
            return false;
        }
        $targets = [$moduleName => [(int) $itemId]];
        foreach ($dependentItems as $dependentModule => $dependentIds) {
            $targets[$dependentModule] = $dependentIds;
        }
        $stmt = $this->prepare(
            'SELECT 1 FROM `pm_menu` WHERE `item_type` = :module AND `id_item` = :item_id LIMIT 1'
        );
        foreach ($targets as $targetModule => $targetIds) {
            if (!in_array($targetModule, ['page', 'article'], true)) {
                continue;
            }
            foreach ($targetIds as $targetId) {
                $this->execute($stmt, [
                    ':module' => $targetModule,
                    ':item_id' => (int) $targetId
                ]);
                if ($stmt->fetchColumn() !== false) {
                    return true;
                }
            }
        }
        return false;
    }

    private function deleteDependentTrashMarkers($moduleName, array $itemIds)
    {
        if (!$itemIds) {
            return;
        }
        $delete = $this->prepare(
            'DELETE FROM `' . self::TABLE . '` WHERE `module` = :module AND `item_id` = :item_id'
        );
        foreach ($itemIds as $itemId) {
            $this->execute($delete, [
                ':module' => $moduleName,
                ':item_id' => (int) $itemId
            ]);
        }
    }

    private function mediaIsUsed($itemId)
    {
        if (!class_exists(MediaUsageService::class)) {
            return true;
        }
        try {
            $usagesByMedia = (new MediaUsageService($this->db))->getUsagesForMediaIds([(int) $itemId]);
            return !empty($usagesByMedia[(int) $itemId]);
        } catch (\Throwable $exception) {
            error_log('Unable to verify media usages before trash purge.');
            return true;
        }
    }

    private function removeAttachedMedia($moduleName, array $mediaRows)
    {
        if (!defined('SYSBASE') || !$mediaRows) {
            return;
        }
        $root = rtrim(str_replace('\\', '/', (string) SYSBASE), '/') . '/public/medias/' . $moduleName;
        foreach ($mediaRows as $row) {
            $fileId = (int) ($row['id'] ?? 0);
            $filename = basename((string) ($row['file'] ?? ''));
            $type = (string) ($row['type'] ?? '');
            if ($fileId <= 0 || $filename === '') {
                continue;
            }

            if ($moduleName === 'media') {
                foreach (['original', 'big', 'medium', 'small', 'other'] as $size) {
                    $this->removeMediaDirectory($root . '/' . $size . '/' . $fileId);
                }
                continue;
            }

            $sizes = $type === 'image' ? ['big', 'medium', 'small'] : ($type === 'other' ? ['other'] : []);
            foreach ($sizes as $size) {
                $this->removeMediaFiles($root . '/' . $size . '/' . $fileId, $filename);
            }
        }
    }

    private function removeMediaFiles($directory, $filename)
    {
        if (is_link($directory)) {
            @unlink($directory);
            return;
        }
        $webp = preg_replace('/\.[^.]+$/', '.webp', $filename);
        foreach (array_unique([$filename, (string) $webp]) as $candidate) {
            $path = $directory . '/' . basename($candidate);
            if ((is_file($path) || is_link($path)) && !@unlink($path)) {
                error_log('Unable to remove an attached media file after trash purge.');
            }
        }
        if (is_dir($directory)) {
            @rmdir($directory);
        }
    }

    private function removeMediaDirectory($directory)
    {
        if (is_link($directory)) {
            @unlink($directory);
            return;
        }
        if (!is_dir($directory)) {
            return;
        }
        $entries = scandir($directory);
        if (!is_array($entries)) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $directory . '/' . $entry;
            if ((is_file($path) || is_link($path)) && !@unlink($path)) {
                error_log('Unable to remove a media-library file after trash purge.');
            }
        }
        @rmdir($directory);
    }

    private function ownerName(array $entry)
    {
        $fullName = trim((string) ($entry['firstname'] ?? '') . ' ' . (string) ($entry['lastname'] ?? ''));
        if ($fullName !== '') {
            return $fullName;
        }
        $login = trim((string) ($entry['login'] ?? ''));
        $userId = (int) ($entry['deleted_by'] ?? 0);
        return $login !== '' ? $login : ($userId > 0 ? '#' . $userId : '');
    }

    private function moduleNames(array $modules)
    {
        $names = [];
        foreach ($modules as $module) {
            $name = $this->moduleName($module);
            if ($name !== null) {
                $names[$name] = $name;
            }
        }
        return array_slice(array_values($names), 0, 128);
    }

    private function moduleName($module)
    {
        if (is_object($module) && isset($module->name)) {
            $module = $module->name;
        }
        if (!is_string($module)
            || !preg_match('/^[a-z][a-z0-9_]{0,63}$/', $module)
        ) {
            return null;
        }
        return $module;
    }

    private function truthy($value)
    {
        return $value === true || $value === 1 || $value === '1';
    }

    private function tableExists($tableName)
    {
        if (array_key_exists($tableName, $this->tableCache)) {
            return $this->tableCache[$tableName];
        }
        try {
            $this->tableCache[$tableName] = DbUtils::dbTableExists($this->db, $tableName);
        } catch (\Throwable $exception) {
            $this->tableCache[$tableName] = false;
        }
        return $this->tableCache[$tableName];
    }

    private function transactionAlreadyActive()
    {
        try {
            return $this->db->inTransaction();
        } catch (\Throwable $exception) {
            return true;
        }
    }

    private function prepare($sql)
    {
        $stmt = $this->db->prepare($sql);
        if ($stmt === false) {
            throw new \RuntimeException('Unable to prepare a trash query.');
        }
        return $stmt;
    }

    private function execute($stmt, array $params)
    {
        if (!$stmt->execute($params)) {
            $info = $stmt->errorInfo();
            $message = is_array($info) && isset($info[2]) ? (string) $info[2] : 'Trash query failed.';
            throw new \RuntimeException($message);
        }
    }

    private function rollback()
    {
        try {
            if (is_object($this->db) && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
        } catch (\Throwable $exception) {
            error_log('Unable to roll back a trash transaction.');
        }
    }

    private function isIntegrityConflict(\Throwable $exception)
    {
        if ($exception instanceof \PDOException && (string) $exception->getCode() === '23000') {
            return true;
        }
        return strpos(strtolower($exception->getMessage()), 'duplicate') !== false;
    }

    private function fail($error)
    {
        $this->lastError = (string) $error;
        return false;
    }

    private function logFailure($operation, \Throwable $exception)
    {
        error_log('Trash ' . $operation . ' failed: ' . $exception->getMessage());
    }
}
