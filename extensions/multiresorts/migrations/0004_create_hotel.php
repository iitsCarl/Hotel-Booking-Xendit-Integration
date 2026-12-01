<?php

return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_hotel(
    `id` int NOT NULL AUTO_INCREMENT,
    `lang` int NOT NULL,
    `users` text,
    `title` varchar(250),
    `subtitle` varchar(250),
    `title_tag` varchar(250),
    `alias` varchar(100),
    `descr` text,
    `text` longtext,
    `class` int DEFAULT 0,
    `address` varchar(250),
    `lat` double,
    `lng` double,
    `email` varchar(100),
    `phone` varchar(50),
    `web` varchar(250),
    `check_in` varchar(20),
    `check_out` varchar(20),
    `facilities` varchar(250),
    `id_destination` int,
    `robots` varchar(20) DEFAULT 'index,follow',
    `home` int DEFAULT 0,
    `checked` int DEFAULT 0,
    `rank` int DEFAULT 0,
    `add_date` int,
    `edit_date` int,
    PRIMARY KEY (`id`, `lang`),
    KEY `hotel_destination` (`id_destination`),
    CONSTRAINT `hotel_lang_fkey` FOREIGN KEY (`lang`) REFERENCES `pm_lang` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
