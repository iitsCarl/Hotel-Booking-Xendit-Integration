<?php

/**
 * Create the Booking page in every language, unless a page already uses its
 * model. It holds the stay being booked, the guest details and the booking
 * confirmation; search engines do not index it.
 */
return static function (\PDO $db): void {
    $model = 'multiresorts_booking';
    $exists = $db->prepare('SELECT 1 FROM pm_page WHERE page_model = :model LIMIT 1');
    $exists->execute([':model' => $model]);
    if ($exists->fetchColumn() !== false) {
        return;
    }

    $names = ['fr' => 'Réservation', 'es' => 'Reserva', 'it' => 'Prenotazione', 'pt' => 'Reserva', 'de' => 'Buchung', '*' => 'Booking'];
    $aliases = ['fr' => 'reservation', 'es' => 'reserva', 'it' => 'prenotazione', 'pt' => 'reserva', 'de' => 'buchung', '*' => 'booking'];
    $languages = $db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(\PDO::FETCH_ASSOC);
    if ($languages === []) {
        return;
    }

    $aliasTaken = $db->prepare('SELECT 1 FROM pm_page WHERE lang = :lang AND alias = :alias LIMIT 1');
    $insert = $db->prepare(
        'INSERT INTO pm_page (id, lang, name, title, alias, robots, text, page_model, article_model, home, checked, `rank`, add_date, edit_date, `system`)
         VALUES (:id, :lang, :name, :title, :alias, :robots, :text, :page_model, :article_model, 0, 1, :rank, :add_date, :edit_date, 0)'
    );
    $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_page')->fetchColumn();
    $rank = (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_page')->fetchColumn();
    $now = time();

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
            ':id' => $id,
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
    }
};
