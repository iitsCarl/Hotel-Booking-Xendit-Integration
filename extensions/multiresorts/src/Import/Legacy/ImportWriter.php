<?php

namespace DevCarl\Extensions\Multiresorts\Import\Legacy;

use DevCarl\Extensions\Multiresorts\ConfigFile;
use PDO;
use RuntimeException;

/**
 * Writes the imported data into this site: rows limited to the columns the
 * tables have, the map from legacy ids to new ids (pm_import_map, which makes
 * the import replayable), the notes of the report and the media files.
 */
final class ImportWriter
{
    /** @var PDO */
    private $db;
    /** @var string Root of this site, with a trailing slash. */
    private $siteRoot;
    /** @var array<string,string[]> */
    private $columns = [];
    /** @var array<string,array<string,bool>> Table => column => whether it accepts NULL. */
    private $nullable = [];
    /** @var array<string,array<int,int>> */
    private $map = [];
    /** @var array<int,array> */
    private $notes = [];
    /** @var bool Analysis only: nothing is written. */
    private $dryRun;

    public function __construct(PDO $db, string $siteRoot, bool $dryRun = false)
    {
        $this->db = $db;
        $this->siteRoot = rtrim(str_replace('\\', '/', $siteRoot), '/') . '/';
        $this->dryRun = $dryRun;
    }

    public function db(): PDO
    {
        return $this->db;
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function siteRoot(): string
    {
        return $this->siteRoot;
    }

    /**
     * @return string[]
     */
    public function columns(string $table): array
    {
        if (!isset($this->columns[$table])) {
            $statement = $this->db->prepare('SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table ORDER BY ORDINAL_POSITION');
            $statement->execute([':table' => $table]);
            $this->columns[$table] = [];
            $this->nullable[$table] = [];
            foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$column, $nullable]) {
                $this->columns[$table][] = $column;
                $this->nullable[$table][$column] = $nullable === 'YES';
            }
        }

        return $this->columns[$table];
    }

    public function hasTable(string $table): bool
    {
        return $this->columns($table) !== [];
    }

    /**
     * Inserts a row, keeping the values of the columns the table has. A null
     * value for a column that refuses it leaves the default of the column.
     *
     * @return int The id given by the database, else the id of the row.
     */
    public function insert(string $table, array $row): int
    {
        $known = $this->columns($table);
        $columns = array_values(array_filter(array_intersect(array_keys($row), $known), function (string $column) use ($row, $table) {
            return $row[$column] !== null || $this->nullable[$table][$column];
        }));
        if ($columns === [] || $this->dryRun) {
            return (int) ($row['id'] ?? 0);
        }
        $params = [];
        foreach ($columns as $i => $column) {
            $params[':v' . $i] = is_bool($row[$column]) ? (int) $row[$column] : $row[$column];
        }
        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $columns) . '`) VALUES (' . implode(', ', array_keys($params)) . ')';
        $this->db->prepare($sql)->execute($params);
        $id = (int) $this->db->lastInsertId();

        return $id > 0 ? $id : (int) ($row['id'] ?? 0);
    }

    /**
     * Next free id of a table (tables with a (id, lang) key have no auto increment).
     */
    public function nextId(string $table): int
    {
        return (int) $this->db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM `' . $table . '`')->fetchColumn();
    }

    public function exists(string $table, int $id): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM `' . $table . '` WHERE id = :id LIMIT 1');
        $statement->execute([':id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Empties a table of this site (the demo content a new site starts with).
     */
    public function clear(string $table): int
    {
        if (!$this->hasTable($table)) {
            return 0;
        }
        $count = (int) $this->db->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
        if (!$this->dryRun && $count > 0) {
            $this->db->exec('DELETE FROM `' . $table . '`');
        }

        return $count;
    }

    // Map of the legacy ids.

    public function remember(string $source, int $legacyId, int $newId): void
    {
        $this->map[$source][$legacyId] = $newId;
        if (!$this->dryRun) {
            $this->db->prepare('REPLACE INTO pm_import_map (source, legacy_id, new_id) VALUES (:source, :legacy, :new)')
                ->execute([':source' => $source, ':legacy' => $legacyId, ':new' => $newId]);
        }
    }

    /**
     * Forgets the ids kept in memory, after a step rolled back.
     */
    public function forget(): void
    {
        $this->map = [];
    }

    public function mapped(string $source, int $legacyId): ?int
    {
        if (!array_key_exists($source, $this->map)) {
            $this->map[$source] = [];
            if ($this->hasTable('pm_import_map')) {
                $statement = $this->db->prepare('SELECT legacy_id, new_id FROM pm_import_map WHERE source = :source');
                $statement->execute([':source' => $source]);
                foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$legacy, $new]) {
                    $this->map[$source][(int) $legacy] = (int) $new;
                }
            }
        }

        return $this->map[$source][$legacyId] ?? null;
    }

    /**
     * Legacy ids mapped for some sources.
     *
     * @param string[] $sources
     */
    public function countMapped(array $sources): int
    {
        if ($sources === [] || !$this->hasTable('pm_import_map')) {
            return 0;
        }
        $params = [];
        foreach (array_values($sources) as $i => $source) {
            $params[':s' . $i] = $source;
        }
        $statement = $this->db->prepare('SELECT COUNT(*) FROM pm_import_map WHERE source IN (' . implode(', ', array_keys($params)) . ')');
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /**
     * New ids of a legacy id list, those not imported left out.
     *
     * @return int[]
     */
    public function mappedList(string $source, $list): array
    {
        $ids = [];
        foreach (LegacyValues::ids($list) as $legacyId) {
            $id = $this->mapped($source, $legacyId);
            if ($id !== null && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    // Settings.

    /**
     * Writes settings into config/config.php of this site as its settings
     * screen does: only the constants the file defines, written at once.
     *
     * @param array<string,string> $values Constant => value.
     * @return int Settings written.
     */
    /**
     * Value of a constant in config/config.php of this site, null when it is not defined there.
     */
    public function configValue(string $name): ?string
    {
        $config = @file_get_contents($this->siteRoot . 'config/config.php');

        return $config !== false ? ConfigFile::value($config, $name) : null;
    }

    public function updateConfig(array $values): int
    {
        $file = $this->siteRoot . 'config/config.php';
        $config = is_file($file) ? file_get_contents($file) : false;
        if ($config === false) {
            throw new RuntimeException('config_unreadable');
        }
        $config = ConfigFile::replace($config, $values, $count);
        if ($count > 0 && !$this->dryRun) {
            ConfigFile::write($file, $config);
        }

        return $count;
    }

    // Report.

    public function note(string $step, string $code, array $params = []): void
    {
        $this->notes[] = ['step' => $step, 'code' => $code] + $params;
    }

    /**
     * @return array<int,array>
     */
    public function notes(): array
    {
        return $this->notes;
    }

    // Media.

    /**
     * Copies the folders of a legacy file (medias/{module}/{size}/{id}/) to
     * those of its new id, for every size the old site has.
     *
     * @return int Files copied.
     */
    public function copyMedia(LegacySource $source, string $legacyModule, string $module, int $legacyFileId, int $fileId): int
    {
        $copied = 0;
        foreach (['big', 'medium', 'small', 'other'] as $size) {
            $from = $source->mediaFolder($legacyModule, $size, $legacyFileId);
            if ($from === null) {
                continue;
            }
            $to = $this->siteRoot . 'public/medias/' . $module . '/' . $size . '/' . $fileId . '/';
            if ($this->dryRun) {
                $copied += count(glob($from . '*') ?: []);
                continue;
            }
            if (!is_dir($to) && !@mkdir($to, 0755, true)) {
                continue;
            }
            foreach (glob($from . '*') ?: [] as $file) {
                if (is_file($file) && @copy($file, $to . basename($file))) {
                    $copied++;
                }
            }
        }

        return $copied;
    }

    /**
     * Removes the media folders of a module of this site (demo content).
     */
    public function clearMedia(string $module): void
    {
        if ($this->dryRun || !preg_match('/^[a-z_]+$/', $module)) {
            return;
        }
        foreach (['big', 'medium', 'small', 'other'] as $size) {
            foreach (glob($this->siteRoot . 'public/medias/' . $module . '/' . $size . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
                foreach (glob($folder . '/*') ?: [] as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
                @rmdir($folder);
            }
        }
    }
}
