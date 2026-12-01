<?php

/**
 * Restriction rules left empty now inherit from a less specific restriction:
 * an empty value is stored as NULL, while "no closed day" is an empty list
 * and "stop sell off" is 0.
 */
return static function (\PDO $db): void {
    $db->exec(
        "UPDATE pm_restriction SET"
        . " closed_arrival = NULLIF(closed_arrival, ''),"
        . " closed_departure = NULLIF(closed_departure, ''),"
        . " stop_sell = NULLIF(stop_sell, '')"
    );
};
