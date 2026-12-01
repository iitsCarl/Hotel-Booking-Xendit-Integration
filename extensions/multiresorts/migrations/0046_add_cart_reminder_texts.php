<?php

/**
 * Front texts of the card "Complete your booking", shown on the other pages
 * of the site while rooms are chosen and not booked. Languages other than
 * French use the English text; existing texts are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_CART_REMINDER_TITLE' => ['en' => 'Complete your booking', 'fr' => 'Finalisez votre réservation'],
        'MR_CART_REMINDER_ACTION' => ['en' => 'Continue', 'fr' => 'Reprendre'],
        'MR_CART_REMINDER_GONE' => ['en' => 'These rooms are no longer available for these dates.', 'fr' => 'Ces chambres ne sont plus disponibles à ces dates.'],
        'MR_CART_REMINDER_OTHER' => ['en' => 'See the rooms available', 'fr' => 'Voir les chambres disponibles'],
        'MR_CART_REMINDER_HIDE' => ['en' => 'Hide', 'fr' => 'Masquer'],
        'MR_N_ROOM' => ['en' => '%d room', 'fr' => '%d chambre'],
        'MR_N_ROOMS' => ['en' => '%d rooms', 'fr' => '%d chambres']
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
};
