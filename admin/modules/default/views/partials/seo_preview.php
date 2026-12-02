<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

debug_backtrace() || die('Direct access not permitted');

$seoBaseUrl = rtrim(UrlUtils::absolute(DOCBASE), '/') . '/';
?>
<section class="seo-preview-section"
         data-seo-preview
         data-module="<?php echo HtmlUtils::escape(MODULE); ?>"
         data-item-id="<?php echo (int) ($id ?? 0); ?>"
         data-base-url="<?php echo HtmlUtils::escape($seoBaseUrl); ?>"
         data-title-limit="60"
         data-description-limit="160"
         data-title-counter="<?php echo HtmlUtils::escape($adminContext->texts['SEO_TITLE_LENGTH'] ?? '%s / %s characters'); ?>"
         data-description-counter="<?php echo HtmlUtils::escape($adminContext->texts['SEO_DESCRIPTION_LENGTH'] ?? '%s / %s characters'); ?>"
         data-title-help="<?php echo HtmlUtils::escape($adminContext->texts['TITLE_TAG_NOTICE'] ?? 'Title displayed in the browser and search results'); ?>"
         data-description-help="<?php echo HtmlUtils::escape($adminContext->texts['DESCRIPTION_NOTICE'] ?? 'Summary displayed below the title in search results'); ?>"
         data-duplicate-title="<?php echo HtmlUtils::escape($adminContext->texts['SEO_DUPLICATE_TITLE'] ?? 'This SEO title is also used by %s other content item(s).'); ?>"
         data-duplicate-description="<?php echo HtmlUtils::escape($adminContext->texts['SEO_DUPLICATE_DESCRIPTION'] ?? 'This SEO description is also used by %s other content item(s).'); ?>"
         data-duplicate-alias="<?php echo HtmlUtils::escape($adminContext->texts['SEO_DUPLICATE_ALIAS'] ?? 'This final URL is also used by %s other content item(s).'); ?>"
         data-fallback="<?php echo HtmlUtils::escape($adminContext->texts['SEO_FALLBACK'] ?? 'Fallback currently displayed'); ?>">
    <legend><?php echo HtmlUtils::escape($adminContext->texts['SEO_PREVIEW'] ?? 'Search result preview'); ?></legend>
    <div class="seo-serp-preview mb-4" aria-live="polite">
        <div class="seo-serp-url"></div>
        <div class="seo-serp-title"></div>
        <div class="seo-serp-description"></div>
    </div>
</section>
<?php $seoPreviewScript = SYSBASE . PMS_ADMIN_FOLDER . '/assets/js/seo-preview.js'; ?>
<script src="<?php echo HtmlUtils::url(DOCBASE . PMS_ADMIN_FOLDER . '/assets/js/seo-preview.js?v=' . (int) @filemtime($seoPreviewScript)); ?>"></script>
