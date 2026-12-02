<?php

namespace DevCarl\Extensions\Multiresorts\Demo;

/**
 * The brand of the demo ("Multi Resorts.", its light version, its favicon and
 * the banner of its e-mails, demo/branding) in place of the placeholder logo
 * of DevCarl CMS, on a new site only (NewSite). A site that already has one
 * of its own images of brand (public/branding/) keeps them all: the two
 * brands never mix. The administration replaces or removes the demo brand in
 * its settings.
 */
final class DemoBranding
{
    /** Files of the branding of DevCarl CMS (BrandingService). */
    public const FILES = ['logo.png', 'footer-logo.png', 'favicon.png', 'header-mail.png'];

    /**
     * @param bool|null $newSite Whether the site is new; by default, the decision the installation took on its home
     *                           page in the steps before (migration 0069 has no database).
     * @return string[] The files installed.
     */
    public static function install(string $siteRoot, string $source, ?bool $newSite = null): array
    {
        if (($newSite ?? NewSite::decided()) !== true) {
            return [];
        }
        $folder = rtrim($siteRoot, '/\\') . '/public/branding/';
        foreach (self::FILES as $file) {
            if (is_file($folder . $file)) {
                return [];
            }
        }
        if (!is_dir($folder) && !@mkdir($folder, 0755, true)) {
            return [];
        }
        $installed = [];
        foreach (self::FILES as $file) {
            if (is_file($source . '/' . $file) && @copy($source . '/' . $file, $folder . $file)) {
                $installed[] = $file;
            }
        }

        return $installed;
    }
}
