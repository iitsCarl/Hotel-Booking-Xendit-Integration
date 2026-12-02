<?php

namespace DevCarl\Extensions\Multiresorts\Account;

use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Payments\PaymentService;

/**
 * Bookings of a customer area: the stays to come first, in the order of
 * their arrival, then the stays past and the bookings cancelled, the latest
 * first; with the state shown for each one and what is left to pay.
 */
final class GuestBookings
{
    public const CONFIRMED = 'confirmed';
    public const PENDING = 'pending';
    public const AWAITING = 'awaiting';
    public const CANCELLED = 'cancelled';
    /** A confirmed stay whose departure has passed. */
    public const STAYED = 'stayed';

    /**
     * @param array<int,array<string,mixed>> $bookings Rows of pm_booking.
     * @param string $today Y-m-d (Stay::today()).
     * @return array{upcoming:array<int,array<string,mixed>>,past:array<int,array<string,mixed>>}
     */
    public static function split(array $bookings, string $today): array
    {
        $upcoming = [];
        $past = [];
        foreach ($bookings as $booking) {
            if (self::isUpcoming($booking, $today)) {
                $upcoming[] = $booking;
            } else {
                $past[] = $booking;
            }
        }
        usort($upcoming, static function (array $a, array $b): int {
            return [(int) $a['arrival'], (int) $a['id']] <=> [(int) $b['arrival'], (int) $b['id']];
        });
        usort($past, static function (array $a, array $b): int {
            return [(int) $b['arrival'], (int) $b['id']] <=> [(int) $a['arrival'], (int) $a['id']];
        });

        return ['upcoming' => $upcoming, 'past' => $past];
    }

    /**
     * A booking not cancelled whose day of departure has not passed: the
     * guest still needs it on that day.
     */
    public static function isUpcoming(array $booking, string $today): bool
    {
        return (string) $booking['status'] !== BookingStatus::CANCELLED && gmdate('Y-m-d', (int) $booking['departure']) >= $today;
    }

    public static function state(array $booking, string $today): string
    {
        switch ((string) $booking['status']) {
            case BookingStatus::CANCELLED:
                return self::CANCELLED;
            case BookingStatus::PENDING:
                return self::PENDING;
            case BookingStatus::AWAITING_PAYMENT:
                return self::AWAITING;
        }

        return gmdate('Y-m-d', (int) $booking['departure']) < $today ? self::STAYED : self::CONFIRMED;
    }

    /**
     * Cents left to pay, before or at the hotel; none on a cancelled booking.
     */
    public static function balance(array $booking): int
    {
        if ((string) $booking['status'] === BookingStatus::CANCELLED) {
            return 0;
        }

        return max(0, PaymentService::cents($booking['total'] ?? 0) - PaymentService::cents($booking['paid'] ?? 0));
    }
}
