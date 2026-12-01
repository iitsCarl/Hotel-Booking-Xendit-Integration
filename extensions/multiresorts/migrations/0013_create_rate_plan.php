<?php

return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_rate_plan(
    `id` int NOT NULL AUTO_INCREMENT,
    `lang` int NOT NULL,
    `id_hotel` int NOT NULL,
    `rooms` varchar(250),
    `title` varchar(250),
    `descr` text,
    `adjustment_type` varchar(20) NOT NULL DEFAULT 'percent',
    `adjustment` decimal(10,2) NOT NULL DEFAULT 0,
    `meal_plan` varchar(20) NOT NULL DEFAULT 'none',
    `refundable` varchar(1),
    `free_cancellation_days` int,
    `min_nights` int,
    `max_nights` int,
    `min_advance` int,
    `max_advance` int,
    `checked` int DEFAULT 0,
    `rank` int DEFAULT 0,
    PRIMARY KEY (`id`, `lang`),
    KEY `rate_plan_hotel` (`id_hotel`),
    CONSTRAINT `rate_plan_lang_fkey` FOREIGN KEY (`lang`) REFERENCES `pm_lang` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
