<?php

namespace DevCarl\Common\Services\Import;

use PDO;
use RuntimeException;

/**
 * Read-only access to a DevCarl CMS 7 site: its settings, its database and its
 * media folder. Nothing of the old site is ever written.
 *
 * The settings are read from config/config.php (common/config.php in older
 * versions) without running it, as its constants would clash with those of
 * this site: the define() calls are parsed with the PHP tokenizer, and the
 * constants are named with or without their PMS_ prefix. Every table and
 * column is looked up before it is read.
 */
final class Version7Source
{
    /** Tables a DevCarl CMS site always has. */
    private const REQUIRED_TABLES = ['pm_lang', 'pm_page', 'pm_text', 'pm_user', 'pm_widget'];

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
     * Opens the site installed at a path.
     *
     * @throws RuntimeException With the reason as message: no_folder, no_config, no_database,
     *                          database_unreachable, not_devcarl, multiresorts_site, already_version_8, same_site.
     */
    public static function open(string $path, string $currentRoot = ''): self
    {
        $root = rtrim(str_replace('\\', '/', trim($path)), '/') . '/';
        if ($root === '/' || !is_dir($root)) {
            throw new RuntimeException('no_folder');
        }
        if ($currentRoot !== '' && realpath($root) === realpath($currentRoot)) {
            throw new RuntimeException('same_site');
        }
        $file = self::configFile($root);
        if ($file === null) {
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
        $source = new self($db, $root, $settings);
        foreach (self::REQUIRED_TABLES as $table) {
            if (!$source->hasTable($table)) {
                throw new RuntimeException('not_devcarl');
            }
        }
        // A Panda Multi Resorts site has its own import, which also takes its hotels and bookings.
        if ($source->hasTable('pm_hotel') && $source->hasTable('pm_booking')) {
            throw new RuntimeException('multiresorts_site');
        }
        // A site of version 8 has the tables of its extensions and of its options.
        if ($source->hasTable('pm_extension') || $source->hasTable('pm_option')) {
            throw new RuntimeException('already_version_8');
        }

        return $source;
    }

    /**
     * The configuration file of a site, or null.
     */
    public static function configFile(string $root): ?string
    {
        foreach (['config/config.php', 'common/config.php'] as $relative) {
            $file = rtrim($root, '/') . '/' . $relative;
            if (is_file($file) && is_readable($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Folders next to this site, and the web folders inside them, that hold a
     * DevCarl CMS site other than this one: the old site is often there.
     *
     * @return string[] Paths, with a trailing slash.
     */
    public static function candidates(string $currentRoot): array
    {
        $current = realpath($currentRoot);
        $parent = $current !== false ? dirname($current) : '';
        if ($parent === '' || !is_dir($parent)) {
            return [];
        }
        $found = [];
        foreach (array_merge([$parent], glob($parent . '/*', GLOB_ONLYDIR) ?: []) as $folder) {
            foreach (['', '/httpdocs', '/public_html', '/www', '/htdocs'] as $web) {
                $root = realpath($folder . $web);
                if ($root === false || $root === $current || isset($found[$root])) {
                    continue;
                }
                // A site of version 8 has the file of its version.
                if (self::configFile($root) !== null && is_dir($root . '/templates') && (is_dir($root . '/public/medias') || is_dir($root . '/medias'))
                    && !is_file($root . '/common/core/Version.php')) {
                    $found[$root] = str_replace('\\', '/', $root) . '/';
                }
            }
        }
        ksort($found);

        return array_values($found);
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
            $full = (string) self::literal($name);
            $key = strpos($full, 'PMS_') === 0 ? substr($full, 4) : $full;
            // The prefixed name wins over an old one left in the file.
            if (!isset($settings[$key]) || strpos($full, 'PMS_') === 0) {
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
     * The settings of the old site (names without the PMS_ prefix). Never shown: they hold secrets.
     *
     * @return array<string,string>
     */
    public function settings(): array
    {
        return $this->settings;
    }

    /**
     * Folder of the media of the old site (public/medias/, medias/ in older versions), or null.
     */
    public function mediaRoot(): ?string
    {
        foreach (['public/medias/', 'medias/'] as $relative) {
            if (is_dir($this->root . $relative)) {
                return $this->root . $relative;
            }
        }

        return null;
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

    /**
     * @return string[]
     */
    public function columns(string $table): array
    {
        return array_keys($this->schema()[$table] ?? []);
    }

    /**
     * Rows of a table of the old site, in the order of their ids, when the table exists.
     *
     * @return array<int,array<string,mixed>>
     */
    public function rows(string $table): array
    {
        if (!$this->hasTable($table) || !preg_match('/^[a-z0-9_]+$/', $table)) {
            return [];
        }
        $order = array_values(array_intersect(['id', 'lang'], $this->columns($table)));
        $sql = 'SELECT * FROM `' . $table . '`' . ($order !== [] ? ' ORDER BY `' . implode('`, `', $order) . '`' : '');

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function count(string $table): int
    {
        return $this->hasTable($table) && preg_match('/^[a-z0-9_]+$/', $table) ? (int) $this->db->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() : 0;
    }
}
