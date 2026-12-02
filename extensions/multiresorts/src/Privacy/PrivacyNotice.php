<?php

namespace DevCarl\Extensions\Multiresorts\Privacy;

/**
 * Sections of the privacy policy about the bookings (hook front.privacy),
 * after what the site really does: the payment providers it uses, the
 * server of its maps, its calendars shared with the platforms. Each section
 * is a text of the Texts module, which the site may change or empty.
 */
final class PrivacyNotice
{
    /**
     * @param string[] $providers Names of the online payment providers in use (Stripe, PayPal).
     * @param string $tiles Address of the map tiles, "" without maps.
     * @param bool $calendars Whether calendars are shared with platforms.
     * @param bool $reviews Whether guests are invited to review their stay.
     * @return array<int,array{key:string,args:string[]}> Text keys, in order, with their values.
     */
    public static function sections(array $providers, string $tiles, bool $calendars, bool $recaptcha = false, bool $reviews = false): array
    {
        $sections = [
            ['key' => 'MR_PRIVACY_BOOKINGS', 'args' => []],
            ['key' => 'MR_PRIVACY_ACCOUNT', 'args' => []]
        ];
        $providers = array_values(array_unique(array_filter($providers, 'strlen')));
        if ($providers !== []) {
            $sections[] = ['key' => 'MR_PRIVACY_PAYMENTS', 'args' => [implode(', ', $providers)]];
        }
        $host = self::host($tiles);
        if ($host !== '') {
            $sections[] = ['key' => 'MR_PRIVACY_MAPS', 'args' => [$host]];
        }
        $sections[] = ['key' => 'MR_PRIVACY_VIDEOS', 'args' => []];
        if ($calendars) {
            $sections[] = ['key' => 'MR_PRIVACY_CALENDARS', 'args' => []];
        }
        if ($recaptcha) {
            $sections[] = ['key' => 'MR_PRIVACY_RECAPTCHA', 'args' => []];
        }
        if ($reviews) {
            $sections[] = ['key' => 'MR_PRIVACY_REVIEWS', 'args' => []];
        }

        return $sections;
    }

    /**
     * Server of the map tiles, as the visitor's browser meets it
     * ("{s}.tile.openstreetmap.org" gives "tile.openstreetmap.org").
     */
    public static function host(string $tiles): string
    {
        $host = (string) parse_url(str_replace(['{s}.', '{s}'], '', trim($tiles)), PHP_URL_HOST);

        return preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host) ? strtolower($host) : '';
    }
}
