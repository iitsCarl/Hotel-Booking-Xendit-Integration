<?php

/**
 * Applications of hotel owners, sent from their customer area: the property
 * described, the answer of the administration and, once accepted, the draft
 * hotel created for the owner. Removed with the account.
 */
return static function (\PDO $db): void {
    $db->exec(
        "CREATE TABLE IF NOT EXISTS pm_owner_request (
            `id` int NOT NULL AUTO_INCREMENT,
            `id_user` int NOT NULL,
            `lang` int NOT NULL DEFAULT 0,
            `hotel_name` varchar(250) NOT NULL,
            `city` varchar(100) NOT NULL DEFAULT '',
            `country` varchar(100) NOT NULL DEFAULT '',
            `phone` varchar(50) NOT NULL DEFAULT '',
            `website` varchar(250) NOT NULL DEFAULT '',
            `rooms` int,
            `message` text,
            `status` varchar(20) NOT NULL DEFAULT 'pending',
            `reply` text,
            `id_hotel` int,
            `id_admin` int,
            `add_date` int NOT NULL,
            `decision_date` int,
            PRIMARY KEY (`id`),
            KEY `owner_request_status` (`status`, `add_date`),
            KEY `owner_request_user` (`id_user`),
            CONSTRAINT `owner_request_user_fkey` FOREIGN KEY (`id_user`) REFERENCES `pm_user` (`id`) ON DELETE CASCADE
        ) ENGINE=INNODB DEFAULT CHARSET=utf8mb4"
    );
};
