<?php

use DevCarl\Common\Utils\DbUtils;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}
if (defined('PMS_DEMO') && PMS_DEMO == 1) {
    http_response_code(403);
    exit;
}

$items = $_POST['listing_base'] ?? [];
$offset = filter_var($_POST['offset'] ?? null, FILTER_VALIDATE_INT);
$offset = $offset !== false && $offset !== null ? max(0, $offset) : 0;

if (!is_array($items) || count($items) > 1000) {
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'Invalid item list.']]);
    return;
}

$tableName = 'pm_' . PMS_HANDLER_MODULE;
$trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, PMS_HANDLER_MODULE, $tableName);
$parentTrashExclusion = '';
if (
    in_array(PMS_HANDLER_MODULE, ['article', 'slide'], true)
    && $trashExclusion !== ''
    && DbUtils::dbColumnExists($this->pms_db, $tableName, 'id_page')
) {
    $parentTrashExclusion = "NOT EXISTS (
        SELECT 1 FROM `pm_trash` `_pms_parent_trash`
        WHERE `_pms_parent_trash`.`module` = 'page'
          AND `_pms_parent_trash`.`item_id` = "
        . DbUtils::quoteIdentifier($tableName) . '.`id_page`)';
}
$statement = $this->pms_db->prepare(
    'UPDATE ' . DbUtils::quoteIdentifier($tableName) . ' SET `rank` = :rank WHERE `id` = :id'
    . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
    . ($parentTrashExclusion !== '' ? ' AND ' . $parentTrashExclusion : '')
);

$this->pms_db->beginTransaction();
try {
    foreach (array_values($items) as $index => $item) {
        $id = filter_var(str_replace('item_', '', (string) $item), FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            continue;
        }

        $statement->execute([
            ':rank' => $offset + $index,
            ':id' => $id
        ]);
    }
    $this->pms_db->commit();
    echo json_encode(['status' => 'success']);
} catch (Throwable $exception) {
    $this->pms_db->rollBack();
    error_log('Item ordering failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => ['message' => 'Unable to save the item order.']]);
}
