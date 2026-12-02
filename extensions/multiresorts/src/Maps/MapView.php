<?php

namespace DevCarl\Extensions\Multiresorts\Maps;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Core\Services\AssetsManager;
use DevCarl\Extensions\Multiresorts\Booking\SearchRequest;
use DevCarl\Extensions\Multiresorts\Models\Hotel;
use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * What the maps of the front pages show, handed to public/js/map.js as JSON.
 * The script loads Leaflet and the tiles only when a map is opened (lists) or
 * comes near the screen (hotel page).
 */
final class MapView
{
    public static function addScript(): void
    {
        AssetsManager::addJs(UrlUtils::extensionAsset('multiresorts', 'js/map.js'));
    }

    /**
     * Map of the hotels of a list or a destination, or null when none of
     * them is placed or the settings show no map in the lists.
     *
     * @param Hotel[] $hotels
     * @param array{tiles:string,credit:string,creditUrl:string,lists:bool} $config See Settings::map().
     * @param array<int,array{total:int,rooms:int}|null> $stayOffers
     * @return array<string,mixed>|null
     */
    public static function hotels(array $hotels, array $config, ?SearchRequest $search = null, array $stayOffers = []): ?array
    {
        if (!$config['lists']) {
            return null;
        }
        $searched = $search !== null && $search->isValid();
        $points = [];
        foreach ($hotels as $hotel) {
            if (!HotelMap::located($hotel->lat, $hotel->lng)) {
                continue;
            }
            $offer = $searched ? ($stayOffers[$hotel->id] ?? null) : null;
            $pin = HotelMap::pin($searched, $offer, (float) $hotel->minPrice);
            $url = $searched && $hotel->path !== '' ? $hotel->path . '?' . $search->queryString() . '#rooms' : $hotel->path;
            $image = $hotel->getMainImage('small');
            $points[] = [
                'lat' => (float) $hotel->lat,
                'lng' => (float) $hotel->lng,
                'title' => (string) $hotel->title,
                'stars' => max(0, min(5, (int) $hotel->stars)),
                'url' => (string) $url,
                'image' => (string) ($image['path'] ?? ''),
                'state' => $pin,
                'pin' => self::pinText($pin, $hotel, $offer),
                'detail' => self::detail($pin, $hotel, $offer, $search),
                'action' => $pin === HotelMap::STAY ? ViewHelper::text('MR_SEE_ROOMS', 'See rooms') : ViewHelper::text('MR_DISCOVER', 'Discover')
            ];
        }

        return $points === [] ? null : self::base($config) + ['points' => $points];
    }

    /**
     * Map of a hotel page, or null when the hotel is not placed.
     *
     * @param array{tiles:string,credit:string,creditUrl:string,lists:bool} $config
     * @return array<string,mixed>|null
     */
    public static function hotel(Hotel $hotel, array $config): ?array
    {
        if (!HotelMap::located($hotel->lat, $hotel->lng)) {
            return null;
        }

        return self::base($config) + ['points' => [['lat' => (float) $hotel->lat, 'lng' => (float) $hotel->lng, 'title' => (string) $hotel->title]], 'zoom' => 15];
    }

    /**
     * Link to the way to a hotel in the maps application of the visitor.
     */
    public static function directions(Hotel $hotel): string
    {
        return HotelMap::located($hotel->lat, $hotel->lng)
            ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode(round((float) $hotel->lat, 6) . ',' . round((float) $hotel->lng, 6))
            : '';
    }

    /**
     * Data for the page, safe inside a script element.
     */
    public static function json(array $data): string
    {
        return (string) json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function base(array $config): array
    {
        return [
            'tiles' => $config['tiles'],
            'credit' => $config['credit'],
            'creditUrl' => $config['creditUrl'],
            'leaflet' => [
                'js' => UrlUtils::extensionAsset('multiresorts', 'vendor/leaflet/leaflet.js'),
                'css' => UrlUtils::extensionAsset('multiresorts', 'vendor/leaflet/leaflet.css'),
                'clusterJs' => UrlUtils::extensionAsset('multiresorts', 'vendor/leaflet-markercluster/leaflet.markercluster.js'),
                'clusterCss' => UrlUtils::extensionAsset('multiresorts', 'vendor/leaflet-markercluster/MarkerCluster.css')
            ]
        ];
    }

    private static function pinText(string $pin, Hotel $hotel, ?array $offer): string
    {
        if ($pin === HotelMap::STAY) {
            return HotelMap::shortPrice(self::plain(ViewHelper::price(round((int) $offer['total'] / 100))));
        }

        return $pin === HotelMap::FROM ? HotelMap::shortPrice(self::plain(ViewHelper::price(round((float) $hotel->minPrice)))) : (string) $hotel->title;
    }

    private static function detail(string $pin, Hotel $hotel, ?array $offer, ?SearchRequest $search): string
    {
        if ($pin === HotelMap::STAY) {
            $nights = $search->nights();
            return self::plain(ViewHelper::cents((int) $offer['total'])) . ' ' . sprintf(
                ViewHelper::text('MR_FOR_STAY_ROOMS', 'for %1$s, %2$s'),
                sprintf($nights > 1 ? ViewHelper::text('MR_N_NIGHTS', '%d nights') : ViewHelper::text('MR_N_NIGHT', '%d night'), $nights),
                sprintf((int) $offer['rooms'] > 1 ? ViewHelper::text('MR_N_ROOMS', '%d rooms') : ViewHelper::text('MR_N_ROOM', '%d room'), (int) $offer['rooms'])
            );
        }
        if ($pin === HotelMap::FROM) {
            return ViewHelper::text('MR_FROM', 'From') . ' ' . self::plain(ViewHelper::price((float) $hotel->minPrice)) . ' ' . ViewHelper::text('MR_PER_NIGHT', 'per night');
        }

        return $pin === HotelMap::UNAVAILABLE ? ViewHelper::text('MR_UNAVAILABLE_DATES', 'Not available on these dates') : '';
    }

    /**
     * Text of an escaped price: the script writes it as text.
     */
    private static function plain(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
