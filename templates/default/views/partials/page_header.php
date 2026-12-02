<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Core\Services\AssetsManager;

debug_backtrace() || die ("Direct access not permitted");

$pageBanner = $myPage->getMainImagePath('big', false, 1500);
// Articles and extension items are displayed under their page.
$myContent = $myArticle ?? ($myItem ?? null);
if(!isset($myContent)) $img = $pageBanner;
else {
    $img = $myContent->getMainImagePath('big', false, 1500);
    if(empty($img)) $img = $pageBanner;
}
// The banner is a CSS background, invisible to the preload scanner.
if (!empty($img)) AssetsManager::preloadImage($img);

// Top of the page: a slideshow placed in the Widgets module, above the title of the page.
$myPage->renderWidgets('hero'); ?>

<div class="page-banner-wrap bg-cover<?php echo empty($img) ? ' no-image' : ''; ?>"<?php if (!empty($img)) { ?> style="background-image: url('<?php echo HtmlUtils::url($img, ''); ?>')"<?php } ?>>
    <div class="container">
        <div class="row">
            <div class="col-12 col-lg-12">
                <div class="page-heading text-white">
                    <h1 itemprop="name"><?php echo HtmlUtils::escape($myView->title); ?></h1>
                    <?php if(!empty($myView->subtitle)) echo '<p class="lead mb0">' . HtmlUtils::escape($myView->subtitle) . '</p>'; ?>
                </div>
                <div class="breadcrumb-wrap">
                    <nav>
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="<?php echo HtmlUtils::url($siteContext->getHome()->path); ?>" title="<?php echo HtmlUtils::escape($siteContext->getHome()->title); ?>"><?php echo HtmlUtils::escape($siteContext->getHome()->name); ?></a></li>
                            
                            <?php
                            foreach($myPage->breadcrumbs as $id_parent){
                                if(isset($siteContext->allPages[$id_parent])){ ?>

                                    <li class="breadcrumb-item">
                                        <a href="<?php echo HtmlUtils::url($siteContext->allPages[$id_parent]->path); ?>" title="<?php echo HtmlUtils::escape($siteContext->allPages[$id_parent]->title); ?>">
                                            <?php echo HtmlUtils::escape($siteContext->allPages[$id_parent]->name); ?>
                                        </a>
                                    </li>

                                    <?php
                                }
                            }
                            if(!empty($myContent)){ ?>
                                <li class="breadcrumb-item active" aria-current="page"><a href="<?php echo HtmlUtils::url($myPage->path); ?>" title="<?php echo HtmlUtils::escape($myPage->title); ?>"><?php echo HtmlUtils::escape($myPage->name); ?></a></li>
                                <?php
                            } ?>
                            <li class="breadcrumb-item active" aria-current="page"><?php echo HtmlUtils::escape($myView->name); ?></li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</div>
