<?php

use Pandao\Extensions\Multiresorts\Demo\DemoBranding;

/**
 * The brand of the demo ("Multi Resorts.", demo/branding) in place of the
 * placeholder logo of Pandao CMS, unless the site already has its own images
 * of brand (src/Demo/DemoBranding.php).
 */
return static function (\PDO $db): void {
    $extension = dirname(__DIR__);
    DemoBranding::install(dirname($extension, 2), $extension . '/demo/branding');
};
