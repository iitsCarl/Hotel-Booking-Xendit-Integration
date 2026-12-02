<?php

use DevCarl\Admin\Core\Helpers;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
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

    $directory = SYSBASE . 'public/medias/' . PMS_HANDLER_MODULE . '/tmp/' . $token;
    if (is_dir($directory)) {
        $lockHandle = @fopen($directory . '/.upload.lock', 'c');
        if ($lockHandle === false || !flock($lockHandle, LOCK_EX)) {
            if (is_resource($lockHandle)) {
                fclose($lockHandle);
            }
            throw new RuntimeException('Unable to lock the temporary upload directory.');
        }
        try {
            $removed = static function ($path) {
                try {
                    return is_dir($path) && !is_link($path)
                        ? Helpers::recursiveRmdir($path)
                        : @unlink($path);
                } catch (Throwable $exception) {
                    return false;
                }
            };
            try {
                foreach (new DirectoryIterator($directory) as $entry) {
                    if ($entry->isDot() || $entry->getFilename() === '.upload.lock') {
                        continue;
                    }
                    if (!$removed($entry->getPathname())) {
                        throw new RuntimeException('Unable to remove a temporary upload.');
                    }
                }
            } catch (Throwable $exception) {
                error_log('Temporary upload directory traversal failed: ' . $exception->getMessage());
                throw new RuntimeException('Unable to remove a temporary upload.', 0, $exception);
            }
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    echo json_encode(['status' => 'success']);
} catch (Throwable $exception) {
    error_log('Temporary upload cleanup failed: ' . $exception->getMessage());
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'Unable to clear temporary uploads.']]);
}
