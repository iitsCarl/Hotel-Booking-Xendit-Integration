<?php

namespace DevCarl\Common\Core\Extensions;

use PDO;

/**
 * Applies the ordered migrations of one scope (an extension name) and records
 * them in pm_migration.
 *
 * A migration is a file named NNNN_description.php that returns a callable
 * receiving the PDO connection: return static function (\PDO $db): void { ... };
 * Migrations run with PDO::ERRMODE_EXCEPTION so that a failing statement
 * stops the sequence. MySQL commits DDL implicitly, so a migration should hold
 * a single schema change and be written to be re-runnable when possible.
 */
final class MigrationRunner
{
    public const FILE_PATTERN = '/^(\d{4}_[a-z0-9_]{1,100})\.php$/';

    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return string[] Identifiers of the migrations not applied yet, in order.
     */
    public function pending(string $scope, string $directory): array
    {
        return array_keys(array_diff_key($this->available($directory), $this->applied($scope)));
    }

    /**
     * Apply the pending migrations of a scope.
     *
     * @return string[] Identifiers of the migrations applied by this call.
     * @throws ExtensionException When a migration is invalid or fails.
     */
    public function run(string $scope, string $directory): array
    {
        if (!preg_match(ExtensionManifest::NAME_PATTERN, $scope)) {
            throw new ExtensionException(ExtensionException::MIGRATION, 'Invalid migration scope: ' . $scope);
        }

        $pending = array_diff_key($this->available($directory), $this->applied($scope));
        if ($pending === []) {
            return [];
        }

        $applied = [];
        $previousMode = $this->db->getAttribute(PDO::ATTR_ERRMODE);
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        try {
            $record = $this->db->prepare(
                'INSERT INTO pm_migration (scope, migration, applied_at) VALUES (:scope, :migration, :applied_at)'
            );

            foreach ($pending as $migration => $file) {
                $callback = (static function (string $file) {
                    return require $file;
                })($file);

                if (!is_callable($callback)) {
                    throw new ExtensionException(
                        ExtensionException::MIGRATION,
                        "Migration {$scope}/{$migration} does not return a callable."
                    );
                }

                try {
                    $callback($this->db);
                    $record->execute([
                        ':scope' => $scope,
                        ':migration' => $migration,
                        ':applied_at' => time()
                    ]);
                } catch (\Throwable $exception) {
                    if ($exception instanceof ExtensionException) {
                        throw $exception;
                    }
                    throw new ExtensionException(
                        ExtensionException::MIGRATION,
                        "Migration {$scope}/{$migration} failed: " . $exception->getMessage(),
                        $exception
                    );
                }

                $applied[] = $migration;
            }
        } finally {
            $this->db->setAttribute(PDO::ATTR_ERRMODE, $previousMode);
        }

        return $applied;
    }

    /**
     * @return array<string,string> Migration identifier => file, sorted by identifier.
     */
    private function available(string $directory): array
    {
        $directory = rtrim(str_replace('\\', '/', $directory), '/');
        if (!is_dir($directory)) {
            return [];
        }

        $migrations = [];
        foreach (scandir($directory) ?: [] as $entry) {
            if (preg_match(self::FILE_PATTERN, $entry, $matches) && is_file($directory . '/' . $entry)) {
                $migrations[$matches[1]] = $directory . '/' . $entry;
            }
        }
        ksort($migrations, SORT_STRING);

        return $migrations;
    }

    /**
     * @return array<string,true>
     * @throws ExtensionException When the migration journal cannot be read.
     */
    private function applied(string $scope): array
    {
        try {
            $statement = $this->db->prepare('SELECT migration FROM pm_migration WHERE scope = :scope');
            $rows = $statement !== false && $statement->execute([':scope' => $scope])
                ? $statement->fetchAll(PDO::FETCH_COLUMN)
                : false;
        } catch (\PDOException $exception) {
            $rows = false;
        }
        if (!is_array($rows)) {
            throw new ExtensionException(ExtensionException::STORAGE, 'The migration journal is unavailable.');
        }

        $applied = [];
        foreach ($rows as $migration) {
            $applied[(string) $migration] = true;
        }

        return $applied;
    }
}
