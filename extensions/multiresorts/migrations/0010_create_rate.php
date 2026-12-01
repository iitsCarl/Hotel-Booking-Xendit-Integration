<?php

return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_rate(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_hotel` int NOT NULL,
    `id_room` int NOT NULL,
    `start_date` int NOT NULL,
    `end_date` int NOT NULL,
    `price` decimal(10,2) NOT NULL DEFAULT 0,
    `price_1` decimal(10,2),
    `price_2` decimal(10,2),
    `price_3` decimal(10,2),
    `price_4` decimal(10,2),
    `price_5` decimal(10,2),
    `price_6` decimal(10,2),
    `price_7` decimal(10,2),
    `people` int NOT NULL DEFAULT 2,
    `price_extra_adult` decimal(10,2) NOT NULL DEFAULT 0,
    `price_extra_child` decimal(10,2) NOT NULL DEFAULT 0,
    `checked` int DEFAULT 1,
    PRIMARY KEY (`id`),
    KEY `rate_room_period` (`id_room`, `start_date`, `end_date`),
    KEY `rate_hotel` (`id_hotel`)
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
