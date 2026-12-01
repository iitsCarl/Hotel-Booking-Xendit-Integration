<?php

/**
 * Create the Hotels and Destinations pages in every language, unless a page
 * already uses their model. Their names, aliases and place in the menus stay
 * editable in the Pages module.
 */
return static function (\PDO $db): void {
    $pages = [
        [
            'page_model' => 'multiresorts_hotels',
            'article_model' => 'multiresorts_hotel',
            'name' => ['fr' => 'Hôtels', 'es' => 'Hoteles', 'it' => 'Hotel', 'pt' => 'Hotéis', '*' => 'Hotels'],
            'alias' => ['*' => 'hotels']
        ],
        [
            'page_model' => 'multiresorts_destinations',
            'article_model' => 'multiresorts_destination',
            'name' => ['es' => 'Destinos', 'it' => 'Destinazioni', 'pt' => 'Destinos', 'de' => 'Reiseziele', '*' => 'Destinations'],
            'alias' => ['es' => 'destinos', 'it' => 'destinazioni', 'pt' => 'destinos', 'de' => 'reiseziele', '*' => 'destinations']
        ]
    ];

    $languages = $db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(\PDO::FETCH_ASSOC);
    if ($languages === []) {
        return;
    }

    $exists = $db->prepare('SELECT 1 FROM pm_page WHERE page_model = :model LIMIT 1');
    $aliasTaken = $db->prepare('SELECT 1 FROM pm_page WHERE lang = :lang AND alias = :alias LIMIT 1');
    $insert = $db->prepare(
        'INSERT INTO pm_page (id, lang, name, title, alias, robots, text, page_model, article_model, home, checked, `rank`, add_date, edit_date, `system`)
         VALUES (:id, :lang, :name, :title, :alias, :robots, :text, :page_model, :article_model, 0, 1, :rank, :add_date, :edit_date, 0)'
    );
    $now = time();

    foreach ($pages as $page) {
        $exists->execute([':model' => $page['page_model']]);
        if ($exists->fetchColumn() !== false) {
            continue;
        }

        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_page')->fetchColumn();
        $rank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_page')->fetchColumn();

        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $name = $page['name'][$tag] ?? $page['name']['*'];
            $baseAlias = $page['alias'][$tag] ?? $page['alias']['*'];
            $alias = $baseAlias;
            for ($suffix = 2; ; $suffix++) {
                $aliasTaken->execute([':lang' => (int) $language['id'], ':alias' => $alias]);
                if ($aliasTaken->fetchColumn() === false) {
                    break;
                }
                $alias = $baseAlias . '-' . $suffix;
            }

            $insert->execute([
                ':id' => $id,
                ':lang' => (int) $language['id'],
                ':name' => $name,
                ':title' => $name,
                ':alias' => $alias,
                ':robots' => 'index,follow',
                ':text' => '',
                ':page_model' => $page['page_model'],
                ':article_model' => $page['article_model'],
                ':rank' => $rank,
                ':add_date' => $now,
                ':edit_date' => $now
            ]);
        }
    }
};
