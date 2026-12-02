<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Settings;
use DevCarl\Extensions\Multiresorts\Pricing\StandardTerms;
use DevCarl\Extensions\Multiresorts\Pricing\Activity;
use DevCarl\Extensions\Multiresorts\Pricing\Coupon;
use DevCarl\Extensions\Multiresorts\Pricing\ExtraService;
use DevCarl\Extensions\Multiresorts\Pricing\OccupancyPricing;
use DevCarl\Extensions\Multiresorts\Pricing\Rate;
use DevCarl\Extensions\Multiresorts\Pricing\RatePlan;
use DevCarl\Extensions\Multiresorts\Pricing\Restriction;
use DevCarl\Extensions\Multiresorts\Pricing\RoomSpec;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Pricing\Tax;
use DevCarl\Extensions\Multiresorts\Pricing\TaxOverrides;

/**
 * Loads the pricing rules of a hotel for the price calculator. Dates are
 * stored as timestamps at midnight UTC and returned as Y-m-d; amounts are
 * returned in cents.
 */
final class PricingRepository
{
    /** @var PDO */
    private $db;
    /** @var int Language of the rate plan and tax names. */
    private $lang;

    /**
     * @param PDO $db
     */
    public function __construct($db, int $lang)
    {
        $this->db = $db;
        $this->lang = $lang;
    }

    /**
     * @return array<int,RoomSpec> Bookable rooms of the hotel, by id.
     */
    public function rooms(int $hotelId): array
    {
        $rows = $this->fetchAll(
            'SELECT r.id, r.id_hotel, r.stock, r.max_adults, r.max_children, r.max_people, r.min_people'
            . ' FROM pm_room r WHERE r.id_hotel = :hotel AND r.lang = :lang AND r.checked = 1'
            . $this->trashCondition('room', 'r') . ' ORDER BY r.`rank`, r.id',
            [':hotel' => $hotelId, ':lang' => $this->lang]
        );

        $rooms = [];
        foreach ($rows as $row) {
            $rooms[(int) $row['id']] = new RoomSpec(
                (int) $row['id'],
                (int) $row['id_hotel'],
                (int) $row['stock'],
                (int) $row['max_adults'],
                (int) $row['max_children'],
                (int) $row['max_people'],
                (int) $row['min_people']
            );
        }

        return $rooms;
    }

    /**
     * Rates of the hotel covering at least one night between two dates, with
     * their occupancy pricing resolved: period, then room, then hotel.
     *
     * @return Rate[]
     */
    public function rates(int $hotelId, string $from, string $to): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_rate WHERE id_hotel = :hotel AND checked = 1 AND start_date <= :to AND end_date >= :from',
            [':hotel' => $hotelId, ':from' => self::timestamp($from), ':to' => self::timestamp($to)]
        );
        if ($rows === []) {
            return [];
        }

        $hotelPricing = $this->hotelPricing($hotelId);
        $roomPricing = $this->roomPricing(array_map(static function (array $row) {
            return (int) $row['id_room'];
        }, $rows));

        $rates = [];
        foreach ($rows as $row) {
            $weekdayPrices = [];
            for ($day = 1; $day <= 7; $day++) {
                if ($row['price_' . $day] !== null && $row['price_' . $day] !== '') {
                    $weekdayPrices[$day] = self::cents($row['price_' . $day]);
                }
            }
            $periodPricing = self::pricing($row['people'], $row['price_extra_adult'], $row['price_extra_child'], $row['child_prices']);
            $rates[] = Rate::withOccupancy(
                (int) $row['id'],
                (int) $row['id_room'],
                gmdate('Y-m-d', (int) $row['start_date']),
                gmdate('Y-m-d', (int) $row['end_date']),
                self::cents($row['price']),
                $weekdayPrices,
                $periodPricing->inherit(($roomPricing[(int) $row['id_room']] ?? new OccupancyPricing())->inherit($hotelPricing))
            );
        }

        return $rates;
    }

    /**
     * Occupancy pricing set on the hotel.
     */
    public function hotelPricing(int $hotelId): OccupancyPricing
    {
        $row = $this->fetchAll(
            'SELECT pricing_people, pricing_extra_adult, pricing_extra_child, pricing_children FROM pm_hotel WHERE id = :hotel ORDER BY lang = :lang DESC LIMIT 1',
            [':hotel' => $hotelId, ':lang' => $this->lang]
        )[0] ?? null;

        return $row !== null
            ? self::pricing($row['pricing_people'], $row['pricing_extra_adult'], $row['pricing_extra_child'], $row['pricing_children'])
            : new OccupancyPricing();
    }

    /**
     * Occupancy pricing set on each room, without inheritance.
     *
     * @param int[] $roomIds
     * @return array<int,OccupancyPricing>
     */
    public function roomPricing(array $roomIds): array
    {
        $roomIds = array_values(array_unique(array_map('intval', $roomIds)));
        if ($roomIds === []) {
            return [];
        }

        [$in, $params] = self::idList($roomIds, 'room');
        $params[':lang'] = $this->lang;
        $pricing = [];
        foreach ($this->fetchAll(
            "SELECT id, pricing_people, pricing_extra_adult, pricing_extra_child, pricing_children FROM pm_room WHERE id IN ($in) AND lang = :lang",
            $params
        ) as $row) {
            $pricing[(int) $row['id']] = self::pricing($row['pricing_people'], $row['pricing_extra_adult'], $row['pricing_extra_child'], $row['pricing_children']);
        }

        return $pricing;
    }

    /**
     * Occupancy pricing from stored values: empty values inherit, amounts in
     * the currency are converted to cents.
     */
    public static function pricing($people, $extraAdult, $extraChild, $childPrices): OccupancyPricing
    {
        return new OccupancyPricing(
            $people !== null && $people !== '' ? (int) $people : null,
            $extraAdult !== null && $extraAdult !== '' ? self::cents($extraAdult) : null,
            $extraChild !== null && $extraChild !== '' ? self::cents($extraChild) : null,
            self::childPrices($childPrices)
        );
    }

    /**
     * Age brackets stored as JSON ([{"min":0,"max":2,"price":"0.00"}]), in
     * cents, or null when not set.
     *
     * @return array<int,array{min:int,max:int,price:int}>|null
     */
    public static function childPrices($json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }

        $decoded = json_decode((string) $json, true);
        if (!is_array($decoded)) {
            return null;
        }

        $brackets = [];
        foreach ($decoded as $bracket) {
            if (is_array($bracket) && isset($bracket['min'], $bracket['max'], $bracket['price']) && is_numeric($bracket['price'])) {
                $brackets[] = ['min' => (int) $bracket['min'], 'max' => (int) $bracket['max'], 'price' => self::cents($bracket['price'])];
            }
        }
        usort($brackets, static function (array $a, array $b) {
            return $a['min'] <=> $b['min'];
        });

        return $brackets;
    }

    /**
     * @return Restriction[]
     */
    public function restrictions(int $hotelId, string $from, string $to): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_restriction WHERE id_hotel = :hotel AND checked = 1 AND start_date <= :to AND end_date >= :from',
            [':hotel' => $hotelId, ':from' => self::timestamp($from), ':to' => self::timestamp($to)]
        );

        $restrictions = [];
        foreach ($rows as $row) {
            // NULL inherits; an empty string is "no closed day".
            $restrictions[] = new Restriction(
                (int) $row['id'],
                gmdate('Y-m-d', (int) $row['start_date']),
                gmdate('Y-m-d', (int) $row['end_date']),
                self::ids((string) $row['rooms']),
                $row['min_stay'] !== null ? (int) $row['min_stay'] : null,
                $row['max_stay'] !== null ? (int) $row['max_stay'] : null,
                $row['closed_arrival'] !== null ? self::ids((string) $row['closed_arrival']) : null,
                $row['closed_departure'] !== null ? self::ids((string) $row['closed_departure']) : null,
                $row['stop_sell'] !== null && $row['stop_sell'] !== '' ? (string) $row['stop_sell'] === '1' : null
            );
        }

        return $restrictions;
    }

    /**
     * @return RatePlan[]
     */
    /**
     * Days of free cancellation of the standard rate of a hotel, its own or
     * that of the site; null when none is promised.
     */
    public function standardCancellationDays(int $hotelId): ?int
    {
        $rows = $this->fetchAll('SELECT standard_cancellation FROM pm_hotel WHERE id = :hotel LIMIT 1', [':hotel' => $hotelId]);

        return StandardTerms::days($rows[0]['standard_cancellation'] ?? null, Settings::values($this->db)['standard_cancellation'] ?? StandardTerms::NONE);
    }

    public function ratePlans(int $hotelId): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_rate_plan p WHERE p.id_hotel = :hotel AND p.lang = :lang AND p.checked = 1'
            . $this->trashCondition('rate_plan', 'p') . ' ORDER BY p.`rank`, p.id',
            [':hotel' => $hotelId, ':lang' => $this->lang]
        );

        $plans = [];
        foreach ($rows as $row) {
            $type = (string) $row['adjustment_type'];
            $adjustment = (float) $row['adjustment'];
            $plans[] = new RatePlan(
                (int) $row['id'],
                (string) $row['title'],
                self::ids((string) $row['rooms']),
                $type,
                $type === RatePlan::PERCENT ? $adjustment : (float) self::cents($adjustment),
                self::optionalInt($row['min_nights']),
                self::optionalInt($row['max_nights']),
                self::optionalInt($row['min_advance']),
                self::optionalInt($row['max_advance']),
                (string) $row['meal_plan'],
                (string) $row['refundable'] === '1',
                self::optionalInt($row['free_cancellation_days']),
                (string) $row['descr'],
                self::optionalDate($row['stay_from'] ?? null),
                self::optionalDate($row['stay_until'] ?? null),
                self::optionalDate($row['book_from'] ?? null),
                self::optionalDate($row['book_until'] ?? null)
            );
        }

        return $plans;
    }

    /**
     * @return Tax[]
     */
    public function taxes(int $hotelId): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_tax t WHERE t.lang = :lang AND t.checked = 1'
            . $this->trashCondition('tax', 't') . ' ORDER BY t.`rank`, t.id',
            [':lang' => $this->lang]
        );

        $taxes = [];
        foreach ($rows as $row) {
            $hotels = self::ids((string) $row['hotels']);
            if ($hotels !== [] && !in_array($hotelId, $hotels, true)) {
                continue;
            }
            $type = (string) $row['type'];
            if (!in_array($type, Tax::TYPES, true)) {
                continue;
            }
            $value = in_array($type, [Tax::VAT, Tax::PERCENT], true) ? (float) $row['value'] : (float) self::cents($row['value']);
            $tax = new Tax((int) $row['id'], (string) $row['name'], $type, $value, (int) $row['min_age']);
            $tax->shared = $hotels === [];
            $taxes[] = $tax;
        }

        return TaxOverrides::apply($taxes, $this->taxOverrides($hotelId, $taxes));
    }

    /**
     * What a hotel replaces in the taxes of the site (pm_tax_hotel), in the
     * unit of each tax.
     *
     * @param Tax[] $taxes
     * @return array<int,array{value:?float,minAge:?int,disabled:bool}> Tax id => override.
     */
    private function taxOverrides(int $hotelId, array $taxes): array
    {
        $types = [];
        foreach ($taxes as $tax) {
            if ($tax->shared) {
                $types[$tax->id] = $tax->type;
            }
        }
        if ($types === [] || $hotelId <= 0) {
            return [];
        }

        $overrides = [];
        foreach ($this->fetchAll('SELECT id_tax, value, min_age, disabled FROM pm_tax_hotel WHERE id_hotel = :hotel', [':hotel' => $hotelId]) as $row) {
            $type = $types[(int) $row['id_tax']] ?? null;
            if ($type === null) {
                continue;
            }
            $value = $row['value'] !== null && $row['value'] !== '' ? (float) $row['value'] : null;
            $overrides[(int) $row['id_tax']] = [
                'value' => $value === null ? null : (in_array($type, [Tax::VAT, Tax::PERCENT], true) ? $value : (float) self::cents($value)),
                'minAge' => $row['min_age'] !== null && $row['min_age'] !== '' ? (int) $row['min_age'] : null,
                'disabled' => (int) $row['disabled'] === 1
            ];
        }

        return $overrides;
    }

    /**
     * Published services of a hotel, in their order.
     *
     * @return ExtraService[]
     */
    public function services(int $hotelId): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_service s WHERE s.id_hotel = :hotel AND s.lang = :lang AND s.checked = 1'
            . $this->trashCondition('service', 's') . ' ORDER BY s.`rank`, s.id',
            [':hotel' => $hotelId, ':lang' => $this->lang]
        );

        $services = [];
        foreach ($rows as $row) {
            $services[] = new ExtraService(
                (int) $row['id'],
                (string) $row['title'],
                self::cents($row['price']),
                (string) $row['basis'],
                (string) $row['target'],
                self::ids((string) $row['rooms']),
                (string) $row['mandatory'] === '1',
                max(1, (int) ($row['max_quantity'] ?? 1)),
                (float) ($row['vat_rate'] ?? 0),
                $row['start_date'] !== null ? gmdate('Y-m-d', (int) $row['start_date']) : null,
                $row['end_date'] !== null ? gmdate('Y-m-d', (int) $row['end_date']) : null,
                (string) $row['descr'],
                (string) $row['icon']
            );
        }

        return $services;
    }

    /**
     * Published activities offered by a hotel, or every published activity
     * ($hotelId 0), with their published sessions and their first photo.
     *
     * @return array<int,Activity> By id, in their order.
     */
    public function activities(int $hotelId = 0): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_hotel_activity a WHERE a.lang = :lang AND a.checked = 1'
            . $this->trashCondition('hotel_activity', 'a') . ' ORDER BY a.`rank`, a.id',
            [':lang' => $this->lang]
        );

        $activities = [];
        foreach ($rows as $row) {
            $hotels = self::ids((string) $row['hotels']);
            if ($hotelId > 0 && $hotels !== [] && !in_array($hotelId, $hotels, true)) {
                continue;
            }
            $unit = (string) $row['duration_unit'];
            $minutes = (int) $row['duration'] * ($unit === 'days' ? 1440 : ($unit === 'minutes' ? 1 : 60));
            $activities[(int) $row['id']] = new Activity(
                (int) $row['id'],
                (string) $row['title'],
                self::cents($row['price']),
                $row['price_child'] !== null && $row['price_child'] !== '' ? self::cents($row['price_child']) : null,
                max(1, (int) $row['max_people']),
                $minutes,
                $hotels,
                (float) ($row['vat_rate'] ?? 0),
                (string) $row['descr']
            );
            $activities[(int) $row['id']]->standalone = (string) ($row['stay_only'] ?? '') !== '1';
        }
        if ($activities === []) {
            return [];
        }

        [$in, $params] = self::idList(array_keys($activities), 'activity');
        foreach ($this->fetchAll("SELECT * FROM pm_hotel_activity_session WHERE id_activity IN ($in) AND checked = 1 ORDER BY start_date, id", $params) as $session) {
            $activities[(int) $session['id_activity']]->addSession(
                gmdate('Y-m-d', (int) $session['start_date']),
                gmdate('Y-m-d', (int) $session['end_date']),
                self::ids((string) $session['days']),
                preg_split('/[\s,;]+/', (string) $session['times']) ?: [],
                $session['price'] !== null && $session['price'] !== '' ? self::cents($session['price']) : null,
                $session['price_child'] !== null && $session['price_child'] !== '' ? self::cents($session['price_child']) : null,
                self::optionalInt($session['max_people'])
            );
        }
        $params[':lang'] = $this->lang;
        foreach ($this->fetchAll(
            "SELECT id, id_item, file FROM pm_hotel_activity_file WHERE id_item IN ($in) AND lang = :lang AND checked = 1 AND type = 'image' ORDER BY `rank`, id",
            $params
        ) as $file) {
            $activity = $activities[(int) $file['id_item']];
            if ($activity->image === []) {
                $activity->image = ['id' => (int) $file['id'], 'file' => (string) $file['file']];
            }
        }

        return $activities;
    }

    /**
     * Participants already booked in each session of some activities, between
     * two days, by the bookings holding their places.
     *
     * @param int[] $activityIds
     * @return array<int,array<string,int>> Activity id => "Y-m-d H:i" => participants.
     */
    public function activityParticipants(array $activityIds, string $from, string $to): array
    {
        if ($activityIds === []) {
            return [];
        }
        [$in, $params] = self::idList($activityIds, 'activity');
        [$statuses, $statusParams] = self::valueList(BookingStatus::HOLDING_ROOMS, 'status');
        $params += $statusParams + [':from' => self::timestamp($from), ':to' => self::timestamp($to), ':awaiting' => BookingStatus::AWAITING_PAYMENT, ':now' => time()];
        $booked = [];
        foreach ($this->fetchAll(
            "SELECT ba.id_activity, ba.date, ba.time, SUM(ba.adults + ba.children) AS people FROM pm_booking_activity ba JOIN pm_booking b ON b.id = ba.id_booking"
            . " WHERE ba.id_activity IN ($in) AND ba.date BETWEEN :from AND :to AND b.status IN ($statuses)"
            . " AND (b.status <> :awaiting OR b.expires_at IS NULL OR b.expires_at > :now)"
            . ' GROUP BY ba.id_activity, ba.date, ba.time',
            $params
        ) as $row) {
            $key = gmdate('Y-m-d', (int) $row['date']) . ' ' . $row['time'];
            $booked[(int) $row['id_activity']][$key] = ($booked[(int) $row['id_activity']][$key] ?? 0) + (int) $row['people'];
        }

        return $booked;
    }

    /**
     * Published promo code, whatever the case typed.
     */
    public function coupon(string $code): ?Coupon
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_coupon c WHERE c.code = :code AND c.checked = 1' . $this->trashCondition('coupon', 'c') . ' LIMIT 1',
            [':code' => Coupon::normalize($code)]
        );
        if ($rows === []) {
            return null;
        }
        $row = $rows[0];
        $date = static function ($value): ?string {
            return $value !== null && $value !== '' ? gmdate('Y-m-d', (int) $value) : null;
        };

        return new Coupon(
            (int) $row['id'],
            (string) $row['code'],
            (string) $row['discount_type'],
            $row['discount_type'] === Coupon::FIXED ? (float) self::cents($row['value']) : (float) $row['value'],
            self::optionalInt($row['id_hotel']),
            self::ids((string) $row['rooms']),
            $date($row['valid_from']),
            $date($row['valid_until']),
            $date($row['stay_from']),
            $date($row['stay_until']),
            self::optionalInt($row['min_nights']),
            self::cents($row['min_amount'] ?? 0),
            self::optionalInt($row['max_uses']),
            (string) $row['once_per_guest'] === '1'
        );
    }

    /**
     * Bookings made with a promo code, except the cancelled ones.
     */
    public function couponUses(int $couponId, string $email = ''): int
    {
        $sql = 'SELECT COUNT(*) FROM pm_booking WHERE id_coupon = :coupon AND status <> :cancelled';
        $params = [':coupon' => $couponId, ':cancelled' => BookingStatus::CANCELLED];
        if ($email !== '') {
            $sql .= ' AND LOWER(email) = :email';
            $params[':email'] = strtolower($email);
        }
        $rows = $this->fetchAll(str_replace('COUNT(*)', 'COUNT(*) AS uses', $sql), $params);

        return (int) ($rows[0]['uses'] ?? 0);
    }

    /**
     * Rooms still available each night: the stock minus the closings.
     *
     * @param array<int,RoomSpec> $rooms
     * @return array<int,array<string,int>> Room id => night => rooms available.
     */
    public function availability(array $rooms, string $from, string $to): array
    {
        $availability = [];
        foreach ($rooms as $room) {
            for ($night = $from; $night <= $to; $night = Stay::addDays($night, 1)) {
                $availability[$room->id][$night] = $room->stock;
            }
        }
        if ($rooms === []) {
            return $availability;
        }

        [$in, $params] = self::idList(array_keys($rooms), 'room');
        $params[':from'] = self::timestamp($from);
        $params[':to'] = self::timestamp($to);
        $closings = $this->fetchAll(
            "SELECT id_room, start_date, end_date, quantity FROM pm_room_closing WHERE checked = 1 AND id_room IN ($in)"
            . ' AND start_date <= :to AND end_date >= :from',
            $params
        );
        foreach ($closings as $closing) {
            $roomId = (int) $closing['id_room'];
            $start = max($from, gmdate('Y-m-d', (int) $closing['start_date']));
            $end = min($to, gmdate('Y-m-d', (int) $closing['end_date']));
            for ($night = $start; $night <= $end; $night = Stay::addDays($night, 1)) {
                $availability[$roomId][$night] = max(0, $availability[$roomId][$night] - max(0, (int) $closing['quantity']));
            }
        }
        foreach ($this->bookedUnits(array_keys($rooms), $from, $to) as $roomId => $nights) {
            foreach ($nights as $night => $units) {
                if (isset($availability[$roomId][$night])) {
                    $availability[$roomId][$night] = max(0, $availability[$roomId][$night] - $units);
                }
            }
        }

        return $availability;
    }

    /**
     * Rooms held by pending, confirmed and unpaid bookings (until their
     * payment deadline) each night, from the arrival to the day before the
     * departure.
     *
     * @param int[] $roomIds
     * @param int $exceptBooking A booking left out (the one being changed).
     * @return array<int,array<string,int>> Room id => night => rooms booked.
     */
    public function bookedUnits(array $roomIds, string $from, string $to, int $exceptBooking = 0): array
    {
        if ($roomIds === []) {
            return [];
        }

        [$in, $params] = self::idList($roomIds, 'room');
        [$statuses, $statusParams] = self::valueList(BookingStatus::HOLDING_ROOMS, 'status');
        $params += $statusParams + [':from' => self::timestamp($from), ':to' => self::timestamp($to), ':awaiting' => BookingStatus::AWAITING_PAYMENT, ':now' => time(), ':except' => $exceptBooking];
        $rows = $this->fetchAll(
            "SELECT r.id_room, b.arrival, b.departure FROM pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking"
            . " WHERE r.id_room IN ($in) AND b.status IN ($statuses) AND b.arrival <= :to AND b.departure > :from AND b.id <> :except"
            . " AND (b.status <> :awaiting OR b.expires_at IS NULL OR b.expires_at > :now)",
            $params
        );

        $booked = [];
        foreach ($rows as $row) {
            $start = max($from, gmdate('Y-m-d', (int) $row['arrival']));
            $end = min($to, Stay::addDays(gmdate('Y-m-d', (int) $row['departure']), -1));
            for ($night = $start; $night <= $end; $night = Stay::addDays($night, 1)) {
                $booked[(int) $row['id_room']][$night] = ($booked[(int) $row['id_room']][$night] ?? 0) + 1;
            }
        }

        return $booked;
    }

    public static function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private static function timestamp(string $date): int
    {
        return gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    /**
     * Calendar date (Y-m-d) of a timestamp column, null when empty.
     *
     * @param mixed $value
     */
    private static function optionalDate($value): ?string
    {
        return $value !== null && $value !== '' ? gmdate('Y-m-d', (int) $value) : null;
    }

    /**
     * @return int[]
     */
    private static function ids(string $csv): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $csv)), static function ($id) {
            return $id > 0;
        })));
    }

    private static function optionalInt($value): ?int
    {
        return $value !== null && $value !== '' && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @param int[] $ids
     * @return array{0:string,1:array<string,int>}
     */
    private static function idList(array $ids, string $prefix): array
    {
        $placeholders = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $placeholders[] = ':' . $prefix . '_' . $index;
            $params[':' . $prefix . '_' . $index] = (int) $id;
        }

        return [implode(', ', $placeholders), $params];
    }

    /**
     * @param string[] $values
     * @return array{0:string,1:array<string,string>}
     */
    private static function valueList(array $values, string $prefix): array
    {
        $placeholders = [];
        $params = [];
        foreach (array_values($values) as $index => $value) {
            $placeholders[] = ':' . $prefix . '_' . $index;
            $params[':' . $prefix . '_' . $index] = (string) $value;
        }

        return [implode(', ', $placeholders), $params];
    }

    private function trashCondition(string $module, string $alias): string
    {
        $condition = DbUtils::dbTrashExclusion($this->db, $module, $alias);
        return $condition !== '' ? ' AND ' . $condition : '';
    }

    private function fetchAll(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            error_log('Multiresorts pricing query failed.');
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
