<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Models\Hotel;
use DevCarl\Extensions\Multiresorts\Payments\PaymentConfig;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PricingRepository;

/**
 * Turns a booking cart into a booking. Prices and availability are computed
 * again under a lock on the hotel, so two guests cannot book the last room,
 * and the guest confirms the total they were shown. The payment method chosen
 * sets the prepayment asked and whether the booking waits for it.
 */
final class BookingService
{
    /** Seconds to wait for another booking of the same hotel. */
    private const LOCK_TIMEOUT = 10;

    private $db;
    /** @var int */
    private $lang;
    /** @var SearchService */
    private $search;
    /** @var BookingRepository */
    private $bookings;
    /** @var PricingRepository */
    private $pricing;

    public function __construct($db, int $lang)
    {
        $this->db = $db;
        $this->lang = $lang;
        $this->search = new SearchService($db, $lang);
        $this->bookings = new BookingRepository($db);
        $this->pricing = new PricingRepository($db, $lang);
    }

    public function quote(Cart $cart, string $today, string $standardTitle): CartQuote
    {
        return $this->search->quoteCart($cart, $today, $standardTitle);
    }

    /**
     * @param array<int,string> $roomTitles Room id => title, stored with the booking.
     * @param int $expectedTotal Total shown to the guest, in cents.
     * @param string $method Payment method chosen, one of those offered by $payment.
     */
    public function place(
        Cart $cart,
        CustomerDetails $customer,
        Hotel $hotel,
        array $roomTitles,
        int $expectedTotal,
        string $method,
        PaymentConfig $payment,
        ?int $userId,
        string $today,
        string $standardTitle
    ): BookingResult {
        if ($cart->isEmpty() || $cart->hotelId() !== (int) $hotel->id) {
            return BookingResult::failed('MR_ERROR_CART_EMPTY');
        }
        if (!$payment->offers($method)) {
            return BookingResult::failed('MR_ERROR_PAYMENT_METHOD');
        }
        if (!$this->lock((int) $hotel->id)) {
            return BookingResult::failed('MR_ERROR_BUSY');
        }

        try {
            $quote = $this->search->quoteCart($cart, $today, $standardTitle);
            if (!$quote->isBookable()) {
                return BookingResult::failed('MR_ERROR_NO_LONGER_AVAILABLE', $quote);
            }
            if ($quote->total !== $expectedTotal) {
                return BookingResult::failed('MR_ERROR_PRICE_CHANGED', $quote);
            }
            if ($quote->coupon !== null && $quote->coupon->oncePerGuest && $this->pricing->couponUses($quote->coupon->id, (string) $customer->values['email']) > 0) {
                return BookingResult::failed('MR_COUPON_ALREADY_USED', $quote);
            }

            $dueNow = $payment->amountDue($method, $quote->total, $quote->firstNight());
            $status = BookingStatus::initial($hotel->bookingMode, $method, $dueNow);
            $expiresAt = null;
            if ($status === BookingStatus::AWAITING_PAYMENT) {
                $expiresAt = PaymentMethod::isOnline($method)
                    ? time() + $payment->holdMinutes * 60
                    : ($payment->paymentDays > 0 ? time() + $payment->paymentDays * 86400 : null);
            }
            // Each room booked gets the first room of its type free over the stay.
            $roomIds = [];
            $stock = [];
            foreach ($quote->lines as $line) {
                $roomIds[] = (int) $line->item['room'];
                $stock[(int) $line->item['room']] = $line->quote->room->stock;
            }
            $units = RoomUnits::assign($roomIds, $this->bookings->occupiedUnits($roomIds, self::timestamp($cart->arrival()), self::timestamp($cart->departure())), $stock);
            $roomRows = $this->roomRows($quote, $roomTitles);
            foreach ($roomRows as $index => $row) {
                $roomRows[$index]['unit'] = $units[$index] ?? null;
            }

            $created = $this->bookings->create(
                $this->bookingRow($cart, $quote, $customer, $hotel, $status, $userId) + [
                    'payment_method' => $method,
                    'due_now' => self::decimal($dueNow),
                    'expires_at' => $expiresAt
                ],
                $roomRows,
                $this->taxRows($quote),
                $this->serviceRows($quote),
                $this->activityRows($quote)
            );
        } finally {
            $this->unlock((int) $hotel->id);
        }

        $cart->clear();

        return BookingResult::placed($created['id'], $created['reference'], $created['key'], $status);
    }

    private function bookingRow(Cart $cart, CartQuote $quote, CustomerDetails $customer, Hotel $hotel, string $status, ?int $userId): array
    {
        $now = time();

        return array_merge($customer->values, [
            'id_hotel' => (int) $hotel->id,
            'id_user' => $userId !== null && $userId > 0 ? $userId : null,
            'users' => $hotel->owners,
            'lang' => $this->lang,
            'status' => $status,
            'arrival' => self::timestamp($cart->arrival()),
            'departure' => self::timestamp($cart->departure()),
            'nights' => Stay::daysBetween($cart->arrival(), $cart->departure()),
            'adults' => $quote->adults(),
            'children' => $quote->children(),
            'currency' => defined('PMS_DEFAULT_CURRENCY_CODE') ? substr((string) PMS_DEFAULT_CURRENCY_CODE, 0, 3) : '',
            'room_amount' => self::decimal($quote->roomAmount),
            'vat_amount' => self::decimal($quote->vatAmount),
            'fees_amount' => self::decimal($quote->feesAmount),
            'extras_amount' => self::decimal($quote->extrasAmount),
            'activities_amount' => self::decimal($quote->activitiesAmount),
            'id_coupon' => $quote->coupon !== null ? $quote->coupon->id : null,
            'coupon_code' => $quote->coupon !== null ? $quote->coupon->code : null,
            'discount_amount' => self::decimal($quote->discount),
            'total' => self::decimal($quote->total),
            'paid' => '0.00',
            'add_date' => $now,
            'edit_date' => $now
        ]);
    }

    /**
     * Price of the first night of every room, in cents (the whole activities
     * booked alone).
     */
    public static function firstNight(CartQuote $quote): int
    {
        return $quote->firstNight();
    }

    /**
     * @param array<int,string> $roomTitles
     */
    private function roomRows(CartQuote $quote, array $roomTitles): array
    {
        $rows = [];
        foreach ($quote->lines as $line) {
            $plan = $line->offer->plan;
            $nights = [];
            foreach ($line->offer->nights as $night => $cents) {
                $nights[$night] = self::decimal($cents);
            }
            $rows[] = [
                'id_room' => $line->item['room'],
                'room_title' => mb_substr((string) ($roomTitles[$line->item['room']] ?? ''), 0, 250),
                'id_rate_plan' => $plan->id,
                'rate_plan_title' => mb_substr($plan->title, 0, 250),
                'meal_plan' => $plan->mealPlan,
                'refundable' => $plan->refundable ? 1 : 0,
                'free_cancellation_days' => $plan->freeCancellationDays,
                'adults' => $line->item['adults'],
                'children_ages' => implode(',', $line->item['ages']),
                'nights' => json_encode($nights),
                'amount' => self::decimal($line->offer->roomAmount),
                'total' => self::decimal($line->offer->total)
            ];
        }

        return $rows;
    }

    private function taxRows(CartQuote $quote): array
    {
        $rows = [];
        foreach ($quote->taxes as $line) {
            $rows[] = [
                'id_tax' => $line['tax']->id,
                'name' => mb_substr($line['tax']->name, 0, 100),
                'type' => $line['tax']->type,
                'included' => $line['tax']->isIncluded() ? 1 : 0,
                'amount' => self::decimal($line['amount'])
            ];
        }

        return $rows;
    }

    private function serviceRows(CartQuote $quote): array
    {
        $rows = [];
        foreach ($quote->extras as $extra) {
            $rows[] = [
                'id_service' => $extra['service']->id,
                'title' => mb_substr($extra['service']->title, 0, 250),
                'quantity' => $extra['quantity'],
                'mandatory' => $extra['service']->mandatory ? 1 : 0,
                'amount' => self::decimal($extra['amount']),
                'vat_amount' => self::decimal($extra['vat'])
            ];
        }

        return $rows;
    }

    private function activityRows(CartQuote $quote): array
    {
        $rows = [];
        foreach ($quote->activities as $line) {
            $rows[] = [
                'id_activity' => (int) $line['item']['activity'],
                'title' => mb_substr($line['activity'] !== null ? $line['activity']->title : '', 0, 250),
                'date' => self::timestamp($line['item']['date']),
                'time' => $line['item']['time'],
                'adults' => (int) $line['item']['adults'],
                'children' => (int) $line['item']['children'],
                'amount' => self::decimal($line['amount']),
                'vat_amount' => self::decimal($line['vat'])
            ];
        }

        return $rows;
    }

    /**
     * Named lock of the database server, per database and hotel.
     */
    private function lock(int $hotelId): bool
    {
        $statement = $this->db->prepare('SELECT GET_LOCK(CONCAT(DATABASE(), \'.mr_booking.\', :hotel), :timeout)');

        return $statement !== false
            && $statement->execute([':hotel' => $hotelId, ':timeout' => self::LOCK_TIMEOUT])
            && (int) $statement->fetchColumn() === 1;
    }

    private function unlock(int $hotelId): void
    {
        $statement = $this->db->prepare('SELECT RELEASE_LOCK(CONCAT(DATABASE(), \'.mr_booking.\', :hotel))');
        if ($statement !== false) {
            $statement->execute([':hotel' => $hotelId]);
        }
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
