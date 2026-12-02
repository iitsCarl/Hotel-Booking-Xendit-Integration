<?php

namespace DevCarl\Extensions\Multiresorts;

/**
 * The edition of the extension, given by its manifest: Panda Multi Resorts, for several properties, or Panda
 * Resort, for a single one ("edition": "resort" in extension.json).
 *
 * One code serves both. The edition decides what the extension declares to DevCarl CMS (Extension::register()),
 * and the archive of Panda Resort leaves out the files of what it does not declare. A site of Panda Resort becomes
 * a site of Multi Resorts when the files of the Multi Resorts add-on are uploaded over it: their manifest, without
 * the key, makes it Multi Resorts, with the same tables and data.
 */
final class Edition
{
    public const MULTI = 'multi';
    public const RESORT = 'resort';

    /** Modules of the administration that only several properties need: absent from the menu of Panda Resort. */
    public const MULTI_ONLY_MODULES = ['destination', 'owner_request'];

    /** @var string|null the edition of the running extension, read once */
    private static $current;

    public static function current(): string
    {
        if (self::$current === null) {
            $json = @file_get_contents(dirname(__DIR__) . '/extension.json');
            $manifest = is_string($json) ? json_decode($json, true) : null;
            self::$current = self::fromManifest(is_array($manifest) ? $manifest : []);
        }

        return self::$current;
    }

    public static function isResort(): bool
    {
        return self::current() === self::RESORT;
    }

    /**
     * The edition a manifest declares. Anything but "resort" is Multi Resorts, the full product: a manifest that
     * cannot be read never takes features away.
     */
    public static function fromManifest(array $manifest): string
    {
        return ($manifest['edition'] ?? null) === self::RESORT ? self::RESORT : self::MULTI;
    }

    /**
     * The manifest of an edition: the one of the repository, with what editions/{edition}.json replaces (the title,
     * the description, the edition and the menu of the administration). The name, the version and the requirements
     * stay those of the code, shared by every edition.
     */
    public static function manifest(array $base, array $overlay): array
    {
        foreach (['title', 'description', 'edition'] as $key) {
            if (isset($overlay[$key]) && is_string($overlay[$key])) {
                $base[$key] = $overlay[$key];
            }
        }
        if (isset($overlay['admin']) && is_array($overlay['admin'])) {
            $base['admin'] = array_replace(is_array($base['admin'] ?? null) ? $base['admin'] : [], $overlay['admin']);
        }

        return $base;
    }

    /**
     * A language file of the administration (KEY="value" lines) as an edition speaks: in the texts of the
     * extension (MR_ keys), the phrases of "replace" (the name of the product) are replaced, except in the keys of
     * "keep", then each key of the language takes the text the edition gives it. Other lines stay as they are.
     *
     * @param array{replace?: array<string,string>, keep?: string[]} $rules
     * @param array<string,string> $values the texts of the edition in this language, by key
     */
    public static function texts(string $ini, array $rules, array $values): string
    {
        $replace = is_array($rules['replace'] ?? null) ? $rules['replace'] : [];
        $keep = is_array($rules['keep'] ?? null) ? $rules['keep'] : [];

        return (string) preg_replace_callback('/^(MR_[A-Z0-9_]+)="(.*)"(\r?)$/m', static function (array $line) use ($replace, $keep, $values): string {
            [, $key, $value, $cr] = $line;
            if (isset($values[$key]) && is_string($values[$key])) {
                $value = $values[$key];
            } elseif (!in_array($key, $keep, true)) {
                $value = strtr($value, $replace);
            }

            return $key . '="' . $value . '"' . $cr;
        }, $ini);
    }

    /**
     * Sets the edition as a manifest would, for the tests of what each edition declares; null reads the manifest
     * again at the next call.
     */
    public static function force(?string $edition): void
    {
        self::$current = $edition === null ? null : ($edition === self::RESORT ? self::RESORT : self::MULTI);
    }
}
