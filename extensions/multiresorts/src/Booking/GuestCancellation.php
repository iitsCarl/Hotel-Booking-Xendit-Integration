<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Payments\PaymentService;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Whether the guest may cancel a booking online, from its page, as the
 * platforms let them:
 *
 * - a request the hotel has not accepted yet, or a booking waiting for a
 *   payment that nothing has paid yet, until the day before arrival: nothing
 *   is committed yet;
 * - a confirmed booking (or one partly paid) while the free cancellation of
 *   every room lasts, that is until the earliest of their last free days,
 *   included: the day of arrival itself for terms of 0 days; a
 *   non-refundable room, or one without terms, keeps the cancellation with
 *   the hotel.
 *
 * Never after the day of arrival, never a stay imported from a
 * platform, never activities booked alone (they have no terms), and never
 * where the site or the hotel turned it off. Pure: the booking comes from
 * BookingRepository (rows and lines), today from Stay::today().
 */
final class GuestCancellation
{
    public const FREE = 'free';
    public const OFF = 'off';
    public const CANCELLED = 'cancelled';
    public const STARTED = 'started';
    public const PLATFORM = 'platform';
    public const ACTIVITIES = 'activities';
    public const NON_REFUNDABLE = 'non_refundable';
    public const NO_TERMS = 'no_terms';
    public const LATE = 'late';

    /**
     * The setting of the hotel, "1" or "0", else that of the site.
     *
     * @param mixed $own Value of the column online_cancellation of the hotel.
     */
    public static function allowedBy($own, bool $site): bool
    {
        $own = is_scalar($own) ? trim((string) $own) : '';

        return $own === '' ? $site : $own === '1';
    }

    /**
     * @param array<string,mixed> $booking Row of pm_booking with its rooms (BookingRepository).
     * @param bool $allowed The setting of the hotel or of the site.
     * @return array{possible:bool,reason:string,until:?string} until: last day of the free cancellation (Y-m-d), null when it lasts until arrival or does not exist.
     */
    public static function evaluate(array $booking, bool $allowed, string $today): array
    {
        $arrival = gmdate('Y-m-d', (int) $booking['arrival']);
        $result = static function (bool $possible, string $reason, ?string $until = null): array {
            return ['possible' => $possible, 'reason' => $reason, 'until' => $until];
        };

        if ((string) $booking['status'] === BookingStatus::CANCELLED) {
            return $result(false, self::CANCELLED);
        }
        if (!$allowed) {
            return $result(false, self::OFF);
        }
        if (($booking['id_calendar'] ?? null) !== null) {
            return $result(false, self::PLATFORM);
        }
        if ($today > $arrival) {
            return $result(false, self::STARTED);
        }
        $rooms = is_array($booking['rooms'] ?? null) ? $booking['rooms'] : [];
        if ($rooms === []) {
            return $result(false, self::ACTIVITIES);
        }

        // Nothing committed yet: a request not accepted, a booking that nothing has paid.
        $paid = PaymentService::cents($booking['paid'] ?? 0);
        if ((string) $booking['status'] === BookingStatus::PENDING
            || ((string) $booking['status'] === BookingStatus::AWAITING_PAYMENT && $paid === 0)) {
            // On the day of arrival, the hotel may be preparing the rooms: the guest calls it.
            return $today < $arrival ? $result(true, self::FREE) : $result(false, self::STARTED);
        }

        $days = null;
        foreach ($rooms as $room) {
            if ((int) ($room['refundable'] ?? 1) !== 1) {
                return $result(false, self::NON_REFUNDABLE);
            }
            if (($room['free_cancellation_days'] ?? null) === null || $room['free_cancellation_days'] === '') {
                return $result(false, self::NO_TERMS);
            }
            $days = max($days ?? 0, (int) $room['free_cancellation_days']);
        }
        // "Up to N days before arrival": the last free day is arrival less N days (the day of arrival itself for 0).
        $until = Stay::addDays($arrival, -min((int) $days, 365));
        if ($today > $until) {
            return $result(false, self::LATE, $until);
        }

        return $result(true, self::FREE, $until);
    }
}
