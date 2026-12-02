<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Extensions\Multiresorts\Payments\PaymentService;
use DevCarl\Extensions\Multiresorts\Payments\StripeGateway;
use DevCarl\Extensions\Multiresorts\Payments\XenditGateway;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Notifications of the payment providers (system routes, without session nor
 * CSRF token: the signature of each event is checked instead). The hotels
 * using their own Stripe account add ?hotel={id} to the address, so that the
 * signing secret of their account is used.
 */
final class PaymentWebhooks
{
    public const STRIPE_PATH = 'multiresorts/stripe/webhook';
    public const XENDIT_PATH = 'multiresorts/xendit/webhook';
    /** Largest event accepted, in bytes. */
    private const MAX_PAYLOAD = 262144;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function stripe(): void
    {
        $payload = (string) file_get_contents('php://input', false, null, 0, self::MAX_PAYLOAD + 1);
        $hotelId = (int) ($_GET['hotel'] ?? 0);
        $config = $hotelId > 0 ? Settings::payment($this->db, $hotelId) : null;
        $secret = $config !== null && $config->stripe['own']
            ? $config->stripe['webhook']
            : (string) (Settings::values($this->db)['stripe_webhook_secret'] ?? '');

        $event = strlen($payload) <= self::MAX_PAYLOAD
            ? StripeGateway::verifyWebhook($payload, (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''), $secret, time())
            : null;
        if ($event === null) {
            http_response_code(400);
            echo 'Invalid signature';
            return;
        }

        try {
            (new PaymentService($this->db))->stripeEvent($event);
        } catch (\Throwable $exception) {
            // Stripe sends the event again later.
            error_log('Multiresorts Stripe webhook: ' . $exception->getMessage());
            http_response_code(500);
            echo 'Error';
            return;
        }
        http_response_code(200);
        echo 'OK';
    }

    public function xendit(): void
    {
        $payload = (string) file_get_contents('php://input', false, null, 0, self::MAX_PAYLOAD + 1);
        $hotelId = (int) ($_GET['hotel'] ?? 0);
        $config = $hotelId > 0 ? Settings::payment($this->db, $hotelId) : null;
        $token = $config !== null && $config->xendit['own']
            ? $config->xendit['webhook']
            : (string) (Settings::values($this->db)['xendit_webhook_token'] ?? '');

        $event = strlen($payload) <= self::MAX_PAYLOAD
            ? XenditGateway::verifyWebhook($payload, (string) ($_SERVER['HTTP_X_CALLBACK_TOKEN'] ?? ''), $token)
            : null;
        if ($event === null) {
            http_response_code(400);
            echo 'Invalid callback token';
            return;
        }

        try {
            (new PaymentService($this->db))->xenditEvent($event);
        } catch (\Throwable $exception) {
            error_log('Multiresorts Xendit webhook: ' . $exception->getMessage());
            http_response_code(500);
            echo 'Error';
            return;
        }
        http_response_code(200);
        echo 'OK';
    }
}
