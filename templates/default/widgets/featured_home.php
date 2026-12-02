<?php

use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die("Direct access not permitted");

$siteContext = DevCarl\Services\SiteContext::get();
$myPage = $siteContext->currentPage;
$articles = $myPage->getFeaturedHomeArticles();

if (!empty($articles)) { ?>
    <div class="container">
        <div class="row featured-cards">
            <?php
            foreach ($articles as $article_id => $article) { ?>

                <article class="article-<?php echo (int) $article_id; ?> col-lg-4 over appear" data-anim="animate__fadeInUp" itemscope itemtype="https://schema.org/Article">
                    <div class="single-service-card">
                        <a itemprop="url" href="<?php echo HtmlUtils::url($article->path); ?>" title="<?php echo HtmlUtils::escape($article->title); ?>">
                            <?php
                            // Get the main image using pms_getMainImage
                            $img = $article->getMainImage('medium', false);
                            if (!empty($img['path'])) { ?>
                                <figure class="img-container md lazy">
                                    <img itemprop="image" alt="<?php echo HtmlUtils::escape($article->title); ?>" data-src="<?php echo HtmlUtils::url($img['path']); ?>" width="<?php echo (int) $img['w']; ?>" height="<?php echo (int) $img['h']; ?>" loading="lazy" decoding="async">
                                </figure>
                                <?php
                            } ?>
                        </a>
                        <div class="content">
                            <a itemprop="url" href="<?php echo HtmlUtils::url($article->path); ?>">
                                <h3 itemprop="headline"><?php echo HtmlUtils::escape($article->title); ?></h3>
                            </a>
                            <h4 itemprop="alternativeHeadline" class="heading-eyebrow"><?php echo HtmlUtils::escape($article->subtitle); ?></h4>
                            <p>
                                <?php echo HtmlUtils::escape(StrUtils::strtrunc(strip_tags($article->short_text ?? ''), 150)); ?>
                            </p>
                            <meta itemprop="author" content="<?php echo HtmlUtils::escape(PMS_OWNER); ?>">
                            <a class="read-more" itemprop="url" href="<?php echo HtmlUtils::url($article->path); ?>" title="<?php echo HtmlUtils::escape($article->title); ?>"><?php echo HtmlUtils::escape($siteContext->texts['READMORE'] ?? ''); ?> <i class="fa-light fa-arrow-right"></i></a>
                        </div>
                    </div>
                </article>
                <?php
            } ?>
        </div>
    </div>
    <?php
} ?>
