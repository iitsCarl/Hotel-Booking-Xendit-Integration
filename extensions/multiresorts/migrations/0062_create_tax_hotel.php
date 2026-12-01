<?php

/**
 * Taxes of the site replaced by a hotel: its value, its minimum age for a tax
 * per guest (empty to follow the site), or the tax declared not applicable.
 */
return static function (\PDO $db): void {
    $db->exec(
        'CREATE TABLE IF NOT EXISTS pm_tax_hotel (
            `id_tax` int NOT NULL,
            `id_hotel` int NOT NULL,
            `value` decimal(10,2) DEFAULT NULL,
            `min_age` int DEFAULT NULL,
            `disabled` tinyint(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (`id_tax`, `id_hotel`),
            KEY `tax_hotel_hotel` (`id_hotel`)
        ) ENGINE=INNODB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
};
