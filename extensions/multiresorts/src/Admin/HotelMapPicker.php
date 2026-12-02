<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Place of a hotel on a map, in the form of the hotels module (admin.head
 * action): the latitude and the longitude follow a pin that the user puts
 * with a click, drags, or finds from the address (OpenStreetMap Nominatim,
 * one search per click, as its usage policy asks). Typing a latitude or a
 * longitude moves the pin.
 */
final class HotelMapPicker
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function head($adminContext): void
    {
        if (!defined('MODULE') || MODULE !== 'hotel' || ($_GET['view'] ?? '') !== 'form') {
            return;
        }
        $texts = is_object($adminContext) && is_array($adminContext->texts ?? null) ? $adminContext->texts : [];
        $text = static function (string $key, string $fallback) use ($texts): string {
            return (string) ($texts[$key] ?? $fallback);
        };
        $map = Settings::map($this->db);
        $options = [
            'tiles' => $map['tiles'],
            'credit' => $map['credit'],
            'creditUrl' => $map['creditUrl'],
            'texts' => [
                'title' => $text('MR_MAP_PICKER', 'Place on the map'),
                'hint' => $text('MR_MAP_PICKER_HINT', 'Click on the map or drag the pin to place the hotel.'),
                'locate' => $text('MR_MAP_LOCATE', 'Find the address'),
                'locating' => $text('MR_MAP_LOCATING', 'Searching…'),
                'notFound' => $text('MR_MAP_NOT_FOUND', 'Address not found: place the hotel on the map.'),
                'found' => $text('MR_MAP_FOUND', 'Found: %s. Check the pin and move it if needed.')
            ]
        ];
        $asset = static function (string $path): string {
            return HtmlUtils::escape(UrlUtils::extensionAsset('multiresorts', $path));
        };

        echo '<link rel="stylesheet" href="' . $asset('vendor/leaflet/leaflet.css') . '">' . "\n"
            . '<link rel="stylesheet" href="' . $asset('css/admin-hotel-map.css') . '">' . "\n"
            . '<script src="' . $asset('vendor/leaflet/leaflet.js') . '" defer></script>' . "\n"
            . '<script src="' . $asset('js/admin-hotel-map.js') . '" defer data-options="'
            . HtmlUtils::escape((string) json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"></script>' . "\n";
    }
}
