<?php

/**
 * Bookings: the stay, the guest and the amounts at the time of the booking.
 * Dates are midnight UTC timestamps; departure is the day after the last
 * night. token is the private key of the link sent to the guest. users
 * copies the owners of the hotel, which limits the bookings an owner sees in
 * the administration.
 */
return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_booking(
    `id` int NOT NULL AUTO_INCREMENT,
    `reference` varchar(20) NOT NULL,
    `token` char(32) NOT NULL,
    `id_hotel` int NOT NULL,
    `id_user` int,
    `users` text,
    `lang` int NOT NULL DEFAULT 0,
    `status` varchar(20) NOT NULL DEFAULT 'pending',
    `arrival` int NOT NULL,
    `departure` int NOT NULL,
    `nights` int NOT NULL,
    `adults` int NOT NULL DEFAULT 0,
    `children` int NOT NULL DEFAULT 0,
    `currency` varchar(3),
    `room_amount` decimal(10,2) NOT NULL DEFAULT 0,
    `vat_amount` decimal(10,2) NOT NULL DEFAULT 0,
    `fees_amount` decimal(10,2) NOT NULL DEFAULT 0,
    `total` decimal(10,2) NOT NULL DEFAULT 0,
    `paid` decimal(10,2) NOT NULL DEFAULT 0,
    `payment_method` varchar(30),
    `firstname` varchar(100),
    `lastname` varchar(100),
    `email` varchar(190),
    `phone` varchar(50),
    `company` varchar(100),
    `address` varchar(250),
    `postcode` varchar(20),
    `city` varchar(100),
    `country` varchar(100),
    `comments` text,
    `add_date` int,
    `edit_date` int,
    `cancel_date` int,
    PRIMARY KEY (`id`),
    UNIQUE KEY `booking_reference` (`reference`),
    KEY `booking_hotel_dates` (`id_hotel`, `arrival`, `departure`),
    KEY `booking_email` (`email`)
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
