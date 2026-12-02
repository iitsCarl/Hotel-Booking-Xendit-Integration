<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ("Direct access not permitted"); ?>

<body class="d-flex flex-column">
<div id="overlay"><div class="loader"></div></div>
<main class="flex-fill">
<header class="navbar navbar-dark sticky-top bg-dark flex-md-nowrap p-0 shadow">
    <a class="navbar-brand col-md-3 col-lg-2 me-0 px-3" href="#"><?php echo HtmlUtils::escape(PMS_SITE_TITLE); ?></a>
    <button class="navbar-toggler position-absolute d-md-none collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarMenu" aria-controls="sidebarMenu" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
    </button>
    <div class="navbar-nav">
        <div class="nav-item text-nowrap text-end">
            <div class="hidden-xs" id="info-header">
                <a class="me-3" href="<?php echo DOCBASE; ?>" target="_blank" rel="noopener" title="<?php echo HtmlUtils::escape($adminContext->texts['PREVIEW']); ?>"><i class="fa-light fa-fw fa-eye"></i><span class="d-none d-sm-inline"> <?php echo HtmlUtils::escape($adminContext->texts['PREVIEW']); ?></span></a>
                <span class="d-none d-sm-inline-block"><?php echo HtmlUtils::escape($adminContext->texts['CONNECTED_AS']); ?> </span><a href="module=settings#profile"><i class="fa-light fa-fw fa-user"></i> <b><?php echo HtmlUtils::escape($_SESSION['user']['login']); ?></b> (<?php echo HtmlUtils::escape($_SESSION['user']['type']); ?>)</a>&nbsp;
                <form class="d-inline" method="post" action="module=login&amp;action=logout">
                    <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                    <button class="btn btn-link nav-link d-inline p-0" type="submit"><i class="fa-light fa-fw fa-power-off"></i> <?php echo HtmlUtils::escape($adminContext->texts['LOG_OUT']); ?></button>
                </form>
            </div>
        </div>
    </div>
</header>
<!-- Sidebar -->
<nav id="sidebarMenu" class="col-md-3 col-lg-2 d-md-block sidebar collapse">
    <div class="position-sticky admin-scroll">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php if($view == 'dashboard') echo "active"; ?>" aria-current="page" href="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/">
                    <i class="fa-light fa-fw fa-gauge"></i> <?php echo $adminContext->texts['DASHBOARD']; ?>
                </a>
            </li>
            <?php
            // One section for the core modules, then one per extension.
            foreach ($adminContext->menu as $menuSection) {
                $menuSectionId = $menuSection['id'] === 'core' ? 'collapseModules' : 'menu-' . $menuSection['id'];
                $menuSectionActive = $adminContext->currModule !== null && in_array($adminContext->currModule, $menuSection['items'], true); ?>
                <li class="nav-item">
                    <a class="nav-link" href="#" data-bs-toggle="collapse" data-bs-target="#<?php echo HtmlUtils::escape($menuSectionId); ?>" aria-expanded="true" aria-controls="<?php echo HtmlUtils::escape($menuSectionId); ?>">
                        <i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames($menuSection['icon']); ?>"></i> <?php echo HtmlUtils::escape($menuSection['title']); ?>
                        <i class="fa-light fa-fw fa-chevron-up float-end"></i>
                    </a>
                    <div id="<?php echo HtmlUtils::escape($menuSectionId); ?>" class="collapse show menu-section" data-menu-section="<?php echo HtmlUtils::escape($menuSection['id']); ?>"<?php echo $menuSectionActive ? ' data-menu-active' : ''; ?>>
                        <ul class="btn-toggle-nav list-unstyled fw-normal">
                            <?php
                            foreach ($menuSection['items'] as $menuItem) {
                                if (is_array($menuItem)) {
                                    echo '<li class="menu-heading">' . HtmlUtils::escape($menuItem['heading']) . '</li>';
                                    continue;
                                }
                                echo '<li><a class="nav-link ' . HtmlUtils::classNames($menuItem->classname)
                                    . '" href="module=' . rawurlencode($menuItem->name)
                                    . '&amp;view=list"><i class="fa-light fa-fw fa-' . HtmlUtils::classNames($menuItem->icon)
                                    . '"></i> ' . HtmlUtils::escape($menuItem->title) . '</a></li>';
                            } ?>
                        </ul>
                    </div>
                </li>
                <?php
            } ?>
            <?php
            $trashVisible = false;
            foreach ($adminContext->modules as $trashModule) {
                if (
                    !in_array($trashModule->name, ['media', 'lang'], true)
                    && $adminContext->can($trashModule->name, 'delete')
                ) {
                    $trashVisible = true;
                    break;
                }
            }
            if ($trashVisible) { ?>
                <li class="nav-item">
                    <a class="nav-link <?php if($view == 'trash') echo "active"; ?>" href="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/module=trash">
                        <i class="fa-light fa-fw fa-trash-alt"></i> <?php echo HtmlUtils::escape($adminContext->texts['TRASH'] ?? 'Trash'); ?>
                    </a>
                </li>
                <?php
            } ?>
            <?php
            if($_SESSION['user']['type'] == "administrator"){ ?>
                <li class="nav-item">
                    <a class="nav-link <?php if($view == 'extensions') echo "active"; ?>" href="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/module=extensions">
                        <i class="fa-light fa-fw fa-puzzle-piece"></i> <?php echo HtmlUtils::escape($adminContext->texts['EXTENSIONS'] ?? 'Extensions'); ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php if($view == 'settings') echo "active"; ?>" href="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/module=settings">
                        <i class="fa-light fa-fw fa-cog"></i> <?php echo $adminContext->texts['SETTINGS']; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php if($view == 'diagnostic') echo "active"; ?>" href="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/module=diagnostic">
                        <i class="fa-light fa-fw fa-stethoscope"></i> <?php echo HtmlUtils::escape($adminContext->texts['DIAGNOSTIC'] ?? 'Diagnostic'); ?>
                    </a>
                </li>
                <?php
            } ?>
        </ul>
    </div>
</nav>
<script>
    // Menu sections stay as the user left them; the one of the current page is open.
    (function () {
        var storageKey = 'pms-admin-menu-closed';
        var closed = [];
        try {
            closed = JSON.parse(window.localStorage.getItem(storageKey) || '[]');
        } catch (error) {
            closed = [];
        }
        if (!Array.isArray(closed)) {
            closed = [];
        }
        var save = function () {
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(closed));
            } catch (error) {
                // The state is not kept.
            }
        };
        var setOpen = function (section, open) {
            var toggle = document.querySelector('[data-bs-target="#' + section.id + '"]');
            var chevron = toggle ? toggle.querySelector('.fa-chevron-up, .fa-chevron-down') : null;
            if (toggle) {
                toggle.classList.toggle('collapsed', !open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            if (chevron) {
                chevron.classList.toggle('fa-chevron-up', open);
                chevron.classList.toggle('fa-chevron-down', !open);
            }
        };

        document.querySelectorAll('[data-menu-section]').forEach(function (section) {
            var id = section.getAttribute('data-menu-section');
            if (closed.indexOf(id) !== -1 && !section.hasAttribute('data-menu-active')) {
                section.classList.remove('show');
                setOpen(section, false);
            }
            section.addEventListener('shown.bs.collapse', function () {
                setOpen(section, true);
                closed = closed.filter(function (entry) {
                    return entry !== id;
                });
                save();
            });
            section.addEventListener('hidden.bs.collapse', function () {
                setOpen(section, false);
                if (closed.indexOf(id) === -1) {
                    closed.push(id);
                }
                save();
            });
        });
    })();
</script>
<?php require __DIR__ . '/pending_updates.php'; ?>
