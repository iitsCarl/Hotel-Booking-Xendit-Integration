<?php

namespace DevCarl\Common\Core\Extensions;

use PDO;
use DevCarl\Autoloader;
use DevCarl\Common\Utils\UrlUtils;

/**
 * Discovers the extensions installed under extensions/, keeps their state in
 * pm_extension and loads the enabled ones on each request.
 *
 * An extension whose files are newer than its database (different version)
 * is not loaded until an administrator applies its update.
 */
final class ExtensionManager
{
    public const STATUS_ENABLED = 'enabled';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_NOT_INSTALLED = 'not_installed';
    public const STATUS_UPDATE_REQUIRED = 'update_required';
    public const STATUS_INVALID = 'invalid';
    public const STATUS_FILES_MISSING = 'files_missing';
    public const STATUS_INCOMPATIBLE = 'incompatible';

    /** @var PDO|false */
    private $db;
    /** @var string */
    private $root;
    /** @var string Web directory where public/ of each loaded extension is linked. */
    private $publicRoot;
    /** @var array<string,Extension> */
    private $loaded = [];
    /** @var array<string,string> Extension name => ExtensionException reason. */
    private $bootIssues = [];
    /** @var ExtensionRegistry */
    private $registry;

    /**
     * @param PDO|false $db
     * @param string|null $root Extensions directory, extensions/ by default.
     */
    public function __construct($db, ?string $root = null, ?string $publicRoot = null)
    {
        $this->db = $db;
        $this->root = rtrim(str_replace('\\', '/', $root ?? SYSBASE . 'extensions'), '/') . '/';
        $this->publicRoot = rtrim(str_replace('\\', '/', $publicRoot ?? SYSBASE . 'public/extensions'), '/') . '/';
        $this->registry = new ExtensionRegistry();
    }

    /**
     * Load the enabled extensions. Failures are logged and never interrupt the request.
     */
    public function boot(): void
    {
        foreach ($this->readStates() ?? [] as $name => $state) {
            if (!$state['enabled'] || isset($this->loaded[$name])) {
                continue;
            }

            try {
                $manifest = $this->readManifest($name);
                if ($manifest->version !== $state['version']) {
                    throw new ExtensionException(
                        ExtensionException::UPDATE_REQUIRED,
                        "Extension {$name} {$manifest->version} awaits its update from {$state['version']}."
                    );
                }
                $this->assertCompatible($manifest);
                $extension = $this->load($manifest);
                $this->activate($extension, $this->collectDeclarations($extension));
            } catch (\Throwable $exception) {
                $this->bootIssues[$name] = $exception instanceof ExtensionException
                    ? $exception->getReason()
                    : ExtensionException::CLASS_UNAVAILABLE;
                error_log('Extension not loaded: ' . $exception->getMessage());
            }
        }

        Hooks::attach($this->registry, $this->db);
    }

    /**
     * @return array<string,Extension> Loaded extensions, by name.
     */
    public function getLoaded(): array
    {
        return $this->loaded;
    }

    public function isLoaded(string $name): bool
    {
        return isset($this->loaded[$name]);
    }

    /**
     * Declarations of the loaded extensions.
     */
    public function getRegistry(): ExtensionRegistry
    {
        return $this->registry;
    }

    /**
     * @return array<string,string> Enabled extensions that could not be loaded => reason.
     */
    public function getBootIssues(): array
    {
        return $this->bootIssues;
    }

    /**
     * Enabled extensions whose files are newer than their database: they wait
     * for an administrator to apply their update, and are not loaded until then.
     *
     * @return array<string,array{title:string,version:string,installed:string}> By name.
     */
    public function pendingUpdates(): array
    {
        if (!in_array(ExtensionException::UPDATE_REQUIRED, $this->bootIssues, true)) {
            return [];
        }

        $states = $this->readStates() ?? [];
        $pending = [];
        foreach ($this->bootIssues as $name => $reason) {
            if ($reason !== ExtensionException::UPDATE_REQUIRED) {
                continue;
            }
            try {
                $manifest = $this->readManifest($name);
            } catch (ExtensionException $exception) {
                continue;
            }
            $pending[$name] = [
                'title' => $manifest->title !== '' ? $manifest->title : $name,
                'version' => $manifest->version,
                'installed' => (string) ($states[$name]['version'] ?? '')
            ];
        }

        return $pending;
    }

    /**
     * Whether the extension tables can be read.
     */
    public function isAvailable(): bool
    {
        return $this->readStates() !== null;
    }

    /**
     * Create the extension tables on installations that predate them.
     */
    public function ensureSchema(): bool
    {
        if (!$this->db instanceof PDO) {
            return false;
        }

        $statements = [
            'CREATE TABLE IF NOT EXISTS pm_extension('
            . '`name` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . '`version` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . '`enabled` tinyint NOT NULL DEFAULT 0,'
            . '`installed_at` int NOT NULL,'
            . '`updated_at` int NOT NULL,'
            . 'PRIMARY KEY (`name`)'
            . ') ENGINE=INNODB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS pm_migration('
            . '`scope` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . '`migration` varchar(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . '`applied_at` int NOT NULL,'
            . 'PRIMARY KEY (`scope`, `migration`)'
            . ') ENGINE=INNODB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS pm_option('
            . '`scope` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . '`name` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . '`value` mediumtext NOT NULL,'
            . '`updated_at` int NOT NULL,'
            . 'PRIMARY KEY (`scope`, `name`)'
            . ') ENGINE=INNODB DEFAULT CHARSET=utf8mb4'
        ];

        // Every table is created when missing; the tables of the extensions
        // themselves decide whether the extensions can be managed.
        foreach ($statements as $statement) {
            try {
                if ($this->db->exec($statement) === false) {
                    error_log('Unable to create an extension table.');
                }
            } catch (\PDOException $exception) {
                error_log('Unable to create an extension table: ' . $exception->getMessage());
            }
        }

        return $this->isAvailable();
    }

    /**
     * Describe every extension found on disk or recorded in the database.
     *
     * @return array<string,array{name:string,manifest:?ExtensionManifest,installed_version:?string,enabled:bool,status:string,reason:?string}>
     */
    public function listExtensions(): array
    {
        $states = $this->readStates() ?? [];
        $names = array_unique(array_merge($this->discoverNames(), array_keys($states)));
        sort($names, SORT_STRING);

        $extensions = [];
        foreach ($names as $name) {
            $state = $states[$name] ?? null;
            $manifest = null;
            $reason = null;

            if (!is_dir($this->root . $name)) {
                $status = self::STATUS_FILES_MISSING;
                $reason = ExtensionException::FILES_MISSING;
            } else {
                try {
                    $manifest = $this->readManifest($name);
                    if ($manifest->unmetRequirements() !== []) {
                        $status = self::STATUS_INCOMPATIBLE;
                        $reason = ExtensionException::INCOMPATIBLE;
                    } elseif ($state === null) {
                        $status = self::STATUS_NOT_INSTALLED;
                    } elseif ($state['version'] !== $manifest->version) {
                        $status = self::STATUS_UPDATE_REQUIRED;
                    } else {
                        $status = $state['enabled'] ? self::STATUS_ENABLED : self::STATUS_DISABLED;
                    }
                } catch (ExtensionException $exception) {
                    $status = self::STATUS_INVALID;
                    $reason = $exception->getReason();
                }
            }

            $extensions[$name] = [
                'name' => $name,
                'manifest' => $manifest,
                'installed_version' => $state['version'] ?? null,
                'enabled' => (bool) ($state['enabled'] ?? false),
                'status' => $status,
                'reason' => $reason
            ];
        }

        return $extensions;
    }

    /**
     * Install or upgrade an extension, then enable it.
     *
     * @throws ExtensionException
     */
    public function enable(string $name): void
    {
        $this->applyUpdate($name, true);
    }

    /**
     * Apply the pending migrations of an installed extension and record its new
     * version, keeping its enabled state.
     *
     * @throws ExtensionException
     */
    public function update(string $name): void
    {
        $this->applyUpdate($name, null);
    }

    /**
     * Stop loading an extension. Its data is kept.
     *
     * @throws ExtensionException
     */
    public function disable(string $name): void
    {
        $states = $this->requireStates();
        if (!isset($states[$name])) {
            throw new ExtensionException(ExtensionException::NOT_INSTALLED, "Extension {$name} is not installed.");
        }

        $this->writeState($name, $states[$name]['version'], false, true);
        unset($this->loaded[$name]);

        $link = $this->publicRoot . $name;
        if (is_link($link) && !@unlink($link)) {
            error_log("Unable to unpublish the public files of extension {$name}.");
        }
    }

    /**
     * @param bool|null $enabled New enabled state, or null to keep the current one.
     * @throws ExtensionException
     */
    private function applyUpdate(string $name, ?bool $enabled): void
    {
        if (!$this->ensureSchema()) {
            throw new ExtensionException(ExtensionException::STORAGE, 'The extension tables are unavailable.');
        }

        $states = $this->requireStates();
        $state = $states[$name] ?? null;
        if ($state === null && $enabled === null) {
            throw new ExtensionException(ExtensionException::NOT_INSTALLED, "Extension {$name} is not installed.");
        }

        $manifest = $this->readManifest($name);
        $this->assertCompatible($manifest);
        // Loading first validates the entry point and exposes the extension
        // classes to its migrations.
        $extension = $this->loaded[$name] ?? $this->load($manifest);
        $declarations = $this->collectDeclarations($extension);

        (new MigrationRunner($this->db))->run($name, $manifest->migrationsPath());

        $isEnabled = $enabled ?? (bool) $state['enabled'];
        $this->writeState($name, $manifest->version, $isEnabled, $state !== null);

        if ($isEnabled && !isset($this->loaded[$name])) {
            $this->activate($extension, $declarations);
            unset($this->bootIssues[$name]);
        }
    }

    /**
     * @throws ExtensionException
     */
    private function readManifest(string $name): ExtensionManifest
    {
        if (!preg_match(ExtensionManifest::NAME_PATTERN, $name)) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid extension name.');
        }
        if (!is_dir($this->root . $name)) {
            throw new ExtensionException(ExtensionException::FILES_MISSING, "The files of extension {$name} are missing.");
        }

        return ExtensionManifest::fromDirectory($this->root . $name);
    }

    /**
     * @throws ExtensionException
     */
    private function load(ExtensionManifest $manifest): Extension
    {
        $vendorAutoloader = $manifest->path . 'vendor/autoload.php';
        if (is_file($vendorAutoloader)) {
            require_once $vendorAutoloader;
        }

        Autoloader::addNamespace($manifest->namespacePrefix(), $manifest->sourcePath());

        $class = $manifest->className();
        if (!class_exists($class)) {
            throw new ExtensionException(ExtensionException::CLASS_UNAVAILABLE, "Class {$class} of extension {$manifest->name} is missing.");
        }
        if (!is_subclass_of($class, Extension::class)) {
            throw new ExtensionException(ExtensionException::CLASS_UNAVAILABLE, "Class {$class} must extend " . Extension::class . '.');
        }

        return new $class($manifest);
    }

    /**
     * Make a loaded extension part of the request: its declarations and its
     * templates/ directory, looked up after the active and default themes.
     */
    private function activate(Extension $extension, ExtensionRegistry $declarations): void
    {
        $manifest = $extension->getManifest();
        $this->registry->merge($declarations);
        if (is_dir($manifest->templatesPath())) {
            UrlUtils::addExtensionTemplateRoot($manifest->templatesPath());
        }
        if (is_dir($manifest->adminPath() . 'modules')) {
            Autoloader::addAdminModuleRoot($manifest->adminPath() . 'modules');
        }
        $this->publish($manifest);
        $this->loaded[$manifest->name] = $extension;
    }

    /**
     * Expose the public/ directory of an extension at /extensions/{name}/
     * through a symbolic link in the web root, like the theme assets.
     */
    private function publish(ExtensionManifest $manifest): void
    {
        $source = realpath($manifest->path . 'public');
        if ($source === false || !is_dir($source)) {
            return;
        }

        $link = $this->publicRoot . $manifest->name;
        if (is_link($link) && realpath($link) === $source) {
            return;
        }
        if (!is_dir($this->publicRoot) && !@mkdir($this->publicRoot, 0755)) {
            error_log('Unable to create the public directory of the extensions.');
            return;
        }
        if (is_link($link) && !@unlink($link)) {
            error_log("Unable to replace the public link of extension {$manifest->name}.");
            return;
        }
        if (file_exists($link)) {
            error_log("The public path of extension {$manifest->name} is not a symbolic link.");
            return;
        }
        if (!@symlink($source, $link)) {
            error_log("Unable to publish the public files of extension {$manifest->name}.");
            return;
        }

        // Apache SymLinksIfOwnerMatch compares the owners of the link and of
        // its target, e.g. when the link is created by root from the command line.
        if (function_exists('lchown') && function_exists('posix_geteuid') && posix_geteuid() === 0) {
            @lchown($link, (int) fileowner($source));
        }
    }

    /**
     * @throws ExtensionException When the running DevCarl CMS or PHP version is not supported.
     */
    private function assertCompatible(ExtensionManifest $manifest): void
    {
        $unmet = $manifest->unmetRequirements();
        if ($unmet !== []) {
            $details = [];
            foreach ($unmet as $platform => $constraint) {
                $details[] = $platform . ' ' . $constraint;
            }
            throw new ExtensionException(
                ExtensionException::INCOMPATIBLE,
                "Extension {$manifest->name} requires " . implode(', ', $details) . '.'
            );
        }
    }

    /**
     * Run the registration of an extension in its own registry, so that a
     * failing extension leaves no partial declaration behind.
     *
     * @throws ExtensionException
     */
    private function collectDeclarations(Extension $extension): ExtensionRegistry
    {
        $name = $extension->getManifest()->name;
        $scoped = $this->registry->forExtension($name);
        try {
            $extension->register($scoped);
        } catch (\Throwable $exception) {
            throw new ExtensionException(
                ExtensionException::REGISTRATION,
                "Extension {$name} failed to register: " . $exception->getMessage(),
                $exception
            );
        }

        return $scoped;
    }

    /**
     * @return string[] Names of the directories that may hold an extension.
     */
    private function discoverNames(): array
    {
        if (!is_dir($this->root)) {
            return [];
        }

        $names = [];
        foreach (scandir($this->root) ?: [] as $entry) {
            if ($entry[0] !== '.' && is_dir($this->root . $entry)) {
                $names[] = $entry;
            }
        }

        return $names;
    }

    /**
     * @return array<string,array{version:string,enabled:bool}>|null Null when the table is unavailable.
     */
    private function readStates(): ?array
    {
        if (!$this->db instanceof PDO) {
            return null;
        }

        try {
            $result = $this->db->query('SELECT name, version, enabled FROM pm_extension');
            $rows = $result !== false ? $result->fetchAll(PDO::FETCH_ASSOC) : false;
        } catch (\PDOException $exception) {
            $rows = false;
        }
        if (!is_array($rows)) {
            return null;
        }

        $states = [];
        foreach ($rows as $row) {
            $name = (string) ($row['name'] ?? '');
            if (preg_match(ExtensionManifest::NAME_PATTERN, $name)) {
                $states[$name] = [
                    'version' => (string) ($row['version'] ?? ''),
                    'enabled' => (int) ($row['enabled'] ?? 0) === 1
                ];
            }
        }

        return $states;
    }

    /**
     * @throws ExtensionException
     */
    private function requireStates(): array
    {
        $states = $this->readStates();
        if ($states === null) {
            throw new ExtensionException(ExtensionException::STORAGE, 'The extension tables are unavailable.');
        }

        return $states;
    }

    /**
     * @throws ExtensionException
     */
    private function writeState(string $name, string $version, bool $enabled, bool $exists): void
    {
        $params = [
            ':name' => $name,
            ':version' => $version,
            ':enabled' => $enabled ? 1 : 0,
            ':updated_at' => time()
        ];
        if ($exists) {
            $sql = 'UPDATE pm_extension SET version = :version, enabled = :enabled, updated_at = :updated_at WHERE name = :name';
        } else {
            // Native prepared statements do not accept a repeated placeholder.
            $sql = 'INSERT INTO pm_extension (name, version, enabled, installed_at, updated_at)'
                . ' VALUES (:name, :version, :enabled, :installed_at, :updated_at)';
            $params[':installed_at'] = $params[':updated_at'];
        }

        try {
            $statement = $this->db->prepare($sql);
            $saved = $statement !== false && $statement->execute($params);
        } catch (\PDOException $exception) {
            $saved = false;
        }

        if (!$saved) {
            throw new ExtensionException(ExtensionException::STORAGE, "Unable to save the state of extension {$name}.");
        }
    }
}
