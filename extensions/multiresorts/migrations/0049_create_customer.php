<?php

/**
 * Details kept by the customer area of a signed-in user (the names and the
 * company stay in pm_user), which fill in their next bookings; removed with
 * the account. The bookings of a user are also found by their id_user.
 */
return static function (\PDO $db): void {
    $db->exec(
        "CREATE TABLE IF NOT EXISTS pm_customer (
            `id_user` int NOT NULL,
            `phone` varchar(50) NOT NULL DEFAULT '',
            `address` varchar(250) NOT NULL DEFAULT '',
            `postcode` varchar(20) NOT NULL DEFAULT '',
            `city` varchar(100) NOT NULL DEFAULT '',
            `country` varchar(100) NOT NULL DEFAULT '',
            `edit_date` int,
            PRIMARY KEY (`id_user`),
            CONSTRAINT `customer_user_fkey` FOREIGN KEY (`id_user`) REFERENCES `pm_user` (`id`) ON DELETE CASCADE
        ) ENGINE=INNODB DEFAULT CHARSET=utf8mb4"
    );

    $index = $db->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index LIMIT 1');
    $index->execute([':table' => 'pm_booking', ':index' => 'booking_user']);
    if ($index->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_booking ADD KEY `booking_user` (`id_user`)');
    }
};
