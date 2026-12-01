<?php

/**
 * Add the Hotels and Destinations pages to the main menu, right after the
 * home page, unless the menu already links to them. The entries stay
 * editable in the Menus module.
 */
return static function (\PDO $db): void {
    $pages = $db->query(
        "SELECT id, lang, name FROM pm_page WHERE page_model IN ('multiresorts_hotels', 'multiresorts_destinations')"
        . " ORDER BY FIELD(page_model, 'multiresorts_hotels', 'multiresorts_destinations'), lang"
    )->fetchAll(\PDO::FETCH_ASSOC);
    $names = [];
    foreach ($pages as $page) {
        $names[(int) $page['id']][(int) $page['lang']] = (string) $page['name'];
    }
    if ($names === []) {
        return;
    }

    $linked = $db->prepare("SELECT 1 FROM pm_menu WHERE item_type = 'page' AND id_item = :page LIMIT 1");
    $missing = [];
    foreach (array_keys($names) as $pageId) {
        $linked->execute([':page' => $pageId]);
        if ($linked->fetchColumn() === false) {
            $missing[] = $pageId;
        }
    }
    if ($missing === []) {
        return;
    }

    // After the home page entry, or at the end of the main menu.
    $homeRank = $db->query(
        "SELECT MIN(m.`rank`) FROM pm_menu m JOIN pm_page p ON p.id = m.id_item AND p.home = 1"
        . " WHERE m.item_type = 'page' AND m.main = 1 AND m.id_parent IS NULL"
    )->fetchColumn();
    if ($homeRank === null || $homeRank === false) {
        $homeRank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) FROM pm_menu')->fetchColumn();
    }
    $homeRank = (int) $homeRank;
    $shift = $db->prepare('UPDATE pm_menu SET `rank` = `rank` + :shift WHERE `rank` > :home');
    $shift->execute([':shift' => count($missing), ':home' => $homeRank]);

    $languages = array_map('intval', $db->query('SELECT id FROM pm_lang')->fetchAll(\PDO::FETCH_COLUMN));
    $insert = $db->prepare(
        'INSERT INTO pm_menu (id, lang, name, title, id_parent, item_type, id_item, url, main, footer, checked, `rank`)'
        . " VALUES (:id, :lang, :name, '', NULL, 'page', :page, '', 1, 0, 1, :rank)"
    );
    foreach ($missing as $index => $pageId) {
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_menu')->fetchColumn();
        $fallback = (string) reset($names[$pageId]);
        foreach ($languages as $lang) {
            $insert->execute([
                ':id' => $id,
                ':lang' => $lang,
                ':name' => $names[$pageId][$lang] ?? $fallback,
                ':page' => $pageId,
                ':rank' => $homeRank + $index + 1
            ]);
        }
    }
};
