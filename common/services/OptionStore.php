<?php

namespace DevCarl\Common\Services;

use PDO;

/**
 * Settings kept in pm_option, grouped by scope (an extension name), with
 * values stored as JSON. Reads are cached per scope for the request.
 *
 * Without the table (an installation not migrated yet), reads return the
 * defaults and writes fail.
 */
final class OptionStore
{
    public const SCOPE_PATTERN = '/^_?[a-z][a-z0-9_]{0,39}$/';
    public const NAME_PATTERN = '/^[a-z0-9][a-z0-9_.-]{0,63}$/i';

    /** @var PDO|false */
    private $db;
    /** @var array<string,array<string,mixed>> Scope => values. */
    private $cache = [];

    /**
     * @param PDO|false $db
     */
    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param mixed $default Value returned when the option is not set.
     * @return mixed
     */
    public function get(string $scope, string $name, $default = null)
    {
        $values = $this->all($scope);
        return array_key_exists($name, $values) ? $values[$name] : $default;
    }

    /**
     * @return array<string,mixed> Every option of a scope, by name.
     */
    public function all(string $scope): array
    {
        $this->assertScope($scope);
        if (!isset($this->cache[$scope])) {
            $this->cache[$scope] = $this->load($scope);
        }

        return $this->cache[$scope];
    }

    /**
     * @param mixed $value Any JSON-encodable value.
     */
    public function set(string $scope, string $name, $value): bool
    {
        $this->assertScope($scope);
        $this->assertName($name);
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if (!is_string($json) || strlen($json) > 16777215) {
            throw new \InvalidArgumentException("The option {$scope}.{$name} cannot be stored as JSON.");
        }

        $saved = $this->write(function (PDO $db) use ($scope, $name, $json): bool {
            $exists = $db->prepare('SELECT 1 FROM pm_option WHERE scope = :scope AND name = :name');
            if (!$exists || !$exists->execute([':scope' => $scope, ':name' => $name])) {
                return false;
            }
            $sql = $exists->fetchColumn() !== false
                ? 'UPDATE pm_option SET value = :value, updated_at = :updated_at WHERE scope = :scope AND name = :name'
                : 'INSERT INTO pm_option (scope, name, value, updated_at) VALUES (:scope, :name, :value, :updated_at)';
            $statement = $db->prepare($sql);

            return $statement !== false && $statement->execute([
                ':scope' => $scope,
                ':name' => $name,
                ':value' => $json,
                ':updated_at' => time()
            ]);
        });

        unset($this->cache[$scope]);
        return $saved;
    }

    public function delete(string $scope, string $name): bool
    {
        $this->assertScope($scope);
        $this->assertName($name);
        $deleted = $this->write(function (PDO $db) use ($scope, $name): bool {
            $statement = $db->prepare('DELETE FROM pm_option WHERE scope = :scope AND name = :name');
            return $statement !== false && $statement->execute([':scope' => $scope, ':name' => $name]);
        });

        unset($this->cache[$scope]);
        return $deleted;
    }

    /**
     * @return array<string,mixed>
     */
    private function load(string $scope): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }

        try {
            $statement = $this->db->prepare('SELECT name, value FROM pm_option WHERE scope = :scope');
            $rows = $statement !== false && $statement->execute([':scope' => $scope])
                ? $statement->fetchAll(PDO::FETCH_ASSOC)
                : [];
        } catch (\PDOException $exception) {
            $rows = [];
        }

        $values = [];
        foreach ($rows as $row) {
            $value = json_decode((string) ($row['value'] ?? ''), true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $values[(string) $row['name']] = $value;
            }
        }

        return $values;
    }

    private function write(callable $operation): bool
    {
        if (!$this->db instanceof PDO) {
            return false;
        }

        try {
            $done = (bool) $operation($this->db);
        } catch (\PDOException $exception) {
            $done = false;
        }
        if (!$done) {
            error_log('Unable to write to pm_option.');
        }

        return $done;
    }

    private function assertScope(string $scope): void
    {
        if (!preg_match(self::SCOPE_PATTERN, $scope)) {
            throw new \InvalidArgumentException("Invalid option scope \"{$scope}\".");
        }
    }

    private function assertName(string $name): void
    {
        if (!preg_match(self::NAME_PATTERN, $name)) {
            throw new \InvalidArgumentException("Invalid option name \"{$name}\".");
        }
    }
}
