<?php

use DevCarl\Admin\Services\EditLockService;
use DevCarl\Admin\Services\TrashService;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}

$action = is_string($_POST['lock_action'] ?? null) ? $_POST['lock_action'] : '';
$itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
$token = is_string($_POST['lock_token'] ?? null) ? $_POST['lock_token'] : '';
$userId = (int) ($_SESSION['user']['id'] ?? 0);

if (!in_array($action, ['heartbeat', 'release'], true) || $itemId === false || $itemId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'Invalid edit lock request.']]);
    return;
}

$trash = new TrashService($this->pms_db);
if ($trash->isUnavailable(PMS_HANDLER_MODULE, (int) $itemId)) {
    http_response_code(409);
    echo json_encode(['error' => ['message' => 'This item is in the trash.']]);
    return;
}

$locks = new EditLockService($this->pms_db);
$success = $action === 'release'
    ? $locks->release(PMS_HANDLER_MODULE, (int) $itemId, $userId, $token)
    : $locks->heartbeat(PMS_HANDLER_MODULE, (int) $itemId, $userId, $token);

if (!$success) {
    http_response_code(409);
    echo json_encode(['error' => ['message' => 'The edit lock is no longer available.']]);
    return;
}

echo json_encode(['status' => 'success']);
