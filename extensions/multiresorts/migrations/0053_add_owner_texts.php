<?php

/**
 * Front texts of the tab "List my property" of the customer area, and the
 * e-mails of the applications of hotel owners: to the site when one arrives,
 * to the owner when it is accepted or declined. Languages other than French
 * use the English text; existing texts and templates are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_OWNER_TAB' => ['en' => 'List my property', 'fr' => 'Proposer mon établissement'],
        'MR_OWNER_INTRO' => [
            'en' => 'You run a hotel, a resort or guest rooms? Tell us about it. Once your application is accepted, your account lets you describe your property, its rooms and its rates, and follow its bookings.',
            'fr' => 'Vous tenez un hôtel, une résidence ou des chambres d’hôtes ? Présentez-nous votre établissement. Une fois votre demande acceptée, votre compte vous permet de décrire l’établissement, ses chambres et ses tarifs, et de suivre ses réservations.'
        ],
        'MR_OWNER_HOTEL_NAME' => ['en' => 'Name of the property', 'fr' => 'Nom de l’établissement'],
        'MR_OWNER_ROOMS' => ['en' => 'Number of rooms', 'fr' => 'Nombre de chambres'],
        'MR_OWNER_MESSAGE' => ['en' => 'A few words about it', 'fr' => 'Quelques mots sur l’établissement'],
        'MR_OWNER_SEND' => ['en' => 'Send my application', 'fr' => 'Envoyer ma demande'],
        'MR_OWNER_SENT' => ['en' => 'Your application has been sent. We will answer you by e-mail.', 'fr' => 'Votre demande est envoyée. Nous vous répondrons par e-mail.'],
        'MR_OWNER_PENDING' => [
            'en' => 'Your application for %s is being examined. We will answer you by e-mail.',
            'fr' => 'Votre demande pour %s est en cours d’examen. Nous vous répondrons par e-mail.'
        ],
        'MR_OWNER_DECLINED_NOTE' => [
            'en' => 'Your last application (%s) was not accepted. You can send a new one.',
            'fr' => 'Votre dernière demande (%s) n’a pas été retenue. Vous pouvez en envoyer une nouvelle.'
        ],
        'MR_OWNER_APPROVED_NOTE' => [
            'en' => 'Your application for %s is accepted: log in to the administration to complete your property.',
            'fr' => 'Votre demande pour %s est acceptée : connectez-vous à l’administration pour compléter votre établissement.'
        ],
        'MR_ERROR_URL' => ['en' => 'Enter a valid web address.', 'fr' => 'Saisissez une adresse web valide.'],
        'MR_ERROR_NUMBER' => ['en' => 'Enter a number.', 'fr' => 'Saisissez un nombre.'],
        'MR_ERROR_OWNER' => ['en' => 'Your application could not be sent. Please try again.', 'fr' => 'Votre demande n’a pas pu être envoyée. Merci de réessayer.']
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

    $details = [
        'en' => '<p>Property: <strong>{hotel}</strong><br>City: {city}, {country}<br>Rooms: {rooms}<br>Website: {website}</p>'
            . '<p>Applicant: {name}<br>E-mail: {email}<br>Phone: {phone}</p><p>{message}</p>',
        'fr' => '<p>Établissement : <strong>{hotel}</strong><br>Ville : {city}, {country}<br>Chambres : {rooms}<br>Site web : {website}</p>'
            . '<p>Demandeur : {name}<br>E-mail : {email}<br>Téléphone : {phone}</p><p>{message}</p>'
    ];
    $templates = [
        'MR_OWNER_REQUEST' => [
            'en' => ['New owner application: {hotel}', '<p>A hotel owner applies to list their property.</p>' . $details['en'] . '<p>Answer in the administration: {admin_url}</p>'],
            'fr' => ['Nouvelle demande de propriétaire : {hotel}', '<p>Un hôtelier demande à proposer son établissement.</p>' . $details['fr'] . '<p>Répondez depuis l’administration : {admin_url}</p>']
        ],
        'MR_OWNER_APPROVED' => [
            'en' => ['Your property {hotel} can be added',
                '<p>Hello {firstname},</p><p>Your application is accepted: your account now manages <strong>{hotel}</strong>.</p>'
                . '<p>Log in to the administration with your e-mail and your password: {admin_url}. Then complete the description, the photos, the rooms and the rates of your property.</p>'
                . '<p>It appears on the site once we have checked and published it.</p><p>{site}</p>'],
            'fr' => ['Votre établissement {hotel} peut être ajouté',
                '<p>Bonjour {firstname},</p><p>Votre demande est acceptée : votre compte gère désormais <strong>{hotel}</strong>.</p>'
                . '<p>Connectez-vous à l’administration avec votre e-mail et votre mot de passe : {admin_url}. Complétez ensuite la description, les photos, les chambres et les tarifs de votre établissement.</p>'
                . '<p>Il apparaîtra sur le site une fois vérifié et publié par nos soins.</p><p>{site}</p>']
        ],
        'MR_OWNER_DECLINED' => [
            'en' => ['Your application for {hotel}',
                '<p>Hello {firstname},</p><p>Thank you for your interest. We cannot list <strong>{hotel}</strong> for now.</p><p>{reply}</p><p>{site}</p>'],
            'fr' => ['Votre demande pour {hotel}',
                '<p>Bonjour {firstname},</p><p>Merci de votre intérêt. Nous ne pouvons pas proposer <strong>{hotel}</strong> pour le moment.</p><p>{reply}</p><p>{site}</p>']
        ]
    ];
    $found = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $insertMail = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    foreach ($templates as $name => $versions) {
        $found->execute([':name' => $name]);
        if ($found->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
        foreach ($languages as $language) {
            [$subject, $content] = $versions[strtolower(substr((string) $language['tag'], 0, 2))] ?? $versions['en'];
            $insertMail->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':subject' => $subject, ':content' => $content]);
        }
    }
};
