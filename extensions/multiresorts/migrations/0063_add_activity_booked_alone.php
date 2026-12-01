<?php

/**
 * Activities booked alone, without a stay (a spa day, a tour for passers-by):
 * the column stay_only of the activities keeps one for the guests of a stay,
 * the texts of the booking form of an activity page, and the e-mails of a
 * booking without rooms, which tell its activities instead of a stay. The
 * mailer falls back on the e-mails of a stay when these are missing.
 * Existing texts and templates are left untouched; other languages use the
 * English text.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_hotel_activity', ':column' => 'stay_only']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_hotel_activity ADD COLUMN `stay_only` varchar(1) NULL AFTER `hotels`');
    }

    $languages = $db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(\PDO::FETCH_ASSOC);
    if ($languages === []) {
        return;
    }

    $texts = [
        'MR_BOOK_ACTIVITY' => ['en' => 'Book this activity', 'fr' => 'Réserver cette activité'],
        'MR_ACTIVITY_SESSION' => ['en' => 'Session', 'fr' => 'Session'],
        'MR_ACTIVITY_HOTEL' => ['en' => 'Booked with', 'fr' => 'Réservée auprès de'],
        'MR_ACTIVITY_SESSION_LEFT' => ['en' => '%1$s · %2$d places left', 'fr' => '%1$s · %2$d places restantes'],
        'MR_ACTIVITY_ALONE_NOTE' => [
            'en' => 'Book it alone here, or with a stay: choose your rooms, then add it at the options step.',
            'fr' => 'Réservez-la seule ici, ou avec un séjour : choisissez vos chambres, puis ajoutez-la à l’étape des options.'
        ],
        'MR_ACTIVITY_REPLACES_ROOMS' => [
            'en' => 'Out of the stay you have chosen, this activity replaces its rooms in your basket.',
            'fr' => 'En dehors du séjour que vous avez choisi, cette activité remplace ses chambres dans votre panier.'
        ],
        'MR_ACTIVITY_JOINS_STAY' => [
            'en' => 'During the stay you have chosen at this hotel, the activity is added to it.',
            'fr' => 'Pendant le séjour que vous avez choisi dans cet hôtel, l’activité s’y ajoute.'
        ],
        'MR_STEP_ACTIVITY' => ['en' => 'Activity', 'fr' => 'Activité'],
        'MR_ACTIVITY_DATE' => ['en' => 'Date', 'fr' => 'Date'],
        'MR_ACTIVITY_DATES' => ['en' => 'Dates', 'fr' => 'Dates'],
        'MR_YOUR_ACTIVITIES' => ['en' => 'Your activities', 'fr' => 'Vos activités'],
        'MR_ACTIVITIES_ALONE_NOTE' => [
            'en' => 'Add another activity of the hotel on the same day.',
            'fr' => 'Ajoutez une autre activité de l’hôtel le même jour.'
        ],
        'MR_BOOKING_IS_AWAITING_PLACES' => [
            'en' => 'Your places are held: pay the prepayment to confirm your booking.',
            'fr' => 'Vos places vous sont réservées : réglez l’acompte pour confirmer votre réservation.'
        ],
        'MR_BOOKING_IS_AWAITING_PLACES_UNTIL' => [
            'en' => 'Your places are held until %s: pay the prepayment to confirm your booking.',
            'fr' => 'Vos places vous sont réservées jusqu’au %s : réglez l’acompte pour confirmer votre réservation.'
        ],
        'MR_REMOVE_UNAVAILABLE_ACTIVITY' => [
            'en' => 'Remove the sessions that are no longer available to go on.',
            'fr' => 'Retirez les sessions qui ne sont plus disponibles pour continuer.'
        ],
        'MR_PAID_IN_FULL_ACTIVITY' => ['en' => 'Fully paid', 'fr' => 'Entièrement réglé'],
        'MR_N_ACTIVITY' => ['en' => '%d activity', 'fr' => '%d activité'],
        'MR_N_ACTIVITIES' => ['en' => '%d activities', 'fr' => '%d activités'],
        'MR_CART_REMINDER_GONE_ACTIVITY' => ['en' => 'These sessions are no longer available.', 'fr' => 'Ces sessions ne sont plus disponibles.'],
        'MR_ERROR_ACTIVITY_HOTEL' => ['en' => 'Choose the hotel to book the activity with.', 'fr' => 'Choisissez l’hôtel auprès duquel réserver l’activité.'],
        'MR_ACTIVITY' => ['en' => 'Activity', 'fr' => 'Activité']
    ];
    $found = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insertText = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $found->execute([':name' => $name]);
        if ($found->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insertText->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }

    // E-mails of a booking without rooms: its activities, their dates and participants.
    $blockEn = '<h3>Your activities</h3>'
        . '<p>Reference: <strong>{reference}</strong><br>Date: {dates}<br>{guests}</p>'
        . '{rooms}<p>{taxes}<strong>Total: {total}</strong><br>{payment}</p>';
    $blockFr = '<h3>Vos activités</h3>'
        . '<p>Référence : <strong>{reference}</strong><br>Date : {dates}<br>{guests}</p>'
        . '{rooms}<p>{taxes}<strong>Total : {total}</strong><br>{payment}</p>';
    $signatureEn = '<p>See your booking at any time: {link}</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>';
    $signatureFr = '<p>Retrouvez votre réservation à tout moment : {link}</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>';
    $templates = [
        'MR_BOOKING_CONFIRMED_ACTIVITY' => [
            'en' => ['Your booking {reference} at {hotel} is confirmed',
                '<p>Hello {firstname},</p><p>Your booking at <strong>{hotel}</strong> is confirmed. We look forward to seeing you.</p>' . $blockEn . $signatureEn],
            'fr' => ['Votre réservation {reference} à {hotel} est confirmée',
                '<p>Bonjour {firstname},</p><p>Votre réservation à <strong>{hotel}</strong> est confirmée. Nous avons hâte de vous accueillir.</p>' . $blockFr . $signatureFr]
        ],
        'MR_BOOKING_REQUESTED_ACTIVITY' => [
            'en' => ['We have received your booking request {reference}',
                '<p>Hello {firstname},</p><p>Thank you for your request at <strong>{hotel}</strong>. The hotel will confirm your places by e-mail shortly; nothing is charged meanwhile.</p>' . $blockEn . $signatureEn],
            'fr' => ['Nous avons bien reçu votre demande de réservation {reference}',
                '<p>Bonjour {firstname},</p><p>Merci pour votre demande à <strong>{hotel}</strong>. L’hôtel vous confirmera vos places par e-mail très prochainement ; rien n’est débité en attendant.</p>' . $blockFr . $signatureFr]
        ],
        'MR_BOOKING_AWAITING_PAYMENT_ACTIVITY' => [
            'en' => ['Your booking {reference} at {hotel}: prepayment awaited',
                '<p>Hello {firstname},</p><p>Your places at <strong>{hotel}</strong> are held for you. To confirm your booking, please pay the prepayment of <strong>{due_now}</strong>.</p>{payment_instructions}' . $blockEn . $signatureEn],
            'fr' => ['Votre réservation {reference} à {hotel} : acompte en attente',
                '<p>Bonjour {firstname},</p><p>Vos places à <strong>{hotel}</strong> vous sont réservées. Pour confirmer votre réservation, merci de régler l’acompte de <strong>{due_now}</strong>.</p>{payment_instructions}' . $blockFr . $signatureFr]
        ],
        'MR_BOOKING_PAYMENT_REMINDER_ACTIVITY' => [
            'en' => ['Reminder: your booking {reference} at {hotel} waits for its payment',
                '<p>Hello {firstname},</p><p>Your places at <strong>{hotel}</strong> are still held for you until <strong>{deadline}</strong>. To confirm your booking, please pay <strong>{due_now}</strong>.</p>'
                . '{payment_instructions}<p>Past this time, the booking is cancelled and its places released. If you have just paid, please disregard this message.</p>' . $blockEn . $signatureEn],
            'fr' => ['Rappel : votre réservation {reference} à {hotel} attend son paiement',
                '<p>Bonjour {firstname},</p><p>Vos places à <strong>{hotel}</strong> vous sont encore réservées jusqu’au <strong>{deadline}</strong>. Pour confirmer votre réservation, merci de régler <strong>{due_now}</strong>.</p>'
                . '{payment_instructions}<p>Passé ce délai, la réservation est annulée et ses places remises en vente. Si vous venez de payer, ne tenez pas compte de ce message.</p>' . $blockFr . $signatureFr]
        ],
        'MR_BOOKING_UPDATED_ACTIVITY' => [
            'en' => ['Your booking {reference} at {hotel} has been updated',
                '<p>Hello {firstname},</p><p>Your booking at <strong>{hotel}</strong> has been updated. Here are its details as they are now.</p>' . $blockEn . $signatureEn],
            'fr' => ['Votre réservation {reference} à {hotel} a été modifiée',
                '<p>Bonjour {firstname},</p><p>Votre réservation à <strong>{hotel}</strong> a été modifiée. Voici son détail à jour.</p>' . $blockFr . $signatureFr]
        ],
        'MR_BOOKING_CANCELLED_ACTIVITY' => [
            'en' => ['Your booking {reference} at {hotel} has been cancelled',
                '<p>Hello {firstname},</p><p>Your booking <strong>{reference}</strong> at <strong>{hotel}</strong>, {dates}, has been cancelled.</p><p>For any question, contact the hotel: {hotel_phone} {hotel_email}</p>'],
            'fr' => ['Votre réservation {reference} à {hotel} a été annulée',
                '<p>Bonjour {firstname},</p><p>Votre réservation <strong>{reference}</strong> à <strong>{hotel}</strong>, {dates}, a été annulée.</p><p>Pour toute question, contactez l’hôtel : {hotel_phone} {hotel_email}</p>']
        ],
        'MR_BOOKING_EXPIRED_ACTIVITY' => [
            'en' => ['Your booking {reference} at {hotel} has been cancelled',
                '<p>Hello {firstname},</p><p>We did not receive the payment of your booking <strong>{reference}</strong> at <strong>{hotel}</strong>, {dates}, in time: it has been cancelled and its places released. Nothing was charged.</p>'
                . '<p>You are welcome to book again on our website. For any question, contact the hotel: {hotel_phone} {hotel_email}</p>'],
            'fr' => ['Votre réservation {reference} à {hotel} a été annulée',
                '<p>Bonjour {firstname},</p><p>Nous n’avons pas reçu à temps le paiement de votre réservation <strong>{reference}</strong> à <strong>{hotel}</strong>, {dates} : elle a été annulée et ses places remises en vente. Rien n’a été débité.</p>'
                . '<p>Vous pouvez réserver à nouveau sur notre site. Pour toute question, contactez l’hôtel : {hotel_phone} {hotel_email}</p>']
        ],
        'MR_BOOKING_NOTIFICATION_ACTIVITY' => [
            'en' => ['New activity booking {reference} – {hotel}, {arrival}',
                '<p>New booking of activities at <strong>{hotel}</strong>, without a stay, {status}.</p><h3>Guest</h3><p>{firstname} {lastname}<br>{company}<br>{email}<br>{phone}<br>{address}</p>'
                . str_replace('Your activities', 'Activities', $blockEn) . '<h3>Special requests</h3><p>{comments}</p><p>Manage the booking: {admin_link}</p>'],
            'fr' => ['Nouvelle réservation d’activité {reference} – {hotel}, {arrival}',
                '<p>Nouvelle réservation d’activités à <strong>{hotel}</strong>, sans séjour, {status}.</p><h3>Client</h3><p>{firstname} {lastname}<br>{company}<br>{email}<br>{phone}<br>{address}</p>'
                . str_replace('Vos activités', 'Activités', $blockFr) . '<h3>Demandes particulières</h3><p>{comments}</p><p>Gérer la réservation : {admin_link}</p>']
        ]
    ];
    $foundTemplate = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $insertTemplate = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    foreach ($templates as $name => $versions) {
        $foundTemplate->execute([':name' => $name]);
        if ($foundTemplate->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
        foreach ($languages as $language) {
            [$subject, $content] = $versions[strtolower(substr((string) $language['tag'], 0, 2))] ?? $versions['en'];
            $insertTemplate->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':subject' => $subject, ':content' => $content]);
        }
    }
};
