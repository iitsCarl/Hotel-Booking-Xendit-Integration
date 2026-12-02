<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Settings;

debug_backtrace() || die('Direct access not permitted');

/**
 * Import of a legacy site: the folder of the old site (new), what it holds
 * (ready), the progress of the steps (paused, and while running) and the
 * report (finished).
 *
 * @var string $importState new, ready, paused or finished
 * @var array<string,string> $importSteps Step => done, paused or waiting.
 * @var array<int,array{code:string,step:string,action:bool,count:int,items:array}> $importGroups
 */
$text = static function ($key, $fallback) use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$e = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
// Where each kind of note is acted on.
$links = [
    'paypal_credentials_needed' => 'module=extensions&view=settings&display=' . Settings::SCOPE,
    'check_details_needed' => 'module=extensions&view=settings&display=' . Settings::SCOPE,
    'captcha_keys_v3_needed' => 'module=settings', 'admin_folder_renamed' => 'module=settings', 'site_settings_not_written' => 'module=settings',
    'facility_icon' => 'module=facility&view=list', 'capacity_limited' => 'module=room&view=list', 'bookings_to_place' => 'module=booking&view=planning',
    'tax_included_and_added' => 'module=tax&view=list', 'service_tax' => 'module=service&view=list', 'service_type_unknown' => 'module=service&view=list',
    'session_without_hour' => 'module=hotel_activity_session&view=list', 'widget_dropped' => 'module=widget&view=list', 'page_model_replaced' => 'module=page&view=list',
    'plan_average' => 'module=rate_plan&view=list', 'plan_occupancy' => 'module=rate_plan&view=list', 'plan_days' => 'module=rate_plan&view=list',
    'plan_arrival_days' => 'module=rate_plan&view=list', 'promotion_shared_dates' => 'module=rate_plan&view=list', 'overlapping_periods' => 'module=rate&view=list'
];
// What a note is about, from its details.
$detail = static function (array $item) use ($importRooms, $text): string {
    $parts = [];
    if (isset($item['room'], $importRooms[(int) $item['room']])) {
        $parts[] = $importRooms[(int) $item['room']];
    }
    foreach (['package', 'title', 'file', 'method', 'type', 'settings'] as $key) {
        if (isset($item[$key]) && is_scalar($item[$key]) && trim((string) $item[$key]) !== '') {
            $parts[] = (string) $item[$key];
        }
    }
    if ($parts === [] && isset($item['booking'])) {
        $parts[] = sprintf($text('MR_IMPORT_BOOKING_NUMBER', 'no. %d of the old site'), (int) $item['booking']);
    }

    return implode(' · ', array_unique($parts));
};
$stepIcon = static function (string $state): string {
    if ($state === 'done') {
        return '<i class="fa-light fa-fw fa-circle-check text-success" aria-hidden="true"></i>';
    }
    if ($state === 'paused') {
        return '<i class="fa-light fa-fw fa-circle-pause text-warning" aria-hidden="true"></i>';
    }
    return '<i class="fa-light fa-fw fa-circle text-muted" aria-hidden="true"></i>';
};
?>
<div class="container-fluid mr-import">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            $contentHeaderActions = '';
            $contentHeaderTitle = $text('MR_IMPORT', 'Import of a previous site');
            $contentHeaderIcon = 'file-arrow-down';
            require SYSBASE . PMS_ADMIN_FOLDER . '/views/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <?php if ($importState === 'new'): ?>
                <section class="card admin-panel-card mb-4">
                    <div class="card-body">
                        <h2 class="h5"><?php echo $e($text('MR_IMPORT_INTRO_TITLE', 'Import a Panda Multi Resorts 4 to 8 site')); ?></h2>
                        <p class="text-muted"><?php echo $e($text('MR_IMPORT_INTRO', '')); ?></p>
                        <?php if ($importProblem !== null): ?>
                            <div class="alert alert-warning mb-0"><i class="fa-light fa-triangle-exclamation"></i> <?php echo $e($text('MR_IMPORT_ERROR_' . strtoupper($importProblem), $importProblem)); ?></div>
                        <?php else: ?>
                        <form method="post" action="module=legacy_import&amp;view=list&amp;action=analyse">
                            <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                            <label class="form-label" for="mr-import-path"><?php echo $e($text('MR_IMPORT_PATH', 'Folder of the old site on this server')); ?></label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="mr-import-path" name="path" required maxlength="1000" spellcheck="false" autocomplete="off"
                                    placeholder="<?php echo $e(dirname($importSiteRoot) . '/…'); ?>" aria-describedby="mr-import-path-notice">
                                <button type="submit" class="btn btn-primary"><i class="fa-light fa-magnifying-glass"></i> <?php echo $e($text('MR_IMPORT_ANALYSE', 'Analyse')); ?></button>
                            </div>
                            <div class="form-text" id="mr-import-path-notice"><?php echo $e(sprintf($text('MR_IMPORT_PATH_NOTICE', 'The folder holding common/config.php. This site is installed in %s.'), $importSiteRoot)); ?></div>
                            <?php if ($importCandidates !== []): ?>
                                <p class="small mt-3 mb-1"><?php echo $e($text('MR_IMPORT_FOUND', 'Old sites found beside this one:')); ?></p>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php foreach ($importCandidates as $folder): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary text-break" data-mr-import-path="<?php echo $e($folder); ?>"><i class="fa-light fa-folder-open"></i> <?php echo $e($folder); ?></button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </form>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($importState === 'ready'): ?>
                <section class="card admin-panel-card mb-4">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <div class="small text-muted"><?php echo $e($text('MR_IMPORT_OLD_SITE', 'Old site')); ?></div>
                                <h2 class="h5 mb-1"><?php echo $e($importSourceTitle); ?></h2>
                                <div class="small text-muted text-break"><?php echo $e($importPath); ?></div>
                            </div>
                            <form method="post" action="module=legacy_import&amp;view=list&amp;action=forget">
                                <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fa-light fa-arrows-rotate"></i> <?php echo $e($text('MR_IMPORT_CHANGE', 'Choose another site')); ?></button>
                            </form>
                        </div>
                        <?php if ($importProblem !== null): ?>
                            <div class="alert alert-danger mb-0"><i class="fa-light fa-triangle-exclamation"></i> <?php echo $e($text('MR_IMPORT_ERROR_' . strtoupper($importProblem), $importProblem)); ?></div>
                        <?php else: ?>
                            <h3 class="h6"><?php echo $e($text('MR_IMPORT_CONTENT', 'What the old site holds')); ?></h3>
                            <dl class="row small mr-import-inventory">
                                <?php foreach ($importInventory as $table => $count): ?>
                                    <dt class="col-7 col-sm-4 col-xl-2 fw-normal"><?php echo $e($text('MR_IMPORT_TABLE_' . strtoupper(substr($table, 3)), $table)); ?></dt>
                                    <dd class="col-5 col-sm-2 col-xl-1 fw-bold"><?php echo number_format((int) $count, 0, ',', ' '); ?></dd>
                                <?php endforeach; ?>
                            </dl>
                            <div class="alert alert-warning">
                                <p class="mb-2"><i class="fa-light fa-triangle-exclamation"></i> <?php echo $e($text('MR_IMPORT_REPLACED', '')); ?></p>
                                <?php if ($importReplaced !== []): ?>
                                    <p class="fw-semibold mb-1"><?php echo $e($text('MR_IMPORT_REPLACES', 'What this site has and loses:')); ?></p>
                                    <dl class="row small mb-0 mr-import-replaced">
                                        <?php foreach ($importReplaced as $kind => $count): ?>
                                            <dt class="col-7 col-sm-4 col-xl-2 fw-normal"><?php echo $e($text('MR_IMPORT_TABLE_' . strtoupper($kind), $kind)); ?></dt>
                                            <dd class="col-5 col-sm-2 col-xl-1 fw-bold mb-0"><?php echo number_format((int) $count, 0, ',', ' '); ?></dd>
                                        <?php endforeach; ?>
                                    </dl>
                                <?php endif; ?>
                            </div>
                            <p class="small text-muted"><?php echo $e($text('MR_IMPORT_DURATION', '')); ?></p>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" id="mr-import-confirm" data-mr-import-confirm>
                                <label class="form-check-label" for="mr-import-confirm"><?php echo $e($text('MR_IMPORT_CONFIRM', 'I understand that the demo content of this site will be replaced.')); ?></label>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($importState === 'paused' && $importSourceTitle !== ''): ?>
                <p class="mb-2"><span class="text-muted"><?php echo $e($text('MR_IMPORT_OLD_SITE', 'Old site')); ?></span> <strong><?php echo $e($importSourceTitle); ?></strong> <span class="small text-muted text-break"><?php echo $e($importPath); ?></span></p>
            <?php endif; ?>

            <?php if (($importState === 'ready' && $importProblem === null) || $importState === 'paused'): ?>
                <section class="card admin-panel-card mb-4" data-mr-import data-xhr="<?php echo $e($importXhr); ?>" data-csrf="<?php echo $e($csrf_token); ?>"
                    data-text-failed="<?php echo $e($text('MR_IMPORT_STEP_FAILED', 'The step “%s” did not go through: nothing of it was saved.')); ?>">
                    <div class="card-body">
                        <?php if ($importState === 'paused'): ?>
                            <div class="alert alert-info" data-mr-import-paused><i class="fa-light fa-circle-info"></i> <?php echo $e($text('MR_IMPORT_PAUSED', '')); ?></div>
                        <?php endif; ?>
                        <div class="alert alert-info d-none" data-mr-import-running><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> <?php echo $e($text('MR_IMPORT_RUNNING', 'Import in progress: keep this page open.')); ?></div>
                        <ol class="list-unstyled mb-3 mr-import-steps" aria-live="polite">
                            <?php foreach ($importSteps as $step => $state): ?>
                                <li class="d-flex align-items-center gap-2 py-1" data-step="<?php echo $e($step); ?>" data-state="<?php echo $e($state); ?>">
                                    <span class="mr-import-step-icon"><?php echo $stepIcon($state); ?></span>
                                    <span class="mr-import-step-label"><?php echo $e($text('MR_IMPORT_STEP_' . strtoupper($step), $step)); ?></span>
                                    <span class="small text-muted ms-auto" data-mr-import-progress></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <div class="alert alert-danger d-none" data-mr-import-error role="alert"></div>
                        <button type="button" class="btn btn-primary" data-mr-import-start<?php echo $importState === 'ready' ? ' disabled' : ''; ?>>
                            <i class="fa-light fa-file-arrow-down"></i>
                            <span data-mr-import-label><?php echo $e($importState === 'paused' ? $text('MR_IMPORT_RESUME', 'Go on with the import') : $text('MR_IMPORT_START', 'Start the import')); ?></span>
                        </button>
                        <template data-mr-import-icons>
                            <span data-state="done"><?php echo $stepIcon('done'); ?></span>
                            <span data-state="paused"><?php echo $stepIcon('paused'); ?></span>
                            <span data-state="waiting"><?php echo $stepIcon('waiting'); ?></span>
                            <span data-state="running"><span class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span></span>
                        </template>
                        <span class="d-none" data-mr-import-retry><?php echo $e($text('MR_IMPORT_RETRY', 'Try again')); ?></span>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($importState === 'finished'):
                $actions = array_values(array_filter($importGroups, static function (array $group): bool {
                    return $group['action'];
                }));
                $infos = array_values(array_filter($importGroups, static function (array $group): bool {
                    return !$group['action'];
                })); ?>
                <section class="card admin-panel-card mb-4">
                    <div class="card-body">
                        <h2 class="h5"><i class="fa-light fa-circle-check text-success"></i> <?php echo $e(sprintf($text('MR_IMPORT_DONE', 'Import finished on %s.'), date('Y-m-d H:i', $importFinished))); ?></h2>
                        <p class="text-muted mb-3"><?php echo $e($importSourceTitle); ?> · <?php echo $e($text('MR_IMPORT_DONE_NOTICE', '')); ?></p>
                        <dl class="row small mb-0 mr-import-inventory">
                            <?php foreach ($importTotals as $kind => $count): ?>
                                <dt class="col-7 col-sm-4 col-xl-2 fw-normal"><?php echo $e($text('MR_IMPORT_TOTAL_' . strtoupper($kind), $kind)); ?></dt>
                                <dd class="col-5 col-sm-2 col-xl-1 fw-bold"><?php echo number_format((int) $count, 0, ',', ' '); ?></dd>
                            <?php endforeach; ?>
                        </dl>
                    </div>
                </section>

                <?php foreach ([[$actions, 'MR_IMPORT_TO_DO', 'To do', 'fa-list-check'], [$infos, 'MR_IMPORT_FOR_INFO', 'For your information', 'fa-circle-info']] as [$list, $titleKey, $titleFallback, $icon]): ?>
                    <h2 class="h5 mt-4 mb-3"><i class="fa-light <?php echo $e($icon); ?>"></i> <?php echo $e($text($titleKey, $titleFallback)); ?> <span class="badge bg-secondary"><?php echo count($list); ?></span></h2>
                    <?php if ($list === []): ?>
                        <p class="text-muted"><?php echo $e($text('MR_IMPORT_NOTHING_TO_DO', 'Nothing to do.')); ?></p>
                    <?php else: ?>
                        <div class="card admin-panel-card mb-4">
                            <ul class="list-group list-group-flush">
                                <?php foreach ($list as $group):
                                    $key = 'MR_IMPORT_NOTE_' . strtoupper($group['code']);
                                    $message = $text($group['count'] === 1 ? $key . '_ONE' : $key, '') ?: $text($key, $group['code'] . ' (%d)');
                                    $details = array_values(array_unique(array_filter(array_map($detail, $group['items']), 'strlen')));
                                    $shown = array_slice($details, 0, 8); ?>
                                    <li class="list-group-item d-flex flex-wrap flex-md-nowrap align-items-start gap-2">
                                        <div class="flex-fill">
                                            <div><?php echo $e(sprintf($message, $group['count'])); ?></div>
                                            <?php if ($shown !== []): ?>
                                                <div class="small text-muted mt-1 text-break"><?php echo $e(implode(' ; ', $shown)); ?><?php if (count($details) > count($shown)): ?> <?php echo $e(sprintf($text('MR_IMPORT_MORE', 'and %d more'), count($details) - count($shown))); ?><?php endif; ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (isset($links[$group['code']])): ?>
                                            <a class="btn btn-sm btn-outline-primary text-nowrap" href="<?php echo $e($links[$group['code']]); ?>"><?php echo $e($text('MR_IMPORT_OPEN', 'Open')); ?></a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </main>
    </div>
</div>
