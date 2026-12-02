<?php
//-----------------------------------
// CSS / JS used in this model

use DevCarl\Common\Utils\FileUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

//-----------------------------------
// Page model ?>

<section id="page">
    
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    
    //-----------------------------------
    // Widgets before the main content
    $myPage->renderWidgets('main_before'); ?>

    <div class="content section-padding" itemprop="text">
        <div class="alert alert-success" style="display:none;"></div>
        <div class="alert alert-danger" style="display:none;"></div>

        <?php
        //-----------------------------------
        // Main content
        echo $myPage->text; ?>

        <section class="container-fluid">
            <div class="row">

                <?php
                $hasLeftWidgets = !empty($myPage->widgets['left']);
                $hasRightWidgets = !empty($myPage->widgets['right']);
                $mainColumnWidth = 12 - ($hasLeftWidgets ? 3 : 0) - ($hasRightWidgets ? 3 : 0);

                if ($hasLeftWidgets) { ?>
                    <aside class="col-12 col-lg-3 mb-4 mb-lg-0">
                        <?php $myPage->renderWidgets('left'); ?>
                    </aside>
                    <?php
                } ?>

                <div class="col-12 col-lg-<?php echo (int) $mainColumnWidth; ?>">
                    <?php
                    //-----------------------------------
                    // Page images gallery -> Number min. images = 2
                    if(!empty($myPage->images) && count($myPage->images) >= 2){ ?>
                        <div class="row grid mb40">
                            <?php
                            foreach($myPage->images as $i => $row){
                                $path = 'medias/page/big/'.(int) $row['id'] . '/' . basename((string) $row['file']);
                                $publicRoot = SYSBASE . 'public/';
                                $preferredPath = FileUtils::preferredImagePath($publicRoot . $path);
                                if(is_file($preferredPath)){
                                    $displayUrl = FileUtils::publicFileUrl($preferredPath); ?>
                                    <div class="col-lg-4 col-md-6 grid-item">
                                        <div class="project-item-box">
                                            <a href="<?php echo HtmlUtils::url($displayUrl); ?>" class="project-thumb bg-cover image-link" style="background-image: url('<?php echo HtmlUtils::url($displayUrl); ?>')" aria-label="<?php echo HtmlUtils::escape($row['label'] ?? $row['file']); ?>"></a>
                                            <div class="content-wrap">
                                                <div class="contents">
                                                    <span><?php echo HtmlUtils::escape($row['label']); ?></span>
                                                </div>
                                            </div>
                                            <a href="<?php echo HtmlUtils::url($displayUrl); ?>" class="image-link project-link" aria-label="<?php echo HtmlUtils::escape($row['label'] ?? $row['file']); ?>"><i class="fa-light fa-plus" aria-hidden="true"></i></a>
                                        </div>
                                    </div>
                                    <?php
                                }
                            } ?>
                        </div>
                        <?php
                    }
                    
                    //-----------------------------------
                    // Page documents
                    if(!empty($myPage->files)){ ?>
                        <div class="row grid mb40">
                            <?php
                            foreach($myPage->files as $i => $row){
                                $documentPath = SYSBASE . 'public/medias/page/other/'.(int) $row['id'] . '/' . basename((string) $row['file']);
                                if(is_file($documentPath)){ ?>
                                    <div class="col-md-6 grid-item">
                                        <a href="<?php echo HtmlUtils::url(FileUtils::publicFileUrl($documentPath)); ?>" class="btn btn-primary d-block mb-3" target="_blank" rel="noopener">
                                            <i class="fa-light fa-file-pdf"></i> <?php echo HtmlUtils::escape($row['label'] ?? $row['file']); ?> <i class="fa-light fa-plus"></i>
                                        </a>
                                    </div>
                                    <?php
                                }
                            } ?>
                        </div>
                        <?php
                    } ?>
                </div>
                
                <?php
                if($hasRightWidgets){ ?>
                    <aside class="col-12 col-lg-3 mt-4 mt-lg-0">
                        <?php $myPage->renderWidgets('right'); ?>
                    </aside>
                    <?php
                } ?>
            </div>
            
            <?php
            //-----------------------------------
            // Comments if enabled
            include __DIR__ . '/partials/comments.php'; ?>

        </section>
    </div>

    <?php
    //-----------------------------------
    // Widgets after the main content
    $myPage->renderWidgets('main_after'); ?>

</section>
