<?php

namespace DevCarl\Extensions\Multiresorts\Maps;

/**
 * Pins of the hotels on a map: which hotels are placed, and what their pin
 * shows, like the cards of the list.
 */
final class HotelMap
{
    /** Price of the stay searched. */
    public const STAY = 'stay';
    /** Lowest price per night, without a stay searched. */
    public const FROM = 'from';
    /** Not available for the stay searched. */
    public const UNAVAILABLE = 'unavailable';
    /** No price to show: the pin shows the name of the hotel. */
    public const NAME = 'name';

    /**
     * Whether a hotel has a place on the map. 0, 0 (in the ocean) is the
     * value of a hotel whose place was never set.
     *
     * @param mixed $lat
     * @param mixed $lng
     */
    public static function located($lat, $lng): bool
    {
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return false;
        }
        $lat = (float) $lat;
        $lng = (float) $lng;

        return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && ($lat !== 0.0 || $lng !== 0.0);
    }

    /**
     * What the pin of a hotel shows.
     *
     * @param bool $searched Whether a stay is searched.
     * @param array{total:int}|null $offer Offer of the hotel for the stay searched.
     * @param float $minPrice Lowest price per night of the hotel.
     */
    public static function pin(bool $searched, ?array $offer, float $minPrice): string
    {
        if ($searched) {
            return $offer !== null && (int) ($offer['total'] ?? 0) > 0 ? self::STAY : self::UNAVAILABLE;
        }

        return $minPrice > 0 ? self::FROM : self::NAME;
    }

    /**
     * Price of a pin without its decimals when they are zero, as on the maps
     * of booking sites: "US$4,240.00" becomes "US$4,240", "1 234,00 €"
     * becomes "1 234 €". The amount is rounded before it is formatted.
     */
    public static function shortPrice(string $formatted): string
    {
        return preg_replace('/(?<=\d)[.,]00(?!\d)/u', '', $formatted, 1) ?? $formatted;
    }
}
