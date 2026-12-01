<?php

/**
 * Occupancy pricing of the hotel, inherited by its rooms and rate periods.
 */
return static function (\PDO $db): void {
    $columns = [
        'pricing_people' => 'int NULL',
        'pricing_extra_adult' => 'decimal(10,2) NULL',
        'pricing_extra_child' => 'decimal(10,2) NULL',
        'pricing_children' => 'text NULL'
    ];
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $missing = [];
    foreach ($columns as $column => $definition) {
        $exists->execute([':table' => 'pm_hotel', ':column' => $column]);
        if ($exists->fetchColumn() === false) {
            $missing[] = "ADD COLUMN `{$column}` {$definition}";
        }
    }
    if ($missing !== []) {
        $db->exec('ALTER TABLE pm_hotel ' . implode(', ', $missing));
    }
};
