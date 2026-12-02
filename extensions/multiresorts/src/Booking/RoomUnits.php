<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

/**
 * The rooms of a room type, one by one: their names (the numbers given on
 * the room type, else "#1", "#2"…), and the room given to each room of a
 * booking, the first one free over the whole stay.
 */
final class RoomUnits
{
    /**
     * Names of the rooms, from 1 to the stock.
     *
     * @param string $names Numbers given on the room type, separated by commas or lines.
     * @return array<int,string> Unit => name.
     */
    public static function names(int $stock, string $names): array
    {
        $given = array_values(array_filter(array_map('trim', preg_split('/[,;\r\n]+/', $names) ?: []), static function (string $name) {
            return $name !== '';
        }));
        $units = [];
        for ($unit = 1; $unit <= max(0, $stock); $unit++) {
            $units[$unit] = mb_substr($given[$unit - 1] ?? ('#' . $unit), 0, 20);
        }

        return $units;
    }

    /**
     * First room free for each room booked.
     *
     * @param int[] $roomIds Room type of each room booked, in order.
     * @param array<int,int[]> $occupied Room type => units taken by other bookings over the stay.
     * @param array<int,int> $stock Room type => rooms.
     * @return array<int,int|null> Index of the room booked => unit, null when none is free.
     */
    public static function assign(array $roomIds, array $occupied, array $stock): array
    {
        $taken = $occupied;
        $units = [];
        foreach (array_values($roomIds) as $index => $roomId) {
            $units[$index] = null;
            for ($unit = 1; $unit <= (int) ($stock[$roomId] ?? 0); $unit++) {
                if (!in_array($unit, $taken[$roomId] ?? [], true)) {
                    $units[$index] = $unit;
                    $taken[$roomId][] = $unit;
                    break;
                }
            }
        }

        return $units;
    }
}
