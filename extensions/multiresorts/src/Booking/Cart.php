<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Rooms chosen by a visitor before booking, kept in the session: one hotel,
 * one stay, one line per room with its guests and rate plan, with the
 * services and activities of the stay. Without rooms, the cart holds
 * activities booked alone at one hotel, and the stay spans their days.
 * Prices are never stored: they are computed again at each step. A new
 * choice replaces the previous one.
 */
final class Cart
{
    public const SESSION_KEY = 'mr_booking_cart';
    public const MAX_ITEMS = 10;
    /** Activities a cart holds at most. */
    public const MAX_ACTIVITIES = 10;
    /** Seconds without activity after which the cart is emptied. */
    public const LIFETIME = 7200;

    /** @var array */
    private $storage;
    /** @var array{hotel:int,arrival:string,departure:string,items:array,touched:int} */
    private $data;

    /**
     * @param array $storage Session (or any array) holding the cart, by reference.
     */
    public function __construct(array &$storage, int $now)
    {
        $this->storage = &$storage;
        $data = $storage[self::SESSION_KEY] ?? null;
        $valid = is_array($data)
            && is_int($data['hotel'] ?? null)
            && is_string($data['arrival'] ?? null)
            && is_string($data['departure'] ?? null)
            && is_array($data['items'] ?? null)
            && is_int($data['touched'] ?? null)
            && $data['touched'] >= $now - self::LIFETIME;
        $this->data = $valid ? $data : self::emptyData();
        if (!$valid && isset($storage[self::SESSION_KEY])) {
            unset($storage[self::SESSION_KEY]);
        }
    }

    /**
     * Replace the content of the cart with the rooms chosen on a hotel page,
     * each with its guests. The services chosen are kept for the same hotel
     * and stay, the activities booked alone at this hotel when the stay
     * covers their day.
     *
     * @param array<int,array{room:int,plan:int,adults:int,ages:int[]}> $units
     * @throws \InvalidArgumentException When a room or its guests are not valid.
     */
    public function replace(int $hotelId, string $arrival, string $departure, array $units, int $now): void
    {
        if ($hotelId <= 0 || !Stay::isDate($arrival) || !Stay::isDate($departure) || $departure <= $arrival || $units === [] || count($units) > self::MAX_ITEMS) {
            throw new \InvalidArgumentException('Invalid rooms.');
        }

        $items = [];
        foreach (array_values($units) as $unit) {
            $ages = array_values(array_map('intval', $unit['ages'] ?? []));
            if (
                (int) ($unit['room'] ?? 0) <= 0
                || (int) ($unit['plan'] ?? -1) < 0
                || (int) ($unit['adults'] ?? 0) < 1
                || (int) $unit['adults'] > SearchRequest::MAX_ADULTS
                || count($ages) > SearchRequest::MAX_CHILDREN
                || array_filter($ages, static function ($age) {
                    return $age < 0 || $age > Stay::MAX_CHILD_AGE;
                }) !== []
            ) {
                throw new \InvalidArgumentException('Invalid room guests.');
            }
            $items[] = [
                'key' => bin2hex(random_bytes(6)),
                'room' => (int) $unit['room'],
                'plan' => (int) $unit['plan'],
                'adults' => (int) $unit['adults'],
                'ages' => $ages
            ];
        }

        $same = $this->holds($hotelId, $arrival, $departure);
        $activities = $same ? $this->activities() : [];
        if ($this->isActivityOnly() && $this->data['hotel'] === $hotelId) {
            $activities = array_values(array_filter($this->activities(), static function (array $item) use ($arrival, $departure) {
                return $item['date'] >= $arrival && $item['date'] <= $departure;
            }));
        }
        $this->data = [
            'hotel' => $hotelId,
            'arrival' => $arrival,
            'departure' => $departure,
            'items' => $items,
            'extras' => $same ? $this->extras() : [],
            'activities' => $activities,
            'coupon' => $same ? $this->coupon() : '',
            'touched' => 0
        ];
        $this->touch($now);
    }

    /**
     * Whether the cart holds rooms of this hotel for this stay.
     */
    public function holds(int $hotelId, string $arrival, string $departure): bool
    {
        return $this->data['items'] !== [] && $this->data['hotel'] === $hotelId && $this->data['arrival'] === $arrival && $this->data['departure'] === $departure;
    }

    /**
     * Services chosen by the guest, with their quantity (0 removes one).
     *
     * @param array<int|string,mixed> $quantities Service id => quantity.
     */
    public function setExtras(array $quantities, int $now): void
    {
        // The services go with the rooms and nights of a stay.
        if ($this->isEmpty() || $this->isActivityOnly()) {
            return;
        }
        $extras = $this->extras();
        foreach (array_slice($quantities, 0, 50, true) as $id => $quantity) {
            $id = (int) $id;
            $quantity = is_numeric($quantity) ? (int) $quantity : 0;
            if ($id <= 0) {
                continue;
            }
            if ($quantity > 0) {
                $extras[$id] = min(99, $quantity);
            } else {
                unset($extras[$id]);
            }
        }
        $this->data['extras'] = $extras;
        $this->touch($now);
    }

    /**
     * @return array<int,int> Service id => quantity chosen.
     */
    public function extras(): array
    {
        $extras = [];
        foreach (is_array($this->data['extras'] ?? null) ? $this->data['extras'] : [] as $id => $quantity) {
            if ((int) $id > 0 && (int) $quantity > 0) {
                $extras[(int) $id] = (int) $quantity;
            }
        }

        return $extras;
    }

    /**
     * Add an activity session for some participants, to the stay or to the
     * activities booked alone.
     *
     * @throws \InvalidArgumentException When the session or the participants are not valid.
     */
    public function addActivity(int $activityId, string $date, string $time, int $adults, int $children, int $now): void
    {
        if ($this->isEmpty()) {
            throw new \InvalidArgumentException('Invalid activity.');
        }
        $this->appendActivity($activityId, $date, $time, $adults, $children);
        $this->spanActivities();
        $this->touch($now);
    }

    /**
     * Book an activity alone, from its page: with rooms of this hotel whose
     * stay covers the day, it joins the stay; else the cart holds the
     * activities booked alone at this hotel, those of another hotel or a
     * stay being replaced.
     *
     * @throws \InvalidArgumentException When the session or the participants are not valid.
     */
    public function bookActivity(int $hotelId, int $activityId, string $date, string $time, int $adults, int $children, int $now): void
    {
        if ($hotelId <= 0 || !Stay::isDate($date)) {
            throw new \InvalidArgumentException('Invalid activity.');
        }
        if ($this->data['items'] !== [] && $this->data['hotel'] === $hotelId && $date >= $this->arrival() && $date <= $this->departure()) {
            $this->addActivity($activityId, $date, $time, $adults, $children, $now);
            return;
        }
        $keep = $this->isActivityOnly() && $this->data['hotel'] === $hotelId;
        $previous = $this->data;
        $this->data = [
            'hotel' => $hotelId,
            'arrival' => $date,
            'departure' => $date,
            'items' => [],
            'extras' => [],
            'activities' => $keep ? $this->activities() : [],
            'coupon' => '',
            'touched' => 0
        ];
        try {
            $this->appendActivity($activityId, $date, $time, $adults, $children);
        } catch (\InvalidArgumentException $exception) {
            $this->data = $previous;
            throw $exception;
        }
        $this->spanActivities();
        $this->touch($now);
    }

    public function removeActivity(string $key, int $now): void
    {
        $this->data['activities'] = array_values(array_filter($this->activities(), static function (array $item) use ($key) {
            return !hash_equals((string) $item['key'], $key);
        }));
        if ($this->data['items'] === [] && $this->data['activities'] === []) {
            $this->clear();
            return;
        }
        $this->spanActivities();
        $this->touch($now);
    }

    /**
     * Whether the cart holds activities booked alone, without rooms.
     */
    public function isActivityOnly(): bool
    {
        return $this->data['items'] === [] && $this->activities() !== [];
    }

    /**
     * @return array<int,array{key:string,activity:int,date:string,time:string,adults:int,children:int}>
     */
    public function activities(): array
    {
        $activities = [];
        foreach (is_array($this->data['activities'] ?? null) ? $this->data['activities'] : [] as $item) {
            if (is_array($item) && isset($item['key'], $item['activity'], $item['date'], $item['time'], $item['adults'], $item['children'])) {
                $activities[] = $item;
            }
        }

        return $activities;
    }

    /**
     * Promo code typed by the guest; empty removes it.
     */
    public function setCoupon(string $code, int $now): void
    {
        // A promo code takes its amount off the rooms: without rooms, none.
        if ($this->isEmpty() || $this->isActivityOnly()) {
            return;
        }
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9_-]/', '', $code));
        $this->data['coupon'] = substr($code, 0, 50);
        $this->touch($now);
    }

    public function coupon(): string
    {
        return is_string($this->data['coupon'] ?? null) ? $this->data['coupon'] : '';
    }

    public function remove(string $key, int $now): void
    {
        $this->data['items'] = array_values(array_filter($this->data['items'], static function (array $item) use ($key) {
            return !hash_equals((string) $item['key'], $key);
        }));
        $this->data['items'] === [] ? $this->clear() : $this->touch($now);
    }

    public function clear(): void
    {
        $this->data = self::emptyData();
        unset($this->storage[self::SESSION_KEY]);
    }

    public function isEmpty(): bool
    {
        return $this->data['items'] === [] && $this->activities() === [];
    }

    public function hotelId(): int
    {
        return $this->data['hotel'];
    }

    public function arrival(): string
    {
        return $this->data['arrival'];
    }

    public function departure(): string
    {
        return $this->data['departure'];
    }

    /**
     * @return array<int,array{key:string,room:int,plan:int,adults:int,ages:int[]}>
     */
    public function items(): array
    {
        return $this->data['items'];
    }

    private function appendActivity(int $activityId, string $date, string $time, int $adults, int $children): void
    {
        if ($activityId <= 0 || !Stay::isDate($date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)
            || $adults < 0 || $children < 0 || $adults + $children < 1 || $adults + $children > 50
            || count($this->activities()) >= self::MAX_ACTIVITIES) {
            throw new \InvalidArgumentException('Invalid activity.');
        }
        $this->data['activities'][] = [
            'key' => bin2hex(random_bytes(6)),
            'activity' => $activityId,
            'date' => $date,
            'time' => $time,
            'adults' => $adults,
            'children' => $children
        ];
    }

    /**
     * Without rooms, the "stay" goes from the first activity to the last one.
     */
    private function spanActivities(): void
    {
        if ($this->data['items'] !== [] || $this->activities() === []) {
            return;
        }
        $dates = array_column($this->activities(), 'date');
        $this->data['arrival'] = min($dates);
        $this->data['departure'] = max($dates);
    }

    private function touch(int $now): void
    {
        $this->data['touched'] = $now;
        $this->storage[self::SESSION_KEY] = $this->data;
    }

    private static function emptyData(): array
    {
        return ['hotel' => 0, 'arrival' => '', 'departure' => '', 'items' => [], 'extras' => [], 'activities' => [], 'coupon' => '', 'touched' => 0];
    }
}
