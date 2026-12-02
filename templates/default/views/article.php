<?php
//-----------------------------------
// CSS / JS used in this model

use DevCarl\Core\Services\AssetsManager;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

AssetsManager::addCss(DOCBASE . 'assets/js/plugins/lazyloader/lazyloader.css');
AssetsManager::addJs(DOCBASE . 'assets/js/plugins/lazyloader/lazyloader.js');

AssetsManager::addJs(DOCBASE . 'assets/vendor/isotope/isotope-3.0.6.pkgd.min.js');

//-----------------------------------
// Article model ?>

<article id="page">

    <?php 
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myPage->renderWidgets('main_before'); ?>
    
    <div class="content section-padding">
        <div class="container">
            <div class="row">
                <?php
                $hasLeftWidgets = !empty($myPage->widgets['left']);
                $hasRightWidgets = !empty($myPage->widgets['right']);
                $sidebarColumnWidth = $hasLeftWidgets && $hasRightWidgets ? 3 : 4;
                $mainColumnWidth = 12
                    - ($hasLeftWidgets ? $sidebarColumnWidth : 0)
                    - ($hasRightWidgets ? $sidebarColumnWidth : 0);

                if ($hasLeftWidgets) { ?>
                    <aside class="col-12 col-lg-<?php echo (int) $sidebarColumnWidth; ?> mb-4 mb-lg-0">
                        <div class="main-sidebar">
                            <?php $myPage->renderWidgets('left'); ?>
                        </div>
                    </aside>
                    <?php
                } ?>

                <div class="col-12 col-lg-<?php echo (int) $mainColumnWidth; ?>">
                    <div class="row">
                <div class="col-sm-6 mb10">
                    <?php echo $myArticle->text; ?>
                </div>
                <div class="col-sm-6 mb10">
                    <?php
                    //-----------------------------------
                    // Article main image
                    $img = $myArticle->getMainImage();
                    if(!empty($img)){ ?>

                        <a href="<?php echo HtmlUtils::url($img['path']); ?>" class="image-link">
                            <img alt="<?php echo HtmlUtils::escape($img['label']); ?>" data-src="<?php echo HtmlUtils::url($img['path']); ?>" class="img-fluid lazy" width="<?php echo (int) $img['w']; ?>" height="<?php echo (int) $img['h']; ?>" loading="lazy" decoding="async">
                        </a>

                        <?php
                    } ?>
                </div>

                <?php
                //-----------------------------------
                // Article videos gallery
                $vids = array_values(array_filter(
                    array_slice($myArticle->getVideos(), 1),
                    static function ($video) {
                        $videoPath = parse_url((string) ($video['url'] ?? ''), PHP_URL_PATH);
                        return is_string($videoPath)
                            && strtolower(pathinfo($videoPath, PATHINFO_EXTENSION)) === 'mp4';
                    }
                ));
                if(!empty($vids)){ ?>

                    <div class="col-sm-12">
                        <div class="row grid mb40">
                            <?php
                            foreach($vids as $video){ ?>

                                <div class="col-lg-4 col-md-6 grid-item">
                                    <div class="video-background">
                                        <video autoplay muted playsinline loop preload="none" class="lazy-video" aria-hidden="true" tabindex="-1">
                                            <source data-src="<?php echo HtmlUtils::url($video['url']); ?>" type="video/mp4">
                                        </video>
                                        <div class="video-content text-white col-12 col-xxl-6"><?php echo HtmlUtils::escape($video['label']); ?></div>
                                    </div>
                                </div>

                                <?php
                            } ?>
                        </div>
                    </div>
                    <?php
                } ?>

                <?php
                //-----------------------------------
                // Article images gallery
                $imgs = $myArticle->getImages();
                if(count($imgs) > 1){ ?>

                    <div class="col-sm-12">
                        <div class="row grid mb40">
                            <?php
                            for($i = 1; $i < count($imgs); $i++){ ?>

                                <div class="col-lg-4 col-md-6 grid-item">
                                    <div class="project-item-box">
                                        <a href="<?php echo HtmlUtils::url($imgs[$i]['url']); ?>" class="project-thumb bg-cover image-link" style="background-image: url('<?php echo HtmlUtils::url($imgs[$i]['url']); ?>')" aria-label="<?php echo HtmlUtils::escape($imgs[$i]['label']); ?>"></a>
                                        <div class="content-wrap">
                                            <div class="contents">
                                                <span><?php echo HtmlUtils::escape($imgs[$i]['label']); ?></span>
                                            </div>
                                        </div>
                                        <a href="<?php echo HtmlUtils::url($imgs[$i]['url']); ?>" class="image-link project-link" aria-label="<?php echo HtmlUtils::escape($imgs[$i]['label']); ?>"><i class="fa-light fa-plus" aria-hidden="true"></i></a>
                                    </div>
                                </div>

                                <?php
                            } ?>
                        </div>
                    </div>
                    <?php
                } ?>
                    </div>
			
                    <div class="mb40">
                        <?php
                        //-----------------------------------
                        // Related articles
                        require __DIR__ . '/../widgets/articles_grid.php'; ?>
                    </div>

                    <?php
                    //-----------------------------------
                    // Comments if enabled
                    include __DIR__ . '/partials/comments.php'; ?>
                </div>

                <?php
                if ($hasRightWidgets) { ?>
                    <aside class="col-12 col-lg-<?php echo (int) $sidebarColumnWidth; ?> mt-4 mt-lg-0">
                        <div class="main-sidebar">
                            <?php $myPage->renderWidgets('right'); ?>
                        </div>
                    </aside>
                    <?php
                } ?>
            </div>
        </div>
    </div>
    <?php $myPage->renderWidgets('main_after'); ?>
</article>
