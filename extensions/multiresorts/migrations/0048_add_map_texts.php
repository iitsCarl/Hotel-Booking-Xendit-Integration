<?php

/**
 * Front texts of the maps: the map of the hotels of a list or a destination,
 * and the way to a hotel. Languages other than French use the English text;
 * existing texts are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_SHOW_MAP' => ['en' => 'Show on map', 'fr' => 'Voir sur la carte'],
        'MR_HIDE_MAP' => ['en' => 'Hide the map', 'fr' => 'Masquer la carte'],
        'MR_MAP_OF_HOTELS' => ['en' => 'Map of the hotels', 'fr' => 'Carte des hôtels'],
        'MR_DIRECTIONS' => ['en' => 'Directions', 'fr' => 'Itinéraire']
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
