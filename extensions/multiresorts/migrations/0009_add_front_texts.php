<?php

/**
 * Add the front texts of the catalogue to pm_text, editable in the Texts
 * module. Languages other than French use the English text; existing names
 * are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_HOTELS' => ['en' => 'Hotels', 'fr' => 'Hôtels'],
        'MR_ROOMS' => ['en' => 'Rooms', 'fr' => 'Chambres'],
        'MR_FACILITIES' => ['en' => 'Facilities', 'fr' => 'Équipements'],
        'MR_DESTINATION' => ['en' => 'Destination', 'fr' => 'Destination'],
        'MR_FROM' => ['en' => 'From', 'fr' => 'À partir de'],
        'MR_PER_NIGHT' => ['en' => 'per night', 'fr' => 'par nuit'],
        'MR_MAX_GUESTS' => ['en' => 'Up to %d guests', 'fr' => 'Jusqu’à %d personnes'],
        'MR_ADULTS' => ['en' => 'Adults', 'fr' => 'Adultes'],
        'MR_CHILDREN' => ['en' => 'Children', 'fr' => 'Enfants'],
        'MR_ROOM_SIZE' => ['en' => '%d m²', 'fr' => '%d m²'],
        'MR_CHECK_IN' => ['en' => 'Check-in', 'fr' => 'Arrivée'],
        'MR_CHECK_OUT' => ['en' => 'Check-out', 'fr' => 'Départ'],
        'MR_STARS' => ['en' => '%d-star hotel', 'fr' => 'Hôtel %d étoiles'],
        'MR_DISCOVER' => ['en' => 'Discover', 'fr' => 'Découvrir'],
        'MR_CONTACT' => ['en' => 'Contact', 'fr' => 'Contact'],
        'MR_WEBSITE' => ['en' => 'Website', 'fr' => 'Site web'],
        'MR_NO_HOTEL' => ['en' => 'No hotel is available yet.', 'fr' => 'Aucun hôtel n’est encore disponible.'],
        'MR_NO_DESTINATION' => ['en' => 'No destination is available yet.', 'fr' => 'Aucune destination n’est encore disponible.']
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
            $insert->execute([
                ':id' => $id,
                ':lang' => (int) $language['id'],
                ':name' => $name,
                ':value' => $values[$tag] ?? $values['en']
            ]);
        }
    }
};
