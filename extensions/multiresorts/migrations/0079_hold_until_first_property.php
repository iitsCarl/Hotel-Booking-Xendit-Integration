<?php

use DevCarl\Extensions\Multiresorts\Setup\WaitingContent;

/**
 * Installed for the first time on a site that has its own content (its home
 * page is no longer the sample of DevCarl CMS), the extension stays out of
 * sight until a property is published: its pages, with their entries of the
 * menus, and its widgets are not published (src/Setup/WaitingContent.php),
 * then come back with the first property. A new site, and a site updating
 * the extension, change nothing.
 */
return static function (\PDO $db): void {
    WaitingContent::hold($db);
};
