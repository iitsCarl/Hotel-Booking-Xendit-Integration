<?php

/**
 * Taxes and fees of a booking: VAT included in the room amount, other taxes
 * added to the total.
 */
return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_booking_tax(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_booking` int NOT NULL,
    `id_tax` int NOT NULL DEFAULT 0,
    `name` varchar(100),
    `type` varchar(20),
    `included` int NOT NULL DEFAULT 0,
    `amount` decimal(10,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `booking_tax_booking` (`id_booking`),
    CONSTRAINT `booking_tax_booking_fkey` FOREIGN KEY (`id_booking`) REFERENCES `pm_booking` (`id`) ON DELETE CASCADE
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
