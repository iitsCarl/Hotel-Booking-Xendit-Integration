<?php

/**
 * Themes of a hotel (beach, spa, family…): tags of the Tags module of DevCarl
 * CMS, as the legacy had them, offered as a filter on the hotels page. Front
 * texts of the filter; languages other than French use the English text.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_hotel', ':column' => 'tags']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_hotel ADD COLUMN `tags` varchar(250) NULL AFTER `facilities`');
    }

    $texts = [
        'MR_FILTER_THEME' => ['en' => 'Theme', 'fr' => 'Thème'],
        'MR_ALL_THEMES' => ['en' => 'All themes', 'fr' => 'Tous les thèmes'],
        'MR_THEMES' => ['en' => 'Themes', 'fr' => 'Thèmes']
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
