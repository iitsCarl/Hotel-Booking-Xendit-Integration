<?php

namespace DevCarl\Extensions\Multiresorts\Maps;

/**
 * Background of the maps (tiles) and its credit, from the settings. An empty
 * or unusable address of tiles takes those of OpenStreetMap, whose credit is
 * then always shown with its link, as its licence requires.
 */
final class MapConfig
{
    public const OSM_TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    public const OSM_CREDIT = '© OpenStreetMap';
    public const OSM_CREDIT_URL = 'https://www.openstreetmap.org/copyright';

    /**
     * Address of the tiles: https, with the parts {z}, {x} and {y} of the
     * tiles; {s} (sub-domain) and {r} (retina) are allowed.
     */
    public static function tiles(string $value): string
    {
        $value = trim($value);

        return self::usableTiles($value) ? $value : self::OSM_TILES;
    }

    public static function usableTiles(string $value): bool
    {
        if (!preg_match('~^https://[a-z0-9{}.-]+(:[0-9]+)?/[^\s"\'<>\\\\`]*$~i', $value)) {
            return false;
        }
        foreach (['{z}', '{x}', '{y}'] as $part) {
            if (strpos($value, $part) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Credit of the map: the text of the settings, else that of
     * OpenStreetMap; with the OpenStreetMap tiles, their credit and link.
     *
     * @return array{text:string,url:string}
     */
    public static function credit(string $text, string $tiles): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($tiles === self::OSM_TILES) {
            return ['text' => $text === '' || stripos($text, 'openstreetmap') === false ? trim(self::OSM_CREDIT . ' ' . $text) : $text, 'url' => self::OSM_CREDIT_URL];
        }

        return $text === '' ? ['text' => self::OSM_CREDIT, 'url' => self::OSM_CREDIT_URL] : ['text' => $text, 'url' => ''];
    }
}
