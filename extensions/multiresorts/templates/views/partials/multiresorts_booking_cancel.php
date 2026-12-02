<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Booking\GuestCancellation;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Cancellation of a booking by its guest, on the page of the booking: the
 * terms, the button while they allow it, else why not and who to ask.
 * Themes may override this partial.
 *
 * @var array $booking
 * @var array{possible:bool,reason:string,until:?string} $cancellation
 * @var array{due:int,paid:int,balance:int,online:array,details:string} $bookingPayment
 * @var string $csrf_token
 */
$cancellation = $cancellation ?? null;
if (!is_array($cancellation) || in_array($cancellation['reason'], [GuestCancellation::CANCELLED, GuestCancellation::OFF, GuestCancellation::PLATFORM, GuestCancellation::STARTED], true)) {
    return;
}
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
$t = static function (string $key, string $fallback): string {
    return ViewHelper::text($key, $fallback);
};
$until = $cancellation['until'] !== null ? ViewHelper::date($cancellation['until'], 'EEEE d MMMM y') : '';
?>
<div class="mr-panel mr-cancel" id="mr-cancel">
    <h2 class="h6 text-uppercase text-muted"><?php echo $e($t('MR_CANCELLATION', 'Cancellation')); ?></h2>
    <?php if ($cancellation['possible']): ?>
        <p class="mr-cancel__terms"><i class="fa-light fa-circle-check" aria-hidden="true"></i>
            <?php echo $e($until !== '' ? sprintf($t('MR_CANCEL_FREE_UNTIL', 'Free cancellation until %s included.'), $until) : $t('MR_CANCEL_FREE_NOW', 'You can cancel this booking free of charge.')); ?>
        </p>
        <?php if (($bookingPayment['paid'] ?? 0) > 0): ?>
            <p class="small"><?php echo $e(sprintf($t('MR_CANCEL_REFUND_NOTE', 'The %s paid are refunded: at once for a payment made online, by the hotel otherwise.'), strip_tags(ViewHelper::cents((int) $bookingPayment['paid'])))); ?></p>
        <?php endif; ?>
        <details class="mr-cancel__confirm">
            <summary class="btn btn-outline-danger btn-sm"><?php echo $e($t('MR_CANCEL_BUTTON', 'Cancel my booking')); ?></summary>
            <form method="post" action="" class="mt-3">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="ref" value="<?php echo $e($booking['reference']); ?>">
                <input type="hidden" name="key" value="<?php echo $e($booking['token']); ?>">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="confirm" value="1" id="mr-cancel-confirm" required>
                    <label class="form-check-label" for="mr-cancel-confirm"><?php echo $e(sprintf($t('MR_CANCEL_CONFIRM', 'I cancel the booking %s. This cannot be undone.'), $booking['reference'])); ?></label>
                </div>
                <button type="submit" class="btn btn-danger btn-sm"><?php echo $e($t('MR_CANCEL_SUBMIT', 'Confirm the cancellation')); ?></button>
            </form>
        </details>
    <?php else: ?>
        <p class="mb-0 small"><i class="fa-light fa-circle-info" aria-hidden="true"></i>
            <?php
            switch ($cancellation['reason']) {
                case GuestCancellation::NON_REFUNDABLE:
                    echo $e($t('MR_CANCEL_NON_REFUNDABLE', 'This booking is non-refundable. For any question, contact the hotel.'));
                    break;
                case GuestCancellation::LATE:
                    echo $e(sprintf($t('MR_CANCEL_LATE', 'The free cancellation ended on %s. To cancel now, contact the hotel: the terms of your offer apply.'), $until));
                    break;
                default:
                    echo $e($t('MR_CANCEL_ASK_HOTEL', 'To cancel this booking, contact the hotel: the terms of your offer apply.'));
            }
            ?>
        </p>
    <?php endif; ?>
</div>
