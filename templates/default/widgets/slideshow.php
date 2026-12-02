<?php

use DevCarl\Common\Utils\UrlUtils;

debug_backtrace() || die("Direct access not permitted");

/**
 * Slideshow of the page, placed in the "hero" slot at the top of it: the
 * slides of the page shown (Slideshow module), drawn by the slideshow partial
 * of the theme, so that the first widget of main_before can overlap it.
 */
$page = is_object($siteContext) && isset($siteContext->currentPage) ? $siteContext->currentPage : null;
$slides = is_object($page) && method_exists($page, 'getSlides') ? $page->getSlides() : [];
require UrlUtils::getFromTemplate('views/partials/slideshow.php', false);
