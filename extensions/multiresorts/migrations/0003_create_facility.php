<?php

return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_facility(
    `id` int NOT NULL AUTO_INCREMENT,
    `lang` int NOT NULL,
    `name` varchar(250),
    `icon` varchar(50),
    `checked` int DEFAULT 1,
    `rank` int DEFAULT 0,
    PRIMARY KEY (`id`, `lang`),
    CONSTRAINT `facility_lang_fkey` FOREIGN KEY (`lang`) REFERENCES `pm_lang` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
