<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Requested stay: calendar dates (Y-m-d, no time zone involved), guests and
 * the day of the booking. Nights are the dates from arrival to the day before
 * departure.
 *
 * Dates are calendar days, never instants: the date math runs in UTC, which
 * has no daylight saving time, and stored dates are midnight UTC timestamps.
 * Only "today" depends on a time zone: the one of the hotel, not UTC.
 */
final class Stay
{
    public const MAX_NIGHTS = 90;
    public const MAX_CHILD_AGE = 17;

    /** @var string */
    public $arrival;
    /** @var string */
    public $departure;
    /** @var int */
    public $adults;
    /** @var int[] Age of each child, 0 to 17. */
    public $childrenAges;
    /** @var string Day of the booking. */
    public $bookingDate;

    private function __construct(string $arrival, string $departure, int $adults, array $childrenAges, string $bookingDate)
    {
        $this->arrival = $arrival;
        $this->departure = $departure;
        $this->adults = $adults;
        $this->childrenAges = $childrenAges;
        $this->bookingDate = $bookingDate;
    }

    /**
     * @param int[] $childrenAges
     * @throws \InvalidArgumentException When the stay is not valid.
     */
    public static function create(string $arrival, string $departure, int $adults, array $childrenAges = [], ?string $bookingDate = null): self
    {
        $bookingDate = $bookingDate ?? self::today();
        foreach ([$arrival, $departure, $bookingDate] as $date) {
            if (!self::isDate($date)) {
                throw new \InvalidArgumentException("Invalid date \"{$date}\".");
            }
        }
        if ($arrival < $bookingDate) {
            throw new \InvalidArgumentException('The arrival date is in the past.');
        }
        $nights = self::daysBetween($arrival, $departure);
        if ($nights < 1 || $nights > self::MAX_NIGHTS) {
            throw new \InvalidArgumentException('The stay must last from 1 to ' . self::MAX_NIGHTS . ' nights.');
        }
        if ($adults < 1 || $adults > 99) {
            throw new \InvalidArgumentException('At least one adult is required.');
        }
        foreach ($childrenAges as $age) {
            if (!is_int($age) || $age < 0 || $age > self::MAX_CHILD_AGE) {
                throw new \InvalidArgumentException('Children ages range from 0 to ' . self::MAX_CHILD_AGE . '.');
            }
        }

        return new self($arrival, $departure, $adults, array_values($childrenAges), $bookingDate);
    }

    /**
     * @return string[] Dates of the nights, in order.
     */
    public function nights(): array
    {
        $nights = [];
        for ($date = $this->arrival; $date < $this->departure; $date = self::addDays($date, 1)) {
            $nights[] = $date;
        }

        return $nights;
    }

    public function nightCount(): int
    {
        return self::daysBetween($this->arrival, $this->departure);
    }

    public function childCount(): int
    {
        return count($this->childrenAges);
    }

    public function guestCount(): int
    {
        return $this->adults + $this->childCount();
    }

    /**
     * Days between the booking and the arrival.
     */
    public function advanceDays(): int
    {
        return self::daysBetween($this->bookingDate, $this->arrival);
    }

    public static function isDate(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /**
     * Current date in a time zone, by default the one of the site
     * (PMS_TIME_ZONE, set as the PHP default by DevCarl CMS). The UTC date
     * would be wrong for part of the day: from 20:00 in Martinique it is
     * already the next day in UTC.
     */
    public static function today(?string $timezone = null): string
    {
        try {
            $zone = new \DateTimeZone($timezone ?? date_default_timezone_get());
        } catch (\Exception $exception) {
            $zone = new \DateTimeZone(date_default_timezone_get());
        }

        return (new \DateTimeImmutable('now', $zone))->format('Y-m-d');
    }

    public static function addDays(string $date, int $days): string
    {
        return gmdate('Y-m-d', gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2) + $days, (int) substr($date, 0, 4)));
    }

    public static function daysBetween(string $from, string $to): int
    {
        return (int) round((self::timestamp($to) - self::timestamp($from)) / 86400);
    }

    /**
     * ISO day of the week, 1 (Monday) to 7 (Sunday).
     */
    public static function weekday(string $date): int
    {
        return (int) gmdate('N', self::timestamp($date));
    }

    private static function timestamp(string $date): int
    {
        return gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }
}
