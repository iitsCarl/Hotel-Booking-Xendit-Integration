<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Services\BrandingService;

debug_backtrace() || die ('Direct access not permitted');
$branding = BrandingService::current();
$siteLogoUrl = $branding->getAssetUrl('logo');
$footerLogoUrl = $branding->getAssetUrl('footer_logo');
$homePage = $siteContext->getHome();
// The search page, by its model: its address changes with its language.
$searchPath = PMS_SEARCH_ENABLED ? $siteContext->pagePath('search') : '';
$contactPage = $siteContext->getPage('contact');
$phoneHref = preg_replace('/[^0-9+]/', '', (string) PMS_PHONE);
$mobileHref = preg_replace('/[^0-9+]/', '', (string) PMS_MOBILE);
?>

<?php // with-side-socials: the page keeps clear of the column of social links (style.css). ?>
<body id="page-<?php echo (int) $myPage->id; ?>" class="body-wrapper<?php if (!empty($siteContext->socials)) echo ' with-side-socials'; ?>"<?php if(PMS_RTL_DIR) echo " dir=\"rtl\""; ?>>

<?php
if($searchPath !== '') { ?>

    <div class="search__popup">
        <div class="container">
            <div class="row">
                <div class="col-xxl-12">
                    <div class="search__wrapper">
                        <div class="search__top d-flex justify-content-between align-items-center">
                            <div class="search__logo">
                                <a href="<?php echo HtmlUtils::url($homePage->path ?? DOCBASE); ?>" title="<?php echo HtmlUtils::escape(PMS_SITE_TITLE); ?>">
                                    <img src="<?php echo HtmlUtils::url($footerLogoUrl); ?>" alt="<?php echo HtmlUtils::escape(PMS_SITE_TITLE); ?>">
                                </a>
                            </div>
                            <div class="search__close">
                                <button type="button" class="search__close-btn search-close-btn" aria-label="Close search">
                                    <i class="fal fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <div class="search__form">
                            <form method="get" action="<?php echo HtmlUtils::url($searchPath); ?>" class="form-inline" role="search">
                                <div class="search__input">
                                    <input class="search-input-field" type="text" name="q" maxlength="100" required enterkeyhint="search" placeholder="<?php echo HtmlUtils::escape($siteContext->texts['SEARCH'] ?? ''); ?>" aria-label="<?php echo HtmlUtils::escape($siteContext->texts['SEARCH'] ?? ''); ?>">
                                    <span class="search-focus-border"></span>
                                    <button type="submit" aria-label="<?php echo HtmlUtils::escape($siteContext->texts['SEARCH'] ?? ''); ?>">
                                        <i class="fa-light fa-search"></i>
                                    </button>
                                </div>
                            </form>
                            </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php
} ?>

<div class="preheader">
    <div class="container-fluid d-flex align-items-center justify-content-end pe-0 text-white">
        <?php
        if(!empty(PMS_PHONE) || !empty(PMS_MOBILE)){ ?>
            <span class="d-flex align-items-center">
                <i class="fa-light fa-phone me-2"></i>
                <div class="d-flex">
                    <a href="tel:<?php echo HtmlUtils::escape($phoneHref); ?>" dir="ltr" aria-label="Telephone" class="me-3"><?php echo HtmlUtils::escape(PMS_PHONE); ?></a>
                    <a href="tel:<?php echo HtmlUtils::escape($mobileHref); ?>" dir="ltr" aria-label="Mobile" class="me-3 d-none d-md-block"><?php echo HtmlUtils::escape(PMS_MOBILE); ?></a>
                </div>
            </span>
            <?php
        }
        if(!empty(PMS_ADDRESS)){ ?>
            <span class="d-flex align-items-center me-3 d-none d-md-block">
                <i class="fa-light fa-map-marker-alt me-2"></i> <?php echo HtmlUtils::escape(PMS_ADDRESS); ?>
            </span>
            <?php
        }
        if(!empty(PMS_EMAIL)){ ?>
            <span class="d-flex align-items-center">
                <a href="<?php echo HtmlUtils::url($contactPage->path ?? DOCBASE); ?>" class="btn btn-primary"><?php echo HtmlUtils::escape($siteContext->texts['CONTACT_US'] ?? ''); ?></a>
            </span>
            <?php
        } ?>
    </div>
</div>

<header class="header-wrap header-1">

    <div class="container-fluid d-flex justify-content-between align-items-center">
        <div class="logo">
            <a href="<?php echo HtmlUtils::url($homePage->path ?? DOCBASE); ?>" title="<?php echo HtmlUtils::escape($homePage->title ?? PMS_SITE_TITLE); ?>"><img class="img-fluid" src="<?php echo HtmlUtils::url($siteLogoUrl); ?>" alt="<?php echo HtmlUtils::escape(PMS_SITE_TITLE); ?>"></a>
        </div>
        <div class="header-right-area d-flex">
            <div class="main-menu d-none d-xl-block">
                <nav id="mobile-menu" role="navigation">
                    <ul>
                        <?php
                        foreach ($siteContext->mainMenu as $nav) {
                            ?>
                            <li class="nav-<?php echo (int) $nav->id; ?>">
                                <?php
                                $linkedPage = $nav->item_type === 'page' ? $siteContext->getPage($nav->id_item) : null;
                                if ($linkedPage && (int) $linkedPage->home === 1) {
                                    ?>
                                    <a class="<?php if ($myPage->home) echo ' active'; ?>" href="<?php echo HtmlUtils::url($homePage->path ?? DOCBASE); ?>" title="<?php echo HtmlUtils::escape($nav->title); ?>"><?php echo HtmlUtils::escape($nav->name); ?></a>
                                    <?php
                                } else {
                                    $hasChildNav = $nav->hasChildNav();
                                    ?>
                                    <a class="<?php if ($nav->isActive()) echo ' active'; ?>" href="<?php echo HtmlUtils::url($nav->href); ?>" title="<?php echo HtmlUtils::escape($nav->title); ?>"<?php if ($nav->target === '_blank') echo ' target="_blank" rel="noopener noreferrer"'; ?>>
                                        <?php
                                        echo HtmlUtils::escape($nav->name);
                                        if ($hasChildNav) echo ' <i class="fa-light fa-plus fa-fw"></i>'; ?>
                                    </a>
                                    <?php if ($hasChildNav) $nav->displaySubMenu();
                                } ?>
                            </li>
                            <?php
                        }
                        if($searchPath !== '') { ?>
                            <li>
                                <a href="#" class="search-btn search-open-btn" aria-label="Open search"><i class="fa-light fa-search"></i></a>
                            </li>
                            <?php
                        } ?>
                    </ul>
                </nav>
            </div>

            <?php
            if(PMS_LANG_ENABLED && !empty($siteContext->languages)){ ?>

                    <div class="header-right-elements d-flex align-items-center justify-content-between">
                        <div class="dropdown float-start ms-3">
                            <a class="dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <img src="<?php echo HtmlUtils::url($siteContext->languages[PMS_LANG_TAG]['image'] ?? ''); ?>" alt="<?php echo HtmlUtils::escape($siteContext->languages[PMS_LANG_TAG]['title'] ?? ''); ?>" class="me-1"><span class="d-none d-md-inline"></span>
                            </a>
                            <ul class="dropdown-menu">
                                <?php
                                $alternatePaths = $siteContext->getAlternatePaths();
                                foreach($siteContext->languages as $tag => $row){
                                    $title_lang = $row['title'];
                                    $languageUrl = $alternatePaths[$tag] ?? rtrim(DOCBASE, '/') . '/' . rawurlencode((string) $tag); ?>
                                    <li><a class="dropdown-item" href="<?php echo HtmlUtils::url($languageUrl); ?>" hreflang="<?php echo HtmlUtils::escape($tag); ?>"><img src="<?php echo HtmlUtils::url($row['image']); ?>" alt="<?php echo HtmlUtils::escape($title_lang); ?>"> <?php echo HtmlUtils::escape($title_lang); ?></a></li>
                                    <?php
                                } ?>
                            </ul>
                        </div>
                    </div>

                <?php
            } ?>

            <div class="header-right-elements d-flex align-items-center justify-content-between">
                <a href="#" class="side-menu-toggle side-toggle" aria-label="Open menu"><i class="fa-light fa-bars"></i></a>
            </div>
        </div>
    </div>
</header>

<!-- side toggle start -->
<aside>
    <div class="side-info">
        <div class="side-info-content">
            <div class="offset__widget offset__header">
                <div class="offset__logo">
                    <a href="<?php echo HtmlUtils::url($homePage->path ?? DOCBASE); ?>" title="<?php echo HtmlUtils::escape(PMS_SITE_TITLE); ?>">
                        <img src="<?php echo HtmlUtils::url($footerLogoUrl); ?>" alt="<?php echo HtmlUtils::escape(PMS_SITE_TITLE); ?>">
                    </a>
                </div>
                <button class="side-info-close" aria-label="Close side infos">
                    <i class="fal fa-times"></i>
                </button>
            </div>
            <div class="mobile-menu d-xl-none fix"></div>
            <div class="offset__widget offset__support">
                <ul class="mobile-nav__contact list-unstyled">
                    <?php
                    if(!empty(PMS_EMAIL)){ ?>
                        <li class="d-flex align-items-center">
                            <i class="fa-light fa-envelope"></i>
                            <a href="mailto:<?php echo HtmlUtils::escape(rawurlencode((string) PMS_EMAIL)); ?>"><?php echo HtmlUtils::escape(PMS_EMAIL); ?></a>
                        </li>
                        <?php
                    }
                    if(!empty(PMS_PHONE) || !empty(PMS_MOBILE)){ ?>
                        <li class="d-flex align-items-center">
                            <i class="fa-light fa-phone"></i>
                            <div class="d-flex flex-column">
                                <a href="tel:<?php echo HtmlUtils::escape($phoneHref); ?>" dir="ltr" aria-label="Telephone"><?php echo HtmlUtils::escape(PMS_PHONE); ?></a>
                                <a href="tel:<?php echo HtmlUtils::escape($mobileHref); ?>" dir="ltr" aria-label="Mobile"><?php echo HtmlUtils::escape(PMS_MOBILE); ?></a>
                            </div>
                        </li>
                        <?php
                    }
                    if(!empty(PMS_ADDRESS)){ ?>
                        <li class="d-flex align-items-center">
                            <i class="fa-light fa-map-marker-alt"></i> <?php echo HtmlUtils::escape(PMS_ADDRESS); ?>
                        </li>
                        <?php
                    } ?>
                </ul>
                <div class="mobile-nav__top">
                    <div class="mobile-nav__social">
                        <?php
                        foreach($siteContext->socials as $s){ ?>
                            <a href="<?php echo HtmlUtils::url($s['url']); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo HtmlUtils::escape($s['type']); ?>"><i class="fa-brands fa-<?php echo HtmlUtils::classNames($s['type']); ?>"></i></a>
                            <?php
                        } ?>
                    </div>
                    <!-- /.mobile-nav__social -->
                </div>
            </div>
        </div>
    </div>
</aside>
<!-- side toggle end -->

<!-- SIDE OPEN OVERLAY -->
<div class="offcanvas-overlay"></div>
<div class="offcanvas-overlay-white"></div>

<!-- SIDE SOCIAL MEDIAS -->
<?php
if(!empty($siteContext->socials)) { ?>

    <div class="hero-social-elements d-none d-xxl-flex">
        <div class="flp-text">
            <p><?php echo HtmlUtils::escape($siteContext->texts['FOLLOW_US'] ?? ''); ?></p>
        </div>
        <div class="long-arrow"></div>
        <div class="social-link">
            <?php
            foreach($siteContext->socials as $s){ ?>
                <a href="<?php echo HtmlUtils::url($s['url']); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo HtmlUtils::escape($s['type']); ?>"><i class="fa-brands fa-<?php echo HtmlUtils::classNames($s['type']); ?>"></i></a>
                <?php
            } ?>
        </div>
    </div>

    <?php
} ?>
