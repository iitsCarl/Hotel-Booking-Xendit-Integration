<?php

/**
 * Front texts of the search bar, the hotel results and the choice of rooms
 * with their guests. Languages other than French use the English text;
 * existing names are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        // Search bar and hotel results
        'MR_STAY_DATES' => ['en' => 'Dates of stay', 'fr' => 'Dates du séjour'],
        'MR_CHOOSE_STAY_DATES' => ['en' => 'Arrival – departure', 'fr' => 'Arrivée – départ'],
        'MR_SEARCH_SUBMIT' => ['en' => 'Search', 'fr' => 'Rechercher'],
        'MR_AGES_HINT' => ['en' => 'Age of the children at the end of the stay:', 'fr' => 'Âge des enfants à la fin du séjour :'],
        'MR_AGE_YEARS' => ['en' => '%d years', 'fr' => '%d ans'],
        'MR_ALL_DESTINATIONS' => ['en' => 'All destinations', 'fr' => 'Toutes les destinations'],
        'MR_FILTER_STARS' => ['en' => 'Category', 'fr' => 'Catégorie'],
        'MR_ALL_CATEGORIES' => ['en' => 'All categories', 'fr' => 'Toutes catégories'],
        'MR_STARS_MIN' => ['en' => '%d stars and more', 'fr' => '%d étoiles et plus'],
        'MR_FILTER_BUDGET' => ['en' => 'Budget per night', 'fr' => 'Budget par nuit'],
        'MR_ANY_BUDGET' => ['en' => 'Any budget', 'fr' => 'Tous budgets'],
        'MR_BUDGET_MAX' => ['en' => 'Up to %s', 'fr' => 'Jusqu’à %s'],
        'MR_N_HOTEL_AVAILABLE' => ['en' => '%d hotel available', 'fr' => '%d hôtel disponible'],
        'MR_N_HOTELS_AVAILABLE' => ['en' => '%d hotels available', 'fr' => '%d hôtels disponibles'],
        'MR_CHOOSE_DATES_HOTELS' => ['en' => 'Choose your dates to see the price of your stay in each hotel.', 'fr' => 'Choisissez vos dates pour voir le prix de votre séjour dans chaque hôtel.'],
        'MR_NO_HOTEL_FILTERS' => ['en' => 'No hotel matches these criteria.', 'fr' => 'Aucun hôtel ne correspond à ces critères.'],
        'MR_FOR_STAY_ROOMS' => ['en' => 'for %1$s, %2$s', 'fr' => 'pour %1$s, %2$s'],
        'MR_N_ROOM' => ['en' => '%d room', 'fr' => '%d chambre'],
        'MR_N_ROOMS' => ['en' => '%d rooms', 'fr' => '%d chambres'],
        'MR_TAXES_INCLUDED' => ['en' => 'taxes and fees included', 'fr' => 'taxes et frais compris'],
        'MR_SEE_ROOMS' => ['en' => 'See rooms', 'fr' => 'Voir les chambres'],

        // Hotel page
        'MR_MAP' => ['en' => 'Map', 'fr' => 'Carte'],
        'MR_LARGER_MAP' => ['en' => 'Larger map', 'fr' => 'Agrandir la carte'],
        'MR_ROOMS_AVAILABILITY' => ['en' => 'Rooms and availability', 'fr' => 'Chambres et disponibilités'],
        'MR_ROOM_DETAILS' => ['en' => 'Room details and facilities', 'fr' => 'Détails et équipements de la chambre'],
        'MR_FITS_SEARCH' => ['en' => 'Suits your search', 'fr' => 'Adaptée à votre recherche'],
        'MR_PRICE_FOR_STAY' => ['en' => 'Price for %s', 'fr' => 'Prix pour %s'],
        'MR_ROOMS_COUNT' => ['en' => 'Rooms', 'fr' => 'Chambres'],
        'MR_PRICE_FOR_GUESTS' => ['en' => 'for %s', 'fr' => 'pour %s'],
        'MR_PER_NIGHT_AVERAGE' => ['en' => '%s per night', 'fr' => '%s par nuit'],

        // Choice of rooms
        'MR_ROOM_N' => ['en' => 'Room %d', 'fr' => 'Chambre %d'],
        'MR_ADULTS_SHORT' => ['en' => 'adult(s)', 'fr' => 'adulte(s)'],
        'MR_CHILDREN_SHORT' => ['en' => 'child(ren)', 'fr' => 'enfant(s)'],
        'MR_AGES_MISSING' => ['en' => 'Give the age of each child.', 'fr' => 'Indiquez l’âge de chaque enfant.'],
        'MR_ERROR_PRICES' => ['en' => 'The prices could not be updated. Book to see them.', 'fr' => 'Les prix n’ont pas pu être mis à jour. Réservez pour les voir.'],
        'MR_YOUR_SELECTION' => ['en' => 'Your selection', 'fr' => 'Votre sélection'],
        'MR_NO_ROOM_CHOSEN' => ['en' => 'No room chosen yet.', 'fr' => 'Aucune chambre choisie.'],
        'MR_UNPLACED' => ['en' => '%s without a room: add a room or change the guests of the rooms.', 'fr' => '%s sans chambre : ajoutez une chambre ou modifiez la répartition.'],
        'MR_BOOK_SELECTION' => ['en' => 'Book', 'fr' => 'Réserver'],
        'MR_NO_BOOKING_FEES' => ['en' => 'No booking fees', 'fr' => 'Aucuns frais de réservation'],
        'MR_INSTANT_CONFIRMATION' => ['en' => 'Instant confirmation', 'fr' => 'Confirmation immédiate'],
        'MR_CONFIRMED_BY_HOTEL' => ['en' => 'Confirmed by the hotel by e-mail', 'fr' => 'Confirmation par l’hôtel par e-mail'],
        'MR_ERROR_NO_ROOM_CHOSEN' => ['en' => 'Choose at least one room.', 'fr' => 'Choisissez au moins une chambre.'],

        // Booking page
        'MR_BOOKING_STEPS' => ['en' => 'Booking steps', 'fr' => 'Étapes de la réservation'],
        'MR_STEP_ROOMS' => ['en' => 'Rooms', 'fr' => 'Chambres'],
        'MR_STEP_DETAILS' => ['en' => 'Your details', 'fr' => 'Vos coordonnées'],
        'MR_STEP_CONFIRMATION' => ['en' => 'Confirmation', 'fr' => 'Confirmation'],
        'MR_CHANGE_SELECTION' => ['en' => 'Change my selection', 'fr' => 'Modifier ma sélection']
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
