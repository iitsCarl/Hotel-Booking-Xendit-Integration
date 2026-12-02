<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Stays offered when the one searched cannot be booked: the same number of
 * nights for the same party, arriving a few days earlier or later.
 */
final class AlternativeStays
{
    public const BEFORE = 7;
    public const AFTER = 14;

    /**
     * Arrivals to try, the closest first; at the same distance, the later one
     * first, since a guest more often moves a stay back than forward. None
     * before today, and not the arrival searched.
     *
     * @return string[] Arrival dates (Y-m-d).
     */
    public static function arrivals(string $arrival, string $today, int $before = self::BEFORE, int $after = self::AFTER): array
    {
        $arrivals = [];
        for ($distance = 1; $distance <= max($before, $after); $distance++) {
            if ($distance <= $after) {
                $arrivals[] = Stay::addDays($arrival, $distance);
            }
            $earlier = Stay::addDays($arrival, -$distance);
            if ($distance <= $before && $earlier >= $today) {
                $arrivals[] = $earlier;
            }
        }

        return $arrivals;
    }
}
