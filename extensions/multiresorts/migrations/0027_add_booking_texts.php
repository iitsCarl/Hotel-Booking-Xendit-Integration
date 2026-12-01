<?php

/**
 * Add the front texts of the search and booking pages to pm_text, editable
 * in the Texts module. Languages other than French use the English text;
 * existing names are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        // Search
        'MR_SEARCH' => ['en' => 'Check availability', 'fr' => 'Voir les disponibilités'],
        'MR_AGE' => ['en' => 'Age', 'fr' => 'Âge'],
        'MR_CHILD_AGE' => ['en' => 'Age of child %d', 'fr' => 'Âge de l’enfant %d'],
        'MR_STAY_SUMMARY' => ['en' => '%1$s – %2$s · %3$d nights · %4$d guests', 'fr' => '%1$s – %2$s · %3$d nuits · %4$d personnes'],
        'MR_CHOOSE_DATES' => ['en' => 'Choose your dates to see the prices and book.', 'fr' => 'Choisissez vos dates pour voir les tarifs et réserver.'],
        'MR_ERROR_SEARCH_DATES' => ['en' => 'Choose an arrival and a departure date.', 'fr' => 'Choisissez une date d’arrivée et une date de départ.'],
        'MR_ERROR_SEARCH_PAST' => ['en' => 'The arrival date has passed.', 'fr' => 'La date d’arrivée est passée.'],
        'MR_ERROR_SEARCH_DEPARTURE' => ['en' => 'The departure must follow the arrival.', 'fr' => 'Le départ doit suivre l’arrivée.'],
        'MR_ERROR_SEARCH_LENGTH' => ['en' => 'Stays are limited to 90 nights.', 'fr' => 'Les séjours sont limités à 90 nuits.'],
        'MR_ERROR_SEARCH_AGES' => ['en' => 'Give the age of each child: prices depend on it.', 'fr' => 'Indiquez l’âge de chaque enfant : les tarifs en dépendent.'],
        // Results and offers
        'MR_FOR_NIGHTS' => ['en' => 'for %d nights', 'fr' => 'pour %d nuits'],
        'MR_SEE_OFFERS' => ['en' => 'See offers', 'fr' => 'Voir les offres'],
        'MR_UNAVAILABLE_DATES' => ['en' => 'Not available on these dates', 'fr' => 'Indisponible à ces dates'],
        'MR_STANDARD_RATE' => ['en' => 'Standard rate', 'fr' => 'Tarif standard'],
        'MR_BOOK' => ['en' => 'Book', 'fr' => 'Réserver'],
        'MR_ROOMS_LEFT' => ['en' => 'Only %d rooms left', 'fr' => 'Plus que %d chambres'],
        'MR_ROOM_LEFT' => ['en' => 'Only %d room left', 'fr' => 'Plus que %d chambre'],
        'MR_FEES_INCLUDED' => ['en' => 'incl. %s taxes and fees', 'fr' => 'dont %s de taxes et frais'],
        'MR_NON_REFUNDABLE' => ['en' => 'Non-refundable', 'fr' => 'Non remboursable'],
        'MR_FREE_CANCELLATION' => ['en' => 'Free cancellation up to %d days before arrival', 'fr' => 'Annulation gratuite jusqu’à %d jours avant l’arrivée'],
        'MR_MEAL_NONE' => ['en' => 'Room only', 'fr' => 'Hébergement seul'],
        'MR_MEAL_BREAKFAST' => ['en' => 'Breakfast included', 'fr' => 'Petit-déjeuner inclus'],
        'MR_MEAL_HALF_BOARD' => ['en' => 'Half board', 'fr' => 'Demi-pension'],
        'MR_MEAL_FULL_BOARD' => ['en' => 'Full board', 'fr' => 'Pension complète'],
        'MR_MEAL_ALL_INCLUSIVE' => ['en' => 'All inclusive', 'fr' => 'Tout compris'],
        'MR_MIN_STAY_NIGHTS' => ['en' => 'Minimum stay of %d nights on these dates', 'fr' => 'Séjour minimum de %d nuits à ces dates'],
        'MR_MAX_STAY_NIGHTS' => ['en' => 'Maximum stay of %d nights on these dates', 'fr' => 'Séjour maximum de %d nuits à ces dates'],
        'MR_REASON_OCCUPANCY' => ['en' => 'This room cannot host so many guests', 'fr' => 'Cette chambre ne peut pas accueillir autant de personnes'],
        'MR_REASON_SOLD_OUT' => ['en' => 'Fully booked on these dates', 'fr' => 'Complet à ces dates'],
        'MR_REASON_NO_RATE' => ['en' => 'Not for sale on these dates', 'fr' => 'Pas en vente à ces dates'],
        'MR_REASON_STOP_SELL' => ['en' => 'Not for sale on these dates', 'fr' => 'Pas en vente à ces dates'],
        'MR_REASON_MIN_STAY' => ['en' => 'The stay is too short for these dates', 'fr' => 'Séjour trop court pour ces dates'],
        'MR_REASON_MAX_STAY' => ['en' => 'The stay is too long for these dates', 'fr' => 'Séjour trop long pour ces dates'],
        'MR_REASON_CLOSED_ARRIVAL' => ['en' => 'No arrival on this day', 'fr' => 'Pas d’arrivée ce jour-là'],
        'MR_REASON_CLOSED_DEPARTURE' => ['en' => 'No departure on this day', 'fr' => 'Pas de départ ce jour-là'],
        'MR_REASON_MIN_NIGHTS' => ['en' => 'This offer requires a longer stay', 'fr' => 'Cette offre demande un séjour plus long'],
        'MR_REASON_MAX_NIGHTS' => ['en' => 'This offer requires a shorter stay', 'fr' => 'Cette offre demande un séjour plus court'],
        'MR_REASON_MIN_ADVANCE' => ['en' => 'This offer must be booked earlier', 'fr' => 'Cette offre doit être réservée plus tôt'],
        'MR_REASON_MAX_ADVANCE' => ['en' => 'This offer opens closer to the arrival', 'fr' => 'Cette offre ouvre plus près de l’arrivée'],
        // Booking page
        'MR_CART_EMPTY' => ['en' => 'You have not chosen any room yet.', 'fr' => 'Vous n’avez encore choisi aucune chambre.'],
        'MR_FIND_HOTEL' => ['en' => 'Find a hotel', 'fr' => 'Trouver un hôtel'],
        'MR_ADD_ROOM' => ['en' => 'Add a room', 'fr' => 'Ajouter une chambre'],
        'MR_REMOVE_ROOM' => ['en' => 'Remove this room', 'fr' => 'Retirer cette chambre'],
        'MR_REMOVE_UNAVAILABLE' => ['en' => 'Remove the rooms that are no longer available to go on.', 'fr' => 'Retirez les chambres qui ne sont plus disponibles pour continuer.'],
        'MR_FROM_TIME' => ['en' => 'from %s', 'fr' => 'à partir de %s'],
        'MR_UNTIL_TIME' => ['en' => 'until %s', 'fr' => 'jusqu’à %s'],
        'MR_ROOM' => ['en' => 'Room', 'fr' => 'Chambre'],
        'MR_OFFER' => ['en' => 'Offer', 'fr' => 'Offre'],
        'MR_GUESTS' => ['en' => 'Guests', 'fr' => 'Personnes'],
        'MR_AMOUNT' => ['en' => 'Amount', 'fr' => 'Montant'],
        'MR_N_ADULT' => ['en' => '%d adult', 'fr' => '%d adulte'],
        'MR_N_ADULTS' => ['en' => '%d adults', 'fr' => '%d adultes'],
        'MR_N_CHILD' => ['en' => '%d child', 'fr' => '%d enfant'],
        'MR_N_CHILDREN' => ['en' => '%d children', 'fr' => '%d enfants'],
        'MR_AGES' => ['en' => '%s years', 'fr' => '%s ans'],
        'MR_N_NIGHT' => ['en' => '%d night', 'fr' => '%d nuit'],
        'MR_N_NIGHTS' => ['en' => '%d nights', 'fr' => '%d nuits'],
        'MR_TAX_INCLUDED' => ['en' => '%s included', 'fr' => 'dont %s'],
        'MR_TOTAL' => ['en' => 'Total', 'fr' => 'Total'],
        'MR_YOUR_DETAILS' => ['en' => 'Your details', 'fr' => 'Vos coordonnées'],
        'MR_FIRSTNAME' => ['en' => 'First name', 'fr' => 'Prénom'],
        'MR_LASTNAME' => ['en' => 'Last name', 'fr' => 'Nom'],
        'MR_EMAIL' => ['en' => 'E-mail', 'fr' => 'E-mail'],
        'MR_PHONE' => ['en' => 'Phone', 'fr' => 'Téléphone'],
        'MR_COMPANY' => ['en' => 'Company', 'fr' => 'Société'],
        'MR_ADDRESS' => ['en' => 'Address', 'fr' => 'Adresse'],
        'MR_POSTCODE' => ['en' => 'Postcode', 'fr' => 'Code postal'],
        'MR_CITY' => ['en' => 'City', 'fr' => 'Ville'],
        'MR_COUNTRY' => ['en' => 'Country', 'fr' => 'Pays'],
        'MR_COMMENTS' => ['en' => 'Special requests', 'fr' => 'Demandes particulières'],
        'MR_COMMENTS_HINT' => ['en' => 'Arrival time, baby cot, dietary needs…', 'fr' => 'Heure d’arrivée, lit bébé, régime alimentaire…'],
        'MR_PAYMENT' => ['en' => 'Payment', 'fr' => 'Paiement'],
        'MR_PAYMENT_ARRIVAL' => ['en' => 'Payment at the hotel', 'fr' => 'Paiement à l’hôtel'],
        'MR_PAYMENT_ARRIVAL_NOTE' => ['en' => 'Nothing to pay now: you pay at the hotel.', 'fr' => 'Rien à payer maintenant : vous réglez à l’hôtel.'],
        'MR_CONSENT' => ['en' => 'I accept the booking conditions of the hotel and the processing of my data to manage this booking.', 'fr' => 'J’accepte les conditions de réservation de l’hôtel et le traitement de mes données pour la gestion de cette réservation.'],
        'MR_CONFIRM_BOOKING' => ['en' => 'Confirm my booking', 'fr' => 'Confirmer ma réservation'],
        'MR_SEND_REQUEST' => ['en' => 'Send my booking request', 'fr' => 'Envoyer ma demande de réservation'],
        'MR_REQUEST_NOTE' => ['en' => 'The hotel confirms each booking by e-mail.', 'fr' => 'L’hôtel confirme chaque réservation par e-mail.'],
        'MR_NOTICE_CART_REPLACED' => ['en' => 'Your previous selection was for another hotel or other dates: it has been replaced.', 'fr' => 'Votre sélection précédente portait sur un autre hôtel ou d’autres dates : elle a été remplacée.'],
        'MR_ERROR_REQUIRED' => ['en' => 'Required.', 'fr' => 'Obligatoire.'],
        'MR_ERROR_EMAIL' => ['en' => 'Enter a valid e-mail address.', 'fr' => 'Saisissez une adresse e-mail valide.'],
        'MR_ERROR_PHONE' => ['en' => 'Enter a valid phone number.', 'fr' => 'Saisissez un numéro de téléphone valide.'],
        'MR_ERROR_CONSENT' => ['en' => 'Please accept to go on.', 'fr' => 'Merci d’accepter pour continuer.'],
        'MR_ERROR_DETAILS' => ['en' => 'Please check the fields below.', 'fr' => 'Merci de vérifier les champs ci-dessous.'],
        'MR_ERROR_FORM_EXPIRED' => ['en' => 'The page has expired, please try again.', 'fr' => 'La page a expiré, merci de recommencer.'],
        'MR_ERROR_TOO_MANY' => ['en' => 'Too many attempts. Please try again in a few minutes.', 'fr' => 'Trop de tentatives. Merci de réessayer dans quelques minutes.'],
        'MR_ERROR_CART_EMPTY' => ['en' => 'Your selection is empty.', 'fr' => 'Votre sélection est vide.'],
        'MR_ERROR_CART_FULL' => ['en' => 'A booking holds at most 10 rooms.', 'fr' => 'Une réservation compte au plus 10 chambres.'],
        'MR_ERROR_OFFER_GONE' => ['en' => 'This offer is no longer available.', 'fr' => 'Cette offre n’est plus disponible.'],
        'MR_ERROR_ROOM_GONE' => ['en' => 'This room is no longer for sale.', 'fr' => 'Cette chambre n’est plus en vente.'],
        'MR_ERROR_NO_LONGER_AVAILABLE' => ['en' => 'A room was booked meanwhile. Please check your selection.', 'fr' => 'Une chambre vient d’être réservée entre-temps. Merci de vérifier votre sélection.'],
        'MR_ERROR_PRICE_CHANGED' => ['en' => 'The price has changed meanwhile. Please check the new total before confirming.', 'fr' => 'Le prix a changé entre-temps. Merci de vérifier le nouveau total avant de confirmer.'],
        'MR_ERROR_BUSY' => ['en' => 'The hotel is busy with another booking. Please try again.', 'fr' => 'L’hôtel traite une autre réservation. Merci de réessayer.'],
        // Booking shown to the guest
        'MR_THANK_YOU' => ['en' => 'Thank you, %s!', 'fr' => 'Merci %s !'],
        'MR_BOOKING_IS_CONFIRMED' => ['en' => 'Your booking is confirmed.', 'fr' => 'Votre réservation est confirmée.'],
        'MR_BOOKING_IS_PENDING' => ['en' => 'Your booking request has been received. The hotel will confirm it by e-mail.', 'fr' => 'Votre demande de réservation a bien été reçue. L’hôtel vous la confirmera par e-mail.'],
        'MR_BOOKING_IS_CANCELLED' => ['en' => 'This booking has been cancelled.', 'fr' => 'Cette réservation a été annulée.'],
        'MR_EMAIL_SENT' => ['en' => 'A summary has been sent to %s. Keep it: its link gives access to this page.', 'fr' => 'Un récapitulatif a été envoyé à %s. Conservez-le : son lien donne accès à cette page.'],
        'MR_REFERENCE' => ['en' => 'Booking reference', 'fr' => 'Référence de réservation'],
        'MR_LENGTH' => ['en' => 'Length of stay', 'fr' => 'Durée du séjour'],
        'MR_GUEST' => ['en' => 'Guest', 'fr' => 'Client'],
        'MR_STATUS_PENDING' => ['en' => 'awaiting confirmation', 'fr' => 'en attente de confirmation'],
        'MR_STATUS_CONFIRMED' => ['en' => 'confirmed', 'fr' => 'confirmée'],
        'MR_STATUS_CANCELLED' => ['en' => 'cancelled', 'fr' => 'annulée']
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
