<?php

namespace DevCarl\Common\Core\Extensions;

use DevCarl\Common\Core\Version;

/**
 * Validated description of an extension, read from extensions/{name}/extension.json.
 *
 * The directory name is the extension identifier. Its classes live under
 * extensions/{name}/src/ in the namespace DevCarl\Extensions\{StudlyName}\ and
 * its entry point is the class DevCarl\Extensions\{StudlyName}\Extension.
 */
final class ExtensionManifest
{
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{1,39}$/';
    public const VERSION_PATTERN = '/^\d{1,4}\.\d{1,4}\.\d{1,4}$/';

    /** @var string */
    public $name;
    /** @var string */
    public $title;
    /** @var string */
    public $description;
    /** @var string */
    public $version;
    /** @var string Absolute directory, with a trailing slash. */
    public $path;
    /** @var array<string,string> Platform ("devcarl" or "php") => version constraint. */
    public $requires;
    /**
     * Section of the extension in the administration menu: its title (plain
     * or a "[TEXT_KEY]"), its icon and the order of its modules. A menu entry
     * is a module name or a "[TEXT_KEY]" heading.
     *
     * @var array{title:string,icon:string,menu:string[]}
     */
    public $admin;
    /**
     * Whether the content the extension installs is written in several
     * languages: a site installed with it (a package) opens in them.
     *
     * @var bool
     */
    public $multilingual;

    public const ICON_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';
    public const MENU_ENTRY_PATTERN = '/^(?:[a-z][a-z0-9_]*|\[[A-Z0-9_]+\])$/';

    private const PLATFORMS = ['devcarl', 'php'];

    private function __construct(string $name, string $title, string $description, string $version, string $path, array $requires, array $admin, bool $multilingual)
    {
        $this->name = $name;
        $this->title = $title;
        $this->description = $description;
        $this->version = $version;
        $this->path = $path;
        $this->requires = $requires;
        $this->admin = $admin;
        $this->multilingual = $multilingual;
    }

    /**
     * @throws ExtensionException When the manifest is missing or invalid.
     */
    public static function fromDirectory(string $directory): self
    {
        $directory = rtrim(str_replace('\\', '/', $directory), '/');
        $name = basename($directory);
        if (!preg_match(self::NAME_PATTERN, $name)) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid extension directory name: ' . $name);
        }

        $file = $directory . '/extension.json';
        $json = is_file($file) ? file_get_contents($file) : false;
        if (!is_string($json)) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Missing extension.json for extension ' . $name);
        }

        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Unreadable extension.json for extension ' . $name);
        }

        if (($data['name'] ?? null) !== $name) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'The manifest name does not match the directory of extension ' . $name);
        }

        $version = $data['version'] ?? null;
        if (!is_string($version) || !preg_match(self::VERSION_PATTERN, $version)) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid version in the manifest of extension ' . $name);
        }

        $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
        if ($title === '' || mb_strlen($title) > 100) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid title in the manifest of extension ' . $name);
        }

        $description = $data['description'] ?? '';
        if (!is_string($description) || mb_strlen($description) > 500) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid description in the manifest of extension ' . $name);
        }

        $requires = $data['requires'] ?? [];
        if (!is_array($requires)) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid requirements in the manifest of extension ' . $name);
        }
        foreach ($requires as $platform => $constraint) {
            if (
                !in_array($platform, self::PLATFORMS, true)
                || !is_string($constraint)
                || !VersionConstraint::isValid($constraint)
            ) {
                throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid requirement in the manifest of extension ' . $name);
            }
        }

        $admin = $data['admin'] ?? [];
        $menuTitle = is_array($admin) ? ($admin['title'] ?? $title) : null;
        $icon = is_array($admin) ? ($admin['icon'] ?? 'puzzle-piece') : null;
        $menu = is_array($admin) ? ($admin['menu'] ?? []) : null;
        if (
            !is_string($menuTitle) || trim($menuTitle) === '' || mb_strlen($menuTitle) > 100
            || !is_string($icon) || strlen($icon) > 40 || !preg_match(self::ICON_PATTERN, $icon)
            || !is_array($menu) || !array_is_list($menu) || count($menu) > 200
        ) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid administration menu in the manifest of extension ' . $name);
        }
        foreach ($menu as $entry) {
            if (!is_string($entry) || strlen($entry) > 64 || !preg_match(self::MENU_ENTRY_PATTERN, $entry)) {
                throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid administration menu entry in the manifest of extension ' . $name);
            }
        }

        $multilingual = $data['multilingual'] ?? false;
        if (!is_bool($multilingual)) {
            throw new ExtensionException(ExtensionException::MANIFEST, 'Invalid multilingual flag in the manifest of extension ' . $name);
        }

        return new self($name, $title, trim($description), $version, $directory . '/', $requires, [
            'title' => trim($menuTitle),
            'icon' => $icon,
            'menu' => $menu
        ], $multilingual);
    }

    /**
     * Requirements that the running platform does not meet.
     *
     * @return array<string,string> Platform => required constraint.
     */
    public function unmetRequirements(string $coreVersion = Version::CORE, string $phpVersion = PHP_VERSION): array
    {
        $installed = ['devcarl' => $coreVersion, 'php' => $phpVersion];
        $unmet = [];
        foreach ($this->requires as $platform => $constraint) {
            if (!VersionConstraint::satisfies($installed[$platform], $constraint)) {
                $unmet[$platform] = $constraint;
            }
        }

        return $unmet;
    }

    /**
     * Namespace prefix relative to "DevCarl\", as expected by the autoloader.
     */
    public function namespacePrefix(): string
    {
        return 'Extensions\\' . str_replace(' ', '', ucwords(str_replace('_', ' ', $this->name))) . '\\';
    }

    public function className(): string
    {
        return 'DevCarl\\' . $this->namespacePrefix() . 'Extension';
    }

    public function sourcePath(): string
    {
        return $this->path . 'src/';
    }

    public function migrationsPath(): string
    {
        return $this->path . 'migrations/';
    }

    /**
     * Administration directory: modules/ (like admin/modules/) and langs/ (like admin/includes/langs/).
     */
    public function adminPath(): string
    {
        return $this->path . 'admin/';
    }

    /**
     * Directory organised like a theme (views/, views/partials/...).
     */
    public function templatesPath(): string
    {
        return $this->path . 'templates/';
    }
}
