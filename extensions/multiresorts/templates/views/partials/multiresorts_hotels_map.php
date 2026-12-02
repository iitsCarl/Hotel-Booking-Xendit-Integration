<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Maps\MapView;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Button "Show on map" and the map of the hotels of a list, closed until the
 * visitor opens it: nothing is asked of the provider of the tiles before. A
 * theme may replace this file.
 *
 * @var array<string,mixed>|null $hotelsMap See MapView::hotels().
 */
if (empty($hotelsMap)) {
    return;
}
MapView::addScript();
$mapShow = ViewHelper::text('MR_SHOW_MAP', 'Show on map');
?>
<button type="button" class="mr-map-toggle" aria-expanded="false" aria-controls="mr-hotels-map"
        data-mr-map-toggle data-show="<?php echo HtmlUtils::escape($mapShow); ?>" data-hide="<?php echo HtmlUtils::escape(ViewHelper::text('MR_HIDE_MAP', 'Hide the map')); ?>">
    <i class="fa-light fa-fw fa-map-location-dot" aria-hidden="true"></i> <span><?php echo HtmlUtils::escape($mapShow); ?></span>
</button>
<div id="mr-hotels-map" class="mr-map-canvas mr-map-canvas--hotels" role="region" aria-label="<?php echo HtmlUtils::escape(ViewHelper::text('MR_MAP_OF_HOTELS', 'Map of the hotels')); ?>"
     data-mr-map="toggle" data-mr-map-data="mr-hotels-map-data" hidden></div>
<script type="application/json" id="mr-hotels-map-data"><?php echo MapView::json($hotelsMap); ?></script>
