<?php

namespace DevCarl\Extensions\Multiresorts\Currency;

use DevCarl\Extensions\Multiresorts\Payments\HttpClient;
use DevCarl\Extensions\Multiresorts\Payments\PaymentException;

/**
 * Scheduled task (php bin/devcarl cron): the reference rates of the European
 * Central Bank, read every few hours when the site has more than one
 * currency. The Bank publishes them once a working day; a failed reading
 * keeps the rates read before, and is told on the diagnostic screen.
 */
final class ExchangeTasks
{
    public const NAME = 'mr_exchange_rates';
    public const INTERVAL = 360;

    private $db;
    /** @var HttpClient */
    private $http;

    public function __construct($db, ?HttpClient $http = null)
    {
        $this->db = $db;
        $this->http = $http ?? new HttpClient();
    }

    public function update(): void
    {
        $store = new ExchangeRateStore($this->db);
        if (count($store->currencies()) < 2) {
            return;
        }
        try {
            $response = $this->http->request('GET', ExchangeRates::ECB_URL, ['Accept: application/xml']);
            $read = $response['status'] === 200 ? ExchangeRates::parseEcb($response['body']) : null;
            $store->saveBank($read, time(), $read === null ? 'The European Central Bank answered ' . $response['status'] . ' without its rates.' : '');
        } catch (PaymentException $exception) {
            $store->saveBank(null, time(), 'The European Central Bank could not be reached.');
        }
    }
}
