<?php

namespace DevCarl\Admin\Services;

use DevCarl\Common\Services\UploadService;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\FileUtils;
use PDO;

class MediaLibraryService
{
    private const IMAGE_VARIANTS = [
        ['big', 1920, 1280],
        ['medium', 960, 720],
        ['small', 480, 360]
    ];
    private const STORAGE_DIRECTORIES = ['original', 'big', 'medium', 'small', 'other'];

    private $db;
    private $available;
    private $foldersAvailable;
    private $focalPointAvailable;

    public function __construct($db)
    {
        $this->db = $db;
        $this->available = $db !== false
            && DbUtils::dbTableExists($db, 'pm_media')
            && DbUtils::dbTableExists($db, 'pm_media_file');
        $this->foldersAvailable = $this->available
            && DbUtils::dbTableExists($db, 'pm_media_folder')
            && DbUtils::dbColumnExists($db, 'pm_media', 'folder_id');
        $this->focalPointAvailable = $this->available
            && DbUtils::dbColumnExists($db, 'pm_media_file', 'focal_x')
            && DbUtils::dbColumnExists($db, 'pm_media_file', 'focal_y');
    }

    public function isAvailable()
    {
        return $this->available;
    }

    public function search($query = '', $limit = 60, $type = 'all', $folderId = null)
    {
        if (!$this->available) return [];
        $limit = max(1, min(100, (int) $limit));
        $sql = 'SELECT f.id, f.id_item AS media_id, f.file, f.label, f.type'
            . ($this->focalPointAvailable ? ', f.focal_x, f.focal_y' : ', 50 AS focal_x, 50 AS focal_y')
            . ($this->foldersAvailable ? ', m.folder_id' : ', NULL AS folder_id') . '
                FROM `pm_media_file` f'
            . ($this->foldersAvailable ? ' INNER JOIN `pm_media` m ON m.id = f.id_item' : '') . '
                WHERE f.file != \'\'';
        $params = [];
        if (in_array($type, ['image', 'other'], true)) {
            $sql .= ' AND f.type = :type';
            $params[':type'] = $type;
        }
        if ($this->foldersAvailable && $folderId !== null) {
            if ((int) $folderId > 0) {
                $sql .= ' AND m.folder_id = :folder_id';
                $params[':folder_id'] = (int) $folderId;
            } else {
                $sql .= ' AND m.folder_id IS NULL';
            }
        }
        $query = trim((string) $query);
        if ($query !== '') {
            $sql .= ' AND (f.file LIKE :query OR f.label LIKE :query)';
            $params[':query'] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';
        }
        $sql .= ' ORDER BY f.id DESC LIMIT ' . $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $item = $this->formatItem($row);
            if ($item !== null) $items[] = $item;
        }
        return $items;
    }

    public function uploadImage(array $upload, $folderId = null)
    {
        $item = $this->uploadFile($upload, true, $folderId);
        if (($item['type'] ?? '') !== 'image') throw new \RuntimeException('An image is required.');
        return $item;
    }

    public function uploadFile(array $upload, $imagesOnly = false, $folderId = null)
    {
        if (!$this->available) throw new \RuntimeException('Media library is not installed.');

        $allowedExtensions = $imagesOnly
            ? ['jpg', 'jpeg', 'png', 'gif', 'webp']
            : ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'txt', 'csv', 'mp4', 'mov', 'webm'];
        $metadata = UploadService::validate($upload, $allowedExtensions);
        $fileId = 0;

        if (!$this->db->beginTransaction()) {
            throw new \RuntimeException('Unable to start media upload.');
        }
        try {
            if ($this->foldersAvailable && (int) $folderId > 0) {
                $this->assertFolderExists((int) $folderId);
                $stmt = $this->db->prepare('INSERT INTO `pm_media` (`folder_id`) VALUES (:folder_id)');
                if (!$stmt || !$stmt->execute([':folder_id' => (int) $folderId])) {
                    throw new \RuntimeException('Unable to create the media record.');
                }
            } else {
                if ($this->db->exec('INSERT INTO `pm_media` () VALUES ()') === false) {
                    throw new \RuntimeException('Unable to create the media record.');
                }
            }
            $mediaId = (int) $this->db->lastInsertId();
            if ($mediaId <= 0) {
                throw new \RuntimeException('No media identifier was returned.');
            }
            $type = $metadata['is_image'] ? 'image' : 'other';
            $stmt = $this->db->prepare(
                'INSERT INTO `pm_media_file` (`id_item`, `home`, `checked`, `rank`, `file`, `label`, `type`)
                 VALUES (:media_id, 0, 1, 0, \'\', \'\', :type)'
            );
            if (!$stmt || !$stmt->execute([':media_id' => $mediaId, ':type' => $type])) {
                throw new \RuntimeException('Unable to create the media file record.');
            }
            $fileId = (int) $this->db->lastInsertId();
            if ($fileId <= 0) {
                throw new \RuntimeException('No media file identifier was returned.');
            }

            $originalDir = SYSBASE . 'public/medias/media/' . ($type === 'image' ? 'original' : 'other') . '/' . $fileId;
            $metadata = UploadService::storeValidated($upload, $originalDir, $metadata);
            $filename = basename($metadata['filename']);
            if ($type === 'image') {
                foreach (self::IMAGE_VARIANTS as [$size, $width, $height]) {
                    $destination = SYSBASE . 'public/medias/media/' . $size . '/' . $fileId;
                    UploadService::ensureDirectory($destination);
                    $variantPath = FileUtils::imgResize($metadata['path'], $destination, $width, $height, null, $filename);
                    if ($variantPath === false || basename($variantPath) !== $filename) {
                        throw new \RuntimeException('Unable to create media variants.');
                    }
                }
            }

            $originalLabel = mb_substr(pathinfo(basename((string) ($upload['name'] ?? '')), PATHINFO_FILENAME), 0, 250);
            $update = $this->db->prepare('UPDATE `pm_media_file` SET `file` = :file, `label` = :label WHERE id = :id');
            if (!$update || !$update->execute([':file' => $filename, ':label' => $originalLabel, ':id' => $fileId])) {
                throw new \RuntimeException('Unable to finalize the media file record.');
            }
            if (!$this->db->commit()) {
                throw new \RuntimeException('Unable to commit the media upload.');
            }

            return $this->formatItem([
                'id' => $fileId,
                'media_id' => $mediaId,
                'file' => $filename,
                'label' => $originalLabel,
                'type' => $type,
                'folder_id' => (int) $folderId > 0 ? (int) $folderId : null
            ]);
        } catch (\Throwable $exception) {
            try {
                if ($this->db->inTransaction()) $this->db->rollBack();
            } catch (\Throwable $rollbackException) {
                error_log('Media database rollback failed: ' . $rollbackException->getMessage());
            }
            if ($fileId > 0 && !$this->deleteAllMediaVariants($fileId)) {
                error_log('Unable to completely remove media files after a failed upload (file ID ' . $fileId . ').');
            }
            throw $exception;
        }
    }

    public function foldersAvailable()
    {
        return $this->foldersAvailable;
    }

    public function getFolders()
    {
        if (!$this->foldersAvailable) return [];
        $rows = $this->db->query('SELECT id, parent_id, name FROM `pm_media_folder` ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
        $children = [];
        foreach ($rows as $row) $children[(int) ($row['parent_id'] ?? 0)][] = $row;
        $result = [];
        $walk = function ($parentId, $depth) use (&$walk, &$children, &$result) {
            foreach ($children[$parentId] ?? [] as $row) {
                $row['id'] = (int) $row['id'];
                $row['parent_id'] = (int) ($row['parent_id'] ?? 0);
                $row['depth'] = $depth;
                $result[] = $row;
                $walk($row['id'], $depth + 1);
            }
        };
        $walk(0, 0);
        return $result;
    }

    public function browse($query = '', $limit = 60, $type = 'all', $folderId = 0)
    {
        $folders = $this->getFolders();
        $folderId = max(0, (int) $folderId);
        $foldersById = [];
        foreach ($folders as $folder) $foldersById[$folder['id']] = $folder;
        if ($folderId > 0 && !isset($foldersById[$folderId])) $folderId = 0;

        $children = array_values(array_filter($folders, static function ($folder) use ($folderId) {
            return (int) $folder['parent_id'] === $folderId;
        }));
        $breadcrumbs = [];
        $cursor = $folderId;
        while ($cursor > 0 && isset($foldersById[$cursor])) {
            array_unshift($breadcrumbs, $foldersById[$cursor]);
            $cursor = (int) $foldersById[$cursor]['parent_id'];
        }

        return [
            'folder_id' => $folderId,
            'parent_folder_id' => $folderId > 0 ? (int) ($foldersById[$folderId]['parent_id'] ?? 0) : 0,
            'folders' => $children,
            'all_folders' => $folders,
            'breadcrumbs' => $breadcrumbs,
            'items' => $this->search($query, $limit, $type, $this->foldersAvailable ? $folderId : null)
        ];
    }

    public function createFolder($name, $parentId = null)
    {
        if (!$this->foldersAvailable) throw new \RuntimeException('Media folders are not installed.');
        $name = trim((string) $name);
        if ($name === '' || mb_strlen($name) > 120) throw new \InvalidArgumentException('Invalid folder name.');
        $parentId = (int) $parentId;
        if ($parentId > 0) $this->assertFolderExists($parentId);
        $stmt = $this->db->prepare('INSERT INTO `pm_media_folder` (`parent_id`, `name`) VALUES (:parent_id, :name)');
        $stmt->bindValue(':parent_id', $parentId > 0 ? $parentId : null, $parentId > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':name', $name);
        $stmt->execute();
        return (int) $this->db->lastInsertId();
    }

    public function deleteFolder($folderId)
    {
        if (!$this->foldersAvailable) throw new \RuntimeException('Media folders are not installed.');
        $folderId = (int) $folderId;
        $this->assertFolderExists($folderId);
        $stmt = $this->db->prepare('SELECT (SELECT COUNT(*) FROM `pm_media_folder` WHERE parent_id = :child_id) + (SELECT COUNT(*) FROM `pm_media` WHERE folder_id = :media_id)');
        $stmt->execute([':child_id' => $folderId, ':media_id' => $folderId]);
        if ((int) $stmt->fetchColumn() > 0) throw new \RuntimeException('The folder is not empty.');
        $stmt = $this->db->prepare('DELETE FROM `pm_media_folder` WHERE id = :id');
        $stmt->execute([':id' => $folderId]);
    }

    public function moveMedia($mediaId, $folderId = null)
    {
        if (!$this->foldersAvailable) throw new \RuntimeException('Media folders are not installed.');
        $folderId = (int) $folderId;
        if ($folderId > 0) $this->assertFolderExists($folderId);
        $stmt = $this->db->prepare('UPDATE `pm_media` SET folder_id = :folder_id WHERE id = :id');
        $stmt->bindValue(':folder_id', $folderId > 0 ? $folderId : null, $folderId > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':id', (int) $mediaId, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function updateLabel($fileId, $label)
    {
        $label = trim((string) $label);
        if (mb_strlen($label) > 250) throw new \InvalidArgumentException('Invalid media label.');
        $stmt = $this->db->prepare('UPDATE `pm_media_file` SET label = :label WHERE id = :id');
        $stmt->execute([':label' => $label, ':id' => (int) $fileId]);
    }

    public function updateFocalPoint($fileId, $x, $y)
    {
        if (!$this->focalPointAvailable) throw new \DomainException('The focal point database update is required.');
        $fileId = (int) $fileId;
        $x = round((float) $x, 2);
        $y = round((float) $y, 2);
        if ($fileId <= 0 || $x < 0 || $x > 100 || $y < 0 || $y > 100) {
            throw new \InvalidArgumentException('Invalid focal point.');
        }
        $stmt = $this->db->prepare("UPDATE `pm_media_file` SET focal_x = :x, focal_y = :y WHERE id = :id AND type = 'image'");
        $stmt->execute([':x' => $x, ':y' => $y, ':id' => $fileId]);
        if ($stmt->rowCount() !== 1) throw new \InvalidArgumentException('Unknown image.');
    }

    public function replaceMedia($mediaId, array $upload)
    {
        $row = null;
        $stageRoot = '';
        $sizes = [];
        $replacementFilenames = [];
        $changes = [];

        if (!$this->db->beginTransaction()) {
            throw new \RuntimeException('Unable to start media replacement.');
        }
        try {
            $stmt = $this->db->prepare(
                'SELECT id, id_item AS media_id, file, label, type
                 FROM `pm_media_file`
                 WHERE id_item = :media_id
                 FOR UPDATE'
            );
            if (!$stmt->execute([':media_id' => (int) $mediaId])) {
                throw new \RuntimeException('Unable to lock the media to replace.');
            }
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new \DomainException('The media to replace was not found.');

            $fileId = (int) $row['id'];
            $filename = basename((string) $row['file']);
            $type = (string) $row['type'];
            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $uploadedExtension = strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION));
            if ($extension === '' || $uploadedExtension !== $extension) {
                throw new \DomainException('The replacement file must use the same extension as the current file.');
            }

            $metadata = UploadService::validate($upload, [$extension]);
            if (($type === 'image') !== (bool) $metadata['is_image']) {
                throw new \DomainException('The replacement file must be of the same type as the current file.');
            }

            $sizes = $type === 'image' ? ['original', 'big', 'medium', 'small'] : ['other'];
            $stageRoot = SYSBASE . 'public/medias/media/.replace-' . $fileId . '-' . bin2hex(random_bytes(6));
            $backupRoot = $stageRoot . '/backup';
            $sourceSize = $type === 'image' ? 'original' : 'other';
            $sourceStage = $stageRoot . '/new/' . $sourceSize;
            $metadata['filename'] = $filename;
            $metadata = UploadService::storeValidated($upload, $sourceStage, $metadata);
            $stagedOriginal = (string) $metadata['path'];

            if ($type === 'image') {
                foreach (self::IMAGE_VARIANTS as [$size, $width, $height]) {
                    $destination = $stageRoot . '/new/' . $size;
                    UploadService::ensureDirectory($destination);
                    $variantPath = FileUtils::imgResize($stagedOriginal, $destination, $width, $height, null, $filename);
                    if ($variantPath === false || basename($variantPath) !== $filename) {
                        throw new \RuntimeException('Unable to create replacement image variants.');
                    }
                }
            }

            $replacementFilenames = [$filename];
            if ($type === 'image') {
                $webpFilename = preg_replace('/\.[^.]+$/', '.webp', $filename);
                if (is_string($webpFilename) && $webpFilename !== $filename) {
                    $replacementFilenames[] = $webpFilename;
                }
            }

            if ($type === 'image' && in_array($extension, ['jpg', 'jpeg', 'png'], true) && isset($webpFilename)) {
                foreach ($sizes as $size) {
                    $currentWebp = SYSBASE . 'public/medias/media/' . $size . '/' . $fileId . '/' . $webpFilename;
                    $stagedWebp = $stageRoot . '/new/' . $size . '/' . $webpFilename;
                    if (is_file($currentWebp) && !is_file($stagedWebp)) {
                        throw new \RuntimeException('Unable to preserve the optimized media variant during replacement.');
                    }
                }
            }

            foreach ($sizes as $size) {
                $finalDirectory = SYSBASE . 'public/medias/media/' . $size . '/' . $fileId;
                UploadService::ensureDirectory($finalDirectory);
                $backupDirectory = $backupRoot . '/' . $size;
                UploadService::ensureDirectory($backupDirectory);

                foreach ($replacementFilenames as $replacementFilename) {
                    $finalPath = $finalDirectory . '/' . $replacementFilename;
                    $backupPath = $backupDirectory . '/' . $replacementFilename;
                    $hadOriginal = is_file($finalPath);
                    if ($hadOriginal && !rename($finalPath, $backupPath)) {
                        throw new \RuntimeException('Unable to back up the current media file.');
                    }

                    $changeIndex = count($changes);
                    $changes[] = [
                        'final' => $finalPath,
                        'backup' => $backupPath,
                        'had_original' => $hadOriginal,
                        'installed' => false
                    ];

                    $newPath = $stageRoot . '/new/' . $size . '/' . $replacementFilename;
                    if ($replacementFilename === $filename && !is_file($newPath)) {
                        throw new \RuntimeException('The staged replacement media file is missing.');
                    }
                    if (is_file($newPath)) {
                        if (!rename($newPath, $finalPath)) {
                            throw new \RuntimeException('Unable to install the replacement media file.');
                        }
                        $changes[$changeIndex]['installed'] = true;
                    }
                }
            }

            if (!$this->db->commit()) throw new \RuntimeException('Unable to commit media replacement.');
        } catch (\Throwable $exception) {
            $restored = true;
            foreach (array_reverse($changes) as $change) {
                if ($change['installed'] && is_file($change['final']) && !@unlink($change['final'])) {
                    error_log('Unable to remove a partially installed replacement media file.');
                    $restored = false;
                }
                if ($change['had_original'] && is_file($change['backup'])) {
                    if (is_file($change['final']) || !@rename($change['backup'], $change['final'])) {
                        error_log('Unable to restore a media file after a failed replacement.');
                        $restored = false;
                    }
                }
            }
            if ($restored && $stageRoot !== '') $this->deleteStagingDirectoryTree($stageRoot);
            try {
                if ($this->db->inTransaction()) $this->db->rollBack();
            } catch (\Throwable $rollbackException) {
                error_log('Media replacement rollback failed: ' . $rollbackException->getMessage());
            }
            throw $exception;
        }

        if (!$this->deleteStagingDirectoryTree($stageRoot)) {
            error_log('Unable to remove media replacement staging files.');
        }
        foreach ($sizes as $size) {
            foreach ($replacementFilenames as $replacementFilename) {
                clearstatcache(true, SYSBASE . 'public/medias/media/' . $size . '/' . $fileId . '/' . $replacementFilename);
            }
        }
        return $this->formatItem($row);
    }

    public function deleteMedia(array $mediaIds)
    {
        $mediaIds = array_values(array_unique(array_filter(array_map('intval', $mediaIds), static function ($id) { return $id > 0; })));
        if (!$mediaIds) throw new \InvalidArgumentException('No media selected.');
        $mediaIds = array_slice($mediaIds, 0, 100);
        $usageIndex = (new MediaUsageService($this->db))->getUsagesForMediaIds($mediaIds);
        $usedCount = 0;
        foreach ($usageIndex as $usages) $usedCount += count($usages);
        if ($usedCount > 0) {
            throw new \DomainException('Deletion blocked: one or more selected media are still used by content.');
        }
        $placeholders = implode(',', array_fill(0, count($mediaIds), '?'));
        $stageRoot = SYSBASE . 'public/medias/media/.delete-' . bin2hex(random_bytes(8));
        $quarantined = [];

        if (!$this->db->beginTransaction()) {
            throw new \RuntimeException('Unable to start media deletion.');
        }
        try {
            $stmt = $this->db->prepare('SELECT id FROM `pm_media_file` WHERE id_item IN (' . $placeholders . ') FOR UPDATE');
            if (!$stmt->execute($mediaIds)) throw new \RuntimeException('Unable to select media files for deletion.');
            $fileIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $quarantined = $this->quarantineMediaVariants($fileIds, $stageRoot);

            $stmt = $this->db->prepare('DELETE FROM `pm_media` WHERE id IN (' . $placeholders . ')');
            if (!$stmt->execute($mediaIds)) throw new \RuntimeException('Unable to delete media records.');
            if (!$this->db->commit()) throw new \RuntimeException('Unable to commit media deletion.');
        } catch (\Throwable $exception) {
            try {
                if ($this->db->inTransaction()) $this->db->rollBack();
            } catch (\Throwable $rollbackException) {
                error_log('Media deletion rollback failed: ' . $rollbackException->getMessage());
            }
            if ($this->restoreQuarantinedMedia($quarantined)) {
                $this->deleteStagingDirectoryTree($stageRoot);
            }
            throw $exception;
        }

        if (!$this->deleteStagingDirectoryTree($stageRoot)) {
            error_log('Unable to remove quarantined media files after deletion.');
        }
    }

    private function quarantineMediaVariants(array $fileIds, $stageRoot)
    {
        $quarantined = [];
        UploadService::ensureDirectory($stageRoot);
        try {
            foreach ($fileIds as $fileId) {
                $fileId = (int) $fileId;
                if ($fileId <= 0) continue;
                foreach (self::STORAGE_DIRECTORIES as $size) {
                    $source = SYSBASE . 'public/medias/media/' . $size . '/' . $fileId;
                    if (!is_dir($source) && !is_link($source)) continue;
                    $stageDirectory = $stageRoot . '/' . $size;
                    UploadService::ensureDirectory($stageDirectory);
                    $staged = $stageDirectory . '/' . $fileId;
                    if (!rename($source, $staged)) {
                        throw new \RuntimeException('Unable to quarantine media files for deletion.');
                    }
                    $quarantined[] = ['source' => $source, 'staged' => $staged];
                }
            }
        } catch (\Throwable $exception) {
            if ($this->restoreQuarantinedMedia($quarantined)) {
                $this->deleteStagingDirectoryTree($stageRoot);
            }
            throw $exception;
        }
        return $quarantined;
    }

    private function restoreQuarantinedMedia(array $quarantined)
    {
        $restored = true;
        foreach (array_reverse($quarantined) as $paths) {
            if (!is_dir($paths['staged']) && !is_link($paths['staged'])) continue;
            if ((is_dir($paths['source']) || is_link($paths['source'])) || !@rename($paths['staged'], $paths['source'])) {
                error_log('Unable to restore quarantined media files.');
                $restored = false;
            }
        }
        return $restored;
    }

    private function deleteAllMediaVariants($fileId)
    {
        $fileId = (int) $fileId;
        if ($fileId <= 0) return true;
        $deleted = true;
        foreach (self::STORAGE_DIRECTORIES as $size) {
            if (!$this->deleteMediaDirectory(SYSBASE . 'public/medias/media/' . $size . '/' . $fileId)) {
                $deleted = false;
            }
        }
        return $deleted;
    }

    private function deleteMediaDirectory($directory)
    {
        if (is_link($directory)) {
            return @unlink($directory);
        }
        if (!file_exists($directory)) return true;
        if (!is_dir($directory)) return false;
        $entries = scandir($directory);
        if ($entries === false) return false;
        $deleted = true;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            if ((is_file($path) || is_link($path)) && !@unlink($path)) $deleted = false;
        }
        if (!@rmdir($directory)) $deleted = false;
        return $deleted && !file_exists($directory) && !is_link($directory);
    }

    private function deleteStagingDirectoryTree($directory)
    {
        $directory = rtrim((string) $directory, '/\\');
        $root = realpath(SYSBASE . 'public/medias/media');
        $parent = realpath(dirname($directory));
        if (
            !is_dir($directory)
            || $root === false
            || $parent === false
            || $root !== $parent
            || !preg_match('/^\.(?:replace|delete)-[a-z0-9-]+$/D', basename($directory))
        ) {
            return !file_exists($directory);
        }
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $entry) {
                if ($entry->isDir() && !$entry->isLink()) @rmdir($entry->getPathname());
                else @unlink($entry->getPathname());
            }
            @rmdir($directory);
        } catch (\Throwable $exception) {
            error_log('Unable to inspect media staging files for cleanup: ' . $exception->getMessage());
            return false;
        }
        return !file_exists($directory);
    }

    private function assertFolderExists($folderId)
    {
        $stmt = $this->db->prepare('SELECT 1 FROM `pm_media_folder` WHERE id = :id');
        $stmt->execute([':id' => (int) $folderId]);
        if (!$stmt->fetchColumn()) throw new \InvalidArgumentException('Unknown media folder.');
    }

    private function formatItem(array $row)
    {
        $fileId = (int) ($row['id'] ?? 0);
        $filename = basename((string) ($row['file'] ?? ''));
        if ($fileId <= 0 || $filename === '') return null;

        $type = (string) ($row['type'] ?? 'image');
        if (!in_array($type, ['image', 'other'], true)) return null;
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $relative = 'medias/media/' . ($type === 'image' ? 'big' : 'other') . '/' . $fileId . '/' . $filename;
        if (!is_file(SYSBASE . 'public/' . $relative)) return null;
        $thumb = '';
        $optimizedRelative = $relative;
        $optimizedThumb = '';
        $originalRelative = $relative;
        $dimensions = false;
        $metadataPath = SYSBASE . 'public/' . $relative;
        if ($type === 'image') {
            $thumb = 'medias/media/small/' . $fileId . '/' . $filename;
            if (!is_file(SYSBASE . 'public/' . $thumb)) $thumb = $relative;
            $optimizedRelative = dirname($relative) . '/' . basename(
                FileUtils::preferredImagePath(SYSBASE . 'public/' . $relative)
            );
            $optimizedThumb = dirname($thumb) . '/' . basename(
                FileUtils::preferredImagePath(SYSBASE . 'public/' . $thumb)
            );
            $original = SYSBASE . 'public/medias/media/original/' . $fileId . '/' . $filename;
            if (is_file($original)) {
                $originalRelative = 'medias/media/original/' . $fileId . '/' . $filename;
                $metadataPath = $original;
            }
            $dimensions = @getimagesize($metadataPath);
        } else {
            $optimizedThumb = $thumb;
        }
        $weight = (int) @filesize($metadataPath);

        $version = (int) @filemtime($metadataPath);
        return [
            'id' => (int) ($row['media_id'] ?? 0),
            'file_id' => $fileId,
            'filename' => $filename,
            'label' => (string) ($row['label'] ?? ''),
            'type' => $type,
            'extension' => $extension,
            'url' => DOCBASE . $relative,
            'thumbnail' => DOCBASE . $thumb,
            'optimized_url' => DOCBASE . $optimizedRelative,
            'optimized_thumbnail' => DOCBASE . $optimizedThumb,
            'original_url' => DOCBASE . $originalRelative,
            'preview_url' => DOCBASE . $relative . '?v=' . $version,
            'thumbnail_versioned' => DOCBASE . $thumb . '?v=' . $version,
            'optimized_preview_url' => DOCBASE . $optimizedRelative . '?v=' . $version,
            'optimized_thumbnail_versioned' => DOCBASE . $optimizedThumb . '?v=' . $version,
            'width' => is_array($dimensions) ? (int) $dimensions[0] : 0,
            'height' => is_array($dimensions) ? (int) $dimensions[1] : 0,
            'filesize' => FileUtils::fileSizeConvert($weight),
            'folder_id' => isset($row['folder_id']) ? (int) $row['folder_id'] : null
            ,'focal_x' => max(0, min(100, (float) ($row['focal_x'] ?? 50)))
            ,'focal_y' => max(0, min(100, (float) ($row['focal_y'] ?? 50)))
            ,'focal_point_available' => $this->focalPointAvailable
        ];
    }
}
