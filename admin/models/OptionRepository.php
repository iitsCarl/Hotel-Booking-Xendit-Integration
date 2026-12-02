<?php

namespace DevCarl\Admin\Models;

use DevCarl\Common\Services\Ownership;
use DevCarl\Common\Utils\DbUtils;
use PDO;

/**
 * Safe reader for option lists declared in module XML files.
 */
class OptionRepository
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function fetch($table, $labelExpression, $valueColumn, $order = '', $filterColumn = '')
    {
        $columns = array_unique(array_merge(
            self::expressionColumns($labelExpression),
            [$valueColumn],
            $filterColumn !== '' ? [$filterColumn] : []
        ));
        if (!$this->validTableAndColumns($table, $columns)) {
            return [];
        }

        $query = 'SELECT ' . implode(', ', array_map([DbUtils::class, 'quoteIdentifier'], $columns))
            . ' FROM ' . DbUtils::quoteIdentifier($table);
        $conditions = [];
        $params = [];
        if (DbUtils::dbColumnExists($this->db, $table, 'lang')) {
            $conditions[] = '`lang` = :lang';
            $params[':lang'] = (int) PMS_DEFAULT_LANG;
        }
        // Roles limited to their own items only choose among them, owned directly or through a parent.
        if (!in_array($_SESSION['user']['type'] ?? '', ['administrator', 'manager', 'editor'], true)) {
            $ownerCondition = Ownership::condition($this->db, $table, (int) ($_SESSION['user']['id'] ?? 0));
            if ($ownerCondition !== '') {
                $conditions[] = $ownerCondition;
            }
        }
        $trashExclusion = $this->trashExclusion($table);
        if ($trashExclusion !== '') {
            $conditions[] = $trashExclusion;
        }
        if ($conditions) {
            $query .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $orderBy = $this->normalizeOrder($order, DbUtils::dbListColumns($this->db, $table) ?: []);
        if ($orderBy !== '') {
            $query .= ' ORDER BY ' . $orderBy;
        }

        $stmt = $this->db->prepare($query);
        return $stmt->execute($params) ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function fetchByIds($table, $referenceColumn, array $ids)
    {
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), function ($id) {
            return $id > 0;
        }));
        if (!$ids || !$this->validTableAndColumns($table, [$referenceColumn])) {
            return [];
        }

        $params = [];
        $placeholders = [];
        foreach ($ids as $index => $id) {
            $placeholder = ':id_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $id;
        }
        $query = 'SELECT * FROM ' . DbUtils::quoteIdentifier($table)
            . ' WHERE ' . DbUtils::quoteIdentifier($referenceColumn)
            . ' IN (' . implode(', ', $placeholders) . ')';
        if (DbUtils::dbColumnExists($this->db, $table, 'lang')) {
            $query .= ' AND `lang` = :lang';
            $params[':lang'] = (int) PMS_DEFAULT_LANG;
        }
        $trashExclusion = $this->trashExclusion($table);
        if ($trashExclusion !== '') {
            $query .= ' AND ' . $trashExclusion;
        }

        $stmt = $this->db->prepare($query);
        return $stmt->execute($params) ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public static function formatLabel(array $row, $expression)
    {
        return preg_replace_callback('/[a-z_][a-z0-9_]*/i', function ($match) use ($row) {
            return (string) ($row[$match[0]] ?? '');
        }, (string) $expression);
    }

    public static function expressionColumns($expression)
    {
        preg_match_all('/[a-z_][a-z0-9_]*/i', (string) $expression, $matches);
        return array_values(array_unique($matches[0] ?? []));
    }

    private function validTableAndColumns($table, array $columns)
    {
        try {
            DbUtils::quoteIdentifier($table);
            foreach ($columns as $column) {
                DbUtils::quoteIdentifier($column);
            }
        } catch (\InvalidArgumentException $e) {
            return false;
        }

        $databaseColumns = DbUtils::dbListColumns($this->db, $table) ?: [];
        return $databaseColumns && !array_diff($columns, $databaseColumns);
    }

    private function normalizeOrder($order, array $allowedColumns)
    {
        if (!is_string($order) || !preg_match('/^([a-z_][a-z0-9_]*)(?:\s+(ASC|DESC))?$/i', trim($order), $matches)) {
            return '';
        }
        if (!in_array($matches[1], $allowedColumns, true)) {
            return '';
        }

        return DbUtils::quoteIdentifier($matches[1]) . ' ' . strtoupper($matches[2] ?? 'ASC');
    }

    private function trashExclusion($table)
    {
        if (!is_string($table) || !preg_match('/^pm_([a-z][a-z0-9_]*)$/', $table, $matches)) {
            return '';
        }

        $condition = DbUtils::dbTrashExclusion($this->db, $matches[1], $table);
        if (
            $condition !== ''
            && in_array($matches[1], ['article', 'slide'], true)
            && DbUtils::dbColumnExists($this->db, $table, 'id_page')
        ) {
            $condition .= " AND NOT EXISTS (
                SELECT 1 FROM `pm_trash` `_pms_parent_trash`
                WHERE `_pms_parent_trash`.`module` = 'page'
                  AND `_pms_parent_trash`.`item_id` = "
                . DbUtils::quoteIdentifier($table) . '.`id_page`)';
        }

        return $condition;
    }
}
