<?php

/**
 * Create the Booking conditions page, linked from the booking form and from
 * the footer menu, unless a page already uses its model. Its text is a model
 * that each hotel adapts in the Pages module.
 */
return static function (\PDO $db): void {
    $model = 'multiresorts_terms';
    $exists = $db->prepare('SELECT 1 FROM pm_page WHERE page_model = :model LIMIT 1');
    $exists->execute([':model' => $model]);
    if ($exists->fetchColumn() !== false) {
        return;
    }

    $pages = [
        'fr' => [
            'Conditions de réservation',
            'conditions-reservation',
            '<h2>Réservation</h2>'
            . '<p>Toute réservation effectuée sur ce site vaut acceptation des présentes conditions. Elle est confirmée par un e-mail récapitulatif. Lorsque l’hôtel confirme les réservations sur demande, la réservation ne devient ferme qu’à réception de sa confirmation.</p>'
            . '<h2>Prix</h2>'
            . '<p>Les prix sont indiqués pour l’ensemble du séjour, TVA incluse. La taxe de séjour et les frais éventuels sont détaillés avant la validation de la réservation.</p>'
            . '<h2>Paiement</h2>'
            . '<p>Le séjour est réglé à l’hôtel, selon les moyens de paiement qu’il accepte.</p>'
            . '<h2>Arrivée et départ</h2>'
            . '<p>Les chambres sont disponibles à partir de l’heure d’arrivée indiquée sur la fiche de l’hôtel et doivent être libérées avant l’heure de départ.</p>'
            . '<h2>Annulation et modification</h2>'
            . '<p>Les conditions d’annulation dépendent de l’offre choisie : elles sont indiquées avec chaque offre et rappelées dans le récapitulatif. Pour annuler ou modifier une réservation, contactez l’hôtel.</p>'
            . '<h2>Données personnelles</h2>'
            . '<p>Les informations saisies servent uniquement à la gestion de votre réservation et sont transmises à l’hôtel concerné.</p>'
        ],
        '*' => [
            'Booking conditions',
            'booking-conditions',
            '<h2>Booking</h2>'
            . '<p>Any booking made on this website implies the acceptance of these conditions. It is confirmed by a summary e-mail. When the hotel confirms bookings on request, the booking is final once its confirmation is received.</p>'
            . '<h2>Prices</h2>'
            . '<p>Prices are given for the whole stay, VAT included. The tourist tax and other fees, if any, are detailed before the booking is confirmed.</p>'
            . '<h2>Payment</h2>'
            . '<p>The stay is paid at the hotel, with the means of payment it accepts.</p>'
            . '<h2>Arrival and departure</h2>'
            . '<p>Rooms are available from the check-in time shown on the hotel page and must be vacated before the check-out time.</p>'
            . '<h2>Cancellation and changes</h2>'
            . '<p>Cancellation terms depend on the offer chosen: they are shown with each offer and in the booking summary. To cancel or change a booking, contact the hotel.</p>'
            . '<h2>Personal data</h2>'
            . '<p>The information you enter is only used to manage your booking and is sent to the hotel concerned.</p>'
        ]
    ];

    $languages = $db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(\PDO::FETCH_ASSOC);
    if ($languages === []) {
        return;
    }
    $aliasTaken = $db->prepare('SELECT 1 FROM pm_page WHERE lang = :lang AND alias = :alias LIMIT 1');
    $insertPage = $db->prepare(
        'INSERT INTO pm_page (id, lang, name, title, alias, robots, text, page_model, article_model, home, checked, `rank`, add_date, edit_date, `system`)
         VALUES (:id, :lang, :name, :title, :alias, :robots, :text, :page_model, :article_model, 0, 1, :rank, :add_date, :edit_date, 0)'
    );
    $pageId = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_page')->fetchColumn();
    $pageRank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_page')->fetchColumn();
    $now = time();

    $names = [];
    foreach ($languages as $language) {
        $tag = strtolower(substr((string) $language['tag'], 0, 2));
        [$name, $baseAlias, $text] = $pages[$tag] ?? $pages['*'];
        $alias = $baseAlias;
        for ($suffix = 2; ; $suffix++) {
            $aliasTaken->execute([':lang' => (int) $language['id'], ':alias' => $alias]);
            if ($aliasTaken->fetchColumn() === false) {
                break;
            }
            $alias = $baseAlias . '-' . $suffix;
        }
        $insertPage->execute([
            ':id' => $pageId,
            ':lang' => (int) $language['id'],
            ':name' => $name,
            ':title' => $name,
            ':alias' => $alias,
            ':robots' => 'index,follow',
            ':text' => $text,
            ':page_model' => $model,
            ':article_model' => '',
            ':rank' => $pageRank,
            ':add_date' => $now,
            ':edit_date' => $now
        ]);
        $names[(int) $language['id']] = $name;
    }

    // Footer menu, after its last entry.
    $menuId = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_menu')->fetchColumn();
    $menuRank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_menu')->fetchColumn();
    $insertMenu = $db->prepare(
        'INSERT INTO pm_menu (id, lang, name, title, id_parent, item_type, id_item, url, main, footer, checked, `rank`)'
        . " VALUES (:id, :lang, :name, '', NULL, 'page', :page, '', 0, 1, 1, :rank)"
    );
    foreach ($names as $lang => $name) {
        $insertMenu->execute([':id' => $menuId, ':lang' => $lang, ':name' => $name, ':page' => $pageId, ':rank' => $menuRank]);
    }
};
