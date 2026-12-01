<?php

/**
 * Video of a destination and of a hotel (YouTube or Vimeo address, in each
 * language), and the front texts of its player. Languages other than French
 * use the English text; existing texts are left untouched.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    foreach (['pm_destination' => 'text', 'pm_hotel' => 'text'] as $table => $after) {
        $exists->execute([':table' => $table, ':column' => 'video']);
        if ($exists->fetchColumn() === false) {
            $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN `video` varchar(250) NULL AFTER `' . $after . '`');
        }
    }

    $texts = [
        'MR_PLAY_VIDEO' => ['en' => 'Play the video', 'fr' => 'Lire la vidéo'],
        'MR_VIDEO_NOTICE' => ['en' => 'The video is loaded from %s when you play it.', 'fr' => 'La vidéo est chargée depuis %s lorsque vous la lancez.']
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
