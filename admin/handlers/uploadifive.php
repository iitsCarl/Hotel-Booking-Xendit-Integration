<?php

use DevCarl\Admin\Models\AdminContext;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Services\UploadService;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\FileUtils;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}
if (defined('PMS_DEMO') && PMS_DEMO == 1) {
    http_response_code(403);
    exit;
}

try {
    $token = $_POST['token'] ?? '';
    if (!is_string($token)
        || !preg_match('/^[a-f0-9]{64}$/', $token)
        || !isset($_SESSION['upload_token'])
        || !hash_equals($_SESSION['upload_token'], $token)
    ) {
        throw new RuntimeException('Invalid upload token.');
    }

    $language = filter_var($_POST['lang'] ?? null, FILTER_VALIDATE_INT);
    if ($language === false || $language < 0) {
        throw new RuntimeException('Invalid language.');
    }

    $adminContext = AdminContext::get();
    $module = $adminContext->getModule(PMS_HANDLER_MODULE);
    if ($module === null || (int) $module->max_medias <= 0) {
        throw new RuntimeException('This module does not accept media uploads.');
    }
    $allowedLanguageIds = (int) $module->multi === 1
        ? array_map('intval', array_column($adminContext->languages, 'id'))
        : [0];
    if (!in_array((int) $language, $allowedLanguageIds, true)) {
        throw new RuntimeException('Invalid language.');
    }

    $itemId = filter_var(
        $_POST['item_id'] ?? 0,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0]]
    );
    if ($itemId === false) {
        throw new RuntimeException('Invalid media item.');
    }

    $rateKey = 'module-upload:' . (int) ($_SESSION['user']['id'] ?? 0);
    if (RateLimiter::tooManyAttempts($rateKey, 100, 3600)) {
        throw new RuntimeException('Upload rate limit exceeded.');
    }

    $upload = $_FILES['Filedata'] ?? null;
    if (!is_array($upload)) {
        throw new RuntimeException('No file was uploaded.');
    }

    $tokenRoot = SYSBASE . 'public/medias/' . PMS_HANDLER_MODULE . '/tmp/' . $token;
    UploadService::ensureDirectory($tokenRoot);
    $lockHandle = @fopen($tokenRoot . '/.upload.lock', 'c');
    if ($lockHandle === false || !flock($lockHandle, LOCK_EX)) {
        if (is_resource($lockHandle)) {
            fclose($lockHandle);
        }
        throw new RuntimeException('Unable to lock the temporary upload directory.');
    }

    try {
        $temporaryFiles = 0;
        $temporaryBytes = 0;
        $languageFiles = 0;
        $languageRoot = $tokenRoot . '/' . (int) $language;
        $languagePrefix = rtrim(str_replace('\\', '/', $languageRoot), '/') . '/';
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tokenRoot, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $entry) {
            if (!$entry->isFile() || $entry->isLink() || $entry->getFilename() === '.upload.lock') {
                continue;
            }
            $temporaryFiles++;
            $temporaryBytes += max(0, (int) $entry->getSize());
            $entryPath = str_replace('\\', '/', $entry->getPathname());
            if (strpos($entryPath, $languagePrefix) === 0) {
                $languageFiles++;
            }
        }

        $moduleLimit = max(1, (int) $module->max_medias);
        $temporaryLimit = min(50, $moduleLimit * max(1, count($allowedLanguageIds)));
        $uploadBytes = max(0, (int) ($upload['size'] ?? 0));
        $storedFiles = 0;
        if ((int) $itemId > 0) {
            $fileTable = 'pm_' . PMS_HANDLER_MODULE . '_file';
            if (!DbUtils::dbTableExists($this->pms_db, $fileTable)) {
                throw new RuntimeException('The module media table is unavailable.');
            }
            $storedSql = 'SELECT COUNT(*) FROM ' . DbUtils::quoteIdentifier($fileTable)
                . ' WHERE `id_item` = :item_id AND `file` != \'\'';
            $storedParams = [':item_id' => (int) $itemId];
            if (DbUtils::dbColumnExists($this->pms_db, $fileTable, 'lang')) {
                $storedSql .= ' AND `lang` = :lang';
                $storedParams[':lang'] = (int) $language;
            }
            $storedStmt = $this->pms_db->prepare($storedSql);
            if (!$storedStmt || !$storedStmt->execute($storedParams)) {
                throw new RuntimeException('Unable to count the stored module media files.');
            }
            $storedFiles = (int) $storedStmt->fetchColumn();
        }
        if (
            $temporaryFiles >= $temporaryLimit
            || ($storedFiles + $languageFiles) >= $moduleLimit
            || ($temporaryBytes + $uploadBytes) > 262144000
        ) {
            throw new RuntimeException('Temporary upload quota exceeded.');
        }

        $relativeDirectory = 'medias/' . PMS_HANDLER_MODULE . '/tmp/' . $token . '/' . $language . '/' . bin2hex(random_bytes(8));
        $destination = SYSBASE . 'public/' . $relativeDirectory;
        $allowedExtensions = array_keys($adminContext->allowableExts);
        $metadata = UploadService::store($upload, $destination, $allowedExtensions);
    } finally {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
    RateLimiter::hit($rateKey, 3600);

    $relativePath = $relativeDirectory . '/' . $metadata['filename'];
    echo DOCBASE . $relativePath
        . '|' . FileUtils::fileSizeConvert($metadata['size'])
        . '|' . $metadata['width']
        . '|' . $metadata['height'];
} catch (Throwable $exception) {
    error_log('Module upload failed: ' . $exception->getMessage());
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'The file could not be uploaded.']]);
}
