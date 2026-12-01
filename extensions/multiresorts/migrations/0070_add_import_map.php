<?php

/**
 * Map of the ids of a legacy Panda Multi Resorts site imported into this one
 * (src/Import/Legacy): table of the old site, id there, id here. It keeps the
 * links between the imported items and makes the import replayable.
 */
return static function (\PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS pm_import_map (
        `source` varchar(40) NOT NULL,
        `legacy_id` int NOT NULL,
        `new_id` int NOT NULL,
        PRIMARY KEY (`source`, `legacy_id`)
    ) ENGINE=INNODB DEFAULT CHARSET=utf8mb4');
};
