<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Booking\SelectionSummary;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Activities the guest may book with the stay: a session among those left
 * during the stay, and the participants. The activities added are listed
 * with their price. Rendered again after each change.
 *
 * @var array<int,array{activity:\DevCarl\Extensions\Multiresorts\Pricing\Activity,slots:array}> $activitiesOffered
 * @var array{adults:int,children:int} $activitiesParty
 * @var \DevCarl\Extensions\Multiresorts\Booking\CartQuote $quote
 */
$duration = static function (int $minutes): string {
    return ViewHelper::duration($minutes);
};
?>
<?php if (!empty($activityOnly)): ?>
    <h2 class="h5 mb-1"><?php echo $e($t('MR_YOUR_ACTIVITIES', 'Your activities')); ?></h2>
    <?php if ($activitiesOffered !== []): ?>
        <p class="mr-extras__note"><?php echo $e($t('MR_ACTIVITIES_ALONE_NOTE', 'Add another activity of the hotel on the same day.')); ?></p>
    <?php endif; ?>
<?php else: ?>
    <h2 class="h5 mb-1"><?php echo $e($t('MR_ACTIVITIES_DURING_STAY', 'Activities during your stay')); ?></h2>
    <p class="mr-extras__note"><?php echo $e($t('MR_ACTIVITIES_NOTE', 'Book your places now: they are paid with your stay.')); ?></p>
<?php endif; ?>

<?php if ($quote->activities !== []): ?>
    <ul class="mr-activities-chosen nostyle">
        <?php foreach ($quote->activities as $line):
            $item = $line['item']; ?>
            <li class="<?php echo $line['error'] !== null ? 'has-error' : ''; ?>">
                <i class="fa-light fa-circle-check" aria-hidden="true"></i>
                <div>
                    <strong><?php echo $e($line['activity'] !== null ? $line['activity']->title : ''); ?></strong>
                    <small><?php echo $e(sprintf($t('MR_ACTIVITY_ON', '%1$s at %2$s'), ViewHelper::date($item['date'], 'EEEE d MMMM'), $item['time']) . ' · ' . SelectionSummary::guests((int) $item['adults'], (int) $item['children'])); ?></small>
                    <?php if ($line['error'] !== null): ?><small class="text-danger"><?php echo $e($t($line['error'], $line['error'])); ?></small><?php endif; ?>
                </div>
                <span><?php echo $line['error'] === null ? ViewHelper::cents($line['amount']) : ''; ?></span>
                <form method="post" action="" data-mr-activity-remove>
                    <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                    <input type="hidden" name="action" value="activity_remove">
                    <input type="hidden" name="key" value="<?php echo $e($item['key']); ?>">
                    <button type="submit" class="mr-link-button"><?php echo $e($t('MR_ACTIVITY_REMOVE', 'Remove')); ?></button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<ul class="mr-activities-list nostyle">
    <?php foreach ($activitiesOffered as ['activity' => $activity, 'slots' => $slots]):
        $days = [];
        foreach ($slots as $key => $slot) {
            $days[$slot['date']][$key] = $slot;
        }
        $image = $activity->image !== [] ? ViewHelper::imageUrl('hotel_activity', $activity->image, 'small') : ''; ?>
        <li class="mr-activity">
            <div class="mr-activity__head">
                <?php if ($image !== ''): ?>
                    <img class="mr-activity__image" src="<?php echo HtmlUtils::url($image); ?>" alt="" loading="lazy">
                <?php else: ?>
                    <span class="mr-extra__icon" aria-hidden="true"><i class="fa-light fa-person-hiking"></i></span>
                <?php endif; ?>
                <div class="mr-extra__body">
                    <strong><?php echo $e($activity->title); ?></strong>
                    <small class="mr-extra__price">
                        <?php echo $e($activity->childPrice !== $activity->price && $activitiesParty['children'] > 0
                            ? sprintf($t('MR_ACTIVITY_PRICES', '%1$s per adult, %2$s per child'), strip_tags(ViewHelper::cents($activity->price)), strip_tags(ViewHelper::cents($activity->childPrice)))
                            : sprintf($t('MR_ACTIVITY_PRICE', '%s per person'), strip_tags(ViewHelper::cents($activity->price)))); ?>
                        <?php if ($duration($activity->duration) !== ''): ?> · <i class="fa-light fa-clock" aria-hidden="true"></i> <?php echo $e($duration($activity->duration)); ?><?php endif; ?>
                    </small>
                    <?php if ($activity->description !== ''): ?><small><?php echo $e($activity->description); ?></small><?php endif; ?>
                </div>
            </div>
            <form method="post" action="" class="mr-activity__form" data-mr-activity-form>
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                <input type="hidden" name="action" value="activity_add">
                <input type="hidden" name="activity" value="<?php echo (int) $activity->id; ?>">
                <label>
                    <span class="visually-hidden"><?php echo $e($t('MR_ACTIVITY_DAY', 'Day')); ?></span>
                    <select name="slot" required>
                        <?php foreach ($days as $date => $daySlots): ?>
                            <optgroup label="<?php echo $e(ViewHelper::date($date, 'EEEE d MMMM')); ?>">
                                <?php foreach ($daySlots as $key => $slot): ?>
                                    <option value="<?php echo $e($key); ?>"><?php echo $e($slot['time'] . ' · ' . sprintf($t('MR_ACTIVITY_PLACES_LEFT', '%d places left'), $slot['left'])); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <select name="adults" aria-label="<?php echo $e($t('MR_ADULTS', 'Adults')); ?>">
                        <?php for ($count = 0; $count <= max(1, $activitiesParty['adults']); $count++): ?>
                            <option value="<?php echo $count; ?>"<?php echo $count === max(1, $activitiesParty['adults']) ? ' selected' : ''; ?>><?php echo $e(sprintf($count > 1 ? $t('MR_N_ADULTS', '%d adults') : $t('MR_N_ADULT', '%d adult'), $count)); ?></option>
                        <?php endfor; ?>
                    </select>
                </label>
                <?php if ($activitiesParty['children'] > 0): ?>
                    <label>
                        <select name="children" aria-label="<?php echo $e($t('MR_CHILDREN', 'Children')); ?>">
                            <?php for ($count = 0; $count <= $activitiesParty['children']; $count++): ?>
                                <option value="<?php echo $count; ?>"<?php echo $count === $activitiesParty['children'] ? ' selected' : ''; ?>><?php echo $e(sprintf($count > 1 ? $t('MR_N_CHILDREN', '%d children') : $t('MR_N_CHILD', '%d child'), $count)); ?></option>
                            <?php endfor; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <button type="submit"><i class="fa-light fa-plus" aria-hidden="true"></i> <?php echo $e($t('MR_ACTIVITY_ADD', 'Add')); ?></button>
            </form>
        </li>
    <?php endforeach; ?>
</ul>
