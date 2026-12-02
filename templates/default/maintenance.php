<?php
use DevCarl\Common\Services\BrandingService;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

$branding = BrandingService::current();
$brandingCss = $branding->getCssVariables();
?>
<!DOCTYPE html>
<html lang="<?php echo HtmlUtils::escape(defined('PMS_LANG_TAG') ? PMS_LANG_TAG : 'en'); ?>">
<head>
    <meta charset="UTF-8">

    <title><?php echo HtmlUtils::escape(PMS_SITE_TITLE); ?></title>

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="icon" type="image/png" href="<?php echo HtmlUtils::url($branding->getAssetUrl('favicon')); ?>">

    <?php
    // Same self-hosted assets as the site: no third-party request.
    foreach ([
        'assets/css/bootstrap.min.css',
        'assets/css/fonts.css',
        'assets/icons/icons.css'
    ] as $stylesheet) { ?>
        <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . $stylesheet)); ?>">
        <?php
    } ?>
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/css/helpers.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/css/style.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/css/custom.css')); ?>">
    <?php if ($brandingCss !== '') { ?>
        <style id="site-branding-colors"><?php echo $brandingCss; ?></style>
    <?php } ?>

</head>
<body id="page-maintenance" itemscope itemtype="http://schema.org/WebPage">
<div class="container">
    <div class="row d-flex align-items-center vh-100">
        <div class="col-sm-6"></div>
        <div class="col-sm-6">
            <div class="maintenance-msg">
                <?php // The message of the settings, or the one given by the router (an extension being updated). ?>
                <?php echo HtmlUtils::sanitizeRichText($maintenanceMessage ?? PMS_MAINTENANCE_MSG); ?>
            </div>
        </div>
    </div>
</div>
