<?php

namespace DevCarl\Common\Services;

use DevCarl\Common\Utils\DbUtils;

/**
 * Items a user owns in the administration, for the roles limited to their
 * own items: those whose "users" column names the user, or, in a table an
 * extension declares owned through a parent (ExtensionRegistry::adminOwnership()),
 * those whose parent is owned. A rate plan belongs to the owners of its
 * hotel; a tax that applies to several hotels belongs to a user owning all of
 * them, so that nobody changes the tax of another owner's hotel. Relations
 * may follow each other: a session of an activity owned through its hotels.
 * A relation declared wins over a users column the table keeps: the rooms of
 * a hotel follow the owners of the hotel.
 */
final class Ownership
{
    private const MAX_DEPTH = 4;
    private const NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    /** @var array<string,array{column:string,parent:string,several:bool}> Table => relation. */
    private static $relations = [];

    /**
     * Relations of the loaded extensions (ExtensionRegistry::getOwnerships()).
     *
     * @param array<string,array{column:string,parent:string,several:bool}> $relations Module => relation to a parent module.
     */
    public static function useRelations(array $relations)
    {
        self::$relations = [];
        foreach ($relations as $module => $relation) {
            if (
                is_string($module)
                && preg_match(self::NAME_PATTERN, $module)
                && is_array($relation)
                && is_string($relation['column'] ?? null)
                && preg_match(self::NAME_PATTERN, $relation['column'])
                && is_string($relation['parent'] ?? null)
                && preg_match(self::NAME_PATTERN, $relation['parent'])
                && $relation['parent'] !== $module
            ) {
                self::$relations['pm_' . $module] = [
                    'column' => $relation['column'],
                    'parent' => 'pm_' . $relation['parent'],
                    'several' => !empty($relation['several'])
                ];
            }
        }
    }

    /**
     * @return array{column:string,parent:string,several:bool}|null Relation of a table to its parent table.
     */
    public static function relation($table)
    {
        return is_string($table) ? (self::$relations[$table] ?? null) : null;
    }

    /**
     * Accounts owning at least one item of a table, with the number of items
     * each owns: those named by the users column of the table, or of the
     * parent it follows (the owners of a hotel for its rooms). $where adds a
     * condition on the items (their language); at most $limit accounts are
     * counted.
     *
     * @param \PDO $db
     * @return array<int,int> User id => items owned, by user id.
     */
    public static function owners($db, $table, $where = '', $limit = 200)
    {
        $ownerTable = $table;
        for ($depth = 0; is_string($ownerTable) && isset(self::$relations[$ownerTable]) && $depth <= self::MAX_DEPTH; $depth++) {
            $ownerTable = self::$relations[$ownerTable]['parent'];
        }
        if (!is_string($ownerTable) || $depth > self::MAX_DEPTH || !DbUtils::dbColumnExists($db, $ownerTable, 'users')) {
            return [];
        }

        $ids = [];
        $lists = $db->query('SELECT DISTINCT `users` FROM ' . DbUtils::quoteIdentifier($ownerTable) . " WHERE COALESCE(`users`, '') <> ''");
        foreach ($lists !== false ? $lists->fetchAll(\PDO::FETCH_COLUMN) : [] as $list) {
            foreach (explode(',', (string) $list) as $id) {
                if ((int) $id > 0) {
                    $ids[(int) $id] = true;
                }
            }
        }
        ksort($ids);

        $owners = [];
        foreach (array_slice(array_keys($ids), 0, max(1, (int) $limit)) as $userId) {
            $owned = self::condition($db, $table, $userId);
            $count = $db->query('SELECT COUNT(*) FROM ' . DbUtils::quoteIdentifier($table) . ' WHERE ' . $owned . ($where !== '' ? ' AND ' . $where : ''));
            $items = $count !== false ? (int) $count->fetchColumn() : 0;
            if ($items > 0) {
                $owners[$userId] = $items;
            }
        }

        return $owners;
    }

    /**
     * SQL condition keeping the items of a table owned by a user, or an empty
     * string when the table has no owners. The columns are qualified by the
     * table name, or by $alias when the query names the table so.
     *
     * @param \PDO $db
     */
    public static function condition($db, $table, $userId, $alias = '', $depth = 0)
    {
        if (!is_string($table) || $table === '' || $depth > self::MAX_DEPTH) {
            return $depth > self::MAX_DEPTH ? '0 = 1' : '';
        }
        $outer = DbUtils::quoteIdentifier($alias !== '' ? $alias : $table);
        $relation = self::$relations[$table] ?? null;
        if ($relation === null) {
            return DbUtils::dbColumnExists($db, $table, 'users')
                ? 'COALESCE(' . $outer . '.`users`, \'\') REGEXP ' . $db->quote('(^|,)' . max(0, (int) $userId) . '(,|$)')
                : '';
        }
        $parentCondition = self::condition($db, $relation['parent'], $userId, '', $depth + 1);
        if ($parentCondition === '') {
            return '';
        }
        $parent = DbUtils::quoteIdentifier($relation['parent']);
        $column = $outer . '.' . DbUtils::quoteIdentifier($relation['column']);
        if (!$relation['several']) {
            return $column . ' IN (SELECT ' . $parent . '.`id` FROM ' . $parent . ' WHERE ' . $parentCondition . ')';
        }

        // Comma-separated parents: at least one, and every one of them owned.
        return 'COALESCE(' . $column . ', \'\') <> \'\' AND NOT EXISTS (SELECT 1 FROM ' . $parent
            . ' WHERE FIND_IN_SET(' . $parent . '.`id`, ' . $column . ') > 0 AND NOT (' . $parentCondition . '))';
    }
}
