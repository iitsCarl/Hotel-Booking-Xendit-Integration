<?php

return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_rate_child(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_rate` int NOT NULL,
    `min_age` int NOT NULL DEFAULT 0,
    `max_age` int NOT NULL DEFAULT 17,
    `price` decimal(10,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    CONSTRAINT `rate_child_rate_fkey` FOREIGN KEY (`id_rate`) REFERENCES `pm_rate` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
