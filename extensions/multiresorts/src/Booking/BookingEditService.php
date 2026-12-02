<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Activity;
use DevCarl\Extensions\Multiresorts\Pricing\ExtraService;
use DevCarl\Extensions\Multiresorts\Pricing\RatePlan;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Pricing\Tax;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PlanningRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PricingRepository;

/**
 * Bookings made or changed by the hotel in the administration: the prices
 * at the rates of the rooms of a draft (BookingEditor), the rooms free or
 * taken over its dates, and its storage with its rooms, taxes, services and
 * activities.
 */
final class BookingEditService
{
    /** @var \PDO */
    private $db;
    /** @var int */
    private $lang;
    /** @var PricingRepository */
    private $pricing;
    /** @var array<int,array> */
    private $hotels = [];

    public function __construct($db, int $lang)
    {
        $this->db = $db;
        $this->lang = $lang;
        $this->pricing = new PricingRepository($db, $lang);
    }

    /**
     * Name of the offer at the room prices in a language of the site, as the
     * guest sees it.
     */
    public function standardTitle(int $lang): string
    {
        $statement = $this->db->prepare('SELECT value FROM pm_text WHERE name = :name ORDER BY lang = :lang DESC LIMIT 1');
        $value = $statement !== false && $statement->execute([':name' => 'MR_STANDARD_RATE', ':lang' => $lang]) ? $statement->fetchColumn() : false;

        return is_string($value) && trim($value) !== '' ? trim($value) : 'Standard rate';
    }

    /**
     * Rooms (one by one), rate plans, services, taxes and activities of a hotel.
     *
     * @return array{rooms:array<int,array>,plans:array<int,RatePlan>,services:array<int,ExtraService>,taxes:Tax[],activities:array<int,Activity>}
     */
    public function hotel(int $hotelId): array
    {
        if (!isset($this->hotels[$hotelId])) {
            $rooms = (new PlanningRepository($this->db))->rooms($hotelId, $this->lang);
            foreach ($rooms as &$room) {
                $room['units'] = RoomUnits::names($room['stock'], $room['unit_names']);
            }
            unset($room);
            $plans = [];
            foreach ($this->pricing->ratePlans($hotelId) as $plan) {
                $plans[$plan->id] = $plan;
            }
            $services = [];
            foreach ($this->pricing->services($hotelId) as $service) {
                $services[$service->id] = $service;
            }
            $this->hotels[$hotelId] = [
                'rooms' => $rooms,
                'plans' => $plans,
                'services' => $services,
                'taxes' => $this->pricing->taxes($hotelId),
                'activities' => $this->pricing->activities($hotelId),
                'standard_cancellation' => $this->pricing->standardCancellationDays($hotelId)
            ];
        }

        return $this->hotels[$hotelId];
    }

    /**
     * Prices and checks of a draft: amounts, rooms given to each line,
     * errors to fix, warnings (rooms booked beyond the stock, sessions beyond
     * their places) and the sessions of the stay for each activity added.
     *
     * @param array<string,mixed> $draft See BookingEditor::read().
     * @param int $bookingId The booking changed, 0 for a new one.
     * @return array{priced:array,units:array<int,int|null>,errors:array<string,string>,warnings:array<int,array>,sessions:array<int,array<string,array>>}
     */
    public function evaluate(int $hotelId, array $draft, int $bookingId, string $standardTitle): array
    {
        $hotel = $this->hotel($hotelId);
        $errors = [];
        $warnings = [];
        $datesValid = Stay::isDate($draft['arrival']) && Stay::isDate($draft['departure'])
            && Stay::daysBetween($draft['arrival'], $draft['departure']) >= 1
            && Stay::daysBetween($draft['arrival'], $draft['departure']) <= Stay::MAX_NIGHTS;

        foreach ($draft['rooms'] as $index => $line) {
            if ($line['id_room'] > 0 && !isset($hotel['rooms'][$line['id_room']])) {
                $errors['rooms.' . $index . '.id_room'] = 'MR_ERROR_ROOM_TYPE';
            }
            if ($line['id_rate_plan'] > 0 && !isset($hotel['plans'][$line['id_rate_plan']]) && !$this->storedPlan($line)) {
                $errors['rooms.' . $index . '.id_rate_plan'] = 'MR_ERROR_RATE_PLAN';
            }
        }

        // Prices at the rates, whatever the rooms left: the hotel decides.
        $rates = [];
        if ($datesValid) {
            $search = new SearchService($this->db, $this->lang);
            $context = $search->context($hotelId, $draft['arrival'], $draft['departure']);
            foreach ($draft['rooms'] as $index => $line) {
                $rates[$index] = null;
                try {
                    $stay = Stay::create($draft['arrival'], $draft['departure'], max(1, $line['adults']), $line['ages'], $draft['arrival']);
                } catch (\InvalidArgumentException $exception) {
                    continue;
                }
                $quote = $search->quoteRoom($context, $stay, $line['id_room'], $standardTitle);
                foreach ($quote !== null ? $quote->offers : [] as $offer) {
                    if ($offer->plan->id === $line['id_rate_plan']) {
                        $rates[$index] = $offer->nights;
                        break;
                    }
                }
            }
        }

        $priced = BookingEditor::price($draft, $rates, $hotel['services'], $hotel['taxes'], $hotel['activities']);
        $units = [];
        $sessions = [];
        if ($datesValid) {
            [$units, $unitErrors] = $this->units($hotelId, $draft, $bookingId);
            $errors += $unitErrors;
            $warnings = $this->overbooking($hotelId, $draft, $bookingId);
            [$sessions, $activityWarnings] = $this->sessions($hotel['activities'], $draft);
            $warnings = array_merge($warnings, $activityWarnings);
        }

        return ['priced' => $priced, 'units' => $units, 'errors' => $errors + $priced['errors'], 'warnings' => $warnings, 'sessions' => $sessions];
    }

    /**
     * Store a draft evaluated without error.
     *
     * @param array<string,mixed>|null $booking The booking changed, as found; null for a new one.
     * @return array{id:int,reference:string,key:string}
     */
    public function save(int $hotelId, array $draft, array $evaluation, ?array $booking, string $standardTitle): array
    {
        $hotel = $this->hotel($hotelId);
        $priced = $evaluation['priced'];
        $storedLines = [];
        foreach ($booking['rooms'] ?? [] as $stored) {
            $storedLines[(int) $stored['id']] = $stored;
        }

        $rooms = [];
        foreach ($draft['rooms'] as $index => $line) {
            $stored = $storedLines[$line['line']] ?? null;
            $plan = $hotel['plans'][$line['id_rate_plan']] ?? null;
            $samePlan = $stored !== null && (int) $stored['id_rate_plan'] === $line['id_rate_plan'];
            $standard = RatePlan::standard($standardTitle, $hotel['standard_cancellation']);
            $policy = $samePlan
                ? [(string) $stored['rate_plan_title'], $stored['meal_plan'], (int) $stored['refundable'], $stored['free_cancellation_days']]
                : [($plan ?? $standard)->title, ($plan ?? $standard)->mealPlan, ($plan ?? $standard)->refundable ? 1 : 0, ($plan ?? $standard)->freeCancellationDays];
            $nights = [];
            foreach ($priced['rooms'][$index]['nights'] as $night => $cents) {
                $nights[$night] = self::decimal($cents);
            }
            $rooms[] = [
                'id_room' => $line['id_room'],
                'unit' => $evaluation['units'][$index] ?? null,
                'room_title' => mb_substr((string) ($hotel['rooms'][$line['id_room']]['title'] ?? ($stored['room_title'] ?? '')), 0, 250),
                'id_rate_plan' => $line['id_rate_plan'],
                'rate_plan_title' => mb_substr($policy[0], 0, 250),
                'meal_plan' => $policy[1],
                'refundable' => $policy[2],
                'free_cancellation_days' => $policy[3],
                'adults' => $line['adults'],
                'children_ages' => implode(',', $line['ages']),
                'nights' => json_encode($nights),
                'amount' => self::decimal($priced['rooms'][$index]['amount']),
                'total' => self::decimal($priced['rooms'][$index]['amount'] + $priced['rooms'][$index]['fees'])
            ];
        }

        $taxes = [];
        foreach ($priced['taxes'] as $line) {
            $taxes[] = [
                'id_tax' => $line['tax']->id,
                'name' => mb_substr($line['tax']->name, 0, 100),
                'type' => $line['tax']->type,
                'included' => $line['tax']->isIncluded() ? 1 : 0,
                'amount' => self::decimal($line['amount'])
            ];
        }

        $storedServices = [];
        foreach ($booking['services'] ?? [] as $stored) {
            $storedServices[(int) $stored['id_service']] = $stored;
        }
        $services = [];
        foreach ($draft['services'] as $index => $line) {
            $service = $hotel['services'][$line['id_service']] ?? null;
            $stored = $storedServices[$line['id_service']] ?? null;
            $services[] = [
                'id_service' => $line['id_service'],
                'title' => mb_substr($service !== null ? $service->title : ($line['title'] !== '' ? $line['title'] : (string) ($stored['title'] ?? '')), 0, 250),
                'quantity' => $line['quantity'],
                'mandatory' => $service !== null ? ($service->mandatory ? 1 : 0) : (int) ($stored['mandatory'] ?? 0),
                'amount' => self::decimal($priced['services'][$index]['amount']),
                'vat_amount' => self::decimal($priced['services'][$index]['vat'])
            ];
        }

        $activities = [];
        foreach ($draft['activities'] as $index => $line) {
            $activity = $hotel['activities'][$line['id_activity']] ?? null;
            $activities[] = [
                'id_activity' => $line['id_activity'],
                'title' => mb_substr($line['index'] === null && $activity !== null ? $activity->title : $line['title'], 0, 250),
                'date' => $line['date'],
                'time' => $line['time'],
                'adults' => $line['adults'],
                'children' => $line['children'],
                'amount' => self::decimal($priced['activities'][$index]['amount']),
                'vat_amount' => self::decimal($priced['activities'][$index]['vat'])
            ];
        }

        $dueNow = $draft['due_now'] ?? ($booking !== null ? (int) round((float) $booking['due_now'] * 100) : 0);
        $row = array_merge($draft['guest'], [
            'arrival' => self::timestamp($draft['arrival']),
            'departure' => self::timestamp($draft['departure']),
            'nights' => $priced['nights'],
            'adults' => $priced['adults'],
            'children' => $priced['children'],
            'room_amount' => self::decimal($priced['room_amount']),
            'vat_amount' => self::decimal($priced['vat_amount']),
            'fees_amount' => self::decimal($priced['fees_amount']),
            'extras_amount' => self::decimal($priced['extras_amount']),
            'activities_amount' => self::decimal($priced['activities_amount']),
            'discount_amount' => self::decimal($priced['discount']),
            'total' => self::decimal($priced['total']),
            'due_now' => self::decimal(max(0, min($dueNow, $priced['total']))),
            'payment_method' => $draft['payment_method'],
            'source' => $draft['source'],
            'comments' => $draft['comments'],
            'notes' => $draft['notes'],
            'edit_date' => time()
        ]);
        if ($draft['lang'] > 0) {
            $row['lang'] = $draft['lang'];
        }

        $repository = new BookingRepository($this->db);
        if ($booking !== null) {
            $repository->update((int) $booking['id'], $row, $rooms, $taxes, $services, $activities);

            return ['id' => (int) $booking['id'], 'reference' => (string) $booking['reference'], 'key' => (string) $booking['token']];
        }

        $owners = $this->db->prepare('SELECT users FROM pm_hotel WHERE id = :hotel ORDER BY lang = :lang DESC LIMIT 1');
        $owners->execute([':hotel' => $hotelId, ':lang' => $this->lang]);

        return $repository->create($row + [
            'id_hotel' => $hotelId,
            'users' => (string) ($owners->fetchColumn() ?: ''),
            'lang' => $draft['lang'] > 0 ? $draft['lang'] : $this->lang,
            'status' => $draft['status'],
            'currency' => defined('PMS_DEFAULT_CURRENCY_CODE') ? substr((string) PMS_DEFAULT_CURRENCY_CODE, 0, 3) : '',
            'paid' => '0.00',
            'add_date' => time()
        ], $rooms, $taxes, $services, $activities);
    }

    /**
     * Room given to each line: the one chosen when free over the stay, else
     * the first one free for "automatic", none for "to place".
     *
     * @return array{0:array<int,int|null>,1:array<string,string>}
     */
    private function units(int $hotelId, array $draft, int $bookingId): array
    {
        $rooms = $this->hotel($hotelId)['rooms'];
        $roomIds = array_values(array_unique(array_column($draft['rooms'], 'id_room')));
        $taken = (new BookingRepository($this->db))->occupiedUnits($roomIds, self::timestamp($draft['arrival']), self::timestamp($draft['departure']), $bookingId);
        $units = [];
        $errors = [];
        foreach ($draft['rooms'] as $index => $line) {
            if (!is_int($line['unit'])) {
                continue;
            }
            $stock = $rooms[$line['id_room']]['stock'] ?? 0;
            if ($line['unit'] > $stock || in_array($line['unit'], $taken[$line['id_room']] ?? [], true)) {
                $errors['rooms.' . $index . '.unit'] = 'MR_ERROR_ROOM_TAKEN';
                continue;
            }
            $units[$index] = $line['unit'];
            $taken[$line['id_room']][] = $line['unit'];
        }
        $automatic = [];
        foreach ($draft['rooms'] as $index => $line) {
            if ($line['unit'] === BookingEditor::UNIT_AUTO) {
                $automatic[$index] = $line['id_room'];
            }
        }
        $stock = array_map(static function (array $room) {
            return $room['stock'];
        }, $rooms);
        $given = RoomUnits::assign(array_values($automatic), $taken, $stock);
        foreach (array_keys($automatic) as $position => $index) {
            $units[$index] = $given[$position] ?? null;
        }
        foreach ($draft['rooms'] as $index => $line) {
            $units[$index] = $units[$index] ?? null;
        }
        ksort($units);

        return [$units, $errors];
    }

    /**
     * Sessions of the stay of each activity added, with their places left,
     * and the sessions that would take more participants than they have left.
     * The places of the booking changed count as taken: its activities kept
     * are not checked again.
     *
     * @param array<int,Activity> $activities
     * @return array{0:array<int,array<string,array>>,1:array<int,array>} Line index => "Y-m-d H:i" => slot; warnings.
     */
    private function sessions(array $activities, array $draft): array
    {
        $added = array_filter($draft['activities'], static function (array $line) use ($activities) {
            return $line['index'] === null && isset($activities[$line['id_activity']]);
        });
        if ($added === []) {
            return [[], []];
        }
        $ids = array_values(array_unique(array_column($added, 'id_activity')));
        $booked = $this->pricing->activityParticipants($ids, $draft['arrival'], $draft['departure']);
        $sessions = [];
        $warnings = [];
        $taken = [];
        foreach ($added as $index => $line) {
            $activity = $activities[$line['id_activity']];
            $sessions[$index] = $activity->slots($draft['arrival'], $draft['departure'], $booked[$activity->id] ?? []);
            $slot = $sessions[$index][$line['slot']] ?? null;
            if ($slot === null) {
                continue;
            }
            $key = $activity->id . ' ' . $line['slot'];
            $people = $line['adults'] + $line['children'];
            $left = $slot['left'] - ($taken[$key] ?? 0);
            $taken[$key] = ($taken[$key] ?? 0) + $people;
            if ($people > $left) {
                $warnings[] = ['kind' => 'activity', 'title' => $activity->title, 'date' => $slot['date'], 'time' => $slot['time'], 'over' => $people - max(0, $left)];
            }
        }

        return [$sessions, $warnings];
    }

    /**
     * Nights when a room type would hold more bookings than its rooms open.
     *
     * @return array<int,array{room:int,title:string,date:string,over:int}>
     */
    private function overbooking(int $hotelId, array $draft, int $bookingId): array
    {
        $rooms = $this->hotel($hotelId)['rooms'];
        $wanted = array_count_values(array_column($draft['rooms'], 'id_room'));
        $lastNight = Stay::addDays($draft['departure'], -1);
        $booked = $this->pricing->bookedUnits(array_keys($wanted), $draft['arrival'], $lastNight, $bookingId);
        $closed = [];
        foreach ((new PlanningRepository($this->db))->closings($hotelId, $draft['arrival'], $lastNight) as $closing) {
            for ($night = max($draft['arrival'], $closing['start']); $night <= min($lastNight, $closing['end']); $night = Stay::addDays($night, 1)) {
                $closed[$closing['room']][$night] = ($closed[$closing['room']][$night] ?? 0) + $closing['quantity'];
            }
        }

        $warnings = [];
        foreach ($wanted as $roomId => $count) {
            if (!isset($rooms[$roomId])) {
                continue;
            }
            for ($night = $draft['arrival']; $night <= $lastNight; $night = Stay::addDays($night, 1)) {
                $open = $rooms[$roomId]['stock'] - min($rooms[$roomId]['stock'], $closed[$roomId][$night] ?? 0);
                $over = ($booked[$roomId][$night] ?? 0) + $count - $open;
                if ($over > 0) {
                    $warnings[] = ['room' => $roomId, 'title' => $rooms[$roomId]['title'], 'date' => $night, 'over' => $over];
                    break;
                }
            }
        }

        return $warnings;
    }

    private function storedPlan(array $line): bool
    {
        return $line['line'] > 0;
    }

    private static function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private static function timestamp(string $date): int
    {
        return gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }
}
