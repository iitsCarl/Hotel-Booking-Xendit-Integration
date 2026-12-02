<?php

use DevCarl\Core\Services\AssetsManager;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

AssetsManager::addCss(DOCBASE . 'assets/vendor/owl-carousel/owl.carousel-2.3.4.min.css');
AssetsManager::addCss(DOCBASE . 'assets/vendor/owl-carousel/owl.theme.default-2.3.4.min.css');
AssetsManager::addJs(DOCBASE . 'assets/vendor/owl-carousel/owl.carousel-2.3.4.min.js');

//-----------------------------------
// Top of the page: the slideshow widget (Widgets module), before the content.
$myPage->renderWidgets('hero'); ?>

<section class="content">

    <!-- Widgets before the main content -->
    <?php $myPage->renderWidgets('main_before');

    // The text of the page, between the widgets, when it has one: an empty block would widen the space between them.
    $hasText = trim(strip_tags((string) $myPage->text, '<img><picture><video><iframe><svg>')) !== '';
    if ($hasText || trim((string) $myPage->title) !== '' || trim((string) $myPage->subtitle) !== '') { ?>

    <div class="container page-text">
        <section class="row justify-content-center appear" data-anim="animate__fadeInUp">
            <div class="col-md-8 text-center">
                <p class="heading-eyebrow h5"><?php echo HtmlUtils::escape($myPage->subtitle); ?></p>
                <?php
                // Slide legends carry the page h1 when the slideshow is shown.
                $titleTag = empty($slides) ? 'h1' : 'h2'; ?>
                <<?php echo $titleTag; ?> class="h2 col-xl-6 col-lg-8 mb-4 offset-xl-3 offset-lg-2 col-12"><?php echo HtmlUtils::escape($myPage->title); ?></<?php echo $titleTag; ?>>

                <?php echo $myPage->text; ?>
            </div>
        </section>
    </div>

        <?php
    } ?>

    <!-- Widgets after the main content -->
    <?php $myPage->renderWidgets('main_after'); ?>

</section>
