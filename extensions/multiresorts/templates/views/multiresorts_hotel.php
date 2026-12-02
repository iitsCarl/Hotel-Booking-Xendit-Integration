<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Maps\HotelMap;
use DevCarl\Extensions\Multiresorts\Maps\MapView;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

ViewHelper::addSearchAssets();

/** @var \DevCarl\Extensions\Multiresorts\Models\Hotel $myItem */
$hotel = $myItem;
$search = $search ?? null;
$selection = $selection ?? null;
$bookingPath = $bookingPath ?? '';
$website = ViewHelper::website($hotel->web);
$hasMap = HotelMap::located($hotel->lat, $hotel->lng);
$mapLink = $hasMap
    ? 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string) $hotel->lat) . '&mlon=' . rawurlencode((string) $hotel->lng)
        . '#map=15/' . rawurlencode((string) $hotel->lat) . '/' . rawurlencode((string) $hotel->lng)
    : '';
$hotelMap = isset($map) ? MapView::hotel($hotel, $map) : null;
if ($hotelMap !== null) {
    MapView::addScript();
}
$gallery = [];
foreach ($hotel->images as $image) {
    $big = ViewHelper::imageUrl('hotel', $image, 'big');
    $medium = ViewHelper::imageUrl('hotel', $image, 'medium');
    if ($big !== '' || $medium !== '') {
        $gallery[] = ['big' => $big !== '' ? $big : $medium, 'medium' => $medium !== '' ? $medium : $big, 'label' => (string) $image['label']];
    }
}
$searchAction = ($hotel->path !== '' ? $hotel->path : (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)) . '#rooms';
$t = static function (string $key, string $fallback): string {
    return HtmlUtils::escape(ViewHelper::text($key, $fallback));
};
// On the Rooms page of Panda Resort, the hotel is the page itself: the header is that of the page, without a level
// under it in the breadcrumb, nor the photo that opens the gallery just below; the title of the page does not name
// the hotel for the search engines, its content does.
$isPage = !empty($hotelIsPage);
$hotelScope = ' itemscope itemtype="https://schema.org/Hotel"';
?>
<article id="page" class="mr-hotel"<?php echo $isPage ? '' : $hotelScope; ?>>
    <?php
    if ($isPage) {
        unset($myItem);
    }
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myItem = $hotel;
    $myPage->renderWidgets('main_before');
    ?>
    <div class="content"<?php echo $isPage ? $hotelScope : ''; ?>>
        <?php if ($isPage): ?>
            <meta itemprop="name" content="<?php echo HtmlUtils::escape($hotel->title); ?>">
        <?php endif; ?>
        <div class="container mr-hotel__top">
            <?php if (($bookingNotice ?? null) !== null): ?>
                <div class="alert alert-warning" role="alert"><?php echo $t($bookingNotice, $bookingNotice); ?></div>
            <?php endif; ?>

            <?php if ($gallery !== []): ?>
                <div class="mr-gallery-hero mr-gallery-hero--<?php echo min(5, count($gallery)); ?>" data-mr-gallery>
                    <?php foreach ($gallery as $index => $picture): ?>
                        <a class="mr-gallery-hero__item<?php echo $index >= 5 ? ' d-none' : ''; ?>" href="<?php echo HtmlUtils::url($picture['big']); ?>" title="<?php echo HtmlUtils::escape($picture['label']); ?>">
                            <?php if ($index < 5): ?>
                                <img src="<?php echo HtmlUtils::url($index === 0 ? $picture['big'] : $picture['medium']); ?>" alt="<?php echo HtmlUtils::escape($picture['label'] !== '' ? $picture['label'] : $hotel->title); ?>"<?php echo $index === 0 ? ' fetchpriority="high"' : ' loading="lazy"'; ?> decoding="async">
                            <?php endif; ?>
                            <?php if ($index === 4 && count($gallery) > 5): ?>
                                <span class="mr-gallery-hero__more">+<?php echo count($gallery) - 5; ?> <i class="fa-light fa-images" aria-hidden="true"></i></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="row g-4 g-lg-5">
                <div class="col-lg-8">
                    <div class="mr-hotel__intro">
                        <?php echo ViewHelper::stars($hotel->stars); ?>
                        <?php echo ($reviews ?? null) !== null ? ViewHelper::rating($hotel->rating, '#reviews') : ''; ?>
                        <?php if ($hotel->destination !== null && $hotel->destination->path !== ''): ?>
                            <a class="mr-chip" href="<?php echo HtmlUtils::url($hotel->destination->path); ?>"><i class="fa-light fa-map-location-dot" aria-hidden="true"></i> <?php echo HtmlUtils::escape($hotel->destination->name); ?></a>
                        <?php endif; ?>
                        <?php if ($hotel->tags !== []): ?>
                            <?php // The themes are chips of the same line, beside the destination. ?>
                            <ul class="mr-themes nostyle" aria-label="<?php echo $t('MR_THEMES', 'Themes'); ?>">
                                <?php foreach ($hotel->tags as $tagId => $tagName): ?>
                                    <li>
                                        <?php if (($hotelsPath ?? '') !== ''): ?>
                                            <a class="mr-chip" href="<?php echo HtmlUtils::url($hotelsPath . '?tag=' . (int) $tagId); ?>"><i class="fa-light fa-tag" aria-hidden="true"></i> <?php echo HtmlUtils::escape($tagName); ?></a>
                                        <?php else: ?>
                                            <span class="mr-chip"><i class="fa-light fa-tag" aria-hidden="true"></i> <?php echo HtmlUtils::escape($tagName); ?></span>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($hotel->address !== ''): ?>
                            <span class="mr-hotel__address" itemprop="address"><i class="fa-light fa-location-dot" aria-hidden="true"></i> <?php echo HtmlUtils::escape($hotel->address); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php echo ViewHelper::facilityIcons($hotel->facilities, 12); ?>

                    <?php if (trim(strip_tags($hotel->text)) !== ''): ?>
                        <div class="mr-text" itemprop="description"><?php echo $hotel->text; ?></div>
                    <?php endif; ?>

                    <?php
                    $videoUrl = $hotel->video;
                    $videoPoster = $gallery[0]['big'] ?? '';
                    $videoTitle = $hotel->title;
                    require UrlUtils::getFromTemplate('views/partials/multiresorts_video.php', false);
                    ?>

                    <?php if ($hotel->facilities): ?>
                        <section class="mr-hotel__facilities">
                            <h2 class="mr-section-title"><?php echo $t('MR_FACILITIES', 'Facilities'); ?></h2>
                            <ul class="mr-facilities nostyle">
                                <?php foreach ($hotel->facilities as $facility): ?>
                                    <li><i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames($facility->icon !== '' ? $facility->icon : 'check'); ?>" aria-hidden="true"></i> <?php echo HtmlUtils::escape($facility->name); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endif; ?>
                </div>

                <aside class="col-lg-4">
                    <div class="mr-infos">
                        <?php if ($hotel->minPrice > 0): ?>
                            <p class="mr-price mr-price--large">
                                <small><?php echo $t('MR_FROM', 'From'); ?></small>
                                <strong><?php echo ViewHelper::price($hotel->minPrice); ?></strong>
                                <small><?php echo $t('MR_PER_NIGHT', 'per night'); ?></small>
                            </p>
                        <?php endif; ?>
                        <ul class="mr-infos__list nostyle">
                            <?php if ($hotel->checkIn !== '' || $hotel->checkOut !== ''): ?>
                                <li class="mr-infos__times">
                                    <?php if ($hotel->checkIn !== ''): ?>
                                        <span><i class="fa-light fa-fw fa-right-to-bracket" aria-hidden="true"></i> <?php echo $t('MR_CHECK_IN', 'Check-in'); ?> <strong><?php echo HtmlUtils::escape($hotel->checkIn); ?></strong></span>
                                    <?php endif; ?>
                                    <?php if ($hotel->checkOut !== ''): ?>
                                        <span><i class="fa-light fa-fw fa-right-from-bracket" aria-hidden="true"></i> <?php echo $t('MR_CHECK_OUT', 'Check-out'); ?> <strong><?php echo HtmlUtils::escape($hotel->checkOut); ?></strong></span>
                                    <?php endif; ?>
                                </li>
                            <?php endif; ?>
                            <?php if ($hotel->phone !== ''): ?>
                                <li><i class="fa-light fa-fw fa-phone" aria-hidden="true"></i> <a href="tel:<?php echo HtmlUtils::escape(preg_replace('/[^0-9+]/', '', $hotel->phone)); ?>" itemprop="telephone"><?php echo HtmlUtils::escape($hotel->phone); ?></a></li>
                            <?php endif; ?>
                            <?php if (filter_var($hotel->email, FILTER_VALIDATE_EMAIL)): ?>
                                <li><i class="fa-light fa-fw fa-envelope" aria-hidden="true"></i> <a href="mailto:<?php echo HtmlUtils::escape($hotel->email); ?>" itemprop="email"><?php echo HtmlUtils::escape($hotel->email); ?></a></li>
                            <?php endif; ?>
                            <?php if ($website !== ''): ?>
                                <li><i class="fa-light fa-fw fa-globe" aria-hidden="true"></i> <a href="<?php echo HtmlUtils::url($website); ?>" target="_blank" rel="noopener noreferrer"><?php echo $t('MR_WEBSITE', 'Website'); ?></a></li>
                            <?php endif; ?>
                        </ul>
                        <?php if ($hasMap): ?>
                            <div class="mr-map">
                                <?php if ($hotelMap !== null): ?>
                                    <div id="mr-hotel-map" class="mr-map-canvas mr-map-canvas--hotel" role="region" aria-label="<?php echo $t('MR_MAP', 'Map'); ?>" data-mr-map="near" data-mr-map-data="mr-hotel-map-data"></div>
                                    <script type="application/json" id="mr-hotel-map-data"><?php echo MapView::json($hotelMap); ?></script>
                                <?php endif; ?>
                                <p class="mr-map__links">
                                    <a href="<?php echo HtmlUtils::url($mapLink); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-light fa-arrow-up-right-from-square" aria-hidden="true"></i> <?php echo $t('MR_LARGER_MAP', 'Larger map'); ?></a>
                                    <a href="<?php echo HtmlUtils::url(MapView::directions($hotel)); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-light fa-route" aria-hidden="true"></i> <?php echo $t('MR_DIRECTIONS', 'Directions'); ?></a>
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
        </div>

        <?php if ($hotel->rooms): ?>
            <section id="rooms" class="mr-availability">
                <div class="container">
                    <h2 class="mr-section-title"><?php echo $t('MR_ROOMS_AVAILABILITY', 'Rooms and availability'); ?></h2>
                    <?php if ($search !== null) {
                        $searchCalendar = $calendarNights ?? null;
                        require UrlUtils::getFromTemplate('views/partials/multiresorts_search.php', false);
                    } ?>

                    <?php if (($unavailable ?? null) !== null) {
                        require UrlUtils::getFromTemplate('views/partials/multiresorts_unavailable.php', false);
                    } ?>

                    <?php if ($selection !== null && $bookingPath !== ''):
                        require UrlUtils::getFromTemplate('views/partials/multiresorts_room_selection.php', false);
                    else: ?>
                        <p class="mr-hint"><i class="fa-light fa-calendar" aria-hidden="true"></i> <?php echo $t('MR_CHOOSE_DATES', 'Choose your dates to see the prices and book.'); ?></p>
                        <?php foreach ($hotel->rooms as $room) {
                            $roomRow = null;
                            require UrlUtils::getFromTemplate('views/partials/multiresorts_room_card.php', false);
                        } ?>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($activities)): ?>
            <section id="activities" class="mr-hotel__activities">
                <div class="container">
                    <h2 class="mr-section-title"><?php echo $t('MR_ACTIVITIES_DURING_STAY', 'Activities during your stay'); ?></h2>
                    <p class="mr-hint"><i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo ViewHelper::anyStandalone($activities)
                        ? $t('MR_ACTIVITIES_BOOK_NOTE', 'Add the activities to your stay at the options step, or book them on their own from their page.')
                        : $t('MR_ACTIVITY_WITH_STAY', 'The activities are booked with a stay: choose your dates and rooms, then add them at the options step.'); ?></p>
                    <div class="row g-4">
                        <?php foreach ($activities as $activityItem) {
                            $activityHotels = false;
                            require UrlUtils::getFromTemplate('views/partials/multiresorts_activity_card.php', false);
                        } ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (($reviews ?? null) !== null) {
            require UrlUtils::getFromTemplate('views/partials/multiresorts_hotel_reviews.php', false);
        } ?>
    </div>
    <?php $myPage->renderWidgets('main_after'); ?>
</article>
