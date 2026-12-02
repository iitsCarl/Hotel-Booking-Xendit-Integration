<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;

/**
 * When a guest whose booking waits for its payment is reminded by e-mail,
 * once, while there is still time to pay:
 *
 * - paying online (the rooms are held for minutes or hours): once a third of
 *   the hold has passed, 10 minutes at least, and 5 minutes at least before
 *   its end;
 * - by transfer or check (days): two days before the deadline, or half-way
 *   for a shorter one, and an hour at least before it.
 *
 * A guest who started a payment in the last 15 minutes may be paying: the
 * reminder waits.
 */
final class PaymentReminder
{
    private const ONLINE_AFTER = 600;
    private const ONLINE_LEFT = 300;
    private const DEFERRED_BEFORE = 172800;
    private const DEFERRED_LEFT = 3600;
    /** Seconds after a payment started during which the guest may still be paying. */
    public const PAYING = 900;

    /**
     * Time of the reminder of a booking made at $bookedAt and to pay before
     * $deadline, or null when it has none.
     */
    public static function remindAt(string $method, int $bookedAt, int $deadline): ?int
    {
        $window = $deadline - $bookedAt;
        if ($window <= 0) {
            return null;
        }
        if (PaymentMethod::isOnline($method)) {
            $at = $bookedAt + max(self::ONLINE_AFTER, intdiv($window, 3));
            return $deadline - $at >= self::ONLINE_LEFT ? $at : null;
        }
        if (in_array($method, PaymentMethod::DEFERRED, true)) {
            $at = max($bookedAt + intdiv($window, 2), $deadline - self::DEFERRED_BEFORE);
            return $deadline - $at >= self::DEFERRED_LEFT ? $at : null;
        }

        return null;
    }

    /**
     * Whether a booking is to be reminded now.
     *
     * @param array<string,mixed> $booking Row of pm_booking.
     * @param int|null $lastPayment When a payment of the booking was last started.
     */
    public static function isDue(array $booking, int $now, ?int $lastPayment): bool
    {
        if (($booking['status'] ?? '') !== BookingStatus::AWAITING_PAYMENT || ($booking['expires_at'] ?? null) === null
            || ($booking['reminded_at'] ?? null) !== null || !self::deliverable((string) ($booking['email'] ?? ''))) {
            return false;
        }
        $deadline = (int) $booking['expires_at'];
        $at = self::remindAt((string) $booking['payment_method'], (int) $booking['add_date'], $deadline);

        return $at !== null && $now >= $at && $now < $deadline && ($lastPayment === null || $now - $lastPayment >= self::PAYING);
    }

    /**
     * Whether an address can receive the reminder: the domains kept for
     * examples and tests (RFC 2606, RFC 6761) never do.
     */
    public static function deliverable(string $email): bool
    {
        $email = strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $domain = substr($email, (int) strrpos($email, '@') + 1);

        return preg_match('/(^|\.)(example\.(com|net|org)|example|test|invalid|localhost)$/', $domain) !== 1;
    }
}
