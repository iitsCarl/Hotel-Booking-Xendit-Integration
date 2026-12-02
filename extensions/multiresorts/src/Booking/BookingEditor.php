<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Pricing\Activity;
use DevCarl\Extensions\Multiresorts\Pricing\ExtraService;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Pricing\Tax;

/**
 * A booking as the hotel edits it in the administration: the form read and
 * checked, then its amounts. Every amount is optional: left empty, a room
 * takes its price at the current rates and a service its price for the
 * stay; typed in, it is kept as the hotel agreed it with the guest. The
 * taxes, the VAT included and the total always follow the amounts.
 *
 * Without any database access; BookingEditService provides the prices at
 * the rates and saves the booking.
 */
final class BookingEditor
{
    public const SOURCES = ['website', 'phone', 'email', 'walk_in', 'agency', 'other'];
    public const NEW_STATUSES = [BookingStatus::CONFIRMED, BookingStatus::PENDING, BookingStatus::AWAITING_PAYMENT];
    public const GUEST_FIELDS = ['firstname' => 100, 'lastname' => 100, 'email' => 190, 'phone' => 50, 'company' => 100, 'address' => 250, 'postcode' => 20, 'city' => 100, 'country' => 100];
    public const MAX_LINES = 30;
    public const MAX_AMOUNT = 10000000;

    /** Unit of a room line: first room free. */
    public const UNIT_AUTO = 'auto';
    /** Unit of a room line: no room yet, to place on the planning. */
    public const UNIT_NONE = 'none';

    /**
     * Read the form of the booking.
     *
     * @param array<string,mixed> $input Posted fields.
     * @param array<int,array<string,mixed>> $activities Activity lines of the booking changed, as stored.
     * @return array{0:array<string,mixed>,1:array<string,string>} Draft and errors (field => text key).
     */
    public static function read(array $input, array $activities = []): array
    {
        $errors = [];
        $text = static function ($value, int $limit): string {
            return is_scalar($value) ? mb_substr(trim(str_replace("\r\n", "\n", (string) $value)), 0, $limit) : '';
        };

        $draft = [
            'arrival' => $text($input['arrival'] ?? '', 10),
            'departure' => $text($input['departure'] ?? '', 10),
            'source' => in_array($input['source'] ?? '', self::SOURCES, true) ? (string) $input['source'] : 'phone',
            'status' => in_array($input['status'] ?? '', self::NEW_STATUSES, true) ? (string) $input['status'] : BookingStatus::CONFIRMED,
            'payment_method' => in_array($input['payment_method'] ?? '', PaymentMethod::all(), true) ? (string) $input['payment_method'] : PaymentMethod::ARRIVAL,
            'due_now' => null,
            'discount' => 0,
            'lang' => max(0, (int) ($input['lang'] ?? 0)),
            'comments' => $text($input['comments'] ?? '', 5000),
            'notes' => $text($input['notes'] ?? '', 5000),
            'guest' => [],
            'rooms' => [],
            'services' => [],
            'activities' => []
        ];

        if (!Stay::isDate($draft['arrival'])) {
            $errors['arrival'] = 'MR_ERROR_DATE';
        }
        if (!Stay::isDate($draft['departure'])) {
            $errors['departure'] = 'MR_ERROR_DATE';
        }

        foreach (self::GUEST_FIELDS as $field => $limit) {
            $draft['guest'][$field] = $text($input[$field] ?? '', $limit);
        }
        if ($draft['guest']['lastname'] === '' && $draft['guest']['company'] === '') {
            $errors['lastname'] = 'MR_ERROR_GUEST_NAME';
        }
        if ($draft['guest']['email'] !== '' && filter_var($draft['guest']['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'MR_ERROR_EMAIL';
        }

        [$draft['discount'], $error] = self::amount($input['discount'] ?? '');
        $draft['discount'] = $draft['discount'] ?? 0;
        if ($error) {
            $errors['discount'] = 'MR_ERROR_AMOUNT';
        }
        [$draft['due_now'], $error] = self::amount($input['due_now'] ?? '');
        if ($error) {
            $errors['due_now'] = 'MR_ERROR_AMOUNT';
        }

        $rooms = is_array($input['rooms'] ?? null) ? array_values(array_filter($input['rooms'], 'is_array')) : [];
        foreach (array_slice($rooms, 0, self::MAX_LINES) as $index => $line) {
            $unit = is_scalar($line['unit'] ?? null) ? (string) $line['unit'] : '';
            $ages = [];
            $agesValid = true;
            foreach (preg_split('/[\s,;]+/', trim(is_scalar($line['ages'] ?? null) ? (string) $line['ages'] : ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $age) {
                if (!ctype_digit($age) || (int) $age > Stay::MAX_CHILD_AGE) {
                    $agesValid = false;
                    continue;
                }
                $ages[] = (int) $age;
            }
            [$amount, $amountError] = self::amount($line['amount'] ?? '');
            $room = [
                'line' => max(0, (int) ($line['line'] ?? 0)),
                'id_room' => max(0, (int) ($line['id_room'] ?? 0)),
                'unit' => ctype_digit($unit) && (int) $unit > 0 ? (int) $unit : ($unit === self::UNIT_NONE ? self::UNIT_NONE : self::UNIT_AUTO),
                'id_rate_plan' => max(0, (int) ($line['id_rate_plan'] ?? 0)),
                'adults' => (int) ($line['adults'] ?? 0),
                'ages' => $ages,
                'amount' => $amount
            ];
            if ($room['id_room'] === 0) {
                $errors['rooms.' . $index . '.id_room'] = 'MR_ERROR_ROOM_TYPE';
            }
            if ($room['adults'] < 1 || $room['adults'] > 99) {
                $errors['rooms.' . $index . '.adults'] = 'MR_ERROR_ADULTS';
            }
            if (!$agesValid || count($ages) > 20) {
                $errors['rooms.' . $index . '.ages'] = 'MR_ERROR_AGES';
            }
            if ($amountError) {
                $errors['rooms.' . $index . '.amount'] = 'MR_ERROR_AMOUNT';
            }
            $draft['rooms'][] = $room;
        }

        $services = is_array($input['services'] ?? null) ? array_values(array_filter($input['services'], 'is_array')) : [];
        foreach (array_slice($services, 0, self::MAX_LINES) as $index => $line) {
            [$amount, $amountError] = self::amount($line['amount'] ?? '');
            $service = [
                'id_service' => max(0, (int) ($line['id_service'] ?? 0)),
                'title' => $text($line['title'] ?? '', 250),
                'quantity' => max(1, min(99, (int) ($line['quantity'] ?? 1))),
                'amount' => $amount
            ];
            if ($service['id_service'] === 0 && $service['title'] === '') {
                continue;
            }
            if ($amountError) {
                $errors['services.' . $index . '.amount'] = 'MR_ERROR_AMOUNT';
            }
            $draft['services'][] = $service;
        }

        // Activities: those of the booking kept, at their amount or a new one;
        // those added, at a session and for participants, priced like a guest's.
        $kept = is_array($input['activities'] ?? null) ? array_values(array_filter($input['activities'], 'is_array')) : [];
        foreach (array_slice($kept, 0, self::MAX_LINES) as $index => $line) {
            if (!isset($line['index']) || !is_scalar($line['index']) || $line['index'] === '') {
                $activityId = max(0, (int) ($line['id_activity'] ?? 0));
                if ($activityId === 0) {
                    continue;
                }
                $slot = is_scalar($line['slot'] ?? null) ? trim((string) $line['slot']) : '';
                $slotValid = preg_match('/^\d{4}-\d{2}-\d{2} ([01]\d|2[0-3]):[0-5]\d$/', $slot) === 1 && Stay::isDate(substr($slot, 0, 10));
                $added = [
                    'index' => null,
                    'id_activity' => $activityId,
                    'title' => '',
                    'slot' => $slotValid ? $slot : '',
                    'date' => $slotValid ? gmmktime(0, 0, 0, (int) substr($slot, 5, 2), (int) substr($slot, 8, 2), (int) substr($slot, 0, 4)) : 0,
                    'time' => $slotValid ? substr($slot, 11) : '',
                    'adults' => max(0, min(99, (int) ($line['adults'] ?? 0))),
                    'children' => max(0, min(99, (int) ($line['children'] ?? 0))),
                    'amount' => null,
                    'vat_rate' => 0.0
                ];
                [$added['amount'], $amountError] = self::amount($line['amount'] ?? '');
                if (!$slotValid) {
                    $errors['activities.' . $index . '.slot'] = 'MR_ERROR_ACTIVITY_CHOICE';
                }
                if ($added['adults'] + $added['children'] < 1) {
                    $errors['activities.' . $index . '.adults'] = 'MR_ERROR_ACTIVITY_CHOICE';
                }
                if ($amountError) {
                    $errors['activities.' . $index . '.amount'] = 'MR_ERROR_AMOUNT';
                }
                $draft['activities'][] = $added;
                continue;
            }
            $stored = $activities[(int) $line['index']] ?? null;
            if ($stored === null) {
                continue;
            }
            [$amount, $amountError] = self::amount($line['amount'] ?? '');
            if ($amountError) {
                $errors['activities.' . $index . '.amount'] = 'MR_ERROR_AMOUNT';
            }
            $storedAmount = self::cents($stored['amount']);
            $storedVat = self::cents($stored['vat_amount'] ?? 0);
            $draft['activities'][] = [
                'index' => (int) $line['index'],
                'id_activity' => (int) $stored['id_activity'],
                'title' => (string) $stored['title'],
                'date' => (int) $stored['date'],
                'time' => (string) $stored['time'],
                'adults' => (int) $stored['adults'],
                'children' => (int) $stored['children'],
                'amount' => $amount ?? $storedAmount,
                'vat_rate' => $storedAmount > $storedVat && $storedVat > 0 ? $storedVat / ($storedAmount - $storedVat) * 100 : 0.0
            ];
        }

        // Rooms for a night at least, or activities booked alone over their days.
        $alone = $draft['rooms'] === [] && $draft['activities'] !== [];
        if (!isset($errors['arrival']) && !isset($errors['departure'])) {
            $nights = Stay::daysBetween($draft['arrival'], $draft['departure']);
            if ($nights < ($alone ? 0 : 1) || $nights > Stay::MAX_NIGHTS) {
                $errors['departure'] = 'MR_ERROR_NIGHTS';
            }
        }
        if ($draft['rooms'] === [] && !$alone) {
            $errors['rooms'] = 'MR_ERROR_NO_ROOM';
        }

        return [$draft, $errors];
    }

    /**
     * Amounts of a booking.
     *
     * @param array<string,mixed> $draft See read().
     * @param array<int,array<string,int>|null> $rates Index of each room line => price of each night at the rates, null when not priced.
     * @param array<int,ExtraService> $services Services of the hotel, by id.
     * @param Tax[] $taxes Taxes of the hotel.
     * @param array<int,Activity> $activities Activities of the hotel, by id, to price those added.
     * @return array<string,mixed>
     */
    public static function price(array $draft, array $rates, array $services, array $taxes, array $activities = []): array
    {
        $result = [
            'rooms' => [], 'services' => [], 'activities' => [], 'taxes' => [], 'errors' => [],
            'room_amount' => 0, 'vat_amount' => 0, 'fees_amount' => 0, 'extras_amount' => 0, 'activities_amount' => 0,
            'discount' => 0, 'total' => 0, 'adults' => 0, 'children' => 0, 'nights' => 0
        ];
        $dates = [];
        if (Stay::isDate($draft['arrival']) && Stay::isDate($draft['departure'])) {
            for ($night = $draft['arrival']; $night < $draft['departure'] && count($dates) < Stay::MAX_NIGHTS; $night = Stay::addDays($night, 1)) {
                $dates[] = $night;
            }
        }
        $result['nights'] = count($dates);

        foreach ($draft['rooms'] as $index => $room) {
            $rate = $rates[$index] ?? null;
            $rateAmount = $rate !== null ? array_sum($rate) : null;
            $amount = $room['amount'] ?? $rateAmount;
            if ($amount === null) {
                $result['errors']['rooms.' . $index . '.amount'] = 'MR_ERROR_NO_RATE';
                $amount = 0;
            }
            $line = [
                'amount' => $amount,
                'rate' => $rateAmount,
                'manual' => $room['amount'] !== null,
                'nights' => self::spread($amount, $dates, $rate),
                'fees' => 0
            ];
            $result['room_amount'] += $amount;
            $result['adults'] += $room['adults'];
            $result['children'] += count($room['ages']);

            try {
                $stay = Stay::create($draft['arrival'], $draft['departure'], $room['adults'], $room['ages'], $draft['arrival']);
            } catch (\InvalidArgumentException $exception) {
                $stay = null;
            }
            if ($stay !== null) {
                foreach ($taxes as $tax) {
                    $taxAmount = $tax->amount($amount, $stay);
                    if ($taxAmount <= 0) {
                        continue;
                    }
                    $result['taxes'][$tax->id] = $result['taxes'][$tax->id] ?? ['tax' => $tax, 'amount' => 0];
                    $result['taxes'][$tax->id]['amount'] += $taxAmount;
                    if ($tax->isIncluded()) {
                        $result['vat_amount'] += $taxAmount;
                    } else {
                        $result['fees_amount'] += $taxAmount;
                        $line['fees'] += $taxAmount;
                    }
                }
            }
            $result['rooms'][$index] = $line;
        }

        $items = array_map(static function (array $room) {
            return ['room' => $room['id_room'], 'adults' => $room['adults'], 'ages' => $room['ages']];
        }, $draft['rooms']);
        foreach ($draft['services'] as $index => $line) {
            $service = $services[$line['id_service']] ?? null;
            $computed = $service !== null ? self::serviceAmount($service, $dates, $items, $line['quantity']) : null;
            $amount = $line['amount'] ?? $computed;
            if ($amount === null) {
                $result['errors']['services.' . $index . '.amount'] = 'MR_ERROR_AMOUNT';
                $amount = 0;
            }
            $vat = $service !== null ? $service->vatOf($amount) : 0;
            $result['services'][$index] = ['amount' => $amount, 'computed' => $computed, 'manual' => $line['amount'] !== null, 'vat' => $vat];
            $result['extras_amount'] += $amount;
            $result['vat_amount'] += $vat;
        }

        foreach ($draft['activities'] as $index => $line) {
            if ($line['index'] === null) {
                // Added: the price of its session for its participants, unless typed in.
                $activity = $activities[$line['id_activity']] ?? null;
                $slot = null;
                if ($activity === null) {
                    $result['errors']['activities.' . $index . '.id_activity'] = 'MR_ERROR_ACTIVITY_GONE';
                } elseif ($line['slot'] !== '') {
                    $day = substr($line['slot'], 0, 10);
                    if (!Stay::isDate($draft['arrival']) || !Stay::isDate($draft['departure']) || $day < $draft['arrival'] || $day > $draft['departure']) {
                        $result['errors']['activities.' . $index . '.slot'] = 'MR_ERROR_ACTIVITY_DATES';
                    } else {
                        $slot = $activity->slots($day, $day)[$line['slot']] ?? null;
                        if ($slot === null) {
                            $result['errors']['activities.' . $index . '.slot'] = 'MR_ERROR_ACTIVITY_GONE';
                        }
                    }
                }
                $computed = $slot !== null ? Activity::amount($slot, $line['adults'], $line['children']) : null;
                $amount = $line['amount'] ?? $computed ?? 0;
                $vat = $activity !== null ? $activity->vatOf($amount) : 0;
                $result['activities'][$index] = ['amount' => $amount, 'vat' => $vat, 'computed' => $computed, 'manual' => $line['amount'] !== null];
            } else {
                $vat = $line['vat_rate'] > 0 ? (int) round($line['amount'] - $line['amount'] / (1 + $line['vat_rate'] / 100)) : 0;
                $amount = $line['amount'];
                $result['activities'][$index] = ['amount' => $amount, 'vat' => $vat, 'computed' => null, 'manual' => true];
            }
            $result['activities_amount'] += $amount;
            $result['vat_amount'] += $vat;
        }
        // Activities booked alone: the party of the largest one.
        if ($draft['rooms'] === [] && $draft['activities'] !== []) {
            $result['adults'] = (int) max(array_column($draft['activities'], 'adults'));
            $result['children'] = (int) max(array_column($draft['activities'], 'children'));
        }

        // A discount on the rooms lowers the VAT they include.
        $result['discount'] = min($draft['discount'], $result['room_amount']);
        if ($result['discount'] > 0) {
            $share = $result['discount'] / $result['room_amount'];
            foreach ($result['taxes'] as $id => $taxLine) {
                if ($taxLine['tax']->isIncluded()) {
                    $cut = (int) round($taxLine['amount'] * $share);
                    $result['taxes'][$id]['amount'] -= $cut;
                    $result['vat_amount'] -= $cut;
                }
            }
        }

        $result['total'] = $result['room_amount'] + $result['fees_amount'] + $result['extras_amount'] + $result['activities_amount'] - $result['discount'];

        return $result;
    }

    /**
     * Price of each night for an amount: in proportion to the rates when
     * known, else evenly, the cents left over on the first nights.
     *
     * @param string[] $dates
     * @param array<string,int>|null $rate
     * @return array<string,int>
     */
    public static function spread(int $amount, array $dates, ?array $rate): array
    {
        if ($dates === []) {
            return [];
        }
        $weights = [];
        foreach ($dates as $date) {
            $weights[$date] = $rate !== null && array_sum($rate) > 0 ? max(0, (int) ($rate[$date] ?? 0)) : 1;
        }
        $sum = array_sum($weights);
        if ($sum === 0) {
            $weights = array_fill_keys($dates, 1);
            $sum = count($dates);
        }
        $nights = [];
        foreach ($weights as $date => $weight) {
            $nights[$date] = intdiv($amount * $weight, $sum);
        }
        $left = $amount - array_sum($nights);
        foreach (array_keys($nights) as $date) {
            if ($left <= 0) {
                break;
            }
            $nights[$date]++;
            $left--;
        }

        return $nights;
    }

    /**
     * Amount typed in a field, in cents: null when empty.
     *
     * @return array{0:int|null,1:bool} Amount and whether it is invalid.
     */
    public static function amount($value): array
    {
        $raw = is_scalar($value) ? trim(str_replace([' ', "\u{a0}", "\u{202f}", ','], ['', '', '', '.'], (string) $value)) : '';
        if ($raw === '') {
            return [null, false];
        }
        if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw * 100 > self::MAX_AMOUNT) {
            return [null, true];
        }

        return [(int) round((float) $raw * 100), false];
    }

    private static function serviceAmount(ExtraService $service, array $dates, array $items, int $quantity): int
    {
        // The hotel may go beyond the quantity offered to guests.
        $unit = $service->amount($dates, $items, 1);

        return $unit * $quantity;
    }

    private static function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
