<?php
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Core\Services\AssetsManager;
debug_backtrace() || die('Direct access not permitted');

$template = defined('PMS_TEMPLATE') && preg_match('/^[a-z0-9_-]+$/i', PMS_TEMPLATE)
    ? PMS_TEMPLATE
    : 'default';
$initializer = 'assets/js/plugins/google-reviews/google_reviews_init.js';
if (is_file(SYSBASE . 'templates/' . $template . '/' . $initializer)) {
    AssetsManager::addJs(DOCBASE . $initializer);
}

$reviewWidgetIds = [];
foreach (($siteContext->currentPage->widgets ?? []) as $slotWidgets) {
    foreach ((array) $slotWidgets as $slotWidget) {
        if (is_object($slotWidget) && ($slotWidget->type ?? '') === 'google_reviews') {
            $reviewWidgetIds[] = (int) ($slotWidget->id ?? 0);
        }
    }
}
$reviewWidgetIds = array_values(array_unique(array_filter($reviewWidgetIds)));
sort($reviewWidgetIds);
$carouselId = count($reviewWidgetIds) > 1 && (int) $widget->id !== ($reviewWidgetIds[0] ?? 0)
    ? 'reviews-carousel-' . (int) $widget->id
    : 'reviews-carousel'; ?>

<div id="<?php echo HtmlUtils::escape($carouselId); ?>" class="reviews-carousel owl-carousel owlWrapper owl-theme" data-api="<?php echo HtmlUtils::url(DOCBASE . 'xhr/get_google_reviews'); ?>" data-stagepadding="30" data-margin="15" data-dot-label="<?php echo HtmlUtils::escape($siteContext->texts['REVIEW'] ?? 'Review'); ?>" role="region" aria-roledescription="carousel" aria-label="<?php echo HtmlUtils::escape($widget->title ?: ($siteContext->texts['REVIEWS'] ?? 'Reviews')); ?>"></div>
