<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ('Direct access not permitted');

$siteContext = DevCarl\Services\SiteContext::get();
$articles = $siteContext->getArticles([
    'limit' => 4,
    'sort' => 'latest'
]); ?>

<div class="d-flex justify-content-between">

    <?php
    foreach($articles as $i => $article){ ?>
        <?php $img = $article->getMainImage('small'); ?>
        <?php if (!empty($img['path'])) { ?>
            <a href="<?php echo HtmlUtils::url($article->path); ?>" title="<?php echo HtmlUtils::escape($article->title); ?>" class="img-container sm float-start tips">
                <img data-src="<?php echo HtmlUtils::url($img['path']); ?>" width="<?php echo (int) $img['w']; ?>" height="<?php echo (int) $img['h']; ?>" alt="<?php echo HtmlUtils::escape($article->title); ?>" class="lazy" loading="lazy" decoding="async">
            </a>
        <?php } ?>

        <?php
    } ?>

</div>
