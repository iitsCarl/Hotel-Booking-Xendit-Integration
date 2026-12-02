<?php

use DevCarl\Extensions\Multiresorts\Demo\DemoMedia;
use DevCarl\Extensions\Multiresorts\Demo\DemoSite;

/**
 * The demo again, now with the class suffix of its home widgets (mt-5) and
 * the name, address and phone numbers of its company in config/config.php.
 * Both only on the demo (its home page still holds the demo text), and only
 * where the site has nothing of its own (src/Demo/DemoSite.php, values in
 * demo/site.php).
 */
return static function (\PDO $db): void {
    $extension = dirname(__DIR__);
    $media = new DemoMedia($db, dirname($extension, 2), $extension . '/demo/photos');
    $site = new DemoSite($db, $media, require $extension . '/demo/site.php');
    $site->install();
    $site->contact(dirname($extension, 2));
};
