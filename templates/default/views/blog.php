<?php
//-----------------------------------
// CSS / JS used in this model
use DevCarl\Core\Services\AssetsManager;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

AssetsManager::addCss(DOCBASE . 'assets/js/plugins/lazyloader/lazyloader.css');
AssetsManager::addJs(DOCBASE . 'assets/js/plugins/lazyloader/lazyloader.js');

AssetsManager::addCss(DOCBASE . 'assets/vendor/star-rating/star-rating-4.0.7.css');
AssetsManager::addJs(DOCBASE . 'assets/vendor/star-rating/star-rating-4.0.7.js');

//-----------------------------------
// Page model ?>

<section id="page">
    
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false); ?>
    
    <div class="content section-padding">
        <div class="container" itemprop="text">
            
            <div class="alert alert-success" style="display:none;"></div>
            <div class="alert alert-danger" style="display:none;"></div>
            
            <?php
            $hasLeftWidgets = !empty($myPage->widgets['left']);
            $hasRightWidgets = !empty($myPage->widgets['right']);
            if(!empty($articles) || $hasLeftWidgets || $hasRightWidgets){ ?>
                
                <section class="blog-wrapper news-wrapper">
                    <div class="row">
                        <?php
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
                            <?php $initialArticleLimit = 5; ?>
                            <div class="blog-posts lazy-wrapper" itemscope itemtype="http://schema.org/Blog"
                                data-loader="xhr/views/get_articles_blog"
                                data-mode="click"
                                data-limit="<?php echo (int) $initialArticleLimit; ?>"
                                data-total="<?php echo count($articles); ?>"
                                data-start-page="2"
                                data-has-initial-content="true"
                                data-more_caption="<?php echo HtmlUtils::escape($siteContext->texts['LOAD_MORE'] ?? ''); ?>"
                                data-error_caption="<?php echo HtmlUtils::escape($siteContext->texts['LOAD_ERROR'] ?? $siteContext->texts['FORM_ERRORS'] ?? 'Unable to load content.'); ?>"
                                data-retry_caption="<?php echo HtmlUtils::escape($siteContext->texts['RETRY'] ?? $siteContext->texts['LOAD_MORE'] ?? 'Retry'); ?>"
                                data-finished_caption="<?php echo HtmlUtils::escape($siteContext->texts['ALL_LOADED'] ?? ''); ?>"
                                data-is_isotope="false"
                                data-variables="<?php echo HtmlUtils::escape($lazyVariables); ?>">
                                <?php
                                $allArticles = $articles;
                                $articles = array_slice($articles, 0, $initialArticleLimit, true);
                                $gridColumns = 12;
                                require UrlUtils::getFromTemplate('views/partials/get_articles_blog.php', false);
                                $articles = $allArticles;
                                unset($allArticles); ?>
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
                </section>

                <?php
            } ?>

        </div>
    </div>
</section>
