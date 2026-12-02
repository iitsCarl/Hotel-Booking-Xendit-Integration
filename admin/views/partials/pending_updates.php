<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

/*
 * New files of an extension wait for their update: said above every screen
 * until it is applied, with the button for the administrators. Meanwhile its
 * pages tell the visitors to come back. Rendered by the header, outside the
 * forms of the screens: a form cannot sit in another.
 */
$_pendingUpdates = isset($adminContext) && is_array($adminContext->pendingUpdates ?? null)
    ? $adminContext->pendingUpdates
    : [];
if ($_pendingUpdates !== []) {
    $_adminTexts = is_array($adminContext->texts ?? null) ? $adminContext->texts : [];
    $_adminText = static function (string $key, string $fallback) use ($_adminTexts): string {
        $value = $_adminTexts[$key] ?? '';
        return is_string($value) && $value !== '' ? $value : $fallback;
    };
    $_isAdministrator = ($_SESSION['user']['type'] ?? '') === 'administrator'; ?>
    <div class="container-fluid" id="pending-updates">
        <div class="row">
            <div class="col-md-9 ms-sm-auto col-lg-10 px-md-5 pt-3">
                <?php foreach ($_pendingUpdates as $_pendingName => $_pendingUpdate): ?>
                    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2" role="alert">
                        <span>
                            <i class="fa-light fa-arrows-rotate"></i>
                            <?php if ($_isAdministrator): ?>
                                <?php echo HtmlUtils::escape(sprintf(
                                    $_adminText('EXTENSION_UPDATE_WAITING', 'Version %2$s of %1$s is ready to be installed (installed version: %3$s). Until it is, its pages tell your visitors that the site is being updated.'),
                                    $_pendingUpdate['title'],
                                    $_pendingUpdate['version'],
                                    $_pendingUpdate['installed']
                                )); ?>
                            <?php else: ?>
                                <?php echo HtmlUtils::escape(sprintf(
                                    $_adminText('EXTENSION_UPDATE_WAITING_OTHER', 'An update of %s is ready: an administrator must apply it. Until then, its pages tell your visitors that the site is being updated.'),
                                    $_pendingUpdate['title']
                                )); ?>
                            <?php endif; ?>
                        </span>
                        <?php if ($_isAdministrator): ?>
                            <form class="m-0" method="post" action="module=extensions">
                                <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape((string) ($csrf_token ?? '')); ?>">
                                <input type="hidden" name="extension" value="<?php echo HtmlUtils::escape((string) $_pendingName); ?>">
                                <button type="submit" class="btn btn-sm btn-warning" name="action" value="update">
                                    <?php echo HtmlUtils::escape($_adminText('EXTENSION_UPDATE_NOW', 'Update now')); ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php
}
unset($_pendingUpdates, $_pendingName, $_pendingUpdate, $_adminTexts, $_adminText, $_isAdministrator);
