<?php

/**
 * Move the child prices of the former rate_child module into their rate
 * period, as a JSON list of age brackets. A child supplement of 0 used to mean
 * "the adult supplement", which is now an empty value.
 */
return static function (\PDO $db): void {
    $table = $db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pm_rate_child'");
    if ($table->fetchColumn() !== false) {
        $brackets = [];
        foreach ($db->query('SELECT id_rate, min_age, max_age, price FROM pm_rate_child ORDER BY id_rate, min_age')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $brackets[(int) $row['id_rate']][] = [
                'min' => (int) $row['min_age'],
                'max' => (int) $row['max_age'],
                'price' => number_format((float) $row['price'], 2, '.', '')
            ];
        }
        $update = $db->prepare('UPDATE pm_rate SET child_prices = :prices WHERE id = :id');
        foreach ($brackets as $rateId => $list) {
            $update->execute([':prices' => json_encode($list), ':id' => $rateId]);
        }
    }

    $db->exec('UPDATE pm_rate SET price_extra_child = NULL WHERE price_extra_child = 0');
};
