<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Bookings;

use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Booking\RoomUnits;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * The booking planning of a hotel over some days: one line per room of each
 * room type, the rooms booked as bars from the middle of the arrival day to
 * the middle of the departure day, the rooms left and the occupancy of each
 * day, and the arrivals and departures of the day for the front desk.
 *
 * Bookings without a room of their own (made before the rooms were numbered,
 * or more rooms than the stock) are drawn on "to place" lines under their
 * room type, from which the hotel moves them to a room.
 *
 * Two stays on one room are a conflict: the one placed second goes to the
 * "to place" lines. A guest already there keeps the room; then a stay
 * imported from a platform, which is that room on the platform, keeps it
 * before a booking of the hotel still to come, which can move.
 */
final class Planning
{
    public const REQUEST = 'request';
    public const AWAITING = 'awaiting';
    public const CONFIRMED = 'confirmed';
    public const IN_HOUSE = 'inhouse';
    public const DEPARTED = 'departed';
    public const EXTERNAL = 'external';
    public const TONES = [self::CONFIRMED, self::IN_HOUSE, self::DEPARTED, self::REQUEST, self::AWAITING, self::EXTERNAL];

    public const LENGTHS = [14, 30, 60];

    /** @var string */
    private $first;
    /** @var int */
    private $days;
    /** @var string */
    private $today;

    public function __construct(string $first, int $days, string $today)
    {
        $this->first = $first;
        $this->days = max(1, $days);
        $this->today = $today;
    }

    public function last(): string
    {
        return Stay::addDays($this->first, $this->days - 1);
    }

    /**
     * Colour of a booking on the planning.
     */
    public static function tone(string $status, string $arrival, string $departure, string $today): string
    {
        if ($status === BookingStatus::PENDING) {
            return self::REQUEST;
        }
        if ($status === BookingStatus::AWAITING_PAYMENT) {
            return self::AWAITING;
        }
        if ($departure < $today) {
            return self::DEPARTED;
        }

        return $arrival <= $today ? self::IN_HOUSE : self::CONFIRMED;
    }

    /**
     * @param array<int,array{id:int,title:string,stock:int,unit_names:string}> $rooms
     * @param array<int,array<string,mixed>> $stays Rows of PlanningRepository::stays().
     * @param array<int,array{room:int,start:string,end:string,quantity:int}> $closings
     */
    public function build(array $rooms, array $stays, array $closings): array
    {
        $days = [];
        $dates = [];
        for ($index = 0; $index < $this->days; $index++) {
            $date = Stay::addDays($this->first, $index);
            $dates[$index] = $date;
            $weekday = Stay::weekday($date);
            $days[$index] = [
                'date' => $date,
                'day' => (int) substr($date, 8, 2),
                'weekday' => $weekday,
                'weekend' => $weekday >= 6,
                'today' => $date === $this->today,
                'arrivals' => 0,
                'departures' => 0,
                'occupancy' => null
            ];
        }

        $types = [];
        foreach ($rooms as $room) {
            $types[$room['id']] = [
                'id' => $room['id'],
                'title' => $room['title'],
                'stock' => $room['stock'],
                'units' => [],
                'unplaced' => [],
                'booked' => array_fill(0, $this->days, 0),
                'closed' => array_fill(0, $this->days, 0),
                'left' => []
            ];
            foreach (RoomUnits::names($room['stock'], $room['unit_names']) as $unit => $name) {
                $types[$room['id']]['units'][$unit] = ['unit' => $unit, 'name' => $name, 'bars' => []];
            }
        }

        foreach ($closings as $closing) {
            if (!isset($types[$closing['room']])) {
                continue;
            }
            foreach ($dates as $index => $date) {
                if ($date >= $closing['start'] && $date <= $closing['end']) {
                    $types[$closing['room']]['closed'][$index] += $closing['quantity'];
                }
            }
        }

        $arrivals = [];
        $departures = [];
        $unplaced = [];
        // Who keeps a room first: the guests already there, then the stays of a platform.
        $today = self::timestamp($this->today);
        $arrived = array_filter($stays, static function (array $stay) use ($today) {
            return (int) $stay['arrival'] <= $today;
        });
        $imported = array_filter(array_diff_key($stays, $arrived), static function (array $stay) {
            return ($stay['id_calendar'] ?? null) !== null;
        });
        foreach (array_merge($arrived, $imported, array_diff_key($stays, $arrived, $imported)) as $stay) {
            $roomId = (int) $stay['id_room'];
            if (!isset($types[$roomId])) {
                continue;
            }
            $bar = $this->bar($stay);
            foreach ($dates as $index => $date) {
                if ($date >= $bar['arrival'] && $date < $bar['departure']) {
                    $types[$roomId]['booked'][$index]++;
                }
                if ($date === $bar['arrival']) {
                    $arrivals[$index][$bar['booking']] = true;
                }
                if ($date === $bar['departure']) {
                    $departures[$index][$bar['booking']] = true;
                }
            }

            $unit = $bar['unit'];
            if ($unit !== null && isset($types[$roomId]['units'][$unit]) && !self::overlaps($types[$roomId]['units'][$unit]['bars'], $bar)) {
                $types[$roomId]['units'][$unit]['bars'][] = $bar;
            } else {
                // A booking given a room already taken, or beyond the stock, is a conflict.
                $bar['conflict'] = $unit !== null;
                $bar['unit'] = null;
                $unplaced[$roomId][] = $bar;
            }
        }

        foreach ($unplaced as $roomId => $bars) {
            $types[$roomId]['unplaced'] = self::lanes($bars);
        }

        foreach ($days as $index => &$day) {
            $capacity = 0;
            $booked = 0;
            foreach ($types as &$type) {
                $closed = min($type['stock'], $type['closed'][$index]);
                $type['closed'][$index] = $closed;
                $type['left'][$index] = $type['stock'] - $closed - $type['booked'][$index];
                $capacity += $type['stock'] - $closed;
                $booked += $type['booked'][$index];
            }
            unset($type);
            $day['occupancy'] = $capacity > 0 ? (int) round(min($booked, $capacity) / $capacity * 100) : null;
            $day['arrivals'] = count($arrivals[$index] ?? []);
            $day['departures'] = count($departures[$index] ?? []);
        }
        unset($day);

        return [
            'days' => $days,
            'months' => $this->months($dates),
            'rooms' => array_values(array_map(static function (array $type) {
                $type['units'] = array_values($type['units']);
                return $type;
            }, $types))
        ];
    }

    /**
     * Bookings arriving and leaving today, one entry per booking with its
     * rooms and the amount left to pay.
     *
     * @param array<int,array{id:int,title:string,stock:int,unit_names:string}> $rooms
     * @param array<int,array<string,mixed>> $stays Rows of PlanningRepository::stays() over today.
     * @return array{arrivals:array,departures:array,inhouse:int}
     */
    public function frontDesk(array $rooms, array $stays): array
    {
        $names = [];
        foreach ($rooms as $room) {
            $names[$room['id']] = RoomUnits::names($room['stock'], $room['unit_names']);
        }

        $desk = ['arrivals' => [], 'departures' => [], 'inhouse' => 0];
        $inHouse = [];
        foreach ($stays as $stay) {
            $bar = $this->bar($stay);
            $roomId = (int) $stay['id_room'];
            $roomLabel = (string) ($rooms[$roomId]['title'] ?? $stay['room_title']);
            if ($bar['unit'] !== null && isset($names[$roomId][$bar['unit']])) {
                $roomLabel .= ' · ' . $names[$roomId][$bar['unit']];
            }
            if ($bar['arrival'] <= $this->today && $bar['departure'] > $this->today && $stay['status'] === BookingStatus::CONFIRMED) {
                $inHouse[$bar['booking']] = true;
            }
            foreach (['arrivals' => $bar['arrival'], 'departures' => $bar['departure']] as $list => $date) {
                if ($date !== $this->today) {
                    continue;
                }
                $entry = $desk[$list][$bar['booking']] ?? [
                    'booking' => $bar['booking'],
                    'reference' => $bar['reference'],
                    'name' => $bar['name'],
                    'tone' => $bar['tone'],
                    'platform' => $bar['platform'],
                    'nights' => $bar['nights'],
                    'adults' => 0,
                    'children' => 0,
                    'rooms' => [],
                    'balance' => $bar['balance']
                ];
                $entry['adults'] += $bar['adults'];
                $entry['children'] += $bar['children'];
                $entry['rooms'][] = $roomLabel;
                $desk[$list][$bar['booking']] = $entry;
            }
        }
        $desk['arrivals'] = array_values($desk['arrivals']);
        $desk['departures'] = array_values($desk['departures']);
        $desk['inhouse'] = count($inHouse);

        return $desk;
    }

    /**
     * A room booked as a bar: its place in the days shown (first and last
     * day, cut when the stay goes beyond them) and what the tooltip shows.
     */
    private function bar(array $stay): array
    {
        $arrival = gmdate('Y-m-d', (int) $stay['arrival']);
        $departure = gmdate('Y-m-d', (int) $stay['departure']);
        $start = Stay::daysBetween($this->first, $arrival);
        $end = Stay::daysBetween($this->first, $departure);
        $external = ($stay['id_calendar'] ?? null) !== null;
        $name = trim((string) $stay['firstname'] . ' ' . (string) $stay['lastname']);
        if ($name === '') {
            // A stay of a platform without a guest name is shown by its platform.
            $name = trim((string) ($stay['company'] ?? '')) ?: ($external ? '' : (string) $stay['reference']);
        }
        $ages = trim((string) ($stay['children_ages'] ?? ''));
        $total = self::cents($stay['total']);
        $paid = self::cents($stay['paid']);

        return [
            'line' => (int) $stay['line'],
            'booking' => (int) $stay['id'],
            'reference' => (string) $stay['reference'],
            'status' => (string) $stay['status'],
            'tone' => $external ? self::EXTERNAL : self::tone((string) $stay['status'], $arrival, $departure, $this->today),
            'external' => $external,
            'platform' => $external ? (string) ($stay['platform'] ?? '') : '',
            'conflict' => false,
            'name' => $name,
            'room' => (int) $stay['id_room'],
            'unit' => $stay['unit'] !== null && (int) $stay['unit'] > 0 ? (int) $stay['unit'] : null,
            'arrival' => $arrival,
            'departure' => $departure,
            'nights' => Stay::daysBetween($arrival, $departure),
            'start' => max(0, $start),
            'end' => min($this->days - 1, $end),
            'cutStart' => $start < 0,
            'cutEnd' => $end > $this->days - 1,
            'adults' => (int) $stay['adults'],
            'children' => $ages === '' ? 0 : count(explode(',', $ages)),
            'total' => $total,
            'paid' => $paid,
            'balance' => max(0, $total - $paid)
        ];
    }

    /**
     * Whether a bar shares a night with one of the bars of a line.
     */
    private static function overlaps(array $bars, array $bar): bool
    {
        foreach ($bars as $other) {
            if ($other['arrival'] < $bar['departure'] && $other['departure'] > $bar['arrival']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bars spread over as few lines as possible, none sharing a night.
     *
     * @return array<int,array> Lines of bars.
     */
    private static function lanes(array $bars): array
    {
        usort($bars, static function (array $a, array $b) {
            return [$a['arrival'], $a['line']] <=> [$b['arrival'], $b['line']];
        });
        $lanes = [];
        foreach ($bars as $bar) {
            foreach ($lanes as &$lane) {
                if (!self::overlaps($lane, $bar)) {
                    $lane[] = $bar;
                    continue 2;
                }
            }
            unset($lane);
            $lanes[] = [$bar];
        }

        return $lanes;
    }

    /**
     * Months over the days: first day index and number of days shown.
     *
     * @param string[] $dates
     * @return array<int,array{month:string,start:int,span:int}>
     */
    private function months(array $dates): array
    {
        $months = [];
        foreach ($dates as $index => $date) {
            $month = substr($date, 0, 7);
            $last = count($months) - 1;
            if ($last >= 0 && $months[$last]['month'] === $month) {
                $months[$last]['span']++;
            } else {
                $months[] = ['month' => $month, 'start' => $index, 'span' => 1];
            }
        }

        return $months;
    }

    private static function timestamp(string $date): int
    {
        return gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private static function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
