<?php

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\SearchRequest;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Widgets\WidgetData;

debug_backtrace() || die('Direct access not permitted');

/**
 * Stay search of the Widgets module: destination, dates and guests, without
 * the filters of the hotels page. First widget of main_before under the
 * slideshow of the home page, it overlaps the bottom of the pictures
 * (multiresorts.css). With a single hotel, it leads to its rooms. A theme may
 * replace this file.
 *
 * @var \DevCarl\Models\Widget $widget
 * @var \PDO $db
 */
$searchData = (new WidgetData($db))->search();
if ($searchData === null) {
    return;
}
$search = SearchRequest::fromQuery([], Stay::today());
$searchAction = $searchData['action'];
$searchDestinations = $searchData['destinations'];
$searchFilters = null;
$searchCalendar = null;
$searchKey = 'widget-' . (int) $widget->id;
$searchAutosubmit = false;
$searchClass = 'mr-search--widget';
$searchWide = in_array($widget->pos, ['main_before', 'main_after'], true);
?>
<div class="mr-widget-search<?php echo $searchWide ? ' container' : ''; ?>">
    <?php include UrlUtils::getFromTemplate('views/partials/multiresorts_search.php', false); ?>
</div>
