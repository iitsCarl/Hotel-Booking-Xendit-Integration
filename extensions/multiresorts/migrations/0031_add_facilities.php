<?php

/**
 * Add a catalogue of common hotel and room facilities with their icons when
 * there is none yet. Languages other than French use the English names; the
 * list stays editable in the Facilities module.
 */
return static function (\PDO $db): void {
    if ((int) $db->query('SELECT COUNT(*) FROM pm_facility')->fetchColumn() > 0) {
        return;
    }

    $facilities = [
        ['wifi', 'Free Wi-Fi', 'Wi-Fi gratuit'],
        ['square-parking', 'Parking', 'Parking'],
        ['snowflake', 'Air conditioning', 'Climatisation'],
        ['person-swimming', 'Swimming pool', 'Piscine'],
        ['utensils', 'Restaurant', 'Restaurant'],
        ['martini-glass', 'Bar', 'Bar'],
        ['mug-hot', 'Breakfast', 'Petit-déjeuner'],
        ['bell-concierge', '24-hour reception', 'Réception 24 h/24'],
        ['elevator', 'Lift', 'Ascenseur'],
        ['wheelchair', 'Accessible to people with reduced mobility', 'Accessible aux personnes à mobilité réduite'],
        ['spa', 'Spa', 'Spa'],
        ['dumbbell', 'Fitness room', 'Salle de sport'],
        ['umbrella-beach', 'Beach access', 'Accès à la plage'],
        ['van-shuttle', 'Airport shuttle', 'Navette aéroport'],
        ['paw', 'Pets allowed', 'Animaux acceptés'],
        ['ban-smoking', 'Non-smoking', 'Non-fumeurs'],
        ['shirt', 'Laundry', 'Blanchisserie'],
        ['children', 'Kids club', 'Club enfants'],
        ['bath', 'Bathtub', 'Baignoire'],
        ['shower', 'Shower', 'Douche'],
        ['tv', 'Television', 'Télévision'],
        ['vault', 'Safe', 'Coffre-fort'],
        ['champagne-glasses', 'Minibar', 'Minibar'],
        ['mug-saucer', 'Coffee and tea maker', 'Machine à café et thé'],
        ['baby', 'Baby cot on request', 'Lit bébé sur demande'],
        ['door-open', 'Balcony', 'Balcon'],
        ['briefcase', 'Desk', 'Bureau'],
        ['fan', 'Fan', 'Ventilateur'],
        ['kitchen-set', 'Kitchenette', 'Kitchenette'],
        ['mountain-sun', 'View', 'Vue']
    ];

    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    $insert = $db->prepare('INSERT INTO pm_facility (id, lang, name, icon, checked, `rank`) VALUES (:id, :lang, :name, :icon, 1, :rank)');
    foreach ($facilities as $index => [$icon, $english, $french]) {
        foreach ($languages as $language) {
            $insert->execute([
                ':id' => $index + 1,
                ':lang' => (int) $language['id'],
                ':name' => strtolower(substr((string) $language['tag'], 0, 2)) === 'fr' ? $french : $english,
                ':icon' => $icon,
                ':rank' => $index + 1
            ]);
        }
    }
};
