<?php

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}
if (defined('PMS_DEMO') && PMS_DEMO == 1) {
    http_response_code(403);
    exit;
}

$respondError = static function ($status, $message) {
    http_response_code((int) $status);
    echo json_encode(['error' => ['message' => (string) $message]]);
};

$requestModule = is_string($_POST['module'] ?? null)
    ? strtolower(trim($_POST['module']))
    : '';
$requestModule = preg_replace('/_file$/', '', $requestModule);
$itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
$langId = filter_var(
    $_POST['lang'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0]]
);
if (
    $requestModule !== PMS_HANDLER_MODULE
    || $itemId === false
    || $itemId <= 0
    || $langId === false
) {
    $respondError(400, 'Invalid media scope.');
    return;
}

$rawList = is_string($_POST['list'] ?? null) ? $_POST['list'] : '';
if (strlen($rawList) > 50000) {
    $respondError(400, 'Invalid media list.');
    return;
}
$items = $rawList === '' ? [] : explode('|', $rawList);
$prefix = is_string($_POST['prefix'] ?? null) ? $_POST['prefix'] : 'file';
if (!preg_match('/^[a-z][a-z0-9_]*$/i', $prefix)) {
    $respondError(400, 'Invalid media list.');
    return;
}
if (count($items) > 1000) {
    $respondError(400, 'Invalid media list.');
    return;
}

$mediaIds = [];
$itemPattern = '/^' . preg_quote($prefix, '/') . '_(\d+)$/';
foreach ($items as $item) {
    if (!is_string($item) || !preg_match($itemPattern, $item, $matches)) {
        $respondError(400, 'Invalid media list.');
        return;
    }
    $mediaId = filter_var($matches[1], FILTER_VALIDATE_INT);
    if ($mediaId === false || $mediaId <= 0 || isset($mediaIds[$mediaId])) {
        $respondError(400, 'Invalid media list.');
        return;
    }
    $mediaIds[$mediaId] = $mediaId;
}
$mediaIds = array_values($mediaIds);

$table = 'pm_' . PMS_HANDLER_MODULE . '_file';
if (!\DevCarl\Common\Utils\DbUtils::dbTableExists($this->pms_db, $table)) {
    $respondError(400, 'Invalid media scope.');
    return;
}
$hasLanguage = \DevCarl\Common\Utils\DbUtils::dbColumnExists(
    $this->pms_db,
    $table,
    'lang'
);

$quotedTable = \DevCarl\Common\Utils\DbUtils::quoteIdentifier($table);
$scopeSql = '`id_item` = :scope_item_id AND `file` != \'\' AND `type` IN (\'image\', \'other\')';
$scopeParams = [':scope_item_id' => (int) $itemId];
if ($hasLanguage) {
    $scopeSql .= ' AND `lang` = :scope_lang';
    $scopeParams[':scope_lang'] = (int) $langId;
}

try {
    if (!$this->pms_db->beginTransaction()) {
        throw new RuntimeException('Unable to start the media ordering transaction.');
    }
    $scopeStatement = $this->pms_db->prepare(
        'SELECT `id` FROM ' . $quotedTable . ' WHERE ' . $scopeSql . ' FOR UPDATE'
    );
    if (!$scopeStatement || !$scopeStatement->execute($scopeParams)) {
        throw new RuntimeException('Unable to lock the media ordering scope.');
    }
    $storedIds = array_map('intval', $scopeStatement->fetchAll(\PDO::FETCH_COLUMN));
    $requestedIds = $mediaIds;
    sort($storedIds, SORT_NUMERIC);
    sort($requestedIds, SORT_NUMERIC);
    if ($storedIds !== $requestedIds) {
        $this->pms_db->rollBack();
        $respondError(400, 'Invalid media scope.');
        return;
    }

    $updateSql = 'UPDATE ' . $quotedTable
        . ' SET `rank` = :rank WHERE `id` = :id AND ' . $scopeSql;
    $statement = $this->pms_db->prepare($updateSql);
    if (!$statement) {
        throw new RuntimeException('Unable to prepare the media ordering update.');
    }
    foreach ($mediaIds as $index => $mediaId) {
        $params = $scopeParams;
        $params[':rank'] = $index + 1;
        $params[':id'] = $mediaId;

        if (!$statement->execute($params)) {
            throw new RuntimeException('Unable to update the media order.');
        }
    }
    if (!$this->pms_db->commit()) {
        throw new RuntimeException('Unable to commit the media order.');
    }
    echo json_encode(['status' => 'success']);
} catch (Throwable $exception) {
    if ($this->pms_db->inTransaction()) {
        $this->pms_db->rollBack();
    }
    error_log('Media ordering failed: ' . $exception->getMessage());
    $respondError(500, 'Unable to save the media order.');
}
