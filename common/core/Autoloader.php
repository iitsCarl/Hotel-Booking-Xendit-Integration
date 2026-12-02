<?php

namespace DevCarl;

/**
 * Autoloader class for automatically including PHP files based on class names and namespaces.
 */
class Autoloader
{
    /**
     * Array of class prefixes mapped to base directories.
     * 
     * @var array
     */
    protected static $prefixes = [];

    /**
     * Administration module directories of the loaded extensions.
     *
     * @var string[]
     */
    protected static $adminModuleRoots = [];

    /**
     * Registers the autoloader function with spl_autoload_register.
     * This method sets the namespace prefixes and their corresponding directory paths.
     *
     * @return void
     */
    public static function register(): void
    {
        self::$prefixes = [
            'Common\\Core\\' => __DIR__ . '/../../common/core/',
            'Common\\Utils\\' => __DIR__ . '/../../common/utils/',
            'Common\\Models\\' => __DIR__ . '/../../common/models/',
            'Common\\Services\\' => __DIR__ . '/../../common/services/',
            'Core\\Services\\' => __DIR__ . '/../../core/services/',
            'Core\\' => __DIR__ . '/../../core/',
            'Services\\' => __DIR__ . '/../../services/',
            'Controllers\\' => __DIR__ . '/../../controllers/',
            'Models\\DTO\\' => __DIR__ . '/../../models/dto/',
            'Models\\' => __DIR__ . '/../../models/',
            'Admin\\Core\\' => __DIR__ . '/../../' . PMS_ADMIN_FOLDER . '/core/',
            'Admin\\Controllers\\' => __DIR__ . '/../../' . PMS_ADMIN_FOLDER . '/controllers/',
            'Admin\\Models\\' => __DIR__ . '/../../' . PMS_ADMIN_FOLDER . '/models/',
            'Admin\\Services\\' => __DIR__ . '/../../' . PMS_ADMIN_FOLDER . '/services/',
            'Setup\\Controllers\\' => __DIR__ . '/../../setup/controllers/'
        ];

        spl_autoload_register([self::class, 'autoload']);
    }

    /**
     * Map an additional namespace prefix, relative to "DevCarl\", to a directory.
     * Used by the extension manager to expose the sources of enabled extensions.
     *
     * @param string $prefix Namespace prefix without the "DevCarl\" root, e.g. "Extensions\Hello\".
     * @param string $baseDir Directory containing the classes of this prefix.
     * @return void
     */
    public static function addNamespace(string $prefix, string $baseDir): void
    {
        $prefix = trim($prefix, '\\') . '\\';
        if (!preg_match('/^(?:[A-Z][A-Za-z0-9]*\\\\)+$/', $prefix) || isset(self::$prefixes[$prefix])) {
            return;
        }

        self::$prefixes[$prefix] = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';
    }

    /**
     * Add a directory holding administration modules of an extension, searched
     * after the core admin modules for "Admin\Modules\{Module}\{Type}\" classes.
     *
     * @param string $directory Modules directory, e.g. extensions/hello/admin/modules.
     * @return void
     */
    public static function addAdminModuleRoot(string $directory): void
    {
        $directory = rtrim(str_replace('\\', '/', $directory), '/') . '/';
        if (!in_array($directory, self::$adminModuleRoots, true)) {
            self::$adminModuleRoots[] = $directory;
        }
    }

    /**
     * Autoload function that loads the appropriate PHP file based on the class name and namespace.
     * Removes the "DevCarl" namespace from the class name and looks for the file in the corresponding directory.
     *
     * @param string $class The fully qualified class name.
     * @return void
     */
    protected static function autoload(string $class): void
    {
        if (strpos($class, __NAMESPACE__ . '\\') !== 0) {
            return;
        }

        $class = str_replace(__NAMESPACE__ . '\\', '', $class);

        foreach (self::$prefixes as $prefix => $base_dir) {
            if (strpos($class, $prefix) === 0) {
                $relative_class = substr($class, strlen($prefix));
                $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

                if (file_exists($file)) {
                    require_once $file;
                    return;
                }
            }
        }

        self::loadAdminModuleClass($class);
    }

    /**
     * Loads admin module class files dynamically from the admin modules directory.
     * This method handles classes under "Admin\\Modules" and tries to resolve the file path based on
     * the module and its type (e.g., Controllers, Models, etc.), allowing modular loading.
     *
     * @param string $class The fully qualified class name.
     * @return void
     */
    protected static function loadAdminModuleClass(string $class): void
    {
        if (strpos($class, 'Admin\\Modules\\') === 0) {
            $parts = explode('\\', $class);
            $module = $parts[2] ?? null; // Get the module name
            $type = $parts[3] ?? null;   // Get the type (e.g., Controllers, Models)

            if ($module && $type) {
                $relative_class = substr($class, strlen("Admin\\Modules\\$module\\$type\\"));
                $path = strtolower($module) . '/' . strtolower($type) . '/' . str_replace('\\', '/', $relative_class) . '.php';
                $file = __DIR__ . '/../../' . PMS_ADMIN_FOLDER . '/modules/' . $path;

                // Check if the file exists
                if (file_exists($file)) {
                    require_once $file;
                    return;
                }

                // Modules shipped by the loaded extensions
                foreach (self::$adminModuleRoots as $root) {
                    if (file_exists($root . $path)) {
                        require_once $root . $path;
                        return;
                    }
                }

                // Try loading from a fallback (e.g., a "default" controller/model)
                self::loadFromFallback($module, $type, $relative_class);
            }
        }
    }

    /**
     * Attempts to load a class from a fallback directory in case it does not exist in the specific module.
     *
     * @param string $module The module name.
     * @param string $type The class type (e.g., Controllers, Models).
     * @param string $relative_class The relative class name to be loaded.
     * @return void
     */
    protected static function loadFromFallback(string $module, string $type, string $relative_class): void
    {
        // Define fallback directories (e.g., for shared controllers/models between modules)
        $fallbackPath = __DIR__ . '/../../' . PMS_ADMIN_FOLDER . '/modules/default/' . strtolower($type) . '/' . str_replace('\\', '/', $relative_class) . '.php';

        if (file_exists($fallbackPath)) {
            require_once $fallbackPath;
        }
    }
}

Autoloader::register();
