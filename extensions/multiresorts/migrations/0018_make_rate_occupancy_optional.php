<?php

/**
 * Occupancy pricing of a rate period becomes optional (null inherits from the
 * room and the hotel), and its child prices are stored with the period.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pm_rate' AND COLUMN_NAME = 'child_prices'");
    $exists->execute();
    $db->exec(
        'ALTER TABLE pm_rate'
        . ' MODIFY `people` int NULL DEFAULT NULL,'
        . ' MODIFY `price_extra_adult` decimal(10,2) NULL DEFAULT NULL,'
        . ' MODIFY `price_extra_child` decimal(10,2) NULL DEFAULT NULL'
        . ($exists->fetchColumn() === false ? ', ADD COLUMN `child_prices` text NULL' : '')
    );
};
