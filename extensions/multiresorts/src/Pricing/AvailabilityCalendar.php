<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * State of the nights of a hotel for the calendar of its page: open when a
 * room type is for sale that night and has a room left, full when every room
 * type for sale is taken, closed when none is for sale (no rate yet, or sale
 * stopped). The party and the stay rules are left out: the search checks
 * them for the dates chosen.
 */
final class AvailabilityCalendar
{
    public const OPEN = 'open';
    public const FULL = 'full';
    public const CLOSED = 'closed';

    /**
     * @param array<int,RoomSpec> $rooms Room types of the hotel, by id.
     * @param array<int,array<string,int>> $availability Room id => night => rooms left.
     * @param Rate[] $rates
     * @param Restriction[] $restrictions
     * @return array<string,string> Night (Y-m-d) => state, from $from to $to included.
     */
    public static function nights(array $rooms, array $availability, array $rates, array $restrictions, string $from, string $to): array
    {
        $calculator = new PriceCalculator();
        $states = [];
        for ($night = $from; $night <= $to; $night = Stay::addDays($night, 1)) {
            $forSale = false;
            $left = false;
            foreach ($rooms as $roomId => $room) {
                if ($calculator->rateFor($night, (int) $roomId, $rates) === null || $calculator->rulesAt($night, (int) $roomId, $restrictions)['stop_sell']) {
                    continue;
                }
                $forSale = true;
                if (($availability[$roomId][$night] ?? $room->stock) > 0) {
                    $left = true;
                    break;
                }
            }
            $states[$night] = $left ? self::OPEN : ($forSale ? self::FULL : self::CLOSED);
        }

        return $states;
    }

    /**
     * Nights that cannot be booked, by state, for the page: the open ones are
     * left out to keep it short.
     *
     * @param array<string,string> $states As returned by nights().
     * @return array{full:string[],closed:string[]}
     */
    public static function unavailable(array $states): array
    {
        $unavailable = [self::FULL => [], self::CLOSED => []];
        foreach ($states as $night => $state) {
            if ($state !== self::OPEN) {
                $unavailable[$state][] = $night;
            }
        }

        return $unavailable;
    }

    /**
     * Whether every night of a stay is open.
     *
     * @param array<string,string> $states
     */
    public static function stayOpen(array $states, string $arrival, string $departure): bool
    {
        for ($night = $arrival; $night < $departure; $night = Stay::addDays($night, 1)) {
            if (($states[$night] ?? self::CLOSED) !== self::OPEN) {
                return false;
            }
        }

        return $arrival < $departure;
    }
}
