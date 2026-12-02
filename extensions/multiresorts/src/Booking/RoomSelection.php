<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\RoomSpec;

/**
 * Rooms chosen for a stay and who sleeps in each: the part of the searched
 * party a room can host, the party spread over the rooms chosen, and the
 * rooms suggested before the visitor chooses.
 */
final class RoomSelection
{
    public const MAX_UNITS = Cart::MAX_ITEMS;

    /**
     * Guests of the party a room can host: adults first, then children in
     * the order searched.
     *
     * @param int[] $ages
     * @return array{adults:int,ages:int[]}
     */
    public static function fit(RoomSpec $room, int $adults, array $ages): array
    {
        $placedAdults = max(0, min($adults, $room->maxAdults, $room->maxPeople));
        $placedAges = [];
        foreach (array_values($ages) as $age) {
            if (count($placedAges) >= $room->maxChildren || $placedAdults + count($placedAges) >= $room->maxPeople) {
                break;
            }
            $placedAges[] = (int) $age;
        }

        return ['adults' => $placedAdults, 'ages' => $placedAges];
    }

    /**
     * Whether a room hosts the whole party on its own.
     *
     * @param int[] $ages
     */
    public static function hostsAll(RoomSpec $room, int $adults, array $ages): bool
    {
        $fit = self::fit($room, $adults, $ages);

        return $fit['adults'] === $adults && count($fit['ages']) === count($ages) && $adults + count($ages) >= $room->minPeople;
    }

    /**
     * Give guests to the rooms that have none, from the part of the party not
     * placed in the other rooms. A room always has at least one adult.
     *
     * @param array<int,array{room:int,plan:int,adults:?int,ages:?array}> $units
     * @param array<int,RoomSpec> $rooms Room id => room.
     * @param int[] $ages
     * @return array<int,array{room:int,plan:int,adults:int,ages:int[]}>
     */
    public static function assignGuests(array $units, array $rooms, int $adults, array $ages): array
    {
        $leftAdults = $adults;
        $leftAges = array_values(array_map('intval', $ages));
        foreach ($units as $unit) {
            if ($unit['adults'] === null) {
                continue;
            }
            $leftAdults -= (int) $unit['adults'];
            foreach ($unit['ages'] ?? [] as $age) {
                $position = array_search((int) $age, $leftAges, true);
                if ($position !== false) {
                    array_splice($leftAges, $position, 1);
                }
            }
        }
        $leftAdults = max(0, $leftAdults);

        $resolved = [];
        foreach ($units as $unit) {
            if ($unit['adults'] !== null) {
                $resolved[] = [
                    'room' => (int) $unit['room'],
                    'plan' => (int) $unit['plan'],
                    'adults' => max(1, (int) $unit['adults']),
                    'ages' => array_values(array_map('intval', $unit['ages'] ?? []))
                ];
                continue;
            }
            $room = $rooms[(int) $unit['room']] ?? null;
            $fit = $room !== null ? self::fit($room, $leftAdults, $leftAges) : ['adults' => 0, 'ages' => []];
            $unitAdults = max(1, $fit['adults']);
            $leftAdults = max(0, $leftAdults - $fit['adults']);
            array_splice($leftAges, 0, count($fit['ages']));
            $resolved[] = ['room' => (int) $unit['room'], 'plan' => (int) $unit['plan'], 'adults' => $unitAdults, 'ages' => $fit['ages']];
        }

        return $resolved;
    }

    /**
     * Rooms suggested for the party: the first candidate that hosts everyone,
     * or several rooms taken in the order of the candidates until the party
     * is placed.
     *
     * @param array<int,array{room:RoomSpec,plan:int,units:int}> $candidates Bookable rooms, best first, with their best rate plan and rooms left.
     * @param int[] $ages
     * @return array<int,array{room:int,plan:int,adults:int,ages:int[]}>
     */
    public static function suggest(array $candidates, int $adults, array $ages): array
    {
        foreach ($candidates as $candidate) {
            if ($candidate['units'] > 0 && self::hostsAll($candidate['room'], $adults, $ages)) {
                return [['room' => $candidate['room']->id, 'plan' => $candidate['plan'], 'adults' => $adults, 'ages' => array_values($ages)]];
            }
        }

        $units = [];
        $taken = [];
        $leftAdults = $adults;
        $leftAges = array_values($ages);
        while (($leftAdults > 0 || $leftAges !== []) && count($units) < self::MAX_UNITS) {
            $added = false;
            foreach ($candidates as $candidate) {
                $roomId = $candidate['room']->id;
                if (($taken[$roomId] ?? 0) >= $candidate['units']) {
                    continue;
                }
                $fit = self::fit($candidate['room'], $leftAdults, $leftAges);
                // Children never sleep without an adult: keep one for those left.
                if ($fit['adults'] > 1 && $fit['adults'] === $leftAdults && count($fit['ages']) < count($leftAges)) {
                    $fit = self::fit($candidate['room'], $leftAdults - 1, $leftAges);
                }
                if ($fit['adults'] < 1) {
                    continue;
                }
                $units[] = ['room' => $roomId, 'plan' => $candidate['plan'], 'adults' => $fit['adults'], 'ages' => $fit['ages']];
                $taken[$roomId] = ($taken[$roomId] ?? 0) + 1;
                $leftAdults -= $fit['adults'];
                array_splice($leftAges, 0, count($fit['ages']));
                $added = true;
                break;
            }
            if (!$added) {
                break;
            }
        }

        return $units;
    }

    /**
     * Guests of the party the rooms chosen do not host.
     *
     * @param array<int,array{adults:int,ages:int[]}> $units
     * @param int[] $ages
     * @return array{adults:int,children:int}
     */
    public static function unplaced(array $units, int $adults, array $ages): array
    {
        $placedAdults = 0;
        $placedChildren = 0;
        foreach ($units as $unit) {
            $placedAdults += (int) $unit['adults'];
            $placedChildren += count($unit['ages']);
        }

        return ['adults' => max(0, $adults - $placedAdults), 'children' => max(0, count($ages) - $placedChildren)];
    }
}
