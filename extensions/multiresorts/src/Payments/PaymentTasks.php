<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Scheduled task (php bin/devcarl cron): the guests whose booking waits for
 * its payment are reminded once while there is time to pay (unless the
 * settings say not to), and the bookings left unpaid after their deadline are
 * cancelled, their rooms released and the guests told.
 */
final class PaymentTasks
{
    public const NAME = 'mr_unpaid_bookings';
    public const INTERVAL = 5;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function expire(): void
    {
        $service = new PaymentService($this->db);
        if (!empty(Settings::values($this->db)['payment_reminders'])) {
            $service->remind(time());
        }
        $service->expire(time());
    }
}
