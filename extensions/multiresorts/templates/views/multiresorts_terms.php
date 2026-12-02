<?php

use DevCarl\Common\Utils\UrlUtils;

debug_backtrace() || die('Direct access not permitted');

/*
 * Booking conditions page (page model multiresorts_terms): the text of the
 * page, edited in the Pages module, linked from the booking form.
 */
?>
<section id="page" class="mr-terms">
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myPage->renderWidgets('main_before');
    ?>
    <div class="content section-padding" itemprop="text">
        <div class="container">
            <?php echo $myPage->text; ?>
        </div>
    </div>
    <?php $myPage->renderWidgets('main_after'); ?>
</section>
