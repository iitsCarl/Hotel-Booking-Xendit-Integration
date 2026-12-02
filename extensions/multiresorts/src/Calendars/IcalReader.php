<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Reads the events of an iCalendar feed (RFC 5545) as nights taken.
 *
 * All-day dates (VALUE=DATE, used by Airbnb, Booking.com and Vrbo) are read
 * as they are, without any time zone. A local time (with or without TZID) is
 * taken on the date it is written on. Only an instant in UTC (…Z) is moved to
 * the time zone of the site. The end of an event is exclusive, like the
 * departure of a stay.
 *
 * A feed without its closing line (truncated download) or that is not a
 * calendar is refused as a whole, so that its missing events never free
 * nights. Recurring events are left out and counted: platforms never send
 * them, a personal calendar might.
 */
final class IcalReader
{
    public const MAX_EVENTS = 5000;

    public const SKIP_RECURRING = 'recurring';
    public const SKIP_CANCELLED = 'cancelled';
    public const SKIP_DATES = 'dates';
    public const SKIP_PAST = 'past';
    public const SKIP_LATER = 'later';

    /** @var \DateTimeZone */
    private $zone;

    /**
     * @param string $timezone Time zone of the site, for the events given in UTC.
     */
    public function __construct(string $timezone)
    {
        try {
            $this->zone = new \DateTimeZone($timezone);
        } catch (\Exception $exception) {
            $this->zone = new \DateTimeZone('UTC');
        }
    }

    /**
     * Events ending after $from (the stays still to come or in progress) and
     * starting on $until at the latest.
     *
     * @throws CalendarException When the feed is not a whole calendar.
     */
    public function read(string $body, string $from, string $until): IcalFeed
    {
        if (strncmp($body, "\xEF\xBB\xBF", 3) === 0) {
            $body = substr($body, 3);
        }
        $body = preg_replace("/\n[ \t]/", '', str_replace(["\r\n", "\r"], "\n", $body)) ?? '';
        $lines = array_values(array_filter(array_map('rtrim', explode("\n", $body)), static function (string $line) {
            return $line !== '';
        }));
        if ($lines === [] || strcasecmp(ltrim($lines[0]), 'BEGIN:VCALENDAR') !== 0) {
            throw new CalendarException(CalendarException::NOT_CALENDAR, 'The address does not return a calendar.');
        }
        if (strcasecmp(end($lines), 'END:VCALENDAR') !== 0) {
            throw new CalendarException(CalendarException::TRUNCATED, 'The calendar is incomplete.');
        }

        $feed = new IcalFeed();
        $stack = [];
        $properties = null;
        $count = 0;
        foreach ($lines as $line) {
            $property = self::property($line);
            if ($property === null) {
                continue;
            }
            [$name, $params, $value] = $property;
            if ($name === 'BEGIN') {
                $component = strtoupper(trim($value));
                if ($component === 'VEVENT' && end($stack) === 'VCALENDAR') {
                    if (++$count > self::MAX_EVENTS) {
                        throw new CalendarException(CalendarException::TOO_MANY, 'The calendar has too many events.');
                    }
                    $properties = [];
                }
                $stack[] = $component;
                continue;
            }
            if ($name === 'END') {
                $component = strtoupper(trim($value));
                if (end($stack) === $component) {
                    array_pop($stack);
                }
                if ($component === 'VEVENT' && $properties !== null && end($stack) === 'VCALENDAR') {
                    $this->add($feed, $properties, $from, $until);
                    $properties = null;
                }
                continue;
            }
            // Properties of the event itself, not of an alarm inside it.
            if ($properties !== null && end($stack) === 'VEVENT' && !isset($properties[$name])) {
                $properties[$name] = [$params, $value];
            }
        }

        return $feed;
    }

    /**
     * @param array<string,array{0:array<string,string>,1:string}> $properties
     */
    private function add(IcalFeed $feed, array $properties, string $from, string $until): void
    {
        if (isset($properties['RRULE']) || isset($properties['RDATE']) || isset($properties['RECURRENCE-ID'])) {
            $feed->skip(self::SKIP_RECURRING);
            return;
        }
        if (strtoupper(trim($properties['STATUS'][1] ?? '')) === 'CANCELLED') {
            $feed->skip(self::SKIP_CANCELLED);
            return;
        }
        $start = isset($properties['DTSTART']) ? $this->date($properties['DTSTART'][1]) : null;
        if ($start === null) {
            $feed->skip(self::SKIP_DATES);
            return;
        }
        $end = isset($properties['DTEND']) ? $this->date($properties['DTEND'][1]) : null;
        if ($end === null && isset($properties['DURATION'])) {
            $end = Stay::addDays($start, self::durationDays($properties['DURATION'][1]));
        }
        // An event without an end, or within a day, takes the night of its day.
        if ($end === null || $end <= $start) {
            $end = Stay::addDays($start, 1);
        }
        if ($end <= $from) {
            $feed->skip(self::SKIP_PAST);
            return;
        }
        if ($start > $until) {
            $feed->skip(self::SKIP_LATER);
            return;
        }

        $summary = self::text($properties['SUMMARY'][1] ?? '', 255);
        $description = self::text($properties['DESCRIPTION'][1] ?? '', 2000);
        $uid = trim($properties['UID'][1] ?? '');
        if ($uid === '') {
            $uid = 'nouid-' . sha1($start . '|' . $end . '|' . $summary);
        } elseif (strlen($uid) > 190) {
            $uid = 'sha1-' . sha1($uid);
        }
        $link = self::link(trim($properties['URL'][1] ?? ''));
        if ($link === '' && preg_match('~https?://[^\s<>"]+~i', $description, $match)) {
            $link = self::link($match[0]);
        }

        $feed->events[] = new IcalEvent($uid, $start, $end, $summary, $description, $link);
    }

    /**
     * Date of a DTSTART or DTEND value, or null when it cannot be read.
     */
    private function date(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-?(\d{2})-?(\d{2})(?:T(\d{2}):?(\d{2}):?(\d{2})(Z?))?$/i', $value, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }
        $date = $parts[1] . '-' . $parts[2] . '-' . $parts[3];
        if (($parts[7] ?? '') === '') {
            return $date;
        }

        $instant = new \DateTimeImmutable($date . ' ' . $parts[4] . ':' . $parts[5] . ':' . $parts[6], new \DateTimeZone('UTC'));

        return $instant->setTimezone($this->zone)->format('Y-m-d');
    }

    /**
     * Whole days of a DURATION (P3D, P1W, PT12H…), at least 0.
     */
    private static function durationDays(string $value): int
    {
        if (preg_match('/^\+?P(?:(\d+)W)?(?:(\d+)D)?(?:T[\dHMS]*)?$/i', trim($value), $parts) !== 1) {
            return 0;
        }

        return (int) ($parts[1] ?? 0) * 7 + (int) ($parts[2] ?? 0);
    }

    /**
     * Name, parameters and value of a content line (NAME;PARAM=x:value).
     *
     * @return array{0:string,1:array<string,string>,2:string}|null
     */
    private static function property(string $line): ?array
    {
        $quoted = false;
        $colon = null;
        for ($index = 0, $length = strlen($line); $index < $length; $index++) {
            if ($line[$index] === '"') {
                $quoted = !$quoted;
            } elseif ($line[$index] === ':' && !$quoted) {
                $colon = $index;
                break;
            }
        }
        if ($colon === null || $colon === 0) {
            return null;
        }

        $segments = preg_split('/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', substr($line, 0, $colon)) ?: [];
        $name = strtoupper(trim((string) array_shift($segments)));
        $params = [];
        foreach ($segments as $segment) {
            [$key, $paramValue] = array_pad(explode('=', $segment, 2), 2, '');
            $params[strtoupper(trim($key))] = trim($paramValue, " \"");
        }

        return [$name, $params, substr($line, $colon + 1)];
    }

    /**
     * Unescaped TEXT value, cut to $length characters.
     */
    private static function text(string $value, int $length): string
    {
        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        $value = preg_replace_callback('/\\\\([\\\\;,nN])/', static function (array $match) {
            return strtolower($match[1]) === 'n' ? "\n" : $match[1];
        }, $value) ?? $value;
        $value = trim(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $value) ?? '');

        return mb_substr($value, 0, $length);
    }

    private static function link(string $url): string
    {
        $url = rtrim($url, '.,;)');
        if (strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false || !preg_match('~^https?://~i', $url)) {
            return '';
        }

        return $url;
    }
}
