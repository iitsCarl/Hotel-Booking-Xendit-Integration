<?php

/**
 * Bookings imported from the calendar of a platform (id_calendar): their
 * dates and room follow the platform feed, the hotel only adds the guest
 * details and its notes. When the calendar is removed, its bookings are
 * detached (id_calendar NULL) and become bookings of the hotel.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_booking', ':column' => 'id_calendar']);
    if ($exists->fetchColumn() !== false) {
        return;
    }
    $db->exec(
        'ALTER TABLE pm_booking ADD COLUMN `id_calendar` int NULL AFTER `source`, ADD KEY `booking_calendar` (`id_calendar`),'
        . ' ADD CONSTRAINT `booking_calendar_fkey` FOREIGN KEY (`id_calendar`) REFERENCES `pm_room_calendar` (`id`) ON DELETE SET NULL'
    );
};
