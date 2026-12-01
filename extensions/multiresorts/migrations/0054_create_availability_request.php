<?php

/**
 * Requests of guests for a stay the hotel cannot sell (full, or not for sale
 * yet): the stay and the party asked for, the guest, and what the hotel did
 * (answered, or turned into a booking).
 */
return static function (\PDO $db): void {
    $db->exec(
        "CREATE TABLE IF NOT EXISTS pm_availability_request (
            `id` int NOT NULL AUTO_INCREMENT,
            `id_hotel` int NOT NULL,
            `lang` int NOT NULL DEFAULT 0,
            `arrival` int NOT NULL,
            `departure` int NOT NULL,
            `adults` int NOT NULL DEFAULT 1,
            `children_ages` varchar(100) NOT NULL DEFAULT '',
            `firstname` varchar(100) NOT NULL DEFAULT '',
            `lastname` varchar(100) NOT NULL DEFAULT '',
            `email` varchar(190) NOT NULL DEFAULT '',
            `phone` varchar(50) NOT NULL DEFAULT '',
            `message` text,
            `status` varchar(20) NOT NULL DEFAULT 'new',
            `id_user` int,
            `id_booking` int,
            `id_admin` int,
            `add_date` int NOT NULL,
            `answer_date` int,
            PRIMARY KEY (`id`),
            KEY `availability_request_hotel` (`id_hotel`, `status`, `add_date`),
            KEY `availability_request_email` (`email`)
        ) ENGINE=INNODB DEFAULT CHARSET=utf8mb4"
    );
};
