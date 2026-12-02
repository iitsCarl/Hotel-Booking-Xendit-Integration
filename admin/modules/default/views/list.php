<?php

use DevCarl\Admin\Models\ModuleModel;
use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\HtmlUtils;

// The list of the pages chooses the home page of the site, a single one.
$homePageList = 'pm_' . MODULE === ModuleModel::HOME_PAGE_TABLE;

$renderActionButton = static function ($action, $id, $title, $iconClasses, $confirm = '') {
    $formAction = 'module=' . rawurlencode(MODULE) . '&view=list&id=' . (int) $id;
    $classes = 'btn-reset module-listing-action' . ($confirm !== '' ? ' js-confirm' : '');
    echo '<button type="submit" class="' . HtmlUtils::escape($classes) . '"'
        . ' name="action" value="' . HtmlUtils::escape($action) . '"'
        . ' formaction="' . HtmlUtils::escape($formAction) . '"'
        . ' title="' . HtmlUtils::escape($title) . '"'
        . ' aria-label="' . HtmlUtils::escape($title) . '"'
        . ($confirm !== '' ? ' data-confirm="' . HtmlUtils::escape($confirm) . '"' : '')
        . '><i class="' . HtmlUtils::escape(HtmlUtils::classNames($iconClasses)) . '" aria-hidden="true"></i></button>';
};

$renderActionState = static function ($title, $iconClasses) {
    echo '<span class="module-listing-action is-current"'
        . ' title="' . HtmlUtils::escape($title) . '"'
        . ' role="img" aria-label="' . HtmlUtils::escape($title) . '">'
        . '<i class="' . HtmlUtils::escape(HtmlUtils::classNames($iconClasses)) . '" aria-hidden="true"></i>'
        . '</span>';
};

$renderPaginationControls = static function () use (
    $adminContext,
    $limit,
    $num_pages,
    $offset,
    $total
) {
    $moduleName = rawurlencode(MODULE);
    $displayText = (string) ($adminContext->texts['DISPLAY'] ?? 'Display');
    $pageText = (string) ($adminContext->texts['PAGE'] ?? 'Page');
    $totalText = (string) ($adminContext->texts['TOTAL'] ?? 'Total');
    ?>
    <div class="module-listing-pagination">
        <span class="module-listing-total">
            <span><?php echo HtmlUtils::escape($totalText); ?></span>
            <strong><?php echo max(0, (int) $total); ?></strong>
        </span>
        <div class="input-group input-group-sm">
            <span class="input-group-text">
                <i class="fa-light fa-fw fa-th-list" aria-hidden="true"></i>
                <span class="d-none d-sm-inline-block"><?php echo HtmlUtils::escape($displayText); ?></span>
            </span>
            <select
                class="select-url form-select form-select-sm"
                aria-label="<?php echo HtmlUtils::escape($displayText); ?>"
            >
                <?php foreach ([50, 100, 200] as $limitOption): ?>
                    <?php
                    $url = 'module=' . $moduleName . '&view=list&limit=' . $limitOption;
                    ?>
                    <option
                        value="<?php echo HtmlUtils::escape($url); ?>"
                        <?php echo ((int) $limit === $limitOption) ? 'selected' : ''; ?>
                    ><?php echo $limitOption; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ((int) $total > (int) $limit): ?>
            <div class="input-group input-group-sm">
                <span class="input-group-text"><?php echo HtmlUtils::escape($pageText); ?></span>
                <select
                    class="select-url form-select form-select-sm"
                    aria-label="<?php echo HtmlUtils::escape($pageText); ?>"
                >
                    <?php for ($page = 1; $page <= (int) $num_pages; $page++): ?>
                        <?php
                        $pageOffset = ($page - 1) * (int) $limit;
                        $url = 'module=' . $moduleName . '&view=list&offset=' . $pageOffset;
                        ?>
                        <option
                            value="<?php echo HtmlUtils::escape($url); ?>"
                            <?php echo ($pageOffset === (int) $offset) ? 'selected' : ''; ?>
                        ><?php echo $page; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
        <?php endif; ?>
    </div>
    <?php
};

$primaryListColumnKey = array_key_first($cols);
// The image column only when a row of the page has an image: it stayed empty otherwise.
$hasAnyImage = false;
if (NB_FILES > 0 && !empty($items)) {
    foreach ($items as $item) {
        if (!empty($item['images']['preview'])) {
            $hasAnyImage = true;
            break;
        }
    }
}
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <form id="form" action="module=<?php echo MODULE; ?>&view=list" method="post" class="ajax-form">
                <?php
                ob_start();
                if ($adminContext->addAllowed) { ?>
                    <a href="module=<?php echo rawurlencode(MODULE); ?>&view=form&id=0" class="btn btn-primary">
                        <i class="fa-light fa-fw fa-plus-circle"></i><span class="d-none d-sm-inline-block"> <?php echo HtmlUtils::escape($adminContext->texts['NEW']); ?></span>
                    </a>
                    <?php
                }
                $contentHeaderActions = (string) DevCarl\Common\Core\Extensions\Hooks::filter(
                    'admin.list_actions',
                    (string) ob_get_clean(),
                    MODULE,
                    $adminContext
                );
                $contentHeaderTitle = TITLE_ELEMENT;
                $contentHeaderIcon = ICON;
                require dirname(__DIR__, 3) . '/views/partials/content_header.php';
                ?>
                
                <div class="alert-container">
                    <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                    <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
                </div>

                <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>"/>
                <div class="card module-listing-card">
                    <div class="card-header module-listing-toolbar">
                        <div class="module-listing-filters">
                            <label class="visually-hidden" for="module-listing-search">
                                <?php echo HtmlUtils::escape($adminContext->texts['SEARCH']); ?>
                            </label>
                            <input
                                type="text"
                                id="module-listing-search"
                                name="q_search"
                                value="<?php echo HtmlUtils::escape(is_scalar($q_search ?? null) ? $q_search : ''); ?>"
                                class="form-control form-control-sm module-listing-search-input"
                                placeholder="<?php echo HtmlUtils::escape($adminContext->texts['SEARCH']); ?>..."
                            >
                            <?php echo $filtersHtml; ?>
                            <button
                                class="btn btn-secondary btn-sm module-listing-search-button"
                                type="submit"
                                id="search"
                                name="search"
                                title="<?php echo HtmlUtils::escape($adminContext->texts['SEARCH']); ?>"
                                aria-label="<?php echo HtmlUtils::escape($adminContext->texts['SEARCH']); ?>"
                            >
                                <i class="fa-light fa-fw fa-search" aria-hidden="true"></i>
                                <span class="d-none d-lg-inline">
                                    <?php echo HtmlUtils::escape($adminContext->texts['SEARCH']); ?>
                                </span>
                            </button>
                        </div>
                        <?php $renderPaginationControls(); ?>
                    </div>
                    <div class="card-body p-0">
                        <div class="module-listing-scroll-top admin-scroll" aria-hidden="true" tabindex="-1"><div></div></div>
                        <div class="table-responsive admin-scroll">
                            <table class="table table-hover table-striped align-middle mb-0 module-listing-table" id="listing_base">
                                <caption class="visually-hidden">
                                    <?php echo HtmlUtils::escape(TITLE_ELEMENT); ?>
                                </caption>
                                <thead>
                                    <tr class="nodrop nodrag">
                                        <th
                                            scope="col"
                                            class="module-listing-rank-column<?php echo RANKING ? ' has-ranking' : ''; ?>"
                                            <?php if (RANKING): ?>
                                                aria-sort="<?php echo ($order === 'rank') ? ($sort === 'asc' ? 'ascending' : 'descending') : 'none'; ?>"
                                            <?php endif; ?>
                                        >
                                            <div class="d-flex align-items-center justify-content-start gap-2">
                                                <input
                                                    type="checkbox"
                                                    class="form-check-input selectall module-listing-select-all"
                                                    aria-label="<?php echo HtmlUtils::escape($adminContext->texts['SELECT_ALL']); ?>"
                                                    <?php echo ((int) $total === 0) ? 'disabled' : ''; ?>
                                                >
                                                <?php if (RANKING): ?>
                                                    <a
                                                        class="module-listing-sort<?php echo ($order === 'rank') ? ' is-active' : ''; ?>"
                                                        href="module=<?php echo rawurlencode(MODULE); ?>&amp;view=list&amp;order=rank&amp;sort=<?php echo ($order === 'rank') ? $rsort : 'asc'; ?>"
                                                    >
                                                        <span aria-hidden="true">#</span>
                                                        <span class="visually-hidden"><?php echo HtmlUtils::escape($adminContext->texts['RANKING'] ?? 'Ranking'); ?></span>
                                                        <i class="fa-light fa-fw fa-sort<?php if ($order === 'rank') echo '-' . $sort_class; ?>" aria-hidden="true"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </th>
                                        <th
                                            scope="col"
                                            class="module-listing-id-column"
                                            aria-sort="<?php echo ($order === 'id') ? ($sort === 'asc' ? 'ascending' : 'descending') : 'none'; ?>"
                                        >
                                            <a
                                                class="module-listing-sort<?php echo ($order === 'id') ? ' is-active' : ''; ?>"
                                                href="module=<?php echo rawurlencode(MODULE); ?>&amp;view=list&amp;order=id&amp;sort=<?php echo ($order === 'id') ? $rsort : 'asc'; ?>"
                                            >
                                                ID
                                                <i class="fa-light fa-fw fa-sort<?php if ($order === 'id') echo '-' . $sort_class; ?>" aria-hidden="true"></i>
                                            </a>
                                        </th>

                                        <?php
                                        if (NB_FILES > 0 && $hasAnyImage) { ?>
                                            <th scope="col" class="module-listing-image-column">
                                                <?php echo HtmlUtils::escape($adminContext->texts['IMAGE']); ?>
                                            </th>
                                            <?php
                                        }

                                        foreach ($cols as $columnIndex => $col) { ?>
                                            <th
                                                scope="col"
                                                class="module-listing-data-column<?php echo $columnIndex === $primaryListColumnKey ? ' is-primary' : ''; ?>"
                                                aria-sort="<?php echo ($order === $col->name) ? ($sort === 'asc' ? 'ascending' : 'descending') : 'none'; ?>"
                                            >
                                                <a
                                                    class="module-listing-sort<?php echo ($order === $col->name) ? ' is-active' : ''; ?>"
                                                    href="module=<?php echo rawurlencode(MODULE); ?>&amp;view=list&amp;order=<?php echo rawurlencode($col->name); ?>&amp;sort=<?php echo ($order === $col->name) ? $rsort : 'asc'; ?>"
                                                >
                                                    <?php echo HtmlUtils::escape($col->label); ?>
                                                    <i class="fa-light fa-fw fa-sort<?php if ($order === $col->name) echo '-' . $sort_class; ?>" aria-hidden="true"></i>
                                                </a>
                                            </th>
                                            <?php
                                        }
                                        if (DATES) { ?>
                                            <th scope="col" class="module-listing-date-column"><?php echo HtmlUtils::escape($adminContext->texts['ADDED_ON']); ?></th>
                                            <th scope="col" class="module-listing-date-column"><?php echo HtmlUtils::escape($adminContext->texts['UPDATED_ON']); ?></th>
                                         <?php
                                        }
                                        if (MAIN) { ?>
                                            <th scope="col" class="module-listing-state-column"><?php echo HtmlUtils::escape($adminContext->texts['MAIN']); ?></th>
                                            <?php
                                        }
                                        if (HOME) { ?>
                                            <th scope="col" class="module-listing-state-column"><?php echo HtmlUtils::escape($adminContext->texts['HOME']); ?></th>
                                            <?php
                                        }
                                        if (VALIDATION) { ?>
                                            <th scope="col" class="module-listing-status-column"><?php echo HtmlUtils::escape($adminContext->texts['STATUS']); ?></th>
                                            <?php
                                        } ?>
                                        <th scope="col" class="module-listing-actions-column">
                                            <?php echo HtmlUtils::escape($adminContext->texts['ACTIONS']); ?>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if (!empty($items)) { ?>
                                        <?php
                                        foreach ($items as $i => $item) { ?>
                                            <?php
                                            $itemId = (int) $item['id'];
                                            $primaryColumn = $primaryListColumnKey !== null
                                                && isset($item['cols'][$primaryListColumnKey])
                                                ? $item['cols'][$primaryListColumnKey]
                                                : null;
                                            $primaryValue = $primaryColumn
                                                ? (string) $primaryColumn->getValue($i)
                                                : '#' . $itemId;
                                            $rowLabel = trim(html_entity_decode(
                                                strip_tags($primaryValue),
                                                ENT_QUOTES | ENT_HTML5,
                                                'UTF-8'
                                            ));
                                            if ($rowLabel === '') {
                                                $rowLabel = '#' . $itemId;
                                            }
                                            $editUrl = 'module=' . rawurlencode(MODULE) . '&view=form&id=' . $itemId;
                                            ?>
                                            <tr
                                                id="item_<?php echo $itemId; ?>"
                                                class="module-listing-row"
                                                aria-selected="false"
                                            >
                                                <td class="module-listing-rank-cell<?php echo RANKING ? ' has-ranking' : ''; ?>">
                                                    <input
                                                        type="checkbox"
                                                        class="form-check-input checkitem module-listing-check"
                                                        name="multiple_item[]"
                                                        value="<?php echo $itemId; ?>"
                                                        aria-label="<?php echo HtmlUtils::escape($rowLabel); ?>"
                                                    >
                                                    <?php if (RANKING) echo (int) $item['rank']; ?>
                                                </td>
                                                <td class="text-center module-listing-id-cell"><?php echo $itemId; ?></td>
                                                <?php
                                                if (NB_FILES > 0 && $hasAnyImage) { ?>
                                                    <td class="text-center wrap-img">
                                                        <?php
                                                        if (!empty($item['images']['preview'])) { ?>
                                                            <a
                                                                href="<?php echo HtmlUtils::url($item['images']['zoom']); ?>"
                                                                class="image-link"
                                                                rel="<?php echo HtmlUtils::url($item['images']['zoom']); ?>"
                                                                aria-label="<?php echo HtmlUtils::escape($rowLabel); ?>"
                                                            >
                                                                <img
                                                                    src="<?php echo HtmlUtils::url($item['images']['preview']); ?>"
                                                                    alt="<?php echo HtmlUtils::escape($rowLabel); ?>"
                                                                >
                                                            </a>
                                                            <?php
                                                        } ?>
                                                    </td>
                                                    <?php
                                                }
                                                foreach ($item['cols'] as $columnIndex => $col) { ?>
                                                    <?php
                                                    $isPrimary = $columnIndex === $primaryListColumnKey;
                                                    $columnValue = (string) $col->getValue($i);
                                                    ?>
                                                    <td class="<?php echo $isPrimary ? 'module-listing-primary-cell' : ''; ?>">
                                                        <?php if ($isPrimary && $adminContext->editAllowed && empty($col->link)): ?>
                                                            <a
                                                                class="module-listing-primary-link"
                                                                href="<?php echo HtmlUtils::escape($editUrl); ?>"
                                                            ><?php echo $columnValue; ?></a>
                                                        <?php else: ?>
                                                            <?php echo $columnValue; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <?php
                                                }
                                                if (DATES) { ?>
                                                    <td class="text-center module-listing-date-cell"><?php echo HtmlUtils::escape(DateUtils::strftime(PMS_DATE_FORMAT.' '.PMS_TIME_FORMAT, $item['add_date'], true)); ?></td>
                                                    <td class="text-center module-listing-date-cell"><?php echo HtmlUtils::escape(DateUtils::strftime(PMS_DATE_FORMAT.' '.PMS_TIME_FORMAT, $item['edit_date'], true)); ?></td>
                                                    <?php
                                                }
                                                if (MAIN) { ?>
                                                    <td class="text-center">
                                                        <?php
                                                        if ($item['main'] == 1) { ?>
                                                            <?php $renderActionState($adminContext->texts['MAIN'], 'fa-solid fa-fw fa-star text-primary'); ?>
                                                            <?php
                                                        } else {
                                                            if ($adminContext->publishAllowed) { ?>
                                                                <?php $renderActionButton('define_main', $item['id'], $adminContext->texts['DEFINE_MAIN'], 'fa-light fa-star text-muted'); ?>
                                                                <?php
                                                            }
                                                        } ?>
                                                    </td>
                                                    <?php
                                                }
                                                if (HOME) { ?>
                                                    <td class="text-center">
                                                        <?php
                                                        if ($homePageList) {
                                                            // The home page of the site: clicking it again keeps it the only one.
                                                            if ($item['home'] == 1) {
                                                                $renderActionButton('display_home', $item['id'], $adminContext->texts['CURRENT_HOMEPAGE'], 'fa-light fa-fw fa-home text-success');
                                                            } else {
                                                                $renderActionButton('display_home', $item['id'], $adminContext->texts['SET_AS_HOMEPAGE'], 'fa-light fa-fw fa-home text-muted', $adminContext->texts['SET_AS_HOMEPAGE_CONFIRM']);
                                                            }
                                                        } elseif ($item['home'] == 1) { ?>
                                                            <?php $renderActionButton('remove_home', $item['id'], $adminContext->texts['REMOVE_HOMEPAGE'], 'fa-light fa-fw fa-home text-success'); ?>
                                                            <?php
                                                        } else { ?>
                                                            <?php $renderActionButton('display_home', $item['id'], $adminContext->texts['SHOW_HOMEPAGE'], 'fa-light fa-fw fa-eye-slash text-danger'); ?>
                                                            <?php
                                                        } ?>
                                                    </td>
                                                    <?php
                                                }
                                                if (VALIDATION) { ?>
                                                    <td class="text-center module-listing-status-cell">
                                                        <?php
                                                        if ($item['checked'] == 0) {
                                                            echo '<span class="badge bg-warning">'
                                                                . HtmlUtils::escape($adminContext->texts['AWAITING'])
                                                                . '</span>';
                                                        } elseif ($item['checked'] == 1) {
                                                            echo '<span class="badge bg-success">'
                                                                . HtmlUtils::escape($adminContext->texts['PUBLISHED'])
                                                                . '</span>';
                                                        } elseif ($item['checked'] == 2) {
                                                            echo '<span class="badge bg-danger">'
                                                                . HtmlUtils::escape($adminContext->texts['NOT_PUBLISHED'])
                                                                . '</span>';
                                                        } elseif ($item['checked'] == 3) {
                                                            echo '<span class="badge bg-secondary">'
                                                                . HtmlUtils::escape($adminContext->texts['ARCHIVED'])
                                                                . '</span>';
                                                        }
                                                        ?>
                                                    </td>
                                                    <?php
                                                } ?>
                                                <td class="text-center module-listing-actions-cell">
                                                    <div class="module-listing-actions">
                                                    <?php
                                                    if ($adminContext->editAllowed) { ?>
                                                        <a
                                                            class="module-listing-action"
                                                            href="<?php echo HtmlUtils::escape($editUrl); ?>"
                                                            title="<?php echo HtmlUtils::escape($adminContext->texts['EDIT']); ?>"
                                                            aria-label="<?php echo HtmlUtils::escape($adminContext->texts['EDIT'] . ' ' . $rowLabel); ?>"
                                                        >
                                                            <i class="fa-light fa-fw fa-edit" aria-hidden="true"></i>
                                                        </a>
                                                        <?php
                                                    }
                                                    if ($adminContext->deleteAllowed && ($trashEnabled || $permanentDeleteEnabled)) { ?>
                                                        <?php $renderActionButton(
                                                            'delete',
                                                            $item['id'],
                                                            $trashEnabled
                                                                ? ($adminContext->texts['TRASH_MOVE'] ?? $adminContext->texts['DELETE'])
                                                                : ($adminContext->texts['TRASH_PURGE'] ?? $adminContext->texts['DELETE']),
                                                            'fa-light fa-fw fa-trash-alt text-danger',
                                                            $trashEnabled
                                                                ? ($adminContext->texts['TRASH_MOVE_CONFIRM'] ?? $adminContext->texts['DELETE_CONFIRM2'])
                                                                : ($adminContext->texts['LANG_DELETE_CONFIRM'] ?? $adminContext->texts['DELETE_CONFIRM2'])
                                                        ); ?>
                                                        <?php
                                                    }
                                                    if (VALIDATION && $adminContext->publishAllowed) {
                                                        if($item['checked'] == 0){ ?>
                                                            <?php
                                                            $renderActionButton('check', $item['id'], $adminContext->texts['PUBLISH'], 'fa-light fa-fw fa-check text-success');
                                                            $renderActionButton('uncheck', $item['id'], $adminContext->texts['UNPUBLISH'], 'fa-light fa-fw fa-ban text-danger');
                                                            $renderActionButton('archive', $item['id'], $adminContext->texts['ARCHIVE'], 'fa-light fa-fw fa-archive text-warning');
                                                            ?>
                                                            <?php
                                                        }elseif($item['checked'] == 1){ ?>
                                                            <?php $renderActionState($adminContext->texts['PUBLISHED'], 'fa-light fa-fw fa-check text-muted'); ?>
                                                            <?php
                                                            $renderActionButton('uncheck', $item['id'], $adminContext->texts['UNPUBLISH'], 'fa-light fa-fw fa-ban text-danger');
                                                            $renderActionButton('archive', $item['id'], $adminContext->texts['ARCHIVE'], 'fa-light fa-fw fa-archive text-warning');
                                                            ?>
                                                            <?php
                                                        }elseif($item['checked'] == 2){ ?>
                                                            <?php $renderActionButton('check', $item['id'], $adminContext->texts['PUBLISH'], 'fa-light fa-fw fa-check text-success'); ?>
                                                            <?php $renderActionState($adminContext->texts['NOT_PUBLISHED'], 'fa-light fa-fw fa-ban text-muted'); ?>
                                                            <?php $renderActionButton('archive', $item['id'], $adminContext->texts['ARCHIVE'], 'fa-light fa-fw fa-archive text-warning'); ?>
                                                            <?php
                                                        }elseif($item['checked'] == 3){ ?>
                                                            <?php
                                                            $renderActionButton('check', $item['id'], $adminContext->texts['PUBLISH'], 'fa-light fa-fw fa-check text-success');
                                                            $renderActionButton('uncheck', $item['id'], $adminContext->texts['UNPUBLISH'], 'fa-light fa-fw fa-ban text-danger');
                                                            ?>
                                                            <?php $renderActionState($adminContext->texts['ARCHIVED'], 'fa-light fa-fw fa-archive text-muted'); ?>
                                                            <?php
                                                        } ?>
                                                        <?php
                                                    } ?>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php
                                        }
                                    } ?>
                                </tbody>
                            </table>
                        </div>
                        <?php
                        if($total == 0){ ?>
                            <div class="module-listing-empty text-center text-muted py-5">
                                <i class="fa-light fa-fw fa-inbox fa-2x mb-3" aria-hidden="true"></i>
                                <p class="mb-0"><?php echo HtmlUtils::escape($adminContext->texts['NO_ELEMENT']); ?></p>
                            </div>
                            <?php
                        } ?>
                    </div>
                    <div class="card-footer module-listing-footer">
                        <?php if ($total > 0): ?>
                            <div class="module-listing-bulk">
                                <label class="form-check d-inline-flex align-items-center gap-2 mb-0 module-listing-bulk-select">
                                    <input
                                        type="checkbox"
                                        class="form-check-input selectall module-listing-select-all"
                                    >
                                    <span class="form-check-label">
                                        <?php echo HtmlUtils::escape($adminContext->texts['SELECT_ALL']); ?>
                                    </span>
                                    <span class="module-listing-selection-count" aria-hidden="true">0</span>
                                </label>
                                <select
                                    name="multiple_actions"
                                    class="form-select form-select-sm"
                                    aria-label="<?php echo HtmlUtils::escape($adminContext->texts['ACTIONS']); ?>"
                                    disabled
                                >
                                    <option value="">- <?php echo HtmlUtils::escape($adminContext->texts['ACTIONS']); ?> -</option>
                                    <?php
                                    if($adminContext->publishAllowed){
                                        if(VALIDATION){ ?>
                                            <option value="check_multi"><?php echo HtmlUtils::escape($adminContext->texts['PUBLISH']); ?></option>
                                            <option value="uncheck_multi"><?php echo HtmlUtils::escape($adminContext->texts['UNPUBLISH']); ?></option>
                                            <?php
                                        }
                                        if(HOME && !$homePageList){ ?>
                                            <option value="display_home_multi"><?php echo HtmlUtils::escape($adminContext->texts['SHOW_HOMEPAGE']); ?></option>
                                            <option value="remove_home_multi"><?php echo HtmlUtils::escape($adminContext->texts['REMOVE_HOMEPAGE']); ?></option>
                                            <?php
                                        }
                                    }
                                    if(($trashEnabled || $permanentDeleteEnabled) && (in_array('delete', $permissions) || in_array('all', $permissions))){ ?>
                                        <option value="delete_multi"><?php
                                            echo HtmlUtils::escape(
                                                $trashEnabled
                                                    ? ($adminContext->texts['TRASH_MOVE'] ?? $adminContext->texts['DELETE'])
                                                    : ($adminContext->texts['TRASH_PURGE'] ?? $adminContext->texts['DELETE'])
                                            );
                                        ?></option>
                                        <?php
                                    } ?>
                                </select>
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm js-module-listing-apply"
                                    disabled
                                >
                                    <i class="fa-light fa-fw fa-check" aria-hidden="true"></i>
                                    <?php echo HtmlUtils::escape($adminContext->texts['TRASH_APPLY'] ?? 'Apply'); ?>
                                </button>
                            </div>
                        <?php endif; ?>
                        <?php $renderPaginationControls(); ?>
                    </div>
                </div>

                <?php
                if (MULTILINGUAL && !empty($languages)) { ?>
                    <section class="card mt-4 module-listing-translation" aria-labelledby="module-listing-translation-title">
                        <div class="card-header module-listing-translation-header">
                            <span class="module-listing-translation-icon" aria-hidden="true">
                                <i class="fa-light fa-fw fa-language"></i>
                            </span>
                            <h2 id="module-listing-translation-title" class="h6 mb-0">
                                <?php echo HtmlUtils::escape($adminContext->texts['COMPLETE_LANGUAGE']); ?>
                            </h2>
                        </div>
                        <div class="card-body" id="translation">
                            <div class="module-listing-language-options">
                                <?php foreach ($languages as $lang): ?>
                                    <label class="form-check module-listing-language-option">
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            name="languages[]"
                                            value="<?php echo (int) $lang['id']; ?>"
                                        >
                                        <img src="<?php echo HtmlUtils::url($lang['image']); ?>" alt="" class="flag">
                                        <span class="form-check-label"><?php echo HtmlUtils::escape($lang['title']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <button
                                type="submit"
                                name="complete_lang"
                                class="btn btn-secondary mt-3"
                                data-bs-toggle="tooltip"
                                data-bs-placement="right"
                                title="<?php echo HtmlUtils::escape($adminContext->texts['COMPLETE_LANG_NOTICE']); ?>"
                            >
                                <i class="fa-light fa-fw fa-wand-magic-sparkles" aria-hidden="true"></i>
                                <?php echo HtmlUtils::escape($adminContext->texts['APPLY_LANGUAGE']); ?>
                            </button>
                        </div>
                    </section>
                    <?php
                } ?>

            </form>
        </main>
    </div>
</div>
