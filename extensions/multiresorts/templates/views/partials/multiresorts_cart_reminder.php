<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Card "Complete your booking" at the bottom of the pages of the site, for
 * the rooms (or the activities booked alone) chosen and not booked yet. A
 * theme may replace this file.
 *
 * @var array<string,mixed> $reminder See CartReminder.
 */
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
$t = [ViewHelper::class, 'text'];
$nights = sprintf($reminder['nights'] > 1 ? $t('MR_N_NIGHTS', '%d nights') : $t('MR_N_NIGHT', '%d night'), $reminder['nights']);
$rooms = sprintf($reminder['rooms'] > 1 ? $t('MR_N_ROOMS', '%d rooms') : $t('MR_N_ROOM', '%d room'), $reminder['rooms']);
$activityOnly = !empty($reminder['activityOnly']);
if ($activityOnly) {
    $count = (int) ($reminder['activities'] ?? 0);
    $rooms = sprintf($count > 1 ? $t('MR_N_ACTIVITIES', '%d activities') : $t('MR_N_ACTIVITY', '%d activity'), $count);
}
$dates = $reminder['arrival'] === $reminder['departure']
    ? ViewHelper::date($reminder['arrival'], 'd MMM y')
    : ViewHelper::date($reminder['arrival'], 'd MMM') . ' → ' . ViewHelper::date($reminder['departure'], 'd MMM y');
?>
<aside id="mr-cart-reminder" class="mr-cart-reminder<?php echo $reminder['bookable'] ? '' : ' is-gone'; ?>" data-cart="<?php echo $e($reminder['signature']); ?>" aria-label="<?php echo $e($t('MR_CART_REMINDER_TITLE', 'Complete your booking')); ?>">
    <?php if ($reminder['image'] !== ''): ?>
        <img class="mr-cart-reminder__image" src="<?php echo $e($reminder['image']); ?>" alt="" width="64" height="64">
    <?php endif; ?>
    <div class="mr-cart-reminder__body">
        <p class="mr-cart-reminder__title"><?php echo $e($t('MR_CART_REMINDER_TITLE', 'Complete your booking')); ?></p>
        <p class="mr-cart-reminder__stay">
            <strong><?php echo $e($reminder['hotel']); ?></strong>
            <span><?php echo $e($dates); ?></span>
            <span><?php echo $e($activityOnly ? $rooms : $nights . ' · ' . $rooms); ?></span>
        </p>
        <?php if ($reminder['bookable']): ?>
            <p class="mr-cart-reminder__footer">
                <span class="mr-cart-reminder__total"><?php echo ViewHelper::cents((int) $reminder['total']); ?></span>
                <a class="mr-cart-reminder__action" href="<?php echo HtmlUtils::url($reminder['bookingUrl']); ?>"><?php echo $e($t('MR_CART_REMINDER_ACTION', 'Continue')); ?></a>
            </p>
        <?php else: ?>
            <p class="mr-cart-reminder__gone"><?php echo $e($activityOnly ? $t('MR_CART_REMINDER_GONE_ACTIVITY', 'These sessions are no longer available.') : $t('MR_CART_REMINDER_GONE', 'These rooms are no longer available for these dates.')); ?></p>
            <?php if ($reminder['roomsUrl'] !== ''): ?>
                <p class="mr-cart-reminder__footer">
                    <a class="mr-cart-reminder__action" href="<?php echo HtmlUtils::url($reminder['roomsUrl']); ?>"><?php echo $e($t('MR_CART_REMINDER_OTHER', 'See the rooms available')); ?></a>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <button type="button" class="mr-cart-reminder__close" data-mr-dismiss aria-label="<?php echo $e($t('MR_CART_REMINDER_HIDE', 'Hide')); ?>">&times;</button>
</aside>
<script>
    // Hidden by its visitor, the card stays hidden for this choice during the
    // session. It waits for the cookie banner of the default theme to be
    // answered, and lifts above it the buttons of the theme fixed at the bottom
    // of the screen in the same column ("back to top", "Cookies").
    (function () {
        var card = document.getElementById('mr-cart-reminder');
        if (!card) {
            return;
        }
        var key = 'mr-cart-reminder:' + card.getAttribute('data-cart');
        var banner = document.getElementById('cookie-banner');
        var buttons = ['toTop', 'cookie-open'].map(function (id) {
            return document.getElementById(id);
        }).filter(function (button) {
            return button !== null;
        });
        var closed = false;
        try {
            closed = window.sessionStorage.getItem(key) === '1';
        } catch (error) {
        }
        var shown = function (element) {
            return element !== null && !element.classList.contains('d-none') && element.getClientRects().length > 0;
        };
        // A button put below the screen by the theme (hidden) stays there. The
        // place set by the theme is read, not the computed one, which lags
        // behind during a transition.
        var lift = function (button) {
            var value = '';
            var bottom = parseFloat(button.style.bottom || window.getComputedStyle(button).bottom);
            if (!card.hidden && shown(button) && bottom >= 0) {
                var place = button.getBoundingClientRect();
                var area = card.getBoundingClientRect();
                var above = parseFloat(window.getComputedStyle(card).bottom) + card.offsetHeight + 12 - bottom;
                if (place.left < area.right && place.right > area.left && above > 0) {
                    value = 'translateY(' + (-above) + 'px)';
                }
            }
            if (button.style.transform !== value) {
                button.style.transform = value;
            }
        };
        var update = function () {
            card.hidden = closed || shown(banner);
            buttons.forEach(lift);
        };
        // Once the page has loaded: the theme has shown its banner by then.
        card.hidden = true;
        window.addEventListener('load', function () {
            update();
            if ('MutationObserver' in window) {
                var observer = new MutationObserver(update);
                buttons.concat(banner !== null ? [banner] : []).forEach(function (element) {
                    observer.observe(element, {attributes: true, attributeFilter: ['class', 'style', 'hidden']});
                });
            }
            window.addEventListener('resize', update);
        });
        card.querySelector('[data-mr-dismiss]').addEventListener('click', function () {
            closed = true;
            update();
            try {
                window.sessionStorage.setItem(key, '1');
            } catch (error) {
            }
        });
    })();
</script>
