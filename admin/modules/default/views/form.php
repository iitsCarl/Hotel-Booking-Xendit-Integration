<?php

use DevCarl\Admin\Models\ModuleModel;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\DateUtils;

$renderMutationButton = static function ($action, array $parameters, $title, $iconClasses, $confirm = '') {
    $formAction = http_build_query(
        array_merge(['module' => MODULE, 'view' => 'form'], $parameters),
        '',
        '&',
        PHP_QUERY_RFC3986
    );
    $classes = 'btn-reset tips' . ($confirm !== '' ? ' js-confirm' : '');
    echo '<button type="submit" class="' . HtmlUtils::escape($classes) . '"'
        . ' name="action" value="' . HtmlUtils::escape($action) . '"'
        . ' formaction="' . HtmlUtils::escape($formAction) . '"'
        . ' title="' . HtmlUtils::escape($title) . '"'
        . ' aria-label="' . HtmlUtils::escape($title) . '"'
        . ($confirm !== '' ? ' data-confirm="' . HtmlUtils::escape($confirm) . '"' : '')
        . '><i class="' . HtmlUtils::escape(HtmlUtils::classNames($iconClasses)) . '"></i></button>';
};
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            if (!$adminContext->noAccess) { ?>
                <form id="form" class="form-horizontal" role="form" action="module=<?php echo MODULE; ?>&view=form" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">

                    <?php
                    $contentHeaderTitle = TITLE_ELEMENT;
                    $contentHeaderIcon = ICON;

                    ob_start();
                    if (is_array($lastActivity ?? null)) {
                        $activityTime = (int) ($lastActivity['created_at'] ?? 0); ?>
                        <div class="small text-muted mt-1">
                            <i class="fa-light fa-fw fa-clock"></i>
                            <span class="js-last-activity"
                                  data-owner="<?php echo HtmlUtils::escape((string) ($lastActivity['owner'] ?? '')); ?>"
                                  data-timestamp="<?php echo $activityTime; ?>"
                                  data-template="<?php echo HtmlUtils::escape($adminContext->texts['LAST_MODIFIED_BY'] ?? 'Modified by %s %s'); ?>"
                                  title="<?php echo HtmlUtils::escape(DateUtils::strftime(PMS_DATE_FORMAT . ' ' . PMS_TIME_FORMAT, $activityTime)); ?>"></span>
                        </div>
                    <?php }
                    $contentHeaderSubtitle = (string) ob_get_clean();

                    ob_start();
                    if ($adminContext->addAllowed && $db_access) { ?>
                        <a href="module=<?php echo MODULE; ?>&view=form&id=0" data-confirm="<?php echo HtmlUtils::escape($adminContext->texts['LOOSE_DATAS']); ?>" class="btn btn-primary js-confirm">
                            <i class="fa-light fa-fw fa-plus-circle"></i> <span class="d-none d-sm-inline-block"><?php echo $adminContext->texts['NEW']; ?></span>
                        </a>
                    <?php
                    }

                    if (file_exists($directory . '/views/partials/custom_nav_form.php')) include($directory . '/views/partials/custom_nav_form.php'); ?>

                    <?php
                    // A module of a single item has no list to go back to (AdminContext::$listAllowed).
                    $hasList = $adminContext->listAllowed;
                    if ($hasList) { ?>
                        <a href="module=<?php echo MODULE; ?>&view=list" class="btn btn-secondary">
                            <i class="fa-light fa-fw fa-reply"></i> <span class="d-none d-sm-inline-block"><?php echo $adminContext->texts['BACK_TO_LIST']; ?></span>
                        </a>
                    <?php
                    }
                    if ($db_access && !$editLocked) {
                        if ($id > 0) {
                            if ($adminContext->editAllowed) { ?>
                                <button type="submit" name="edit" class="btn <?php echo $hasList ? 'btn-secondary d-none d-sm-inline-block' : 'btn-success'; ?>">
                                    <i class="fa-light fa-fw fa-floppy-disk"></i> <?php echo $adminContext->texts['SAVE']; ?>
                                </button>
                                <?php if ($hasList) { ?>
                                    <button type="submit" name="edit_back" class="btn btn-success">
                                        <i class="fa-light fa-fw fa-floppy-disk"></i> <span class="d-none d-sm-inline-block"><?php echo $adminContext->texts['SAVE_EXIT']; ?></span>
                                    </button>
                                <?php } ?>
                            <?php
                            }
                            if ($adminContext->addAllowed) { ?>
                                <button type="submit" name="add" class="btn btn-secondary">
                                    <i class="fa-light fa-fw fa-copy"></i> <span class="d-none d-sm-inline-block"><?php echo $adminContext->texts['REPLICATE']; ?></span>
                                </button>
                            <?php
                            }
                        } else {
                            if ($adminContext->addAllowed) { ?>
                                <button type="submit" name="add" class="btn <?php echo $hasList ? 'btn-secondary d-none d-sm-inline-block' : 'btn-success'; ?>">
                                    <i class="fa-light fa-fw fa-floppy-disk"></i> <?php echo $adminContext->texts['SAVE']; ?>
                                </button>
                                <?php if ($hasList) { ?>
                                    <button type="submit" name="add_back" class="btn btn-success">
                                        <i class="fa-light fa-fw fa-floppy-disk"></i> <span class="d-none d-sm-inline-block"><?php echo $adminContext->texts['SAVE_EXIT']; ?></span>
                                    </button>
                                <?php } ?>
                    <?php
                            }
                        }
                    }
                    $contentHeaderActions = (string) ob_get_clean();

                    require dirname(__DIR__, 3) . '/views/partials/content_header.php';
                    ?>

                    <?php if ($editLocked) { ?>
                            <div class="alert alert-warning show" role="alert">
                                <i class="fa-light fa-fw fa-user-lock"></i>
                                <?php
                                echo HtmlUtils::escape(sprintf(
                                    $adminContext->texts['EDIT_LOCKED'] ?? 'This item is currently being edited by %s. The form is read-only.',
                                    $editLock['owner'] !== '' ? $editLock['owner'] : 'another user'
                                ));
                                ?>
                            </div>
                    <?php } ?>
                    <?php if (!empty($autosave['enabled']) && is_array($autosave['draft'] ?? null)) { ?>
                        <div id="autosave-recovery" class="alert alert-info show" role="alert">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span>
                                    <i class="fa-light fa-fw fa-clock-rotate-left"></i>
                                    <span id="autosave-recovery-message"></span>
                                </span>
                                <span class="text-nowrap">
                                    <button type="button" id="autosave-restore" class="btn btn-sm btn-primary">
                                        <?php echo HtmlUtils::escape($adminContext->texts['AUTOSAVE_RESTORE'] ?? 'Restore'); ?>
                                    </button>
                                    <button type="button" id="autosave-discard" class="btn btn-sm btn-outline-secondary">
                                        <?php echo HtmlUtils::escape($adminContext->texts['AUTOSAVE_DISCARD'] ?? 'Discard'); ?>
                                    </button>
                                </span>
                            </div>
                        </div>
                    <?php } ?>
                    <div class="alert-container">
                        <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                        <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
                    </div>
                    <?php if (!empty($autosave['enabled'])) { ?>
                        <div id="autosave-status" class="small text-muted text-end mb-2" aria-live="polite"></div>
                    <?php } ?>

                    <?php
                    if ($db_access) { ?>

                        <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
                        <div class="row">
                            <div class="col-xl-8">
                                <div class="card admin-panel-card mb-3">
                                    <?php
                                    if (MULTILINGUAL) { ?>
                                        <div class="card-header admin-panel-tabs-header">
                                            <ul class="nav nav-tabs card-header-tabs admin-panel-tabs">
                                                <?php
                                                foreach ($languages as $i => $lang) { ?>
                                                    <li class="nav-item">
                                                        <a class="nav-link form-language-tab <?php if (PMS_DEFAULT_LANG == $lang['id']) echo 'active'; ?>"
                                                           data-bs-toggle="tab"
                                                           data-language-title="<?php echo HtmlUtils::escape($lang['title']); ?>"
                                                           href="#lang_<?php echo (int) $lang['id']; ?>">
                                                            <img src="<?php echo HtmlUtils::url($lang['image']); ?>" alt="" border="0">
                                                            <span class="hidden-xs">
                                                                <?php echo HtmlUtils::escape($lang['title']);
                                                                if (PMS_DEFAULT_LANG == $lang['id']) echo ' <em>(default)</em>'; ?>
                                                            </span>
                                                        </a>
                                                    </li>
                                                <?php
                                                } ?>
                                            </ul>
                                        </div>
                                    <?php
                                    } ?>
                                    <div class="card-body tab-content">
                                        <?php
                                        foreach ($languages as $i => $lang) {
                                            $id_lang = (MULTILINGUAL) ? $lang['id'] : 0; ?>
                                            <div id="lang_<?php echo $id_lang; ?>" class="tab-pane fade <?php if (!MULTILINGUAL || PMS_DEFAULT_LANG == $id_lang) echo 'show active'; ?>">
                                                <?php
                                                foreach ($fields as $tableName => $fields_table) {
                                                    if ($tableName != MODULE) {
                                                        $id_lang_table = ($fields_table['table']['multi'] == 1) ? $lang['id'] : 0;
                                                        $sortableTable = isset($fields_table['fields']['rank'])
                                                            && ($id_lang_table == PMS_DEFAULT_LANG || $id_lang_table == 0);
                                                        if ($id_lang == PMS_DEFAULT_LANG || $id_lang == 0 || $fields_table['table']['multi'] == 1) { ?>

                                                            <fieldset class="mt-5">
                                                                <legend><?php echo $fields_table['table']['tableLabel']; ?></legend>
                                                                <table class="table table-hover form-table<?php if ($sortableTable) echo ' form-table-sortable'; ?>" id="table_<?php echo $tableName; ?>_<?php echo $id_lang; ?>">
                                                                    <thead>
                                                                        <tr>
                                                                            <?php if ($sortableTable) { ?>
                                                                                <th class="form-table-drag-column">
                                                                                    <span class="visually-hidden"><?php echo HtmlUtils::escape($adminContext->texts['POSITION']); ?></span>
                                                                                </th>
                                                                            <?php } ?>
                                                                            <?php
                                                                            foreach ($fields_table['fields'] as $fieldName => $field) {
                                                                                $hiddenField = in_array($fieldName, ['id', 'rank'], true) || $field->type === 'hidden';
                                                                                if ($fieldName == 'id' || $id_lang_table == PMS_DEFAULT_LANG || $field->multilingual || $id_lang_table == 0) { ?>
                                                                                    <th<?php if ($hiddenField) echo ' class="d-none"'; ?>><?php echo $field->label; ?></th>
                                                                            <?php
                                                                                }
                                                                            } ?>
                                                                            <th width="50"><?php echo $adminContext->texts['ACTIONS']; ?></th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php
                                                                        for ($index = 0; $index < $fields_table['maxRows']; $index++) { ?>
                                                                            <tr>
                                                                                <?php if ($sortableTable) { ?>
                                                                                    <td class="form-table-drag-column">
                                                                                        <button type="button"
                                                                                                class="btn-reset form-table-drag-handle"
                                                                                                title="<?php echo HtmlUtils::escape($adminContext->texts['POSITION']); ?>"
                                                                                                aria-label="<?php echo HtmlUtils::escape($adminContext->texts['POSITION']); ?>">
                                                                                            <i class="fa-solid fa-fw fa-ellipsis-vertical"></i>
                                                                                        </button>
                                                                                    </td>
                                                                                <?php } ?>
                                                                                <?php
                                                                                foreach ($fields_table['fields'] as $fieldName => $field) {
                                                                                    if ($fieldName == 'id' || $id_lang_table == PMS_DEFAULT_LANG || $field->multilingual || $id_lang_table == 0) {
                                                                                        $hiddenField = in_array($fieldName, ['id', 'rank'], true) || $field->type === 'hidden';
                                                                                        $notice = $field->getNotice($index, $id_lang_table); ?>
                                                                                        <td class="text-center form-inline input-<?php echo $field->type . $model->getClassAttr($field->type, $field->validation, $notice, $id_lang_table); ?><?php if ($hiddenField) echo ' d-none form-table-' . $fieldName; ?>">
                                                                                            <?php
                                                                                            $model->displayField($field, $tableName, $index, $id_lang_table);
                                                                                            if ($notice != '') { ?>
                                                                                                <span class="glyphicon glyphicon-remove form-control-feedback"></span>
                                                                                            <?php
                                                                                            }
                                                                                            if ($notice != '') { ?>
                                                                                                <p class="text-danger" data-field-error><?php echo HtmlUtils::escape($notice); ?></p>
                                                                                            <?php
                                                                                            } ?>
                                                                                        </td>
                                                                                <?php
                                                                                    }
                                                                                } ?>
                                                                                <td class="text-center">
                                                                                    <?php
                                                                                    if ($adminContext->deleteAllowed) { ?>
                                                                                        <?php
                                                                                        $renderMutationButton(
                                                                                            'delete_row',
                                                                                            [
                                                                                                'id' => (int) $id,
                                                                                                'table' => $tableName,
                                                                                                'row' => (int) $fields_table['fields']['id']->getValue(false, $index, $id_lang_table),
                                                                                                'fieldref' => $fields_table['table']['fieldRef']
                                                                                            ],
                                                                                            $adminContext->texts['DELETE'],
                                                                                            'fa-light fa-fw fa-trash-alt text-danger',
                                                                                            $adminContext->texts['DELETE_CONFIRM2'] . ' ' . $adminContext->texts['LOOSE_DATAS']
                                                                                        );
                                                                                        ?>
                                                                                    <?php } ?>
                                                                                </td>
                                                                            </tr>
                                                                        <?php
                                                                        }
                                                                        if ($index == 0 && ($id_lang_table == PMS_DEFAULT_LANG || $id_lang_table == 0)) { ?>
                                                                            <tr>
                                                                                <?php if ($sortableTable) { ?>
                                                                                    <td class="form-table-drag-column">
                                                                                        <button type="button"
                                                                                                class="btn-reset form-table-drag-handle"
                                                                                                title="<?php echo HtmlUtils::escape($adminContext->texts['POSITION']); ?>"
                                                                                                aria-label="<?php echo HtmlUtils::escape($adminContext->texts['POSITION']); ?>">
                                                                                            <i class="fa-solid fa-fw fa-ellipsis-vertical"></i>
                                                                                        </button>
                                                                                    </td>
                                                                                <?php } ?>
                                                                                <?php
                                                                                foreach ($fields_table['fields'] as $fieldName => $field) {
                                                                                    $hiddenField = in_array($fieldName, ['id', 'rank'], true) || $field->type === 'hidden'; ?>
                                                                                    <td class="text-center input-<?php echo $field->type . $model->getClassAttr($field->type, $field->validation, '', $id_lang_table); ?><?php if ($hiddenField) echo ' d-none form-table-' . $fieldName; ?>">
                                                                                        <?php $model->displayField($field, $tableName, 0, $id_lang_table); ?>
                                                                                    </td>
                                                                                <?php
                                                                                } ?>
                                                                                <td></td>
                                                                            </tr>
                                                                        <?php
                                                                        } ?>
                                                                    </tbody>
                                                                </table>
                                                                <?php
                                                                if ($id_lang == PMS_DEFAULT_LANG || $id_lang == 0) {
                                                                    if ($adminContext->editAllowed) { ?>
                                                                        <a href="#table_<?php echo $tableName; ?>_<?php echo $id_lang; ?>" class="new_entry btn btn-link"><i class="fa-light fa-fw fa-plus"></i> <?php echo $adminContext->texts['NEW_ENTRY']; ?></a>
                                                                <?php
                                                                    }
                                                                } ?>
                                                            </fieldset>
                                                            <?php
                                                        }
                                                    } else {
                                                        foreach ($fields_table['fields'] as $fieldName => $field) {
                                                            if ($field->multilingual || $id_lang == 0) {
                                                                if ($field->type == 'separator') echo '<legend>' . $field->label . '</legend>';
                                                                // A hidden field carries its value, without a label nor a help text.
                                                                elseif ($field->type == 'hidden') $model->displayField($field, $tableName, 0, $id_lang);
                                                                else {
                                                                    $class = $model->getClassAttr($field->type, $field->validation, $field->getNotice(0, $id_lang), $id_lang);
                                                                    $class2 = $field->editor == 1 ? 'row-editor' : ''; ?>

                                                                    <div class="row mb-3 <?php echo $class2; ?>">
                                                                        <label class="col-xl-2 col-form-label">
                                                                            <?php echo $field->label;
                                                                            if (($id_lang == PMS_DEFAULT_LANG || $id_lang == 0) && $field->required) echo '&nbsp;<span class="text-danger">*</span>'; ?>
                                                                        </label>
                                                                        <div class="col-xl-8 col-xxl-7">
                                                                            <div class="<?php echo $class; ?> d-flex flex-wrap justify-content-start align-items-center gap-1">
                                                                                <?php
                                                                                $model->displayField($field, $tableName, 0, $id_lang);
                                                                                if ($field->getNotice(0, $id_lang) != '') echo '<p class="text-danger w-100 mb-0" data-field-error>' . HtmlUtils::escape($field->getNotice(0, $id_lang)) . '</p>'; ?>
                                                                            </div>
                                                                        </div>
                                                                        <?php if ($field->comment != '') { ?>
                                                                            <div class="col-xxl-3">
                                                                                <div class="pt-2 pb-2 text-info"><i class="fa-light fa-fw fa-info"></i> <?php echo $field->comment; ?></div>
                                                                            </div>
                                                                        <?php
                                                                        } ?>
                                                                    </div>
                                                    <?php
                                                                }
                                                            }
                                                        }
                                                    }
                                                }
                                                if (NB_FILES > 0) { ?>
                                                    <fieldset class="medias-gallery mt-5">
                                                        <legend class="form-inline">
                                                            <span class="text-uppercase me-3"><?php echo $adminContext->texts['MEDIAS']; ?></span>

                                                            <?php
                                                            if ($id_lang == PMS_DEFAULT_LANG || FILE_MULTI || $id_lang == 0) {
                                                                echo $mediasCounter[$id_lang]['num_uploaded'] . '/' . NB_FILES . ' - ' . $mediasCounter[$id_lang]['max_files'] . ' ' . $adminContext->texts['REMAINING'];

                                                                if ($upload_allowed) {
                                                                    if ($mediasCounter[$id_lang]['num_files'] > 0 && $adminContext->editAllowed) { ?>

                                                                        <label class="media-select-all d-inline-flex align-items-center gap-2 mb-0 me-2">
                                                                            <input type="checkbox" class="form-check-input selectall-files">
                                                                            <span><?php echo $adminContext->texts['SELECT_ALL']; ?></span>
                                                                        </label>

                                                                        <select name="multiple_actions_file" class="form-select form-select-sm">
                                                                            <option value="">- <?php echo $adminContext->texts['ACTIONS']; ?> -</option>
                                                                            <option value="check_multi_file"><?php echo $adminContext->texts['PUBLISH']; ?></option>
                                                                            <option value="uncheck_multi_file"><?php echo $adminContext->texts['UNPUBLISH']; ?></option>
                                                                            <option value="display_home_multi_file"><?php echo $adminContext->texts['SHOW_HOMEPAGE']; ?></option>
                                                                            <option value="remove_home_multi_file"><?php echo $adminContext->texts['REMOVE_HOMEPAGE']; ?></option>
                                                                            <option value="delete_multi_file"><?php echo $adminContext->texts['DELETE']; ?></option>
                                                                        </select>
                                                                    <?php
                                                                    }
                                                                    if ($mediasCounter[$id_lang]['max_files'] > 0) { ?>
                                                                        <input type="file" name="file_upload_<?php echo $id_lang; ?>" id="file_upload_<?php echo $id_lang; ?>" class="file_upload" rel="<?php echo $id_lang . ', ' . $mediasCounter[$id_lang]['max_files']; ?>">
                                                            <?php
                                                                    }
                                                                }
                                                            } ?>
                                                        </legend>
                                                        <div class="alert-container">
                                                            <div class="alert alert-info alert-dismissible fade show" role="alert"></div>
                                                        </div>
                                                        <?php if ($adminContext->uploadAllowed && (!empty($mediaSizeNotice) || !empty($uploadLimitsNotice))) { ?>
                                                            <div class="alert alert-info" role="note">
                                                                <?php if (!empty($mediaSizeNotice)) { ?>
                                                                    <div>
                                                                        <i class="fa-light fa-fw fa-image" aria-hidden="true"></i>
                                                                        <?php echo HtmlUtils::escape($mediaSizeNotice); ?>
                                                                    </div>
                                                                <?php } ?>
                                                                <?php if (!empty($uploadLimitsNotice)) { ?>
                                                                    <div>
                                                                        <i class="fa-light fa-fw fa-file-arrow-up" aria-hidden="true"></i>
                                                                        <?php echo HtmlUtils::escape($uploadLimitsNotice); ?>
                                                                    </div>
                                                                <?php } ?>
                                                            </div>
                                                        <?php } ?>
                                                        <?php
                                                        if ($adminContext->uploadAllowed) { ?>
                                                            <div id="file_upload_<?php echo $id_lang; ?>-queue" class="uploadify-queue"></div>
                                                        <?php
                                                        } ?>
                                                        <div class="uploaded clearfix alert alert-success" id="file_uploaded_<?php echo $id_lang; ?>">
                                                            <p><?php echo $adminContext->texts['FILES_READY_UPLOAD']; ?></p>
                                                            <?php
                                                            if (!empty($tmpFiles[$id_lang])) {
                                                                foreach ($tmpFiles[$id_lang] as $file) { ?>
                                                                    <div class="prev-file card float-start me-3" style="width: 18rem;">
                                                                        <?php
                                                                        if ($file[4] == 0 && $file[5] == 0 && array_key_exists($file[2], $pms_allowable_file_exts)) {
                                                                            $icon = $pms_allowable_file_exts[$file[2]]; ?>
                                                                            <i class="fa-regular fa-<?php echo HtmlUtils::classNames($icon_file); ?>"></i>
                                                                        <?php echo HtmlUtils::escape(substr((string) $file[1], 0, 15) . ((mb_strlen((string) $file[1]) >= 15) ? '...' : '.') . $file[2]) . '<br>' . HtmlUtils::escape($file[3]);
                                                                        } else { ?>
                                                                            <img class="card-img-top" src="<?php echo HtmlUtils::url(str_replace(SYSBASE, DOCBASE, (string) $file[0]), ''); ?>" alt="">
                                                                            <div class="card-body">
                                                                                <?php echo HtmlUtils::escape(substr((string) $file[1], 0, 15) . ((mb_strlen((string) $file[1]) >= 15) ? '...' : '.') . $file[2]) . '<br>' . HtmlUtils::escape($file[3] . ' | ' . (int) $file[4] . ' x ' . (int) $file[5]); ?>
                                                                            </div>
                                                                        <?php
                                                                        } ?>
                                                                    </div>
                                                            <?php
                                                                }
                                                            } ?>
                                                        </div>
                                                        <ul class="files-list<?php if ($id_lang == PMS_DEFAULT_LANG || FILE_MULTI || $id_lang == 0) echo ' sortable'; ?>" id="files_list_<?php echo $id_lang; ?>">
                                                            <?php
                                                            $files = $filesData[$id_lang] ?? [];
                                                            foreach ($files as $i => $file) { ?>

                                                                <li id="file_<?php echo $file['id']; ?>" class="card float-start me-3" data-media-file-id="<?php echo (int) $file['id']; ?>" style="width: 18rem;">
                                                                    <div class="prev-file">
                                                                        <?php echo $file['preview_html']; ?>
                                                                    </div>
                                                                    <div class="card-body">
                                                                        <div class="actions-file">
                                                                            <?php
                                                                            if ($file['type'] == "image") { ?>
                                                                                <a class="image-link" href="<?php echo DOCBASE . $file['paths']['zoom_path']; ?>" target="_blank"><i class="fa-light fa-fw fa-search-plus"></i></a>
                                                                                <?php
                                                                            }
                                                                            if ($adminContext->editAllowed) {
                                                                                $actionConfirm = $adminContext->texts['ACTION_CONFIRM'] . ' ' . $adminContext->texts['LOOSE_DATAS'];
                                                                                if ($file['checked'] == 0) { ?>
                                                                                    <?php
                                                                                    $renderMutationButton('check_file', ['id' => (int) $id, 'file' => (int) $file['id']], $adminContext->texts['PUBLISH'], 'fa-light fa-fw fa-check text-success', $actionConfirm);
                                                                                    $renderMutationButton('uncheck_file', ['id' => (int) $id, 'file' => (int) $file['id']], $adminContext->texts['UNPUBLISH'], 'fa-light fa-fw fa-ban text-danger', $actionConfirm);
                                                                                    ?>
                                                                                <?php
                                                                                } elseif ($file['checked'] == 1) { ?>
                                                                                    <i class="fa-light fa-fw fa-check text-muted"></i>
                                                                                    <?php $renderMutationButton('uncheck_file', ['id' => (int) $id, 'file' => (int) $file['id']], $adminContext->texts['UNPUBLISH'], 'fa-light fa-fw fa-ban text-danger', $actionConfirm); ?>
                                                                                <?php
                                                                                } elseif ($file['checked'] == 2) { ?>
                                                                                    <?php $renderMutationButton('check_file', ['id' => (int) $id, 'file' => (int) $file['id']], $adminContext->texts['PUBLISH'], 'fa-light fa-fw fa-check text-success', $actionConfirm); ?>
                                                                                    <i class="fa-light fa-fw fa-ban text-muted"></i>
                                                                                <?php
                                                                                }
                                                                                if ($file['home'] == 0) { ?>
                                                                                    <?php $renderMutationButton('display_home_file', ['id' => (int) $id, 'file' => (int) $file['id']], $adminContext->texts['SHOW_HOMEPAGE'], 'fa-light fa-fw fa-home text-danger', $actionConfirm); ?>
                                                                                <?php
                                                                                } elseif ($file['home'] == 1) { ?>
                                                                                    <?php $renderMutationButton('remove_home_file', ['id' => (int) $id, 'file' => (int) $file['id']], $adminContext->texts['REMOVE_HOMEPAGE'], 'fa-light fa-fw fa-home text-success', $actionConfirm); ?>
                                                                                <?php
                                                                                }
                                                                                if ($upload_allowed) {
                                                                                    if ($file['extension'] !== '') { ?>
                                                                                        <button type="button"
                                                                                                class="btn-reset tips module-media-replace"
                                                                                                title="<?php echo HtmlUtils::escape($adminContext->texts['MEDIA_REPLACE'] ?? 'Replace file'); ?>"
                                                                                                aria-label="<?php echo HtmlUtils::escape($adminContext->texts['MEDIA_REPLACE'] ?? 'Replace file'); ?>">
                                                                                            <i class="fa-light fa-fw fa-file-pen text-primary"></i>
                                                                                        </button>
                                                                                        <input type="file"
                                                                                               class="d-none module-media-replace-input"
                                                                                               accept=".<?php echo HtmlUtils::escape($file['extension']); ?>"
                                                                                               data-file-id="<?php echo (int) $file['id']; ?>"
                                                                                               data-item-id="<?php echo (int) $id; ?>"
                                                                                               data-lang="<?php echo (int) $id_lang; ?>">
                                                                                    <?php
                                                                                    } ?>
                                                                                    <?php
                                                                                    $renderMutationButton(
                                                                                        'delete_file',
                                                                                        ['id' => (int) $id, 'file' => (int) $file['id']],
                                                                                        $adminContext->texts['DELETE'],
                                                                                        'fa-light fa-fw fa-trash-alt text-danger',
                                                                                        $adminContext->texts['DELETE_FILE_CONFIRM'] . ' ' . $adminContext->texts['LOOSE_DATAS']
                                                                                    );
                                                                                    ?>
                                                                                    <?php
                                                                                }
                                                                            } ?>
                                                                            <button class="btn-reset copy-file-path" href="#" data-path="<?php echo htmlentities($file['copy_path'], ENT_QUOTES, 'UTF-8'); ?>" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php echo $adminContext->texts['COPY_FILE_LINK']; ?>">
                                                                                <i class="fa-light fa-fw fa-link text-primary"></i>
                                                                            </button>
                                                                            <a href="module=<?php echo MODULE; ?>&view=form&action=download&file=<?php echo $file['id']; ?>&id=<?php echo $id; ?>&type=<?php echo $file['type']; ?>" title="<?php echo $adminContext->texts['DOWNLOAD']; ?>">
                                                                                <i class="fa-light fa-fw fa-download"></i>
                                                                            </a>
                                                                            <input type="checkbox" class="form-check-input ms-1" name="multiple_file[]" value="<?php echo $file['id']; ?>">
                                                                        </div>
                                                                        <div class="infos-file">
                                                                            <input name="<?php echo $file['fieldname'] . '_label'; ?>" placeholder="Label" class="form-control" type="text" value="<?php echo $file['label']; ?>">
                                                                            <span class="filename"><?php echo $file['filename']; ?></span><br>
                                                                            <span class="filesize"><?php echo $file['filesize']; ?></span>
                                                                        </div>
                                                                    </div>
                                                                </li>

                                                            <?php
                                                            } ?>
                                                        </ul>
                                                        <div style="clear:left;"></div>
                                                    </fieldset>
                                                <?php
                                                } ?>
                                            </div>
                                        <?php
                                        } ?>
                                    </div>
                                </div>
                            </div>
                            <div class="col-xl-4">
                                <div class="card admin-panel-card mb-3">
                                    <div class="card-body">
                                        <?php
                                        if (MULTILINGUAL) { ?>
                                            <legend><?php echo $adminContext->texts['SETTINGS']; ?></legend>
                                            <?php
                                            foreach ($fields[MODULE]['fields'] as $fieldName => $field) {
                                                if (!$field->multilingual) {
                                                    if ($field->type == 'separator') echo '<legend>' . $field->label . '</legend>';
                                                    // A hidden field carries its value, without a label nor a help text.
                                                    elseif ($field->type == 'hidden') $model->displayField($field, MODULE, 0, PMS_DEFAULT_LANG);
                                                    else {
                                                        $class = $model->getClassAttr($field->type, $field->validation, $field->getNotice(0, PMS_DEFAULT_LANG), PMS_DEFAULT_LANG); ?>
                                                        <div class="row mb-3">
                                                            <label class="col-xl-4 col-form-label">
                                                                <?php echo $field->label;
                                                                if ($field->required) echo '&nbsp;<span class="text-danger">*</span>'; ?>
                                                            </label>
                                                            <div class="col-xl-8 col-xxl-7">
                                                                <div class="<?php echo $class; ?> d-flex flex-wrap justify-content-start align-items-center gap-1">
                                                                    <?php
                                                                    $model->displayField($field, MODULE, 0, PMS_DEFAULT_LANG);
                                                                    if ($field->getNotice(0, PMS_DEFAULT_LANG) != '') echo '<p class="text-danger w-100 mb-0" data-field-error>' . HtmlUtils::escape($field->getNotice(0, PMS_DEFAULT_LANG)) . '</p>'; ?>
                                                                </div>
                                                            </div>
                                                            <?php
                                                            if ($field->comment != '') { ?>
                                                                <div class="col-xl-8 offset-xl-4 ">
                                                                    <div class="pt-2 pb-2 text-info"><i class="fa-light fa-fw fa-info"></i> <?php echo  $field->comment; ?></div>
                                                                </div>
                                                            <?php
                                                            } ?>
                                                        </div>
                                            <?php
                                                    }
                                                }
                                            }
                                        }
                                        if (is_file($directory . '/partials/custom_form.php')) require $directory . '/partials/custom_form.php';

                                        if (RELEASE || VALIDATION || HOME) { ?>
                                            <legend><?php echo $adminContext->texts['RELEASE']; ?></legend>
                                            <?php
                                            if ($adminContext->publishAllowed) {
                                                if (RELEASE) { ?>
                                                    <div class="row mb-3 form-inline">
                                                        <label class="col-xl-4 col-form-label"><?php echo $adminContext->texts['PUBLISH_DATE']; ?></label>
                                                        <div class="col-xl-8">
                                                            <?php
                                                            if (is_numeric($model->publish_date)) {
                                                                $day = date('j', $model->publish_date);
                                                                $month = date('n', $model->publish_date);
                                                                $year = date('Y', $model->publish_date);
                                                                $hour = date('H', $model->publish_date);
                                                                $minute = date('i', $model->publish_date);
                                                            } else {
                                                                $day = '';
                                                                $month = '';
                                                                $year = '';
                                                                $hour = '';
                                                                $minute = '';
                                                            } ?>
                                                            <div class="input-datetime">
                                                                <select name="publish_date_year" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($y = date('Y') + 4; $y >= 2015; $y--) {
                                                                        $s = ($y == $year) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $y . '"' . $s . '>' . $y . '</option>' . "\n";
                                                                    } ?>
                                                                </select>&nbsp;/&nbsp;
                                                                <select name="publish_date_month" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($n = 1; $n <= 12; $n++) {
                                                                        $s = ($n == $month) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $n . '"' . $s . '>' . $n . '</option>' . "\n";
                                                                    } ?>
                                                                </select>&nbsp;/&nbsp;
                                                                <select name="publish_date_day" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($d = 1; $d <= 31; $d++) {
                                                                        $s = ($d == $day) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $d . '"' . $s . '>' . $d . '</option>' . "\n";
                                                                    } ?>
                                                                </select>
                                                                at&nbsp;
                                                                <select name="publish_date_hour" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($h = 0; $h <= 23; $h++) {
                                                                        $s = ($h == $hour) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $h . '"' . $s . '>' . $h . '</option>' . "\n";
                                                                    } ?>
                                                                </select>&nbsp;:&nbsp;
                                                                <select name="publish_date_minute" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($m = 0; $m <= 59; $m++) {
                                                                        $s = ($m == $minute) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $m . '"' . $s . '>' . $m . '</option>' . "\n";
                                                                    } ?>
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="row mb-3 form-inline">
                                                        <label class="col-xl-4 col-form-label"><?php echo $adminContext->texts['UNPUBLISH_DATE']; ?></label>
                                                        <div class="col-xl-8">
                                                            <?php
                                                            if (is_numeric($model->unpublish_date)) {
                                                                $day = date('j', $model->unpublish_date);
                                                                $month = date('n', $model->unpublish_date);
                                                                $year = date('Y', $model->unpublish_date);
                                                                $hour = date('H', $model->unpublish_date);
                                                                $minute = date('i', $model->unpublish_date);
                                                            } else {
                                                                $day = '';
                                                                $month = '';
                                                                $year = '';
                                                                $hour = '';
                                                                $minute = '';
                                                            } ?>
                                                            <div class="input-datetime">
                                                                <select name="unpublish_date_year" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($y = date('Y') + 4; $y >= 2015; $y--) {
                                                                        $s = ($y == $year) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $y . '"' . $s . '>' . $y . '</option>' . "\n";
                                                                    } ?>
                                                                </select>&nbsp;/&nbsp;
                                                                <select name="unpublish_date_month" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($n = 1; $n <= 12; $n++) {
                                                                        $s = ($n == $month) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $n . '"' . $s . '>' . $n . '</option>' . "\n";
                                                                    } ?>
                                                                </select>&nbsp;/&nbsp;
                                                                <select name="unpublish_date_day" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($d = 1; $d <= 31; $d++) {
                                                                        $s = ($d == $day) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $d . '"' . $s . '>' . $d . '</option>' . "\n";
                                                                    } ?>
                                                                </select>
                                                                at&nbsp;
                                                                <select name="unpublish_date_hour" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($h = 0; $h <= 23; $h++) {
                                                                        $s = ($h == $hour) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $h . '"' . $s . '>' . $h . '</option>' . "\n";
                                                                    } ?>
                                                                </select>&nbsp;:&nbsp;
                                                                <select name="unpublish_date_minute" class="form-select">
                                                                    <option value="">-</option>
                                                                    <?php
                                                                    for ($m = 0; $m <= 59; $m++) {
                                                                        $s = ($m == $minute) ? ' selected="selected"' : '';
                                                                        echo '<option value="' . $m . '"' . $s . '>' . $m . '</option>' . "\n";
                                                                    } ?>
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <?php
                                                }
                                                if ($show_langs) { ?>
                                                   <div class="row mb-3">
                                                        <label class="col-xl-4 col-form-label"><?php echo HtmlUtils::escape($adminContext->texts['SHOW_IN_LANGS'] ?? 'Show in'); ?></label>
                                                        <div class="col-xl-8 col-xxl-7">
                                                            <div class="form-inline d-flex justify-content-left align-items-center gap-1">
                                                                <select name="show_langs_tmp[]" multiple="multiple" id="show_langs_1_0_tmp" size="4" class="form-select">
                                                                    <?php
                                                                    foreach ($languages as $i => $lang) {
                                                                        if (!in_array($lang['id'], $model->show_langs)) {
                                                                            echo '<option value="' . $lang['id'] . '">' . $lang['title'] . '</option>';
                                                                        }
                                                                    }
                                                                    ?>
                                                                </select>
                                                                <div class="d-flex flex-column">
                                                                    <a href="#" class="btn btn-circle btn-secondary remove_option mb-2" rel="show_langs_1_0">
                                                                        <i class="fa fa-fw fa-arrow-left"></i>
                                                                    </a>
                                                                    <a href="#" class="btn btn-circle btn-secondary add_option" rel="show_langs_1_0">
                                                                        <i class="fa fa-fw fa-arrow-right"></i>
                                                                    </a>
                                                                </div>
                                                                <select name="show_langs[]" multiple="multiple" id="show_langs_1_0" size="4" class="form-select">
                                                                    <?php
                                                                    foreach ($languages as $i => $lang) {
                                                                        if (in_array($lang['id'], $model->show_langs)) {
                                                                            echo '<option value="' . $lang['id'] . '" selected="selected">' . $lang['title'] . '</option>';
                                                                        }
                                                                    }
                                                                    ?>
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <?php
                                                }
                                                if ($hide_langs) { ?>
                                                    <div class="row mb-3">
                                                        <label class="col-xl-4 col-form-label"><?php echo HtmlUtils::escape($adminContext->texts['HIDE_IN_LANGS'] ?? 'Hide in'); ?></label>
                                                        <div class="col-xl-8 col-xxl-7">
                                                            <div class="form-inline d-flex justify-content-left align-items-center gap-1">
                                                                <select name="hide_langs_tmp[]" multiple="multiple" id="hide_langs_1_0_tmp" size="4" class="form-select">
                                                                    <?php
                                                                    foreach ($languages as $i => $lang) {
                                                                        if (!in_array($lang['id'], $model->hide_langs)) {
                                                                            echo '<option value="' . $lang['id'] . '">' . $lang['title'] . '</option>';
                                                                        }
                                                                    }
                                                                    ?>
                                                                </select>
                                                                <div class="d-flex flex-column">
                                                                    <a href="#" class="btn btn-circle btn-secondary remove_option mb-2" rel="hide_langs_1_0">
                                                                        <i class="fa fa-fw fa-arrow-left"></i>
                                                                    </a>
                                                                    <a href="#" class="btn btn-circle btn-secondary add_option" rel="hide_langs_1_0">
                                                                        <i class="fa fa-fw fa-arrow-right"></i>
                                                                    </a>
                                                                </div>
                                                                <select name="hide_langs[]" multiple="multiple" id="hide_langs_1_0" size="4" class="form-select">
                                                                    <?php
                                                                    foreach ($languages as $i => $lang) {
                                                                        if (in_array($lang['id'], $model->hide_langs)) {
                                                                            echo '<option value="' . $lang['id'] . '" selected="selected">' . $lang['title'] . '</option>';
                                                                        }
                                                                    }
                                                                    ?>
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <?php
                                                }
                                                if (VALIDATION) { ?>
                                                    <div class="row mb-3">
                                                        <label class="col-xl-4 col-form-label"><?php echo $adminContext->texts['RELEASE']; ?></label>
                                                        <div class="col-xl-8">
                                                            <div class="form-check">
                                                                <label class="form-check-label"><input name="checked" type="radio" class="form-check-input" value="1" <?php if ($model->checked == 1) echo ' checked="checked"'; ?>><?php echo $adminContext->texts['PUBLISHED']; ?><br>
                                                            </div>
                                                            <div class="form-check">
                                                                <label class="form-check-label"><input name="checked" type="radio" class="form-check-input" value="2" <?php if ($model->checked == 2) echo ' checked="checked"'; ?>><?php echo $adminContext->texts['NOT_PUBLISHED']; ?><br>
                                                            </div>
                                                            <div class="form-check">
                                                                <label class="form-check-label"><input name="checked" type="radio" class="form-check-input" value="0" <?php if ($model->checked == 0) echo ' checked="checked"'; ?>><?php echo $adminContext->texts['AWAITING']; ?>
                                                            </div>
                                                            <div class="form-check">
                                                                <label class="form-check-label"><input name="checked" type="radio" class="form-check-input" value="3" <?php if ($model->checked == 3) echo ' checked="checked"'; ?>><?php echo $adminContext->texts['ARCHIVED']; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <?php
                                                }
                                                if (HOME) { ?>
                                                    <div class="row mb-3">
                                                        <label class="col-xl-4 col-form-label"><?php echo $adminContext->texts['HOMEPAGE']; ?></label>
                                                        <div class="col-xl-8">
                                                            <?php
                                                            if ('pm_' . MODULE === ModuleModel::HOME_PAGE_TABLE) {
                                                                // A single home page, chosen in the list of the pages.
                                                                if ($model->home == 1) { ?>
                                                                    <div class="col-form-label"><i class="fa-light fa-fw fa-home text-success" aria-hidden="true"></i> <?php echo HtmlUtils::escape($adminContext->texts['CURRENT_HOMEPAGE']); ?></div>
                                                                    <?php
                                                                } else { ?>
                                                                    <div class="form-text"><?php echo HtmlUtils::escape($adminContext->texts['HOMEPAGE_FROM_LIST']); ?></div>
                                                                    <?php
                                                                }
                                                            } else { ?>
                                                                <div class="form-check form-switch form-check-inline">
                                                                    <label class="form-check-label"><input name="home" type="checkbox" class="form-check-input" value="1" <?php if ($model->home == 1) echo ' checked="checked"'; ?>><br>
                                                                </div>
                                                                <?php
                                                            } ?>
                                                        </div>
                                                    </div>
                                                <?php
                                                }
                                            }
                                        }
                                        if ($is_users_field) {
                                            // The owners of the item are the list on the right, which is saved; the other accounts are on the left.
                                            $userLabel = static function (array $user) use ($adminContext): string {
                                                $name = trim((string) ($user['firstname'] ?? '') . ' ' . (string) ($user['lastname'] ?? ''));
                                                $label = $name !== '' ? $name . ' (' . $user['login'] . ')' : (string) $user['login'];
                                                return empty($user['admin_access']) ? $label . ' – ' . ($adminContext->texts['ITEM_OWNERS_NO_ACCESS'] ?? 'no access to the administration') : $label;
                                            }; ?>
                                            <div class="row mb-3">
                                                <label class="col-12 col-form-label text-start" for="users"><?php echo HtmlUtils::escape($adminContext->texts['ITEM_OWNERS'] ?? 'Owners'); ?></label>
                                                <div class="col-12">
                                                    <select name="users[]" multiple="multiple" id="users" size="3" class="form-select">
                                                        <?php
                                                        foreach ($usersIn as $user) { ?>
                                                            <option value="<?php echo (int) $user['id']; ?>" selected="selected"><?php echo HtmlUtils::escape($userLabel($user)); ?></option>
                                                        <?php
                                                        } ?>
                                                    </select>
                                                    <div class="d-flex flex-wrap gap-2 my-2">
                                                        <a href="#" class="btn btn-sm btn-outline-secondary add_option" rel="users"><i class="fa-light fa-fw fa-arrow-up"></i> <?php echo HtmlUtils::escape($adminContext->texts['ITEM_OWNERS_ADD'] ?? 'Add to the owners'); ?></a>
                                                        <a href="#" class="btn btn-sm btn-outline-secondary remove_option" rel="users"><i class="fa-light fa-fw fa-arrow-down"></i> <?php echo HtmlUtils::escape($adminContext->texts['ITEM_OWNERS_REMOVE'] ?? 'Remove from the owners'); ?></a>
                                                    </div>
                                                    <label class="small text-muted mb-1" for="users_tmp"><?php echo HtmlUtils::escape($adminContext->texts['ITEM_OWNERS_OTHERS'] ?? 'Other accounts'); ?></label>
                                                    <select name="users_tmp[]" multiple="multiple" id="users_tmp" size="4" class="form-select">
                                                        <?php
                                                        foreach ($usersNotIn as $user) { ?>
                                                            <option value="<?php echo (int) $user['id']; ?>"><?php echo HtmlUtils::escape($userLabel($user)); ?></option>
                                                        <?php
                                                        } ?>
                                                    </select>
                                                    <div class="form-text"><?php echo HtmlUtils::escape($adminContext->texts['ITEM_OWNERS_NOTICE'] ?? 'Accounts that manage this item, besides the administrators.'); ?></div>
                                                </div>
                                            </div>
                                        <?php
                                        } ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php
                    } ?>
                </form>
                <?php if ($editLocked) { ?>
                    <script>
                        document.querySelectorAll('#form > .row:not(.header)').forEach(function (section) {
                            section.inert = true;
                        });
                    </script>
                <?php } ?>
            <?php
            } else {
                echo '<p>' . $adminContext->texts['ACCESS_DENIED'] . '</p>';
            } ?>
        </main>
    </div>
</div>
