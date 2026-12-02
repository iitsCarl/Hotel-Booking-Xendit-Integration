<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

ViewHelper::addStyles();

/**
 * @var \DevCarl\Extensions\Multiresorts\Models\HotelActivity[] $activities
 * @var string $today
 */
?>
<section id="page" class="mr-activities-page">
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myPage->renderWidgets('main_before');
    ?>
    <div class="content section-padding">
        <div class="container">
            <?php if (trim(strip_tags((string) $myPage->text)) !== ''): ?>
                <div class="mr-intro mb-5"><?php echo $myPage->text; ?></div>
            <?php endif; ?>

            <?php if (empty($activities)): ?>
                <p class="mr-empty"><?php echo HtmlUtils::escape(ViewHelper::text('MR_NO_ACTIVITY', 'No activity is offered yet.')); ?></p>
            <?php else: ?>
                <p class="mr-hint"><i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo HtmlUtils::escape(ViewHelper::anyStandalone($activities)
                    ? ViewHelper::text('MR_ACTIVITIES_BOOK_NOTE', 'Add the activities to your stay at the options step, or book them on their own from their page.')
                    : ViewHelper::text('MR_ACTIVITY_WITH_STAY', 'The activities are booked with a stay: choose your dates and rooms, then add them at the options step.')); ?></p>
                <div class="row g-4">
                    <?php foreach ($activities as $activityItem) {
                        $activityHotels = $severalHotels ?? true;
                        require UrlUtils::getFromTemplate('views/partials/multiresorts_activity_card.php', false);
                    } ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php $myPage->renderWidgets('main_after'); ?>
</section>
