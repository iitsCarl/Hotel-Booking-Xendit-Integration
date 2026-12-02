<?php

use DevCarl\Admin\Services\AutosaveService;
use DevCarl\Admin\Services\EditLockService;
use DevCarl\Admin\Services\TrashService;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}

$action = is_string($_POST['autosave_action'] ?? null) ? $_POST['autosave_action'] : '';
$itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
$itemKey = is_string($_POST['item_key'] ?? null) ? $_POST['item_key'] : '';
$lockToken = is_string($_POST['lock_token'] ?? null) ? $_POST['lock_token'] : '';
$userId = (int) ($_SESSION['user']['id'] ?? 0);

if (!in_array($action, ['save', 'delete'], true) || $itemId === false || $itemId < 0) {
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'Invalid autosave request.']]);
    return;
}

if ((int) $itemId > 0) {
    if ($itemKey !== 'item:' . (int) $itemId) {
        http_response_code(400);
        echo json_encode(['error' => ['message' => 'Invalid autosave item.']]);
        return;
    }
    $trash = new TrashService($this->pms_db);
    if ($trash->isUnavailable(PMS_HANDLER_MODULE, (int) $itemId)) {
        http_response_code(409);
        echo json_encode(['error' => ['message' => 'This item is in the trash.']]);
        return;
    }
    $locks = new EditLockService($this->pms_db);
    if ($locks->isAvailable() && !$locks->heartbeat(PMS_HANDLER_MODULE, (int) $itemId, $userId, $lockToken)) {
        http_response_code(409);
        echo json_encode(['error' => ['message' => 'The edit lock is no longer available.']]);
        return;
    }
} elseif (!isset($_SESSION['autosave_new_keys'][PMS_HANDLER_MODULE])
    || !hash_equals((string) $_SESSION['autosave_new_keys'][PMS_HANDLER_MODULE], $itemKey)
) {
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'Invalid autosave item.']]);
    return;
}

$autosaves = new AutosaveService($this->pms_db);
if (!$autosaves->isAvailable()) {
    http_response_code(503);
    echo json_encode(['error' => ['message' => 'Autosave storage is not installed.']]);
    return;
}

if ($action === 'delete') {
    $success = $autosaves->delete(PMS_HANDLER_MODULE, $itemKey);
} else {
    $payload = is_string($_POST['payload'] ?? null) ? $_POST['payload'] : '';
    $decoded = strlen($payload) <= 2097152 ? json_decode($payload, true) : null;
    $validPayload = is_array($decoded) && count($decoded) <= 5000;
    foreach ($validPayload ? $decoded : [] as $entry) {
        if (!is_array($entry)
            || !is_string($entry['name'] ?? null)
            || !is_string($entry['value'] ?? null)
            || strlen($entry['name']) > 255
        ) {
            $validPayload = false;
            break;
        }
    }
    if (!$validPayload) {
        http_response_code(400);
        echo json_encode(['error' => ['message' => 'Invalid autosave payload.']]);
        return;
    }
    $success = $autosaves->save(
        PMS_HANDLER_MODULE,
        $itemKey,
        $userId,
        $payload,
        (string) ($_POST['base_hash'] ?? ''),
        (string) ($_POST['schema_hash'] ?? '')
    );
}

if (!$success) {
    http_response_code(500);
    echo json_encode(['error' => ['message' => 'Autosave operation failed.']]);
    return;
}

echo json_encode(['status' => 'success', 'updated_at' => time()]);
