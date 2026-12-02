<?php

namespace DevCarl\Admin\Models;

use DevCarl\Admin\Core\Helpers;
use DevCarl\Admin\Models\Module;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Utils\DbUtils;
use \DOMDocument;
use DevCarl\Common\Services\Ownership;

class AdminContext
{
    protected $pms_db;

    private static $instance = null;
    private $langManager;

    public $texts = [];
    /** @var array<string,Module> Visible modules by name, in the order of the menu. */
    public $modules = [];
    /**
     * Sections of the administration menu: the core modules, then one per
     * extension. An item is a Module or a heading (['heading' => title]).
     *
     * @var array<int,array{id:string,title:string,icon:string,extension:?string,items:array}>
     */
    public $menu = [];
    public $currModule;
    public $languages;
    public $permissions = [];
    public $addAllowed = false;
    public $editAllowed = false;
    public $deleteAllowed = false;
    public $publishAllowed = false;
    public $uploadAllowed = false;
    public $viewAllowed = false;
    /**
     * Whether the form of the module goes back to a list. A module of a single item, whose list opens its form (the
     * property of a site of one hotel, for an extension), turns it off: its form then offers neither "Back to list"
     * nor "Save and exit", and its Save button shows on every screen.
     */
    public $listAllowed = true;
    public $noAccess = true;
    public $allAccess = false;
    public $allowableExts = [];
    /**
     * Enabled extensions whose new files wait for an administrator to apply
     * their update (ExtensionManager::pendingUpdates()), shown on every screen.
     *
     * @var array<string,array{title:string,version:string,installed:string}>
     */
    public $pendingUpdates = [];
    /** @var \DevCarl\Common\Core\Extensions\Extension[] Loaded extensions, whose admin/ directory adds modules and texts. */
    private $extensions = [];
    /** @var array<string,string> Module name => directory of the module found first. */
    private $scannedModules = [];

    /** Order of the core modules in the menu. */
    private const CORE_MENU_FILE = '/modules/menu.json';

    /** Roles that see every item, whatever its "users" column. */
    public const ALL_ITEMS_ROLES = ['administrator', 'manager', 'editor'];

    /**
     * AdminContext constructor. Initializes the class and loads texts and modules.
     *
     * @param object $db Database connection object.
     * @param ExtensionManager|null $extensionManager Extensions loaded for the request.
     *
     */
    private function __construct($db, $langManager, $installed = true, $extensionManager = null)
    {
        $this->pms_db = $db;
        if ($extensionManager instanceof ExtensionManager) {
            $this->extensions = array_values($extensionManager->getLoaded());
            $this->pendingUpdates = $extensionManager->pendingUpdates();
        }
        if(!defined('PMS_ADMIN_LANG_FILE')) define('PMS_ADMIN_LANG_FILE', 'en.ini');
        $this->loadTexts();

        if(!$installed) return;

        if(isset($_SESSION['user'])) $this->loadModules();
        $this->setAllowableExts();
        $this->langManager = $langManager;
        $this->languages = $this->langManager->getLanguagesWithImages();
    }

    /**
     * Get the singleton instance of AdminContext.
     *
     * @param object|null $db Database connection object (required for the first instance).
     *
     * @return self The singleton instance of AdminContext.
     * @throws \Exception If the database connection is not provided for the first instance.
     */
    public static function get($db = null, $langManager = null, $installed = true, $extensionManager = null)
    {
        if (self::$instance === null) {
            if ($db === null) {
                throw new \Exception("Database connection is required for the first instance of AdminContext.");
            }
            if ($langManager === null) {
                throw new \Exception("langManager is required for the first instance of AdminContext.");
            }
            self::$instance = new self($db, $langManager, $installed, $extensionManager);
        }
        return self::$instance;
    }

    /**
     * Load the texts for the admin interface.
     *
     */
    private function loadTexts()
    {
        $texts = [];
        $filename = basename((string) PMS_ADMIN_LANG_FILE);
        if (!preg_match('/^[a-z]{2}\.ini$/i', $filename)) {
            $filename = 'en.ini';
        }

        if (ADMIN) {
            $texts = $this->readTextFile(SYSBASE . PMS_ADMIN_FOLDER . '/includes/langs', $filename);

            // Extension texts complete the core texts without replacing them;
            // English is used when an extension lacks the admin language.
            foreach ($this->extensions as $extension) {
                $languageRoot = $extension->getManifest()->adminPath() . 'langs';
                $extensionTexts = $this->readTextFile($languageRoot, $filename);
                if ($extensionTexts === [] && $filename !== 'en.ini') {
                    $extensionTexts = $this->readTextFile($languageRoot, 'en.ini');
                }
                $texts += $extensionTexts;
            }
        }

        $this->texts = $texts;
    }

    /**
     * @return array<string,string> Texts of a language file, empty when missing or unreadable.
     */
    private function readTextFile($languageRoot, $filename)
    {
        $languageRoot = realpath($languageRoot);
        $languageFile = $languageRoot === false ? false : realpath($languageRoot . '/' . $filename);
        if (
            $languageFile === false
            || strpos($languageFile, $languageRoot . DIRECTORY_SEPARATOR) !== 0
            || !is_file($languageFile)
        ) {
            return [];
        }

        $parsed = parse_ini_file($languageFile, false, INI_SCANNER_RAW);
        if (!is_array($parsed)) {
            error_log('Unable to parse the admin language file: ' . $languageFile);
            return [];
        }

        return array_map(static function ($text) {
            return str_replace('\\"', '"', (string) $text);
        }, $parsed);
    }

    /**
     * Load the modules available for the current admin session.
     *
     */
    private function loadModules()
    {
        $modules = $this->discoverModules();
        $this->modules = $modules;
        $moduleName = is_string($_GET['module'] ?? null)
            && preg_match('/^[a-z][a-z0-9_]*$/i', $_GET['module'])
            ? strtolower($_GET['module'])
            : null;

        if ($moduleName && isset($modules[$moduleName])) {
            $this->currModule = $modules[$moduleName];
        }
        if ($this->currModule instanceof Module) {
            $this->currModule->classname = 'active';
        }
    }

    /**
     * Modules of the core and of the loaded extensions (admin/modules/ of each
     * extension) visible to the current role, keyed by name in the order of
     * the menu, which is built at the same time. An extension module cannot
     * take the name of a module already found.
     *
     * @return array<string,Module>
     */
    public function discoverModules()
    {
        $this->scannedModules = [];
        $sections = [[
            'id' => 'core',
            'title' => (string) ($this->texts['MODULES'] ?? 'Modules'),
            'icon' => 'grid-3',
            'extension' => null,
            'order' => $this->coreMenuOrder(),
            'modules' => $this->getModules(PMS_ADMIN_FOLDER . '/modules')
        ]];

        foreach ($this->extensions as $extension) {
            $manifest = $extension->getManifest();
            $root = $manifest->adminPath() . 'modules';
            if (!is_dir($root)) {
                continue;
            }
            $extensionModules = $this->getModules($root, [], $root);
            foreach ($extensionModules as $module) {
                $module->extension = $manifest->name;
            }
            $sections[] = [
                'id' => 'extension-' . $manifest->name,
                'title' => Helpers::getTranslation($manifest->admin['title'], $this->texts),
                'icon' => $manifest->admin['icon'],
                'extension' => $manifest->name,
                'order' => $manifest->admin['menu'],
                'modules' => $extensionModules
            ];
        }

        $modules = [];
        $this->menu = [];
        foreach ($sections as $section) {
            $items = $this->menuItems($section['modules'], $section['order']);
            foreach ($items as $item) {
                if ($item instanceof Module) {
                    $modules[$item->name] = $item;
                }
            }
            if ($section['modules'] !== []) {
                unset($section['order'], $section['modules']);
                $this->menu[] = $section + ['items' => $items];
            }
        }

        return $modules;
    }

    /**
     * Menu items of a section: the modules in the order of the list, a
     * "[TEXT_KEY]" entry opening a heading, then the modules missing from the
     * list by index and title. A heading without visible module is dropped.
     *
     * @param array<string,Module> $modules
     * @param string[] $order Module names and "[TEXT_KEY]" headings.
     * @return array<int,Module|array{heading:string}>
     */
    private function menuItems(array $modules, array $order)
    {
        $items = [];
        $placed = [];
        $heading = null;
        foreach ($order as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            if (preg_match('/^\[[A-Z0-9_]+\]$/', $entry)) {
                $heading = Helpers::getTranslation($entry, $this->texts);
            } elseif (isset($modules[$entry]) && !isset($placed[$entry])) {
                if ($heading !== null) {
                    $items[] = ['heading' => $heading];
                    $heading = null;
                }
                $items[] = $modules[$entry];
                $placed[$entry] = true;
            }
        }

        $unlisted = array_diff_key($modules, $placed);
        uasort($unlisted, static function (Module $a, Module $b) {
            $indexA = $a->index === '' ? INF : (float) $a->index;
            $indexB = $b->index === '' ? INF : (float) $b->index;
            return ($indexA <=> $indexB) ?: strnatcasecmp((string) $a->title, (string) $b->title);
        });

        return array_merge($items, array_values($unlisted));
    }

    /**
     * Order of the core modules (admin/modules/menu.json), empty when the
     * file is missing or invalid.
     *
     * @return string[]
     */
    private function coreMenuOrder()
    {
        $file = SYSBASE . PMS_ADMIN_FOLDER . self::CORE_MENU_FILE;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $order = is_array($data) ? ($data['menu'] ?? null) : null;
        if (!is_array($order)) {
            if (is_file($file)) {
                error_log('Ignoring an invalid administration menu order: ' . $file);
            }
            return [];
        }

        return array_values(array_filter($order, static function ($entry) {
            return is_string($entry) && preg_match('/^(?:[a-z][a-z0-9_]*|\[[A-Z0-9_]+\])$/', $entry);
        }));
    }

    /**
     * Recursively retrieve modules from the specified directory.
     *
     * @param string $dir The directory path to scan for modules, relative to
     *                    the site root, or absolute when $root is given.
     * @param array $modules The array to collect modules, keyed by name.
     * @param string|null $root Modules directory of an extension; the core
     *                          admin modules directory when null.
     *
     * @return array The array of loaded modules.
     */
    public function getModules($dir, $modules = array(), $root = null) {
        $modulesRoot = realpath($root ?? SYSBASE . PMS_ADMIN_FOLDER . '/modules');
        $realdir = realpath($root !== null ? (string) $dir : SYSBASE . trim((string) $dir, '/'));
        if (
            $modulesRoot === false
            || $realdir === false
            || ($realdir !== $modulesRoot && strpos($realdir, $modulesRoot . DIRECTORY_SEPARATOR) !== 0)
            || !is_dir($realdir)
        ) {
            return $modules;
        }

        $rep = opendir($realdir);
        if ($rep === false) {
            error_log('Unable to open an administration module directory.');
            return $modules;
        }

        while (($entry = readdir($rep)) !== false) {
            if (is_dir($realdir . '/' . $entry) && $entry != '.' && $entry != '..' && substr($entry, 0, 1) != '.') {
                $modules = $this->getModules($dir . '/' . $entry, $modules, $root);
            } else {
                if (is_file($realdir . '/' . $entry) && $entry == 'config.xml') {

                    $dom = new DOMDocument();
                    $previousErrors = libxml_use_internal_errors(true);
                    $loaded = $dom->load($realdir . '/config.xml', LIBXML_NONET | LIBXML_NOBLANKS);
                    $valid = $loaded && $dom->schemaValidate(__DIR__ . '/../includes/config.xsd');
                    libxml_clear_errors();
                    libxml_use_internal_errors($previousErrors);
                    if (!$valid) {
                        error_log('Ignoring an invalid administration module configuration.');
                        continue;
                    }

                    $moduleDom = $dom->getElementsByTagName('module')->item(0);
                    if (!$moduleDom) {
                        continue;
                    }

                    $index = trim($moduleDom->getAttribute('index'));
                    $name = trim($moduleDom->getAttribute('name'));
                    // The index is optional: menu.json and the extension
                    // manifests order the menu.
                    if (
                        ($index !== '' && !preg_match('/^\d+(?:\.\d+)?$/', $index))
                        || !preg_match('/^[a-z][a-z0-9_]*$/', $name)
                    ) {
                        error_log('Ignoring an administration module with invalid identifiers.');
                        continue;
                    }
                    // Module names name tables and media folders: an extension
                    // never takes over a module.
                    $claimedBy = $this->scannedModules[$name] ?? null;
                    if ($root !== null && $claimedBy !== null && $claimedBy !== $realdir) {
                        error_log(sprintf(
                            'Ignoring the administration module "%s" of %s: its name is already used.',
                            $name,
                            $realdir
                        ));
                        continue;
                    }
                    $this->scannedModules[$name] = $realdir;
                    $title = Helpers::getTranslation($moduleDom->getAttribute('title'), $this->texts);
                    $multi = $moduleDom->getAttribute('multi');
                    $library = $moduleDom->getAttribute('library');
                    $dashboard = $moduleDom->getAttribute('dashboard');
                    $ranking = $moduleDom->getAttribute('ranking');
                    $home = $moduleDom->getAttribute('home');
                    $main = $moduleDom->getAttribute('main');
                    $validation = $moduleDom->getAttribute('validation');
                    $dates = $moduleDom->getAttribute('dates');
                    $release = $moduleDom->getAttribute('release');
                    $icon = $moduleDom->getAttribute('icon');
                    $editorType = $moduleDom->getAttribute('editorType');

                    // Medias
                    $medias = $moduleDom->getElementsByTagName('medias')->item(0);
                    $max_medias = $medias->getAttribute('max');
                    $medias_multi = $medias->getAttribute('multi');
                    $resizing = $medias->getAttribute('resizing');

                    $big = $medias->getElementsByTagName('big')->item(0);
                    $max_w_big = $big->getAttribute('maxw');
                    $max_h_big = $big->getAttribute('maxh');

                    $medium = $medias->getElementsByTagName('medium')->item(0);
                    $max_w_medium = $medium->getAttribute('maxw');
                    $max_h_medium = $medium->getAttribute('maxh');

                    $small = $medias->getElementsByTagName('small')->item(0);
                    $max_w_small = $small->getAttribute('maxw');
                    $max_h_small = $small->getAttribute('maxh');

                    // Permissions
                    $permissions = [];
                    $usersDom = $moduleDom->getElementsByTagName('user');
                    foreach ($usersDom as $user) {
                        $type = $user->getAttribute('type');
                        $permissions[$type] = array_values(array_intersect(
                            explode(',', str_replace(' ', '', $user->getAttribute('permissions'))),
                            ['all', 'add', 'edit', 'delete', 'no_access', 'publish', 'upload', 'view']
                        ));
                    }
                    $rights = $permissions[$_SESSION['user']['type']] ?? null;
                    if(is_array($rights) && !in_array("no_access", $rights) && !empty($permissions)){

                        $modules[$name] = new Module(
                            $name, $title, $realdir, $multi, $ranking, $home, $main, $validation, $dates, $release, $library,
                            $dashboard, $max_medias, $medias_multi, $resizing, $max_w_big, $max_h_big, $max_w_medium, $max_h_medium,
                            $max_w_small, $max_h_small, $icon, $rights, $dom, $editorType
                        );
                        $modules[$name]->index = $index;
                    }
                }
            }
        }
        closedir($rep);
        return $modules;
    }

    /**
     * Set permissions based on the current module and user type.
     *
     */
    public function setPermissions()
    {
        $this->resetPermissions();

        if (!$this->currModule) {
            return false;
        }

        $permissions = $this->currModule->permissions;

        $this->addAllowed = in_array('all', $permissions) || in_array('add', $permissions);
        $this->editAllowed = in_array('all', $permissions) || in_array('edit', $permissions);
        $this->deleteAllowed = in_array('all', $permissions) || in_array('delete', $permissions);
        $this->publishAllowed = in_array('all', $permissions) || in_array('publish', $permissions);
        $this->uploadAllowed = in_array('all', $permissions) || in_array('upload', $permissions);
        $this->viewAllowed = in_array('all', $permissions) || in_array('view', $permissions);
        $this->allAccess = in_array('all', $permissions);
        $this->noAccess = in_array('no_access', $permissions);

        return !$this->noAccess;
    }

    /**
     * Return a module only when it is visible to the current role.
     */
    /**
     * SQL condition keeping the items of the current user: in a table with a
     * "users" column (comma-separated user ids), those naming the user; in a
     * table owned through a parent (ExtensionRegistry::adminOwnership()),
     * those whose parent the user owns. Empty when the role sees every item
     * or the table has no owners.
     *
     * @param \PDO $db
     * @param string $column Column of the owners, for a table with a users column named otherwise in the query.
     */
    public function ownerCondition($db, $table, $column = '`users`')
    {
        if (in_array($_SESSION['user']['type'] ?? '', self::ALL_ITEMS_ROLES, true)) {
            return '';
        }
        if ($column !== '`users`') {
            return DbUtils::dbColumnExists($db, $table, 'users')
                ? $column . ' REGEXP ' . $db->quote('(^|,)' . (int) ($_SESSION['user']['id'] ?? 0) . '(,|$)')
                : '';
        }

        return Ownership::condition($db, $table, (int) ($_SESSION['user']['id'] ?? 0));
    }

    /**
     * Whether the current user may act on an item of a table with a "users" column.
     *
     * @param \PDO $db
     */
    public function ownsItem($db, $table, $id)
    {
        $condition = $this->ownerCondition($db, $table);
        if ($condition === '') {
            return true;
        }
        $statement = $db->prepare('SELECT 1 FROM ' . DbUtils::quoteIdentifier($table) . ' WHERE `id` = :id AND ' . $condition . ' LIMIT 1');

        return $statement !== false && $statement->execute([':id' => (int) $id]) && $statement->fetchColumn() !== false;
    }

    public function getModule($name)
    {
        return is_string($name) ? ($this->modules[$name] ?? null) : null;
    }

    /**
     * Check a permission against the server-side module definition.
     */
    public function can($moduleName, $permission)
    {
        $module = $this->getModule($moduleName);
        if (!$module || !is_array($module->permissions)) {
            return false;
        }

        return in_array('all', $module->permissions, true)
            || in_array($permission, $module->permissions, true);
    }

    private function resetPermissions()
    {
        $this->addAllowed = false;
        $this->editAllowed = false;
        $this->deleteAllowed = false;
        $this->publishAllowed = false;
        $this->uploadAllowed = false;
        $this->viewAllowed = false;
        $this->allAccess = false;
        $this->noAccess = true;
    }

    /**
     * Set the allowable file extensions and their corresponding icons.
     *
     */
    public function setAllowableExts()
    {
        $this->allowableExts = array(
            'pdf' => 'file-pdf',
            'doc' => 'file-word',
            'docx' => 'file-word',
            'odt' => 'file-word',
            'xls' => 'file-excel',
            'xlsx' => 'file-excel',
            'ods' => 'file-excel',
            'ppt' => 'file-powerpoint',
            'pptx' => 'file-powerpoint',
            'odp' => 'file-powerpoint',
            'txt' => 'file-text',
            'csv' => 'file-csv',
            'jpg' => 'file-image',
            'jpeg' => 'file-image',
            'png' => 'file-image',
            'gif' => 'file-image',
            'webp' => 'file-image',
            'mp4' => 'file-video',
            'mov' => 'file-video',
            'webm' => 'file-video'
        );
    }
}
