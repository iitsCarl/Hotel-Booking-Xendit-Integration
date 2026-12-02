<?php

use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Core\Version;
use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

$text = static function ($key, $fallback = '') use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$items = is_array($extensions ?? null) ? $extensions : [];
$withSettings = is_array($extensionsWithSettings ?? null) ? $extensionsWithSettings : [];
$reasons = is_array($extensionReasons ?? null) ? $extensionReasons : [];
$statuses = [
    ExtensionManager::STATUS_ENABLED => ['EXTENSION_STATUS_ENABLED', 'Enabled', 'bg-success'],
    ExtensionManager::STATUS_DISABLED => ['EXTENSION_STATUS_DISABLED', 'Disabled', 'bg-secondary'],
    ExtensionManager::STATUS_NOT_INSTALLED => ['EXTENSION_STATUS_NOT_INSTALLED', 'Not installed', 'bg-light text-dark border'],
    ExtensionManager::STATUS_UPDATE_REQUIRED => ['EXTENSION_STATUS_UPDATE_REQUIRED', 'Update required', 'bg-warning text-dark'],
    ExtensionManager::STATUS_INVALID => ['EXTENSION_STATUS_INVALID', 'Invalid', 'bg-danger'],
    ExtensionManager::STATUS_FILES_MISSING => ['EXTENSION_STATUS_FILES_MISSING', 'Files missing', 'bg-danger'],
    ExtensionManager::STATUS_INCOMPATIBLE => ['EXTENSION_STATUS_INCOMPATIBLE', 'Incompatible', 'bg-danger']
];
$platforms = ['devcarl' => 'DevCarl CMS', 'php' => 'PHP'];
$disableConfirm = $text('EXTENSION_DISABLE_CONFIRM', 'Disable this extension? Its data is kept.');
?>

<div class="container-fluid extensions-screen">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            $contentHeaderTitle = $text('EXTENSIONS', 'Extensions');
            $contentHeaderIcon = 'puzzle-piece';
            $contentHeaderSubtitle = '<p class="text-muted mb-0">'
                . HtmlUtils::escape('DevCarl CMS ' . Version::CORE . ' · PHP ' . PHP_VERSION)
                . '</p>';
            require __DIR__ . '/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <?php if (empty($extensionsAvailable)): ?>
                <div class="alert alert-info" role="alert">
                    <i class="fa-light fa-fw fa-circle-info"></i>
                    <?php echo HtmlUtils::escape($text('EXTENSIONS_STORAGE_PENDING', 'The extension tables will be created when the first extension is enabled.')); ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-body p-0">
                    <?php if (!$items): ?>
                        <div class="text-center text-muted py-5">
                            <i class="fa-light fa-fw fa-puzzle-piece fa-2x mb-3"></i>
                            <p class="mb-0"><?php echo HtmlUtils::escape($text('EXTENSIONS_EMPTY', 'No extension was found in the extensions folder.')); ?></p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive admin-scroll">
                            <table class="table table-hover align-middle mb-0 module-listing-table">
                                <thead>
                                    <tr>
                                        <th><?php echo HtmlUtils::escape($text('EXTENSIONS', 'Extensions')); ?></th>
                                        <th><?php echo HtmlUtils::escape($text('EXTENSION_VERSION', 'Version')); ?></th>
                                        <th><?php echo HtmlUtils::escape($text('EXTENSION_STATUS', 'Status')); ?></th>
                                        <th class="text-center" width="260"><?php echo HtmlUtils::escape($text('ACTIONS', 'Actions')); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($items as $item): ?>
                                        <?php
                                        $manifest = $item['manifest'];
                                        $status = $statuses[$item['status']] ?? $statuses[ExtensionManager::STATUS_INVALID];
                                        $reason = $item['reason'] !== null ? (string) ($reasons[$item['reason']] ?? '') : '';
                                        $installedVersion = (string) ($item['installed_version'] ?? '');
                                        $canEnable = in_array($item['status'], [ExtensionManager::STATUS_NOT_INSTALLED, ExtensionManager::STATUS_DISABLED], true);
                                        $canUpdate = $item['status'] === ExtensionManager::STATUS_UPDATE_REQUIRED;
                                        $canDisable = $item['enabled'] && $item['status'] !== ExtensionManager::STATUS_NOT_INSTALLED;
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo HtmlUtils::escape($manifest ? $manifest->title : $item['name']); ?></strong>
                                                <code class="ms-1"><?php echo HtmlUtils::escape($item['name']); ?></code>
                                                <?php if ($manifest && $manifest->description !== ''): ?>
                                                    <small class="text-muted d-block"><?php echo HtmlUtils::escape($manifest->description); ?></small>
                                                <?php endif; ?>
                                                <?php if ($manifest && $manifest->requires !== []): ?>
                                                    <?php
                                                    $unmet = $manifest->unmetRequirements();
                                                    $requirements = [];
                                                    foreach ($manifest->requires as $platform => $constraint) {
                                                        $requirements[] = ($platforms[$platform] ?? $platform) . ' ' . $constraint;
                                                    }
                                                    ?>
                                                    <small class="d-block <?php echo $unmet ? 'text-danger' : 'text-muted'; ?>">
                                                        <?php echo HtmlUtils::escape(sprintf($text('EXTENSION_REQUIRES', 'Requires %s'), implode(', ', $requirements))); ?>
                                                    </small>
                                                <?php endif; ?>
                                                <?php if ($reason !== ''): ?>
                                                    <small class="text-danger d-block"><?php echo HtmlUtils::escape($reason); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-nowrap">
                                                <?php echo HtmlUtils::escape($manifest ? $manifest->version : '–'); ?>
                                                <?php if ($installedVersion !== '' && (!$manifest || $installedVersion !== $manifest->version)): ?>
                                                    <small class="text-muted d-block">
                                                        <?php echo HtmlUtils::escape(sprintf($text('EXTENSION_INSTALLED_VERSION', 'Installed version: %s'), $installedVersion)); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo HtmlUtils::classNames($status[2]); ?>">
                                                    <?php echo HtmlUtils::escape($text($status[0], $status[1])); ?>
                                                </span>
                                            </td>
                                            <td class="text-center text-nowrap">
                                                <?php if (in_array($item['name'], $withSettings, true)): ?>
                                                    <a class="btn btn-sm btn-primary" href="module=extensions&amp;view=settings&amp;display=<?php echo HtmlUtils::escape(rawurlencode($item['name'])); ?>">
                                                        <i class="fa-light fa-sliders"></i> <?php echo HtmlUtils::escape($text('EXTENSION_SETTINGS', 'Settings')); ?>
                                                    </a>
                                                <?php endif; ?>
                                                <form class="d-inline" method="post" action="module=extensions">
                                                    <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                                                    <input type="hidden" name="extension" value="<?php echo HtmlUtils::escape($item['name']); ?>">
                                                    <?php if ($canEnable): ?>
                                                        <button type="submit" class="btn btn-sm btn-primary" name="action" value="enable">
                                                            <?php echo HtmlUtils::escape($text('EXTENSION_ENABLE', 'Enable')); ?>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if ($canUpdate): ?>
                                                        <button type="submit" class="btn btn-sm btn-warning" name="action" value="update">
                                                            <?php echo HtmlUtils::escape($text('EXTENSION_UPDATE', 'Update')); ?>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if ($canDisable): ?>
                                                        <button
                                                            type="submit"
                                                            class="btn btn-sm btn-outline-secondary js-extension-confirm"
                                                            name="action"
                                                            value="disable"
                                                            data-confirm="<?php echo HtmlUtils::escape($disableConfirm); ?>"
                                                        >
                                                            <?php echo HtmlUtils::escape($text('EXTENSION_DISABLE', 'Disable')); ?>
                                                        </button>
                                                    <?php endif; ?>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
    $(function () {
        'use strict';

        $('.js-extension-confirm').on('click', function (event) {
            if (!window.confirm($(this).data('confirm') || '')) {
                event.preventDefault();
            }
        });
    });
</script>
