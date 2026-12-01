<?php

/**
 * Front texts of the customer area (My account page) and of the suggestion to
 * create an account on the booking page. Languages other than French use the
 * English text; existing texts are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_ACCOUNT_HELLO' => ['en' => 'Hello %s', 'fr' => 'Bonjour %s'],
        'MR_MY_BOOKINGS' => ['en' => 'My bookings', 'fr' => 'Mes réservations'],
        'MR_MY_DETAILS' => ['en' => 'My details', 'fr' => 'Mes coordonnées'],
        'MR_UPCOMING_STAYS' => ['en' => 'Upcoming stays', 'fr' => 'Séjours à venir'],
        'MR_PAST_STAYS' => ['en' => 'Past and cancelled', 'fr' => 'Séjours passés et annulés'],
        'MR_NO_BOOKING_YET' => ['en' => 'You have no booking yet.', 'fr' => 'Vous n’avez pas encore de réservation.'],
        'MR_NO_UPCOMING_STAY' => ['en' => 'No stay to come.', 'fr' => 'Aucun séjour à venir.'],
        'MR_FIND_HOTEL' => ['en' => 'Find a hotel', 'fr' => 'Trouver un hôtel'],
        'MR_ACCOUNT_BOOKINGS_NOTICE' => [
            'en' => 'The bookings made with %s appear here, even those made before you created your account.',
            'fr' => 'Les réservations faites avec %s apparaissent ici, même celles faites avant la création de votre compte.'
        ],
        'MR_SEE_BOOKING' => ['en' => 'See the booking', 'fr' => 'Voir la réservation'],
        'MR_STATE_CONFIRMED' => ['en' => 'Confirmed', 'fr' => 'Confirmée'],
        'MR_STATE_PENDING' => ['en' => 'Request sent', 'fr' => 'Demande envoyée'],
        'MR_STATE_AWAITING' => ['en' => 'Awaiting payment', 'fr' => 'En attente de paiement'],
        'MR_STATE_CANCELLED' => ['en' => 'Cancelled', 'fr' => 'Annulée'],
        'MR_STATE_STAYED' => ['en' => 'Completed', 'fr' => 'Terminée'],
        'MR_BALANCE_DUE' => ['en' => 'Left to pay: %s', 'fr' => 'Reste à régler : %s'],
        'MR_DETAILS_NOTICE' => ['en' => 'They fill in your next bookings.', 'fr' => 'Elles pré-remplissent vos prochaines réservations.'],
        'MR_EMAIL_LOCKED' => [
            'en' => 'Your e-mail address identifies your account and your bookings: it is not changed here.',
            'fr' => 'Votre adresse e-mail identifie votre compte et vos réservations : elle ne se modifie pas ici.'
        ],
        'MR_SAVE' => ['en' => 'Save', 'fr' => 'Enregistrer'],
        'MR_DETAILS_SAVED' => ['en' => 'Your details have been saved.', 'fr' => 'Vos coordonnées sont enregistrées.'],
        'MR_ERROR_SAVE' => ['en' => 'Your details could not be saved. Please try again.', 'fr' => 'Vos coordonnées n’ont pas pu être enregistrées. Merci de réessayer.'],
        'MR_MANAGE_HOTELS' => ['en' => 'Manage my hotels', 'fr' => 'Gérer mes hôtels'],
        'MR_ACCOUNT_SUGGEST' => [
            'en' => 'Create an account with %s to find all your bookings in one place.',
            'fr' => 'Créez un compte avec %s pour retrouver toutes vos réservations au même endroit.'
        ],
        'MR_CREATE_ACCOUNT' => ['en' => 'Create an account', 'fr' => 'Créer un compte'],
        'MR_MY_ACCOUNT' => ['en' => 'My account', 'fr' => 'Mon compte']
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
