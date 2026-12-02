<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Summary of the booking being made: hotel, dates, rooms, services, taxes and
 * total. Rendered again when the guest changes the services.
 *
 * @var \DevCarl\Extensions\Multiresorts\Models\Hotel $hotel
 * @var \DevCarl\Extensions\Multiresorts\Booking\Cart $cart
 * @var \DevCarl\Extensions\Multiresorts\Booking\CartQuote $quote
 */
?>
    <h2 class="h5 mb-1"><?php echo $e($hotel->title); ?></h2>
    <?php echo ViewHelper::stars($hotel->stars); ?>
    <?php if (!empty($activityOnly)): ?>
    <dl class="mr-stay-dates">
        <div>
            <dt><?php echo $e($cart->arrival() === $cart->departure() ? $t('MR_ACTIVITY_DATE', 'Date') : $t('MR_ACTIVITY_DATES', 'Dates')); ?></dt>
            <dd><?php echo $e($cart->arrival() === $cart->departure() ? ViewHelper::date($cart->arrival()) : ViewHelper::date($cart->arrival(), 'd MMM') . ' → ' . ViewHelper::date($cart->departure())); ?></dd>
        </div>
    </dl>
    <?php else: ?>
    <dl class="mr-stay-dates">
        <div>
            <dt><?php echo $e($t('MR_CHECK_IN', 'Check-in')); ?></dt>
            <dd><?php echo $e(ViewHelper::date($cart->arrival())); ?><?php if ($hotel->checkIn !== ''): ?> <small><?php echo $e(sprintf($t('MR_FROM_TIME', 'from %s'), $hotel->checkIn)); ?></small><?php endif; ?></dd>
        </div>
        <div>
            <dt><?php echo $e($t('MR_CHECK_OUT', 'Check-out')); ?></dt>
            <dd><?php echo $e(ViewHelper::date($cart->departure())); ?><?php if ($hotel->checkOut !== ''): ?> <small><?php echo $e(sprintf($t('MR_UNTIL_TIME', 'until %s'), $hotel->checkOut)); ?></small><?php endif; ?></dd>
        </div>
    </dl>
    <?php endif; ?>
    <ul class="mr-lines nostyle">
        <?php foreach ($quote->lines as $line): ?>
            <li class="<?php echo $line->isBookable() ? '' : 'is-unavailable'; ?>">
                <div>
                    <strong><?php echo $e($roomTitles[$line->item['room']] ?? ''); ?></strong>
                    <?php if ($line->offer !== null): ?>
                        <small><?php echo $e($offerText($line->offer->plan->title, $line->offer->plan->mealPlan)); ?></small>
                    <?php endif; ?>
                    <small><?php echo $e($guestsText((int) $line->item['adults'], $line->item['ages'])); ?></small>
                    <?php if ($line->error !== null): ?>
                        <small class="text-danger"><?php echo $e($t($line->error, $t('MR_UNAVAILABLE_DATES', 'Not available on these dates'))); ?></small>
                    <?php endif; ?>
                </div>
                <span>
                    <?php echo $line->offer !== null ? ViewHelper::cents($line->offer->roomAmount) : ''; ?>
                    <form method="post" action="" class="d-inline">
                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                        <input type="hidden" name="action" value="remove">
                        <input type="hidden" name="item" value="<?php echo $e($line->item['key']); ?>">
                        <button type="submit" class="btn btn-link btn-sm p-0 ms-2 text-muted" title="<?php echo $e($t('MR_REMOVE_ROOM', 'Remove this room')); ?>" aria-label="<?php echo $e($t('MR_REMOVE_ROOM', 'Remove this room')); ?>"><i class="fa-light fa-xmark" aria-hidden="true"></i></button>
                    </form>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($quote->extras !== []): ?>
        <ul class="mr-lines mr-lines--extras nostyle">
            <?php foreach ($quote->extras as $extra): ?>
                <li>
                    <div>
                        <strong><?php echo $e($extra['service']->title); ?><?php echo $extra['quantity'] > 1 ? ' × ' . (int) $extra['quantity'] : ''; ?></strong>
                        <?php if ($extra['service']->mandatory): ?><small><?php echo $e($t('MR_SERVICE_INCLUDED', 'Mandatory, included in the price')); ?></small><?php endif; ?>
                    </div>
                    <span><?php echo ViewHelper::cents($extra['amount']); ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($quote->activities !== []): ?>
        <ul class="mr-lines mr-lines--extras nostyle">
            <?php foreach ($quote->activities as $activityLine): ?>
                <li class="<?php echo $activityLine['error'] !== null ? 'is-unavailable' : ''; ?>">
                    <div>
                        <strong><?php echo $e($activityLine['activity'] !== null ? $activityLine['activity']->title : ''); ?></strong>
                        <small><?php echo $e(ViewHelper::date($activityLine['item']['date'], 'EEE d MMM') . ' · ' . $activityLine['item']['time']); ?></small>
                        <?php if ($activityLine['error'] !== null): ?><small class="text-danger"><?php echo $e($t($activityLine['error'], $activityLine['error'])); ?></small><?php endif; ?>
                    </div>
                    <span><?php echo $activityLine['error'] === null ? ViewHelper::cents($activityLine['amount']) : ''; ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($quote->discount > 0): ?>
        <ul class="mr-lines mr-lines--discount nostyle">
            <li>
                <div>
                    <strong><?php echo $e(sprintf($t('MR_COUPON_DISCOUNT', 'Code %s'), $quote->coupon->code)); ?></strong>
                    <form method="post" action="" class="d-inline" data-mr-coupon-remove>
                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                        <input type="hidden" name="action" value="coupon">
                        <input type="hidden" name="coupon" value="">
                        <button type="submit" class="mr-link-button"><?php echo $e($t('MR_COUPON_REMOVE', 'Remove')); ?></button>
                    </form>
                </div>
                <span>− <?php echo ViewHelper::cents($quote->discount); ?></span>
            </li>
        </ul>
    <?php endif; ?>
    <ul class="mr-totals nostyle">
        <?php foreach ($quote->taxes as $taxLine): ?>
            <li class="<?php echo $taxLine['tax']->isIncluded() ? 'is-included' : ''; ?>">
                <span><?php echo $e($taxLine['tax']->isIncluded() ? sprintf($t('MR_TAX_INCLUDED', '%s included'), $taxLine['tax']->name) : $taxLine['tax']->name); ?></span>
                <span><?php echo ViewHelper::cents($taxLine['amount']); ?></span>
            </li>
        <?php endforeach; ?>
        <li class="mr-totals__total">
            <span><?php echo $e($t('MR_TOTAL', 'Total')); ?></span>
            <span><?php echo ViewHelper::cents($quote->total); ?></span>
        </li>
    </ul>
    <?php if (ViewHelper::currencyNote($quote->total) !== ''): ?>
        <p class="mr-currency-note"><i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo $e(ViewHelper::currencyNote($quote->total)); ?></p>
    <?php endif; ?>
    <?php if ($quote->coupon === null && empty($activityOnly)): ?>
        <form method="post" action="" class="mr-coupon" data-mr-coupon>
            <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
            <input type="hidden" name="action" value="coupon">
            <label for="mr-coupon-code"><?php echo $e($t('MR_COUPON', 'Promo code')); ?></label>
            <div class="mr-coupon__field">
                <input type="text" id="mr-coupon-code" name="coupon" value="<?php echo $e($cart->coupon()); ?>" maxlength="50" autocomplete="off" spellcheck="false"<?php echo $quote->couponError !== null ? ' aria-invalid="true" aria-describedby="mr-coupon-error"' : ''; ?>>
                <button type="submit"><?php echo $e($t('MR_COUPON_APPLY', 'Apply')); ?></button>
            </div>
            <?php if ($quote->couponError !== null): ?>
                <p class="mr-coupon__error" id="mr-coupon-error"><?php echo $e($t($quote->couponError, $quote->couponError)); ?></p>
            <?php endif; ?>
        </form>
    <?php endif; ?>
    <?php if ($changeUrl !== ''): ?>
        <a class="mr-change-selection" href="<?php echo HtmlUtils::url($changeUrl); ?>"><i class="fa-light fa-pen" aria-hidden="true"></i> <?php echo $e($t('MR_CHANGE_SELECTION', 'Change my selection')); ?></a>
    <?php endif; ?>
