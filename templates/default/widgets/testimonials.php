<?php

use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die("Direct access not permitted");

$siteContext = DevCarl\Services\SiteContext::get();
$comments = $siteContext->currentPage->itemComments;
$filledStar = '<svg class="testimonial-star" width="1em" height="1em" viewBox="0 0 24 24" fill="currentColor" focusable="false" style="vertical-align:-0.125em">'
    . '<path d="M12 2.5l2.94 5.96 6.58.96-4.76 4.64 1.12 6.55L12 17.52l-5.88 3.09 1.12-6.55L2.48 9.42l6.58-.96z"/></svg>';

if(!empty($comments)) { ?>

    <div class="container">
        
        <?php echo HtmlUtils::sanitizeRichText($widget->content); ?>

        <div class="testimonial-carousel-list owl-carousel owlWrapper mt-5" data-dot-label="<?php echo HtmlUtils::escape($siteContext->texts['TESTIMONIAL'] ?? 'Testimonial'); ?>" role="region" aria-roledescription="carousel" aria-label="<?php echo HtmlUtils::escape($widget->title ?: ($siteContext->texts['TESTIMONIALS'] ?? 'Testimonials')); ?>">
                <?php
                foreach ($comments as $i => $row) { ?>

                    <div class="item mb20">
                        <div class="single-testimonial-carousel">
                            <?php
                            $rating = max(0, min(5, (int) $row['rating'])); ?>
                            <span class="visually-hidden"><?php echo HtmlUtils::escape(
                                ($siteContext->texts['RATINGS'] ?? 'Rating') . ': ' . $rating . ' ' .
                                ($siteContext->texts['FOR_A_TOTAL_OF'] ?? 'out of') . ' 5'
                            ); ?></span>
                            <span class="testimonial-rating" aria-hidden="true"><?php
                                // Filled stars must stay filled: the self-hosted icon
                                // subset only has the outlined (light) star.
                                for($star = 0; $star < $rating; $star++) echo $filledStar . '&nbsp;';
                            ?></span>

                            <p>
                                <?php echo nl2br(HtmlUtils::escape(StrUtils::strtrunc($row['msg'], 600))); ?>
                            </p>
                            <span class="testimonial-author"><b><?php echo HtmlUtils::escape(mb_strtoupper($row['name'], 'UTF-8')); ?></b> <?php echo HtmlUtils::escape($row['title'] ?? ''); ?></span>
                        </div>
                    </div>

                    <?php
                } ?>
        </div>
    </div>
    
    <?php
} ?>
