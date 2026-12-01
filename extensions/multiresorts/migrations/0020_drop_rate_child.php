<?php

/**
 * The child prices now belong to the hotel, the room or the rate period.
 */
return static function (\PDO $db): void {
    $db->exec('DROP TABLE IF EXISTS pm_rate_child');
};
