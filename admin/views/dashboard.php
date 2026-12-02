<?php

use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

$text = static function ($key, $fallback = '') use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$formatText = static function ($key, $fallback, array $values) use ($text) {
    $format = $text($key, $fallback);
    try {
        return vsprintf($format, $values);
    } catch (\Throwable $exception) {
        return trim($format . ' ' . implode(' ', $values));
    }
};
$absoluteTime = static function ($timestamp) {
    $timestamp = max(0, (int) $timestamp);
    return $timestamp > 0
        ? DateUtils::strftime(PMS_DATE_FORMAT . ' ' . PMS_TIME_FORMAT, $timestamp, true)
        : '';
};

$modules = is_array($modulesData ?? null) ? $modulesData : [];
$activity = is_array($recentActivity ?? null) ? $recentActivity : [];
$editorialDrafts = is_array($drafts ?? null) ? $drafts : [];
$messages = is_array($recentMessages ?? null) ? $recentMessages : [];
$showMessages = !empty($messagesVisible);
$moduleThemes = [
    'page' => 'page',
    'article' => 'article',
    'slide' => 'slide',
    'widget' => 'widget',
    'menu' => 'menu',
    'media' => 'media',
    'comment' => 'comment',
    'message' => 'message'
];
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            $contentHeaderTitle = $text('DASHBOARD', 'Dashboard');
            $contentHeaderIcon = 'gauge';
            require __DIR__ . '/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <section
                id="dashboard-modules"
                class="mb-4"
                aria-labelledby="dashboard-modules-title"
            >
                <h2 id="dashboard-modules-title" class="h5 dashboard-overview-title mb-3">
                    <?php echo HtmlUtils::escape($text('DASHBOARD_MODULE_OVERVIEW', 'Content overview')); ?>
                </h2>

                <?php if (!$modules): ?>
                    <div class="card dashboard-empty-state">
                        <div class="card-body text-center text-muted py-4">
                            <?php echo HtmlUtils::escape($text('NO_ELEMENT', 'No registered element')); ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xxl-4 g-3">
                        <?php foreach ($modules as $module): ?>
                            <?php
                            $moduleName = (string) ($module['name'] ?? '');
                            $moduleTitle = (string) ($module['title'] ?? $moduleName);
                            $moduleIcon = (string) ($module['icon'] ?? 'puzzle-piece');
                            $listUrl = (string) ($module['list_url'] ?? (
                                'module=' . rawurlencode($moduleName) . '&view=list'
                            ));
                            $formUrl = (string) ($module['form_url'] ?? (
                                'module=' . rawurlencode($moduleName) . '&view=form'
                            ));
                            $lastChange = max(0, (int) ($module['last_change'] ?? 0));
                            $moduleTheme = $moduleThemes[$moduleName] ?? 'default';
                            $canAdd = !empty($module['can_add']);
                            ?>
                            <div class="col">
                                <article
                                    class="dashboard-module-card dashboard-module-card--<?php echo $moduleTheme; ?> h-100"
                                >
                                    <div class="dashboard-module-main">
                                        <span class="dashboard-module-watermark" aria-hidden="true">
                                            <i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames($moduleIcon); ?>"></i>
                                        </span>
                                        <div class="dashboard-module-heading">
                                            <h3 class="dashboard-module-title">
                                                <?php echo HtmlUtils::escape($moduleTitle); ?>
                                            </h3>
                                            <span class="dashboard-module-count">
                                                <?php echo max(0, (int) ($module['count'] ?? 0)); ?>
                                            </span>
                                        </div>
                                        <div class="dashboard-module-meta">
                                            <?php if ($lastChange > 0): ?>
                                                <i class="fa-light fa-fw fa-clock" aria-hidden="true"></i>
                                                <span class="visually-hidden">
                                                    <?php echo HtmlUtils::escape($text('DASHBOARD_LAST_CHANGE', 'Last change')); ?>:
                                                </span>
                                                <time
                                                    class="js-relative-time"
                                                    datetime="<?php echo HtmlUtils::escape(gmdate('c', $lastChange)); ?>"
                                                    data-timestamp="<?php echo $lastChange; ?>"
                                                    title="<?php echo HtmlUtils::escape($absoluteTime($lastChange)); ?>"
                                                ><?php echo HtmlUtils::escape($absoluteTime($lastChange)); ?></time>
                                            <?php else: ?>
                                                &nbsp;
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="dashboard-module-actions<?php echo $canAdd ? '' : ' dashboard-module-actions--single'; ?>">
                                        <a
                                            class="dashboard-module-action"
                                            href="<?php echo HtmlUtils::escape($listUrl); ?>"
                                            aria-label="<?php echo HtmlUtils::escape($text('SHOW', 'Show') . ' ' . $moduleTitle); ?>"
                                        >
                                            <span><?php echo HtmlUtils::escape($text('SHOW', 'Show')); ?></span>
                                            <i class="fa-light fa-fw fa-chevron-circle-right" aria-hidden="true"></i>
                                        </a>
                                        <?php if ($canAdd): ?>
                                            <a
                                                class="dashboard-module-action"
                                                href="<?php echo HtmlUtils::escape($formUrl); ?>"
                                                aria-label="<?php echo HtmlUtils::escape($text('ADD', 'Add') . ' ' . $moduleTitle); ?>"
                                            >
                                                <span><?php echo HtmlUtils::escape($text('ADD', 'Add')); ?></span>
                                                <i class="fa-light fa-fw fa-plus-circle" aria-hidden="true"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <div class="row g-4 mb-4">
                <section class="col-12 col-xl-7" aria-labelledby="dashboard-activity-title">
                    <div class="card dashboard-panel dashboard-panel--activity h-100">
                        <div class="card-header dashboard-panel-header py-3">
                            <h2 id="dashboard-activity-title" class="dashboard-panel-title mb-0">
                                <span class="dashboard-panel-heading-icon" aria-hidden="true">
                                    <i class="fa-light fa-fw fa-clock-rotate-left"></i>
                                </span>
                                <?php echo HtmlUtils::escape($text('DASHBOARD_RECENT_ACTIVITY', 'Recent activity')); ?>
                            </h2>
                        </div>
                        <?php if (!$activity): ?>
                            <div class="card-body dashboard-empty-state text-center text-muted py-5">
                                <i class="fa-light fa-fw fa-clock fa-2x mb-3"></i>
                                <p class="mb-0">
                                    <?php echo HtmlUtils::escape($text('DASHBOARD_NO_ACTIVITY', 'No recent activity.')); ?>
                                </p>
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($activity as $entry): ?>
                                    <?php
                                    $entryTime = max(0, (int) ($entry['timestamp'] ?? 0));
                                    $owner = (string) ($entry['owner'] ?? '');
                                    $activityText = ($entry['action'] ?? '') === 'create'
                                        ? $formatText('DASHBOARD_CREATED_BY', 'Created by %s', [$owner])
                                        : $formatText('DASHBOARD_UPDATED_BY', 'Updated by %s', [$owner]);
                                    ?>
                                    <a
                                        class="list-group-item list-group-item-action dashboard-list-item dashboard-activity-item"
                                        href="<?php echo HtmlUtils::escape((string) ($entry['url'] ?? '#')); ?>"
                                    >
                                        <div class="d-flex align-items-start gap-3">
                                            <span class="dashboard-list-icon" aria-hidden="true">
                                                <i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames((string) ($entry['module_icon'] ?? 'puzzle-piece')); ?>"></i>
                                            </span>
                                            <div class="dashboard-list-content flex-grow-1">
                                                <span class="dashboard-item-link">
                                                    <?php echo HtmlUtils::escape((string) ($entry['label'] ?? '')); ?>
                                                </span>
                                                <div class="small text-muted mt-1">
                                                    <?php echo HtmlUtils::escape((string) ($entry['module_title'] ?? '')); ?>
                                                    <span aria-hidden="true">·</span>
                                                    <?php echo HtmlUtils::escape($activityText); ?>
                                                </div>
                                            </div>
                                            <?php if ($entryTime > 0): ?>
                                                <time
                                                    class="js-relative-time dashboard-list-time text-muted small"
                                                    datetime="<?php echo HtmlUtils::escape(gmdate('c', $entryTime)); ?>"
                                                    data-timestamp="<?php echo $entryTime; ?>"
                                                    title="<?php echo HtmlUtils::escape($absoluteTime($entryTime)); ?>"
                                                ><?php echo HtmlUtils::escape($absoluteTime($entryTime)); ?></time>
                                            <?php endif; ?>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <div class="col-12 col-xl-5">
                    <div class="row g-4">
                        <section
                            class="<?php echo $showMessages ? 'col-12 col-md-6 col-xl-12' : 'col-12'; ?>"
                            aria-labelledby="dashboard-drafts-title"
                        >
                            <div class="card dashboard-panel dashboard-panel--drafts h-100">
                                <div class="card-header dashboard-panel-header py-3">
                                    <h2 id="dashboard-drafts-title" class="dashboard-panel-title mb-0">
                                        <span class="dashboard-panel-heading-icon" aria-hidden="true">
                                            <i class="fa-light fa-fw fa-file-pen"></i>
                                        </span>
                                        <?php echo HtmlUtils::escape($text('DASHBOARD_DRAFTS', 'Drafts')); ?>
                                    </h2>
                                </div>
                                <?php if (!$editorialDrafts): ?>
                                    <div class="card-body dashboard-empty-state text-center text-muted py-4">
                                        <i class="fa-light fa-fw fa-file-circle-check fa-2x mb-3"></i>
                                        <p class="mb-0">
                                            <?php echo HtmlUtils::escape($text('DASHBOARD_NO_DRAFTS', 'No draft content.')); ?>
                                        </p>
                                    </div>
                                <?php else: ?>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($editorialDrafts as $draft): ?>
                                            <?php $draftTime = max(0, (int) ($draft['timestamp'] ?? 0)); ?>
                                            <a
                                                class="list-group-item list-group-item-action dashboard-list-item"
                                                href="<?php echo HtmlUtils::escape((string) ($draft['url'] ?? '#')); ?>"
                                            >
                                                <div class="d-flex justify-content-between align-items-start gap-3">
                                                    <div class="dashboard-list-content">
                                                        <span class="dashboard-item-link">
                                                            <?php echo HtmlUtils::escape((string) ($draft['label'] ?? '')); ?>
                                                        </span>
                                                        <div class="small text-muted mt-1">
                                                            <i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames((string) ($draft['module_icon'] ?? 'puzzle-piece')); ?>"></i>
                                                            <?php echo HtmlUtils::escape((string) ($draft['module_title'] ?? '')); ?>
                                                        </div>
                                                    </div>
                                                    <span class="badge bg-warning text-dark rounded-pill">
                                                        <?php echo HtmlUtils::escape($text('AWAITING', 'Awaiting')); ?>
                                                    </span>
                                                </div>
                                                <?php if ($draftTime > 0): ?>
                                                    <time
                                                        class="js-relative-time d-block text-muted small mt-2"
                                                        datetime="<?php echo HtmlUtils::escape(gmdate('c', $draftTime)); ?>"
                                                        data-timestamp="<?php echo $draftTime; ?>"
                                                        title="<?php echo HtmlUtils::escape($absoluteTime($draftTime)); ?>"
                                                    ><?php echo HtmlUtils::escape($absoluteTime($draftTime)); ?></time>
                                                <?php endif; ?>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </section>

                        <?php if ($showMessages): ?>
                            <section class="col-12 col-md-6 col-xl-12" aria-labelledby="dashboard-messages-title">
                                <div class="card dashboard-panel dashboard-panel--messages h-100">
                                    <div class="card-header dashboard-panel-header py-3 d-flex justify-content-between align-items-center gap-3">
                                        <h2 id="dashboard-messages-title" class="dashboard-panel-title mb-0">
                                            <span class="dashboard-panel-heading-icon" aria-hidden="true">
                                                <i class="fa-light fa-fw fa-envelope"></i>
                                            </span>
                                            <?php echo HtmlUtils::escape($text('DASHBOARD_LATEST_MESSAGES', 'Latest messages')); ?>
                                        </h2>
                                        <a class="small text-nowrap" href="module=message&amp;view=list">
                                            <?php echo HtmlUtils::escape($text('DASHBOARD_VIEW_ALL', 'View all')); ?>
                                        </a>
                                    </div>
                                    <?php if (!$messages): ?>
                                        <div class="card-body dashboard-empty-state text-center text-muted py-4">
                                            <i class="fa-light fa-fw fa-envelope-open fa-2x mb-3"></i>
                                            <p class="mb-0">
                                                <?php echo HtmlUtils::escape($text('DASHBOARD_NO_MESSAGES', 'No message received.')); ?>
                                            </p>
                                        </div>
                                    <?php else: ?>
                                        <div class="list-group list-group-flush">
                                            <?php foreach ($messages as $message): ?>
                                                <?php
                                                $messageTime = max(0, (int) ($message['timestamp'] ?? 0));
                                                $sender = (string) ($message['sender'] ?? '');
                                                if ($sender === '') {
                                                    $sender = $text('DASHBOARD_UNKNOWN_SENDER', 'Unknown sender');
                                                }
                                                ?>
                                                <a
                                                    class="list-group-item list-group-item-action dashboard-list-item"
                                                    href="<?php echo HtmlUtils::escape((string) ($message['url'] ?? '#')); ?>"
                                                >
                                                    <div class="d-flex justify-content-between align-items-start gap-3">
                                                        <div class="dashboard-list-content">
                                                            <span class="dashboard-item-link">
                                                                <?php echo HtmlUtils::escape((string) ($message['subject'] ?? '')); ?>
                                                            </span>
                                                            <div class="small text-muted mt-1">
                                                                <?php echo HtmlUtils::escape($formatText(
                                                                    'DASHBOARD_MESSAGE_FROM',
                                                                    'From %s',
                                                                    [$sender]
                                                                )); ?>
                                                            </div>
                                                        </div>
                                                        <?php if ($messageTime > 0): ?>
                                                            <time
                                                                class="js-relative-time dashboard-list-time text-muted small"
                                                                datetime="<?php echo HtmlUtils::escape(gmdate('c', $messageTime)); ?>"
                                                                data-timestamp="<?php echo $messageTime; ?>"
                                                                title="<?php echo HtmlUtils::escape($absoluteTime($messageTime)); ?>"
                                                            ><?php echo HtmlUtils::escape($absoluteTime($messageTime)); ?></time>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if (($message['excerpt'] ?? '') !== ''): ?>
                                                        <p class="dashboard-message-excerpt text-muted small mb-0 mt-2">
                                                            <?php echo HtmlUtils::escape((string) $message['excerpt']); ?>
                                                        </p>
                                                    <?php endif; ?>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </section>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <section class="mb-4" aria-labelledby="dashboard-shortcuts-title">
                <h2 id="dashboard-shortcuts-title" class="h5 dashboard-overview-title mb-3">
                    <?php echo HtmlUtils::escape($text('DASHBOARD_SHORTCUTS', 'Shortcuts')); ?>
                </h2>
                <div class="row g-3">
                    <div class="col-12 col-sm-6 col-xl-3">
                        <a
                            class="dashboard-shortcut dashboard-shortcut--analytics"
                            href="https://www.google.com/analytics/web/"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <span class="dashboard-shortcut-watermark" aria-hidden="true">
                                <i class="fa-light fa-fw fa-chart-simple"></i>
                            </span>
                            <span class="dashboard-shortcut-label">Google Analytics</span>
                            <i
                                class="fa-light fa-fw fa-arrow-up-right-from-square dashboard-shortcut-arrow"
                                aria-hidden="true"
                            ></i>
                            <span class="visually-hidden">
                                (<?php echo HtmlUtils::escape($text('DASHBOARD_NEW_TAB', 'opens in a new tab')); ?>)
                            </span>
                        </a>
                    </div>
                    <div class="col-12 col-sm-6 col-xl-3">
                        <a
                            class="dashboard-shortcut dashboard-shortcut--business"
                            href="https://business.google.com/en-all/business-profile/"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <span class="dashboard-shortcut-watermark" aria-hidden="true">
                                <i class="fa-light fa-fw fa-store"></i>
                            </span>
                            <span class="dashboard-shortcut-label">Google Business Profile</span>
                            <i
                                class="fa-light fa-fw fa-arrow-up-right-from-square dashboard-shortcut-arrow"
                                aria-hidden="true"
                            ></i>
                            <span class="visually-hidden">
                                (<?php echo HtmlUtils::escape($text('DASHBOARD_NEW_TAB', 'opens in a new tab')); ?>)
                            </span>
                        </a>
                    </div>
                </div>
            </section>
            <?php if (is_array($syncAlert ?? null)): ?>
                <?php $syncClass = ['notice' => 'info', 'warning' => 'warning', 'error' => 'danger'][$syncAlert['status']] ?? 'info'; ?>
                <section class="mt-4">
                    <div class="alert alert-<?php echo $syncClass; ?> d-flex flex-wrap align-items-center gap-3 mb-0" role="status">
                        <i class="fa-light fa-fw fa-clock fa-2x" aria-hidden="true"></i>
                        <div class="flex-fill">
                            <strong><?php echo HtmlUtils::escape($syncAlert['headline']); ?></strong>
                            <?php if ($syncAlert['help'] !== ''): ?><br><?php echo HtmlUtils::escape($syncAlert['help']); ?><?php endif; ?>
                        </div>
                        <a class="btn btn-sm btn-outline-dark" href="module=diagnostic"><?php echo HtmlUtils::escape($text('DIAG_SEE', 'See the diagnostic')); ?></a>
                    </div>
                </section>
            <?php endif; ?>
            <?php DevCarl\Common\Core\Extensions\Hooks::dispatch('admin.dashboard', $adminContext); ?>
        </main>
    </div>
</div>
