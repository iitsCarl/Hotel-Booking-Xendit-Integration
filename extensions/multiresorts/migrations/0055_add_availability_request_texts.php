<?php

/**
 * Front texts of a stay that cannot be booked (the nearest dates, the other
 * hotels, the request to the hotel) and of the calendar of the dates, and the
 * e-mails of a request: to the hotel, and to the guest who sent it. Languages
 * other than French use the English text; existing ones are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_FULL_TITLE' => ['en' => 'No room is available for these dates', 'fr' => 'Aucune chambre n’est disponible à ces dates'],
        'MR_FULL_NEAR' => ['en' => 'Available near your dates, for %s:', 'fr' => 'Disponible près de vos dates, pour %s :'],
        'MR_FULL_OTHER_HOTELS' => ['en' => 'See the other hotels available on these dates', 'fr' => 'Voir les autres hôtels disponibles à ces dates'],
        'MR_FULL_REQUEST_TITLE' => ['en' => 'Ask the hotel', 'fr' => 'Demander à l’hôtel'],
        'MR_FULL_REQUEST_INTRO' => [
            'en' => 'Your dates are set? Send your request: the hotel answers you by e-mail if a room frees up or can be arranged. Nothing is booked or paid now.',
            'fr' => 'Vos dates ne peuvent pas changer ? Envoyez votre demande : l’hôtel vous répond par e-mail si une chambre se libère ou peut être arrangée. Rien n’est réservé ni payé maintenant.'
        ],
        'MR_FULL_REQUEST_SEND' => ['en' => 'Send my request', 'fr' => 'Envoyer ma demande'],
        'MR_FULL_REQUEST_SENT' => [
            'en' => 'Your request has been sent to the hotel. It will answer you by e-mail at %s.',
            'fr' => 'Votre demande a été transmise à l’hôtel. Il vous répondra par e-mail à %s.'
        ],
        'MR_FULL_REQUEST_CONSENT' => [
            'en' => 'I agree that the hotel uses my details to answer this request.',
            'fr' => 'J’accepte que l’hôtel utilise mes coordonnées pour répondre à cette demande.'
        ],
        'MR_ERROR_REQUEST' => ['en' => 'Your request could not be sent. Please try again.', 'fr' => 'Votre demande n’a pas pu être envoyée. Merci de réessayer.'],
        'MR_SEE_NEAR_DATES' => ['en' => 'See nearby dates', 'fr' => 'Voir les dates proches'],
        'MR_CALENDAR_FULL' => ['en' => 'Full', 'fr' => 'Complet'],
        'MR_CALENDAR_CLOSED' => ['en' => 'Not for sale', 'fr' => 'Non disponible'],
        'MR_CALENDAR_LEGEND' => ['en' => 'The marked nights cannot be booked; you can still leave on that day.', 'fr' => 'Les nuits marquées ne peuvent pas être réservées ; on peut toutefois partir ce jour-là.']
    ];
    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    $exists = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $exists->execute([':name' => $name]);
        if ($exists->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }

    $stay = [
        'en' => '<p>Hotel: <strong>{hotel}</strong><br>Arrival: {arrival}<br>Departure: {departure}<br>{nights} night(s) · {guests}</p>',
        'fr' => '<p>Hôtel : <strong>{hotel}</strong><br>Arrivée : {arrival}<br>Départ : {departure}<br>{nights} nuit(s) · {guests}</p>'
    ];
    $templates = [
        'MR_AVAILABILITY_REQUEST' => [
            'en' => ['Request for {arrival} – {departure}: {name}',
                '<p>A guest asks for a stay the site cannot sell (full, or not for sale yet).</p>' . $stay['en']
                . '<p>Guest: {name}<br>E-mail: {email}<br>Phone: {phone}</p><p>{message}</p>'
                . '<p>Answer the guest, or turn the request into a booking: {admin_url}</p>'],
            'fr' => ['Demande pour le {arrival} – {departure} : {name}',
                '<p>Un client demande un séjour que le site ne peut pas vendre (complet, ou pas encore en vente).</p>' . $stay['fr']
                . '<p>Client : {name}<br>E-mail : {email}<br>Téléphone : {phone}</p><p>{message}</p>'
                . '<p>Répondez au client, ou transformez la demande en réservation : {admin_url}</p>']
        ],
        'MR_AVAILABILITY_REQUEST_GUEST' => [
            'en' => ['Your request to {hotel}',
                '<p>Hello {firstname},</p><p>Your request has been sent to <strong>{hotel}</strong>. The hotel will answer you by e-mail if a room frees up or can be arranged. Nothing is booked or paid for now.</p>'
                . $stay['en'] . '<p>{message}</p><p>{hotel}<br>{hotel_phone} {hotel_email}</p>'],
            'fr' => ['Votre demande à {hotel}',
                '<p>Bonjour {firstname},</p><p>Votre demande a été transmise à <strong>{hotel}</strong>. L’hôtel vous répondra par e-mail si une chambre se libère ou peut être arrangée. Rien n’est réservé ni payé pour l’instant.</p>'
                . $stay['fr'] . '<p>{message}</p><p>{hotel}<br>{hotel_phone} {hotel_email}</p>']
        ]
    ];
    $found = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $insertMail = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    foreach ($templates as $name => $versions) {
        $found->execute([':name' => $name]);
        if ($found->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
        foreach ($languages as $language) {
            [$subject, $content] = $versions[strtolower(substr((string) $language['tag'], 0, 2))] ?? $versions['en'];
            $insertMail->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':subject' => $subject, ':content' => $content]);
        }
    }
};
