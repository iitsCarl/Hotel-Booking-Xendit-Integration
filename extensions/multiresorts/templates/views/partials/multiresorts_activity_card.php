<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Card of an activity (Activities page, hotel page): its photo, its duration
 * and capacity, and its price from.
 *
 * @var \DevCarl\Extensions\Multiresorts\Models\HotelActivity $activityItem
 * @var string $today
 * @var bool $activityHotels Whether the card names the hotels offering the activity.
 */
$activityImage = $activityItem->getMainImage('medium');
$activityExcerpt = ViewHelper::excerpt($activityItem->descr !== '' ? $activityItem->descr : $activityItem->text, 120);
$activityDuration = ViewHelper::duration($activityItem->activity->duration);
$activityBadge = '';
if (($activityHotels ?? true) && $activityItem->hotels !== []) {
    $activityBadge = count($activityItem->hotels) === 1
        ? $activityItem->hotels[0]['title']
        : sprintf(ViewHelper::text('MR_N_HOTELS', '%d hotels'), count($activityItem->hotels));
}
?>
<article class="col-12 col-md-6 col-lg-4">
    <div class="mr-card h-100">
        <a class="mr-card__media" href="<?php echo HtmlUtils::url($activityItem->path); ?>" tabindex="-1" aria-hidden="true">
            <?php if ($activityImage['path'] !== ''): ?>
                <img src="<?php echo HtmlUtils::url($activityImage['path']); ?>" alt="" width="<?php echo (int) $activityImage['w']; ?>" height="<?php echo (int) $activityImage['h']; ?>" loading="lazy" decoding="async">
            <?php else: ?>
                <span class="mr-card__placeholder"><i class="fa-light fa-person-hiking"></i></span>
            <?php endif; ?>
            <?php if ($activityBadge !== ''): ?>
                <span class="mr-card__badge"><i class="fa-light fa-hotel" aria-hidden="true"></i> <?php echo HtmlUtils::escape($activityBadge); ?></span>
            <?php endif; ?>
        </a>
        <div class="mr-card__body">
            <h3 class="mr-card__title"><a href="<?php echo HtmlUtils::url($activityItem->path); ?>"><?php echo HtmlUtils::escape($activityItem->title); ?></a></h3>
            <?php if ($activityItem->subtitle !== ''): ?>
                <p class="mr-card__subtitle"><?php echo HtmlUtils::escape($activityItem->subtitle); ?></p>
            <?php endif; ?>
            <ul class="mr-room-card__specs nostyle">
                <?php if ($activityDuration !== ''): ?>
                    <li><i class="fa-light fa-fw fa-clock" aria-hidden="true"></i> <?php echo HtmlUtils::escape($activityDuration); ?></li>
                <?php endif; ?>
                <li><i class="fa-light fa-fw fa-user-group" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_ACTIVITY_GROUP', 'Up to %d participants'), $activityItem->activity->capacity)); ?></li>
            </ul>
            <?php if ($activityExcerpt !== ''): ?>
                <p class="mr-card__text"><?php echo HtmlUtils::escape($activityExcerpt); ?></p>
            <?php endif; ?>
            <div class="mr-card__footer">
                <div class="mr-price">
                    <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_FROM', 'From')); ?></small>
                    <strong><?php echo ViewHelper::cents($activityItem->activity->fromPrice($today)); ?></strong>
                    <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_PER_PERSON', 'per person')); ?></small>
                </div>
                <a class="btn btn-primary btn-sm" href="<?php echo HtmlUtils::url($activityItem->path); ?>"><?php echo HtmlUtils::escape(ViewHelper::text('MR_DISCOVER', 'Discover')); ?></a>
            </div>
        </div>
    </div>
</article>
