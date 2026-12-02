<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

/**
 * Ways a guest pays a booking.
 */
final class PaymentMethod
{
    /** Everything is paid at the hotel. */
    public const ARRIVAL = 'arrival';
    /** Card, Apple Pay, Google Pay… on a Stripe Checkout page. */
    public const STRIPE = 'stripe';
    public const PAYPAL = 'paypal';
    /** An Xendit hosted invoice (cards, e-wallets, bank transfer and other enabled channels). */
    public const XENDIT = 'xendit';
    /** Bank transfer; the hotel records the payment when it arrives. */
    public const TRANSFER = 'transfer';
    public const CHECK = 'check';

    public const ALL = [self::ARRIVAL, self::STRIPE, self::PAYPAL, self::XENDIT, self::TRANSFER, self::CHECK];
    /** Paid at once on the page of a payment provider. */
    public const ONLINE = [self::STRIPE, self::PAYPAL, self::XENDIT];
    /** Paid later by the guest, recorded by the hotel. */
    public const DEFERRED = [self::TRANSFER, self::CHECK];

    /** Payments recorded by the hotel in the administration. */
    public const RECORDED = ['card', 'cash', self::TRANSFER, self::CHECK, self::STRIPE, self::PAYPAL, self::XENDIT, 'other'];

    /** @var string[] Ways to pay online added by a module outside the extension. */
    private static $added = [];

    /**
     * Add a way to pay online brought by a module outside the extension (in
     * DevCarl Booking, the payment pages of WooCommerce): it is then offered,
     * held and reminded as Stripe and PayPal are.
     */
    public static function add(string $method): void
    {
        if (preg_match('/^[a-z][a-z0-9_-]*$/', $method) && !in_array($method, self::ALL, true) && !in_array($method, self::RECORDED, true)) {
            self::$added[$method] = $method;
        }
    }

    public static function remove(string $method): void
    {
        unset(self::$added[$method]);
    }

    /**
     * Every way to pay: those of the extension, then those added.
     *
     * @return string[]
     */
    public static function all(): array
    {
        return array_merge(self::ALL, array_values(self::$added));
    }

    public static function isAdded(string $method): bool
    {
        return isset(self::$added[$method]);
    }

    public static function isOnline(string $method): bool
    {
        return in_array($method, self::ONLINE, true) || self::isAdded($method);
    }

    /**
     * Whether part of the stay is asked before the arrival.
     */
    public static function isPrepaid(string $method): bool
    {
        return self::isOnline($method) || in_array($method, self::DEFERRED, true);
    }
}
