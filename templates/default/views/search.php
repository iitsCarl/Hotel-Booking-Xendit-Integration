<?php
//-----------------------------------
// Search page: its form, then the pages and articles that answer the query
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

$searchLabel = (string) ($siteContext->texts['SEARCH'] ?? 'Search');

//-----------------------------------
// Page model ?>

<section id="page">

    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);

    //-----------------------------------
    // Widgets before the main content
    $myPage->renderWidgets('main_before'); ?>

    <div class="content section-padding">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-9 col-xl-8">
                    <?php
                    if (trim(strip_tags((string) $myPage->text)) !== '') { ?>
                        <div class="search-intro" itemprop="text"><?php echo $myPage->text; ?></div>
                        <?php
                    } ?>

                    <form method="get" action="<?php echo HtmlUtils::url($myPage->path); ?>" class="search-form" role="search">
                        <div class="input-group">
                            <input type="search" class="form-control" name="q" value="<?php echo HtmlUtils::escape($searchQuery); ?>" maxlength="100" required
                                placeholder="<?php echo HtmlUtils::escape($searchLabel); ?>" aria-label="<?php echo HtmlUtils::escape($searchLabel); ?>">
                            <button type="submit" class="btn btn-primary"><i class="fa-light fa-search" aria-hidden="true"></i> <?php echo HtmlUtils::escape($searchLabel); ?></button>
                        </div>
                    </form>

                    <?php
                    if ($searchQuery !== '') {
                        if (empty($searchResults)) { ?>
                            <p class="search-empty"><?php echo HtmlUtils::escape($siteContext->texts['NO_SEARCH_RESULT'] ?? ''); ?></p>
                            <?php
                        } else { ?>
                            <p class="search-count"><?php echo HtmlUtils::escape($siteContext->texts['RESULTS'] ?? ''); ?> (<?php echo count($searchResults); ?>)</p>
                            <ol class="search-results">
                                <?php
                                foreach ($searchResults as $result) { ?>
                                    <li class="search-result">
                                        <h2 class="h5"><a href="<?php echo HtmlUtils::url($result['path']); ?>"><?php echo HtmlUtils::escape($result['title']); ?></a></h2>
                                        <?php
                                        if ($result['excerpt'] !== '') { ?>
                                            <p><?php echo $result['excerpt']; ?></p>
                                            <?php
                                        } ?>
                                    </li>
                                    <?php
                                } ?>
                            </ol>
                            <?php
                        }
                    } ?>
                </div>
            </div>
        </div>
    </div>

    <?php
    //-----------------------------------
    // Widgets after the main content
    $myPage->renderWidgets('main_after'); ?>

</section>
