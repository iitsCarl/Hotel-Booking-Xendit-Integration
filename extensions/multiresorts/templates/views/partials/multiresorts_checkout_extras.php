<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Services the guest may add to the stay: a switch for a simple service, a
 * quantity when several can be taken; the mandatory ones are shown as
 * included. The script sends each change and the summary follows; without
 * script, the button updates the total.
 *
 * @var \DevCarl\Extensions\Multiresorts\Pricing\ExtraService[] $extrasOffered
 * @var array<int,int> $extrasChosen Service id => quantity.
 * @var string[] $extrasNights
 * @var array $extrasRooms
 */
?>
<form method="post" action="" class="mr-panel mr-extras" data-mr-extras>
    <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
    <input type="hidden" name="action" value="extras">
    <h2 class="h5 mb-1"><?php echo $e($t('MR_CUSTOMIZE_STAY', 'Customise your stay')); ?></h2>
    <p class="mr-extras__note"><?php echo $e($t('MR_CUSTOMIZE_NOTE', 'Add the services of the hotel: the total is updated at once.')); ?></p>
    <ul class="mr-extras-list nostyle">
        <?php foreach ($extrasOffered as $service):
            $quantity = $service->mandatory ? 1 : (int) ($extrasChosen[$service->id] ?? 0);
            $stayAmount = $service->amount($extrasNights, $extrasRooms, 1);
            $unit = $t('MR_PRICE_' . strtoupper($service->basis . '_' . $service->target), ''); ?>
            <li class="mr-extra<?php echo $quantity > 0 ? ' is-chosen' : ''; ?><?php echo $service->mandatory ? ' is-mandatory' : ''; ?>">
                <span class="mr-extra__icon" aria-hidden="true"><i class="fa-light fa-<?php echo HtmlUtils::classNames($service->icon !== '' ? $service->icon : 'plus'); ?>"></i></span>
                <div class="mr-extra__body">
                    <strong><?php echo $e($service->title); ?></strong>
                    <small class="mr-extra__price"><?php echo ViewHelper::cents($service->price); ?><?php echo $unit !== '' ? ' ' . $e($unit) : ''; ?></small>
                    <?php if ($service->description !== ''): ?>
                        <small><?php echo $e($service->description); ?></small>
                    <?php endif; ?>
                </div>
                <div class="mr-extra__choice">
                    <?php if ($service->mandatory): ?>
                        <span class="mr-badge mr-badge--muted"><?php echo $e($t('MR_SERVICE_INCLUDED_SHORT', 'Included')); ?></span>
                        <strong><?php echo ViewHelper::cents($stayAmount); ?></strong>
                    <?php elseif ($service->maxQuantity === 1): ?>
                        <input type="hidden" name="extras[<?php echo (int) $service->id; ?>]" value="0">
                        <label class="mr-switch">
                            <input type="checkbox" name="extras[<?php echo (int) $service->id; ?>]" value="1" data-mr-extra="<?php echo (int) $service->id; ?>"<?php echo $quantity > 0 ? ' checked' : ''; ?>>
                            <span class="mr-switch__track" aria-hidden="true"></span>
                            <span class="mr-switch__label">+ <?php echo ViewHelper::cents($stayAmount); ?></span>
                        </label>
                    <?php else: ?>
                        <label class="visually-hidden" for="mr-extra-<?php echo (int) $service->id; ?>"><?php echo $e($t('MR_QUANTITY', 'Quantity')); ?></label>
                        <select id="mr-extra-<?php echo (int) $service->id; ?>" name="extras[<?php echo (int) $service->id; ?>]" data-mr-extra="<?php echo (int) $service->id; ?>">
                            <?php for ($count = 0; $count <= $service->maxQuantity; $count++): ?>
                                <option value="<?php echo $count; ?>"<?php echo $count === $quantity ? ' selected' : ''; ?>><?php echo $count === 0 ? $e($t('MR_NONE', 'None')) : '× ' . $count; ?></option>
                            <?php endfor; ?>
                        </select>
                        <span class="mr-extra__each"><?php echo $e(sprintf($t('MR_EACH', '%s each'), strip_tags(ViewHelper::cents($stayAmount)))); ?></span>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <noscript>
        <button type="submit" class="btn btn-sm btn-primary mt-2"><?php echo $e($t('MR_UPDATE_TOTAL', 'Update the total')); ?></button>
    </noscript>
</form>
