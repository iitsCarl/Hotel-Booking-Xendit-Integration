<?php

use DevCarl\Extensions\Multiresorts\Demo\DemoMedia;
use DevCarl\Extensions\Multiresorts\Demo\DemoSite;

/**
 * A hotel website in place of the samples of DevCarl CMS: slides of hotels,
 * blocks of the home page, text of the footer, travel articles in the blog,
 * the sample page out of the menu (src/Demo/DemoSite.php, content in
 * demo/site.php, photos under CC0 in demo/photos). Only the samples left as
 * installed are replaced; content changed by the site is never touched.
 */
return static function (\PDO $db): void {
    $extension = dirname(__DIR__);
    $media = new DemoMedia($db, dirname($extension, 2), $extension . '/demo/photos');
    (new DemoSite($db, $media, require $extension . '/demo/site.php'))->install();
};
