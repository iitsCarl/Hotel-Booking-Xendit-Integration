<?php

/**
 * Public demo (PMS_DEMO): what its guest forms tell its visitors of the
 * details they type, and the page of their booking instead of the e-mail it
 * does not send. Languages other than French use the English text; existing
 * texts are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_DEMO_NOTICE' => [
            'en' => 'Demo: the bookings and requests made here can be seen by every visitor of the demo administration, and they are deleted every night. Do not type real details: no e-mail is sent to the address you enter.',
            'fr' => 'Démonstration : les réservations et les demandes faites ici sont visibles de tous les visiteurs de l’administration de la démo, et elles sont effacées chaque nuit. N’indiquez pas de vraies coordonnées : aucun e-mail n’est envoyé à l’adresse saisie.'
        ],
        'MR_DEMO_NO_EMAIL' => [
            'en' => 'Demo: no e-mail is sent. Keep the address of this page: it gives access to your booking.',
            'fr' => 'Démonstration : aucun e-mail n’est envoyé. Gardez l’adresse de cette page : elle donne accès à votre réservation.'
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
};
