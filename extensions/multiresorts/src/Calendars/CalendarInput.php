<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

use DevCarl\Extensions\Multiresorts\Controllers\CalendarFeed;

/**
 * Form of a calendar in the administration: the room, the platform, the
 * address of its feed, the blocks to import and whether it is active.
 *
 * The mistakes hotels make when connecting a platform are told plainly: our
 * own feed pasted back (it goes on the platform), the page of the listing
 * instead of its calendar link, an address that is not one.
 */
final class CalendarInput
{
    public const TITLE_LENGTH = 100;

    /**
     * @param array<string,mixed> $input
     * @param int $stock Rooms of the room type.
     * @param string $domain Host of the site.
     * @return array{0:array{unit:int,url:string,platform:string,title:string,import_blocks:int,checked:int},1:array<string,string>}
     *         Values and errors (field => text key).
     */
    public static function read(array $input, int $stock, string $domain): array
    {
        $url = is_scalar($input['url'] ?? null) ? trim((string) $input['url']) : '';
        $chosen = is_scalar($input['platform'] ?? null) ? (string) $input['platform'] : '';
        $detected = $url !== '' ? CalendarPlatform::fromUrl($url) : CalendarPlatform::OTHER;
        $values = [
            'unit' => (int) ($input['unit'] ?? 0),
            'url' => $url,
            'platform' => $detected !== CalendarPlatform::OTHER ? $detected : (in_array($chosen, CalendarPlatform::ALL, true) ? $chosen : CalendarPlatform::OTHER),
            'title' => mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags(is_scalar($input['title'] ?? null) ? (string) $input['title'] : '')) ?? ''), 0, self::TITLE_LENGTH),
            'import_blocks' => !empty($input['import_blocks']) ? 1 : 0,
            'checked' => !array_key_exists('checked', $input) || !empty($input['checked']) ? 1 : 0
        ];

        $errors = [];
        if ($values['unit'] < 1 || $values['unit'] > $stock) {
            $errors['unit'] = 'MR_ICAL_ERROR_UNIT';
        }
        if ($url === '') {
            return [$values, $errors];
        }
        try {
            $parts = FeedFetcher::check($url);
        } catch (CalendarException $exception) {
            $errors['url'] = 'MR_ICAL_ERROR_ADDRESS';
            return [$values, $errors];
        }
        $path = strtolower((string) ($parts['path'] ?? ''));
        if (self::isOwnFeed($url, $domain)) {
            $errors['url'] = 'MR_ICAL_ERROR_OWN';
        } elseif (($values['platform'] === CalendarPlatform::AIRBNB && strpos($path, '/rooms/') !== false)
            || ($values['platform'] === CalendarPlatform::BOOKING && strpos($path, '/hotel/') === 0 && strpos($path . ' ' . strtolower((string) ($parts['host'] ?? '')), 'ical') === false)) {
            $errors['url'] = 'MR_ICAL_ERROR_LISTING';
        }

        return [$values, $errors];
    }

    /**
     * What the hotel adds to a stay of a platform, which gives neither the
     * guest nor the amount: the guest, the people, the amount to collect at
     * the hotel (Booking.com guests often pay there) and its notes.
     *
     * @param array<string,mixed> $input
     * @return array{0:array<string,mixed>,1:array<string,string>} Columns of pm_booking and errors (field => text key).
     */
    public static function guest(array $input): array
    {
        $values = [];
        $errors = [];
        foreach (['firstname' => 100, 'lastname' => 100, 'email' => 190, 'phone' => 50] as $field => $limit) {
            $values[$field] = mb_substr(trim(is_scalar($input[$field] ?? null) ? (string) $input[$field] : ''), 0, $limit);
        }
        if ($values['email'] !== '' && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'MR_ERROR_EMAIL';
        }
        foreach (['adults' => 50, 'children' => 20] as $field => $max) {
            $raw = is_scalar($input[$field] ?? null) ? trim((string) $input[$field]) : '';
            $values[$field] = $raw === '' ? 0 : (int) $raw;
            if ($raw !== '' && (!ctype_digit($raw) || $values[$field] > $max)) {
                $errors[$field] = 'INVALID_VALUE';
                $values[$field] = 0;
            }
        }
        $amount = is_scalar($input['total'] ?? null) ? trim(str_replace([' ', ','], ['', '.'], (string) $input['total'])) : '';
        $values['total'] = '0.00';
        if ($amount !== '') {
            if (!is_numeric($amount) || (float) $amount < 0 || (float) $amount > 1000000) {
                $errors['total'] = 'INVALID_VALUE';
            } else {
                $values['total'] = number_format(round((float) $amount, 2), 2, '.', '');
            }
        }
        $values['notes'] = mb_substr(trim(str_replace("\r\n", "\n", is_scalar($input['notes'] ?? null) ? (string) $input['notes'] : '')), 0, 2000);

        return [$values, $errors];
    }

    /**
     * Whether an address is a calendar feed of this site, pasted back by mistake.
     */
    public static function isOwnFeed(string $url, string $domain): bool
    {
        $parts = parse_url(trim($url));

        return is_array($parts) && $domain !== '' && strcasecmp((string) ($parts['host'] ?? ''), $domain) === 0
            && preg_match('~/' . preg_quote(CalendarFeed::PATH, '~') . '$~i', rtrim((string) ($parts['path'] ?? ''), '/')) === 1;
    }
}
