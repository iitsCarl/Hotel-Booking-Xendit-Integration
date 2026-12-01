<?php

/**
 * Promo codes (module Promo codes): a percentage or an amount off the rooms,
 * for a hotel and some rooms or all, between dates of booking and of stay
 * (midnight UTC), with a number of nights, an amount, a number of uses and
 * once per guest. A booking keeps its code and the amount taken off.
 */
return static function (\PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS pm_coupon(
    `id` int NOT NULL AUTO_INCREMENT,
    `title` varchar(250),
    `code` varchar(50) NOT NULL,
    `id_hotel` int,
    `rooms` varchar(250),
    `discount_type` varchar(10) NOT NULL DEFAULT 'percent',
    `value` decimal(10,2) NOT NULL DEFAULT 0,
    `valid_from` int,
    `valid_until` int,
    `stay_from` int,
    `stay_until` int,
    `min_nights` int,
    `min_amount` decimal(10,2),
    `max_uses` int,
    `once_per_guest` varchar(1),
    `checked` int DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `coupon_code` (`code`)
) ENGINE=INNODB DEFAULT CHARSET=utf8mb4
SQL);

    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    foreach ([
        'id_coupon' => 'ADD COLUMN `id_coupon` int NULL AFTER `extras_amount`, ADD KEY `booking_coupon` (`id_coupon`)',
        'coupon_code' => 'ADD COLUMN `coupon_code` varchar(50) NULL AFTER `id_coupon`',
        'discount_amount' => 'ADD COLUMN `discount_amount` decimal(10,2) NOT NULL DEFAULT 0 AFTER `coupon_code`'
    ] as $column => $definition) {
        $exists->execute([':table' => 'pm_booking', ':column' => $column]);
        if ($exists->fetchColumn() === false) {
            $db->exec('ALTER TABLE pm_booking ' . $definition);
        }
    }

    $texts = [
        'MR_COUPON' => ['en' => 'Promo code', 'fr' => 'Code promo'],
        'MR_COUPON_APPLY' => ['en' => 'Apply', 'fr' => 'Appliquer'],
        'MR_COUPON_REMOVE' => ['en' => 'Remove', 'fr' => 'Retirer'],
        'MR_COUPON_DISCOUNT' => ['en' => 'Code %s', 'fr' => 'Code %s'],
        'MR_COUPON_UNKNOWN' => ['en' => 'This promo code does not exist.', 'fr' => 'Ce code promo n’existe pas.'],
        'MR_COUPON_NOT_YET' => ['en' => 'This promo code cannot be used yet.', 'fr' => 'Ce code promo n’est pas encore valable.'],
        'MR_COUPON_EXPIRED' => ['en' => 'This promo code has expired.', 'fr' => 'Ce code promo a expiré.'],
        'MR_COUPON_OTHER_HOTEL' => ['en' => 'This promo code is for another hotel.', 'fr' => 'Ce code promo concerne un autre hôtel.'],
        'MR_COUPON_OTHER_ROOMS' => ['en' => 'This promo code is for other rooms.', 'fr' => 'Ce code promo concerne d’autres chambres.'],
        'MR_COUPON_STAY' => ['en' => 'This promo code is for other dates of stay.', 'fr' => 'Ce code promo concerne d’autres dates de séjour.'],
        'MR_COUPON_MIN_NIGHTS' => ['en' => 'This promo code asks for a longer stay.', 'fr' => 'Ce code promo demande un séjour plus long.'],
        'MR_COUPON_MIN_AMOUNT' => ['en' => 'This promo code asks for a larger amount.', 'fr' => 'Ce code promo demande un montant plus élevé.'],
        'MR_COUPON_USED_UP' => ['en' => 'This promo code has been used up.', 'fr' => 'Ce code promo a atteint son nombre d’utilisations.'],
        'MR_COUPON_ALREADY_USED' => ['en' => 'You have already used this promo code.', 'fr' => 'Vous avez déjà utilisé ce code promo.'],
        'MR_COUPON_APPLIED' => ['en' => 'The promo code has been applied.', 'fr' => 'Le code promo a été appliqué.']
    ];
    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    $textExists = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $textExists->execute([':name' => $name]);
        if ($textExists->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }
};
