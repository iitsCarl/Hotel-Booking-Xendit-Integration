<?php

/**
 * Privacy: the texts of the online bookings in the privacy policy (hook
 * front.privacy), the message of the forms refused on the public demo, and,
 * for a site installed before DevCarl CMS had one, the privacy policy page
 * (page model "privacy") with the template of DevCarl CMS, in the footer
 * menu. Existing texts, pages and menu entries are left untouched; other
 * languages use the English text.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_PRIVACY_TITLE' => ['en' => 'Online bookings', 'fr' => 'Réservations en ligne'],
        'MR_PRIVACY_BOOKINGS' => [
            'en' => 'To book a stay, you give the name, e-mail address and phone number of the person booking, the number of guests and the age of the children, and your requests. They are used to handle your booking and to write to you about it (confirmation, payment, stay): performance of the contract. They are shared with the hotel of the stay, and kept as long as accounting law requires.',
            'fr' => 'Pour réserver un séjour, vous donnez le nom, l’adresse e-mail et le téléphone de la personne qui réserve, le nombre de voyageurs et l’âge des enfants, et vos demandes. Ils servent à traiter votre réservation et à vous écrire à son sujet (confirmation, paiement, séjour) : exécution du contrat. Ils sont transmis à l’hôtel du séjour et gardés aussi longtemps que la loi comptable l’impose.'
        ],
        'MR_PRIVACY_ACCOUNT' => [
            'en' => 'With a customer account, your bookings are gathered in My account, where you can change your details or delete the account. The bookings are then kept, as the law requires, without link to an account.',
            'fr' => 'Avec un compte client, vos réservations sont réunies dans Mon compte, où vous pouvez changer vos coordonnées ou supprimer le compte. Les réservations sont alors gardées, comme la loi l’impose, sans lien avec un compte.'
        ],
        'MR_PRIVACY_PAYMENTS' => [
            'en' => 'Online payments are handled by %s, who receive the card or account details directly: this site never sees them. Their own privacy policy applies to them.',
            'fr' => 'Les paiements en ligne sont traités par %s, qui reçoivent directement les données de carte ou de compte : ce site ne les voit jamais. Leur propre politique de confidentialité s’y applique.'
        ],
        'MR_PRIVACY_MAPS' => [
            'en' => 'The maps are only drawn when you open them. Your browser then fetches their images from %s, who receives your IP address.',
            'fr' => 'Les cartes ne s’affichent que lorsque vous les ouvrez. Votre navigateur charge alors leurs images depuis %s, qui reçoit votre adresse IP.'
        ],
        'MR_PRIVACY_VIDEOS' => [
            'en' => 'A video is only loaded when you play it, from YouTube (without cookie before playing) or Vimeo (with “do not track”), who then receive your IP address.',
            'fr' => 'Une vidéo ne se charge que lorsque vous la lancez, depuis YouTube (sans cookie avant la lecture) ou Vimeo (en « ne pas suivre »), qui reçoivent alors votre adresse IP.'
        ],
        'MR_PRIVACY_CALENDARS' => [
            'en' => 'The calendars shared with booking platforms (Airbnb, Booking.com…) only hold the dates on which a room is taken, never the names or the details of the guests.',
            'fr' => 'Les calendriers partagés avec les plateformes de réservation (Airbnb, Booking.com…) ne contiennent que les dates où une chambre est prise, jamais le nom ni les coordonnées des voyageurs.'
        ],
        'MR_ERROR_DEMO' => ['en' => 'This action is not available in the demo.', 'fr' => 'Cette action n’est pas disponible sur la démo.']
    ];
    $languages = $db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(\PDO::FETCH_ASSOC);
    if ($languages === []) {
        return;
    }
    $exists = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insertText = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $exists->execute([':name' => $name]);
        if ($exists->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insertText->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }

    // The privacy policy page, unless the site has one.
    if ($db->query("SELECT 1 FROM pm_page WHERE page_model = 'privacy' LIMIT 1")->fetchColumn() !== false) {
        return;
    }
    $pages = [
        'fr' => ['name' => 'Politique de confidentialité', 'alias' => 'politique-de-confidentialite', 'text' => '<p class="lead">Cette politique explique quelles données personnelles [Nom de la société] recueille sur ce site, pourquoi, combien de temps elle les garde et comment exercer vos droits. [Complétez ou retirez les passages entre crochets avant la mise en ligne.]</p><h2>Responsable du traitement</h2><p>[Nom de la société], [forme juridique], [adresse], [e-mail de contact]. [Le cas échéant : délégué à la protection des données et son adresse e-mail.]</p><h2>Données recueillies et finalités</h2><ul><li><strong>Formulaire de contact</strong> : nom, adresse e-mail et message, pour vous répondre (intérêt légitime). Ils sont gardés [3 ans] après le dernier échange.</li><li><strong>Compte client</strong> : nom, adresse e-mail et mot de passe chiffré, pour gérer votre compte (exécution du contrat). Ils sont gardés jusqu’à la suppression du compte, que vous pouvez faire à tout moment depuis la page Mon compte.</li><li><strong>Mesure d’audience et contenus de tiers</strong> : seulement avec votre accord, que vous donnez ou retirez à tout moment par le bouton « Cookies » en bas de page.</li></ul><h2>Destinataires</h2><p>Les données sont destinées à [Nom de la société] et à ses sous-traitants techniques : l’hébergeur du site ([nom et adresse de l’hébergeur]) et [le cas échéant, le prestataire d’envoi des e-mails]. Elles ne sont ni vendues ni louées. [Précisez tout transfert hors de l’Union européenne et ses garanties.]</p><h2>Cookies</h2><p>Les cookies nécessaires au fonctionnement du site (session, sécurité, mémoire de vos choix) sont toujours actifs. Les autres ne sont déposés qu’avec votre accord, que vous pouvez modifier à tout moment par le bouton « Cookies ».</p><h2>Vos droits</h2><p>Vous pouvez accéder à vos données, les faire rectifier ou effacer, en limiter le traitement, vous y opposer, en recevoir une copie dans un format courant et retirer votre accord à tout moment. Écrivez à [e-mail de contact]. Vous pouvez aussi saisir l’autorité de protection des données de votre pays (en France, la CNIL : www.cnil.fr).</p>'],
        'en' => ['name' => 'Privacy policy', 'alias' => 'privacy-policy', 'text' => '<p class="lead">This policy explains which personal data [Company name] collects on this website, why, how long it keeps them and how to exercise your rights. [Complete or remove the passages in brackets before going live.]</p><h2>Data controller</h2><p>[Company name], [legal form], [address], [contact e-mail]. [If any: data protection officer and their e-mail address.]</p><h2>Data collected and purposes</h2><ul><li><strong>Contact form</strong>: name, e-mail address and message, to answer you (legitimate interest). They are kept [3 years] after the last exchange.</li><li><strong>Customer account</strong>: name, e-mail address and encrypted password, to manage your account (performance of the contract). They are kept until the account is deleted, which you can do at any time from the My account page.</li><li><strong>Audience measurement and third-party content</strong>: only with your consent, which you give or withdraw at any time with the “Cookies” button at the bottom of the page.</li></ul><h2>Recipients</h2><p>The data are meant for [Company name] and its technical processors: the host of the website ([name and address of the host]) and [if any, the e-mail delivery provider]. They are neither sold nor rented. [State any transfer outside the European Union and its safeguards.]</p><h2>Cookies</h2><p>The cookies the website needs to work (session, security, memory of your choices) are always on. The others are only set with your consent, which you can change at any time with the “Cookies” button.</p><h2>Your rights</h2><p>You may access your data, have them corrected or erased, restrict their processing, object to it, receive a copy in a common format and withdraw your consent at any time. Write to [contact e-mail]. You may also lodge a complaint with the data protection authority of your country.</p>']
    ];
    $aliasTaken = $db->prepare('SELECT 1 FROM pm_page WHERE lang = :lang AND alias = :alias LIMIT 1');
    $insertPage = $db->prepare(
        'INSERT INTO pm_page (id, lang, name, title, alias, robots, text, page_model, article_model, home, checked, `rank`, add_date, edit_date, `system`)
         VALUES (:id, :lang, :name, :title, :alias, :robots, :text, :page_model, :article_model, 0, 1, :rank, :add_date, :edit_date, 0)'
    );
    $pageId = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_page')->fetchColumn();
    $rank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_page')->fetchColumn();
    $now = time();
    $names = [];
    foreach ($languages as $language) {
        $tag = strtolower(substr((string) $language['tag'], 0, 2));
        $page = $pages[$tag] ?? $pages['en'];
        $alias = $page['alias'];
        for ($suffix = 2; ; $suffix++) {
            $aliasTaken->execute([':lang' => (int) $language['id'], ':alias' => $alias]);
            if ($aliasTaken->fetchColumn() === false) {
                break;
            }
            $alias = $page['alias'] . '-' . $suffix;
        }
        $insertPage->execute([
            ':id' => $pageId,
            ':lang' => (int) $language['id'],
            ':name' => $page['name'],
            ':title' => $page['name'],
            ':alias' => $alias,
            ':robots' => 'index,follow',
            ':text' => $page['text'],
            ':page_model' => 'privacy',
            ':article_model' => '',
            ':rank' => $rank,
            ':add_date' => $now,
            ':edit_date' => $now
        ]);
        $names[(int) $language['id']] = $page['name'];
    }

    // At the end of the footer menu.
    $menuRank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_menu')->fetchColumn();
    $menuId = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_menu')->fetchColumn();
    $menu = $db->prepare(
        'INSERT INTO pm_menu (id, lang, name, title, id_parent, item_type, id_item, url, main, footer, checked, `rank`)'
        . " VALUES (:id, :lang, :name, '', NULL, 'page', :page, '', 0, 1, 1, :rank)"
    );
    foreach ($names as $lang => $name) {
        $menu->execute([':id' => $menuId, ':lang' => $lang, ':name' => $name, ':page' => $pageId, ':rank' => $menuRank]);
    }
};
