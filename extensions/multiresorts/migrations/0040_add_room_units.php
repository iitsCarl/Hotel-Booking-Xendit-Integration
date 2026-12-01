<?php

/**
 * Rooms one by one: the numbers of the rooms of a room type (unit_names,
 * "101, 102…"), and the room given to each room of a booking (unit, from 1
 * to the stock of the room type). The bookings holding their rooms get the
 * first room free over their stay, in the order they were made.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_room', ':column' => 'unit_names']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_room ADD COLUMN `unit_names` varchar(1000) NULL AFTER `stock`');
    }
    $exists->execute([':table' => 'pm_booking_room', ':column' => 'unit']);
    if ($exists->fetchColumn() !== false) {
        return;
    }
    $db->exec('ALTER TABLE pm_booking_room ADD COLUMN `unit` int NULL AFTER `id_room`, ADD KEY `booking_room_unit` (`id_room`, `unit`)');

    $stock = [];
    foreach ($db->query('SELECT id, MAX(stock) AS stock FROM pm_room GROUP BY id')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
        $stock[(int) $row['id']] = (int) $row['stock'];
    }
    $rows = $db->query(
        "SELECT r.id, r.id_room, b.arrival, b.departure FROM pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking"
        . " WHERE b.status IN ('pending', 'awaiting_payment', 'confirmed') ORDER BY b.add_date, b.id, r.id"
    )->fetchAll(\PDO::FETCH_ASSOC);
    $placed = [];
    $update = $db->prepare('UPDATE pm_booking_room SET unit = :unit WHERE id = :id');
    foreach ($rows as $row) {
        $room = (int) $row['id_room'];
        for ($unit = 1; $unit <= ($stock[$room] ?? 0); $unit++) {
            $free = true;
            foreach ($placed[$room][$unit] ?? [] as [$arrival, $departure]) {
                if ($arrival < (int) $row['departure'] && $departure > (int) $row['arrival']) {
                    $free = false;
                    break;
                }
            }
            if ($free) {
                $placed[$room][$unit][] = [(int) $row['arrival'], (int) $row['departure']];
                $update->execute([':unit' => $unit, ':id' => (int) $row['id']]);
                break;
            }
        }
    }
};
