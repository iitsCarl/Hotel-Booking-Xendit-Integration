<?php

/**
 * Calendars shared with the platforms (Airbnb, Booking.com, Vrbo…): one per
 * room (unit of a room type) and platform listing, like the listings
 * themselves. url is the feed of the platform to import (empty for an export
 * only), token the private key of the feed of the room given to the platform.
 * import_blocks also imports the nights a platform blocks without a
 * reservation (Airbnb "Not available": preparation time, availability
 * window…), left out by default.
 *
 * pm_ical_event keeps each event as the platform gives it (dates at midnight
 * UTC, the end being the departure day) with the booking holding its nights;
 * state tells the events that hold no nights: ignored by the hotel, our own
 * booking sent back (echo), a block not imported, gone from the feed.
 * pm_room_calendar_log keeps the latest syncs that changed something or
 * failed, for the hotel and the support.
 */
return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_room_calendar(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_hotel` int NOT NULL,
    `id_room` int NOT NULL,
    `unit` int NOT NULL DEFAULT 1,
    `title` varchar(100),
    `platform` varchar(20) NOT NULL DEFAULT 'other',
    `url` varchar(1000),
    `token` char(32) NOT NULL,
    `import_blocks` tinyint NOT NULL DEFAULT 0,
    `checked` tinyint NOT NULL DEFAULT 1,
    `next_sync_at` int,
    `last_sync_at` int,
    `last_success_at` int,
    `last_status` varchar(20),
    `last_error` varchar(255),
    `fail_count` int NOT NULL DEFAULT 0,
    `empty_count` int NOT NULL DEFAULT 0,
    `etag` varchar(255),
    `last_modified` varchar(100),
    `exported_at` int,
    `add_date` int,
    `edit_date` int,
    PRIMARY KEY (`id`),
    UNIQUE KEY `room_calendar_token` (`token`),
    KEY `room_calendar_hotel` (`id_hotel`),
    KEY `room_calendar_room` (`id_room`, `unit`),
    KEY `room_calendar_due` (`checked`, `next_sync_at`)
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_ical_event(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_calendar` int NOT NULL,
    `uid` varchar(190) NOT NULL,
    `start_date` int NOT NULL,
    `end_date` int NOT NULL,
    `summary` varchar(255),
    `description` text,
    `link` varchar(500),
    `kind` varchar(10) NOT NULL DEFAULT 'stay',
    `state` varchar(10) NOT NULL DEFAULT 'active',
    `id_booking` int,
    `first_seen` int NOT NULL,
    `last_seen` int NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ical_event_uid` (`id_calendar`, `uid`),
    KEY `ical_event_booking` (`id_booking`),
    CONSTRAINT `ical_event_calendar_fkey` FOREIGN KEY (`id_calendar`) REFERENCES `pm_room_calendar` (`id`) ON DELETE CASCADE,
    CONSTRAINT `ical_event_booking_fkey` FOREIGN KEY (`id_booking`) REFERENCES `pm_booking` (`id`) ON DELETE SET NULL
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_room_calendar_log(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_calendar` int NOT NULL,
    `run_at` int NOT NULL,
    `status` varchar(20) NOT NULL,
    `events` int NOT NULL DEFAULT 0,
    `created` int NOT NULL DEFAULT 0,
    `updated` int NOT NULL DEFAULT 0,
    `cancelled` int NOT NULL DEFAULT 0,
    `conflicts` int NOT NULL DEFAULT 0,
    `message` varchar(255),
    PRIMARY KEY (`id`),
    KEY `room_calendar_log_calendar` (`id_calendar`, `run_at`),
    CONSTRAINT `room_calendar_log_calendar_fkey` FOREIGN KEY (`id_calendar`) REFERENCES `pm_room_calendar` (`id`) ON DELETE CASCADE
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);
};
