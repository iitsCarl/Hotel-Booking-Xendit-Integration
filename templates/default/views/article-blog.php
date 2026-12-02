<?php

use DevCarl\Core\Services\AssetsManager;
use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\UrlUtils;

//-----------------------------------
// CSS / JS used in this model
AssetsManager::addCss(DOCBASE . 'assets/js/plugins/lazyloader/lazyloader.css');
AssetsManager::addJs(DOCBASE . 'assets/js/plugins/lazyloader/lazyloader.js');

AssetsManager::addJs(DOCBASE . 'assets/js/plugins/c-share/jquery.c-share.js'); ?>

<article itemscope itemtype="http://schema.org/BlogPosting" itemprop="mainEntity" id="page">
    
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myPage->renderWidgets('main_before'); ?>
    
    <div class="content section-padding blog-wrapper news-wrapper">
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
                    <div class="blog-post-details border-wrap">
                        <div class="single-blog-post post-details">
                            <div class="post-content">
                                <h2><?php echo HtmlUtils::escape($myArticle->title); ?></h2>

                                <div class="post-meta">
                                    <i class="fa-light fa-fw fa-thumbtack"></i> 
                                    <span>
                                        <?php $articleDate = (int) ($myArticle->publish_date ?: $myArticle->add_date); ?>
                                        <time itemprop="dateCreated datePublished dateModified" datetime="<?php echo HtmlUtils::escape(date('c', $articleDate)); ?>">
                                            <?php echo HtmlUtils::escape((!PMS_RTL_DIR) ? DateUtils::strftime(PMS_DATE_FORMAT, $articleDate) : DateUtils::strftime('%F', $articleDate)); ?>
                                        </time>
                                    </span>
                                    <i class="fa-light fa-fw fa-comment"></i> <span><?php echo (int) $myArticle->num_comments . ' ' . HtmlUtils::escape(mb_strtolower(StrUtils::countLabel($myArticle->num_comments, $siteContext->texts['COMMENT'] ?? '', $siteContext->texts['COMMENTS'] ?? ''), 'UTF-8')); ?></span>
                                    <?php
                                    foreach($myArticle->authors as $author){ ?>
                                        <i class="fa-light fa-fw fa-user"></i> <span itemprop="creator author publisher"><?php echo HtmlUtils::escape($author['login'] ?? ''); ?></span>
                                        <?php
                                    }
                                    foreach($myArticle->tags_values as $tag){ ?>
                                        <i class="fa-light fa-fw fa-tag"></i> <span><?php echo HtmlUtils::escape($tag['value'] ?? ''); ?></span>
                                        <?php
                                    } ?>
                                </div>
                                
                                <p><?php echo HtmlUtils::escape($myArticle->short_text); ?></p>
                                
                                <?php
                                //-----------------------------------
                                // Article main image
                                $img = $myArticle->getMainImage();
                                if(!empty($img)){ ?>

                                    <figure>
                                        <img alt="<?php echo HtmlUtils::escape($img['label']); ?>" data-src="<?php echo HtmlUtils::url($img['path']); ?>" class="img-fluid lazy" width="<?php echo (int) $img['w']; ?>" height="<?php echo (int) $img['h']; ?>" loading="lazy" decoding="async">
                                    </figure>

                                    <?php
                                } ?>

                                <div itemprop="articleBody">
                                    <?php echo $myArticle->text; ?>
                                </div>
                                
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-lg-7 col-12">
                                <h4><?php echo HtmlUtils::escape($siteContext->texts['SHARE'] ?? ''); ?></h4>
                                <div class="share-block" data-text="<?php echo HtmlUtils::escape($myArticle->getShortText()); ?>"></div>
                            </div>

                            <div class="col-lg-5 col-12 text-end">
                                <a href="<?php echo HtmlUtils::url($myPage->path); ?>" class="me-2"><i class="fa-light fa-fw fa-arrow-left"></i> <?php echo HtmlUtils::escape($siteContext->texts['BACK'] ?? ''); ?></a>
                                
                                <?php
                                if($prev_article){ ?>
                                    <a href="<?php echo HtmlUtils::url($prev_article->path); ?>" class="me-1"><i class="fa-light fa-fw fa-chevron-left"></i> <?php echo HtmlUtils::escape($siteContext->texts['PREV'] ?? ''); ?></a>
                                    <?php
                                }
                                if($next_article){ ?>
                                    <a href="<?php echo HtmlUtils::url($next_article->path); ?>" class="ms-1"><?php echo HtmlUtils::escape($siteContext->texts['NEXT'] ?? ''); ?> <i class="fa-light fa-fw fa-chevron-right"></i></a>
                                    <?php
                                } ?>
                            </div>
                        </div>
                        
                        <div class="pt20 mt20 border-top">
                            <?php
                            //-----------------------------------
                            // Related articles
                            $grid = 2;
                            $limit = 4;
                            $isotope = false;
                            require __DIR__ . '/../widgets/articles_grid.php'; ?>
                        </div>

                        <?php
                        //-----------------------------------
                        // Comments if enabled
                        include __DIR__ . '/partials/comments.php'; ?>
                    </div>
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
