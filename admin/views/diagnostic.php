<?php

use DevCarl\Admin\Services\DiagnosticService;
use DevCarl\Common\Core\Extensions\TaskHealth;
use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

/** @var DiagnosticService $diagnostic */
$text = static function ($key, $fallback = '') use ($diagnostic) {
    return $diagnostic->text($key, $fallback);
};
$statusIcons = [
    TaskHealth::OK => 'circle-check',
    TaskHealth::NOTICE => 'circle-info',
    TaskHealth::WARNING => 'triangle-exclamation',
    TaskHealth::ERROR => 'circle-xmark',
    TaskHealth::NONE => 'circle-info',
    DiagnosticService::INFO => 'circle-info'
];
$statusLabels = [
    TaskHealth::OK => $text('DIAG_STATUS_OK', 'OK'),
    TaskHealth::NOTICE => $text('DIAG_STATUS_NOTICE', 'To know'),
    TaskHealth::WARNING => $text('DIAG_STATUS_WARNING', 'To check'),
    TaskHealth::ERROR => $text('DIAG_STATUS_ERROR', 'To fix'),
    TaskHealth::NONE => '',
    DiagnosticService::INFO => ''
];
$status = static function (string $value) use ($statusIcons, $statusLabels): string {
    $icon = $statusIcons[$value] ?? 'circle-info';
    $label = $statusLabels[$value] ?? '';
    return '<i class="fa-light fa-fw fa-' . HtmlUtils::classNames($icon) . ' diag-status-icon diag-status-' . HtmlUtils::classNames($value) . '" aria-hidden="true"></i>'
        . ($label !== '' ? '<span class="visually-hidden">' . HtmlUtils::escape($label) . '</span>' : '');
};
[$headline, $headlineHelp] = $diagnostic->headline($health);
$resultLabels = [
    'ran' => $text('DIAG_RESULT_OK', 'done in %s'),
    'failed' => $text('DIAG_RESULT_FAILED', 'failed'),
    'waiting' => $text('DIAG_RESULT_WAITING', 'not due')
];
$line = '* * * * * ' . $health['command'] . ' >/dev/null 2>&1';
$sitePhp = implode('.', array_slice(explode('.', PHP_VERSION), 0, 2));
$serverPhp = is_array($health['php_server']) ? (string) ($health['php_server']['version'] ?? '') : '';
$serverPhpMinor = $serverPhp !== '' ? implode('.', array_slice(explode('.', $serverPhp), 0, 2)) : '';
?>

<div class="container-fluid diagnostic-screen">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            $contentHeaderTitle = $text('DIAGNOSTIC', 'Diagnostic');
            $contentHeaderIcon = 'stethoscope';
            $contentHeaderActions = '<button type="button" class="btn btn-primary js-diag-copy" data-copy-target="diagnostic-report" data-copied="'
                . HtmlUtils::escape($text('DIAG_COPIED', 'Report copied')) . '"><i class="fa-light fa-fw fa-copy" aria-hidden="true"></i> '
                . HtmlUtils::escape($text('DIAG_COPY_REPORT', 'Copy the report')) . '</button>';
            require __DIR__ . '/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <p class="diag-intro"><?php echo HtmlUtils::escape($text('DIAG_INTRO', 'The state of the site at a glance. To ask for help, copy the report and paste it into your request: it holds no password.')); ?></p>

            <section class="card admin-panel-card mb-4" aria-labelledby="diag-sync-title">
                <div class="card-body">
                    <h2 class="diag-card-title" id="diag-sync-title"><i class="fa-light fa-fw fa-clock" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('DIAG_SYNC', 'Synchronisation')); ?></h2>

                    <div class="diag-headline diag-headline-<?php echo HtmlUtils::classNames($health['status']); ?>" role="status">
                        <?php echo $status($health['status']); ?>
                        <div>
                            <p class="diag-headline-text"><?php echo HtmlUtils::escape($headline); ?></p>
                            <?php if ($headlineHelp !== ''): ?>
                                <p class="diag-headline-help"><?php echo HtmlUtils::escape($headlineHelp); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($health['tasks'] !== []): ?>
                        <dl class="diag-facts">
                            <div>
                                <dt><?php echo HtmlUtils::escape($text('DIAG_RUN_BY', 'Run by')); ?></dt>
                                <dd><?php echo HtmlUtils::escape($diagnostic->runBy($health['mode'])); ?></dd>
                            </div>
                            <div>
                                <dt><?php echo HtmlUtils::escape($text('DIAG_LAST_AUTOMATIC', 'Last automatic run')); ?></dt>
                                <dd><?php echo HtmlUtils::escape($diagnostic->moment((int) $health['last_automatic'])); ?></dd>
                            </div>
                            <div>
                                <dt><?php echo HtmlUtils::escape($text('DIAG_DELAY', 'Delay')); ?></dt>
                                <dd><?php echo HtmlUtils::escape($health['delay'] > 0 ? $diagnostic->duration((int) $health['delay']) : $text('DIAG_NO_DELAY', 'none')); ?></dd>
                            </div>
                            <?php if ($health['running'] !== null && !$health['running']['interrupted']): ?>
                                <div>
                                    <dt><?php echo HtmlUtils::escape($text('DIAG_RUNNING', 'Running now')); ?></dt>
                                    <dd><?php echo HtmlUtils::escape(sprintf($text('DIAG_RUNNING_SINCE', '%1$s, for %2$s'), $health['running']['label'], $diagnostic->duration(time() - (int) $health['running']['since']))); ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>

                        <h3 class="diag-subtitle"><?php echo HtmlUtils::escape($text('DIAG_TASKS', 'Automatic tasks')); ?></h3>
                        <div class="table-responsive admin-scroll">
                            <table class="table diag-tasks align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col"><?php echo HtmlUtils::escape($text('DIAG_TASK', 'Task')); ?></th>
                                        <th scope="col"><?php echo HtmlUtils::escape($text('DIAG_FREQUENCY', 'Frequency')); ?></th>
                                        <th scope="col"><?php echo HtmlUtils::escape($text('DIAG_LAST_RUN', 'Last run')); ?></th>
                                        <th scope="col"><?php echo HtmlUtils::escape($text('DIAG_NEXT_RUN', 'Next run')); ?></th>
                                        <th scope="col"><?php echo HtmlUtils::escape($text('DIAG_RESULT', 'Result')); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($health['tasks'] as $task): ?>
                                        <?php
                                        $taskStatus = in_array($task['status'], ['running', 'waiting'], true) ? DiagnosticService::INFO : $task['status'];
                                        if ($task['status'] === 'running') {
                                            $result = $text('DIAG_RESULT_RUNNING', 'running');
                                        } elseif ($task['result'] === 'ran') {
                                            $result = sprintf($resultLabels['ran'], $diagnostic->duration((int) round($task['seconds'])));
                                        } elseif ($task['result'] !== '') {
                                            $result = $resultLabels[$task['result']] ?? $task['result'];
                                        } elseif ($task['last_run'] > 0) {
                                            // Run before the outcomes were kept.
                                            $result = '—';
                                        } else {
                                            $result = $text('DIAG_RESULT_NEVER', 'not run yet');
                                        }
                                        if ($task['next_run'] === 0) {
                                            $next = $text('DIAG_DUE', 'now');
                                        } elseif ($task['delay'] > 0) {
                                            $next = sprintf($text('DIAG_LATE_BY', '%s late'), $diagnostic->duration((int) $task['delay']));
                                        } else {
                                            $next = $diagnostic->moment((int) $task['next_run']);
                                        }
                                        ?>
                                        <tr>
                                            <th scope="row"><?php echo $status($taskStatus); ?> <?php echo HtmlUtils::escape($task['label']); ?></th>
                                            <td data-label="<?php echo HtmlUtils::escape($text('DIAG_FREQUENCY', 'Frequency')); ?>"><?php echo HtmlUtils::escape(sprintf($text('DIAG_EVERY', 'every %s'), $diagnostic->duration($task['interval'] * 60))); ?></td>
                                            <td data-label="<?php echo HtmlUtils::escape($text('DIAG_LAST_RUN', 'Last run')); ?>"><?php echo HtmlUtils::escape($diagnostic->moment((int) $task['last_run'])); ?></td>
                                            <td data-label="<?php echo HtmlUtils::escape($text('DIAG_NEXT_RUN', 'Next run')); ?>"><?php echo HtmlUtils::escape($next); ?></td>
                                            <td data-label="<?php echo HtmlUtils::escape($text('DIAG_RESULT', 'Result')); ?>">
                                                <?php echo HtmlUtils::escape($result); ?>
                                                <?php if ($task['error'] !== ''): ?>
                                                    <div class="diag-detail text-break"><?php echo HtmlUtils::escape($task['error']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <form method="post" action="module=diagnostic" class="diag-run">
                            <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                            <input type="hidden" name="action" value="run">
                            <button type="submit" class="btn btn-outline-primary js-diag-run" data-running="<?php echo HtmlUtils::escape($text('DIAG_RUNNING_WAIT', 'Running the tasks…')); ?>">
                                <i class="fa-light fa-fw fa-play" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('DIAG_RUN_NOW', 'Run the tasks now')); ?>
                            </button>
                            <span class="diag-detail"><?php echo HtmlUtils::escape($text('DIAG_RUN_HELP', 'Every task runs at once, whether it is due or not. It may take up to a minute.')); ?></span>
                        </form>

                        <details class="diag-advanced">
                            <summary><?php echo HtmlUtils::escape($text('DIAG_ADVANCED', 'Advanced configuration')); ?></summary>
                            <p><?php echo HtmlUtils::escape($text('DIAG_ADVANCED_INTRO', 'For a regular synchronisation, the server runs the automatic tasks every minute. Give the command below to your host: it is a scheduled task of the server (cron), which the control panel of most hostings (Plesk, cPanel…) also lets you add yourself.')); ?></p>
                            <dl class="diag-config">
                                <dt><?php echo HtmlUtils::escape($text('DIAG_COMMAND', 'Command')); ?></dt>
                                <dd>
                                    <code class="diag-code" id="diag-command"><?php echo HtmlUtils::escape($health['command'] . ' >/dev/null 2>&1'); ?></code>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-diag-copy" data-copy-target="diag-command" data-copied="<?php echo HtmlUtils::escape($text('DIAG_COPIED_SHORT', 'Copied')); ?>"><i class="fa-light fa-fw fa-copy" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('DIAG_COPY', 'Copy')); ?></button>
                                </dd>
                                <dt><?php echo HtmlUtils::escape($text('DIAG_SCHEDULE', 'Schedule')); ?></dt>
                                <dd><?php echo HtmlUtils::escape($text('DIAG_SCHEDULE_VALUE', 'every minute')); ?> <code>* * * * *</code></dd>
                                <dt><?php echo HtmlUtils::escape($text('DIAG_FULL_LINE', 'Full line (crontab)')); ?></dt>
                                <dd>
                                    <code class="diag-code" id="diag-line"><?php echo HtmlUtils::escape($line); ?></code>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-diag-copy" data-copy-target="diag-line" data-copied="<?php echo HtmlUtils::escape($text('DIAG_COPIED_SHORT', 'Copied')); ?>"><i class="fa-light fa-fw fa-copy" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('DIAG_COPY', 'Copy')); ?></button>
                                </dd>
                                <dt><?php echo HtmlUtils::escape($text('DIAG_PHP_SERVER', 'PHP of the server')); ?></dt>
                                <dd>
                                    <?php echo HtmlUtils::escape($serverPhp !== '' ? $serverPhp . ' (' . ($health['php_server']['binary'] ?? '') . ')' : $text('DIAG_NOT_SEEN', 'not seen yet')); ?>
                                    <?php if ($serverPhpMinor !== '' && $serverPhpMinor !== $sitePhp): ?>
                                        <div class="diag-detail diag-status-notice-text"><?php echo HtmlUtils::escape(sprintf($text('DIAG_PHP_OTHER', 'The server runs the tasks with PHP %1$s and the site with PHP %2$s: use the same version.'), $serverPhpMinor, $sitePhp)); ?></div>
                                    <?php endif; ?>
                                </dd>
                            </dl>
                            <p class="diag-detail"><?php echo HtmlUtils::escape(sprintf($text('DIAG_COMMAND_HELP', 'Use the PHP of the site, version %s: the command gives the path found on this server, and your host may give another one. The output is discarded (>/dev/null 2>&1), otherwise some hosts send an e-mail at every run. A host that only allows a run every 5 or 15 minutes also works: the visits of the site fill the gaps.'), $sitePhp)); ?></p>
                        </details>
                    <?php endif; ?>
                </div>
            </section>

            <div class="diag-sections">
                <?php foreach ($sections as $index => $section): ?>
                    <section class="card admin-panel-card" aria-labelledby="diag-section-<?php echo (int) $index; ?>">
                        <div class="card-body">
                            <h2 class="diag-card-title" id="diag-section-<?php echo (int) $index; ?>"><i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames($section['icon']); ?>" aria-hidden="true"></i> <?php echo HtmlUtils::escape($section['title']); ?></h2>
                            <ul class="diag-items">
                                <?php foreach ($section['items'] as $item): ?>
                                    <li>
                                        <?php echo $status((string) $item['status']); ?>
                                        <div class="diag-item">
                                            <span class="diag-item-label"><?php echo HtmlUtils::escape($item['label']); ?></span>
                                            <span class="diag-item-value"><?php echo HtmlUtils::escape($diagnostic->itemValue($item)); ?></span>
                                            <?php if (($item['detail'] ?? '') !== ''): ?>
                                                <span class="diag-detail"><?php echo HtmlUtils::escape($item['detail']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>

            <details class="card admin-panel-card diag-report mt-4">
                <summary class="card-body"><?php echo HtmlUtils::escape($text('DIAG_REPORT', 'Report for the support')); ?></summary>
                <div class="card-body pt-0">
                    <textarea class="form-control font-monospace" id="diagnostic-report" rows="14" readonly><?php echo HtmlUtils::escape($report); ?></textarea>
                </div>
            </details>
        </main>
    </div>
</div>
