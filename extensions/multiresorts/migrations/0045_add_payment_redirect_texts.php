<?php

/**
 * Front texts of the step between the booking and the payment page of the
 * provider: the site sends the guest on to Stripe or PayPal itself, since a
 * form of the site cannot redirect to another site. Languages other than
 * French use the English text; existing texts are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_PAYMENT_REDIRECTING' => ['en' => 'Taking you to %s to pay…', 'fr' => 'Nous vous emmenons sur %s pour le paiement…'],
        'MR_PAYMENT_CONTINUE' => ['en' => 'Continue to %s', 'fr' => 'Continuer vers %s']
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
