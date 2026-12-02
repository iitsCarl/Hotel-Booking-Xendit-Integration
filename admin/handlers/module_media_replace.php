<?php

use DevCarl\Admin\Models\AdminContext;
use DevCarl\Admin\Models\ModuleModel;
use DevCarl\Common\Services\RateLimiter;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}

try {
    if (defined('PMS_DEMO') && PMS_DEMO == 1) {
        throw new RuntimeException('This action is disabled in demo mode.');
    }

    $context = AdminContext::get();
    $module = $context->getModule(PMS_HANDLER_MODULE);
    if ($module === null || (int) $module->max_medias <= 0) {
        throw new RuntimeException('This module does not accept media uploads.');
    }
    if (!$context->can(PMS_HANDLER_MODULE, 'edit') || !$context->can(PMS_HANDLER_MODULE, 'upload')) {
        throw new RuntimeException('Media replacement is forbidden.');
    }

    $fileId = filter_var(
        $_POST['file_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $itemId = filter_var(
        $_POST['item_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $language = filter_var(
        $_POST['lang'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0]]
    );
    if ($fileId === false || $itemId === false || $language === false) {
        throw new DomainException('Invalid media scope.');
    }
    $allowedLanguageIds = (int) $module->multi === 1
        ? array_map('intval', array_column($context->languages, 'id'))
        : [0];
    if (!in_array((int) $language, $allowedLanguageIds, true)) {
        throw new DomainException('Invalid media scope.');
    }

    $upload = $_FILES['upload'] ?? null;
    if (!is_array($upload)) {
        throw new DomainException('Please choose a replacement file.');
    }

    $rateKey = 'module-media-replace:' . (int) ($_SESSION['user']['id'] ?? 0);
    if (RateLimiter::tooManyAttempts($rateKey, 100, 3600)) {
        throw new RuntimeException('Replacement rate limit exceeded.');
    }

    $model = new ModuleModel($this->pms_db, $module);
    $metadata = $model->replaceFile((int) $fileId, $upload, (int) $itemId, (int) $language);
    RateLimiter::hit($rateKey, 3600);

    echo json_encode([
        'success' => true,
        'message' => $context->texts['MEDIA_REPLACED'] ?? 'The media file has been replaced successfully.',
        'metadata' => $metadata
    ]);
} catch (Throwable $exception) {
    error_log('Module media replacement failed: ' . $exception->getMessage());
    http_response_code(400);
    $message = $exception instanceof DomainException
        ? $exception->getMessage()
        : 'The media file could not be replaced.';
    echo json_encode(['error' => ['message' => $message]]);
}
