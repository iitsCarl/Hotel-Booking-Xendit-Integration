<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;

/**
 * Statuses of a booking. A request waits for the hotel (pending); a booking
 * whose prepayment is asked waits for it (awaiting_payment) until its
 * deadline; both hold their rooms, like a confirmed booking.
 */
final class BookingStatus
{
    public const PENDING = 'pending';
    public const AWAITING_PAYMENT = 'awaiting_payment';
    public const CONFIRMED = 'confirmed';
    public const CANCELLED = 'cancelled';

    /** Statuses whose rooms are no longer for sale (awaiting_payment until its deadline). */
    public const HOLDING_ROOMS = [self::PENDING, self::AWAITING_PAYMENT, self::CONFIRMED];

    public const ALL = [self::PENDING, self::AWAITING_PAYMENT, self::CONFIRMED, self::CANCELLED];

    /** Hotel booking modes (pm_hotel.booking_mode). */
    public const MODE_INSTANT = 'instant';
    public const MODE_REQUEST = 'request';

    /**
     * Status of a new booking: a request in a hotel confirming each booking,
     * a booking awaiting its prepayment, or a booking confirmed at once.
     *
     * @param int $dueNow Amount asked before the arrival, in cents.
     */
    public static function initial(string $bookingMode, string $method = PaymentMethod::ARRIVAL, int $dueNow = 0): string
    {
        if ($bookingMode === self::MODE_REQUEST) {
            return self::PENDING;
        }

        return PaymentMethod::isPrepaid($method) && $dueNow > 0 ? self::AWAITING_PAYMENT : self::CONFIRMED;
    }

    /**
     * Status of a request accepted by the hotel: it waits for its prepayment
     * when one is still due.
     *
     * @param int $dueNow Amount asked before the arrival, in cents.
     * @param int $paid Amount already paid, in cents.
     */
    public static function accepted(string $method, int $dueNow, int $paid): string
    {
        return PaymentMethod::isPrepaid($method) && $dueNow > $paid ? self::AWAITING_PAYMENT : self::CONFIRMED;
    }

    /**
     * Statuses a booking may take from the administration.
     *
     * @return string[]
     */
    public static function nextStatuses(string $status): array
    {
        switch ($status) {
            case self::PENDING:
                // An accepted request may wait for its prepayment (see accepted()).
                return [self::CONFIRMED, self::AWAITING_PAYMENT, self::CANCELLED];
            case self::AWAITING_PAYMENT:
                return [self::CONFIRMED, self::CANCELLED];
            case self::CONFIRMED:
                return [self::CANCELLED];
            default:
                return [];
        }
    }
}
