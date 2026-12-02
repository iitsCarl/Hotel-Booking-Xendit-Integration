<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Events of the calendar of one room given to a platform: the stays on this
 * room, and the nights this room cannot be sold because its room type is
 * closed or has stays without a room of their own ("to place").
 *
 * Rooms are given to the stays from the lowest number (RoomUnits), so the
 * closings and the stays to place take, night by night, the free rooms with
 * the highest numbers. The stays imported from the platform itself are left
 * out: it knows them, and sending them back would come back as echoes. The
 * stays of the other platforms are included, which keeps them in step. A room
 * beyond the stock is closed over the whole feed.
 */
final class CalendarExport
{
    public const STAY_SUMMARY = 'Reserved';
    public const CLOSED_SUMMARY = 'Not available';

    /**
     * @param array<int,array{booking:int,line:int,unit:?int,arrival:string,departure:string,calendar:?int,stamp:int}> $stays
     *        Rooms booked of the room type that hold their room (departure exclusive).
     * @param array<int,array{start:string,end:string,quantity:int}> $closings Closings of the room type (end: last night closed).
     * @param int $calendarId Calendar the feed is given to, whose own stays are left out.
     * @return array<int,array{id:string,start:string,end:string,summary:string,stamp:int}>
     */
    public static function events(int $roomId, int $unit, int $stock, array $stays, array $closings, int $calendarId, string $from, string $until): array
    {
        // A room beyond the stock (lowered since) must not be sold by the platform.
        if ($unit < 1 || $unit > $stock) {
            return [[
                'id' => 'missing-' . $roomId . '-' . $unit,
                'start' => $from,
                'end' => Stay::addDays($until, 1),
                'summary' => self::CLOSED_SUMMARY,
                'stamp' => 0
            ]];
        }

        $events = [];
        $taken = [];
        $extra = [];
        foreach ($stays as $stay) {
            $first = max($from, $stay['arrival']);
            $last = min($until, Stay::addDays($stay['departure'], -1));
            $placed = $stay['unit'] !== null && $stay['unit'] >= 1 && $stay['unit'] <= $stock;
            for ($night = $first; $night <= $last; $night = Stay::addDays($night, 1)) {
                if ($placed) {
                    $taken[$night][$stay['unit']] = true;
                } else {
                    $extra[$night] = ($extra[$night] ?? 0) + 1;
                }
            }
            if ($placed && $stay['unit'] === $unit && $stay['calendar'] !== $calendarId && $first <= $last) {
                $events[] = [
                    'id' => 'booking-' . $stay['booking'] . '-' . $stay['line'],
                    'start' => $stay['arrival'],
                    'end' => $stay['departure'],
                    'summary' => self::STAY_SUMMARY,
                    'stamp' => $stay['stamp']
                ];
            }
        }
        foreach ($closings as $closing) {
            for ($night = max($from, $closing['start']); $night <= min($until, $closing['end']); $night = Stay::addDays($night, 1)) {
                $extra[$night] = ($extra[$night] ?? 0) + max(0, $closing['quantity']);
            }
        }

        // Nights this room is taken by a closing or a stay to place.
        ksort($extra);
        $blocked = [];
        foreach ($extra as $night => $count) {
            if ($count <= 0 || isset($taken[$night][$unit])) {
                continue;
            }
            $free = [];
            for ($candidate = $stock; $candidate >= 1; $candidate--) {
                if (!isset($taken[$night][$candidate])) {
                    $free[] = $candidate;
                }
            }
            if (in_array($unit, array_slice($free, 0, $count), true)) {
                $blocked[] = $night;
            }
        }

        $start = null;
        $previous = null;
        foreach (array_merge($blocked, [null]) as $night) {
            if ($start !== null && ($night === null || $night !== Stay::addDays($previous, 1))) {
                $events[] = [
                    'id' => 'closed-' . $roomId . '-' . $unit . '-' . $start,
                    'start' => $start,
                    'end' => Stay::addDays($previous, 1),
                    'summary' => self::CLOSED_SUMMARY,
                    'stamp' => gmmktime(0, 0, 0, (int) substr($start, 5, 2), (int) substr($start, 8, 2), (int) substr($start, 0, 4))
                ];
                $start = null;
            }
            if ($night !== null && $start === null) {
                $start = $night;
            }
            $previous = $night;
        }

        return $events;
    }
}
