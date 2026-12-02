<?php

use DevCarl\Extensions\Multiresorts\Setup\EditionSite;

/**
 * The site in the words of the edition (src/Setup/EditionSite.php): Panda Resort names the page of the hotels
 * Rooms, where it shows its property, leaves the Destinations page out of sight and features its rooms on the home
 * page. A site of Multi Resorts changes nothing.
 */
return static function (\PDO $db): void {
    EditionSite::sync($db);
};
