<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

use DevCarl\Extensions\Multiresorts\Booking\BookingMailer;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PaymentRepository;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Payments of the bookings: the payment pages of Stripe and PayPal, the
 * payments recorded by the hotel, the confirmation of a booking once its
 * prepayment is paid, and the cancellation of the bookings left unpaid.
 * Every payment is recorded once, whether the guest comes back to the site or
 * the provider calls the webhook first.
 */
final class PaymentService
{
    /** Minutes the rooms stay held after a payment page is opened (Stripe keeps it 30 minutes). */
    private const PAGE_MINUTES = 35;

    private $db;
    /** @var BookingRepository */
    private $bookings;
    /** @var PaymentRepository */
    private $payments;
    /** @var HttpClient|null */
    private $http;

    public function __construct($db, ?HttpClient $http = null)
    {
        $this->db = $db;
        $this->bookings = new BookingRepository($db);
        $this->payments = new PaymentRepository($db);
        $this->http = $http;
    }

    public function config(array $booking): PaymentConfig
    {
        return Settings::payment($this->db, (int) $booking['id_hotel']);
    }

    /**
     * Amount of the prepayment still to pay, in cents.
     */
    public static function dueNow(array $booking): int
    {
        return max(0, self::cents($booking['due_now'] ?? 0) - self::cents($booking['paid'] ?? 0));
    }

    /**
     * Amount left to pay on the whole stay, in cents.
     */
    public static function balance(array $booking): int
    {
        return max(0, self::cents($booking['total'] ?? 0) - self::cents($booking['paid'] ?? 0));
    }

    /**
     * Whether a booking just made goes on to the payment page of its provider:
     * an online method, a prepayment due, and a booking that awaits it. A
     * request waits for the answer of the hotel first; its prepayment is
     * asked once the hotel has accepted it.
     */
    public static function paysAtBooking(array $booking, string $method): bool
    {
        return ($booking['status'] ?? '') === BookingStatus::AWAITING_PAYMENT
            && PaymentMethod::isOnline($method)
            && self::dueNow($booking) > 0;
    }

    /**
     * Whether the guest can pay the prepayment online now.
     */
    public function canPayOnline(array $booking, int $now): bool
    {
        return $booking['status'] === BookingStatus::AWAITING_PAYMENT
            && ($booking['expires_at'] === null || (int) $booking['expires_at'] > $now)
            && self::dueNow($booking) > 0
            && array_filter($this->config($booking)->methods, [PaymentMethod::class, 'isOnline']) !== [];
    }

    /**
     * Open the payment page of a provider for the prepayment still due.
     *
     * @param string $link Absolute URL of the booking page of the guest.
     * @return string Address of the payment page.
     * @throws PaymentException
     */
    public function start(array $booking, string $method, string $link, string $hotelTitle, string $locale): string
    {
        $config = $this->config($booking);
        $amount = self::dueNow($booking);
        if (!PaymentMethod::isOnline($method) || !$config->offers($method) || $amount <= 0 || !$this->canPayOnline($booking, time())) {
            throw new PaymentException('This booking cannot be paid online now.');
        }

        $currency = (string) ($booking['currency'] ?: (defined('PMS_DEFAULT_CURRENCY_CODE') ? PMS_DEFAULT_CURRENCY_CODE : 'EUR'));
        $paymentId = $this->payments->create((int) $booking['id'], $method, PaymentRepository::PENDING, $amount, $currency);
        // The rooms stay held while the payment page is open.
        $until = time() + self::PAGE_MINUTES * 60;
        if ($booking['expires_at'] !== null && (int) $booking['expires_at'] < $until) {
            $this->bookings->setPaymentDeadline((int) $booking['id'], $until);
        }

        $separator = strpos($link, '?') === false ? '?' : '&';
        $payment = [
            'amount' => $amount,
            'currency' => $currency,
            'label' => $hotelTitle . ' · ' . $booking['reference'],
            'email' => (string) $booking['email'],
            'reference' => (string) $booking['reference'],
            'booking' => (int) $booking['id'],
            'payment' => $paymentId,
            'cancel_url' => $link . $separator . 'payment=cancelled',
            'expires_at' => time() + 1800,
            'locale' => $locale,
            'brand' => $hotelTitle
        ];

        try {
            if ($method === PaymentMethod::STRIPE) {
                $page = (new StripeGateway($config->stripe['secret'], $this->http))->createCheckout($payment + [
                    'success_url' => $link . $separator . 'payment=stripe&session_id={CHECKOUT_SESSION_ID}'
                ]);
            } elseif ($method === PaymentMethod::XENDIT) {
                $page = (new XenditGateway($config->xendit['secret'], $this->http))->createInvoice($payment + [
                    'success_url' => $link . $separator . 'payment=xendit&payment_id=' . $paymentId,
                    'cancel_url' => $link . $separator . 'payment=cancelled'
                ]);
            } else {
                $page = (new PayPalGateway($config->paypal['client'], $config->paypal['secret'], $config->paypal['sandbox'], $this->http))->createOrder($payment + [
                    'success_url' => $link . $separator . 'payment=paypal'
                ]);
            }
        } catch (PaymentException $exception) {
            $this->payments->close($paymentId, PaymentRepository::FAILED, $exception->getMessage());
            throw $exception;
        }
        $this->payments->setProviderRef($paymentId, $page['id']);

        return $page['url'];
    }

    /**
     * The guest comes back from Stripe: "paid", "processing" (a bank debit
     * confirmed later) or "failed".
     */
    public function returnFromStripe(array $booking, string $sessionId): string
    {
        $payment = $this->payments->findByProvider(PaymentMethod::STRIPE, $sessionId);
        if ($payment === null || (int) $payment['id_booking'] !== (int) $booking['id']) {
            return 'failed';
        }
        if ($payment['status'] === PaymentRepository::PAID) {
            return 'paid';
        }

        $session = (new StripeGateway($this->config($booking)->stripe['secret'], $this->http))->retrieveCheckout($sessionId);

        return $this->stripeSession($session) ?? 'failed';
    }

    /**
     * The guest comes back from PayPal after approving the order: it is
     * captured, unless the booking is no longer held.
     */
    public function returnFromPayPal(array $booking, string $orderId): string
    {
        $payment = $this->payments->findByProvider(PaymentMethod::PAYPAL, $orderId);
        if ($payment === null || (int) $payment['id_booking'] !== (int) $booking['id']) {
            return 'failed';
        }
        if ($payment['status'] === PaymentRepository::PAID) {
            return 'paid';
        }
        if (!$this->canPayOnline($booking, time())) {
            $this->payments->close((int) $payment['id'], PaymentRepository::CANCELLED, 'Booking no longer awaiting its payment.');
            return 'expired';
        }

        $config = $this->config($booking);
        $capture = (new PayPalGateway($config->paypal['client'], $config->paypal['secret'], $config->paypal['sandbox'], $this->http))->capture($orderId);
        if ($capture['status'] !== 'COMPLETED' || $capture['capture'] === '') {
            $this->payments->close((int) $payment['id'], PaymentRepository::FAILED, 'PayPal order ' . $capture['status']);
            return 'failed';
        }
        $this->complete($payment, $capture['capture'], $capture['amount']);

        return 'paid';
    }

    /**
     * The guest comes back from Xendit: retrieve the invoice to verify that it
     * was paid, or report an expired/cancelled invoice.
     */
    public function returnFromXendit(array $booking, string $invoiceId, int $paymentId = 0): string
    {
        $payment = $this->payments->findByProvider(PaymentMethod::XENDIT, $invoiceId);
        if ($payment === null && $paymentId > 0) {
            $candidate = $this->payments->find($paymentId);
            if ($candidate !== null && (int) $candidate['id_booking'] === (int) $booking['id']
                && (string) $candidate['method'] === PaymentMethod::XENDIT) {
                $payment = $candidate;
                $invoiceId = (string) $candidate['provider_ref'];
            }
        }
        if ($payment === null || (int) $payment['id_booking'] !== (int) $booking['id']) {
            return 'failed';
        }
        if ($payment['status'] === PaymentRepository::PAID) {
            return 'paid';
        }

        $invoice = (new XenditGateway($this->config($booking)->xendit['secret'], $this->http))->retrieveInvoice($invoiceId);

        return $this->xenditInvoice($invoice) ?? 'failed';
    }

    /**
     * Event of the Stripe webhook, whose signature was checked.
     */
    public function stripeEvent(array $event): void
    {
        $session = $event['data']['object'] ?? null;
        if (!is_array($session) || ($session['object'] ?? '') !== 'checkout.session') {
            return;
        }
        switch ($event['type'] ?? '') {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                $this->stripeSession($session);
                break;
            case 'checkout.session.expired':
            case 'checkout.session.async_payment_failed':
                $payment = is_string($session['id'] ?? null) ? $this->payments->findByProvider(PaymentMethod::STRIPE, $session['id']) : null;
                if ($payment !== null) {
                    $this->payments->close((int) $payment['id'], $event['type'] === 'checkout.session.expired' ? PaymentRepository::CANCELLED : PaymentRepository::FAILED, (string) $event['type']);
                }
                break;
        }
    }

    /**
     * Invoice callback from Xendit, after callback-token verification.
     */
    public function xenditEvent(array $event): void
    {
        $invoiceId = is_string($event['id'] ?? null) ? $event['id'] : '';
        if ($invoiceId === '') {
            return;
        }
        switch (strtoupper((string) ($event['status'] ?? ''))) {
            case 'PAID':
            case 'SETTLED':
                $this->xenditInvoice($event);
                break;
            case 'EXPIRED':
                $payment = $this->payments->findByProvider(PaymentMethod::XENDIT, $invoiceId);
                if ($payment !== null) {
                    $this->payments->close((int) $payment['id'], PaymentRepository::CANCELLED, 'Xendit invoice expired');
                }
                break;
        }
    }

    /**
     * Record a payment received by the hotel (cash, card terminal, transfer…).
     *
     * @param int $amount In cents.
     * @return bool Whether the booking has just been confirmed by this payment.
     */
    public function record(array $booking, int $amount, string $method, string $note, ?int $userId, int $paidDate, bool $notify): bool
    {
        $currency = (string) ($booking['currency'] ?: (defined('PMS_DEFAULT_CURRENCY_CODE') ? PMS_DEFAULT_CURRENCY_CODE : 'EUR'));
        $this->payments->create((int) $booking['id'], $method, PaymentRepository::PAID, $amount, $currency, $note, $userId, $paidDate);

        return $this->settle((int) $booking['id'], $notify);
    }

    /**
     * Payments recorded against the booking changed: update its sum and
     * confirm it when its prepayment is paid.
     *
     * @param bool $notify Send the e-mails of the confirmation.
     * @return bool Whether the booking has just been confirmed.
     */
    public function settle(int $bookingId, bool $notify): bool
    {
        $this->payments->refreshPaid($bookingId);
        $booking = $this->bookings->find($bookingId);
        if ($booking === null || $booking['status'] !== BookingStatus::AWAITING_PAYMENT
            || self::cents($booking['paid']) < self::cents($booking['due_now'])
            || !$this->bookings->confirmPayment($bookingId)) {
            return false;
        }

        if ($notify) {
            $booking['status'] = BookingStatus::CONFIRMED;
            $booking['expires_at'] = null;
            $mailer = new BookingMailer($this->db);
            $hotel = $mailer->hotel($booking);
            if (PaymentMethod::isOnline((string) $booking['payment_method'])) {
                // Nothing was sent when the guest left for the payment page.
                $mailer->sendNewBooking($booking, $hotel, $mailer->guestLink($booking));
            } else {
                $mailer->sendToGuest($booking, $hotel, BookingMailer::TO_GUEST_CONFIRMED, $mailer->guestLink($booking));
            }
        }

        return true;
    }

    /**
     * A booking cancelled by its guest: the payments made online are refunded
     * with their provider, those received by the hotel (transfer, cheque, at
     * the hotel) are left to the hotel, an attempt still open is closed.
     *
     * @return array<int,array{method:string,amount:int,currency:string,state:string}> state: refunded, manual or failed.
     */
    public function refundForCancellation(array $booking): array
    {
        $lines = [];
        $config = null;
        foreach ($this->payments->forBooking((int) $booking['id']) as $payment) {
            if ($payment['status'] === PaymentRepository::PENDING) {
                $this->payments->close((int) $payment['id'], PaymentRepository::CANCELLED, 'Booking cancelled by the guest');
                continue;
            }
            $amount = self::cents($payment['amount']);
            if ($payment['status'] !== PaymentRepository::PAID || $amount <= 0) {
                continue;
            }
            $method = (string) $payment['method'];
            $currency = (string) ($payment['currency'] ?: ($booking['currency'] ?? ''));
            $line = ['method' => $method, 'amount' => $amount, 'currency' => $currency, 'state' => 'manual'];
            $transaction = trim((string) $payment['transaction_ref']);
            if (in_array($method, [PaymentMethod::STRIPE, PaymentMethod::PAYPAL, PaymentMethod::XENDIT], true) && $transaction !== '') {
                try {
                    $config = $config ?? $this->config($booking);
                    if ($method === PaymentMethod::STRIPE) {
                        $refund = (new StripeGateway($config->stripe['secret'], $this->http))->refund($transaction, $amount, (int) $payment['id']);
                    } elseif ($method === PaymentMethod::PAYPAL) {
                        $refund = (new PayPalGateway($config->paypal['client'], $config->paypal['secret'], $config->paypal['sandbox'], $this->http))->refund($transaction, $amount, $currency, (int) $payment['id']);
                    } else {
                        $refund = (new XenditGateway($config->xendit['secret'], $this->http))->refund($transaction, $amount, $currency, (int) $payment['id']);
                    }
                    $this->payments->markRefunded((int) $payment['id'], $refund['id'] . ($refund['status'] !== '' ? ' (' . $refund['status'] . ')' : ''));
                    $line['state'] = 'refunded';
                } catch (\Throwable $exception) {
                    error_log('Multiresorts: refund of the payment ' . (int) $payment['id'] . ' failed: ' . $exception->getMessage());
                    $line['state'] = 'failed';
                }
            }
            $lines[] = $line;
        }
        $this->payments->refreshPaid((int) $booking['id']);

        return $lines;
    }

    /**
     * Remind the guests whose booking waits for its payment, once, while
     * there is time to pay (scheduled task). See PaymentReminder.
     *
     * @return int Reminders sent.
     */
    public function remind(int $now): int
    {
        $sent = 0;
        $mailer = new BookingMailer($this->db);
        foreach ($this->bookings->awaitingReminder($now) as $booking) {
            $started = null;
            foreach ($this->payments->forBooking((int) $booking['id']) as $payment) {
                if (PaymentMethod::isOnline((string) $payment['method'])) {
                    $started = max((int) $started, (int) $payment['add_date']);
                }
            }
            // Noted before sending, so that two runs never send it twice.
            if (!PaymentReminder::isDue($booking, $now, $started) || !$this->bookings->markReminded((int) $booking['id'], $now)) {
                continue;
            }
            $booking = $this->bookings->find((int) $booking['id']);
            if ($booking !== null && $mailer->sendToGuest($booking, $mailer->hotel($booking), BookingMailer::TO_GUEST_REMINDER, $mailer->guestLink($booking))) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Cancel the bookings still unpaid after their deadline, and tell the
     * guests (scheduled task).
     *
     * @return int Bookings cancelled.
     */
    public function expire(int $now): int
    {
        $cancelled = 0;
        $mailer = new BookingMailer($this->db);
        foreach ($this->bookings->expiredUnpaid($now) as $booking) {
            if (!$this->bookings->cancelUnpaid((int) $booking['id'], $now)) {
                continue;
            }
            $cancelled++;
            foreach ($this->payments->forBooking((int) $booking['id']) as $payment) {
                if ($payment['status'] === PaymentRepository::PENDING) {
                    $this->payments->close((int) $payment['id'], PaymentRepository::CANCELLED, 'Booking expired');
                }
            }
            // The e-mail needs the rooms and taxes of the booking.
            $booking = $this->bookings->find((int) $booking['id']);
            if ($booking !== null) {
                $mailer->sendToGuest($booking, $mailer->hotel($booking), BookingMailer::TO_GUEST_EXPIRED, $mailer->guestLink($booking));
            }
        }

        return $cancelled;
    }

    /**
     * @return string|null "paid", "processing" or null when unknown.
     */
    private function stripeSession(array $session): ?string
    {
        $payment = is_string($session['id'] ?? null) ? $this->payments->findByProvider(PaymentMethod::STRIPE, $session['id']) : null;
        if ($payment === null) {
            return null;
        }
        if (($session['payment_status'] ?? '') === 'paid') {
            $this->complete($payment, (string) ($session['payment_intent'] ?? ''), (int) ($session['amount_total'] ?? 0));
            return 'paid';
        }

        return ($session['status'] ?? '') === 'complete' ? 'processing' : null;
    }

    /**
     * @return string|null "paid", "processing" or null when unknown.
     */
    private function xenditInvoice(array $invoice): ?string
    {
        $invoiceId = is_string($invoice['id'] ?? null) ? $invoice['id'] : '';
        $payment = $invoiceId !== '' ? $this->payments->findByProvider(PaymentMethod::XENDIT, $invoiceId) : null;
        if ($payment === null) {
            return null;
        }
        $status = strtoupper((string) ($invoice['status'] ?? ''));
        if ($status === 'PAID' || $status === 'SETTLED') {
            $amount = (int) round(((float) ($invoice['paid_amount'] ?? $invoice['amount'] ?? 0)) * 100);
            $this->complete($payment, $invoiceId, $amount);
            return 'paid';
        }

        return null;
    }

    private function complete(array $payment, string $transaction, int $amount): void
    {
        if ($this->payments->markPaid((int) $payment['id'], $transaction, $amount > 0 ? $amount : self::cents($payment['amount']))) {
            $this->settle((int) $payment['id_booking'], true);
        }
    }

    /**
     * Cents of a decimal amount read from the database.
     */
    public static function cents($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
