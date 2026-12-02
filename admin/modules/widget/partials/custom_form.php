<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

?>
<fieldset class="widget-admin-summary border-top pt-3 mt-4" aria-labelledby="widget-admin-summary-title">
    <legend id="widget-admin-summary-title">
        <i class="fa-light fa-fw fa-location-dot text-primary"></i>
        <?php echo HtmlUtils::escape($adminContext->texts['WIDGET_ADMIN_DISTRIBUTION'] ?? 'Distribution summary'); ?>
    </legend>
    <div class="border rounded bg-light p-3 small" aria-live="polite">
        <dl class="row mb-0">
            <dt class="col-5"><?php echo HtmlUtils::escape($adminContext->texts['WIDGET_ADMIN_TYPE'] ?? 'Type'); ?></dt>
            <dd class="col-7" id="widget-admin-summary-type">&mdash;</dd>

            <dt class="col-5"><?php echo HtmlUtils::escape($adminContext->texts['WIDGET_ADMIN_SLOT'] ?? 'Position'); ?></dt>
            <dd class="col-7" id="widget-admin-summary-slot">&mdash;</dd>

            <dt class="col-5"><?php echo HtmlUtils::escape($adminContext->texts['WIDGET_ADMIN_PAGES'] ?? 'Pages'); ?></dt>
            <dd class="col-7" id="widget-admin-summary-pages">&mdash;</dd>

            <dt class="col-5"><?php echo HtmlUtils::escape($adminContext->texts['WIDGET_ADMIN_STATUS'] ?? 'Status'); ?></dt>
            <dd class="col-7 mb-0" id="widget-admin-summary-status">&mdash;</dd>
        </dl>
    </div>
    <div id="widget-admin-guidance" class="alert alert-info mt-3 mb-0 d-none" role="status"></div>
    <div id="widget-admin-warning" class="alert alert-warning mt-3 mb-0 d-none" role="alert"></div>
</fieldset>

<fieldset class="widget-admin-preview border-top pt-3 mt-4" aria-labelledby="widget-admin-preview-title">
    <legend id="widget-admin-preview-title">
        <i class="fa-light fa-fw fa-eye text-primary"></i>
        <?php echo HtmlUtils::escape($adminContext->texts['WIDGET_ADMIN_PREVIEW'] ?? 'Simplified preview'); ?>
    </legend>
    <p class="small text-muted">
        <?php echo HtmlUtils::escape($adminContext->texts['WIDGET_ADMIN_PREVIEW_NOTICE'] ?? 'The final appearance depends on the active front-office theme.'); ?>
    </p>
    <div id="widget-admin-preview" class="border rounded bg-light p-3">
        <span id="widget-admin-preview-type" class="badge bg-secondary mb-2"></span>
        <div id="widget-admin-preview-media" class="mb-2 d-none"></div>
        <p id="widget-admin-preview-subtitle" class="small text-muted mb-1 d-none"></p>
        <h3 id="widget-admin-preview-heading" class="h5 mb-2 d-none"></h3>
        <p id="widget-admin-preview-content" class="small mb-0 text-muted"></p>
    </div>
</fieldset>
