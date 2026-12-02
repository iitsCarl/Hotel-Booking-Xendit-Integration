<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Calendars\CalendarPlatform;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\CalendarRepository;
use DevCarl\Extensions\Multiresorts\Settings;
use PDO;

/**
 * Section "Platform calendars" of the diagnostic screen of DevCarl CMS
 * (filter admin.diagnostics): the calendars read from the platforms and
 * shared with them, the last successful read, the calendars no longer read
 * with their error, and the stays of a platform that overlap a booking.
 * The screen is for the administrators: every hotel is counted.
 */
final class Diagnostics
{
    /** Calendars listed one by one; the others are counted. */
    private const LISTED = 10;

    /** Seconds after which the platform should have read the calendar of the site. */
    private const UNREAD_AFTER = 86400;

    /** @var PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param array<int,array> $sections
     */
    public function sections(array $sections, $adminContext): array
    {
        $texts = is_object($adminContext) && is_array($adminContext->texts ?? null) ? $adminContext->texts : [];
        $now = time();
        $late = max(3 * Settings::calendarInterval($this->db), 360) * 60;
        $language = RatesAccess::language();
        $statement = $this->db->prepare(
            'SELECT c.title, c.platform, c.url, c.last_success_at, c.last_error, c.add_date, c.exported_at, h.title AS hotel, r.title AS room'
            . ' FROM pm_room_calendar c'
            . ' LEFT JOIN pm_hotel h ON h.id = c.id_hotel AND h.lang = :hotel_lang'
            . ' LEFT JOIN pm_room r ON r.id = c.id_room AND r.lang = :room_lang'
            . ' WHERE c.checked = 1 ORDER BY h.title, r.title, c.id'
        );
        $statement->execute([':hotel_lang' => $language, ':room_lang' => $language]);
        $calendars = $statement->fetchAll(PDO::FETCH_ASSOC);
        $hotels = array_map('intval', $this->db->query('SELECT DISTINCT id FROM pm_hotel')->fetchAll(PDO::FETCH_COLUMN));
        $conflicts = (int) (new CalendarRepository($this->db))->attention($hotels, Stay::today(), $now, $late)['conflicts'];

        $sections[] = [
            'title' => self::text($texts, 'MR_ICAL_TITLE_SCREEN', 'Platform calendars'),
            'icon' => 'calendar-days',
            'items' => self::items($calendars, $conflicts, $now, $late, $texts)
        ];

        return $sections;
    }

    /**
     * @param array<int,array<string,mixed>> $calendars Published calendars, with their hotel and room.
     * @param int $late Seconds without a read after which a calendar is late (the alert of the dashboard).
     * @param array<string,string> $texts
     * @return array<int,array>
     */
    public static function items(array $calendars, int $conflicts, int $now, int $late, array $texts): array
    {
        if ($calendars === []) {
            return [['label' => self::text($texts, 'MR_DIAG_CALENDARS_NONE', 'No calendar connected'), 'value' => '', 'status' => 'info']];
        }

        $read = array_values(array_filter($calendars, static function (array $calendar): bool {
            return trim((string) ($calendar['url'] ?? '')) !== '';
        }));
        $stale = $unread = [];
        $lastSuccess = 0;
        foreach ($calendars as $calendar) {
            $name = self::name($calendar);
            if (trim((string) ($calendar['url'] ?? '')) !== '') {
                $success = (int) ($calendar['last_success_at'] ?? 0);
                $lastSuccess = max($lastSuccess, $success);
                $since = $success > 0 ? $success : (int) ($calendar['add_date'] ?? 0);
                if ($now - $since > $late) {
                    $stale[] = [
                        'label' => $name,
                        'value' => $success > 0 ? self::text($texts, 'MR_DIAG_NOT_READ', 'not read for %s') : self::text($texts, 'MR_DIAG_NEVER_READ', 'never read'),
                        'duration' => $success > 0 ? $now - $success : null,
                        'status' => 'warning',
                        'detail' => trim((string) ($calendar['last_error'] ?? '')) !== ''
                            ? (string) $calendar['last_error']
                            : self::text($texts, 'MR_DIAG_NOT_READ_HELP', 'Check the address of this calendar in the Calendars screen of the hotel.')
                    ];
                }
            }
            if (empty($calendar['exported_at']) && $now - (int) ($calendar['add_date'] ?? $now) > self::UNREAD_AFTER) {
                $unread[] = [
                    'label' => $name,
                    'value' => self::text($texts, 'MR_DIAG_UNREAD', 'the platform has never read the calendar of the site'),
                    'status' => 'notice',
                    'detail' => self::text($texts, 'MR_DIAG_UNREAD_HELP', 'Paste the address of the calendar of the site in the platform: see the Calendars screen of the hotel.')
                ];
            }
        }

        $items = [];
        if ($read !== []) {
            $items[] = [
                'label' => self::text($texts, 'MR_DIAG_CALENDARS_READ', 'Calendars read from the platforms'),
                'value' => $stale === []
                    ? sprintf(self::text($texts, 'MR_DIAG_UP_TO_DATE', '%d, all up to date'), count($read))
                    : sprintf(self::text($texts, 'MR_DIAG_SOME_LATE', '%1$d, of which %2$d late'), count($read), count($stale)),
                'status' => $stale === [] ? 'ok' : 'warning'
            ];
            $items[] = [
                'label' => self::text($texts, 'MR_DIAG_LAST_READ', 'Last successful read'),
                'value' => $lastSuccess > 0 ? '' : self::text($texts, 'MR_DIAG_NEVER_READ', 'never read'),
                'time' => $lastSuccess,
                'status' => $lastSuccess > 0 && $now - $lastSuccess <= $late ? 'ok' : 'warning'
            ];
        }
        $items[] = [
            'label' => self::text($texts, 'MR_DIAG_CALENDARS_SHARED', 'Calendars shared with the platforms'),
            'value' => (string) count($calendars),
            'status' => 'info'
        ];
        $items[] = $conflicts > 0
            ? ['label' => self::text($texts, 'MR_DIAG_CONFLICTS', 'Stays of a platform over another booking'), 'value' => (string) $conflicts, 'status' => 'error',
                'detail' => self::text($texts, 'MR_DIAG_CONFLICTS_HELP', 'Open the planning of the hotel to settle them.')]
            : ['label' => self::text($texts, 'MR_DIAG_CONFLICTS', 'Stays of a platform over another booking'), 'value' => self::text($texts, 'MR_DIAG_NO_CONFLICT', 'none'), 'status' => 'ok'];

        $problems = array_merge($stale, $unread);
        $items = array_merge($items, array_slice($problems, 0, self::LISTED));
        if (count($problems) > self::LISTED) {
            $items[] = [
                'label' => sprintf(self::text($texts, 'MR_DIAG_MORE', '%d more calendars to check in the Calendars screens of the hotels'), count($problems) - self::LISTED),
                'value' => '',
                'status' => 'warning'
            ];
        }

        return $items;
    }

    /**
     * "Hotel · Room · Airbnb", with the title given to the calendar when it has one.
     */
    private static function name(array $calendar): string
    {
        $source = trim((string) ($calendar['title'] ?? ''));

        return implode(' · ', array_filter([
            trim((string) ($calendar['hotel'] ?? '')),
            trim((string) ($calendar['room'] ?? '')),
            $source !== '' ? $source : CalendarPlatform::label((string) ($calendar['platform'] ?? ''))
        ], 'strlen'));
    }

    /**
     * @param array<string,string> $texts
     */
    private static function text(array $texts, string $key, string $fallback): string
    {
        return isset($texts[$key]) && is_string($texts[$key]) && $texts[$key] !== '' ? $texts[$key] : $fallback;
    }
}
