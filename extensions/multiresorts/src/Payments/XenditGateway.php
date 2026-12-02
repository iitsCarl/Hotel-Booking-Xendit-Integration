<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

/**
 * Payments through an Xendit hosted invoice. Xendit accepts the payment
 * channels enabled on the merchant account and redirects the guest back here.
 */
final class XenditGateway
{
    private const API = 'https://api.xendit.co';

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
     * Create a hosted invoice.
     *
     * @param array{amount:int,currency:string,label:string,email:string,reference:string,booking:int,payment:int,success_url:string,cancel_url:string,expires_at:int,locale:string} $payment
     * @return array{id:string,url:string}
     */
    public function createInvoice(array $payment): array
    {
        $duration = max(60, $payment['expires_at'] - time());
        $body = [
            'external_id' => $payment['reference'] . '-' . $payment['payment'],
            'amount' => self::amount($payment['amount']),
            'payer_email' => $payment['email'],
            'description' => mb_substr($payment['label'], 0, 250),
            'invoice_duration' => $duration,
            'currency' => strtoupper($payment['currency']),
            'success_redirect_url' => $payment['success_url'],
            'failure_redirect_url' => $payment['cancel_url'],
            'metadata' => ['booking' => (string) $payment['booking'], 'payment' => (string) $payment['payment'], 'reference' => $payment['reference']]
        ];
        if ($payment['email'] !== '') {
            $body['customer'] = ['email' => $payment['email']];
        }
        $invoice = HttpClient::json($this->http->request('POST', self::API . '/v2/invoices', $this->headers([
            'Idempotency-Key: mr-invoice-' . $payment['payment']
        ]), (string) json_encode($body)), 'Xendit');

        if (!is_string($invoice['id'] ?? null) || !is_string($invoice['invoice_url'] ?? null)
            || strpos($invoice['invoice_url'], 'https://') !== 0) {
            throw new PaymentException('Xendit returned no invoice page.');
        }

        return ['id' => $invoice['id'], 'url' => $invoice['invoice_url']];
    }

    public function retrieveInvoice(string $invoiceId): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{8,191}$/', $invoiceId)) {
            throw new PaymentException('Invalid Xendit invoice id.');
        }

        return HttpClient::json($this->http->request('GET', self::API . '/v2/invoices/' . rawurlencode($invoiceId), $this->headers()), 'Xendit');
    }

    /**
     * Refund a paid invoice.
     *
     * @return array{id:string,status:string}
     */
    public function refund(string $invoiceId, int $amount, string $currency, int $paymentId): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{8,191}$/', $invoiceId) || $amount <= 0) {
            throw new PaymentException('Invalid Xendit payment to refund.');
        }
        $refund = HttpClient::json($this->http->request('POST', self::API . '/refunds', $this->headers([
            'Idempotency-Key: mr-refund-' . $paymentId
        ]), (string) json_encode([
            'invoice_id' => $invoiceId,
            'amount' => self::amount($amount),
            'currency' => strtoupper($currency),
            'reason' => 'REQUESTED_BY_CUSTOMER',
            'metadata' => ['payment' => (string) $paymentId]
        ])), 'Xendit');
        if (!is_string($refund['id'] ?? null)) {
            throw new PaymentException('Xendit returned no refund.');
        }

        return ['id' => $refund['id'], 'status' => (string) ($refund['status'] ?? '')];
    }

    /**
     * Verify Xendit callback authentication. Xendit sends the callback token
     * configured in the dashboard in the x-callback-token header.
     */
    public static function verifyWebhook(string $payload, string $callbackToken, string $expectedToken): ?array
    {
        if ($expectedToken === '' || $callbackToken === '' || !hash_equals($expectedToken, $callbackToken)) {
            return null;
        }
        $event = json_decode($payload, true);

        return is_array($event) ? $event : null;
    }

    /**
     * "123.45" from 12345 cents.
     */
    public static function amount(int $cents): float
    {
        return round($cents / 100, 2);
    }

    /**
     * @return string[]
     */
    private function headers(array $extra = []): array
    {
        return array_merge([
            'Authorization: Basic ' . base64_encode($this->secretKey . ':'),
            'Content-Type: application/json',
            'Accept: application/json'
        ], $extra);
    }
}
