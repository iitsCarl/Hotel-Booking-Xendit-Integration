<?php

/**
 * Front and settings texts for Xendit hosted invoices.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_METHOD_XENDIT' => ['en' => 'Xendit', 'fr' => 'Xendit'],
        'MR_PAYMENT_XENDIT' => ['en' => 'Xendit', 'fr' => 'Xendit'],
        'MR_PAYMENT_XENDIT_NOTE' => ['en' => 'Card, e-wallet or other payment channels on the secure Xendit page.', 'fr' => 'Carte, portefeuille électronique ou autres moyens sur la page sécurisée Xendit.'],
        'MR_XENDIT_NOTICE' => ['en' => 'Create a Xendit invoice for every prepayment. Add the callback URL below in Xendit and set the callback token here.', 'fr' => 'Créez une facture Xendit pour chaque acompte. Ajoutez ci-dessous l’URL de rappel dans Xendit et renseignez son jeton ici.'],
        'MR_XENDIT_SECRET_KEY' => ['en' => 'Secret API key', 'fr' => 'Clé API secrète'],
        'MR_XENDIT_WEBHOOK_TOKEN' => ['en' => 'Callback verification token', 'fr' => 'Jeton de vérification des rappels'],
        'MR_XENDIT_WEBHOOK_NOTICE' => ['en' => 'The callback URL for this system is: {url}', 'fr' => 'L’URL de rappel de ce système est : {url}'],
        'MR_XENDIT_KEY_REQUIRED' => ['en' => 'Enter the Xendit secret API key.', 'fr' => 'Renseignez la clé API secrète Xendit.'],
        'MR_XENDIT_KEY_INVALID' => ['en' => 'The Xendit secret API key is invalid.', 'fr' => 'La clé API secrète Xendit est invalide.']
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
