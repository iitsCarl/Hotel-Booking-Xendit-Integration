<?php

/**
 * Prices shown in the currency of the visitor: what the pages say of the
 * currency of the prices and of the currency charged. Languages other than
 * French use the English text; existing texts are left untouched.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_CURRENCY_SHOWN' => [
            'en' => 'Prices in %1$s at an indicative rate: you pay in %2$s.',
            'fr' => 'Prix en %1$s à un taux indicatif : vous payez en %2$s.'
        ],
        'MR_CURRENCY_CHARGED' => [
            'en' => 'You pay in %1$s. About %2$s in %3$s, at an indicative rate.',
            'fr' => 'Vous payez en %1$s. Environ %2$s en %3$s, à un taux indicatif.'
        ],
        'MR_CURRENCY_CHARGED_ONLY' => [
            'en' => 'Amounts in %s, the currency you pay in.',
            'fr' => 'Montants en %s, la devise dans laquelle vous payez.'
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
