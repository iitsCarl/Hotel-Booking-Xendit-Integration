<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

/**
 * Writes the calendar of a room for the platforms: one all-day event per
 * stay or closing, ending on the departure day, with a neutral summary and no
 * guest details. The UIDs end with the domain of the site, so that a feed
 * sending them back is recognised (isOwnUid). The same events give the same
 * text, so the platforms and their caches see no change when nothing changed.
 */
final class IcalWriter
{
    /** @var string */
    private $domain;

    /**
     * @param string $domain Host of the site, which signs the UIDs.
     */
    public function __construct(string $domain)
    {
        $this->domain = strtolower(trim($domain)) ?: 'localhost';
    }

    /**
     * @param array<int,array{id:string,start:string,end:string,summary:string,stamp:int}> $events
     *        id: unique on the site ("booking-12-3"); stamp: last change, as a timestamp.
     */
    public function render(string $name, array $events): string
    {
        usort($events, static function (array $a, array $b) {
            return [$a['start'], $a['id']] <=> [$b['start'], $b['id']];
        });

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//DevCarl//Panda Multi Resorts//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escape($name)
        ];
        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $event['id'] . '@' . $this->domain;
            $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z', $event['stamp']);
            $lines[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', $event['start']);
            $lines[] = 'DTEND;VALUE=DATE:' . str_replace('-', '', $event['end']);
            $lines[] = 'SUMMARY:' . self::escape($event['summary']);
            $lines[] = 'TRANSP:OPAQUE';
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    /**
     * Whether a UID was written by this site, and comes back from a platform.
     */
    public static function isOwnUid(string $uid, string $domain): bool
    {
        $suffix = '@' . strtolower(trim($domain));

        return $suffix !== '@' && substr(strtolower($uid), -strlen($suffix)) === $suffix;
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'], $text);
    }

    /**
     * Lines of 75 octets at most, cut between two UTF-8 characters.
     */
    private static function fold(string $line): string
    {
        $folded = '';
        $limit = 75;
        while (strlen($line) > $limit) {
            $cut = $limit;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $folded .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
            $limit = 74;
        }

        return $folded . $line;
    }
}
