<?php

namespace DevCarl\Common\Utils;

use PDO;

/**
 * Class DbUtils
 * - dbPrepareInsert
 * - dbPrepareUpdate
 * - dbTableExists
 * - dbColumnExists
 * - dbDescrTable
 * - dbListColumns
 * - dbColumnType
 * - dbGetFieldValue
 * - dbGetSearchRequest
 */

class DbUtils
{
    private static $schemaCache = [];
    private static $trashTableCache = [];

    /**
     * Build the reusable predicate that hides an item recorded in the global
     * administration trash. An empty string means that the optional trash
     * storage is not installed yet, so existing installations remain readable.
     *
     * @param PDO    $db
     * @param string $module
     * @param string $sourceTableOrAlias Table name or SQL alias exposing `id`.
     */
    public static function dbTrashExclusion($db, $module, $sourceTableOrAlias)
    {
        if (
            $db === false
            || !is_string($module)
            || !preg_match('/^[a-z][a-z0-9_]{0,63}$/', $module)
            || !is_string($sourceTableOrAlias)
            || !preg_match('/^[a-z_][a-z0-9_]*$/i', $sourceTableOrAlias)
        ) {
            return '';
        }
        $connectionKey = function_exists('spl_object_id') && is_object($db)
            ? spl_object_id($db)
            : 0;
        if (!array_key_exists($connectionKey, self::$trashTableCache)) {
            self::$trashTableCache[$connectionKey] = self::dbTableExists($db, 'pm_trash');
        }
        if (!self::$trashTableCache[$connectionKey]) {
            return '';
        }

        return 'NOT EXISTS (SELECT 1 FROM `pm_trash` `_pms_trash`'
            . ' WHERE `_pms_trash`.`module` = ' . $db->quote($module)
            . ' AND `_pms_trash`.`item_id` = '
            . self::quoteIdentifier($sourceTableOrAlias) . '.`id`)';
    }

    /**
     * Quote a database identifier after strict validation.
     */
    public static function quoteIdentifier($identifier)
    {
        if (!is_string($identifier) || !preg_match('/^[a-z_][a-z0-9_]*$/i', $identifier)) {
            throw new \InvalidArgumentException('Invalid database identifier.');
        }

        return '`' . $identifier . '`';
    }

    /**
     * Prepares an SQL INSERT statement based on the provided data.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table to insert data into.
     * @param array $data The data to insert, with column names as keys.
     * @return PDOStatement The prepared statement ready for execution.
     */
    public static function dbPrepareInsert($db, $table, $data)
    {
        $quotedTable = self::quoteIdentifier($table);
        // Insert only explicitly supplied schema columns so database defaults
        // remain effective and caller typos cannot become identifiers.
        $schemaColumns = self::dbListColumns($db, $table);
        if (!is_array($schemaColumns) || !$schemaColumns) {
            throw new \RuntimeException('The target table has no readable schema.');
        }
        $list_cols = array_values(array_filter(
            $schemaColumns,
            static function ($column) use ($data) {
                return array_key_exists($column, $data);
            }
        ));
        if (!$list_cols) {
            throw new \InvalidArgumentException('No insertable columns were supplied.');
        }

        $nb_cols = count($list_cols);
        $quotedColumns = array_map([self::class, 'quoteIdentifier'], $list_cols);
        $query = 'INSERT INTO ' . $quotedTable . ' (' . implode(', ', $quotedColumns) . ') VALUES(';
        foreach ($list_cols as $i => $column) {
            $query .= ':' . $column;
            if ($i < $nb_cols - 1) $query .= ', ';
        }
        $query .= ')';
        $result = $db->prepare($query);
        foreach ($list_cols as $i => $column) {
            if (!is_scalar($data[$column]) && $data[$column] !== null) {
                throw new \InvalidArgumentException('Database values must be scalar or null.');
            }
            $col_type = self::dbColumnType($db, $table, $column);
            $value = (is_null($data[$column]) || (preg_match('/.*(char|text).*/i', (string) $col_type) !== 1 && $data[$column] == ''))
                ? null
                : html_entity_decode((string) $data[$column]);
            $result->bindValue(':' . $column, $value);
        }
        return $result;
    }

    /**
     * Prepares an SQL UPDATE statement based on the provided data.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table to update data in.
     * @param array $data The data to update, with column names as keys.
     * @return PDOStatement The prepared statement ready for execution.
     */
    public static function dbPrepareUpdate($db, $table, $data)
    {
        if (!isset($data['id']) || !is_numeric($data['id'])) {
            throw new \InvalidArgumentException('A numeric row identifier is required.');
        }

        $quotedTable = self::quoteIdentifier($table);
        // Build the update query
        $list_cols = self::dbListColumns($db, $table);
        if (!is_array($list_cols) || !$list_cols) {
            throw new \RuntimeException('The target table has no readable schema.');
        }
        $count_cols = 0;
        $nb_cols = 0;
        foreach ($list_cols as $column) {
            if ($column != 'id' && $column != 'lang' && array_key_exists($column, $data)) {
                $nb_cols++;
            }
        }
        if ($nb_cols === 0) return $db->prepare('SELECT 1');
        $query = 'UPDATE ' . $quotedTable . ' SET ';
        foreach ($list_cols as $i => $column) {
            if ($column != 'id' && $column != 'lang' && array_key_exists($column, $data)) {
                $query .= self::quoteIdentifier($column) . ' = :' . $column;
                if ($count_cols < $nb_cols - 1) {
                    $query .= ', ';
                }
                $count_cols++;
            }
        }
        $query .= ' WHERE `id` = :__row_id';
        $hasLang = isset($data['lang']) && self::dbColumnExists($db, $table, 'lang');
        if ($hasLang) {
            $query .= ' AND `lang` = :__row_lang';
        }
        $result = $db->prepare($query);
        $result->bindValue(':__row_id', (int) $data['id'], PDO::PARAM_INT);
        if ($hasLang) {
            $result->bindValue(':__row_lang', (int) $data['lang'], PDO::PARAM_INT);
        }
        foreach ($list_cols as $i => $column) {
            if ($column != 'id' && $column != 'lang' && array_key_exists($column, $data)) {
                if (!is_scalar($data[$column]) && $data[$column] !== null) {
                    throw new \InvalidArgumentException('Database values must be scalar or null.');
                }
                $col_type = self::dbColumnType($db, $table, $column);
                $value = (is_null($data[$column]) || (preg_match('/.*(char|text).*/i', (string) $col_type) !== 1 && $data[$column] == ''))
                    ? null
                    : html_entity_decode((string) $data[$column]);
                $result->bindValue(':' . $column, $value);
            }
        }
        return $result;
    }

    /**
     * Checks if a table exists in the database.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table to check.
     * @return bool True if the table exists, false otherwise.
     */
    public static function dbTableExists($db, $table)
    {
        self::quoteIdentifier($table);
        $result = $db->prepare(
            'SELECT 1 FROM information_schema.TABLES'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name LIMIT 1'
        );
        return $result->execute([':table_name' => $table]) && $result->fetchColumn() !== false;
    }

    /**
     * Check whether the current database contains at least one table prefix.
     */
    public static function dbTablePrefixExists($db, $prefix)
    {
        if (!is_string($prefix) || !preg_match('/^[a-z_][a-z0-9_]*$/i', $prefix)) {
            return false;
        }
        $result = $db->query(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        );
        if ($result === false) {
            return false;
        }
        foreach ($result->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
            if (strpos((string) $tableName, $prefix) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Checks if a column exists in a specific table.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table to check.
     * @param string $column The name of the column to check.
     * @return bool True if the column exists, false otherwise.
     */
    public static function dbColumnExists($db, $table, $column)
    {
        $result = $db->prepare(
            'SELECT 1 FROM information_schema.COLUMNS'
            . ' WHERE TABLE_NAME = :table_name AND TABLE_SCHEMA = :schema_name'
            . ' AND COLUMN_NAME = :column_name LIMIT 1'
        );
        $result->execute([
            ':table_name' => $table,
            ':schema_name' => PMS_DB_NAME,
            ':column_name' => $column
        ]);
        return $result->fetchColumn() !== false;
    }

    /**
     * Describes a table and returns its structure.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table to describe.
     * @param string $column The name of a specific column to describe (optional).
     * @return array The structure of the table or the column.
     */
    public static function dbDescrTable($db, $table, $column = '')
    {
        self::quoteIdentifier($table);
        if (!isset(self::$schemaCache[$table])) {
            $result = $db->query('DESCRIBE ' . self::quoteIdentifier($table));
            self::$schemaCache[$table] = $result ? $result->fetchAll(PDO::FETCH_ASSOC) : [];
        }

        if ($column === '') {
            return self::$schemaCache[$table];
        }

        self::quoteIdentifier($column);
        return array_values(array_filter(self::$schemaCache[$table], function ($field) use ($column) {
            return ($field['Field'] ?? null) === $column;
        }));
    }

    /**
     * Returns a list of columns for a given table.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table.
     * @return array|bool The list of column names, or false if none found.
     */
    public static function dbListColumns($db, $table)
    {
        $descr = self::dbDescrTable($db, $table);
        if (is_array($descr) && count($descr) > 0) {
            $fields = [];
            foreach ($descr as $field) {
                $fields[] = $field['Field'];
            }
            return $fields;
        }
        return false;
    }

    /**
     * Retrieves the data type of a specific column in a table.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table.
     * @param string|int $column The name or index of the column.
     * @return string|bool The data type of the column, or false if not found.
     */
    public static function dbColumnType($db, $table, $column)
    {
        $type = false;
        if (is_numeric($column)) {
            $descr = self::dbDescrTable($db, $table);
            if (is_array($descr) && isset($descr[$column])) {
                $type = $descr[$column]['Type'];
            }
        } else {
            $descr = self::dbDescrTable($db, $table, $column);
            if (is_array($descr) && count($descr) == 1) {
                $type = $descr[0]['Type'];
            }
        }
        return $type;
    }

    /**
     * Retrieves the value of a field from a table by its ID.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table.
     * @param string $col The column name to retrieve.
     * @param int $id The ID of the record.
     * @param int $lang The language ID (optional).
     * @return string|bool The field value or false on failure.
     */
    public static function dbGetFieldValue($db, $table, $col, $id, $lang = 0)
    {
        if (!is_numeric($id)) {
            return false;
        }

        $columns = array_map('trim', explode(',', $col));
        $quotedColumns = array_map([self::class, 'quoteIdentifier'], $columns);
        $query = 'SELECT ' . implode(', ', $quotedColumns)
            . ' FROM ' . self::quoteIdentifier($table) . ' WHERE `id` = :id';
        $params = [':id' => (int) $id];
        if ($lang > 0 && self::dbColumnExists($db, $table, 'lang')) {
            $query .= ' AND `lang` = :lang';
            $params[':lang'] = (int) $lang;
        }
        $result = $db->prepare($query);
        if ($result->execute($params)) {
            $row = $result->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                return false;
            }
            $values = [];
            foreach ($columns as $column) {
                $values[] = $row[$column];
            }
            return implode(' ', $values);
        } else {
            return false;
        }
    }

    /**
     * Builds an SQL SELECT query for searching a table.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $table The name of the table to search.
     * @param array $cols The columns to search within.
     * @param string $q The search query.
     * @param int $limit The maximum number of rows to return (optional).
     * @param int $offset The offset of the first row to return (optional).
     * @param string $condition Additional SQL conditions (optional).
     * @param string $other_condition Other SQL conditions (optional).
     * @param string $order The ORDER BY clause (optional).
     * @param string $sort The sorting direction (optional).
     * @param string $select The columns to select (optional).
     * @param int $len_min The minimum length of each search word (optional).
     * @return string The constructed SQL query.
     */
    public static function dbGetSearchRequest($db, $table, $cols, $q, $limit = 0, $offset = 0, $condition = '', $other_condition = '', $order = '', $sort = 'asc', $select = '', $len_min = 0)
    {
        self::quoteIdentifier($table);
        foreach ($cols as $column) {
            self::quoteIdentifier($column);
        }
        if ($order !== '') {
            self::quoteIdentifier($order);
        }
        $sort = strtolower($sort) === 'desc' ? 'DESC' : 'ASC';
        $limit = max(0, (int) $limit);
        $offset = max(0, (int) $offset);

        $search = StrUtils::formatSearch($q, $len_min);
        $q = $search[0];
        $wds = $search[1];

        $nb_wds = count($wds);
        $nb_cols = count($cols);

        $query = 'SELECT';

        if ($select != '') $query .= ' ' . $select . ', ';

        foreach ($cols as $j => $col) {
            $query .= ' (UPPER(`' . $col . '`) LIKE ' . $db->quote($q) . ') AS found_exact_col' . $j . ', ';

            if ($nb_wds > 0) {
                for ($i = 0; $i < $nb_wds; $i++) {
                    $wd = $wds[$i];
                    if ($i == 0) $query .= '(';
                    $query .= '(CASE WHEN(UPPER(`' . $col . '`) LIKE ' . $db->quote('%' . $wd . '%') . ') THEN 1 ELSE 0 END)';
                    if ($i <= $nb_wds - 2) $query .= ' + ';
                    if ($i == $nb_wds - 1) $query .= ') AS found_count_col' . $j . ', ';
                }
                for ($i = 0; $i < $nb_wds; $i++) {
                    $wd = $wds[$i];
                    $query .= '(UPPER(`' . $col . '`) LIKE ' . $db->quote('%' . $wd . '%') . ') AS found_wd' . $i . '_col' . $j;
                    if ($i <= $nb_wds - 2) $query .= ', ';
                }
                $query .= ', ';
            }
        }
        $query .= ' `' . $table . '`.* FROM `' . $table . '` WHERE 1 ' . $condition;

        if (($nb_wds > 0 && $nb_cols > 0) || $other_condition != '') $query .= ' AND ';
        
        if ($nb_wds > 0 && $nb_cols > 0 && $other_condition != '') $query .= ' ( ';

        if ($nb_wds > 0) {
            foreach ($cols as $j => $col) {

                for ($i = 0; $i < $nb_wds; $i++) {
                    if ($condition != '' && $i == 0 && $j == 0) $query .= ' (';
                    $wd = $wds[$i];
                    if ($i == 0) $query .= '(';
                    $query .= 'UPPER(`' . $col . '`) LIKE ' . $db->quote('%' . $wd . '%');
                    if ($i <= $nb_wds - 2) $query .= ' OR ';
                    if ($i == $nb_wds - 1) $query .= ')';
                    if ($condition != '' && $i == $nb_wds - 1 && $j == $nb_cols - 1) $query .= ') ';
                }
                if ($j <= $nb_cols - 2) $query .= ' OR ';
            }
        }

        if ($other_condition != '') {
            if ($nb_wds > 0 && $nb_cols > 0) $query .= ' OR ';
            $query .= '(' . $other_condition . ')';
            if ($nb_wds > 0 && $nb_cols > 0) $query .= ' ) ';
        }

        if (($nb_wds > 0 && $nb_cols > 0) || $order != '') {

            $query .= ' ORDER BY ';

            if ($order == '' && $nb_cols > 0) {
                foreach ($cols as $j => $col) {
                    $query .= 'found_exact_col' . $j . ' DESC, ';
                }

                if ($nb_wds > 0) {
                    foreach ($cols as $j => $col) {
                        $query .= 'found_count_col' . $j . ' DESC, ';
                    }

                    foreach ($cols as $j => $col) {
                        for ($i = 0; $i < $nb_wds; $i++) {
                            $query .= 'found_wd' . $i . '_col' . $j . ' DESC, ';
                        }
                    }
                }
                $query .= '`' . implode('`, `', $cols) . '`';
            } else {
            $query .= self::quoteIdentifier($order) . ' ' . $sort;
            }
        }

        if ($limit > 0) {
            $query .= ' LIMIT ' . (int) $limit;
            if ($offset > 0) $query .= ' OFFSET ' . $offset;
        }
        return $query;
    }
}
