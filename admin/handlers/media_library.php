<?php

use DevCarl\Admin\Services\MediaLibraryService;
use DevCarl\Admin\Services\MediaUsageService;
use DevCarl\Admin\Models\AdminContext;
use DevCarl\Common\Services\RateLimiter;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}

try {
    $library = new MediaLibraryService($this->pms_db);
    if (!$library->isAvailable()) throw new RuntimeException('Media library is unavailable.');
    $action = is_string($_POST['library_action'] ?? null) ? $_POST['library_action'] : 'list';

    if ($action === 'list') {
        $type = is_string($_POST['type'] ?? null) ? $_POST['type'] : 'all';
        $folderId = isset($_POST['folder_id']) ? (int) $_POST['folder_id'] : 0;
        $data = $library->browse((string) ($_POST['query'] ?? ''), 100, $type, $folderId);
        $usageIndex = (new MediaUsageService($this->pms_db))->indexItems($data['items']);
        foreach ($data['items'] as &$item) {
            $item['usages'] = $usageIndex[(int) $item['file_id']] ?? [];
            $item['usage_count'] = count($item['usages']);
        }
        unset($item);
        $usageFilter = is_string($_POST['usage'] ?? null) ? $_POST['usage'] : 'all';
        if (in_array($usageFilter, ['used', 'unused'], true)) {
            $data['items'] = array_values(array_filter($data['items'], static function ($item) use ($usageFilter) {
                return $usageFilter === 'used' ? $item['usage_count'] > 0 : $item['usage_count'] === 0;
            }));
        }
        echo json_encode($data);
        return;
    }
    if ($action === 'folder_create') {
        if (!AdminContext::get()->can(PMS_HANDLER_MODULE, 'add')) throw new RuntimeException('Folder creation is forbidden.');
        echo json_encode(['folder_id' => $library->createFolder($_POST['name'] ?? '', $_POST['parent_id'] ?? null)]);
        return;
    }
    if ($action === 'folder_delete') {
        if (!AdminContext::get()->can(PMS_HANDLER_MODULE, 'delete')) throw new RuntimeException('Folder deletion is forbidden.');
        $library->deleteFolder($_POST['folder_id'] ?? 0);
        echo json_encode(['success' => true]);
        return;
    }
    if ($action === 'media_move') {
        $library->moveMedia($_POST['media_id'] ?? 0, $_POST['folder_id'] ?? null);
        echo json_encode(['success' => true]);
        return;
    }
    if ($action === 'media_label') {
        if (!AdminContext::get()->can(PMS_HANDLER_MODULE, 'edit')) throw new RuntimeException('Media editing is forbidden.');
        $library->updateLabel($_POST['file_id'] ?? 0, $_POST['label'] ?? '');
        echo json_encode(['success' => true]);
        return;
    }
    if ($action === 'media_focal_point') {
        if (!AdminContext::get()->can(PMS_HANDLER_MODULE, 'edit')) throw new RuntimeException('Media editing is forbidden.');
        $library->updateFocalPoint($_POST['file_id'] ?? 0, $_POST['x'] ?? 50, $_POST['y'] ?? 50);
        echo json_encode(['success' => true]);
        return;
    }
    if ($action === 'media_delete') {
        if (!AdminContext::get()->can(PMS_HANDLER_MODULE, 'delete')) throw new RuntimeException('Media deletion is forbidden.');
        $ids = json_decode((string) ($_POST['media_ids'] ?? '[]'), true);
        $library->deleteMedia(is_array($ids) ? $ids : []);
        echo json_encode(['success' => true]);
        return;
    }
    if ($action === 'media_bulk_move') {
        $ids = json_decode((string) ($_POST['media_ids'] ?? '[]'), true);
        if (!is_array($ids) || count($ids) > 100) throw new RuntimeException('Invalid media selection.');
        foreach ($ids as $id) $library->moveMedia($id, $_POST['folder_id'] ?? null);
        echo json_encode(['success' => true]);
        return;
    }
    if ($action === 'media_replace') {
        if (defined('PMS_DEMO') && PMS_DEMO == 1) throw new RuntimeException('This action is disabled in demo mode.');
        $context = AdminContext::get();
        if (!$context->can(PMS_HANDLER_MODULE, 'edit') || !$context->can(PMS_HANDLER_MODULE, 'upload')) {
            throw new RuntimeException('Media replacement is forbidden.');
        }
        $rateKey = 'media-library-replace:' . (int) ($_SESSION['user']['id'] ?? 0);
        if (RateLimiter::tooManyAttempts($rateKey, 100, 3600)) throw new RuntimeException('Replacement rate limit exceeded.');
        $upload = $_FILES['upload'] ?? null;
        if (!is_array($upload)) throw new DomainException('Please choose a replacement file.');
        $item = $library->replaceMedia($_POST['media_id'] ?? 0, $upload);
        RateLimiter::hit($rateKey, 3600);
        echo json_encode(['item' => $item]);
        return;
    }
    if ($action !== 'upload' || (defined('PMS_DEMO') && PMS_DEMO == 1)) {
        throw new RuntimeException('Invalid media library action.');
    }
    $rateKey = 'media-library-upload:' . (int) ($_SESSION['user']['id'] ?? 0);
    if (RateLimiter::tooManyAttempts($rateKey, 100, 3600)) {
        throw new RuntimeException('Upload rate limit exceeded.');
    }
    $upload = $_FILES['upload'] ?? null;
    if (!is_array($upload)) throw new RuntimeException('No image was uploaded.');
    $imagesOnly = ($_POST['type'] ?? '') === 'image';
    $folderId = $_POST['folder_id'] ?? null;
    $item = $imagesOnly ? $library->uploadImage($upload, $folderId) : $library->uploadFile($upload, false, $folderId);
    RateLimiter::hit($rateKey, 3600);
    echo json_encode(['item' => $item]);
} catch (Throwable $exception) {
    error_log('Media library request failed: ' . $exception->getMessage());
    http_response_code(400);
    $message = $exception instanceof DomainException ? $exception->getMessage() : 'The media library request failed.';
    echo json_encode(['error' => ['message' => $message]]);
}
