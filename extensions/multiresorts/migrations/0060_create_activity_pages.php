<?php

use DevCarl\Common\Utils\StrUtils;

/**
 * Pages of the activities: an alias for each activity that has none (from its
 * title, unique in its language), the Activities page in every language
 * unless a page already uses its model, an entry of the main menu after the
 * Destinations when activities are already published, and the front texts.
 * Existing aliases, pages and menu entries are left untouched.
 */
return static function (\PDO $db): void {
    $slug = static function (string $title): string {
        if (class_exists(StrUtils::class)) {
            $alias = (string) StrUtils::textFormat($title);
        } else {
            $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) : $title;
            $alias = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        }

        return substr(trim($alias, '-'), 0, 90);
    };

    // An alias for each activity without one.
    $taken = $db->prepare('SELECT 1 FROM pm_hotel_activity WHERE lang = :lang AND alias = :alias AND id <> :id LIMIT 1');
    $setAlias = $db->prepare("UPDATE pm_hotel_activity SET alias = :alias WHERE id = :id AND lang = :lang AND (alias IS NULL OR alias = '')");
    foreach ($db->query("SELECT id, lang, title FROM pm_hotel_activity WHERE alias IS NULL OR alias = ''")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
        $base = $slug((string) $row['title']);
        if ($base === '') {
            $base = 'activity-' . (int) $row['id'];
        }
        $alias = $base;
        for ($suffix = 2; ; $suffix++) {
            $taken->execute([':lang' => (int) $row['lang'], ':alias' => $alias, ':id' => (int) $row['id']]);
            if ($taken->fetchColumn() === false) {
                break;
            }
            $alias = $base . '-' . $suffix;
        }
        $setAlias->execute([':alias' => $alias, ':id' => (int) $row['id'], ':lang' => (int) $row['lang']]);
    }

    $languages = $db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(\PDO::FETCH_ASSOC);
    if ($languages === []) {
        return;
    }

    $texts = [
        'MR_ACTIVITY_GROUP' => ['en' => 'Up to %d participants', 'fr' => 'Jusqu’à %d participants'],
        'MR_PER_PERSON' => ['en' => 'per person', 'fr' => 'par personne'],
        'MR_NO_ACTIVITY' => ['en' => 'No activity is offered yet.', 'fr' => 'Aucune activité n’est encore proposée.'],
        'MR_ACTIVITY_WITH_STAY' => [
            'en' => 'The activities are booked with a stay: choose your dates and rooms, then add them at the options step.',
            'fr' => 'Les activités se réservent avec un séjour : choisissez vos dates et vos chambres, puis ajoutez-les à l’étape des options.'
        ],
        'MR_NEXT_SESSIONS' => ['en' => 'Next sessions', 'fr' => 'Prochaines sessions'],
        'MR_NO_SESSION' => ['en' => 'No session is planned in the coming weeks.', 'fr' => 'Aucune session n’est prévue dans les semaines à venir.'],
        'MR_ACTIVITY_CHILD_PRICE' => ['en' => 'Children: %s', 'fr' => 'Enfants : %s'],
        'MR_BOOK_STAY_AT' => ['en' => 'Book a stay at %s', 'fr' => 'Réserver un séjour : %s'],
        'MR_CHOOSE_HOTEL' => ['en' => 'Choose your hotel', 'fr' => 'Choisir votre hôtel'],
        'MR_MEETING_POINT_MAP' => ['en' => 'Meeting point on the map', 'fr' => 'Point de rendez-vous sur la carte']
    ];
    $exists = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insertText = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $exists->execute([':name' => $name]);
        if ($exists->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insertText->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }

    // The Activities page.
    $model = 'multiresorts_activities';
    $page = $db->prepare('SELECT 1 FROM pm_page WHERE page_model = :model LIMIT 1');
    $page->execute([':model' => $model]);
    if ($page->fetchColumn() !== false) {
        return;
    }
    $names = ['fr' => 'Activités', 'es' => 'Actividades', 'it' => 'Attività', 'pt' => 'Atividades', 'de' => 'Aktivitäten', '*' => 'Activities'];
    $aliases = ['fr' => 'activites', 'es' => 'actividades', 'it' => 'attivita', 'pt' => 'atividades', 'de' => 'aktivitaeten', '*' => 'activities'];
    $aliasTaken = $db->prepare('SELECT 1 FROM pm_page WHERE lang = :lang AND alias = :alias LIMIT 1');
    $insertPage = $db->prepare(
        'INSERT INTO pm_page (id, lang, name, title, alias, robots, text, page_model, article_model, home, checked, `rank`, add_date, edit_date, `system`)
         VALUES (:id, :lang, :name, :title, :alias, :robots, :text, :page_model, :article_model, 0, 1, :rank, :add_date, :edit_date, 0)'
    );
    $pageId = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_page')->fetchColumn();
    $rank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_page')->fetchColumn();
    $now = time();
    $pageNames = [];
    foreach ($languages as $language) {
        $tag = strtolower(substr((string) $language['tag'], 0, 2));
        $name = $names[$tag] ?? $names['*'];
        $baseAlias = $aliases[$tag] ?? $aliases['*'];
        $alias = $baseAlias;
        for ($suffix = 2; ; $suffix++) {
            $aliasTaken->execute([':lang' => (int) $language['id'], ':alias' => $alias]);
            if ($aliasTaken->fetchColumn() === false) {
                break;
            }
            $alias = $baseAlias . '-' . $suffix;
        }
        $insertPage->execute([
            ':id' => $pageId,
            ':lang' => (int) $language['id'],
            ':name' => $name,
            ':title' => $name,
            ':alias' => $alias,
            ':robots' => 'index,follow',
            ':text' => '',
            ':page_model' => $model,
            ':article_model' => 'multiresorts_activity',
            ':rank' => $rank,
            ':add_date' => $now,
            ':edit_date' => $now
        ]);
        $pageNames[(int) $language['id']] = $name;
    }

    // In the main menu, after the Destinations, only for a site that has activities.
    if ($db->query('SELECT 1 FROM pm_hotel_activity WHERE checked = 1 LIMIT 1')->fetchColumn() === false) {
        return;
    }
    $destinations = $db->query(
        "SELECT m.`rank` FROM pm_menu m INNER JOIN pm_page p ON p.id = m.id_item AND p.lang = m.lang"
        . " WHERE m.item_type = 'page' AND m.main = 1 AND p.page_model = 'multiresorts_destinations' ORDER BY m.id LIMIT 1"
    )->fetchColumn();
    $menuRank = $destinations !== false ? (int) $destinations : (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_menu')->fetchColumn();
    $menuId = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_menu')->fetchColumn();
    $menu = $db->prepare(
        'INSERT INTO pm_menu (id, lang, name, title, id_parent, item_type, id_item, url, main, footer, checked, `rank`)'
        . " VALUES (:id, :lang, :name, '', NULL, 'page', :page, '', 1, 0, 1, :rank)"
    );
    foreach ($pageNames as $lang => $name) {
        $menu->execute([':id' => $menuId, ':lang' => $lang, ':name' => $name, ':page' => $pageId, ':rank' => $menuRank]);
    }
};
