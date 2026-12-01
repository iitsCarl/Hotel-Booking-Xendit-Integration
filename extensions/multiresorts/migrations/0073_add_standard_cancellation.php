<?php

/**
 * Free cancellation of the standard rate: a setting of the site that each
 * hotel may replace (pm_hotel.standard_cancellation, empty to follow the
 * site; see src/Pricing/StandardTerms.php). The offers keep their own terms.
 */
return static function (\PDO $db): void {
    $exists = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $exists->execute([':table' => 'pm_hotel', ':column' => 'standard_cancellation']);
    if ($exists->fetchColumn() === false) {
        $db->exec('ALTER TABLE pm_hotel ADD COLUMN `standard_cancellation` varchar(4) NULL AFTER `availability_requests`');
    }
};
