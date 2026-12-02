<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

/**
 * Payments on a Stripe Checkout page: the guest pays by card, Apple Pay,
 * Google Pay or the other methods enabled in the Stripe account, on a page
 * hosted by Stripe; no card number goes through the site.
 */
final class StripeGateway
{
    private const API = 'https://api.stripe.com/v1/';
    /** Seconds allowed between the signature of an event and its reception. */
    public const WEBHOOK_TOLERANCE = 300;

    /** @var string */
    private $secretKey;
    /** @var HttpClient */
    private $http;

    public function __construct(string $secretKey, ?HttpClient $http = null)
    {
        $this->secretKey = $secretKey;
        $this->http = $http ?? new HttpClient();
    }

    /**
     * Open a Checkout session for an amount.
     *
     * @param array{amount:int,currency:string,label:string,email:string,reference:string,booking:int,payment:int,success_url:string,cancel_url:string,expires_at:int,locale:string} $payment
     * @return array{id:string,url:string}
     */
    public function createCheckout(array $payment): array
    {
        $params = [
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($payment['currency']),
                    'unit_amount' => $payment['amount'],
                    'product_data' => ['name' => mb_substr($payment['label'], 0, 250)]
                ]
            ]],
            'customer_email' => $payment['email'],
            'client_reference_id' => $payment['reference'],
            'metadata' => ['booking' => (string) $payment['booking'], 'payment' => (string) $payment['payment']],
            'payment_intent_data' => [
                'description' => mb_substr($payment['label'], 0, 250),
                'metadata' => ['booking' => (string) $payment['booking'], 'reference' => $payment['reference']]
            ],
            'success_url' => $payment['success_url'],
            'cancel_url' => $payment['cancel_url'],
            // Stripe accepts from 30 minutes to 24 hours.
            'expires_at' => max(time() + 1800, min(time() + 86400, $payment['expires_at'])),
            'locale' => in_array($payment['locale'], ['fr', 'en', 'de', 'es', 'it', 'nl', 'pt', 'ru', 'tr'], true) ? $payment['locale'] : 'auto'
        ];

        $session = HttpClient::json($this->http->request('POST', self::API . 'checkout/sessions', $this->headers([
            'Idempotency-Key: mr-checkout-' . $payment['payment']
        ]), http_build_query($params, '', '&')), 'Stripe');
        if (!is_string($session['id'] ?? null) || !is_string($session['url'] ?? null) || strpos($session['url'], 'https://') !== 0) {
            throw new PaymentException('Stripe returned no Checkout page.');
        }

        return ['id' => $session['id'], 'url' => $session['url']];
    }

    /**
     * A Checkout session, to check its payment when the guest comes back.
     */
    public function retrieveCheckout(string $sessionId): array
    {
        if (!preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/', $sessionId)) {
            throw new PaymentException('Invalid Checkout session id.');
        }

        return HttpClient::json($this->http->request('GET', self::API . 'checkout/sessions/' . $sessionId, $this->headers()), 'Stripe');
    }

    /**
     * Event sent to the webhook, when its signature is valid and recent.
     *
     * @param string $signature Stripe-Signature header: "t=…,v1=…".
     */
    public static function verifyWebhook(string $payload, string $signature, string $secret, int $now): ?array
    {
        if ($secret === '' || $signature === '') {
            return null;
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signature) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($name === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($name === 'v1') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || abs($now - $timestamp) > self::WEBHOOK_TOLERANCE) {
            return null;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                $event = json_decode($payload, true);
                return is_array($event) ? $event : null;
            }
        }

        return null;
    }

    /**
     * Refund a payment, once (the idempotency key is the payment of the site).
     *
     * @return array{id:string,status:string} status: succeeded, pending…
     */
    public function refund(string $paymentIntent, int $amount, int $paymentId): array
    {
        if (!preg_match('/^pi_[A-Za-z0-9]{8,80}$/', $paymentIntent) || $amount <= 0) {
            throw new PaymentException('Invalid Stripe payment to refund.');
        }
        $refund = HttpClient::json($this->http->request('POST', self::API . 'refunds', $this->headers([
            'Idempotency-Key: mr-refund-' . $paymentId
        ]), http_build_query([
            'payment_intent' => $paymentIntent,
            'amount' => $amount,
            'reason' => 'requested_by_customer',
            'metadata' => ['payment' => (string) $paymentId]
        ], '', '&')), 'Stripe');
        if (!is_string($refund['id'] ?? null)) {
            throw new PaymentException('Stripe returned no refund.');
        }

        return ['id' => $refund['id'], 'status' => (string) ($refund['status'] ?? '')];
    }

    /**
     * @return string[]
     */
    private function headers(array $extra = []): array
    {
        return array_merge([
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/x-www-form-urlencoded',
            'Stripe-Version: 2024-06-20'
        ], $extra);
    }
}
