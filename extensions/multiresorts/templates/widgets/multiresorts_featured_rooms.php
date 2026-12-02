<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;
use DevCarl\Extensions\Multiresorts\Widgets\WidgetData;

debug_backtrace() || die('Direct access not permitted');

/**
 * Featured rooms of the Widgets module, for a site with one hotel or a few:
 * the rooms marked "Home" in the administration, or the first ones, each
 * leading to its place on the page of its hotel. The name of the hotel is
 * shown when the rooms belong to several. A theme may replace this file.
 *
 * @var \DevCarl\Models\Widget $widget
 * @var \PDO $db
 */
$featured = (new WidgetData($db))->rooms();
if ($featured['items'] === []) {
    return;
}
ViewHelper::addScript();
$trackId = 'mr-track-' . (int) $widget->id;
$trackMore = $featured['more'];
$trackMoreLabel = ViewHelper::text('MR_SEE_ALL_ROOMS', 'See all rooms');
?>
<div class="mr-featured container">
    <div class="mr-track" id="<?php echo $trackId; ?>" data-mr-track>
        <?php foreach ($featured['items'] as $room) {
            $roomImage = $room->getMainImage('medium');
            $roomExcerpt = ViewHelper::excerpt($room->descr !== '' ? $room->descr : $room->text, 110); ?>
            <article class="mr-track__item">
                <div class="mr-card h-100">
                    <a class="mr-card__media" href="<?php echo HtmlUtils::url($room->path); ?>" tabindex="-1" aria-hidden="true">
                        <?php if ($roomImage['path'] !== ''): ?>
                            <img src="<?php echo HtmlUtils::url($roomImage['path']); ?>" alt="" width="<?php echo (int) $roomImage['w']; ?>" height="<?php echo (int) $roomImage['h']; ?>" loading="lazy" decoding="async">
                        <?php else: ?>
                            <span class="mr-card__placeholder"><i class="fa-light fa-bed"></i></span>
                        <?php endif; ?>
                        <?php if ($featured['hotels'] && $room->hotelTitle !== ''): ?>
                            <span class="mr-card__badge"><i class="fa-light fa-hotel" aria-hidden="true"></i> <?php echo HtmlUtils::escape($room->hotelTitle); ?></span>
                        <?php endif; ?>
                    </a>
                    <div class="mr-card__body">
                        <h3 class="mr-card__title"><a href="<?php echo HtmlUtils::url($room->path); ?>"><?php echo HtmlUtils::escape($room->title); ?></a></h3>
                        <?php if ($room->maxPeople > 0 || $room->size !== null): ?>
                            <ul class="mr-room-card__specs nostyle">
                                <?php if ($room->maxPeople > 0): ?>
                                    <li><i class="fa-light fa-fw fa-user-group" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_MAX_GUESTS', 'Up to %d guests'), $room->maxPeople)); ?></li>
                                <?php endif; ?>
                                <?php if ($room->size !== null): ?>
                                    <li><i class="fa-light fa-fw fa-ruler-combined" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_ROOM_SIZE', '%d m²'), $room->size)); ?></li>
                                <?php endif; ?>
                            </ul>
                        <?php endif; ?>
                        <?php echo ViewHelper::facilityIcons($room->facilities, 6); ?>
                        <?php if ($roomExcerpt !== ''): ?>
                            <p class="mr-card__text"><?php echo HtmlUtils::escape($roomExcerpt); ?></p>
                        <?php endif; ?>
                        <div class="mr-card__footer">
                            <?php if ($room->price > 0): ?>
                                <div class="mr-price">
                                    <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_FROM', 'From')); ?></small>
                                    <strong><?php echo ViewHelper::price($room->price); ?></strong>
                                    <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_PER_NIGHT', 'per night')); ?></small>
                                </div>
                            <?php endif; ?>
                            <a class="btn btn-primary btn-sm" href="<?php echo HtmlUtils::url($room->path); ?>"><?php echo HtmlUtils::escape(ViewHelper::text('MR_DISCOVER', 'Discover')); ?></a>
                        </div>
                    </div>
                </div>
            </article>
        <?php } ?>
    </div>
    <?php include UrlUtils::getFromTemplate('views/partials/multiresorts_track_footer.php', false); ?>
</div>
