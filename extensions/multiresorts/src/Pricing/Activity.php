<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Activity offered to the guests of some hotels (tour, class, excursion…):
 * a price per adult and per child, VAT included, a duration, and a capacity
 * for each session. Its sessions give the days and times it takes place;
 * each may replace the prices and the capacity.
 */
final class Activity
{
    /** @var int */
    public $id;
    /** @var string */
    public $title;
    /** @var string */
    public $description;
    /** @var int[] Hotels offering the activity; empty for every hotel. */
    public $hotelIds;
    /** @var int Duration, in minutes. */
    public $duration;
    /** @var int Participants of a session. */
    public $capacity;
    /** @var int Price per adult, in cents. */
    public $price;
    /** @var int Price per child, in cents. */
    public $childPrice;
    /** @var float */
    public $vatRate;
    /** @var array{id:int,file:string}|array{} First photo (row of pm_hotel_activity_file), empty without photo. */
    public $image = [];
    /** @var array<int,array{start:string,end:string,days:int[],times:string[],price:?int,childPrice:?int,capacity:?int}> Sessions. */
    public $sessions = [];
    /** @var bool Whether the activity may be booked alone, without a stay (a spa day, a tour for passers-by). */
    public $standalone = true;
    /** @var int|null Price per child given for the activity; null when a child pays as an adult. */
    private $ownChildPrice;

    /**
     * @param int[] $hotelIds
     * @param int|null $childPrice Null: the price of an adult.
     */
    public function __construct(int $id, string $title, int $price, ?int $childPrice = null, int $capacity = 10, int $duration = 60, array $hotelIds = [], float $vatRate = 0.0, string $description = '')
    {
        $this->id = $id;
        $this->title = $title;
        $this->price = max(0, $price);
        $this->ownChildPrice = $childPrice !== null ? max(0, $childPrice) : null;
        $this->childPrice = $this->ownChildPrice ?? $this->price;
        $this->capacity = max(1, $capacity);
        $this->duration = max(0, $duration);
        $this->hotelIds = array_values(array_unique(array_map('intval', $hotelIds)));
        $this->vatRate = max(0.0, $vatRate);
        $this->description = $description;
    }

    /**
     * Add a session: from $start to $end (Y-m-d), on some ISO weekdays
     * (empty for every day), at some times ("09:30").
     *
     * @param int[] $days
     * @param string[] $times
     */
    public function addSession(string $start, string $end, array $days, array $times, ?int $price = null, ?int $childPrice = null, ?int $capacity = null): void
    {
        $times = array_values(array_unique(array_filter(array_map('trim', $times), static function (string $time) {
            return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time);
        })));
        sort($times);
        $this->sessions[] = [
            'start' => $start,
            'end' => $end,
            'days' => array_values(array_intersect(array_map('intval', $days), [1, 2, 3, 4, 5, 6, 7])),
            'times' => $times,
            'price' => $price,
            'childPrice' => $childPrice,
            'capacity' => $capacity !== null && $capacity > 0 ? $capacity : null
        ];
    }

    public function isOfferedBy(int $hotelId): bool
    {
        return $this->hotelIds === [] || in_array($hotelId, $this->hotelIds, true);
    }

    /**
     * Sessions between two days, with their places left.
     *
     * @param array<string,int> $booked "Y-m-d H:i" => participants already booked.
     * @return array<string,array{date:string,time:string,price:int,childPrice:int,capacity:int,left:int}> "Y-m-d H:i" => slot, in time order.
     */
    public function slots(string $from, string $to, array $booked = []): array
    {
        $slots = [];
        foreach ($this->sessions as $session) {
            $start = max($from, $session['start']);
            $end = min($to, $session['end']);
            for ($date = $start; $date <= $end; $date = Stay::addDays($date, 1)) {
                if ($session['days'] !== [] && !in_array(Stay::weekday($date), $session['days'], true)) {
                    continue;
                }
                foreach ($session['times'] as $time) {
                    $key = $date . ' ' . $time;
                    $capacity = $session['capacity'] ?? $this->capacity;
                    $price = $session['price'] ?? $this->price;
                    $slots[$key] = [
                        'date' => $date,
                        'time' => $time,
                        'price' => $price,
                        // Each value of a session replaces that of the activity; a child pays as an adult without a price of its own.
                        'childPrice' => $session['childPrice'] ?? $this->ownChildPrice ?? $price,
                        'capacity' => $capacity,
                        'left' => max(0, $capacity - (int) ($booked[$key] ?? 0))
                    ];
                }
            }
        }
        ksort($slots);

        return $slots;
    }

    /**
     * Lowest price of an adult among the sessions still to come, in cents:
     * the "from" price of the activity. Without such a session, its price.
     */
    public function fromPrice(string $today): int
    {
        $prices = [];
        foreach ($this->sessions as $session) {
            if ($session['end'] >= $today && $session['times'] !== []) {
                $prices[] = $session['price'] ?? $this->price;
            }
        }

        return $prices !== [] ? min($prices) : $this->price;
    }

    /**
     * The first days with a session from a day on, $maxDays at most within
     * $horizon days, each with its times and their places left. On the first
     * day, the sessions before $notBefore ("H:i", the time now) have started.
     *
     * @param array<string,int> $booked "Y-m-d H:i" => participants already booked.
     * @return array<int,array{date:string,slots:array<int,array{time:string,left:int}>}>
     */
    public function upcomingDays(string $from, int $horizon, int $maxDays, array $booked = [], string $notBefore = ''): array
    {
        if ($horizon < 1 || $maxDays < 1) {
            return [];
        }
        $days = [];
        foreach ($this->slots($from, Stay::addDays($from, $horizon - 1), $booked) as $slot) {
            if ($slot['date'] === $from && $slot['time'] < $notBefore) {
                continue;
            }
            if (!isset($days[$slot['date']])) {
                if (count($days) >= $maxDays) {
                    break;
                }
                $days[$slot['date']] = ['date' => $slot['date'], 'slots' => []];
            }
            $days[$slot['date']]['slots'][] = ['time' => $slot['time'], 'left' => $slot['left']];
        }

        return array_values($days);
    }

    /**
     * Price of a slot for some participants, in cents.
     *
     * @param array{price:int,childPrice:int} $slot
     */
    public static function amount(array $slot, int $adults, int $children): int
    {
        return $slot['price'] * max(0, $adults) + $slot['childPrice'] * max(0, $children);
    }

    /**
     * VAT included in an amount, in cents.
     */
    public function vatOf(int $amount): int
    {
        return $this->vatRate > 0 ? (int) round($amount - $amount / (1 + $this->vatRate / 100)) : 0;
    }
}
