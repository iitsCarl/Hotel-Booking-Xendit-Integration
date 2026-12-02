<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Booking rules of a hotel over a period, for all its rooms or some of them.
 *
 * Each rule is optional: a null value leaves the rule to a less specific
 * restriction. For a given room and date, every rule takes the value of the
 * most specific restriction setting it: a restriction naming the room before
 * one for every room, then the shortest period, then the most recent one.
 * This lets a short period reopen what a season closes (a minimum stay of 1,
 * no closed day, stop sell off).
 */
final class Restriction
{
    /** @var int */
    public $id;
    /** @var string First date (Y-m-d). */
    public $start;
    /** @var string Last date (Y-m-d), included. */
    public $end;
    /** @var int[] Rooms concerned, every room of the hotel when empty. */
    public $roomIds;
    /** @var int|null Minimum nights for arrivals on the date; 0 or 1 for none. */
    public $minStay;
    /** @var int|null Maximum nights for arrivals on the date; 0 for none. */
    public $maxStay;
    /** @var int[]|null ISO weekdays when guests cannot arrive; empty for none. */
    public $closedArrival;
    /** @var int[]|null ISO weekdays when guests cannot leave; empty for none. */
    public $closedDeparture;
    /** @var bool|null Whether the nights cannot be sold. */
    public $stopSell;

    /**
     * @param int[] $roomIds
     * @param int[]|null $closedArrival
     * @param int[]|null $closedDeparture
     */
    public function __construct(
        int $id,
        string $start,
        string $end,
        array $roomIds = [],
        ?int $minStay = null,
        ?int $maxStay = null,
        ?array $closedArrival = null,
        ?array $closedDeparture = null,
        ?bool $stopSell = null
    ) {
        $this->id = $id;
        $this->start = $start;
        $this->end = $end;
        $this->roomIds = array_values(array_filter($roomIds, static function ($id) {
            return is_int($id) && $id > 0;
        }));
        $this->minStay = $minStay !== null ? max(0, $minStay) : null;
        $this->maxStay = $maxStay !== null ? max(0, $maxStay) : null;
        $this->closedArrival = $closedArrival !== null ? self::weekdays($closedArrival) : null;
        $this->closedDeparture = $closedDeparture !== null ? self::weekdays($closedDeparture) : null;
        $this->stopSell = $stopSell;
    }

    public function appliesTo(int $roomId): bool
    {
        return $this->roomIds === [] || in_array($roomId, $this->roomIds, true);
    }

    public function covers(string $date): bool
    {
        return $date >= $this->start && $date <= $this->end;
    }

    /**
     * Whether this restriction takes precedence over another one.
     */
    public function isMoreSpecificThan(self $other): bool
    {
        $mine = [$this->roomIds !== [] ? 1 : 0, -(Stay::daysBetween($this->start, $this->end) + 1), $this->id];
        $theirs = [$other->roomIds !== [] ? 1 : 0, -(Stay::daysBetween($other->start, $other->end) + 1), $other->id];

        return $mine > $theirs;
    }

    /**
     * @return int[]
     */
    private static function weekdays(array $days): array
    {
        return array_values(array_unique(array_filter($days, static function ($day) {
            return is_int($day) && $day >= 1 && $day <= 7;
        })));
    }
}
