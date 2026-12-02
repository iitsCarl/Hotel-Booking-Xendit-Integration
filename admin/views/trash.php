<?php

use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

$text = static function ($key, $fallback = '') use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$entries = is_array($trashEntries ?? null) ? $trashEntries : [];
$modules = is_array($trashModules ?? null) ? $trashModules : [];
$isAvailable = !empty($trashAvailable);
$restoreConfirm = $text('TRASH_RESTORE_CONFIRM', 'Restore the selected item(s)?');
$purgeConfirm = $text(
    'TRASH_PURGE_CONFIRM',
    'Permanently delete the selected item(s)? This action cannot be undone.'
);
?>

<div class="container-fluid trash-screen">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            $contentHeaderTitle = $text('TRASH', 'Trash');
            $contentHeaderIcon = 'trash-alt';
            require __DIR__ . '/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <?php if (!$isAvailable): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="fa-light fa-fw fa-triangle-exclamation"></i>
                    <?php echo HtmlUtils::escape($text('TRASH_UNAVAILABLE', 'The trash is currently unavailable.')); ?>
                </div>
            <?php else: ?>
                <form id="trash-bulk-form" method="post" action="module=trash">
                    <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                </form>

                <div class="card trash-card">
                    <div class="card-header trash-toolbar">
                        <div class="trash-title">
                            <span class="trash-title-icon" aria-hidden="true">
                                <i class="fa-light fa-fw fa-trash-alt"></i>
                            </span>
                            <?php echo HtmlUtils::escape($text('TRASH', 'Trash')); ?>
                            <span class="trash-count"><?php echo count($entries); ?></span>
                        </div>

                        <?php if ($entries): ?>
                            <div class="trash-bulk-actions">
                                <label class="form-check d-inline-flex align-items-center gap-2 mb-0">
                                    <input type="checkbox" class="form-check-input js-trash-select-all">
                                    <span class="form-check-label">
                                        <?php echo HtmlUtils::escape($text('SELECT_ALL', 'Select all')); ?>
                                    </span>
                                </label>
                                <select
                                    class="form-select form-select-sm"
                                    name="action"
                                    form="trash-bulk-form"
                                    aria-label="<?php echo HtmlUtils::escape($text('ACTIONS', 'Actions')); ?>"
                                >
                                    <option value="">- <?php echo HtmlUtils::escape($text('ACTIONS', 'Actions')); ?> -</option>
                                    <option value="restore_multi"><?php echo HtmlUtils::escape($text('TRASH_RESTORE', 'Restore')); ?></option>
                                    <option value="purge_multi"><?php echo HtmlUtils::escape($text('TRASH_PURGE', 'Delete permanently')); ?></option>
                                </select>
                                <button
                                    type="submit"
                                    class="btn btn-sm btn-primary trash-apply-button"
                                    form="trash-bulk-form"
                                >
                                    <i class="fa-light fa-fw fa-check"></i>
                                    <?php echo HtmlUtils::escape($text('TRASH_APPLY', 'Apply')); ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card-body p-0">
                        <?php if (!$entries): ?>
                            <div class="trash-empty-state text-center text-muted py-5">
                                <i class="fa-light fa-fw fa-trash-alt fa-2x mb-3"></i>
                                <p class="mb-0"><?php echo HtmlUtils::escape($text('TRASH_EMPTY', 'The trash is empty.')); ?></p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive admin-scroll">
                                <table class="table table-hover align-middle mb-0 module-listing-table">
                                    <thead>
                                        <tr>
                                            <th class="text-center" width="52">
                                                <span class="visually-hidden"><?php echo HtmlUtils::escape($text('TRASH_SELECT', 'Select')); ?></span>
                                            </th>
                                            <th><?php echo HtmlUtils::escape($text('TRASH_MODULE', 'Module')); ?></th>
                                            <th><?php echo HtmlUtils::escape($text('TRASH_ITEM', 'Item')); ?></th>
                                            <th><?php echo HtmlUtils::escape($text('TRASH_DELETED_BY', 'Deleted by')); ?></th>
                                            <th><?php echo HtmlUtils::escape($text('TRASH_DELETED_ON', 'Deleted on')); ?></th>
                                            <th class="text-center" width="150"><?php echo HtmlUtils::escape($text('ACTIONS', 'Actions')); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($entries as $entry): ?>
                                            <?php
                                            $trashId = max(0, (int) ($entry['id'] ?? 0));
                                            $moduleName = strtolower((string) ($entry['module'] ?? ''));
                                            $module = $modules[$moduleName] ?? null;
                                            $moduleTitle = $module ? (string) $module->title : $moduleName;
                                            $moduleIcon = $module ? (string) $module->icon : 'puzzle-piece';
                                            $itemId = max(0, (int) ($entry['item_id'] ?? 0));
                                            $label = trim((string) ($entry['label'] ?? ''));
                                            if ($label === '') {
                                                $label = '#' . $itemId;
                                            }
                                            $deletedBy = trim((string) (
                                                $entry['deleted_by_name']
                                                ?? $entry['deleted_by_login']
                                                ?? $entry['user_name']
                                                ?? $entry['deleted_by']
                                                ?? ''
                                            ));
                                            if ($deletedBy === '') {
                                                $deletedBy = $text('TRASH_UNKNOWN', 'Unknown');
                                            }
                                            $deletedAt = (int) ($entry['deleted_at'] ?? 0);
                                            ?>
                                            <tr class="trash-row">
                                                <td class="text-center">
                                                    <input
                                                        type="checkbox"
                                                        class="form-check-input js-trash-item"
                                                        name="trash_items[]"
                                                        value="<?php echo $trashId; ?>"
                                                        form="trash-bulk-form"
                                                        aria-label="<?php echo HtmlUtils::escape($text('TRASH_SELECT', 'Select') . ' ' . $label); ?>"
                                                    >
                                                </td>
                                                <td class="trash-module-cell">
                                                    <span class="trash-module-icon" aria-hidden="true">
                                                        <i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames($moduleIcon); ?>"></i>
                                                    </span>
                                                    <span><?php echo HtmlUtils::escape($moduleTitle); ?></span>
                                                </td>
                                                <td class="trash-item-cell">
                                                    <strong class="trash-item-title"><?php echo HtmlUtils::escape($label); ?></strong>
                                                    <small class="text-muted d-block">
                                                        #<?php echo $itemId; ?>
                                                    </small>
                                                </td>
                                                <td><?php echo HtmlUtils::escape($deletedBy); ?></td>
                                                <td>
                                                    <?php
                                                    echo $deletedAt > 0
                                                        ? HtmlUtils::escape(DateUtils::strftime(PMS_DATE_FORMAT . ' ' . PMS_TIME_FORMAT, $deletedAt, true))
                                                        : '&ndash;';
                                                    ?>
                                                </td>
                                                <td class="text-center text-nowrap trash-actions-cell">
                                                    <form class="d-inline" method="post" action="module=trash">
                                                        <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                                                        <input type="hidden" name="id" value="<?php echo $trashId; ?>">
                                                        <button
                                                            type="submit"
                                                            class="btn-reset tips module-listing-action js-trash-confirm"
                                                            name="action"
                                                            value="restore"
                                                            title="<?php echo HtmlUtils::escape($text('TRASH_RESTORE', 'Restore')); ?>"
                                                            aria-label="<?php echo HtmlUtils::escape($text('TRASH_RESTORE', 'Restore')); ?>"
                                                            data-confirm="<?php echo HtmlUtils::escape($restoreConfirm); ?>"
                                                        >
                                                            <i class="fa-light fa-fw fa-rotate-left text-primary"></i>
                                                        </button>
                                                    </form>
                                                    <form class="d-inline" method="post" action="module=trash">
                                                        <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                                                        <input type="hidden" name="id" value="<?php echo $trashId; ?>">
                                                        <button
                                                            type="submit"
                                                            class="btn-reset tips module-listing-action js-trash-confirm"
                                                            name="action"
                                                            value="purge"
                                                            title="<?php echo HtmlUtils::escape($text('TRASH_PURGE', 'Delete permanently')); ?>"
                                                            aria-label="<?php echo HtmlUtils::escape($text('TRASH_PURGE', 'Delete permanently')); ?>"
                                                            data-confirm="<?php echo HtmlUtils::escape($purgeConfirm); ?>"
                                                        >
                                                            <i class="fa-light fa-fw fa-trash-alt text-danger"></i>
                                                        </button>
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
            <?php endif; ?>
        </main>
    </div>
</div>

<?php if ($isAvailable && $entries): ?>
    <script>
        $(function () {
            'use strict';

            const $items = $('.js-trash-item');
            const $selectAll = $('.js-trash-select-all');
            const messages = Object.freeze({
                select: <?php echo json_encode($text('TRASH_SELECT_ITEM', 'Select at least one item.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                restore: <?php echo json_encode($restoreConfirm, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                purge: <?php echo json_encode($purgeConfirm, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            });

            $selectAll.on('change', function () {
                $items.prop('checked', this.checked);
            });

            $items.on('change', function () {
                const selected = $items.filter(':checked').length;
                $selectAll
                    .prop('checked', selected === $items.length)
                    .prop('indeterminate', selected > 0 && selected < $items.length);
            });

            $('.js-trash-confirm').on('click', function (event) {
                if (!window.confirm($(this).data('confirm') || '')) {
                    event.preventDefault();
                }
            });

            $('#trash-bulk-form').on('submit', function (event) {
                const action = $('[name="action"][form="trash-bulk-form"]').val();
                if (!action || !$items.filter(':checked').length) {
                    event.preventDefault();
                    window.alert(messages.select);
                    return;
                }

                const confirmation = action === 'purge_multi' ? messages.purge : messages.restore;
                if (!window.confirm(confirmation)) {
                    event.preventDefault();
                }
            });
        });
    </script>
<?php endif; ?>
