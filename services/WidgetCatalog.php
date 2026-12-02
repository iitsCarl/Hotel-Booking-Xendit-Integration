<?php

namespace DevCarl\Services;

/**
 * Discovers widget templates and their optional theme metadata.
 *
 * Themes may provide a widget-catalog.php manifest. Themes without one remain
 * fully supported: their widget PHP files are discovered by directory scan.
 * The loaded extensions add the types they declare (ExtensionRegistry::widget()),
 * which a theme may override with a template of the same name.
 */
class WidgetCatalog
{
    /** @var array<string,array> Widget types of the loaded extensions. */
    private static $extensionTypes = [];

    private $rootPath;
    private $activeTemplate;
    private $types;
    private $activeManifest;
    private $assetPackages;

    public function __construct($rootPath = null, $activeTemplate = null)
    {
        $rootPath = is_string($rootPath) && $rootPath !== ''
            ? $rootPath
            : (defined('SYSBASE') ? SYSBASE : dirname(__DIR__) . DIRECTORY_SEPARATOR);
        $this->rootPath = rtrim($rootPath, '/\\') . DIRECTORY_SEPARATOR;

        $activeTemplate = is_string($activeTemplate) && preg_match('/^[a-z0-9_-]+$/i', $activeTemplate)
            ? $activeTemplate
            : (defined('PMS_TEMPLATE') && preg_match('/^[a-z0-9_-]+$/i', PMS_TEMPLATE) ? PMS_TEMPLATE : 'default');
        $this->activeTemplate = $activeTemplate;
    }

    /**
     * Widget types declared by the loaded extensions (ExtensionRegistry::getWidgetTypes()).
     *
     * @param array<string,array> $types Type => definition, with the extension name.
     */
    public static function useExtensionTypes(array $types)
    {
        self::$extensionTypes = [];
        foreach ($types as $type => $metadata) {
            if (
                is_string($type)
                && preg_match('/^[a-z0-9_-]+$/i', $type)
                && is_array($metadata)
                && is_string($metadata['extension'] ?? null)
                && preg_match('/^[a-z][a-z0-9_]{1,39}$/', $metadata['extension'])
            ) {
                self::$extensionTypes[$type] = $metadata;
            }
        }
    }

    /**
     * Return all usable widget types, respecting the front theme fallback.
     */
    public function getTypes()
    {
        if (is_array($this->types)) {
            return $this->types;
        }

        $types = [];
        foreach (self::$extensionTypes as $type => $metadata) {
            // No theme provides the template until one overrides it.
            $types[$type] = array_merge([
                'id' => $type,
                'label' => $this->humanize($type),
                'theme' => '',
                'extension' => $metadata['extension'],
                'assets' => [],
                'capabilities' => [],
                'allowed_slots' => [],
                'requirements' => [],
            ], $this->normalizeTypeMetadata(array_intersect_key($metadata, ['label' => 0, 'capabilities' => 0, 'allowed_slots' => 0])));
        }
        $themes = array_values(array_unique(['default', $this->activeTemplate]));
        foreach ($themes as $theme) {
            $scannedTypes = $this->scanWidgetDirectory($theme);
            foreach ($scannedTypes as $type) {
                if (isset($types[$type])) {
                    $types[$type]['theme'] = $theme;
                } else {
                    $types[$type] = [
                        'id' => $type,
                        'label' => $this->humanize($type),
                        'theme' => $theme,
                        'assets' => [],
                        'capabilities' => [],
                        'allowed_slots' => [],
                        'requirements' => [],
                    ];
                }
            }

            $manifest = $this->loadManifest($theme);
            foreach (($manifest['types'] ?? []) as $type => $metadata) {
                if (!isset($types[$type]) || !is_array($metadata)) {
                    continue;
                }

                $types[$type] = array_merge($types[$type], $this->normalizeTypeMetadata($metadata));
            }
        }

        ksort($types, SORT_NATURAL | SORT_FLAG_CASE);
        $this->types = $types;

        return $types;
    }

    public function getType($type)
    {
        $type = is_string($type) && preg_match('/^[a-z0-9_-]+$/i', $type) ? $type : '';
        $types = $this->getTypes();

        return $type !== '' && isset($types[$type]) ? $types[$type] : null;
    }

    /**
     * Return the capabilities declared for the active widget implementation.
     *
     * A custom template overriding a default widget without declaring metadata
     * remains unrestricted: its historical field usage cannot be inferred.
     */
    public function getCapabilitiesForType($type)
    {
        $metadata = $this->getActiveTypeMetadata($type);

        return $this->normalizeIdentifierList($metadata['capabilities'] ?? []);
    }

    /**
     * Return the slots explicitly allowed by the active widget implementation.
     * An empty list means that no restriction is known.
     */
    public function getAllowedSlotsForType($type)
    {
        $metadata = $this->getActiveTypeMetadata($type);

        return $this->normalizeIdentifierList($metadata['allowed_slots'] ?? []);
    }

    public function isSlotAllowed($type, $slot)
    {
        if (!$this->hasSlotManifest()) {
            return true;
        }
        if (!is_string($slot) || !preg_match('/^[a-z0-9_-]+$/i', $slot)) {
            return false;
        }

        $allowedSlots = $this->getAllowedSlotsForType($type);

        return $allowedSlots === [] || in_array($slot, $allowedSlots, true);
    }

    /**
     * Return slot metadata for the active theme.
     *
     * A custom theme without a manifest intentionally returns an empty array:
     * its available slots are unknown and the administration must not emit a
     * misleading warning for existing values.
     */
    public function getSlots()
    {
        $manifest = $this->getActiveManifest();
        if (!isset($manifest['slots']) || !is_array($manifest['slots'])) {
            return [];
        }

        $slots = [];
        if ($this->activeTemplate !== 'default' && !empty($manifest['inherit_default_slots'])) {
            $defaultManifest = $this->loadManifest('default');
            $slots = $this->normalizeSlots($defaultManifest['slots'] ?? []);
        }

        return array_replace($slots, $this->normalizeSlots($manifest['slots']));
    }

    public function hasSlotManifest()
    {
        $manifest = $this->getActiveManifest();

        return isset($manifest['slots']) && is_array($manifest['slots']);
    }

    /**
     * Return missing local files declared by a widget type.
     *
     * Missing requirements are informational only: legacy widgets and custom
     * site integrations remain selectable.
     */
    public function getMissingRequirements($type)
    {
        $metadata = $this->getType($type);
        if (is_array($metadata) && ($metadata['theme'] ?? 'default') !== 'default') {
            $activeTypes = $this->getActiveManifest()['types'] ?? [];
            $activeMetadata = is_array($activeTypes) && isset($activeTypes[$type]) && is_array($activeTypes[$type])
                ? $activeTypes[$type]
                : [];
            if (!array_key_exists('requirements', $activeMetadata)) {
                return [];
            }
        }
        $files = is_array($metadata) ? ($metadata['requirements']['files'] ?? []) : [];
        if (!is_array($files)) {
            return [];
        }

        $missing = [];
        foreach ($files as $file) {
            if (!is_string($file) || !preg_match('~^[a-z0-9_./-]+$~i', $file)) {
                continue;
            }
            $file = trim(str_replace('\\', '/', $file), '/');
            if ($file === '' || strpos('/' . $file . '/', '/../') !== false) {
                continue;
            }
            if (!is_file($this->rootPath . str_replace('/', DIRECTORY_SEPARATOR, $file))) {
                $missing[] = $file;
            }
        }

        return $missing;
    }

    /**
     * Resolve the CSS and JavaScript packages declared by a widget type.
     *
     * Local paths remain relative so the caller can prefix the current
     * DOCBASE. Absolute HTTP(S) and protocol-relative URLs are kept intact.
     */
    public function getAssetsForType($type)
    {
        $metadata = $this->getType($type);
        $packageNames = is_array($metadata) ? ($metadata['assets'] ?? []) : [];
        if (!is_array($packageNames)) {
            return ['css' => [], 'js' => []];
        }
        if (
            is_array($metadata)
            && ($metadata['theme'] ?? 'default') === $this->activeTemplate
            && $this->activeTemplate !== 'default'
            && !isset($metadata['extension'])
            && $this->needsLegacyAssetFallback($type)
        ) {
            // Before manifests existed, custom widget templates could rely on
            // the libraries loaded globally by the default page views. Keep
            // that behaviour when a catalogue is absent, invalid or partial.
            $packageNames = ['lazyloader', 'isotope', 'owl_carousel'];
        }

        $packages = $this->getAssetPackages();
        $assets = ['css' => [], 'js' => []];
        foreach ($packageNames as $packageName) {
            if (!is_string($packageName) || !isset($packages[$packageName])) {
                continue;
            }
            foreach (['css', 'js'] as $assetType) {
                foreach ($packages[$packageName][$assetType] as $asset) {
                    if (!in_array($asset, $assets[$assetType], true)) {
                        $assets[$assetType][] = $asset;
                    }
                }
            }
        }
        if (is_array($metadata) && isset($metadata['extension'])) {
            foreach (['css', 'js'] as $assetType) {
                foreach ($this->getExtensionAssets($metadata['extension'], self::$extensionTypes[$type][$assetType] ?? []) as $asset) {
                    if (!in_array($asset, $assets[$assetType], true)) {
                        $assets[$assetType][] = $asset;
                    }
                }
            }
        }

        return $assets;
    }

    /**
     * Files of the public/ directory of an extension, published under
     * extensions/{extension}/ and versioned by their modification time.
     *
     * @param mixed $files
     * @return string[]
     */
    private function getExtensionAssets($extension, $files)
    {
        $assets = [];
        foreach (is_array($files) ? $files : [] as $file) {
            if (!is_string($file) || !preg_match('~^[a-z0-9_./-]+$~i', $file)) {
                continue;
            }
            $segments = explode('/', trim($file, '/'));
            if (array_intersect($segments, ['', '.', '..']) !== []) {
                continue;
            }
            $path = 'extensions/' . $extension . '/' . implode('/', $segments);
            $modified = @filemtime($this->rootPath . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
            $assets[] = $modified ? $path . '?v=' . $modified : $path;
        }

        return $assets;
    }

    private function getAssetPackages()
    {
        if (is_array($this->assetPackages)) {
            return $this->assetPackages;
        }

        $packages = [];
        foreach (array_values(array_unique(['default', $this->activeTemplate])) as $theme) {
            $manifest = $this->loadManifest($theme);
            foreach (($manifest['asset_packages'] ?? []) as $name => $package) {
                if (!is_string($name) || !preg_match('/^[a-z0-9_-]+$/i', $name) || !is_array($package)) {
                    continue;
                }
                // An active theme can replace a default package deliberately,
                // avoiding two incompatible versions of the same library.
                $packages[$name] = ['css' => [], 'js' => []];
                foreach (['css', 'js'] as $assetType) {
                    $entries = $package[$assetType] ?? [];
                    if (!is_array($entries)) {
                        continue;
                    }
                    foreach ($entries as $entry) {
                        $entry = $this->normalizeAsset($entry);
                        if ($entry !== '' && !in_array($entry, $packages[$name][$assetType], true)) {
                            $packages[$name][$assetType][] = $entry;
                        }
                    }
                }
            }
        }

        $this->assetPackages = $packages;

        return $packages;
    }

    private function getActiveManifest()
    {
        if (!is_array($this->activeManifest)) {
            $this->activeManifest = $this->loadManifest($this->activeTemplate);
        }

        return $this->activeManifest;
    }

    private function getActiveTypeMetadata($type)
    {
        $type = is_string($type) && preg_match('/^[a-z0-9_-]+$/i', $type) ? $type : '';
        $metadata = $this->getType($type);
        if (!is_array($metadata)) {
            return [];
        }

        if (
            $this->activeTemplate !== 'default'
            && ($metadata['theme'] ?? 'default') === $this->activeTemplate
        ) {
            $activeTypes = $this->getActiveManifest()['types'] ?? [];
            $activeMetadata = is_array($activeTypes)
                && isset($activeTypes[$type])
                && is_array($activeTypes[$type])
                ? $activeTypes[$type]
                : [];

            // A custom template without explicit metadata may use any legacy
            // field or slot, even when it overrides a known default type.
            $metadata['capabilities'] = $activeMetadata['capabilities'] ?? [];
            $metadata['allowed_slots'] = $activeMetadata['allowed_slots'] ?? [];
        }

        return $metadata;
    }

    private function needsLegacyAssetFallback($type)
    {
        $manifest = $this->getActiveManifest();
        $types = isset($manifest['types']) && is_array($manifest['types'])
            ? $manifest['types']
            : [];
        $metadata = isset($types[$type]) && is_array($types[$type])
            ? $types[$type]
            : null;

        // An explicit empty list deliberately disables all catalogue assets.
        return !is_array($metadata)
            || !array_key_exists('assets', $metadata)
            || !is_array($metadata['assets']);
    }

    private function loadManifest($theme)
    {
        if (!is_string($theme) || !preg_match('/^[a-z0-9_-]+$/i', $theme)) {
            return [];
        }

        $path = $this->rootPath . 'templates' . DIRECTORY_SEPARATOR . $theme . DIRECTORY_SEPARATOR . 'widget-catalog.php';
        if (!is_file($path)) {
            return [];
        }

        try {
            $manifest = require $path;
        } catch (\Throwable $e) {
            error_log('Widget catalog could not be loaded for theme ' . $theme . ': ' . $e->getMessage());
            return [];
        }

        return is_array($manifest) ? $manifest : [];
    }

    private function scanWidgetDirectory($theme)
    {
        if (!is_string($theme) || !preg_match('/^[a-z0-9_-]+$/i', $theme)) {
            return [];
        }

        $directory = $this->rootPath . 'templates' . DIRECTORY_SEPARATOR . $theme . DIRECTORY_SEPARATOR . 'widgets';
        if (!is_dir($directory)) {
            return [];
        }

        $types = [];
        foreach (scandir($directory) ?: [] as $entry) {
            if (preg_match('/^([a-z0-9_-]+)\.php$/i', $entry, $matches) && is_file($directory . DIRECTORY_SEPARATOR . $entry)) {
                $types[] = $matches[1];
            }
        }

        return $types;
    }

    private function normalizeTypeMetadata(array $metadata)
    {
        $normalized = [];
        if (isset($metadata['label']) && is_string($metadata['label']) && $metadata['label'] !== '') {
            $normalized['label'] = $metadata['label'];
        }
        foreach (['assets', 'capabilities', 'allowed_slots', 'requirements'] as $key) {
            if (isset($metadata[$key]) && is_array($metadata[$key])) {
                $normalized[$key] = $metadata[$key];
            }
        }

        return $normalized;
    }

    private function normalizeIdentifierList($values)
    {
        if (!is_array($values)) {
            return [];
        }

        $normalized = [];
        foreach ($values as $value) {
            if (
                is_string($value)
                && preg_match('/^[a-z0-9_-]+$/i', $value)
                && !in_array($value, $normalized, true)
            ) {
                $normalized[] = $value;
            }
        }

        return $normalized;
    }

    private function normalizeSlots($slots)
    {
        if (!is_array($slots)) {
            return [];
        }

        $normalized = [];
        foreach ($slots as $slot => $metadata) {
            if (!is_string($slot) || !preg_match('/^[a-z0-9_-]+$/i', $slot)) {
                continue;
            }
            if (!is_array($metadata)) {
                $metadata = [];
            }
            $normalized[$slot] = [
                'label' => isset($metadata['label']) && is_string($metadata['label']) && $metadata['label'] !== ''
                    ? $metadata['label']
                    : $this->humanize($slot),
                'rendered' => !array_key_exists('rendered', $metadata) || (bool) $metadata['rendered'],
            ];
        }

        return $normalized;
    }

    private function normalizeAsset($asset)
    {
        if (!is_string($asset)) {
            return '';
        }

        $asset = trim($asset);
        if ($asset === '' || preg_match('~^(?:javascript|data):~i', $asset)) {
            return '';
        }
        if (strpos($asset, '//') === 0) {
            return filter_var('https:' . $asset, FILTER_VALIDATE_URL) ? $asset : '';
        }
        if (preg_match('~^https?://~i', $asset)) {
            return filter_var($asset, FILTER_VALIDATE_URL) ? $asset : '';
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $asset)) {
            return '';
        }

        $asset = ltrim(str_replace('\\', '/', $asset), '/');
        $decodedAsset = rawurldecode($asset);
        if (
            $asset === ''
            || strpos('/' . $asset . '/', '/../') !== false
            || strpos('/' . $decodedAsset . '/', '/../') !== false
            || !preg_match('~^[a-z0-9_./?&=%+-]+$~i', $asset)
        ) {
            return '';
        }

        return $asset;
    }

    private function humanize($value)
    {
        return ucwords(str_replace(['_', '-'], ' ', (string) $value));
    }
}
