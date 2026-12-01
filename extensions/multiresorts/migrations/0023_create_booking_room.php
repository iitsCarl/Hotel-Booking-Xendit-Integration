<?php

/**
 * Rooms of a booking, one line per room with its guests, rate plan and price
 * per night at the time of the booking.
 */
return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_booking_room(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_booking` int NOT NULL,
    `id_room` int NOT NULL,
    `room_title` varchar(250),
    `id_rate_plan` int NOT NULL DEFAULT 0,
    `rate_plan_title` varchar(250),
    `meal_plan` varchar(20),
    `refundable` int NOT NULL DEFAULT 1,
    `free_cancellation_days` int,
    `adults` int NOT NULL DEFAULT 0,
    `children_ages` varchar(100),
    `nights` text,
    `amount` decimal(10,2) NOT NULL DEFAULT 0,
    `total` decimal(10,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `booking_room_booking` (`id_booking`),
    KEY `booking_room_room` (`id_room`),
    CONSTRAINT `booking_room_booking_fkey` FOREIGN KEY (`id_booking`) REFERENCES `pm_booking` (`id`) ON DELETE CASCADE
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
