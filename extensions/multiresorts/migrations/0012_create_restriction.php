<?php

return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_restriction(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_hotel` int NOT NULL,
    `rooms` varchar(250),
    `start_date` int NOT NULL,
    `end_date` int NOT NULL,
    `min_stay` int,
    `max_stay` int,
    `closed_arrival` varchar(20),
    `closed_departure` varchar(20),
    `stop_sell` varchar(1),
    `checked` int DEFAULT 1,
    PRIMARY KEY (`id`),
    KEY `restriction_hotel_period` (`id_hotel`, `start_date`, `end_date`)
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
