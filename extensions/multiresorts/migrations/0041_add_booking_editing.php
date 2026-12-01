<?php

/**
 * Bookings made or changed by the hotel: where a booking comes from
 * (source: website, phone, e-mail, walk-in, agency or other), notes of the
 * hotel never shown to the guest, and the e-mail telling the guest that the
 * booking has changed. Existing bookings come from the website. Languages
 * other than French use the English text; an existing template is left
 * untouched.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    foreach ([
        'source' => "ADD COLUMN `source` varchar(20) NOT NULL DEFAULT 'website' AFTER `status`",
        'notes' => 'ADD COLUMN `notes` text NULL AFTER `comments`'
    ] as $column => $definition) {
        $exists->execute([':table' => 'pm_booking', ':column' => $column]);
        if ($exists->fetchColumn() === false) {
            $db->exec('ALTER TABLE pm_booking ' . $definition);
        }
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
        'en' => ['Your booking {reference} at {hotel} has been updated',
            '<p>Hello {firstname},</p><p>Your booking at <strong>{hotel}</strong> has been updated. Here are its details as they are now.</p>' . $stayEn . $signatureEn],
        'fr' => ['Votre réservation {reference} à {hotel} a été modifiée',
            '<p>Bonjour {firstname},</p><p>Votre réservation à <strong>{hotel}</strong> a été modifiée. Voici son détail à jour.</p>' . $stayFr . $signatureFr]
    ];

    $found = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $found->execute([':name' => 'MR_BOOKING_UPDATED']);
    if ($found->fetchColumn() !== false) {
        return;
    }
    $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
    $insert = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    foreach ($db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC) as $language) {
        [$subject, $content] = $versions[strtolower(substr((string) $language['tag'], 0, 2))] ?? $versions['en'];
        $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => 'MR_BOOKING_UPDATED', ':subject' => $subject, ':content' => $content]);
    }
};
