<?php

/**
 * Note of the activities of a hotel page and of the Activities page when
 * some of them may be booked alone. An existing text is left untouched;
 * other languages use the English text.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_ACTIVITIES_BOOK_NOTE' => [
            'en' => 'Add the activities to your stay at the options step, or book them on their own from their page.',
            'fr' => 'Ajoutez les activités à votre séjour à l’étape des options, ou réservez-les seules depuis leur page.'
        ]
    ];
    $languages = $db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(\PDO::FETCH_ASSOC);
    $found = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $found->execute([':name' => $name]);
        if ($languages === [] || $found->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }
};
