<?php

/**
 * Alerts of the platform calendars, by e-mail to the hotel: a double booking
 * found by a sync, and a calendar no longer read for hours. alert_sent_at
 * tells that the hotel knows a calendar fails; it is cleared once the
 * calendar is read again, so each failure is told once. Languages other than
 * French use the English text; an existing template is left untouched.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_room_calendar', ':column' => 'alert_sent_at']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_room_calendar ADD COLUMN `alert_sent_at` int NULL AFTER `fail_count`');
    }

    $templates = [
        'MR_CALENDAR_CONFLICT' => [
            'en' => ['Double booking to check at {hotel}: {room}',
                '<p>A stay imported from {platform} shares a room with another booking at <strong>{hotel}</strong>.</p>'
                . '<p><strong>{room}</strong><br>{dates}<br>Bookings: {bookings}</p>'
                . '<p>Contact the guest of one of them to offer another room or other dates, or cancel on the platform. The planning shows the conflict in red: {link}</p>'],
            'fr' => ['Double réservation à vérifier à {hotel} : {room}',
                '<p>Un séjour importé de {platform} partage une chambre avec une autre réservation à <strong>{hotel}</strong>.</p>'
                . '<p><strong>{room}</strong><br>{dates}<br>Réservations : {bookings}</p>'
                . '<p>Contactez le client de l’une d’elles pour lui proposer une autre chambre ou d’autres dates, ou annulez sur la plateforme. Le planning montre le conflit en rouge : {link}</p>']
        ],
        'MR_CALENDAR_FAILING' => [
            'en' => ['The {platform} calendar of {room} is no longer read',
                '<p>The {platform} calendar of <strong>{room}</strong> at {hotel} has not been read since {since}. Its new bookings no longer close the room on your site, so a double booking becomes possible.</p>'
                . '<p>Open the calendars of the hotel to see why and fix it: {link}</p>'],
            'fr' => ['Le calendrier {platform} de {room} n’est plus lu',
                '<p>Le calendrier {platform} de <strong>{room}</strong> à {hotel} n’a pas été lu depuis {since}. Ses nouvelles réservations ne ferment plus la chambre sur votre site : une double réservation devient possible.</p>'
                . '<p>Ouvrez les calendriers de l’hôtel pour en voir la cause et la corriger : {link}</p>']
        ]
    ];

    $found = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    foreach ($templates as $name => $versions) {
        $found->execute([':name' => $name]);
        if ($found->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
        foreach ($languages as $language) {
            [$subject, $content] = $versions[strtolower(substr((string) $language['tag'], 0, 2))] ?? $versions['en'];
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':subject' => $subject, ':content' => $content]);
        }
    }
};
