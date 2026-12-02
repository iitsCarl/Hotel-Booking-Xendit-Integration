<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\RoomUnits;
use DevCarl\Extensions\Multiresorts\Calendars\CalendarExport;
use DevCarl\Extensions\Multiresorts\Calendars\IcalWriter;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\CalendarRepository;

/**
 * Feed of a room read by a platform (system route, without session): its
 * private key names the calendar it is given to. The feed shows the nights
 * of the next two years the room cannot be sold, without guest details, and
 * answers 304 when the platform already has it.
 */
final class CalendarFeed
{
    public const PATH = 'multiresorts/calendar.ics';
    /** Days shown ahead: Airbnb reads two years. */
    public const HORIZON_DAYS = 731;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Address of the feed of a calendar, to give to the platform.
     */
    public static function url(string $token): string
    {
        return UrlUtils::absolute(rtrim(DOCBASE, '/') . '/' . self::PATH) . '?key=' . $token;
    }

    /**
     * Host of the site, which signs the UIDs of the events.
     */
    public static function domain(): string
    {
        return (string) (parse_url(UrlUtils::absolute('/'), PHP_URL_HOST) ?: 'localhost');
    }

    public function export(): void
    {
        $key = (string) ($_GET['key'] ?? '');
        $calendars = new CalendarRepository($this->db);
        $calendar = preg_match('/^[a-f0-9]{32}$/', $key) === 1 ? $calendars->findByToken($key) : null;
        $room = $calendar !== null && (int) $calendar['checked'] === 1 ? $calendars->room((int) $calendar['id_room']) : null;
        if ($room === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Not Found';
            return;
        }

        $unit = (int) $calendar['unit'];
        $from = Stay::today();
        $until = Stay::addDays($from, self::HORIZON_DAYS);
        $events = CalendarExport::events(
            $room['id'],
            $unit,
            $room['stock'],
            $calendars->stays($room['id'], $from, $until),
            $calendars->closings($room['id'], $from, $until),
            (int) $calendar['id'],
            $from,
            $until
        );
        $name = trim($room['hotel'] . ' – ' . $room['title'] . ' ' . (RoomUnits::names($room['stock'], $room['unit_names'])[$unit] ?? ''), ' –');
        $body = (new IcalWriter(self::domain()))->render($name, $events);
        $etag = '"' . sha1($body) . '"';
        $calendars->markExported((int) $calendar['id'], time());

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: inline; filename="calendar-' . (int) $calendar['id'] . '.ics"');
        header('Cache-Control: no-cache, must-revalidate');
        header('X-Robots-Tag: noindex, nofollow');
        header('ETag: ' . $etag);
        if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
            http_response_code(304);
            return;
        }
        header('Content-Length: ' . strlen($body));
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
            echo $body;
        }
    }
}
