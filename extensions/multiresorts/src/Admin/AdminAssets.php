<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\IconCatalog;

/**
 * Styles and scripts added to the administration (admin.head action): the
 * icons shipped by the extension, in the facilities module the icon picker
 * of the form, and on the dashboard the start of the catalogue first.
 */
final class AdminAssets
{
    /** Modules whose screens show icons of the extension. */
    private const ICON_MODULES = ['facility', 'service', 'hotel', 'booking'];
    /** Modules whose form chooses an icon. */
    private const PICKER_MODULES = ['facility', 'service'];

    public static function head($adminContext): void
    {
        // The dashboard, a page of DevCarl CMS without module: the start of the catalogue comes first.
        if (!defined('MODULE') && ($_GET['module'] ?? '') === 'dashboard') {
            echo '<script src="' . HtmlUtils::escape(UrlUtils::extensionAsset('multiresorts', 'js/admin-dashboard.js')) . '" defer></script>' . "\n";
            return;
        }
        if (!defined('MODULE') || !in_array(MODULE, self::ICON_MODULES, true)) {
            return;
        }
        echo '<link rel="stylesheet" href="' . HtmlUtils::escape(UrlUtils::extensionAsset('multiresorts', 'css/icons.css')) . '">' . "\n";
        if (!in_array(MODULE, self::PICKER_MODULES, true)) {
            return;
        }

        $groups = [];
        foreach (IconCatalog::FACILITIES as $group => $icons) {
            $groups[] = [
                'label' => (string) ($adminContext->texts['MR_ICON_GROUP_' . $group] ?? ucfirst(strtolower($group))),
                'icons' => $icons
            ];
        }
        $options = [
            'groups' => $groups,
            'none' => (string) ($adminContext->texts['MR_ICON_NONE'] ?? 'No icon')
        ];

        echo '<link rel="stylesheet" href="' . HtmlUtils::escape(UrlUtils::extensionAsset('multiresorts', 'css/admin-icons.css')) . '">' . "\n"
            . '<script src="' . HtmlUtils::escape(UrlUtils::extensionAsset('multiresorts', 'js/admin-icons.js')) . '" defer data-options="'
            . HtmlUtils::escape((string) json_encode($options, JSON_UNESCAPED_UNICODE)) . '"></script>' . "\n";
    }
}
