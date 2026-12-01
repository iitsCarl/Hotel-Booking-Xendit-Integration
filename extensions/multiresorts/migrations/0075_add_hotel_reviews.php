<?php

/**
 * Reviews of the hotels by their guests: the reviews (pm_hotel_review, one
 * per booking, kept when the booking is deleted), the setting of each hotel
 * (pm_hotel.reviews, empty to follow the site), the invitation sent after a
 * stay (pm_booking.review_invited), the front texts and the e-mails.
 * Languages other than French use the English text; existing texts and
 * templates are left untouched.
 */
return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_hotel_review(
    `id` int NOT NULL AUTO_INCREMENT,
    `id_hotel` int NOT NULL,
    `id_booking` int NULL,
    `lang` int NOT NULL DEFAULT 0,
    `rating` tinyint NOT NULL,
    `title` varchar(100),
    `text` text,
    `name` varchar(40),
    `trip` varchar(20),
    `stay_date` int,
    `status` varchar(20) NOT NULL DEFAULT 'pending',
    `refusal` varchar(30),
    `verified` tinyint NOT NULL DEFAULT 0,
    `reply` text,
    `reply_date` int,
    `id_reply_user` int,
    `add_date` int,
    `edit_date` int,
    `publish_date` int,
    PRIMARY KEY (`id`),
    UNIQUE KEY `hotel_review_booking` (`id_booking`),
    KEY `hotel_review_hotel` (`id_hotel`, `status`),
    CONSTRAINT `hotel_review_booking_fkey` FOREIGN KEY (`id_booking`) REFERENCES `pm_booking` (`id`) ON DELETE SET NULL
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    foreach ([['pm_hotel', 'reviews', 'varchar(1) NULL AFTER `online_cancellation`'], ['pm_booking', 'review_invited', 'int NULL']] as [$table, $column, $definition]) {
        $exists->execute([':table' => $table, ':column' => $column]);
        if ($exists->fetchColumn() === false) {
            $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN `' . $column . '` ' . $definition);
        }
    }

    $texts = [
        // Page of the booking.
        'MR_REVIEW_YOUR_STAY' => ['en' => 'Review your stay', 'fr' => 'Donnez votre avis sur votre séjour'],
        'MR_REVIEW_INTRO' => [
            'en' => 'How was your stay at %s? Your review helps future guests choose, and the hotel to improve.',
            'fr' => 'Comment s’est passé votre séjour à %s ? Votre avis aide les futurs voyageurs à choisir, et l’hôtel à s’améliorer.'
        ],
        'MR_REVIEW_RATING' => ['en' => 'Your rating', 'fr' => 'Votre note'],
        'MR_REVIEW_STARS' => ['en' => '%d out of 5', 'fr' => '%d sur 5'],
        'MR_REVIEW_TITLE' => ['en' => 'Title', 'fr' => 'Titre'],
        'MR_REVIEW_TITLE_PLACEHOLDER' => ['en' => 'Your stay in a few words', 'fr' => 'Votre séjour en quelques mots'],
        'MR_REVIEW_TEXT' => ['en' => 'Your review', 'fr' => 'Votre avis'],
        'MR_REVIEW_TEXT_PLACEHOLDER' => ['en' => 'What did you like? What could be better?', 'fr' => 'Qu’avez-vous aimé ? Qu’est-ce qui pourrait être mieux ?'],
        'MR_REVIEW_TRIP' => ['en' => 'You travelled', 'fr' => 'Vous avez voyagé'],
        'MR_REVIEW_TRIP_NONE' => ['en' => 'Not said', 'fr' => 'Non précisé'],
        'MR_REVIEW_TRIP_COUPLE' => ['en' => 'As a couple', 'fr' => 'En couple'],
        'MR_REVIEW_TRIP_FAMILY' => ['en' => 'With family', 'fr' => 'En famille'],
        'MR_REVIEW_TRIP_FRIENDS' => ['en' => 'With friends', 'fr' => 'Entre amis'],
        'MR_REVIEW_TRIP_SOLO' => ['en' => 'Alone', 'fr' => 'Seul'],
        'MR_REVIEW_TRIP_BUSINESS' => ['en' => 'For business', 'fr' => 'Pour affaires'],
        'MR_REVIEW_NAME' => ['en' => 'Name shown', 'fr' => 'Nom affiché'],
        'MR_REVIEW_SUBMIT' => ['en' => 'Send my review', 'fr' => 'Envoyer mon avis'],
        'MR_REVIEW_UPDATE' => ['en' => 'Change my review', 'fr' => 'Modifier mon avis'],
        'MR_REVIEW_DELETE' => ['en' => 'Delete my review', 'fr' => 'Supprimer mon avis'],
        'MR_REVIEW_RULES' => [
            'en' => 'Your review is read before it is published, within 7 days, with the name shown and the month of your stay. It is refused only if it holds abusive words or personal data, is unrelated to the stay or advertises, never because it is negative.',
            'fr' => 'Votre avis est relu avant d’être publié, sous 7 jours, avec le nom affiché et le mois de votre séjour. Il n’est refusé que s’il contient des propos injurieux ou des données personnelles, s’il est sans rapport avec le séjour ou s’il fait de la publicité, jamais parce qu’il est négatif.'
        ],
        'MR_REVIEW_UNTIL' => ['en' => 'You can write or change your review until %s.', 'fr' => 'Vous pouvez écrire ou modifier votre avis jusqu’au %s.'],
        'MR_REVIEW_STATUS_PENDING' => ['en' => 'Your review is being checked: it will be published within 7 days.', 'fr' => 'Votre avis est en cours de vérification : il sera publié sous 7 jours.'],
        'MR_REVIEW_STATUS_PUBLISHED' => ['en' => 'Your review is published. Thank you!', 'fr' => 'Votre avis est publié. Merci !'],
        'MR_REVIEW_STATUS_REFUSED' => ['en' => 'Your review was not published (%s). You can change it.', 'fr' => 'Votre avis n’a pas été publié (%s). Vous pouvez le modifier.'],
        'MR_REVIEW_CHANGE_NOTE' => ['en' => 'A changed review is checked again before it is published.', 'fr' => 'Un avis modifié est de nouveau vérifié avant d’être publié.'],
        'MR_REVIEW_THANKS' => ['en' => 'Thank you for your review! It will be published once checked.', 'fr' => 'Merci pour votre avis ! Il sera publié après vérification.'],
        'MR_REVIEW_DELETED' => ['en' => 'Your review is deleted.', 'fr' => 'Votre avis est supprimé.'],
        'MR_REVIEW_ERROR_RATING' => ['en' => 'Choose a rating from 1 to 5 stars.', 'fr' => 'Choisissez une note de 1 à 5 étoiles.'],
        'MR_REVIEW_ERROR_NAME' => ['en' => 'Give the name to show under your review.', 'fr' => 'Indiquez le nom à afficher sous votre avis.'],
        'MR_REVIEW_IMPOSSIBLE' => ['en' => 'This stay can no longer be reviewed.', 'fr' => 'Ce séjour ne peut plus recevoir d’avis.'],
        'MR_REVIEW_REASON_ABUSIVE' => ['en' => 'abusive or discriminatory words', 'fr' => 'propos injurieux ou discriminatoires'],
        'MR_REVIEW_REASON_PERSONAL_DATA' => ['en' => 'personal data, such as names or contact details', 'fr' => 'données personnelles, comme des noms ou des coordonnées'],
        'MR_REVIEW_REASON_OFF_TOPIC' => ['en' => 'unrelated to the stay', 'fr' => 'sans rapport avec le séjour'],
        'MR_REVIEW_REASON_ADVERTISING' => ['en' => 'advertising or links', 'fr' => 'publicité ou liens'],
        'MR_REVIEW_REASON_CONFLICT' => ['en' => 'conflict of interest', 'fr' => 'conflit d’intérêts'],
        // Page of the hotel and cards.
        'MR_REVIEWS' => ['en' => 'Guest reviews', 'fr' => 'Avis des clients'],
        'MR_REVIEWS_COUNT_ONE' => ['en' => '%d review', 'fr' => '%d avis'],
        'MR_REVIEWS_COUNT' => ['en' => '%d reviews', 'fr' => '%d avis'],
        'MR_RATING_OUT_OF' => ['en' => '%s out of 5', 'fr' => '%s sur 5'],
        'MR_RATING_EXCELLENT' => ['en' => 'Excellent', 'fr' => 'Excellent'],
        'MR_RATING_VERY_GOOD' => ['en' => 'Very good', 'fr' => 'Très bien'],
        'MR_RATING_GOOD' => ['en' => 'Good', 'fr' => 'Bien'],
        'MR_RATING_DISTRIBUTION' => ['en' => 'Ratings', 'fr' => 'Répartition des notes'],
        'MR_REVIEW_VERIFIED' => ['en' => 'Verified stay', 'fr' => 'Séjour vérifié'],
        'MR_REVIEW_STAYED' => ['en' => 'Stayed in %s', 'fr' => 'Séjour en %s'],
        'MR_REVIEW_PUBLISHED_ON' => ['en' => 'Published on %s', 'fr' => 'Publié le %s'],
        'MR_REVIEW_REPLY' => ['en' => 'Answer of the hotel', 'fr' => 'Réponse de l’hôtel'],
        'MR_REVIEWS_NONE' => [
            'en' => 'No review yet. The guests who book on this site are invited to review their stay.',
            'fr' => 'Aucun avis pour l’instant. Les clients qui réservent sur ce site sont invités à donner leur avis sur leur séjour.'
        ],
        'MR_REVIEWS_NOTICE' => [
            'en' => 'The reviews marked Verified stay are left by guests after a stay booked on this site, on invitation. Each review is read before it is published, within 7 days, and refused only if it breaks these rules: abusive words, personal data, unrelated to the stay, advertising. A review is never refused because it is negative. Reviews are shown from the latest, and the average counts every published review.',
            'fr' => 'Les avis marqués Séjour vérifié sont laissés par des clients après un séjour réservé sur ce site, sur invitation. Chaque avis est relu avant d’être publié, sous 7 jours, et n’est refusé que s’il enfreint ces règles : propos injurieux, données personnelles, sans rapport avec le séjour, publicité. Un avis n’est jamais refusé parce qu’il est négatif. Les avis sont présentés du plus récent au plus ancien, et la moyenne compte tous les avis publiés.'
        ],
        'MR_REVIEWS_NOTICE_IMPORTED' => [
            'en' => 'The reviews without this mention were collected by the previous version of the site, without checking the stay.',
            'fr' => 'Les avis sans cette mention ont été recueillis par la version précédente du site, sans vérification du séjour.'
        ],
        'MR_REVIEWS_NEWER' => ['en' => 'Newer reviews', 'fr' => 'Avis plus récents'],
        'MR_REVIEWS_OLDER' => ['en' => 'Older reviews', 'fr' => 'Avis plus anciens'],
        // Privacy policy.
        'MR_PRIVACY_REVIEWS' => [
            'en' => 'After your stay, we invite you once by e-mail to review it. A review is published with the name you choose, your rating and the month of your stay; you can change or delete it from the page of your booking.',
            'fr' => 'Après votre séjour, nous vous invitons une fois par e-mail à donner votre avis. Un avis est publié avec le nom que vous choisissez, votre note et le mois de votre séjour ; vous pouvez le modifier ou le supprimer depuis la page de votre réservation.'
        ]
    ];
    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    $found = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $found->execute([':name' => $name]);
        if ($found->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }

    $templates = [
        'MR_REVIEW_INVITATION' => [
            'en' => ['How was your stay at {hotel}?',
                '<p>Hello {firstname},</p><p>Thank you for staying at <strong>{hotel}</strong> ({dates}). How was it? Your review helps future guests choose, and the hotel to improve.</p>'
                . '<p>Give your review in two minutes: {review_link}</p><p>It is read before it is published, with the name you choose. You can write it until {review_until}.</p><p>{hotel}</p>'],
            'fr' => ['Comment s’est passé votre séjour à {hotel} ?',
                '<p>Bonjour {firstname},</p><p>Merci d’avoir séjourné à <strong>{hotel}</strong> ({dates}). Comment s’est passé votre séjour ? Votre avis aide les futurs voyageurs à choisir, et l’hôtel à s’améliorer.</p>'
                . '<p>Donnez votre avis en deux minutes : {review_link}</p><p>Il est relu avant d’être publié, avec le nom que vous choisissez. Vous pouvez l’écrire jusqu’au {review_until}.</p><p>{hotel}</p>']
        ],
        'MR_REVIEW_NEW' => [
            'en' => ['Review to check: {hotel}, {rating}',
                '<p>{review_name} has reviewed <strong>{hotel}</strong> after the stay {reference} ({dates}): <strong>{rating}</strong>.</p><blockquote>{review}</blockquote>'
                . '<p>Publish it, or refuse it for one of the rules of the reviews: {review_admin_link}</p>'],
            'fr' => ['Avis à vérifier : {hotel}, {rating}',
                '<p>{review_name} a donné son avis sur <strong>{hotel}</strong> après le séjour {reference} ({dates}) : <strong>{rating}</strong>.</p><blockquote>{review}</blockquote>'
                . '<p>Publiez-le, ou refusez-le pour l’une des règles des avis : {review_admin_link}</p>']
        ],
        'MR_REVIEW_PUBLISHED' => [
            'en' => ['Your review of {hotel} is published',
                '<p>Hello {firstname},</p><p>Thank you: your review of <strong>{hotel}</strong> is now published on the page of the hotel.</p><blockquote>{review}</blockquote>'
                . '<p>You can change or delete it from the page of your booking: {review_link}</p><p>{hotel}</p>'],
            'fr' => ['Votre avis sur {hotel} est publié',
                '<p>Bonjour {firstname},</p><p>Merci : votre avis sur <strong>{hotel}</strong> est maintenant publié sur la page de l’hôtel.</p><blockquote>{review}</blockquote>'
                . '<p>Vous pouvez le modifier ou le supprimer depuis la page de votre réservation : {review_link}</p><p>{hotel}</p>']
        ],
        'MR_REVIEW_REFUSED' => [
            'en' => ['Your review of {hotel} is not published',
                '<p>Hello {firstname},</p><p>Your review of <strong>{hotel}</strong> could not be published, for this reason: <strong>{reason}</strong>.</p><blockquote>{review}</blockquote>'
                . '<p>You can change it until {review_until} from the page of your booking, and it will be checked again: {review_link}</p><p>{hotel}</p>'],
            'fr' => ['Votre avis sur {hotel} n’est pas publié',
                '<p>Bonjour {firstname},</p><p>Votre avis sur <strong>{hotel}</strong> n’a pas pu être publié, pour cette raison : <strong>{reason}</strong>.</p><blockquote>{review}</blockquote>'
                . '<p>Vous pouvez le modifier jusqu’au {review_until} depuis la page de votre réservation, et il sera de nouveau vérifié : {review_link}</p><p>{hotel}</p>']
        ],
        'MR_REVIEW_PUBLISHED_HOTEL' => [
            'en' => ['New review of {hotel}: {rating}',
                '<p>A review of <strong>{hotel}</strong> is published, after the stay {reference} ({dates}): <strong>{rating}</strong>, by {review_name}.</p><blockquote>{review}</blockquote>'
                . '<p>Answer it: your answer is shown under the review. {review_admin_link}</p>'],
            'fr' => ['Nouvel avis sur {hotel} : {rating}',
                '<p>Un avis sur <strong>{hotel}</strong> est publié, après le séjour {reference} ({dates}) : <strong>{rating}</strong>, par {review_name}.</p><blockquote>{review}</blockquote>'
                . '<p>Répondez-y : votre réponse s’affiche sous l’avis. {review_admin_link}</p>']
        ]
    ];
    $foundMail = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $insertMail = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    foreach ($templates as $name => $versions) {
        $foundMail->execute([':name' => $name]);
        if ($foundMail->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
        foreach ($languages as $language) {
            [$subject, $content] = $versions[strtolower(substr((string) $language['tag'], 0, 2))] ?? $versions['en'];
            $insertMail->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':subject' => $subject, ':content' => $content]);
        }
    }
};
