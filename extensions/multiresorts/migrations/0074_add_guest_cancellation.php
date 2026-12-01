<?php

/**
 * Online cancellation by the guest: the setting of each hotel
 * (pm_hotel.online_cancellation, empty to follow the site), who cancelled a
 * booking (pm_booking.cancelled_by), the front texts and the e-mails to the
 * guest and to the hotel. Languages other than French use the English text;
 * existing texts and templates are left untouched.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    foreach ([['pm_hotel', 'online_cancellation', 'varchar(1) NULL AFTER `availability_requests`'], ['pm_booking', 'cancelled_by', 'varchar(10) NULL AFTER `cancel_date`']] as [$table, $column, $definition]) {
        $exists->execute([':table' => $table, ':column' => $column]);
        if ($exists->fetchColumn() === false) {
            $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN `' . $column . '` ' . $definition);
        }
    }

    $texts = [
        'MR_CANCELLATION' => ['en' => 'Cancellation', 'fr' => 'Annulation'],
        'MR_CANCEL_FREE_UNTIL' => ['en' => 'Free cancellation until %s included.', 'fr' => 'Annulation gratuite jusqu’au %s inclus.'],
        'MR_CANCEL_FREE_NOW' => ['en' => 'You can cancel this booking free of charge.', 'fr' => 'Vous pouvez annuler cette réservation sans frais.'],
        'MR_CANCEL_REFUND_NOTE' => [
            'en' => 'The %s paid are refunded: at once for a payment made online, by the hotel otherwise.',
            'fr' => 'Les %s payés sont remboursés : tout de suite pour un paiement en ligne, par l’hôtel sinon.'
        ],
        'MR_CANCEL_BUTTON' => ['en' => 'Cancel my booking', 'fr' => 'Annuler ma réservation'],
        'MR_CANCEL_CONFIRM' => ['en' => 'I cancel the booking %s. This cannot be undone.', 'fr' => 'J’annule la réservation %s. C’est définitif.'],
        'MR_CANCEL_SUBMIT' => ['en' => 'Confirm the cancellation', 'fr' => 'Confirmer l’annulation'],
        'MR_CANCEL_DONE' => [
            'en' => 'Your booking is cancelled. A confirmation has been sent to you by e-mail.',
            'fr' => 'Votre réservation est annulée. Une confirmation vous a été envoyée par e-mail.'
        ],
        'MR_CANCEL_CONFIRM_REQUIRED' => ['en' => 'Tick the box to confirm the cancellation.', 'fr' => 'Cochez la case pour confirmer l’annulation.'],
        'MR_CANCEL_IMPOSSIBLE' => [
            'en' => 'This booking can no longer be cancelled online. Contact the hotel.',
            'fr' => 'Cette réservation ne peut plus être annulée en ligne. Contactez l’hôtel.'
        ],
        'MR_CANCEL_NON_REFUNDABLE' => [
            'en' => 'This booking is non-refundable. For any question, contact the hotel.',
            'fr' => 'Cette réservation n’est pas remboursable. Pour toute question, contactez l’hôtel.'
        ],
        'MR_CANCEL_LATE' => [
            'en' => 'The free cancellation ended on %s. To cancel now, contact the hotel: the terms of your offer apply.',
            'fr' => 'L’annulation gratuite a pris fin le %s. Pour annuler maintenant, contactez l’hôtel : les conditions de votre offre s’appliquent.'
        ],
        'MR_CANCEL_ASK_HOTEL' => [
            'en' => 'To cancel this booking, contact the hotel: the terms of your offer apply.',
            'fr' => 'Pour annuler cette réservation, contactez l’hôtel : les conditions de votre offre s’appliquent.'
        ],
        'MR_FREE_CANCELLATION_ARRIVAL' => ['en' => 'Free cancellation until the day of arrival', 'fr' => 'Annulation gratuite jusqu’au jour de l’arrivée'],
        'MR_REFUND_ONLINE' => [
            'en' => '%1$s is refunded to you by %2$s: allow a few days for it to reach your account.',
            'fr' => '%1$s vous est remboursé par %2$s : comptez quelques jours pour le voir sur votre compte.'
        ],
        'MR_REFUND_BY_HOTEL' => ['en' => 'The hotel refunds you the %s you paid.', 'fr' => 'L’hôtel vous rembourse les %s que vous avez payés.'],
        'MR_REFUND_NOTHING' => ['en' => 'Nothing had been paid for this booking.', 'fr' => 'Rien n’avait été payé pour cette réservation.'],
        'MR_HOTEL_REFUND_ONLINE' => ['en' => '%1$s refunded online to the guest (%2$s).', 'fr' => '%1$s remboursé en ligne au client (%2$s).'],
        'MR_HOTEL_REFUND_TODO' => ['en' => 'To refund to the guest yourself: %1$s (%2$s).', 'fr' => 'À rembourser vous-même au client : %1$s (%2$s).'],
        'MR_HOTEL_REFUND_FAILED' => [
            'en' => 'The online refund of %1$s (%2$s) did not succeed: refund the guest from your account with the provider.',
            'fr' => 'Le remboursement en ligne de %1$s (%2$s) n’a pas abouti : remboursez le client depuis votre compte chez le prestataire.'
        ],
        'MR_HOTEL_REFUND_NOTHING' => ['en' => 'Nothing had been paid.', 'fr' => 'Rien n’avait été payé.']
    ];
    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    $found = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $found->execute([':name' => $name]);
        if ($found->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }

    $stayEn = '<h3>Your stay</h3><p>Reference: <strong>{reference}</strong><br>Arrival: {arrival}<br>Departure: {departure}<br>{nights} night(s) · {guests}</p>{rooms}';
    $stayFr = '<h3>Votre séjour</h3><p>Référence : <strong>{reference}</strong><br>Arrivée : {arrival}<br>Départ : {departure}<br>{nights} nuit(s) · {guests}</p>{rooms}';
    $templates = [
        'MR_BOOKING_CANCELLED_GUEST' => [
            'en' => ['Your booking {reference} at {hotel} is cancelled',
                '<p>Hello {firstname},</p><p>As you asked, your booking <strong>{reference}</strong> at <strong>{hotel}</strong> for {dates} is cancelled, free of charge.</p>{refund}'
                . $stayEn . '<p>We hope to welcome you another time.</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>'],
            'fr' => ['Votre réservation {reference} à {hotel} est annulée',
                '<p>Bonjour {firstname},</p><p>Comme vous l’avez demandé, votre réservation <strong>{reference}</strong> à <strong>{hotel}</strong> pour {dates} est annulée, sans frais.</p>{refund}'
                . $stayFr . '<p>Au plaisir de vous accueillir une autre fois.</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>']
        ],
        'MR_BOOKING_CANCELLED_HOTEL' => [
            'en' => ['Booking {reference} cancelled by the guest',
                '<p>{firstname} {lastname} ({email}) has cancelled online the booking <strong>{reference}</strong> for {dates}, within its free cancellation. Its rooms are for sale again.</p>{refund}'
                . $stayEn . '<p>See the booking: {admin_link}</p>'],
            'fr' => ['Réservation {reference} annulée par le client',
                '<p>{firstname} {lastname} ({email}) a annulé en ligne la réservation <strong>{reference}</strong> pour {dates}, pendant son annulation gratuite. Ses chambres sont de nouveau en vente.</p>{refund}'
                . $stayFr . '<p>Voir la réservation : {admin_link}</p>']
        ]
    ];
    $foundMail = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $insertMail = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    foreach ($templates as $name => $versions) {
        $foundMail->execute([':name' => $name]);
        if ($foundMail->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
        foreach ($languages as $language) {
            [$subject, $content] = $versions[strtolower(substr((string) $language['tag'], 0, 2))] ?? $versions['en'];
            $insertMail->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':subject' => $subject, ':content' => $content]);
        }
    }
};
