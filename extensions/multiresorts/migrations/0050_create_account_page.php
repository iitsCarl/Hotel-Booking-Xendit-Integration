<?php

/**
 * Create the "My account" page (model signup of DevCarl CMS: sign-up, log-in,
 * forgotten password, then the customer area) in every language, unless a
 * page already uses that model, and add it at the end of the main menu. Search
 * engines do not index it; the entry stays editable in the Menus module.
 */
return static function (\PDO $db): void {
    $model = 'signup';
    $exists = $db->prepare('SELECT 1 FROM pm_page WHERE page_model = :model LIMIT 1');
    $exists->execute([':model' => $model]);
    if ($exists->fetchColumn() !== false) {
        return;
    }
    $languages = $db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(\PDO::FETCH_ASSOC);
    if ($languages === []) {
        return;
    }

    $names = ['fr' => 'Mon compte', 'es' => 'Mi cuenta', 'it' => 'Il mio account', 'pt' => 'A minha conta', 'de' => 'Mein Konto', 'nl' => 'Mijn account', '*' => 'My account'];
    $aliases = ['fr' => 'mon-compte', 'es' => 'mi-cuenta', 'it' => 'il-mio-account', 'pt' => 'minha-conta', 'de' => 'mein-konto', 'nl' => 'mijn-account', '*' => 'my-account'];
    $aliasTaken = $db->prepare('SELECT 1 FROM pm_page WHERE lang = :lang AND alias = :alias LIMIT 1');
    $insert = $db->prepare(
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
        $insert->execute([
            ':id' => $pageId,
            ':lang' => (int) $language['id'],
            ':name' => $name,
            ':title' => $name,
            ':alias' => $alias,
            ':robots' => 'noindex,nofollow',
            ':text' => '',
            ':page_model' => $model,
            ':article_model' => '',
            ':rank' => $rank,
            ':add_date' => $now,
            ':edit_date' => $now
        ]);
        $pageNames[(int) $language['id']] = $name;
    }

    // At the end of the main menu.
    $menuRank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_menu')->fetchColumn();
    $menuId = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_menu')->fetchColumn();
    $menu = $db->prepare(
        'INSERT INTO pm_menu (id, lang, name, title, id_parent, item_type, id_item, url, main, footer, checked, `rank`)'
        . " VALUES (:id, :lang, :name, '', NULL, 'page', :page, '', 1, 0, 1, :rank)"
    );
    foreach ($pageNames as $lang => $name) {
        $menu->execute([':id' => $menuId, ':lang' => $lang, ':name' => $name, ':page' => $pageId, ':rank' => $menuRank]);
    }
};
