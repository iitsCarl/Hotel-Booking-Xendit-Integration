<?php

namespace DevCarl\Admin\Models;

use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\FileUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\StrUtils;
use PDO;

class MediaModel
{
    protected $pms_db;
    protected $languages;

    public function __construct($db, $languages = [])
    {
        $this->pms_db = $db;
        $this->languages = $languages;
    }

    public function getFilePath($fileId, $type)
    {
        $fileId = (int) $fileId;
        if ($fileId <= 0 || !in_array($type, ['image', 'other'], true)) {
            return false;
        }

        $table = DbUtils::quoteIdentifier('pm_' . MODULE . '_file');
        $query = 'SELECT file FROM ' . $table . ' WHERE id = :id';
        $params = [':id' => $fileId];
        if (MULTILINGUAL) {
            $query .= ' AND lang = :lang';
            $params[':lang'] = (int) PMS_DEFAULT_LANG;
        }
        $query .= ' LIMIT 1';
        $stmt = $this->pms_db->prepare($query);
        $stmt->execute($params);
        $filename = $stmt->fetchColumn();
        if ($filename === false) {
            return false;
        }

        $filename = basename((string) $filename);
        $sizes = $type === 'image' ? ['original', 'big', 'medium', 'small'] : ['other'];
        foreach ($sizes as $size) {
            $path = SYSBASE . 'public/medias/' . MODULE . '/' . $size . '/' . $fileId . '/' . $filename;
            if (is_file($path)) {
                return $path;
            }
        }

        return false;
    }

    public function getFilesFromDb($itemId)
    {
        $table = DbUtils::quoteIdentifier('pm_' . MODULE . '_file');
        $stmt = $this->pms_db->prepare(
            'SELECT * FROM ' . $table . ' WHERE id_item = :id_item AND file != \'\' ORDER BY `rank`, id'
        );
        if (!$stmt->execute([':id_item' => (int) $itemId])) {
            return [];
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getFilesData($itemId)
    {
        $formatted = [];
        foreach ($this->getFilesFromDb($itemId) as $file) {
            $filename = basename((string) $file['file']);
            $fileId = (int) $file['id'];
            $type = (string) $file['type'];
            if (!in_array($type, ['image', 'other'], true)) {
                continue;
            }
            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $paths = [];
            $fileSize = '';
            $previewHtml = '';
            $copyPath = '';
            $weight = 0;
            $dimensions = null;

            if ($type === 'other') {
                $paths['file_path'] = 'medias/' . MODULE . '/other/' . $fileId . '/' . $filename;
                $absolutePath = SYSBASE . 'public/' . $paths['file_path'];
                $copyPath = DOCBASE . $paths['file_path'];
                $weight = is_file($absolutePath) ? (int) filesize($absolutePath) : 0;
                $icon = preg_match('/^[a-z0-9]+$/', $extension) ? $extension : 'file';
                $previewHtml = '<i class="fa-regular fa-file-' . HtmlUtils::escape($icon) . '"></i>';
            } elseif ($type === 'image') {
                $availablePaths = [];
                $primaryPaths = [];
                foreach (['big', 'medium', 'small'] as $size) {
                    $primaryPath = 'medias/' . MODULE . '/' . $size . '/' . $fileId . '/' . $filename;
                    $absolutePrimaryPath = SYSBASE . 'public/' . $primaryPath;
                    if (!is_file($absolutePrimaryPath)) {
                        continue;
                    }
                    $primaryPaths[$size] = $primaryPath;
                    $preferredPath = FileUtils::preferredImagePath($absolutePrimaryPath);
                    $availablePaths[$size] = 'medias/' . MODULE . '/' . $size . '/' . $fileId
                        . '/' . basename($preferredPath);
                }
                $preferred = RESIZING == 0 ? 'big' : (RESIZING == 1 ? 'medium' : 'small');
                $paths['preview_path'] = $availablePaths[$preferred] ?? '';
                foreach (['big', 'medium', 'small'] as $size) {
                    if (isset($availablePaths[$size])) {
                        $paths['zoom_path'] = $availablePaths[$size];
                        if ($paths['preview_path'] === '') {
                            $paths['preview_path'] = $availablePaths[$size];
                        }
                        break;
                    }
                }
                // Links copied into content must keep the stable primary filename;
                // optimized sidecars remain an automatic delivery concern.
                $copyPath = isset($primaryPaths['big'])
                    ? DOCBASE . $primaryPaths['big']
                    : ($primaryPaths ? DOCBASE . reset($primaryPaths) : '');
                if (!empty($paths['zoom_path'])) {
                    $absolutePath = SYSBASE . 'public/' . $paths['zoom_path'];
                    $weight = (int) filesize($absolutePath);
                    $imageSize = getimagesize($absolutePath);
                    if (is_array($imageSize)) {
                        $dimensions = [(int) $imageSize[0], (int) $imageSize[1]];
                        $fileSize = $dimensions[0] . ' x ' . $dimensions[1] . ' | ';
                    }
                    $previewHtml = '<img src="' . HtmlUtils::url(DOCBASE . $paths['preview_path']) . '" class="card-img-top" alt="">';
                }
            }

            $langId = MULTILINGUAL ? (int) $file['lang'] : 0;
            $displayName = pathinfo($filename, PATHINFO_FILENAME);
            $displayName = StrUtils::strtrunc($displayName, 24, false, '..', true);
            if ($extension !== '') {
                $displayName .= '.' . $extension;
            }

            $formatted[$langId][] = [
                'id' => $fileId,
                'filename' => HtmlUtils::escape($displayName),
                'label' => HtmlUtils::escape($file['label'] ?? ''),
                'checked' => (int) $file['checked'],
                'home' => (int) $file['home'],
                'type' => $type,
                'extension' => preg_match('/^[a-z0-9]+$/', $extension) ? $extension : '',
                'fieldname' => 'file_' . $fileId . '_' . $langId,
                'paths' => $paths,
                'copy_path' => $copyPath,
                'preview_html' => $previewHtml,
                'filesize' => $fileSize . FileUtils::fileSizeConvert($weight),
                'dimensions' => $dimensions
            ];
        }

        return $formatted;
    }
}
