<?php

use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Payment methods of the booking form, with what each one asks now and at
 * the hotel. Rendered again when the guest changes the services.
 *
 * @var array<string,int> $paymentOptions Method => amount asked before the arrival, in cents.
 */
?>
<div class="mr-payment-options" data-mr-payment>
    <?php foreach ($paymentOptions as $method => $due):
        $online = PaymentMethod::isOnline($method);
        $when = $isRequest
            ? $t('MR_PAY_AFTER_ACCEPTANCE', 'once the hotel accepts')
            : ($online ? $t('MR_PAY_NOW', 'now') : ($paymentDays > 0 ? sprintf($t('MR_PAY_WITHIN_DAYS', 'within %d days'), $paymentDays) : $t('MR_PAY_BEFORE_ARRIVAL', 'before the arrival')));
        $button = $isRequest
            ? $t('MR_SEND_REQUEST', 'Send my booking request')
            : ($online && $due > 0 ? sprintf($t('MR_PAY_AND_BOOK', 'Pay %s and book'), strip_tags(ViewHelper::cents($due))) : $t('MR_CONFIRM_BOOKING', 'Confirm my booking') . ' · ' . strip_tags(ViewHelper::cents($quote->total))); ?>
        <label class="mr-payment-option<?php echo $method === $paymentSelected ? ' is-selected' : ''; ?>">
            <input class="form-check-input" type="radio" name="payment" value="<?php echo $e($method); ?>" data-button="<?php echo $e($button); ?>"<?php echo $method === $paymentSelected ? ' checked' : ''; ?>>
            <span class="mr-payment-option__icon" aria-hidden="true"><i class="fa-light <?php echo $e($methodIcons[$method] ?? 'fa-check'); ?>"></i></span>
            <span class="mr-payment-option__body">
                <strong><?php echo $e($t('MR_PAYMENT_' . strtoupper($method), $method)); ?></strong>
                <small><?php echo $e($t('MR_PAYMENT_' . strtoupper($method) . '_NOTE', '')); ?></small>
            </span>
            <span class="mr-payment-option__amounts">
                <?php if ($due > 0): ?>
                    <strong><?php echo ViewHelper::cents($due); ?></strong>
                    <small><?php echo $e($when); ?></small>
                    <?php if ($due < $quote->total): ?>
                        <small><?php echo $e(sprintf($t('MR_REST_AT_HOTEL', '%s at the hotel'), strip_tags(ViewHelper::cents($quote->total - $due)))); ?></small>
                    <?php endif; ?>
                <?php else: ?>
                    <small><?php echo $e($t('MR_NOTHING_NOW', 'Nothing to pay now')); ?></small>
                <?php endif; ?>
            </span>
        </label>
    <?php endforeach; ?>
</div>
<?php if ($isRequest && array_filter(array_keys($paymentOptions), [PaymentMethod::class, 'isPrepaid']) !== []): ?>
    <p class="small text-muted mt-2 mb-0"><?php echo $e($t('MR_REQUEST_PAYMENT_NOTE', 'Nothing is charged before the hotel accepts your request; the prepayment is then asked by e-mail.')); ?></p>
<?php endif; ?>
