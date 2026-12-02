<?php

use DevCarl\Admin\Services\MediaLibraryService;
use DevCarl\Common\Services\RateLimiter;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}
if (defined('PMS_DEMO') && PMS_DEMO == 1) {
    // The editors show this message to the visitor of a demo who drops a picture, as the media library does.
    http_response_code(403);
    echo json_encode(['error' => ['message' => 'This action is disabled in demo mode.']]);
    exit;
}

try {
    $rateKey = 'editor-upload:' . (int) ($_SESSION['user']['id'] ?? 0);
    if (RateLimiter::tooManyAttempts($rateKey, 60, 3600)) {
        throw new RuntimeException('Upload rate limit exceeded.');
    }

    $upload = $_FILES['upload'] ?? null;
    if (!is_array($upload)) {
        throw new RuntimeException('No image was uploaded.');
    }

    $library = new MediaLibraryService($this->pms_db);
    $item = $library->uploadImage($upload);
    RateLimiter::hit($rateKey, 3600);
    echo json_encode(['url' => $item['optimized_url'] ?? $item['url'], 'media' => $item]);
} catch (Throwable $exception) {
    error_log('Editor image upload failed: ' . $exception->getMessage());
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'The image could not be uploaded.']]);
}
