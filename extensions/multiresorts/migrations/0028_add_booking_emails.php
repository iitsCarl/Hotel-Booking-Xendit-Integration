<?php

/**
 * Add the e-mails of the bookings to the E-mails module (pm_email_content),
 * where they stay editable. Languages other than French use the English
 * text; existing templates are left untouched.
 *
 * Placeholders: {reference} {status} {hotel} {hotel_address} {hotel_phone}
 * {hotel_email} {check_in} {check_out} {firstname} {lastname} {email} {phone}
 * {company} {address} {arrival} {departure} {nights} {guests} {rooms} {taxes}
 * {total} {payment} {comments} {link} {admin_link}.
 */
return static function (\PDO $db): void {
    $stayEn = '<h3>Your stay</h3>'
        . '<p>Reference: <strong>{reference}</strong><br>Arrival: {arrival}<br>Departure: {departure}<br>{nights} night(s) · {guests}</p>'
        . '{rooms}<p>{taxes}<strong>Total: {total}</strong><br>Payment: {payment}</p>';
    $stayFr = '<h3>Votre séjour</h3>'
        . '<p>Référence : <strong>{reference}</strong><br>Arrivée : {arrival}<br>Départ : {departure}<br>{nights} nuit(s) · {guests}</p>'
        . '{rooms}<p>{taxes}<strong>Total : {total}</strong><br>Paiement : {payment}</p>';
    $signatureEn = '<p>See your booking at any time: {link}</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>';
    $signatureFr = '<p>Retrouvez votre réservation à tout moment : {link}</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>';

    $templates = [
        'MR_BOOKING_CONFIRMED' => [
            'en' => ['Your booking {reference} at {hotel} is confirmed',
                '<p>Hello {firstname},</p><p>Your booking at <strong>{hotel}</strong> is confirmed. We look forward to welcoming you.</p>' . $stayEn . $signatureEn],
            'fr' => ['Votre réservation {reference} à {hotel} est confirmée',
                '<p>Bonjour {firstname},</p><p>Votre réservation à <strong>{hotel}</strong> est confirmée. Nous avons hâte de vous accueillir.</p>' . $stayFr . $signatureFr]
        ],
        'MR_BOOKING_REQUESTED' => [
            'en' => ['We have received your booking request {reference}',
                '<p>Hello {firstname},</p><p>Thank you for your request at <strong>{hotel}</strong>. The hotel will confirm your booking by e-mail shortly; nothing is charged meanwhile.</p>' . $stayEn . $signatureEn],
            'fr' => ['Nous avons bien reçu votre demande de réservation {reference}',
                '<p>Bonjour {firstname},</p><p>Merci pour votre demande à <strong>{hotel}</strong>. L’hôtel vous confirmera la réservation par e-mail très prochainement ; rien n’est débité en attendant.</p>' . $stayFr . $signatureFr]
        ],
        'MR_BOOKING_CANCELLED' => [
            'en' => ['Your booking {reference} at {hotel} has been cancelled',
                '<p>Hello {firstname},</p><p>Your booking <strong>{reference}</strong> at <strong>{hotel}</strong> from {arrival} to {departure} has been cancelled.</p><p>For any question, contact the hotel: {hotel_phone} {hotel_email}</p>'],
            'fr' => ['Votre réservation {reference} à {hotel} a été annulée',
                '<p>Bonjour {firstname},</p><p>Votre réservation <strong>{reference}</strong> à <strong>{hotel}</strong> du {arrival} au {departure} a été annulée.</p><p>Pour toute question, contactez l’hôtel : {hotel_phone} {hotel_email}</p>']
        ],
        'MR_BOOKING_NOTIFICATION' => [
            'en' => ['New booking {reference} – {hotel}, {arrival}',
                '<p>New booking at <strong>{hotel}</strong>, {status}.</p>'
                . '<h3>Guest</h3><p>{firstname} {lastname}<br>{company}<br>{email}<br>{phone}<br>{address}</p>'
                . $stayEn . '<h3>Special requests</h3><p>{comments}</p><p>Manage the booking: {admin_link}</p>'],
            'fr' => ['Nouvelle réservation {reference} – {hotel}, {arrival}',
                '<p>Nouvelle réservation à <strong>{hotel}</strong>, {status}.</p>'
                . '<h3>Client</h3><p>{firstname} {lastname}<br>{company}<br>{email}<br>{phone}<br>{address}</p>'
                . $stayFr . '<h3>Demandes particulières</h3><p>{comments}</p><p>Gérer la réservation : {admin_link}</p>']
        ]
    ];

    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    $exists = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');

    foreach ($templates as $name => $versions) {
        $exists->execute([':name' => $name]);
        if ($exists->fetchColumn() !== false) {
            continue;
        }

        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            [$subject, $content] = $versions[$tag] ?? $versions['en'];
            $insert->execute([
                ':id' => $id,
                ':lang' => (int) $language['id'],
                ':name' => $name,
                ':subject' => $subject,
                ':content' => $content
            ]);
        }
    }
};
