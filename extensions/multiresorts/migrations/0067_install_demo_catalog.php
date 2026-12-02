<?php

use DevCarl\Extensions\Multiresorts\Demo\DemoCatalog;
use DevCarl\Extensions\Multiresorts\Demo\DemoMedia;

/**
 * The catalogue of the demo on a site without any hotel nor destination
 * (src/Demo/DemoCatalog.php, data in demo/catalog.json, photos under CC0 in
 * demo/photos): a new site opens on hotels to book, which it then edits,
 * unpublishes or deletes. A site with a catalogue keeps its own.
 */
return static function (\PDO $db): void {
    $extension = dirname(__DIR__);
    $file = $extension . '/demo/catalog.json';
    $catalog = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($catalog)) {
        return;
    }
    $media = new DemoMedia($db, dirname($extension, 2), $extension . '/demo/photos');
    (new DemoCatalog($db, $media, $catalog))->install();
};
