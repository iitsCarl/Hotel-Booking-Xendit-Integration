<?php

return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_room(
    `id` int NOT NULL AUTO_INCREMENT,
    `lang` int NOT NULL,
    `id_hotel` int NOT NULL,
    `users` text,
    `title` varchar(250),
    `subtitle` varchar(250),
    `alias` varchar(100),
    `descr` text,
    `text` longtext,
    `max_adults` int DEFAULT 2,
    `max_children` int DEFAULT 0,
    `max_people` int DEFAULT 2,
    `min_people` int DEFAULT 1,
    `stock` int DEFAULT 1,
    `price` double DEFAULT 0,
    `size` int,
    `facilities` varchar(250),
    `home` int DEFAULT 0,
    `checked` int DEFAULT 0,
    `rank` int DEFAULT 0,
    `add_date` int,
    `edit_date` int,
    PRIMARY KEY (`id`, `lang`),
    CONSTRAINT `room_lang_fkey` FOREIGN KEY (`lang`) REFERENCES `pm_lang` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT `room_hotel_fkey` FOREIGN KEY (`id_hotel`, `lang`) REFERENCES `pm_hotel` (`id`, `lang`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
