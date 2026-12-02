<?php

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Services\BrandingService;

debug_backtrace() || die ('Direct access not permitted');
$branding = BrandingService::current();
$siteContext = $siteContext ?? DevCarl\Services\SiteContext::get();

$siteRoot = '/' . trim((string) DOCBASE, '/');
$siteRoot = $siteRoot === '/' ? '/' : $siteRoot . '/';
$isSiteRoot = !isset($myArticle) && !isset($myItem) && !empty($myPage->home);
if ($isSiteRoot && PMS_LANG_ENABLED) {
    $siteRoot .= trim((string) PMS_LANG_TAG, '/') . '/';
}
$canonicalPath = $isSiteRoot ? $siteRoot : (string) ($myView->object->path ?? $siteRoot);
$currentUrl = UrlUtils::canonical($canonicalPath, $isSiteRoot && !PMS_LANG_ENABLED);
$canonicalQueryString = is_array($canonicalQuery ?? null)
    ? http_build_query($canonicalQuery, '', '&', PHP_QUERY_RFC3986)
    : '';
if ($currentUrl !== '' && $canonicalQueryString !== '') {
    $currentUrl .= '?' . $canonicalQueryString;
}
$socialImagePath = $myView->object->getMainImagePath('medium', true) ?: $branding->getAssetUrl('logo');
$socialImage = UrlUtils::absolute($socialImagePath);
$socialImageParts = parse_url($socialImage);
$hasAbsoluteSocialImage = is_array($socialImageParts)
    && in_array(strtolower((string) ($socialImageParts['scheme'] ?? '')), ['http', 'https'], true)
    && !empty($socialImageParts['host']);
$brandingCss = $branding->getCssVariables();

// Translations are announced only for the canonical, unfiltered URL.
$hreflangLinks = [];
if ($currentUrl !== '' && $canonicalQueryString === '') {
    $defaultLangTag = '';
    foreach ($siteContext->languages as $tag => $language) {
        if ((int) ($language['id'] ?? 0) === (int) PMS_DEFAULT_LANG) {
            $defaultLangTag = (string) $tag;
        }
    }
    foreach ($siteContext->getAlternatePaths() as $tag => $path) {
        if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/i', (string) $tag)) {
            $hreflangLinks[(string) $tag] = UrlUtils::canonical($path);
        }
    }
    if ($defaultLangTag !== '' && isset($hreflangLinks[$defaultLangTag])) {
        $hreflangLinks['x-default'] = $hreflangLinks[$defaultLangTag];
    }
}

$structuredData = new DevCarl\Services\StructuredDataService();
$structuredDataJson = $structuredData->toJson($structuredData->forPage(
    $siteContext,
    $myPage,
    $myArticle ?? ($myItem ?? null),
    (string) $myView->name,
    $branding->getAssetUrl('logo')
));
?>

<!DOCTYPE html>
<html lang="<?php echo HtmlUtils::escape(PMS_LANG_TAG); ?>"<?php if (PMS_RTL_DIR) echo ' dir="rtl"'; ?>>
<head>
    <meta charset="UTF-8">

    <title><?php echo HtmlUtils::escape($myView->title_tag); ?></title>

    <meta name="description" content="<?php echo HtmlUtils::escape($myView->descr); ?>">
    
    <!-- Open Graph data -->
    <meta property="og:title" content="<?php echo HtmlUtils::escape($myView->title_tag); ?>">
    <meta property="og:type" content="<?php echo empty($myArticle) ? 'website' : 'article'; ?>">
    <?php if ($currentUrl !== '') { ?>
        <meta property="og:url" content="<?php echo HtmlUtils::url($currentUrl); ?>">
    <?php } ?>
    <?php if ($hasAbsoluteSocialImage) { ?>
        <meta property="og:image" content="<?php echo HtmlUtils::url($socialImage); ?>">
    <?php } ?>
    <meta property="og:description" content="<?php echo HtmlUtils::escape($myView->descr); ?>">
    <meta property="og:site_name" content="<?php echo HtmlUtils::escape(PMS_SITE_TITLE); ?>">
    <?php
    if (!empty($myArticle)) { ?>
        <meta property="article:published_time" content="<?php echo HtmlUtils::escape($myView->published_time); ?>">
        <meta property="article:modified_time" content="<?php echo HtmlUtils::escape($myView->modified_time); ?>">
        <meta property="article:section" content="<?php echo HtmlUtils::escape($myPage->title); ?>">
        <?php
        foreach ((array) ($myArticle->tags_values ?? []) as $articleTag) {
            if (trim((string) ($articleTag['value'] ?? '')) !== '') { ?>
                <meta property="article:tag" content="<?php echo HtmlUtils::escape($articleTag['value']); ?>">
                <?php
            }
        }
        if (trim((string) PMS_OWNER) !== '') { ?>
            <meta property="article:author" content="<?php echo HtmlUtils::escape(PMS_OWNER); ?>">
            <?php
        }
    } ?>

    <!-- Twitter Card data -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo HtmlUtils::escape($myView->title_tag); ?>">
    <meta name="twitter:description" content="<?php echo HtmlUtils::escape($myView->descr); ?>">
    <?php if ($hasAbsoluteSocialImage) { ?>
        <meta name="twitter:image" content="<?php echo HtmlUtils::url($socialImage); ?>">
    <?php } ?>
    
    <meta name="robots" content="<?php echo HtmlUtils::escape($myView->robots); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    
    <?php
    if(PMS_GMAPS_API_KEY != ""){ ?>
        <meta name="gmaps_api_key" content="<?php echo HtmlUtils::escape(PMS_GMAPS_API_KEY); ?>">
        <?php
    } ?>
    <?php
    if(PMS_CAPTCHA_PKEY != ""){ ?>
        <meta name="recaptcha_pkey" content="<?php echo HtmlUtils::escape(PMS_CAPTCHA_PKEY); ?>">
        <?php
    } ?>
    
    <link rel="icon" type="image/png" href="<?php echo HtmlUtils::url($branding->getAssetUrl('favicon')); ?>">
    
    <?php if ($currentUrl !== '') { ?>
        <link rel="canonical" href="<?php echo HtmlUtils::url($currentUrl); ?>">
    <?php } ?>
    <?php foreach ($hreflangLinks as $hreflang => $alternateUrl) { ?>
        <link rel="alternate" hreflang="<?php echo HtmlUtils::escape($hreflang); ?>" href="<?php echo HtmlUtils::url($alternateUrl); ?>">
    <?php } ?>
    <?php if ($structuredDataJson !== '') { ?>
        <script type="application/ld+json"><?php echo $structuredDataJson; ?></script>
    <?php } ?>
    
    <?php
    // Every font, icon and library is served from the site itself: no visitor
    // request reaches a third-party CDN before consent.
    foreach (['rubik-normal-latin', 'urbanist-normal-latin'] as $fontFile) { ?>
        <link rel="preload" href="<?php echo HtmlUtils::url(DOCBASE . 'assets/fonts/' . $fontFile . '.woff2'); ?>" as="font" type="font/woff2" crossorigin>
        <?php
    }
    foreach (DevCarl\Core\Services\AssetsManager::getImagePreloads() as $imagePreload) { ?>
        <link rel="preload" href="<?php echo HtmlUtils::url($imagePreload['url']); ?>" as="image" fetchpriority="high"<?php if ($imagePreload['media'] !== '') echo ' media="' . HtmlUtils::escape($imagePreload['media']) . '"'; ?>>
        <?php
    }

    // Non-critical stylesheets load without blocking rendering.
    $asyncStylesheet = static function ($href, $media = '') {
        $href = HtmlUtils::url(UrlUtils::withTemplateAssetVersion($href));
        $mediaAttribute = $media !== '' ? ' media="' . HtmlUtils::escape($media) . '"' : '';
        echo '<link rel="preload" href="' . $href . '" as="style" onload="this.onload=null;this.rel=\'stylesheet\'"' . $mediaAttribute . '>' . "\n";
        echo '    <noscript><link rel="stylesheet" href="' . $href . '"' . $mediaAttribute . '></noscript>' . "\n";
    };

    //CSS required by the current model
    foreach (DevCarl\Core\Services\AssetsManager::getCss() as $css) {
        $asyncStylesheet($css);
    } ?>

    <?php // In a right-to-left language, the build of Bootstrap whose start and end utilities (ms-3, float-start…) follow it. ?>
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/css/' . (PMS_RTL_DIR ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css'))); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/js/plugins/meanmenu/meanmenu.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/css/fonts.css')); ?>">

    <?php
    $asyncStylesheet(DOCBASE . 'assets/vendor/magnific-popup/magnific-popup-1.2.0.min.css');
    $asyncStylesheet(DOCBASE . 'assets/vendor/animate/animate-4.1.1.min.css', '(min-width: 768px)');
    $asyncStylesheet(DOCBASE . 'assets/icons/icons.css'); ?>

    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/css/helpers.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/css/style.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/css/custom.css')); ?>">
    <?php if ($brandingCss !== '') { ?>
        <style id="site-branding-colors"><?php echo $brandingCss; ?></style>
    <?php } ?>

    <?php
    // The measure of the audience: with the cookie banner, it waits until the visitor accepts the statistics cookies.
    $analyticsCode = trim((string) PMS_ANALYTICS_CODE);
    if ($analyticsCode !== '' && mb_strstr($analyticsCode, '<script') === false)
        $analyticsCode = '<script>' . $analyticsCode . '</script>';
    echo PMS_ENABLE_COOKIES_NOTICE == 1 ? HtmlUtils::consentScripts($analyticsCode, 'analytics') : $analyticsCode; ?>
<?php DevCarl\Common\Core\Extensions\Hooks::dispatch('front.head', $siteContext); ?>
</head>
