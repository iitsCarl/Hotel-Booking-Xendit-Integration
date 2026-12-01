<?php

/**
 * Services added to the stays (module Services): price VAT included, counted
 * per stay or per night, for the booking, each room, guest, adult or child;
 * mandatory or chosen by the guest, with a quantity. start_date and end_date
 * (midnight UTC) limit the nights when a service is offered. The services
 * of a booking are copied into pm_booking_service with their price.
 */
return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_service(
    `id` int NOT NULL AUTO_INCREMENT,
    `lang` int NOT NULL,
    `id_hotel` int NOT NULL,
    `rooms` varchar(250),
    `title` varchar(250),
    `descr` text,
    `price` decimal(10,2) NOT NULL DEFAULT 0,
    `basis` varchar(10) NOT NULL DEFAULT 'stay',
    `target` varchar(10) NOT NULL DEFAULT 'booking',
    `vat_rate` decimal(5,2),
    `mandatory` varchar(1),
    `max_quantity` int,
    `start_date` int,
    `end_date` int,
    `icon` varchar(50),
    `checked` int DEFAULT 0,
    `rank` int DEFAULT 0,
    PRIMARY KEY (`id`, `lang`),
    KEY `service_hotel` (`id_hotel`),
    CONSTRAINT `service_lang_fkey` FOREIGN KEY (`lang`) REFERENCES `pm_lang` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_booking_service(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_booking` int NOT NULL,
    `id_service` int NOT NULL,
    `title` varchar(250),
    `quantity` int NOT NULL DEFAULT 1,
    `mandatory` int NOT NULL DEFAULT 0,
    `amount` decimal(10,2) NOT NULL DEFAULT 0,
    `vat_amount` decimal(10,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `booking_service_booking` (`id_booking`),
    CONSTRAINT `booking_service_booking_fkey` FOREIGN KEY (`id_booking`) REFERENCES `pm_booking` (`id`) ON DELETE CASCADE
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_booking', ':column' => 'extras_amount']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_booking ADD COLUMN `extras_amount` decimal(10,2) NOT NULL DEFAULT 0 AFTER `fees_amount`');
    }
};
