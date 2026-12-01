<?php

/**
 * How a hotel takes its bookings: confirmed at once (instant) or on request,
 * confirmed later from the administration.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_hotel', ':column' => 'booking_mode']);
    if ($exists->fetchColumn() === false) {
        $db->exec("ALTER TABLE pm_hotel ADD COLUMN `booking_mode` varchar(10) NOT NULL DEFAULT 'instant'");
    }
};
