<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ("Direct access not permitted");

$siteContext = DevCarl\Services\SiteContext::get();
$topId = $siteContext->getTopPageId();
$topPage = $siteContext->allPages[$topId] ?? null;
if($topPage){ ?>

    <?php
    $pageListWidgetIds = [];
    foreach (($siteContext->currentPage->widgets ?? []) as $slotWidgets) {
        foreach ((array) $slotWidgets as $slotWidget) {
            if (is_object($slotWidget) && ($slotWidget->type ?? '') === 'pages_list') {
                $pageListWidgetIds[] = (int) ($slotWidget->id ?? 0);
            }
        }
    }
    $pageListWidgetIds = array_values(array_unique(array_filter($pageListWidgetIds)));
    sort($pageListWidgetIds);
    $listId = count($pageListWidgetIds) > 1 && (int) $widget->id !== ($pageListWidgetIds[0] ?? 0)
        ? 'pages-list-' . (int) $widget->id
        : 'pages-list'; ?>

    <div class="widget-title"><?php echo HtmlUtils::escape($topPage->name); ?></div>
    <ul id="<?php echo HtmlUtils::escape($listId); ?>" class="pages-list">
        <?php
        foreach($siteContext->childrenByParentId[$topId] ?? [] as $page){ ?>
            <li>
                <a href="<?php echo HtmlUtils::url($page->path); ?>"><?php echo HtmlUtils::escape($page->name); ?></a>
                <?php
                if(isset($siteContext->childrenByParentId[$page->id])){ ?>
                    <ul class="nostyle">
                        <?php
                        foreach($siteContext->childrenByParentId[$page->id] as $sub_page){ ?>
                            <li>
                                <a href="<?php echo HtmlUtils::url($sub_page->path); ?>"><?php echo HtmlUtils::escape($sub_page->name); ?></a>
                            </li>
                            <?php
                        } ?>
                    </ul>
                    <?php
                } ?>
            </li>
            <?php
        } ?>
    </ul>
    <?php
}
