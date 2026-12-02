<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

/**
 * Platforms a room calendar is connected to, recognised from the address of
 * their feed, and what their events mean.
 *
 * Airbnb tells its reservations ("Reserved") from the nights it blocks
 * ("Airbnb (Not available)"): blocked by the host, but also preparation time,
 * advance notice, minimum stays and the nights beyond the availability
 * window. Booking.com writes "CLOSED - Not available" for everything, so each
 * of its events is taken as a stay.
 */
final class CalendarPlatform
{
    public const AIRBNB = 'airbnb';
    public const BOOKING = 'booking';
    public const VRBO = 'vrbo';
    public const GOOGLE = 'google';
    public const OTHER = 'other';

    public const ALL = [self::AIRBNB, self::BOOKING, self::VRBO, self::GOOGLE, self::OTHER];

    /** @var array<string,string> Pattern of the host => platform. Vrbo is Abritel in France, FeWo-direkt in Germany, Stayz in Australia. */
    private const HOSTS = [
        '/(^|\.)airbnb\.[a-z]{2,3}(\.[a-z]{2})?$/' => self::AIRBNB,
        '/(^|\.)booking\.com$/' => self::BOOKING,
        '/(^|\.)(vrbo\.com|homeaway\.[a-z.]+|abritel\.fr|fewo-direkt\.de|stayz\.com\.au|bookabach\.co\.nz)$/' => self::VRBO,
        '/(^|\.)google\.com$/' => self::GOOGLE
    ];

    /**
     * Name of a platform in the messages to the hotel.
     */
    public static function label(string $platform): string
    {
        return ['airbnb' => 'Airbnb', 'booking' => 'Booking.com', 'vrbo' => 'Vrbo', 'google' => 'Google'][$platform] ?? 'iCal';
    }

    public static function fromUrl(string $url): string
    {
        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
        foreach (self::HOSTS as $pattern => $platform) {
            if ($host !== '' && preg_match($pattern, $host) === 1) {
                return $platform;
            }
        }

        return self::OTHER;
    }

    /**
     * Whether an event is a night blocked by the platform rather than a stay.
     */
    public static function isBlock(string $platform, string $summary): bool
    {
        return $platform === self::AIRBNB && stripos($summary, 'not available') !== false;
    }
}
