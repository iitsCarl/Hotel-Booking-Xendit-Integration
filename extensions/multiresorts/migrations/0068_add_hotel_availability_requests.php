<?php

/**
 * Requests when a hotel is full, set per hotel: empty, the hotel follows the
 * setting of the site (tab Booking); "1" or "0" replaces it.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_hotel', ':column' => 'availability_requests']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_hotel ADD COLUMN `availability_requests` varchar(1) NULL AFTER `booking_mode`');
    }
};
