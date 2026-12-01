<?php

/**
 * Front texts of reCAPTCHA on the booking form and on the request for a full
 * hotel: the refused check, the notice of Google under the forms and the
 * paragraph of the privacy policy. Languages other than French use the
 * English text; existing texts are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_ERROR_RECAPTCHA' => [
            'en' => 'The anti-robot check did not succeed. Please send the form again; if it still fails, allow the scripts of google.com on this site (an ad blocker may stop them) or contact us.',
            'fr' => 'La vérification anti-robot n’a pas abouti. Merci d’envoyer à nouveau le formulaire ; si elle échoue encore, autorisez les scripts de google.com sur ce site (un bloqueur de publicités peut les arrêter) ou contactez-nous.'
        ],
        'MR_RECAPTCHA_NOTICE' => [
            'en' => 'This form is protected by reCAPTCHA: the %1$s and the %2$s of Google apply.',
            'fr' => 'Ce formulaire est protégé par reCAPTCHA : les %1$s et les %2$s de Google s’appliquent.'
        ],
        'MR_RECAPTCHA_PRIVACY' => ['en' => 'privacy policy', 'fr' => 'règles de confidentialité'],
        'MR_RECAPTCHA_TERMS' => ['en' => 'terms of service', 'fr' => 'conditions d’utilisation'],
        'MR_PRIVACY_RECAPTCHA' => [
            'en' => '<h3>Protection of the booking forms</h3><p>The booking form and the request form of a full hotel are protected by reCAPTCHA, a service of Google that tells people from robots. When you use these forms, Google receives technical data (address of your device, browser, behaviour on the page) under its own privacy policy. It is used to keep the bookings of the hotels safe from robots.</p>',
            'fr' => '<h3>Protection des formulaires de réservation</h3><p>Le formulaire de réservation et celui de demande à un hôtel complet sont protégés par reCAPTCHA, un service de Google qui distingue les personnes des robots. Quand vous utilisez ces formulaires, Google reçoit des données techniques (adresse de votre appareil, navigateur, comportement sur la page) selon ses propres règles de confidentialité. Cela sert à protéger les réservations des hôtels contre les robots.</p>'
        ]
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
