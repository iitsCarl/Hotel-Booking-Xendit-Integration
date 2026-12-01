<?php

/**
 * Widgets of the extension: their front texts, and on the home page the stay
 * search, then the featured hotels, first in main_before (under the
 * slideshow). A widget is added only when none of its type exists; the other
 * widgets are left untouched. Languages other than French use the English
 * text.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_SEE_ALL_HOTELS' => ['en' => 'See all our hotels', 'fr' => 'Voir tous nos hôtels'],
        'MR_SEE_ALL_DESTINATIONS' => ['en' => 'See all destinations', 'fr' => 'Voir toutes les destinations'],
        'MR_SEE_ALL_ROOMS' => ['en' => 'See all rooms', 'fr' => 'Voir toutes les chambres'],
        'MR_N_HOTEL' => ['en' => '%d hotel', 'fr' => '%d hôtel'],
        'MR_N_HOTELS' => ['en' => '%d hotels', 'fr' => '%d hôtels'],
        'MR_PREVIOUS' => ['en' => 'Previous', 'fr' => 'Précédent'],
        'MR_NEXT' => ['en' => 'Next', 'fr' => 'Suivant']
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

    $home = (int) $db->query('SELECT id FROM pm_page WHERE home = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($home <= 0) {
        return;
    }
    $widgets = [
        'multiresorts_search' => [
            'showtitle' => 0,
            'en' => ['Find your stay', ''],
            'fr' => ['Trouvez votre séjour', '']
        ],
        'multiresorts_featured_hotels' => [
            'showtitle' => 1,
            'en' => ['Our favourite places to stay', 'Our hotels'],
            'fr' => ['Nos adresses coup de cœur', 'Nos hôtels']
        ]
    ];
    // Before the widgets already there, in this order.
    $rank = (int) $db->query('SELECT COALESCE(MIN(`rank`), 0) FROM pm_widget')->fetchColumn() - count($widgets);
    $found = $db->prepare('SELECT 1 FROM pm_widget WHERE type = :type LIMIT 1');
    $insertWidget = $db->prepare(
        'INSERT INTO pm_widget (id, lang, title, subtitle, showtitle, pos, allpages, pages, type, class, content, checked, `rank`)'
        . " VALUES (:id, :lang, :title, :subtitle, :showtitle, 'main_before', 0, :pages, :type, '', '', 1, :rank)"
    );
    foreach ($widgets as $type => $widget) {
        $found->execute([':type' => $type]);
        if ($found->fetchColumn() === false) {
            $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_widget')->fetchColumn();
            foreach ($languages as $language) {
                $tag = strtolower(substr((string) $language['tag'], 0, 2));
                [$title, $subtitle] = $widget[$tag] ?? $widget['en'];
                $insertWidget->execute([
                    ':id' => $id,
                    ':lang' => (int) $language['id'],
                    ':title' => $title,
                    ':subtitle' => $subtitle,
                    ':showtitle' => $widget['showtitle'],
                    ':pages' => (string) $home,
                    ':type' => $type,
                    ':rank' => $rank
                ]);
            }
        }
        $rank++;
    }
};
