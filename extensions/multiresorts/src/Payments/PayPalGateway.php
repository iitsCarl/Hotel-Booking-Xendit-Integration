<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

/**
 * Payments with PayPal (Orders API v2): the guest approves the payment on
 * PayPal, then comes back to the booking page, where the order is captured.
 */
final class PayPalGateway
{
    private const LIVE = 'https://api-m.paypal.com';
    private const SANDBOX = 'https://api-m.sandbox.paypal.com';

    /** @var string */
    private $clientId;
    /** @var string */
    private $secret;
    /** @var string */
    private $api;
    /** @var HttpClient */
    private $http;
    /** @var string|null */
    private $token;

    public function __construct(string $clientId, string $secret, bool $sandbox, ?HttpClient $http = null)
    {
        $this->clientId = $clientId;
        $this->secret = $secret;
        $this->api = $sandbox ? self::SANDBOX : self::LIVE;
        $this->http = $http ?? new HttpClient();
    }

    /**
     * Create an order; the guest approves it at the returned address.
     *
     * @param array{amount:int,currency:string,label:string,reference:string,booking:int,payment:int,success_url:string,cancel_url:string,brand:string,locale:string} $payment
     * @return array{id:string,url:string}
     */
    public function createOrder(array $payment): array
    {
        $order = HttpClient::json($this->http->request('POST', $this->api . '/v2/checkout/orders', $this->headers([
            'PayPal-Request-Id: mr-order-' . $payment['payment']
        ]), (string) json_encode([
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $payment['reference'],
                'custom_id' => (string) $payment['booking'],
                'invoice_id' => $payment['reference'] . '-' . $payment['payment'],
                'description' => mb_substr($payment['label'], 0, 127),
                'amount' => ['currency_code' => strtoupper($payment['currency']), 'value' => self::value($payment['amount'])]
            ]],
            'payment_source' => ['paypal' => ['experience_context' => array_filter([
                'brand_name' => mb_substr($payment['brand'], 0, 127),
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'return_url' => $payment['success_url'],
                'cancel_url' => $payment['cancel_url'],
                'locale' => preg_match('/^[a-z]{2}-[A-Z]{2}$/', $payment['locale']) ? $payment['locale'] : null
            ])]]
        ])), 'PayPal');

        $url = '';
        foreach ($order['links'] ?? [] as $link) {
            if (in_array($link['rel'] ?? '', ['payer-action', 'approve'], true) && strpos((string) ($link['href'] ?? ''), 'https://') === 0) {
                $url = (string) $link['href'];
            }
        }
        if (!is_string($order['id'] ?? null) || $url === '') {
            throw new PaymentException('PayPal returned no approval page.');
        }

        return ['id' => $order['id'], 'url' => $url];
    }

    /**
     * Capture an approved order.
     *
     * @return array{status:string,capture:string,amount:int,currency:string}
     */
    public function capture(string $orderId): array
    {
        if (!preg_match('/^[A-Z0-9]{10,30}$/', $orderId)) {
            throw new PaymentException('Invalid PayPal order id.');
        }
        $order = HttpClient::json($this->http->request('POST', $this->api . '/v2/checkout/orders/' . $orderId . '/capture', $this->headers([
            'PayPal-Request-Id: mr-capture-' . $orderId,
            'Prefer: return=representation'
        ]), '{}'), 'PayPal');

        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? [];

        return [
            'status' => (string) ($order['status'] ?? ''),
            'capture' => (string) ($capture['id'] ?? ''),
            'amount' => (int) round(((float) ($capture['amount']['value'] ?? 0)) * 100),
            'currency' => (string) ($capture['amount']['currency_code'] ?? '')
        ];
    }

    /**
     * Refund a captured payment, once (the request id is the payment of the site).
     *
     * @return array{id:string,status:string} status: COMPLETED, PENDING…
     */
    public function refund(string $captureId, int $amount, string $currency, int $paymentId): array
    {
        if (!preg_match('/^[A-Z0-9]{10,30}$/', $captureId) || $amount <= 0 || !preg_match('/^[A-Z]{3}$/', strtoupper($currency))) {
            throw new PaymentException('Invalid PayPal payment to refund.');
        }
        $refund = HttpClient::json($this->http->request('POST', $this->api . '/v2/payments/captures/' . $captureId . '/refund', $this->headers([
            'PayPal-Request-Id: mr-refund-' . $paymentId,
            'Prefer: return=representation'
        ]), (string) json_encode(['amount' => ['value' => self::value($amount), 'currency_code' => strtoupper($currency)]])), 'PayPal');
        if (!is_string($refund['id'] ?? null)) {
            throw new PaymentException('PayPal returned no refund.');
        }

        return ['id' => $refund['id'], 'status' => (string) ($refund['status'] ?? '')];
    }

    /**
     * "123.45" from 12345 cents.
     */
    public static function value(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * @return string[]
     */
    private function headers(array $extra = []): array
    {
        return array_merge(['Authorization: Bearer ' . $this->token(), 'Content-Type: application/json'], $extra);
    }

    private function token(): string
    {
        if ($this->token === null) {
            $answer = HttpClient::json($this->http->request('POST', $this->api . '/v1/oauth2/token', [
                'Authorization: Basic ' . base64_encode($this->clientId . ':' . $this->secret),
                'Content-Type: application/x-www-form-urlencoded'
            ], 'grant_type=client_credentials'), 'PayPal');
            if (!is_string($answer['access_token'] ?? null)) {
                throw new PaymentException('PayPal returned no access token.');
            }
            $this->token = $answer['access_token'];
        }

        return $this->token;
    }
}
