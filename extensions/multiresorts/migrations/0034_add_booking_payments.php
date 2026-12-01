<?php

/**
 * Payments of the bookings. due_now is the amount asked before the arrival
 * (prepayment); a booking awaiting its payment holds its rooms until
 * expires_at (no limit when empty). Each payment, online or recorded by the
 * hotel, is a line of pm_booking_payment; pm_booking.paid is their sum.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    foreach ([
        'due_now' => 'ADD COLUMN `due_now` decimal(10,2) NOT NULL DEFAULT 0 AFTER `paid`',
        'expires_at' => 'ADD COLUMN `expires_at` int NULL AFTER `due_now`, ADD KEY `booking_expiry` (`status`, `expires_at`)'
    ] as $column => $definition) {
        $exists->execute([':table' => 'pm_booking', ':column' => $column]);
        if ($exists->fetchColumn() === false) {
            $db->exec('ALTER TABLE pm_booking ' . $definition);
        }
    }

    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_booking_payment(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_booking` int NOT NULL,
    `method` varchar(20) NOT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'pending',
    `amount` decimal(10,2) NOT NULL DEFAULT 0,
    `currency` varchar(3),
    `provider_ref` varchar(191),
    `transaction_ref` varchar(191),
    `note` varchar(250),
    `add_date` int NOT NULL,
    `paid_date` int,
    `id_user` int,
    PRIMARY KEY (`id`),
    KEY `booking_payment_booking` (`id_booking`),
    UNIQUE KEY `booking_payment_provider` (`method`, `provider_ref`),
    CONSTRAINT `booking_payment_booking_fkey` FOREIGN KEY (`id_booking`) REFERENCES `pm_booking` (`id`) ON DELETE CASCADE
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
