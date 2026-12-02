<?php

use DevCarl\Common\Core\Extensions\Hooks;
use DevCarl\Common\Utils\UrlUtils;

//-----------------------------------
// Privacy policy: the text of the page, then the processing of the loaded
// extensions (hook front.privacy), so that the policy follows what the site
// really does. ?>

<section id="page" class="privacy-policy">

    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myPage->renderWidgets('main_before'); ?>

    <div class="content section-padding">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-10 col-xl-9 privacy-policy__text" itemprop="text">
                    <?php
                    echo $myPage->text;
                    Hooks::dispatch('front.privacy', $myPage, $siteContext); ?>
                </div>
            </div>
        </div>
    </div>

    <?php $myPage->renderWidgets('main_after'); ?>

</section>
