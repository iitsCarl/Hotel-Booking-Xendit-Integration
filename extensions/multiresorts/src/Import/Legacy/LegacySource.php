<?php

namespace DevCarl\Extensions\Multiresorts\Import\Legacy;

use PDO;
use RuntimeException;

/**
 * Read-only access to a legacy Panda Multi Resorts site: its settings, its
 * database and its media folder. Nothing of the old site is ever written.
 *
 * The settings are read from common/config.php without running it (its
 * constants would clash with those of this site): the define() calls are
 * parsed with the PHP tokenizer. Versions before 8.0.0 name the constants
 * without the PMS_ prefix; both names are accepted. Every table and column
 * is looked up before it is read, as the schema changed from a version to
 * another (docs/IMPORT_LEGACY.md).
 */
final class LegacySource
{
    /** @var PDO */
    private $db;
    /** @var string Root of the old site, with a trailing slash. */
    private $root;
    /** @var array<string,string> */
    private $settings;
    /** @var array<string,array<string,string>>|null Table => column => type. */
    private $schema;

    public function __construct(PDO $db, string $root, array $settings = [])
    {
        $this->db = $db;
        $this->root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $this->settings = $settings;
    }

    /**
     * Opens the old site installed at a path.
     *
     * @throws RuntimeException When the path is not a legacy site or its database cannot be reached.
     */
    public static function open(string $path): self
    {
        $root = rtrim(str_replace('\\', '/', $path), '/') . '/';
        $file = $root . 'common/config.php';
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('no_config');
        }
        $settings = self::parseSettings((string) file_get_contents($file));
        $name = $settings['DB_NAME'] ?? '';
        if ($name === '') {
            throw new RuntimeException('no_database');
        }
        $host = $settings['DB_HOST'] ?? 'localhost';
        $port = $settings['DB_PORT'] ?? '';
        $dsn = 'mysql:host=' . $host . ($port !== '' ? ';port=' . (int) $port : '') . ';dbname=' . $name . ';charset=utf8mb4';
        try {
            $db = new PDO($dsn, $settings['DB_USER'] ?? '', $settings['DB_PASS'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        } catch (\PDOException $exception) {
            throw new RuntimeException('database_unreachable');
        }

        return new self($db, $root, $settings);
    }

    /**
     * Constants defined with a literal value in a config file, by name without
     * the PMS_ prefix (PMS_DB_NAME and DB_NAME both give DB_NAME).
     *
     * @return array<string,string>
     */
    public static function parseSettings(string $php): array
    {
        $tokens = array_values(array_filter(token_get_all($php), static function ($token) {
            return !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
        }));
        $settings = [];
        $count = count($tokens);
        for ($i = 0; $i + 5 < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token) || $token[0] !== T_STRING || strtolower($token[1]) !== 'define' || $tokens[$i + 1] !== '(') {
                continue;
            }
            $name = $tokens[$i + 2];
            if (!is_array($name) || $name[0] !== T_CONSTANT_ENCAPSED_STRING || $tokens[$i + 3] !== ',') {
                continue;
            }
            $value = self::literal($tokens[$i + 4]);
            if ($value === null || $tokens[$i + 5] !== ')') {
                continue;
            }
            $key = (string) self::literal($name);
            $key = strpos($key, 'PMS_') === 0 ? substr($key, 4) : $key;
            // The prefixed name wins over an old one left in the file.
            if (!isset($settings[$key]) || strpos((string) self::literal($name), 'PMS_') === 0) {
                $settings[$key] = $value;
            }
        }

        return $settings;
    }

    private static function literal($token): ?string
    {
        if (!is_array($token)) {
            return null;
        }
        if ($token[0] === T_LNUMBER || $token[0] === T_DNUMBER) {
            return $token[1];
        }
        if ($token[0] === T_STRING && in_array(strtolower($token[1]), ['true', 'false', 'null'], true)) {
            return strtolower($token[1]) === 'true' ? '1' : '';
        }
        if ($token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }
        $quote = $token[1][0];
        $body = substr($token[1], 1, -1);

        return $quote === "'" ? str_replace(["\\\\", "\\'"], ["\\", "'"], $body) : stripcslashes($body);
    }

    public function db(): PDO
    {
        return $this->db;
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * A setting of the old site (name without the PMS_ prefix), never a secret on screen.
     */
    public function setting(string $name, ?string $default = null): ?string
    {
        return $this->settings[$name] ?? $default;
    }

    /**
     * @return array<string,array<string,string>> Table => column => type.
     */
    public function schema(): array
    {
        if ($this->schema === null) {
            $this->schema = [];
            $statement = $this->db->prepare('SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION');
            $statement->execute();
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $this->schema[$row['TABLE_NAME']][$row['COLUMN_NAME']] = $row['COLUMN_TYPE'];
            }
        }

        return $this->schema;
    }

    public function hasTable(string $table): bool
    {
        return isset($this->schema()[$table]);
    }

    public function hasColumn(string $table, string $column): bool
    {
        return isset($this->schema()[$table][$column]);
    }

    /**
     * @return string[]
     */
    public function columns(string $table): array
    {
        return array_keys($this->schema()[$table] ?? []);
    }

    /**
     * Rows of a legacy table, in the order of their ids, only when the table exists.
     *
     * @return array<int,array<string,mixed>>
     */
    public function rows(string $table, string $order = 'id'): array
    {
        if (!$this->hasTable($table) || !preg_match('/^[a-z_]+$/', $table)) {
            return [];
        }
        $columns = $this->columns($table);
        $orderBy = [];
        foreach (explode(',', $order) as $column) {
            $column = trim($column);
            if (in_array($column, $columns, true)) {
                $orderBy[] = '`' . $column . '`';
            }
        }
        $statement = $this->db->query('SELECT * FROM `' . $table . '`' . ($orderBy !== [] ? ' ORDER BY ' . implode(', ', $orderBy) : ''));

        return $statement !== false ? $statement->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function count(string $table): int
    {
        return $this->hasTable($table) && preg_match('/^[a-z_]+$/', $table) ? (int) $this->db->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() : 0;
    }

    /**
     * Languages of the old site: legacy id => ['tag' => 'fr', 'title' => …, 'main' => bool, 'rtl' => bool].
     *
     * @return array<int,array{tag:string,title:string,main:bool,checked:bool}>
     */
    public function languages(): array
    {
        $languages = [];
        foreach ($this->rows('pm_lang', 'rank,id') as $row) {
            $tag = strtolower(substr(trim((string) ($row['tag'] ?? '')), 0, 20));
            if ($tag === '') {
                continue;
            }
            $languages[(int) $row['id']] = ['tag' => $tag, 'title' => (string) ($row['title'] ?? $tag), 'main' => (int) ($row['main'] ?? 0) === 1, 'checked' => (int) ($row['checked'] ?? 1) === 1];
        }

        return $languages;
    }

    /**
     * Folder of the media of a legacy item (medias/{module}/{size}/{id}/), or null when missing.
     */
    public function mediaFolder(string $module, string $size, int $id): ?string
    {
        if (!preg_match('/^[a-z_]+$/', $module) || !preg_match('/^[a-z]+$/', $size) || $id <= 0) {
            return null;
        }
        $folder = $this->root . 'medias/' . $module . '/' . $size . '/' . $id . '/';

        return is_dir($folder) ? $folder : null;
    }
}
