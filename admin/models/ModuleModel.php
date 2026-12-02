<?php

namespace DevCarl\Admin\Models;

use DevCarl\Common\Services\UploadService;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\FileUtils;
use PDO;

class ModuleModel
{
    /** The home flag of a page makes it the home page of the site, which has only one. */
    public const HOME_PAGE_TABLE = 'pm_page';

    protected $pms_db;
    protected $adminContext;
    protected $module;

    public $tableName;
    public $languages;

    public function __construct($db, $module)
    {
        $this->pms_db = $db;
        $this->module = $module;
        $this->tableName = 'pm_' . $module->name;
        DbUtils::quoteIdentifier($this->tableName);
        $this->adminContext = AdminContext::get();
        $multilingual = defined('MULTILINGUAL')
            ? (bool) MULTILINGUAL
            : (int) $module->multi === 1;
        $this->languages = $multilingual
            ? $this->adminContext->languages
            : [['id' => 0, 'title' => '', 'image' => '']];
    }

    public function updateStatus($tableName, $id, $status)
    {
        $table = $this->allowedTable($tableName);
        if ($table === null || (int) $id <= 0 || !in_array((int) $status, [0, 1, 2, 3], true)) {
            return false;
        }

        $stmt = $this->pms_db->prepare(
            'UPDATE ' . DbUtils::quoteIdentifier($table) . ' SET `checked` = :status WHERE `id` = :id'
        );
        return $stmt->execute([':id' => (int) $id, ':status' => (int) $status]);
    }

    public function displayHome($tableName, $id, $value)
    {
        $table = $this->allowedTable($tableName);
        if ($table === null || (int) $id <= 0 || !in_array((int) $value, [0, 1], true)) {
            return false;
        }
        if ($table === self::HOME_PAGE_TABLE) {
            return (int) $value === 1 && $this->makeHomePage((int) $id);
        }

        $stmt = $this->pms_db->prepare(
            'UPDATE ' . DbUtils::quoteIdentifier($table) . ' SET `home` = :value WHERE `id` = :id'
        );
        return $stmt->execute([':id' => (int) $id, ':value' => (int) $value]);
    }

    public function deleteFile($fileId, $redirect = true)
    {
        $fileId = (int) $fileId;
        if ($fileId <= 0 || !DbUtils::dbTableExists($this->pms_db, $this->tableName . '_file')) {
            return false;
        }

        $fileTable = DbUtils::quoteIdentifier($this->tableName . '_file');
        $mediaRoot = SYSBASE . 'public/medias/' . $this->module->name . '/';
        $stagedDirectories = [];
        $stagingRoot = '';
        $transactionStarted = false;
        $filename = '';
        $success = false;

        try {
            if ($this->pms_db->inTransaction()) {
                throw new \RuntimeException('A database transaction is already active.');
            }
            if (!$this->pms_db->beginTransaction()) {
                throw new \RuntimeException('Unable to start the module media deletion transaction.');
            }
            $transactionStarted = true;

            $stmt = $this->pms_db->prepare(
                'SELECT id, id_item, file FROM ' . $fileTable . ' WHERE id = :id LIMIT 1'
            );
            if (!$stmt || !$stmt->execute([':id' => $fileId])) {
                throw new \RuntimeException('Unable to read the module media record.');
            }
            $initialRow = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$initialRow) {
                $this->pms_db->rollBack();
                $transactionStarted = false;
                return false;
            }

            $parentStmt = $this->pms_db->prepare(
                'SELECT `id` FROM ' . DbUtils::quoteIdentifier($this->tableName)
                . ' WHERE `id` = :item_id FOR UPDATE'
            );
            if (!$parentStmt || !$parentStmt->execute([':item_id' => (int) $initialRow['id_item']])) {
                throw new \RuntimeException('Unable to lock the module media scope.');
            }

            $hasLanguage = DbUtils::dbColumnExists($this->pms_db, $this->tableName . '_file', 'lang');
            $hasRank = DbUtils::dbColumnExists($this->pms_db, $this->tableName . '_file', 'rank');
            $selectedColumns = ['id', 'id_item', 'file'];
            if ($hasLanguage) {
                $selectedColumns[] = 'lang';
            }
            if ($hasRank) {
                $selectedColumns[] = 'rank';
            }
            $stmt = $this->pms_db->prepare(
                'SELECT ' . implode(', ', array_map([DbUtils::class, 'quoteIdentifier'], $selectedColumns))
                . ' FROM ' . $fileTable . ' WHERE id = :id FOR UPDATE'
            );
            if (!$stmt || !$stmt->execute([':id' => $fileId])) {
                throw new \RuntimeException('Unable to lock the module media record.');
            }
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                $this->pms_db->rollBack();
                $transactionStarted = false;
                return false;
            }
            $row = $rows[0];
            $filename = basename((string) $row['file']);
            $itemId = (int) $row['id_item'];
            $this->stageMediaDirectories(
                $mediaRoot,
                $fileId,
                $stagingRoot,
                $stagedDirectories
            );

            if ($hasRank) {
                $rankScopes = [];
                foreach ($rows as $deletedRow) {
                    if (!isset($deletedRow['rank'])) {
                        continue;
                    }
                    $scopeItemId = (int) $deletedRow['id_item'];
                    $scopeLangId = $hasLanguage ? (int) $deletedRow['lang'] : null;
                    $scopeKey = $scopeItemId . ':' . ($scopeLangId === null ? '-' : $scopeLangId);
                    if (!isset($rankScopes[$scopeKey]) || (int) $deletedRow['rank'] < $rankScopes[$scopeKey]['rank']) {
                        $rankScopes[$scopeKey] = [
                            'item_id' => $scopeItemId,
                            'lang' => $scopeLangId,
                            'rank' => (int) $deletedRow['rank']
                        ];
                    }
                }
                foreach ($rankScopes as $rankScope) {
                    $rankSql = 'UPDATE ' . $fileTable
                        . ' SET `rank` = `rank` - 1'
                        . ' WHERE `id_item` = :item_id AND `rank` > :rank';
                    $rankParams = [
                        ':item_id' => $rankScope['item_id'],
                        ':rank' => $rankScope['rank']
                    ];
                    if ($rankScope['lang'] !== null) {
                        $rankSql .= ' AND `lang` = :lang';
                        $rankParams[':lang'] = $rankScope['lang'];
                    }
                    $rankStmt = $this->pms_db->prepare($rankSql);
                    if (!$rankStmt || !$rankStmt->execute($rankParams)) {
                        throw new \RuntimeException('Unable to update the module media ranks.');
                    }
                }
            }
            $delete = $this->pms_db->prepare('DELETE FROM ' . $fileTable . ' WHERE id = :id');
            if (!$delete || !$delete->execute([':id' => $fileId]) || $delete->rowCount() < 1) {
                throw new \RuntimeException('Unable to delete the module media record.');
            }
            if (!$this->pms_db->commit()) {
                throw new \RuntimeException('Unable to commit the module media deletion.');
            }
            $transactionStarted = false;
            $success = true;
        } catch (\Throwable $exception) {
            $restored = $this->restoreMediaDirectories($stagedDirectories);
            if ($transactionStarted && $this->pms_db->inTransaction()) {
                $this->pms_db->rollBack();
            }
            if (!$restored) {
                error_log('Unable to restore module media files for #' . $fileId . '.');
            } elseif ($stagingRoot !== '' && is_dir($stagingRoot)) {
                $this->removeDirectoryTree($stagingRoot);
            }
            error_log('Module media deletion failed: ' . $exception->getMessage());
            $success = false;
        }

        if ($success && $stagingRoot !== '' && !$this->removeDirectoryTree($stagingRoot)) {
            error_log('Unable to remove staged module media files for #' . $fileId . '.');
        }

        if ($redirect) {
            $message = $filename . ' - ' . $this->adminContext->texts[$success ? 'DELETE_SUCCESS' : 'UPDATE_ERROR'];
            $_SESSION[$success ? 'msg_success' : 'msg_error'][] = $message;
        }

        return $success;
    }

    /**
     * Replace a stored module media file without changing its identifier, name, or database rows.
     */
    public function replaceFile($fileId, array $upload, $itemId, $langId = null)
    {
        $fileId = (int) $fileId;
        $itemId = (int) $itemId;
        $langId = $langId === null ? null : (int) $langId;
        $fileTableName = $this->tableName . '_file';
        if ($fileId <= 0 || $itemId <= 0 || !DbUtils::dbTableExists($this->pms_db, $fileTableName)) {
            throw new \DomainException('The media to replace was not found.');
        }

        $fileTable = DbUtils::quoteIdentifier($fileTableName);
        $mediaRoot = SYSBASE . 'public/medias/' . $this->module->name . '/';
        $stageRoot = '';
        $changes = [];
        $transactionStarted = false;

        try {
            if ($this->pms_db->inTransaction()) {
                throw new \RuntimeException('A database transaction is already active.');
            }
            if (!$this->pms_db->beginTransaction()) {
                throw new \RuntimeException('Unable to start the module media replacement transaction.');
            }
            $transactionStarted = true;

            $hasLanguage = DbUtils::dbColumnExists($this->pms_db, $fileTableName, 'lang');
            $initialSql = 'SELECT `id_item` FROM ' . $fileTable
                . ' WHERE `id` = :id AND `id_item` = :item_id';
            $initialParams = [':id' => $fileId, ':item_id' => $itemId];
            if ($hasLanguage && $langId !== null) {
                $initialSql .= ' AND `lang` = :lang';
                $initialParams[':lang'] = $langId;
            }
            $initialSql .= ' LIMIT 1';
            $initialStmt = $this->pms_db->prepare($initialSql);
            if (!$initialStmt || !$initialStmt->execute($initialParams) || $initialStmt->fetchColumn() === false) {
                throw new \DomainException('The media to replace was not found.');
            }

            $parentStmt = $this->pms_db->prepare(
                'SELECT `id` FROM ' . DbUtils::quoteIdentifier($this->tableName)
                . ' WHERE `id` = :item_id FOR UPDATE'
            );
            if (!$parentStmt || !$parentStmt->execute([':item_id' => $itemId])) {
                throw new \RuntimeException('Unable to lock the module media scope.');
            }

            $rowStmt = $this->pms_db->prepare(
                'SELECT `id`, `id_item`, `file`, `type` FROM ' . $fileTable
                . ' WHERE `id` = :id AND `id_item` = :item_id FOR UPDATE'
            );
            if (!$rowStmt || !$rowStmt->execute([':id' => $fileId, ':item_id' => $itemId])) {
                throw new \RuntimeException('Unable to lock the module media record.');
            }
            $rows = $rowStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                throw new \DomainException('The media to replace was not found.');
            }

            $filename = basename((string) $rows[0]['file']);
            $type = (string) $rows[0]['type'];
            if ($filename === '' || !in_array($type, ['image', 'other'], true)) {
                throw new \DomainException('The stored media definition is invalid.');
            }
            foreach ($rows as $row) {
                if (basename((string) $row['file']) !== $filename || (string) $row['type'] !== $type) {
                    throw new \DomainException('The translated media definitions are inconsistent.');
                }
            }

            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $uploadedExtension = strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION));
            if ($extension === '' || $uploadedExtension !== $extension) {
                throw new \DomainException('The replacement file must use the same extension as the current file.');
            }
            $metadata = UploadService::validate($upload, [$extension]);
            if (($type === 'image') !== (bool) $metadata['is_image']) {
                throw new \DomainException('The replacement file must be of the same type as the current file.');
            }

            $stageRoot = rtrim($mediaRoot, '/\\') . '/.replace-' . $fileId . '-' . bin2hex(random_bytes(6));
            $sourceSize = $type === 'image' ? 'original' : 'other';
            $sourceDirectory = $stageRoot . '/new/' . $sourceSize;
            $metadata['filename'] = $filename;
            $metadata = UploadService::storeValidated($upload, $sourceDirectory, $metadata);
            $stagedSource = (string) $metadata['path'];
            $sizes = $type === 'image' ? ['original', 'big', 'medium', 'small'] : ['other'];

            if ($type === 'image') {
                $variantDefinitions = [
                    'big' => [(int) $this->module->max_w_big, (int) $this->module->max_h_big],
                    'medium' => [(int) $this->module->max_w_medium, (int) $this->module->max_h_medium],
                    'small' => [(int) $this->module->max_w_small, (int) $this->module->max_h_small]
                ];
                $variantSizes = ['big'];
                if ((int) $this->module->resizing === 1) {
                    $variantSizes[] = 'medium';
                    $variantSizes[] = 'small';
                }
                foreach (array_keys($variantDefinitions) as $size) {
                    if (is_dir($mediaRoot . $size . '/' . $fileId)) {
                        $variantSizes[] = $size;
                    }
                }
                $variantSizes = array_values(array_unique($variantSizes));
                $webpFilename = in_array($extension, ['jpg', 'jpeg', 'png'], true)
                    ? preg_replace('/\.[^.]+$/', '.webp', $filename)
                    : null;
                $requiredWebpSizes = [];
                if (is_string($webpFilename)) {
                    foreach (['original', 'big', 'medium', 'small'] as $size) {
                        if (is_file($mediaRoot . $size . '/' . $fileId . '/' . $webpFilename)) {
                            $requiredWebpSizes[] = $size;
                        }
                    }
                }

                foreach ($variantSizes as $size) {
                    [$maxWidth, $maxHeight] = $variantDefinitions[$size];
                    if ($maxWidth <= 0 || $maxHeight <= 0) {
                        throw new \RuntimeException('The module image dimensions are invalid.');
                    }
                    $destination = $stageRoot . '/new/' . $size;
                    UploadService::ensureDirectory($destination);
                    $variantPath = FileUtils::imgResize(
                        $stagedSource,
                        $destination,
                        $maxWidth,
                        $maxHeight,
                        null,
                        $filename
                    );
                    if ($variantPath === false || basename($variantPath) !== $filename) {
                        throw new \RuntimeException('Unable to create replacement image variants.');
                    }
                }

                if (in_array('original', $requiredWebpSizes, true) && is_string($webpFilename)) {
                    $webpStage = $stageRoot . '/original-webp';
                    UploadService::ensureDirectory($webpStage);
                    $webpSource = FileUtils::imgResize(
                        $stagedSource,
                        $webpStage,
                        (int) $metadata['width'],
                        (int) $metadata['height'],
                        null,
                        $filename
                    );
                    $generatedWebp = $webpStage . '/' . $webpFilename;
                    if ($webpSource === false || !is_file($generatedWebp)
                        || !rename($generatedWebp, $sourceDirectory . '/' . $webpFilename)
                    ) {
                        throw new \RuntimeException('Unable to preserve the original WEBP sidecar.');
                    }
                }
                foreach ($requiredWebpSizes as $size) {
                    if (!is_string($webpFilename)
                        || !is_file($stageRoot . '/new/' . $size . '/' . $webpFilename)
                    ) {
                        throw new \RuntimeException('Unable to preserve the referenced WEBP image variants.');
                    }
                }
            }

            $this->installReplacementDirectories(
                $mediaRoot,
                $fileId,
                $stageRoot,
                $sizes,
                $changes
            );

            if (!$this->pms_db->commit()) {
                throw new \RuntimeException('Unable to commit the module media replacement.');
            }
            $transactionStarted = false;
        } catch (\Throwable $exception) {
            $restored = $this->restoreReplacementDirectories($changes);
            if ($transactionStarted && $this->pms_db->inTransaction()) {
                $this->pms_db->rollBack();
            }
            if ($restored && $stageRoot !== '' && is_dir($stageRoot)) {
                $this->removeDirectoryTree($stageRoot);
            } elseif (!$restored) {
                error_log('Unable to restore module media files after replacement of #' . $fileId . '.');
            }
            throw $exception;
        }

        if ($stageRoot !== '' && !$this->removeDirectoryTree($stageRoot)) {
            error_log('Unable to remove module media replacement staging files for #' . $fileId . '.');
        }
        clearstatcache();
        $displayPath = '';
        if ($type === 'image') {
            foreach (['big', 'medium', 'small'] as $size) {
                $candidate = $mediaRoot . $size . '/' . $fileId . '/' . $filename;
                if (is_file($candidate)) {
                    $displayPath = FileUtils::preferredImagePath($candidate);
                    break;
                }
            }
        } else {
            $candidate = $mediaRoot . 'other/' . $fileId . '/' . $filename;
            if (is_file($candidate)) {
                $displayPath = $candidate;
            }
        }

        $bytes = $displayPath !== '' && is_file($displayPath) ? @filesize($displayPath) : false;
        $fileSize = FileUtils::fileSizeConvert($bytes === false ? 0 : (int) $bytes);
        if ($type === 'image' && $displayPath !== '') {
            $dimensions = @getimagesize($displayPath);
            if (is_array($dimensions)) {
                $fileSize = (int) $dimensions[0] . ' x ' . (int) $dimensions[1] . ' | ' . $fileSize;
            }
        }
        return ['filesize' => $fileSize];
    }

    public function updateRank($table, $id, $itemId = 0)
    {
        $table = $this->allowedTable($table);
        $id = (int) $id;
        if ($table === null || $id <= 0) {
            return false;
        }

        $quotedTable = DbUtils::quoteIdentifier($table);
        $rankStmt = $this->pms_db->prepare('SELECT `rank` FROM ' . $quotedTable . ' WHERE `id` = :id LIMIT 1');
        $rankStmt->execute([':id' => $id]);
        $rank = $rankStmt->fetchColumn();
        if ($rank === false || $rank === null) {
            return true;
        }

        $query = 'UPDATE ' . $quotedTable . ' SET `rank` = `rank` - 1 WHERE `rank` > :rank';
        $params = [':rank' => (int) $rank];
        if ((int) $itemId > 0 && DbUtils::dbColumnExists($this->pms_db, $table, 'id_item')) {
            $query .= ' AND `id_item` = :id_item';
            $params[':id_item'] = (int) $itemId;
        }

        return $this->pms_db->prepare($query)->execute($params);
    }

    public function completeLangModule($module, $langId, $loop = false)
    {
        $langId = (int) $langId;
        try {
            DbUtils::quoteIdentifier($module);
        } catch (\InvalidArgumentException $e) {
            return false;
        }
        if (
            $langId <= 0
            || strpos($module, 'pm_') !== 0
            || !DbUtils::dbTableExists($this->pms_db, $module)
            || !DbUtils::dbColumnExists($this->pms_db, $module, 'lang')
        ) {
            return false;
        }
        if (!$this->keyedByLanguage($module)) {
            // Its lang column is the language of a row (a booking, a message), not a translation:
            // copying its rows would only duplicate their ids.
            return true;
        }

        $title = DbUtils::dbGetFieldValue($this->pms_db, 'pm_lang', 'title', $langId);
        $table = DbUtils::quoteIdentifier($module);
        $defaultStmt = $this->pms_db->prepare('SELECT * FROM ' . $table . ' WHERE `lang` = :lang ORDER BY `id`');
        if (!$defaultStmt->execute([':lang' => (int) PMS_DEFAULT_LANG])) {
            return false;
        }

        $existingStmt = $this->pms_db->prepare(
            'SELECT * FROM ' . $table . ' WHERE `lang` = :lang ORDER BY `id`'
        );
        if (!$existingStmt->execute([':lang' => $langId])) {
            return false;
        }
        $existingById = [];
        foreach ($existingStmt->fetchAll(PDO::FETCH_ASSOC) as $existingRow) {
            $existingById[(int) $existingRow['id']] = $existingRow;
        }

        $success = true;
        foreach ($defaultStmt->fetchAll(PDO::FETCH_ASSOC) as $defaultRow) {
            $id = (int) $defaultRow['id'];
            $existing = $existingById[$id] ?? null;

            if ($existing) {
                $merged = $existing;
                foreach ($merged as $column => $value) {
                    if ($column !== 'id' && $column !== 'lang' && ($value === '' || $value === null)) {
                        $merged[$column] = $defaultRow[$column] ?? null;
                    }
                }
                $success = DbUtils::dbPrepareUpdate($this->pms_db, $module, $merged)->execute() && $success;
            } else {
                $defaultRow['lang'] = $langId;
                $success = DbUtils::dbPrepareInsert($this->pms_db, $module, $defaultRow)->execute() && $success;
            }
        }

        if (!$loop) {
            $_SESSION[$success ? 'msg_success' : 'msg_error'][] = $title . ' - '
                . $this->adminContext->texts[$success ? 'TRANSLATE_SUCCESS' : 'UPDATE_ERROR'];
        }
        if ($success && substr($module, -5) !== '_file') {
            $fileTable = $module . '_file';
            if (DbUtils::dbTableExists($this->pms_db, $fileTable)) {
                $success = $this->completeLangModule($fileTable, $langId, true);
            }
        }

        return $success;
    }

    public function completeLang($langId)
    {
        $success = true;
        foreach ($this->adminContext->discoverModules() as $module) {
            foreach (self::languageTables($module) as $table) {
                if (
                    !DbUtils::dbTableExists($this->pms_db, $table)
                    || !DbUtils::dbColumnExists($this->pms_db, $table, 'lang')
                ) {
                    continue;
                }
                $success = $this->completeLangModule($table, (int) $langId, true) && $success;
            }
        }

        $title = DbUtils::dbGetFieldValue($this->pms_db, 'pm_lang', 'title', (int) $langId);
        $_SESSION[$success ? 'msg_success' : 'msg_error'][] = $title . ' - '
            . $this->adminContext->texts[$success ? 'TRANSLATE_SUCCESS' : 'UPDATE_ERROR'];

        return $success;
    }

    /**
     * Tables of a module that hold translations: its own table and the related
     * tables its form declares multilingual (<table multi="1">, such as the
     * fields of a form), the tables it refers to first. None for a module that
     * is not multilingual, whose lang column tells the language of a row.
     *
     * @param Module|object $module
     * @return string[]
     */
    public static function languageTables($module)
    {
        if ((int) ($module->multi ?? 0) !== 1 || !preg_match('/^[a-z][a-z0-9_]*$/', (string) ($module->name ?? ''))) {
            return [];
        }
        $tables = ['pm_' . $module->name];
        $dom = $module->configDom ?? null;
        if ($dom instanceof \DOMDocument) {
            foreach ($dom->getElementsByTagName('table') as $table) {
                $name = (string) $table->getAttribute('name');
                if ((int) $table->getAttribute('multi') === 1 && preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                    $tables[] = 'pm_' . $name;
                }
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * Whether the primary key of a table holds its lang column: one row per language.
     */
    private function keyedByLanguage($table)
    {
        $statement = $this->pms_db->prepare(
            'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE()'
            . " AND TABLE_NAME = :table_name AND CONSTRAINT_NAME = 'PRIMARY' AND COLUMN_NAME = 'lang' LIMIT 1"
        );

        return $statement !== false && $statement->execute([':table_name' => $table]) && $statement->fetchColumn() !== false;
    }

    /**
     * A published page becomes the home page of the site and takes the flag
     * from every other page. The home page is never removed on its own: the
     * site would have none. ("Show on homepage" once flagged each page it was
     * clicked on, and menus, canonical addresses and sitemap led to the root.)
     */
    private function makeHomePage(int $id): bool
    {
        $published = $this->pms_db->prepare('SELECT 1 FROM pm_page WHERE `id` = :id AND `checked` = 1 LIMIT 1');
        if (!$published || !$published->execute([':id' => $id]) || $published->fetchColumn() === false) {
            return false;
        }

        $started = !$this->pms_db->inTransaction() && $this->pms_db->beginTransaction();
        try {
            $others = $this->pms_db->prepare('UPDATE pm_page SET `home` = 0 WHERE `id` <> :id');
            $page = $this->pms_db->prepare('UPDATE pm_page SET `home` = 1 WHERE `id` = :id');
            $done = $others && $page && $others->execute([':id' => $id]) && $page->execute([':id' => $id]);
        } catch (\Throwable $e) {
            $done = false;
        }
        if ($started) {
            $done ? $this->pms_db->commit() : $this->pms_db->rollBack();
        }

        return $done;
    }

    private function allowedTable($table)
    {
        $allowed = [$this->tableName, $this->tableName . '_file'];
        return is_string($table) && in_array($table, $allowed, true) ? $table : null;
    }

    private function installReplacementDirectories(
        $mediaRoot,
        $fileId,
        $stageRoot,
        array $sizes,
        array &$changes
    ) {
        $changes = [];
        foreach ($sizes as $size) {
            $final = rtrim($mediaRoot, '/\\') . '/' . $size . '/' . (int) $fileId;
            $replacement = rtrim($stageRoot, '/\\') . '/new/' . $size;
            $backup = rtrim($stageRoot, '/\\') . '/backup/' . $size;
            $hadOriginal = is_dir($final);

            if ($hadOriginal) {
                UploadService::ensureDirectory(dirname($backup));
                if (!@rename($final, $backup)) {
                    throw new \RuntimeException('Unable to back up the current module media files.');
                }
            }

            $changeIndex = count($changes);
            $changes[] = [
                'final' => $final,
                'replacement' => $replacement,
                'backup' => $backup,
                'had_original' => $hadOriginal,
                'installed' => false
            ];

            if (is_dir($replacement)) {
                UploadService::ensureDirectory(dirname($final));
                if (!@rename($replacement, $final)) {
                    throw new \RuntimeException('Unable to install the replacement module media files.');
                }
                $changes[$changeIndex]['installed'] = true;
            }
        }
    }

    private function restoreReplacementDirectories(array $changes)
    {
        $success = true;
        foreach (array_reverse($changes) as $change) {
            if ($change['installed'] && is_dir($change['final'])
                && !$this->removeDirectoryTree($change['final'])
            ) {
                $success = false;
            }
            if ($change['had_original'] && is_dir($change['backup'])) {
                if (file_exists($change['final']) || !@rename($change['backup'], $change['final'])) {
                    $success = false;
                }
            }
        }
        return $success;
    }

    private function stageMediaDirectories($mediaRoot, $fileId, &$stagingRoot, array &$stagedDirectories)
    {
        $sizes = ['other', 'original', 'big', 'medium', 'small'];
        $stagingRoot = '';
        $stagedDirectories = [];

        try {
            foreach ($sizes as $size) {
                $source = rtrim($mediaRoot, '/\\') . '/' . $size . '/' . (int) $fileId;
                if (!is_dir($source)) {
                    continue;
                }
                if ($stagingRoot === '') {
                    $stagingRoot = rtrim($mediaRoot, '/\\') . '/.delete-' . (int) $fileId . '-' . bin2hex(random_bytes(6));
                    if (!@mkdir($stagingRoot, 0755, true) && !is_dir($stagingRoot)) {
                        throw new \RuntimeException('Unable to create the module media staging directory.');
                    }
                }
                $staged = $stagingRoot . '/' . $size;
                if (!@rename($source, $staged)) {
                    throw new \RuntimeException('Unable to stage the module media directory.');
                }
                $stagedDirectories[] = ['source' => $source, 'staged' => $staged];
            }
        } catch (\Throwable $exception) {
            $restored = $this->restoreMediaDirectories($stagedDirectories);
            if ($restored && $stagingRoot !== '' && is_dir($stagingRoot)) {
                $this->removeDirectoryTree($stagingRoot);
            }
            throw $exception;
        }

    }

    private function restoreMediaDirectories(array $stagedDirectories)
    {
        $success = true;
        foreach (array_reverse($stagedDirectories) as $paths) {
            if (!is_dir($paths['staged'])) {
                continue;
            }
            $parent = dirname($paths['source']);
            if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
                $success = false;
                continue;
            }
            if (file_exists($paths['source']) || !rename($paths['staged'], $paths['source'])) {
                $success = false;
            }
        }
        return $success;
    }

    private function removeDirectoryTree($directory)
    {
        if (!is_dir($directory)) {
            return true;
        }

        try {
            $success = true;
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $entry) {
                if ($entry->isDir() && !$entry->isLink()) {
                    if (!@rmdir($entry->getPathname()) && is_dir($entry->getPathname())) {
                        $success = false;
                    }
                } elseif (!@unlink($entry->getPathname()) && file_exists($entry->getPathname())) {
                    $success = false;
                }
            }
            if (!@rmdir($directory) && is_dir($directory)) {
                $success = false;
            }
            return $success;
        } catch (\Throwable $exception) {
            return false;
        }
    }
}
