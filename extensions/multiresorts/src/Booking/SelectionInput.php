<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Rooms sent by a hotel page: one entry per room with its rate plan and,
 * when the visitor set them, its guests. Without script, the page sends the
 * number of rooms of each offer instead, completed here with rooms whose
 * guests are assigned later.
 */
final class SelectionInput
{
    /**
     * @param mixed $units List of {room, plan, adults, ages[]}.
     * @param mixed $quantities Room id => rate plan id => number of rooms, or null.
     * @return array<int,array{room:int,plan:int,adults:?int,ages:?int[]}>
     */
    public static function units($units, $quantities = null): array
    {
        $parsed = [];
        foreach (is_array($units) ? array_values($units) : [] as $unit) {
            if (!is_array($unit) || count($parsed) >= RoomSelection::MAX_UNITS) {
                continue;
            }
            $room = self::integer($unit['room'] ?? null, 1, PHP_INT_MAX);
            $plan = self::integer($unit['plan'] ?? null, 0, PHP_INT_MAX);
            if ($room === null || $plan === null) {
                continue;
            }
            $adults = self::integer($unit['adults'] ?? null, 1, SearchRequest::MAX_ADULTS);
            $ages = [];
            foreach (is_array($unit['ages'] ?? null) ? array_slice(array_values($unit['ages']), 0, SearchRequest::MAX_CHILDREN) : [] as $age) {
                $age = self::integer($age, 0, Stay::MAX_CHILD_AGE);
                if ($age !== null) {
                    $ages[] = $age;
                }
            }
            $parsed[] = ['room' => $room, 'plan' => $plan, 'adults' => $adults, 'ages' => $adults === null ? null : $ages];
        }

        if (!is_array($quantities)) {
            return $parsed;
        }

        // Rooms counted per offer: extra rooms are dropped, missing ones added.
        $wanted = [];
        foreach ($quantities as $room => $plans) {
            foreach (is_array($plans) ? $plans : [] as $plan => $quantity) {
                $room = self::integer($room, 1, PHP_INT_MAX);
                $plan = self::integer($plan, 0, PHP_INT_MAX);
                $quantity = self::integer($quantity, 0, RoomSelection::MAX_UNITS);
                if ($room !== null && $plan !== null && $quantity !== null) {
                    $wanted[$room . ':' . $plan] = $quantity;
                }
            }
        }
        $counts = [];
        $kept = [];
        foreach ($parsed as $unit) {
            $key = $unit['room'] . ':' . $unit['plan'];
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            if ($counts[$key] <= ($wanted[$key] ?? 0)) {
                $kept[] = $unit;
            }
        }
        foreach ($wanted as $key => $quantity) {
            [$room, $plan] = array_map('intval', explode(':', $key));
            for ($count = min($counts[$key] ?? 0, $quantity); $count < $quantity && count($kept) < RoomSelection::MAX_UNITS; $count++) {
                $kept[] = ['room' => $room, 'plan' => $plan, 'adults' => null, 'ages' => null];
            }
        }

        return $kept;
    }

    private static function integer($value, int $min, int $max): ?int
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || !preg_match('/^\d{1,9}$/', trim($value))) {
            return null;
        }
        $value = (int) trim($value);

        return $value >= $min && $value <= $max ? $value : null;
    }
}
