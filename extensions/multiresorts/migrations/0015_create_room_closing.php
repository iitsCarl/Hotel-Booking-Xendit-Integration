<?php

return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_room_closing(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_hotel` int NOT NULL,
    `id_room` int NOT NULL,
    `start_date` int NOT NULL,
    `end_date` int NOT NULL,
    `quantity` int NOT NULL DEFAULT 1,
    `note` varchar(250),
    `checked` int DEFAULT 1,
    PRIMARY KEY (`id`),
    KEY `room_closing_room_period` (`id_room`, `start_date`, `end_date`)
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
