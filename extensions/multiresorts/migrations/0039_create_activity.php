<?php

/**
 * Activities offered to the guests (module hotel_activity, with photos; the
 * core keeps pm_activity for its activity log) and their sessions (module
 * hotel_activity_session): from a day to another (midnight UTC),
 * on some weekdays, at some times, each replacing the prices and capacity
 * of the activity when given. The activities of a booking are copied into
 * pm_booking_activity with their session and price.
 */
return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_hotel_activity(
    `id` int NOT NULL AUTO_INCREMENT,
    `lang` int NOT NULL,
    `title` varchar(250),
    `subtitle` varchar(250),
    `alias` varchar(100),
    `descr` text,
    `text` longtext,
    `hotels` varchar(250),
    `duration` int,
    `duration_unit` varchar(10) NOT NULL DEFAULT 'hours',
    `max_people` int NOT NULL DEFAULT 10,
    `price` decimal(10,2) NOT NULL DEFAULT 0,
    `price_child` decimal(10,2),
    `vat_rate` decimal(5,2),
    `meeting_point` varchar(250),
    `lat` double,
    `lng` double,
    `checked` int DEFAULT 0,
    `rank` int DEFAULT 0,
    PRIMARY KEY (`id`, `lang`),
    CONSTRAINT `hotel_activity_lang_fkey` FOREIGN KEY (`lang`) REFERENCES `pm_lang` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_hotel_activity_file(
    `id` int NOT NULL AUTO_INCREMENT,
    `lang` int NOT NULL,
    `id_item` int NOT NULL,
    `home` int DEFAULT 0,
    `checked` int DEFAULT 1,
    `rank` int DEFAULT 0,
    `file` varchar(250),
    `label` varchar(250),
    `type` varchar(20),
    PRIMARY KEY (`id`, `lang`),
    CONSTRAINT `hotel_activity_file_fkey` FOREIGN KEY (`id_item`, `lang`) REFERENCES `pm_hotel_activity` (`id`, `lang`) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT `hotel_activity_file_lang_fkey` FOREIGN KEY (`lang`) REFERENCES `pm_lang` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_hotel_activity_session(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_activity` int NOT NULL,
    `start_date` int NOT NULL,
    `end_date` int NOT NULL,
    `days` varchar(20),
    `times` varchar(250),
    `price` decimal(10,2),
    `price_child` decimal(10,2),
    `max_people` int,
    `checked` int DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `hotel_activity_session_activity` (`id_activity`)
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_booking_activity(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_booking` int NOT NULL,
    `id_activity` int NOT NULL,
    `title` varchar(250),
    `date` int NOT NULL,
    `time` varchar(5),
    `adults` int NOT NULL DEFAULT 0,
    `children` int NOT NULL DEFAULT 0,
    `amount` decimal(10,2) NOT NULL DEFAULT 0,
    `vat_amount` decimal(10,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `booking_activity_booking` (`id_booking`),
    KEY `booking_activity_session` (`id_activity`, `date`),
    CONSTRAINT `booking_activity_booking_fkey` FOREIGN KEY (`id_booking`) REFERENCES `pm_booking` (`id`) ON DELETE CASCADE
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_booking', ':column' => 'activities_amount']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_booking ADD COLUMN `activities_amount` decimal(10,2) NOT NULL DEFAULT 0 AFTER `extras_amount`');
    }

    $texts = [
        'MR_ACTIVITIES_DURING_STAY' => ['en' => 'Activities during your stay', 'fr' => 'Activités pendant votre séjour'],
        'MR_ACTIVITIES_NOTE' => ['en' => 'Book your places now: they are paid with your stay.', 'fr' => 'Réservez vos places dès maintenant : elles se règlent avec votre séjour.'],
        'MR_ACTIVITY_ADD' => ['en' => 'Add', 'fr' => 'Ajouter'],
        'MR_ACTIVITY_DAY' => ['en' => 'Day', 'fr' => 'Jour'],
        'MR_ACTIVITY_TIME' => ['en' => 'Time', 'fr' => 'Heure'],
        'MR_ACTIVITY_PLACES_LEFT' => ['en' => '%d places left', 'fr' => '%d places restantes'],
        'MR_ACTIVITY_PRICES' => ['en' => '%1$s per adult, %2$s per child', 'fr' => '%1$s par adulte, %2$s par enfant'],
        'MR_ACTIVITY_PRICE' => ['en' => '%s per person', 'fr' => '%s par personne'],
        'MR_DURATION_MINUTES' => ['en' => '%d min', 'fr' => '%d min'],
        'MR_DURATION_HOURS' => ['en' => '%s h', 'fr' => '%s h'],
        'MR_DURATION_DAYS' => ['en' => '%d day(s)', 'fr' => '%d jour(s)'],
        'MR_ACTIVITY_REMOVE' => ['en' => 'Remove', 'fr' => 'Retirer'],
        'MR_ACTIVITY_ON' => ['en' => '%1$s at %2$s', 'fr' => '%1$s à %2$s'],
        'MR_ERROR_ACTIVITY_GONE' => ['en' => 'This session is no longer offered.', 'fr' => 'Cette session n’est plus proposée.'],
        'MR_ERROR_ACTIVITY_FULL' => ['en' => 'Not enough places left for this session.', 'fr' => 'Plus assez de places pour cette session.'],
        'MR_ERROR_ACTIVITY_CHOICE' => ['en' => 'Choose a session and at least one participant.', 'fr' => 'Choisissez une session et au moins un participant.']
    ];
    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    $textExists = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $textExists->execute([':name' => $name]);
        if ($textExists->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }
};
