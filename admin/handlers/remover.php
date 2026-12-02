<?php

use DevCarl\Common\Utils\PathUtils;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}
if (defined('PMS_DEMO') && PMS_DEMO == 1) {
    http_response_code(403);
    exit;
}

try {
    $data = $this->getJsonBody();
    $publicPath = parse_url((string) ($data['filePath'] ?? ''), PHP_URL_PATH);
    if (is_string($publicPath) && preg_match('~/medias/media/(?:big|medium|small)/[1-9][0-9]*/~', $publicPath)) {
        // Removing an image from an editor only detaches the shared asset.
        echo json_encode(['status' => 'success']);
        return;
    }
    $uploadsRoot = SYSBASE . 'public/medias/uploads';
    $fullPath = PathUtils::resolvePublicUpload(
        $uploadsRoot,
        $data['filePath'] ?? null
    );

    $moduleRoot = realpath($uploadsRoot . DIRECTORY_SEPARATOR . PMS_HANDLER_MODULE);
    if (
        $fullPath === false
        || $moduleRoot === false
        || !PathUtils::isWithin($moduleRoot, $fullPath)
    ) {
        throw new RuntimeException('Invalid file path.');
    }

    $directory = dirname($fullPath);
    $baseName = pathinfo($fullPath, PATHINFO_FILENAME);
    foreach (['jpg', 'jpeg', 'png', 'gif', 'webp'] as $extension) {
        $candidate = $directory . DIRECTORY_SEPARATOR . $baseName . '.' . $extension;
        if (is_file($candidate) && !unlink($candidate)) {
            throw new RuntimeException('File deletion failed.');
        }
    }

    if (is_dir($directory) && count(scandir($directory)) === 2) {
        rmdir($directory);
    }

    echo json_encode(['status' => 'success']);
} catch (Throwable $exception) {
    error_log('Editor image removal failed: ' . $exception->getMessage());
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'The image could not be removed.']]);
}
