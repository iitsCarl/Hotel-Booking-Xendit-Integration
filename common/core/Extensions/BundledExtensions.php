<?php

namespace DevCarl\Common\Core\Extensions;

use DevCarl\Common\Services\OptionStore;
use PDO;

/**
 * Extensions shipped with the site, such as the extension of a package that
 * brings DevCarl CMS with it: the installer notes those it finds in
 * extensions/, and they are enabled the first time an administrator logs in,
 * in the administration, as the Enable button of the Extensions page does.
 * An extension added later is enabled from that page. When one of them
 * writes its content in several languages, the installer opens the site in
 * them.
 */
final class BundledExtensions
{
    public const SCOPE = '_setup';
    public const NAME = 'bundled_extensions';
    private const NAME_PATTERN = '/^[a-z][a-z0-9_]{1,39}$/';

    /**
     * Notes the extensions of a folder, to enable at the first login.
     *
     * @param PDO|false $db
     * @return array<string,string> Name => title, in the order of the names.
     */
    public static function note($db, string $extensionsDir): array
    {
        $found = [];
        foreach (glob(rtrim(str_replace('\\', '/', $extensionsDir), '/') . '/*/extension.json') ?: [] as $manifest) {
            $name = basename(dirname($manifest));
            if (!preg_match(self::NAME_PATTERN, $name)) {
                continue;
            }
            $data = json_decode((string) file_get_contents($manifest), true);
            $found[$name] = is_array($data) && is_string($data['title'] ?? null) && $data['title'] !== '' ? $data['title'] : $name;
        }
        ksort($found);
        if ($found !== [] && $db instanceof PDO) {
            (new OptionStore($db))->set(self::SCOPE, self::NAME, array_keys($found));
        }

        return $found;
    }

    /**
     * Whether an extension of a folder writes its content in several languages
     * ("multilingual": true in its manifest): the installer then opens the site
     * in them, with the language selector, as the demo of the package shows
     * it. The Settings of the site can turn it off.
     */
    public static function multilingual(string $extensionsDir): bool
    {
        foreach (glob(rtrim(str_replace('\\', '/', $extensionsDir), '/') . '/*/extension.json') ?: [] as $manifest) {
            try {
                if (ExtensionManifest::fromDirectory(dirname($manifest))->multilingual) {
                    return true;
                }
            } catch (ExtensionException $exception) {
                continue;
            }
        }

        return false;
    }

    /**
     * Enables the extensions noted by the installer, once: a failure is left
     * to the Extensions page, which tells why.
     *
     * @param PDO|false $db
     * @return array<string,string|null> Name => null once enabled, else the reason of the failure.
     */
    public static function enablePending($db, ExtensionManager $manager): array
    {
        if (!$db instanceof PDO) {
            return [];
        }
        $store = new OptionStore($db);
        $names = $store->get(self::SCOPE, self::NAME, []);
        if (!is_array($names) || $names === []) {
            return [];
        }
        $store->delete(self::SCOPE, self::NAME);

        // Its migrations may take a while: they are not cut by the time limit, nor by a page left.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        $results = [];
        foreach ($names as $name) {
            if (!is_string($name) || !preg_match(self::NAME_PATTERN, $name)) {
                continue;
            }
            try {
                $manager->enable($name);
                $results[$name] = null;
            } catch (ExtensionException $exception) {
                error_log('Bundled extension ' . $name . ' not enabled: ' . $exception->getMessage());
                $results[$name] = $exception->getReason();
            }
        }

        return $results;
    }
}
