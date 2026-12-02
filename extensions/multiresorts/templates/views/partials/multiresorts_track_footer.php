<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Under a row of cards scrolled sideways (data-mr-track): the link to all the
 * items, and the buttons scrolling the row, shown by the script only when the
 * row overflows.
 *
 * @var string $trackId Id of the row.
 * @var string $trackMore Page of all the items, or ''.
 * @var string $trackMoreLabel
 */
?>
<div class="mr-track__footer">
    <?php if ($trackMore !== ''): ?>
        <a class="mr-link-more" href="<?php echo HtmlUtils::url($trackMore); ?>"><?php echo HtmlUtils::escape($trackMoreLabel); ?> <i class="fa-light fa-arrow-right" aria-hidden="true"></i></a>
    <?php endif; ?>
    <div class="mr-track__nav" data-mr-track-nav="<?php echo HtmlUtils::escape($trackId); ?>" hidden>
        <button type="button" class="mr-track__button" data-mr-track-prev aria-controls="<?php echo HtmlUtils::escape($trackId); ?>" aria-label="<?php echo HtmlUtils::escape(ViewHelper::text('MR_PREVIOUS', 'Previous')); ?>"><i class="fa-light fa-arrow-left" aria-hidden="true"></i></button>
        <button type="button" class="mr-track__button" data-mr-track-next aria-controls="<?php echo HtmlUtils::escape($trackId); ?>" aria-label="<?php echo HtmlUtils::escape(ViewHelper::text('MR_NEXT', 'Next')); ?>"><i class="fa-light fa-arrow-right" aria-hidden="true"></i></button>
    </div>
</div>
