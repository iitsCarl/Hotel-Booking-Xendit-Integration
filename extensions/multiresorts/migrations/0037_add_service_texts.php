<?php

/**
 * Front texts of the services added to a stay. Languages other than French
 * use the English text; existing texts are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_CUSTOMIZE_STAY' => ['en' => 'Customise your stay', 'fr' => 'Personnalisez votre séjour'],
        'MR_CUSTOMIZE_NOTE' => ['en' => 'Add the services of the hotel: the total is updated at once.', 'fr' => 'Ajoutez les services de l’hôtel : le total est mis à jour aussitôt.'],
        'MR_SERVICE_INCLUDED' => ['en' => 'Mandatory, included in the price', 'fr' => 'Obligatoire, inclus dans le prix'],
        'MR_SERVICE_INCLUDED_SHORT' => ['en' => 'Included', 'fr' => 'Inclus'],
        'MR_QUANTITY' => ['en' => 'Quantity', 'fr' => 'Quantité'],
        'MR_NONE' => ['en' => 'None', 'fr' => 'Aucun'],
        'MR_EACH' => ['en' => '%s each', 'fr' => '%s l’unité'],
        'MR_UPDATE_TOTAL' => ['en' => 'Update the total', 'fr' => 'Mettre à jour le total'],
        'MR_PRICE_STAY_BOOKING' => ['en' => 'per stay', 'fr' => 'par séjour'],
        'MR_PRICE_STAY_ROOM' => ['en' => 'per room', 'fr' => 'par chambre'],
        'MR_PRICE_STAY_PERSON' => ['en' => 'per person', 'fr' => 'par personne'],
        'MR_PRICE_STAY_ADULT' => ['en' => 'per adult', 'fr' => 'par adulte'],
        'MR_PRICE_STAY_CHILD' => ['en' => 'per child', 'fr' => 'par enfant'],
        'MR_PRICE_NIGHT_BOOKING' => ['en' => 'per night', 'fr' => 'par nuit'],
        'MR_PRICE_NIGHT_ROOM' => ['en' => 'per room and night', 'fr' => 'par chambre et par nuit'],
        'MR_PRICE_NIGHT_PERSON' => ['en' => 'per person and night', 'fr' => 'par personne et par nuit'],
        'MR_PRICE_NIGHT_ADULT' => ['en' => 'per adult and night', 'fr' => 'par adulte et par nuit'],
        'MR_PRICE_NIGHT_CHILD' => ['en' => 'per child and night', 'fr' => 'par enfant et par nuit']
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
