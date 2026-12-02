<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewRules;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Review of the stay by its guest, on the page of the booking: the form
 * from the departure, then the review written, with its state, to change
 * or delete it. Themes may override this partial.
 *
 * @var array $booking
 * @var \DevCarl\Extensions\Multiresorts\Models\Hotel|null $bookingHotel
 * @var array{decision:array,review:?array,values:array,errors:string[],notice:?string}|null $review
 * @var string $csrf_token
 */
$reviewState = $review ?? null;
if (!is_array($reviewState)) {
    return;
}
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
$t = static function (string $key, string $fallback): string {
    return ViewHelper::text($key, $fallback);
};
$reviewExisting = $reviewState['review'];
$reviewValues = $reviewState['values'];
$reviewErrors = $reviewState['errors'];
$reviewCanWrite = $reviewState['decision']['possible'];
$reviewInvalid = static function (string $field) use ($reviewErrors): string {
    return in_array($field, $reviewErrors, true) ? ' is-invalid' : '';
};
$reviewNotice = $reviewState['notice'];
$reviewHidden = '<input type="hidden" name="csrf_token" value="' . $e($csrf_token) . '">'
    . '<input type="hidden" name="ref" value="' . $e($booking['reference']) . '">'
    . '<input type="hidden" name="key" value="' . $e($booking['token']) . '">';
$reviewStatus = $reviewExisting !== null ? (string) $reviewExisting['status'] : '';
?>
<section class="mr-panel mr-review-form" id="mr-review">
    <h2 class="h5 mb-2"><?php echo $e($t('MR_REVIEW_YOUR_STAY', 'Review your stay')); ?></h2>
    <?php if ($reviewNotice !== null): ?>
        <div class="alert alert-<?php echo in_array($reviewNotice, ['MR_REVIEW_THANKS', 'MR_REVIEW_DELETED'], true) ? 'success' : 'warning'; ?>" role="status"><?php echo $e($t($reviewNotice, $reviewNotice)); ?></div>
    <?php endif; ?>

    <?php if ($reviewExisting !== null): ?>
        <p class="mr-review-form__state is-<?php echo $e($reviewStatus); ?>">
            <?php if ($reviewStatus === ReviewRules::PUBLISHED): ?>
                <i class="fa-light fa-circle-check" aria-hidden="true"></i> <?php echo $e($t('MR_REVIEW_STATUS_PUBLISHED', 'Your review is published. Thank you!')); ?>
            <?php elseif ($reviewStatus === ReviewRules::REFUSED): ?>
                <i class="fa-light fa-circle-exclamation" aria-hidden="true"></i> <?php echo $e(sprintf($t('MR_REVIEW_STATUS_REFUSED', 'Your review was not published (%s). You can change it.'),
                    $t('MR_REVIEW_REASON_' . strtoupper((string) $reviewExisting['refusal']), (string) $reviewExisting['refusal']))); ?>
            <?php else: ?>
                <i class="fa-light fa-hourglass-half" aria-hidden="true"></i> <?php echo $e($t('MR_REVIEW_STATUS_PENDING', 'Your review is being checked: it will be published within 7 days.')); ?>
            <?php endif; ?>
        </p>
        <div class="mr-review mr-review--own">
            <div class="mr-review__head">
                <?php echo ViewHelper::reviewStars((int) $reviewExisting['rating']); ?>
                <?php if ((string) $reviewExisting['title'] !== ''): ?><p class="mr-review__title"><?php echo $e($reviewExisting['title']); ?></p><?php endif; ?>
            </div>
            <?php if (trim((string) $reviewExisting['text']) !== ''): ?>
                <div class="mr-review__text"><?php echo nl2br($e($reviewExisting['text']), false); ?></div>
            <?php endif; ?>
            <p class="mr-review__meta"><strong><?php echo $e($reviewExisting['name']); ?></strong></p>
        </div>
    <?php elseif ($bookingHotel !== null): ?>
        <p><?php echo $e(sprintf($t('MR_REVIEW_INTRO', 'How was your stay at %s? Your review helps future guests choose, and the hotel to improve.'), $bookingHotel->title)); ?></p>
    <?php endif; ?>

    <?php if ($reviewCanWrite):
        ob_start(); ?>
        <form method="post" action="" class="mr-review-form__form mr-fields" novalidate>
            <?php echo $reviewHidden; ?>
            <input type="hidden" name="action" value="review">
            <fieldset class="mb-3">
                <legend class="form-label mb-1"><?php echo $e($t('MR_REVIEW_RATING', 'Your rating')); ?> <span class="text-danger" aria-hidden="true">*</span></legend>
                <div class="mr-rate<?php echo $reviewInvalid('rating'); ?>">
                    <?php for ($reviewStars = 5; $reviewStars >= 1; $reviewStars--): ?>
                        <input type="radio" class="visually-hidden" name="rating" value="<?php echo $reviewStars; ?>" id="mr-review-rating-<?php echo $reviewStars; ?>"<?php echo (int) $reviewValues['rating'] === $reviewStars ? ' checked' : ''; ?> required>
                        <label for="mr-review-rating-<?php echo $reviewStars; ?>" title="<?php echo $e(sprintf($t('MR_REVIEW_STARS', '%d out of 5'), $reviewStars)); ?>"><i class="fa-solid fa-star" aria-hidden="true"></i><span class="visually-hidden"><?php echo $e(sprintf($t('MR_REVIEW_STARS', '%d out of 5'), $reviewStars)); ?></span></label>
                    <?php endfor; ?>
                </div>
            </fieldset>
            <div class="mb-3">
                <label class="form-label" for="mr-review-title"><?php echo $e($t('MR_REVIEW_TITLE', 'Title')); ?></label>
                <input type="text" class="form-control" id="mr-review-title" name="title" value="<?php echo $e($reviewValues['title']); ?>" maxlength="<?php echo ReviewRules::TITLE_LENGTH; ?>" placeholder="<?php echo $e($t('MR_REVIEW_TITLE_PLACEHOLDER', 'Your stay in a few words')); ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="mr-review-text"><?php echo $e($t('MR_REVIEW_TEXT', 'Your review')); ?></label>
                <textarea class="form-control" id="mr-review-text" name="text" rows="5" maxlength="<?php echo ReviewRules::TEXT_LENGTH; ?>" placeholder="<?php echo $e($t('MR_REVIEW_TEXT_PLACEHOLDER', 'What did you like? What could be better?')); ?>"><?php echo $e($reviewValues['text']); ?></textarea>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label class="form-label" for="mr-review-trip"><?php echo $e($t('MR_REVIEW_TRIP', 'You travelled')); ?></label>
                    <select class="form-select" id="mr-review-trip" name="trip">
                        <option value=""><?php echo $e($t('MR_REVIEW_TRIP_NONE', 'Not said')); ?></option>
                        <?php foreach (ReviewRules::TRIPS as $reviewTrip): ?>
                            <option value="<?php echo $e($reviewTrip); ?>"<?php echo $reviewValues['trip'] === $reviewTrip ? ' selected' : ''; ?>><?php echo $e($t('MR_REVIEW_TRIP_' . strtoupper($reviewTrip), $reviewTrip)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="mr-review-name"><?php echo $e($t('MR_REVIEW_NAME', 'Name shown')); ?> <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control<?php echo $reviewInvalid('name'); ?>" id="mr-review-name" name="name" value="<?php echo $e($reviewValues['name']); ?>" maxlength="<?php echo ReviewRules::NAME_LENGTH; ?>" autocomplete="off" required>
                </div>
            </div>
            <p class="small text-muted"><?php echo $e($t('MR_REVIEW_RULES', 'Your review is read before it is published, within 7 days, with the name shown and the month of your stay. It is refused only if it holds abusive words or personal data, is unrelated to the stay or advertises, never because it is negative.')); ?>
                <?php echo $e(sprintf($t('MR_REVIEW_UNTIL', 'You can write or change your review until %s.'), ViewHelper::date($reviewState['decision']['until'], 'd MMMM y'))); ?>
                <?php if ($reviewExisting !== null): ?><?php echo $e($t('MR_REVIEW_CHANGE_NOTE', 'A changed review is checked again before it is published.')); ?><?php endif; ?>
            </p>
            <button type="submit" class="btn btn-primary"><?php echo $e($reviewExisting !== null ? $t('MR_REVIEW_UPDATE', 'Change my review') : $t('MR_REVIEW_SUBMIT', 'Send my review')); ?></button>
        </form>
        <?php $reviewForm = (string) ob_get_clean(); ?>
        <?php // A refused review is to be changed: its form is open, as after an error.
        if ($reviewExisting !== null && $reviewErrors === [] && $reviewStatus !== ReviewRules::REFUSED): ?>
            <details class="mr-review-form__change">
                <summary class="btn btn-outline-primary btn-sm"><?php echo $e($t('MR_REVIEW_UPDATE', 'Change my review')); ?></summary>
                <div class="mt-3"><?php echo $reviewForm; ?></div>
            </details>
        <?php else: ?>
            <?php echo $reviewForm; ?>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($reviewExisting !== null): ?>
        <form method="post" action="" class="mr-review-form__delete">
            <?php echo $reviewHidden; ?>
            <input type="hidden" name="action" value="review_delete">
            <button type="submit" class="btn btn-link btn-sm text-danger p-0"><i class="fa-light fa-trash-can" aria-hidden="true"></i> <?php echo $e($t('MR_REVIEW_DELETE', 'Delete my review')); ?></button>
        </form>
    <?php endif; ?>
</section>
