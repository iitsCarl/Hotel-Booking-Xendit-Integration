<?php

/**
 * Dates of an offer, for a promotion: the nights it applies to (every night
 * of the stay within) and the days it can be booked. Empty: no limit.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $after = 'free_cancellation_days';
    foreach (['stay_from', 'stay_until', 'book_from', 'book_until'] as $column) {
        $exists->execute([':table' => 'pm_rate_plan', ':column' => $column]);
        if ($exists->fetchColumn() === false) {
            $db->exec('ALTER TABLE pm_rate_plan ADD COLUMN `' . $column . '` int NULL AFTER `' . $after . '`');
        }
        $after = $column;
    }
};
