<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

/**
 * HTTPS calls to the payment providers and to the European Central Bank
 * (exchange rates), with certificate checks and short timeouts. A transport can be given instead of cURL, for the tests.
 */
final class HttpClient
{
    /** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{status:int,body:string} */
    private $transport;

    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport;
    }

    /**
     * @param string[] $headers "Name: value" lines.
     * @return array{status:int,body:string}
     * @throws PaymentException When the provider cannot be reached.
     */
    public function request(string $method, string $url, array $headers, ?string $body = null): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($method, $url, $headers, $body);
        }
        if (!function_exists('curl_init')) {
            throw new PaymentException('The cURL extension of PHP is required for online payments.');
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($response === false) {
            throw new PaymentException('The payment provider could not be reached: ' . $error);
        }

        return ['status' => $status, 'body' => (string) $response];
    }

    /**
     * Decoded JSON answer of a successful call.
     *
     * @param array{status:int,body:string} $response
     * @throws PaymentException When the provider refuses the call.
     */
    public static function json(array $response, string $provider): array
    {
        $data = json_decode($response['body'], true);
        if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($data)) {
            $message = is_array($data) ? (string) ($data['error']['message'] ?? $data['message'] ?? $data['error_description'] ?? '') : '';
            throw new PaymentException(sprintf('%s answered %d%s', $provider, $response['status'], $message !== '' ? ': ' . $message : '.'));
        }

        return $data;
    }
}
