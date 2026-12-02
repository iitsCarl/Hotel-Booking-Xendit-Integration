<?php

use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ("Direct access not permitted");

$siteContext = DevCarl\Services\SiteContext::get();
$myPage = $siteContext->currentPage;
$articles = $myPage->getSingleFeaturedHomeArticle();

foreach($articles as $article_id => $article){ ?>

    <article class="container appear" data-anim="animate__fadeInUp" itemscope itemtype="https://schema.org/Article">
        <div class="row">
            <div class="col-xl-6 col-lg-6 pe-xl-5 ps-xl-5 col-12">
                <figure class="image">
                    <?php
                    $img = $article->getMainImage('big', false);
                    if(!empty($img['path'])){ ?>
                        <img itemprop="image" alt="<?php echo HtmlUtils::escape($article->title); ?>" data-src="<?php echo HtmlUtils::url($img['path']); ?>" width="<?php echo (int) $img['w']; ?>" height="<?php echo (int) $img['h']; ?>" class="img-fluid lazy" loading="lazy" decoding="async">
                        <?php
                    } ?>
                </figure>
            </div>
            <div class="col-xl-6 col-lg-6 col-12 mt-5 mt-lg-0">
                <p class="heading-eyebrow h5"><?php echo HtmlUtils::escape($siteContext->texts['WHATS_NEW'] ?? ''); ?></p>
                <h2 itemprop="headline"><?php echo HtmlUtils::escape($article->title); ?></h2>
                <?php echo HtmlUtils::escape(StrUtils::strtrunc(StrUtils::ripTags($article->text), 500)); ?>
                <meta itemprop="author" content="<?php echo HtmlUtils::escape(PMS_OWNER); ?>">
                <p class="mt20">
                    <a itemprop="url" href="<?php echo HtmlUtils::url($article->path); ?>" class="btn btn-primary" title="<?php echo HtmlUtils::escape($article->title); ?>"><?php echo HtmlUtils::escape($siteContext->texts['READMORE'] ?? ''); ?></a>
                </p>
            </div>
        </div>
</article>
    <?php
} ?>
