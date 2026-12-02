<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

$slugField = $model->fields[MODULE]['fields']['slug'] ?? null;
$slug = $slugField ? trim((string) $slugField->getValue(false, 0, PMS_DEFAULT_LANG)) : '';

if ((int) $id > 0 && preg_match('/^[a-z0-9_-]+$/', $slug)) {
    $shortcode = '[form id="' . $slug . '"]';
    ?>
    <button
        type="button"
        class="btn btn-outline-primary copy-file-path"
        data-path="<?php echo HtmlUtils::escape($shortcode); ?>"
        data-bs-toggle="tooltip"
        data-bs-placement="bottom"
        title="<?php echo HtmlUtils::escape($adminContext->texts['COPY_SHORTCODE']); ?>"
    >
        <i class="fa-light fa-fw fa-copy"></i>
        <span class="d-none d-sm-inline-block"><?php echo HtmlUtils::escape($adminContext->texts['COPY_SHORTCODE']); ?></span>
    </button>
    <?php
}
