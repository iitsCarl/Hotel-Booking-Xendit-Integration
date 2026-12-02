<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

$text = static function (string $key, string $fallback) use ($adminContext): string {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$countLabels = [
    'languages' => $text('IMPORT_COUNT_LANGUAGES', 'Languages'),
    'pages' => $text('IMPORT_COUNT_PAGES', 'Pages'),
    'articles' => $text('IMPORT_COUNT_ARTICLES', 'Articles'),
    'menus' => $text('IMPORT_COUNT_MENUS', 'Menu entries'),
    'widgets' => $text('IMPORT_COUNT_WIDGETS', 'Widgets'),
    'slides' => $text('IMPORT_COUNT_SLIDES', 'Slides'),
    'media' => $text('IMPORT_COUNT_MEDIA', 'Media library'),
    'comments' => $text('IMPORT_COUNT_COMMENTS', 'Comments'),
    'messages' => $text('IMPORT_COUNT_MESSAGES', 'Messages'),
    'users' => $text('IMPORT_COUNT_USERS', 'Accounts'),
    'files' => $text('IMPORT_COUNT_FILES', 'Files of the media'),
    'logos' => $text('IMPORT_COUNT_LOGOS', 'Logos'),
    'settings' => $text('IMPORT_COUNT_SETTINGS', 'Settings')
];
$stepLabels = [
    'content' => $text('IMPORT_STEP_CONTENT', 'Languages and content'),
    'users' => $text('IMPORT_STEP_USERS', 'Accounts'),
    'files' => $text('IMPORT_STEP_FILES', 'Files of the media and logos'),
    'settings' => $text('IMPORT_STEP_SETTINGS', 'Settings'),
    'finish' => $text('IMPORT_STEP_FINISH', 'Report')
];
$note = static function (array $note) use ($text): string {
    $messages = [
        'privacy_page' => $text('IMPORT_NOTE_PRIVACY', 'The privacy policy page of version 8 was added, with its menu entry: complete it with the details of your company.'),
        'unknown_table' => $text('IMPORT_NOTE_UNKNOWN_TABLE', 'The table %s, of a module of your own, is not imported.'),
        'comments_pending' => $text('IMPORT_NOTE_COMMENTS', 'Comments awaiting moderation imported: %s. Accept or delete them in Comments.'),
        'unknown_page_model' => $text('IMPORT_NOTE_PAGE_MODEL', 'The pages of the model %s, which the theme of version 8 does not have, answer with a page not found: give them another model, or add this view to a child theme.'),
        'unknown_widget_type' => $text('IMPORT_NOTE_WIDGET_TYPE', 'The widgets of the type %s, which the theme of version 8 does not have, show their text alone: give them another type, or add this widget to a child theme.'),
        'undrawn_icons' => $text('IMPORT_NOTE_ICONS', 'Icons of your content that the theme of version 8 does not have: %s. Replace them with other icons, or with images.'),
        'no_media_folder' => $text('IMPORT_NOTE_NO_MEDIA', 'No media folder was found in the old site: its images are missing.'),
        'maintenance_not_imported' => $text('IMPORT_NOTE_MAINTENANCE', 'Your old site was in maintenance mode: this site is not.'),
        'check_theme' => $text('IMPORT_NOTE_THEME', 'Version 8 has a new theme: browse every page of your site, and move the changes you made to the theme of version 7 into a child theme.'),
        'check_colours' => $text('IMPORT_NOTE_COLOURS', 'Set your brand colours, and your logos if they did not follow, in Settings, Appearance tab.')
    ];
    $message = $messages[$note[1] ?? ''] ?? (string) ($note[1] ?? '');

    return HtmlUtils::escape(sprintf($message, (string) ($note[2] ?? '')));
};
$counts = static function (array $values) use ($countLabels): string {
    $html = '<dl class="row mb-0">';
    foreach ($countLabels as $key => $label) {
        if (array_key_exists($key, $values)) {
            $html .= '<dt class="col-7 col-sm-5 fw-normal">' . HtmlUtils::escape($label) . '</dt><dd class="col-5 col-sm-7 mb-1"><b>' . (int) $values[$key] . '</b></dd>';
        }
    }

    return $html . '</dl>';
};
?>

<div class="container-fluid import-screen">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            $contentHeaderTitle = $text('IMPORT_TITLE', 'Import a DevCarl CMS 7 site');
            $contentHeaderIcon = 'file-arrow-down';
            require __DIR__ . '/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <p class="mb-4"><?php echo HtmlUtils::escape($text('IMPORT_INTRO', 'Bring the content of your DevCarl CMS 7 site into this site: its languages, pages, articles, menus, widgets, slides, media, comments, messages, accounts, texts, e-mails, logos and settings, with their addresses. Your old site is only read: it keeps working until you point your domain to this one.')); ?></p>

            <?php if (is_array($importState)) { ?>
                <section class="card admin-panel-card mb-4" data-import-run data-url="module=import" data-token="<?php echo HtmlUtils::escape($csrf_token); ?>"
                    data-error="<?php echo HtmlUtils::escape($text('IMPORT_ERROR', 'The import failed.')); ?>">
                    <div class="card-body">
                        <h2 class="h5"><i class="fa-light fa-fw fa-spinner fa-spin" aria-hidden="true" data-import-icon></i> <?php echo HtmlUtils::escape($text('IMPORT_RUNNING', 'Import in progress: keep this page open.')); ?></h2>
                        <p class="text-muted small"><?php echo HtmlUtils::escape(sprintf($text('IMPORT_FROM', 'From %s'), (string) $importState['path'])); ?></p>
                        <ol class="list-group list-group-numbered mb-3">
                            <?php foreach ($importSteps as $index => $step) { ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center" data-step="<?php echo HtmlUtils::escape($step); ?>" data-index="<?php echo (int) $index; ?>"
                                    data-state="<?php echo $index < (int) $importState['step'] ? 'done' : ($index === (int) $importState['step'] ? 'current' : 'waiting'); ?>">
                                    <span class="ms-2 me-auto"><?php echo HtmlUtils::escape($stepLabels[$step] ?? $step); ?></span>
                                    <span class="small text-muted" data-progress></span>
                                    <i class="fa-light fa-fw ms-2 <?php echo $index < (int) $importState['step'] ? 'fa-circle-check text-success' : 'fa-hourglass-half text-muted'; ?>" aria-hidden="true" data-mark></i>
                                </li>
                            <?php } ?>
                        </ol>
                        <div class="alert alert-danger d-none" role="alert" data-import-error></div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary d-none" data-import-resume><i class="fa-light fa-fw fa-play" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('IMPORT_RESUME', 'Resume')); ?></button>
                            <form method="post" action="module=import" class="m-0" data-import-cancel>
                                <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                                <input type="hidden" name="action" value="cancel">
                                <button type="submit" class="btn btn-outline-secondary"><i class="fa-light fa-fw fa-xmark" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('IMPORT_CANCEL', 'Stop the import')); ?></button>
                            </form>
                        </div>
                    </div>
                </section>
            <?php } elseif (is_array($importAnalysis)) { ?>
                <section class="card admin-panel-card mb-4">
                    <div class="card-body">
                        <h2 class="h5"><i class="fa-light fa-fw fa-list-check" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('IMPORT_ANALYSIS', 'What will be imported')); ?></h2>
                        <p class="text-muted small mb-3"><?php echo HtmlUtils::escape(sprintf($text('IMPORT_FROM', 'From %s'), (string) $importAnalysis['path'])); ?></p>
                        <?php if ((string) $importAnalysis['title'] !== '') { ?>
                            <p><b><?php echo HtmlUtils::escape((string) $importAnalysis['title']); ?></b> · <?php echo HtmlUtils::escape(implode(', ', (array) $importAnalysis['languages'])); ?></p>
                        <?php } ?>
                        <?php echo $counts(array_merge((array) $importAnalysis['counts'], ['files' => (int) $importAnalysis['files']])); ?>
                        <?php if (!empty($importAnalysis['unknown_tables'])) { ?>
                            <p class="mt-3 mb-0 small"><i class="fa-light fa-fw fa-circle-info" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf($text('IMPORT_UNKNOWN_TABLES', 'Not imported, tables of modules of your own: %s.'), implode(', ', (array) $importAnalysis['unknown_tables']))); ?></p>
                        <?php } ?>
                        <div class="alert alert-warning mt-3" role="alert">
                            <i class="fa-light fa-fw fa-triangle-exclamation" aria-hidden="true"></i>
                            <?php
                            $replaced = (array) $importAnalysis['replaced'];
                            echo HtmlUtils::escape(sprintf(
                                $text('IMPORT_REPLACED', 'The content of this site is replaced by that of your old site: its %1$s pages, %2$s articles, %3$s widgets and %4$s forms, its menus, slides, media, texts and e-mails. The accounts of this site are kept.'),
                                (int) ($replaced['pages'] ?? 0), (int) ($replaced['articles'] ?? 0), (int) ($replaced['widgets'] ?? 0), (int) ($replaced['forms'] ?? 0)
                            )); ?>
                        </div>
                        <form method="post" action="module=import" class="mb-3">
                            <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                            <input type="hidden" name="action" value="start">
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="confirm" value="1" id="import-confirm" required>
                                <label class="form-check-label" for="import-confirm"><?php echo HtmlUtils::escape($text('IMPORT_CONFIRM', 'I have a backup of this site, and I want to replace its content.')); ?></label>
                            </div>
                            <button type="submit" class="btn btn-primary"><i class="fa-light fa-fw fa-file-arrow-down" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('IMPORT_START', 'Import')); ?></button>
                        </form>
                        <form method="post" action="module=import" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                            <input type="hidden" name="action" value="cancel">
                            <button type="submit" class="btn btn-link px-0"><?php echo HtmlUtils::escape($text('IMPORT_OTHER_FOLDER', 'Choose another folder')); ?></button>
                        </form>
                    </div>
                </section>
            <?php } else { ?>
                <section class="card admin-panel-card mb-4">
                    <div class="card-body">
                        <h2 class="h5"><i class="fa-light fa-fw fa-folder-open" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('IMPORT_FOLDER', 'Folder of your version 7 site')); ?></h2>
                        <?php if (!empty($importDemo)) { ?>
                            <div class="alert alert-info" role="alert">This action is disabled in the demo mode</div>
                        <?php } ?>
                        <p class="small text-muted"><?php echo HtmlUtils::escape($text('IMPORT_FOLDER_HELP', 'The folder on this server that holds the files of your old site, with its config folder: the import reads its database with the access written there. Install this site beside it, on the same hosting account.')); ?></p>
                        <form method="post" action="module=import">
                            <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                            <input type="hidden" name="action" value="analyse">
                            <?php if ($importCandidates !== []) { ?>
                                <p class="mb-2"><?php echo HtmlUtils::escape($text('IMPORT_FOUND', 'Sites found beside this one:')); ?></p>
                                <?php foreach ($importCandidates as $index => $candidate) { ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="path" value="<?php echo HtmlUtils::escape($candidate); ?>" id="import-path-<?php echo (int) $index; ?>"<?php echo $index === 0 ? ' checked' : ''; ?>>
                                        <label class="form-check-label" for="import-path-<?php echo (int) $index; ?>"><code class="text-break"><?php echo HtmlUtils::escape($candidate); ?></code></label>
                                    </div>
                                <?php } ?>
                                <p class="mt-3 mb-2"><?php echo HtmlUtils::escape($text('IMPORT_OR_PATH', 'Or another folder:')); ?></p>
                            <?php } ?>
                            <div class="input-group mb-3">
                                <input type="text" class="form-control" name="path_other" placeholder="/var/www/my-old-site/" aria-label="<?php echo HtmlUtils::escape($text('IMPORT_FOLDER', 'Folder of your version 7 site')); ?>"<?php echo $importCandidates === [] ? ' required' : ''; ?> data-import-path>
                                <button type="submit" class="btn btn-primary"<?php echo !empty($importDemo) ? ' disabled' : ''; ?>><i class="fa-light fa-fw fa-list-check" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('IMPORT_ANALYSE', 'Analyse')); ?></button>
                            </div>
                        </form>
                    </div>
                </section>
            <?php } ?>

            <?php if (is_array($importReport)) { ?>
                <section class="card admin-panel-card mb-4">
                    <div class="card-body">
                        <h2 class="h5"><i class="fa-light fa-fw fa-circle-check text-success" aria-hidden="true"></i> <?php echo HtmlUtils::escape($text('IMPORT_REPORT', 'Report of the last import')); ?></h2>
                        <p class="text-muted small mb-3"><?php echo HtmlUtils::escape(sprintf($text('IMPORT_FROM', 'From %s'), (string) $importReport['path'])); ?> · <?php echo HtmlUtils::escape(date('Y-m-d H:i', (int) $importReport['finished'])); ?></p>
                        <?php echo $counts((array) $importReport['counts']); ?>
                        <?php
                        $todo = array_values(array_filter((array) $importReport['notes'], static fn ($row) => ($row[0] ?? '') === 'todo'));
                        $info = array_values(array_filter((array) $importReport['notes'], static fn ($row) => ($row[0] ?? '') === 'info'));
                        if ($todo !== []) { ?>
                            <h3 class="h6 mt-4"><?php echo HtmlUtils::escape($text('IMPORT_TODO', 'To do')); ?></h3>
                            <ul class="mb-0">
                                <?php foreach ($todo as $row) { ?><li><?php echo $note($row); ?></li><?php } ?>
                            </ul>
                        <?php }
                        if ($info !== []) { ?>
                            <h3 class="h6 mt-4"><?php echo HtmlUtils::escape($text('IMPORT_INFO', 'For information')); ?></h3>
                            <ul class="mb-0">
                                <?php foreach ($info as $row) { ?><li><?php echo $note($row); ?></li><?php } ?>
                            </ul>
                        <?php } ?>
                    </div>
                </section>
            <?php } ?>
        </main>
    </div>
</div>
