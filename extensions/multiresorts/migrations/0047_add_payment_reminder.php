<?php

/**
 * Reminder of a booking waiting for its payment: one e-mail to the guest
 * while there is still time to pay (reminded_at tells it was sent). Languages
 * other than French use the English text; an existing template is left
 * untouched.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_booking', ':column' => 'reminded_at']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_booking ADD COLUMN `reminded_at` int NULL AFTER `expires_at`');
    }

    $stayEn = '<h3>Your stay</h3>'
        . '<p>Reference: <strong>{reference}</strong><br>Arrival: {arrival}<br>Departure: {departure}<br>{nights} night(s) · {guests}</p>'
        . '{rooms}<p>{taxes}<strong>Total: {total}</strong><br>{payment}</p>';
    $stayFr = '<h3>Votre séjour</h3>'
        . '<p>Référence : <strong>{reference}</strong><br>Arrivée : {arrival}<br>Départ : {departure}<br>{nights} nuit(s) · {guests}</p>'
        . '{rooms}<p>{taxes}<strong>Total : {total}</strong><br>{payment}</p>';
    $signatureEn = '<p>See your booking at any time: {link}</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>';
    $signatureFr = '<p>Retrouvez votre réservation à tout moment : {link}</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>';
    $versions = [
        'en' => ['Reminder: your booking {reference} at {hotel} waits for its payment',
            '<p>Hello {firstname},</p><p>Your rooms at <strong>{hotel}</strong> are still held for you until <strong>{deadline}</strong>. To confirm your booking, please pay <strong>{due_now}</strong>.</p>'
            . '{payment_instructions}<p>Past this time, the booking is cancelled and its rooms released. If you have just paid, please disregard this message.</p>' . $stayEn . $signatureEn],
        'fr' => ['Rappel : votre réservation {reference} à {hotel} attend son paiement',
            '<p>Bonjour {firstname},</p><p>Vos chambres à <strong>{hotel}</strong> vous sont encore réservées jusqu’au <strong>{deadline}</strong>. Pour confirmer votre réservation, merci de régler <strong>{due_now}</strong>.</p>'
            . '{payment_instructions}<p>Passé ce délai, la réservation est annulée et ses chambres remises en vente. Si vous venez de payer, ne tenez pas compte de ce message.</p>' . $stayFr . $signatureFr]
    ];

    $found = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $found->execute([':name' => 'MR_BOOKING_PAYMENT_REMINDER']);
    if ($found->fetchColumn() !== false) {
        return;
    }
    $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
    $insert = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    foreach ($db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC) as $language) {
        [$subject, $content] = $versions[strtolower(substr((string) $language['tag'], 0, 2))] ?? $versions['en'];
        $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => 'MR_BOOKING_PAYMENT_REMINDER', ':subject' => $subject, ':content' => $content]);
    }
};
