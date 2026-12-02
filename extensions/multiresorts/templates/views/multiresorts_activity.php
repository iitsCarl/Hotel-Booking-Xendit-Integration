<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Maps\HotelMap;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

// The galleries use the script of the extension.
ViewHelper::addScript();

/**
 * Activity page: its photos, text and practical details, its next sessions
 * with their places left, the form to book it alone (unless it is kept for
 * the guests of a stay), and the hotels to book a stay at, since the
 * activity is also added to a stay at the options step.
 *
 * @var \DevCarl\Extensions\Multiresorts\Models\HotelActivity $myItem
 * @var array<int,array{date:string,slots:array<int,array{time:string,left:int}>}> $upcoming
 * @var string $today
 * @var array{path:string,hotel:string} $stayLink Where to book a stay (CatalogRepository::stayLink()).
 * @var string $bookingPath
 * @var array<int,array{id:int,title:string,path:string}> $bookHotels Hotels to book the activity alone with; none when it is not.
 * @var array<int,array{date:string,slots:array<int,array{time:string,left:int}>}> $bookSlots Sessions offered by the form.
 * @var string|null $bookNotice Why the last booking of the form was refused (front text key).
 * @var bool $cartHasRooms Whether the cart already holds rooms.
 */
$activityItem = $myItem;
$activity = $activityItem->activity;
$t = static function (string $key, string $fallback): string {
    return HtmlUtils::escape(ViewHelper::text($key, $fallback));
};
$gallery = [];
foreach ($activityItem->images as $image) {
    $big = ViewHelper::imageUrl('hotel_activity', $image, 'big');
    $medium = ViewHelper::imageUrl('hotel_activity', $image, 'medium');
    if ($big !== '' || $medium !== '') {
        $gallery[] = ['big' => $big !== '' ? $big : $medium, 'medium' => $medium !== '' ? $medium : $big, 'label' => (string) $image['label']];
    }
}
$duration = ViewHelper::duration($activity->duration);
$fromPrice = $activity->fromPrice($today);
$childPrice = $activity->childPrice !== $activity->price ? $activity->childPrice : null;
$located = HotelMap::located($activityItem->lat, $activityItem->lng);
$mapLink = $located
    ? 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string) $activityItem->lat) . '&mlon=' . rawurlencode((string) $activityItem->lng)
        . '#map=16/' . rawurlencode((string) $activityItem->lat) . '/' . rawurlencode((string) $activityItem->lng)
    : '';
// The hotels to book a stay at: those offering the activity, or all of them.
$stayLinks = [];
foreach ($activityItem->hotels as $hotel) {
    if ($hotel['path'] !== '') {
        $stayLinks[] = ['path' => $hotel['path'] . '#rooms', 'label' => sprintf(ViewHelper::text('MR_BOOK_STAY_AT', 'Book a stay at %s'), $hotel['title'])];
    }
}
if ($activityItem->hotels === [] && ($stayLink['path'] ?? '') !== '') {
    $stayLinks[] = ['path' => $stayLink['path'], 'label' => $stayLink['hotel'] !== ''
        ? sprintf(ViewHelper::text('MR_BOOK_STAY_AT', 'Book a stay at %s'), $stayLink['hotel'])
        : ViewHelper::text('MR_CHOOSE_HOTEL', 'Choose your hotel')];
}
// Booked alone: the sessions to come with places, for a party the size of a session at most.
$bookHotels = $bookHotels ?? [];
$bookSlots = $bookSlots ?? [];
$bookable = $bookHotels !== [] && $bookSlots !== [] && ($bookingPath ?? '') !== '';
$maxParty = min(50, $activity->capacity);
?>
<article id="page" class="mr-activity-page">
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myPage->renderWidgets('main_before');
    ?>
    <div class="content">
        <div class="container mr-hotel__top">
            <?php if ($gallery !== []): ?>
                <div class="mr-gallery-hero mr-gallery-hero--<?php echo min(5, count($gallery)); ?>" data-mr-gallery>
                    <?php foreach ($gallery as $index => $picture): ?>
                        <a class="mr-gallery-hero__item<?php echo $index >= 5 ? ' d-none' : ''; ?>" href="<?php echo HtmlUtils::url($picture['big']); ?>" title="<?php echo HtmlUtils::escape($picture['label']); ?>">
                            <?php if ($index < 5): ?>
                                <img src="<?php echo HtmlUtils::url($index === 0 ? $picture['big'] : $picture['medium']); ?>" alt="<?php echo HtmlUtils::escape($picture['label'] !== '' ? $picture['label'] : $activityItem->title); ?>"<?php echo $index === 0 ? ' fetchpriority="high"' : ' loading="lazy"'; ?> decoding="async">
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
                    <ul class="mr-activity-page__facts nostyle">
                        <?php if ($duration !== ''): ?>
                            <li class="mr-chip"><i class="fa-light fa-clock" aria-hidden="true"></i> <?php echo HtmlUtils::escape($duration); ?></li>
                        <?php endif; ?>
                        <li class="mr-chip"><i class="fa-light fa-user-group" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_ACTIVITY_GROUP', 'Up to %d participants'), $activity->capacity)); ?></li>
                        <?php if ($activityItem->meetingPoint !== ''): ?>
                            <li class="mr-chip"><i class="fa-light fa-location-dot" aria-hidden="true"></i> <?php echo HtmlUtils::escape($activityItem->meetingPoint); ?></li>
                        <?php endif; ?>
                    </ul>

                    <?php if (trim(strip_tags($activityItem->text)) !== ''): ?>
                        <div class="mr-text"><?php echo HtmlUtils::sanitizeRichText($activityItem->text); ?></div>
                    <?php elseif ($activityItem->descr !== ''): ?>
                        <p class="mr-text"><?php echo nl2br(HtmlUtils::escape($activityItem->descr)); ?></p>
                    <?php endif; ?>

                    <section class="mr-sessions" aria-labelledby="mr-sessions-title">
                        <h2 class="mr-section-title" id="mr-sessions-title"><?php echo $t('MR_NEXT_SESSIONS', 'Next sessions'); ?></h2>
                        <?php if ($upcoming === []): ?>
                            <p class="mr-hint"><i class="fa-light fa-calendar" aria-hidden="true"></i> <?php echo $t('MR_NO_SESSION', 'No session is planned in the coming weeks.'); ?></p>
                        <?php else: ?>
                            <ul class="mr-sessions__days nostyle">
                                <?php foreach ($upcoming as $day): ?>
                                    <li>
                                        <span class="mr-sessions__date"><?php echo HtmlUtils::escape(ViewHelper::date($day['date'], 'EEEE d MMMM')); ?></span>
                                        <span class="mr-sessions__times">
                                            <?php foreach ($day['slots'] as $slot): ?>
                                                <span class="mr-session<?php echo $slot['left'] === 0 ? ' is-full' : ''; ?>">
                                                    <strong><?php echo HtmlUtils::escape($slot['time']); ?></strong>
                                                    <small><?php echo $slot['left'] === 0 ? $t('MR_CALENDAR_FULL', 'Full') : HtmlUtils::escape(sprintf(ViewHelper::text('MR_ACTIVITY_PLACES_LEFT', '%d places left'), $slot['left'])); ?></small>
                                                </span>
                                            <?php endforeach; ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                </div>

                <aside class="col-lg-4">
                    <div class="mr-infos">
                        <p class="mr-price mr-price--large">
                            <small><?php echo $t('MR_FROM', 'From'); ?></small>
                            <strong><?php echo ViewHelper::cents($fromPrice); ?></strong>
                            <small><?php echo $t('MR_PER_PERSON', 'per person'); ?></small>
                        </p>
                        <?php if ($childPrice !== null): ?>
                            <p class="mr-activity-page__child"><i class="fa-light fa-child-reaching" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_ACTIVITY_CHILD_PRICE', 'Children: %s'), strip_tags(ViewHelper::cents($childPrice)))); ?></p>
                        <?php endif; ?>
                        <?php if ($bookable): ?>
                            <form method="post" action="<?php echo HtmlUtils::url($bookingPath); ?>" class="mr-activity-book" id="mr-book-activity">
                                <h2 class="h6 mr-activity-book__title"><?php echo $t('MR_BOOK_ACTIVITY', 'Book this activity'); ?></h2>
                                <?php if (($bookNotice ?? null) !== null): ?>
                                    <p class="mr-activity-book__error" role="alert"><?php echo HtmlUtils::escape(ViewHelper::text($bookNotice, $bookNotice)); ?></p>
                                <?php endif; ?>
                                <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                                <input type="hidden" name="action" value="activity_book">
                                <input type="hidden" name="activity" value="<?php echo (int) $activityItem->id; ?>">
                                <?php if (count($bookHotels) > 1): ?>
                                    <label class="form-label" for="mr-book-hotel"><?php echo $t('MR_ACTIVITY_HOTEL', 'Booked with'); ?></label>
                                    <select class="form-select" id="mr-book-hotel" name="hotel" required>
                                        <option value=""><?php echo $t('MR_CHOOSE_HOTEL', 'Choose your hotel'); ?></option>
                                        <?php foreach ($bookHotels as $bookHotel): ?>
                                            <option value="<?php echo (int) $bookHotel['id']; ?>"><?php echo HtmlUtils::escape($bookHotel['title']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="hidden" name="hotel" value="<?php echo (int) $bookHotels[0]['id']; ?>">
                                <?php endif; ?>
                                <label class="form-label" for="mr-book-slot"><?php echo $t('MR_ACTIVITY_SESSION', 'Session'); ?></label>
                                <?php
                                // The day in each session, shown once chosen; its places below, as they change with it.
                                $firstLeft = null; ?>
                                <select class="form-select" id="mr-book-slot" name="slot" required data-mr-book-slot>
                                    <?php foreach ($bookSlots as $day): ?>
                                        <?php foreach ($day['slots'] as $slot):
                                            $label = ViewHelper::date($day['date'], 'EEE d MMM') . ' · ' . $slot['time'];
                                            if ($slot['left'] > 0 && $firstLeft === null) {
                                                $firstLeft = $slot['left'];
                                            } ?>
                                            <option value="<?php echo HtmlUtils::escape($day['date'] . ' ' . $slot['time']); ?>" data-left="<?php echo (int) $slot['left']; ?>"<?php echo $slot['left'] === 0 ? ' disabled' : ''; ?>>
                                                <?php echo HtmlUtils::escape($slot['left'] === 0 ? $label . ' · ' . ViewHelper::text('MR_CALENDAR_FULL', 'Full') : $label); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </select>
                                <?php $placesFormat = ViewHelper::text('MR_ACTIVITY_PLACES_LEFT', '%d places left'); ?>
                                <p class="mr-activity-book__left" data-mr-slot-left data-format="<?php echo HtmlUtils::escape($placesFormat); ?>"><?php echo $firstLeft !== null ? HtmlUtils::escape(sprintf($placesFormat, $firstLeft)) : ''; ?></p>
                                <div class="mr-activity-book__party">
                                    <div>
                                        <label class="form-label" for="mr-book-adults"><?php echo $t('MR_ADULTS', 'Adults'); ?></label>
                                        <input class="form-control" type="number" id="mr-book-adults" name="adults" min="0" max="<?php echo $maxParty; ?>" value="<?php echo min(2, $maxParty); ?>" inputmode="numeric" required>
                                    </div>
                                    <div>
                                        <label class="form-label" for="mr-book-children"><?php echo $t('MR_CHILDREN', 'Children'); ?></label>
                                        <input class="form-control" type="number" id="mr-book-children" name="children" min="0" max="<?php echo $maxParty; ?>" value="0" inputmode="numeric">
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary mr-activity-book__submit"><i class="fa-light fa-ticket" aria-hidden="true"></i> <?php echo $t('MR_BOOK', 'Book'); ?></button>
                                <?php if (!empty($cartHasRooms)): ?>
                                    <p class="mr-activity-book__note"><?php echo $t('MR_ACTIVITY_JOINS_STAY', 'During the stay you have chosen at this hotel, the activity is added to it.'); ?> <?php echo $t('MR_ACTIVITY_REPLACES_ROOMS', 'Out of the stay you have chosen, this activity replaces its rooms in your basket.'); ?></p>
                                <?php endif; ?>
                            </form>
                            <p class="mr-activity-page__stay"><?php echo $t('MR_ACTIVITY_ALONE_NOTE', 'Book it alone here, or with a stay: choose your rooms, then add it at the options step.'); ?></p>
                        <?php else: ?>
                            <p class="mr-activity-page__stay"><?php echo $t('MR_ACTIVITY_WITH_STAY', 'The activities are booked with a stay: choose your dates and rooms, then add them at the options step.'); ?></p>
                        <?php endif; ?>
                        <?php foreach ($stayLinks as $index => $link): ?>
                            <a class="btn <?php echo $index === 0 && !$bookable ? 'btn-primary' : 'btn-outline-primary'; ?> mr-activity-page__book" href="<?php echo HtmlUtils::url($link['path']); ?>"><i class="fa-light fa-calendar-days" aria-hidden="true"></i> <?php echo HtmlUtils::escape($link['label']); ?></a>
                        <?php endforeach; ?>
                        <?php if ($located): ?>
                            <p class="mr-map__links">
                                <a href="<?php echo HtmlUtils::url($mapLink); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-light fa-arrow-up-right-from-square" aria-hidden="true"></i> <?php echo $t('MR_MEETING_POINT_MAP', 'Meeting point on the map'); ?></a>
                            </p>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
        </div>
    </div>
    <?php $myPage->renderWidgets('main_after'); ?>
</article>
