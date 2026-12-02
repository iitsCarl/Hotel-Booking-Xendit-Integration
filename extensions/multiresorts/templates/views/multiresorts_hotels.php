<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\SelectionSummary;
use DevCarl\Extensions\Multiresorts\Maps\MapView;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

ViewHelper::addSearchAssets();
$searchAction = (string) $myPage->path;
$searchDestinations = $destinations;
$searchFilters = $filters + ['themes' => $themes ?? []];
$available = $search->isValid()
    ? count(array_filter($hotels, static function ($hotel) use ($stayOffers) {
        return ($stayOffers[$hotel->id] ?? null) !== null;
    }))
    : count($hotels);
$hotelsMap = isset($map) ? MapView::hotels($hotels, $map, $search, $stayOffers) : null;
?>
<section id="page" class="mr-hotels">
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myPage->renderWidgets('main_before');
    ?>
    <div class="content section-padding">
        <div class="container">
            <?php if (trim(strip_tags((string) $myPage->text)) !== ''): ?>
                <div class="mr-intro mb-4"><?php echo $myPage->text; ?></div>
            <?php endif; ?>

            <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_search.php', false); ?>

            <div class="mr-results-bar">
            <p class="mr-results-count">
                <?php if ($search->isValid()): ?>
                    <strong><?php echo HtmlUtils::escape(sprintf($available > 1 ? ViewHelper::text('MR_N_HOTELS_AVAILABLE', '%d hotels available') : ViewHelper::text('MR_N_HOTEL_AVAILABLE', '%d hotel available'), $available)); ?></strong>
                    <span><?php echo HtmlUtils::escape(implode(' · ', [
                        ViewHelper::date($search->arrival, 'EEE d MMM') . ' → ' . ViewHelper::date($search->departure, 'EEE d MMM y'),
                        sprintf($search->nights() > 1 ? ViewHelper::text('MR_N_NIGHTS', '%d nights') : ViewHelper::text('MR_N_NIGHT', '%d night'), $search->nights()),
                        SelectionSummary::guests($search->adults, count($search->childrenAges))
                    ])); ?></span>
                <?php else: ?>
                    <?php echo HtmlUtils::escape(ViewHelper::text('MR_CHOOSE_DATES_HOTELS', 'Choose your dates to see the price of your stay in each hotel.')); ?>
                <?php endif; ?>
            </p>
            <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_hotels_map.php', false); ?>
            </div>
            <?php if (ViewHelper::currencyNote() !== ''): ?>
                <p class="mr-currency-note"><i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo HtmlUtils::escape(ViewHelper::currencyNote()); ?></p>
            <?php endif; ?>

            <?php if (empty($hotels)): ?>
                <p class="mr-empty"><?php echo HtmlUtils::escape(ViewHelper::text('MR_NO_HOTEL_FILTERS', 'No hotel matches these criteria.')); ?></p>
            <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($hotels as $hotel) {
                        require UrlUtils::getFromTemplate('views/partials/multiresorts_hotel_card.php', false);
                    } ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php $myPage->renderWidgets('main_after'); ?>
</section>
