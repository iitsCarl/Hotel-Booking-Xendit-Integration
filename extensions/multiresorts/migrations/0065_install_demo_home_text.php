<?php

use Pandao\Extensions\Multiresorts\Demo\DemoMedia;
use Pandao\Extensions\Multiresorts\Demo\DemoSite;

/**
 * The demo content again, now with the text of the home page ("Create and
 * manage your own website" in Pandao CMS) and its title and description for
 * search engines. What 0064 replaced is left as it is: only the samples
 * still installed are replaced.
 */
return static function (\PDO $db): void {
    $extension = dirname(__DIR__);
    $media = new DemoMedia($db, dirname($extension, 2), $extension . '/demo/photos');
    (new DemoSite($db, $media, require $extension . '/demo/site.php'))->install();
};
