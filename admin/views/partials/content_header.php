<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

/*
 * Shared administration content header.
 *
 * The title and icon are escaped here. The optional subtitle and action slots
 * contain trusted markup rendered and escaped by the calling view.
 */
$_contentHeaderTitle = (string) (
    $contentHeaderTitle
    ?? (defined('TITLE_ELEMENT') ? TITLE_ELEMENT : '')
);
$_contentHeaderIcon = (string) (
    $contentHeaderIcon
    ?? (defined('ICON') ? ICON : 'circle')
);
$_contentHeaderSubtitle = is_string($contentHeaderSubtitle ?? null)
    ? $contentHeaderSubtitle
    : '';
$_contentHeaderActions = is_string($contentHeaderActions ?? null)
    ? $contentHeaderActions
    : '';
?>

<div class="row header mb-3 border-bottom">
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-3">
        <div>
            <h1 class="mb-0">
                <i class="fa-light fa-<?php echo HtmlUtils::classNames($_contentHeaderIcon); ?>"></i>
                <?php echo HtmlUtils::escape($_contentHeaderTitle); ?>
            </h1>
            <?php echo $_contentHeaderSubtitle; ?>
        </div>
        <?php if ($_contentHeaderActions !== ''): ?>
            <div class="float-start text-end">
                <?php echo $_contentHeaderActions; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
unset(
    $contentHeaderTitle,
    $contentHeaderIcon,
    $contentHeaderSubtitle,
    $contentHeaderActions,
    $_contentHeaderTitle,
    $_contentHeaderIcon,
    $_contentHeaderSubtitle,
    $_contentHeaderActions
);
