<?php

use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\StrUtils;

$escape = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$fieldNotices = is_array($field_notice ?? null) ? $field_notice : [];
$brandingAssets = is_array($branding_assets ?? null) ? $branding_assets : [];
$brandingRemovals = is_array($branding_removals ?? null) ? $branding_removals : [];
$mainColor = (string) ($config_tmp['pms_main_color'] ?? '');
$highlightColor = (string) ($config_tmp['pms_highlight_color'] ?? '');
// A color left empty inherits that of the template, shown in the picker, the preview and as placeholder.
$templateColors = is_array($branding_template_colors ?? null) ? $branding_template_colors : [];
$mainTemplateColor = (string) ($templateColors['main'] ?? '#22235a');
$highlightTemplateColor = (string) ($templateColors['highlight'] ?? '#7a6bd1');
$mainColorPicker = preg_match('/^#[0-9a-f]{6}$/i', $mainColor) ? $mainColor : $mainTemplateColor;
$highlightColorPicker = preg_match('/^#[0-9a-f]{6}$/i', $highlightColor) ? $highlightColor : $highlightTemplateColor;
?>

<div class="container-fluid settings-screen">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <form id="form" class="form-horizontal" role="form" action="module=settings" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo $escape($csrf_token); ?>">
                <?php
                ob_start();
                ?>
                <button type="submit" name="edit_settings" class="btn btn-success">
                    <i class="fa-light fa-save"></i> <?php echo $escape($adminContext->texts['SAVE']); ?>
                </button>
                <?php
                $contentHeaderActions = (string) ob_get_clean();
                $contentHeaderTitle = TITLE_ELEMENT;
                $contentHeaderIcon = 'cog';
                require __DIR__ . '/partials/content_header.php';
                ?>

                <div class="alert-container">
                    <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                    <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
                </div>

                <div class="card admin-panel-card mb-3">
                    <div class="card-header admin-panel-tabs-header">
                        <ul class="nav nav-tabs card-header-tabs admin-panel-tabs">
                            <?php if($_SESSION['user']['type'] == 'administrator'){ ?>
                                <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#general"><i class="fa-light fa-cog"></i> <?php echo $adminContext->texts['GENERAL']; ?></a></li>
                                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#appearance"><i class="fa-light fa-palette"></i> <?php echo $adminContext->texts['APPEARANCE']; ?></a></li>
                                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#contact"><i class="fa-light fa-phone-square"></i> <?php echo $adminContext->texts['CONTACT']; ?></a></li>
                                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#database"><i class="fa-light fa-database"></i> <?php echo $adminContext->texts['DATABASE']; ?></a></li>
                                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#email_settings"><i class="fa-light fa-envelope"></i> <?php echo $adminContext->texts['EMAIL_SETTINGS']; ?></a></li>
                            <?php } ?>
                            <li class="nav-item"><a class="nav-link <?php if($_SESSION['user']['type'] != 'administrator') echo 'active'; ?>" data-bs-toggle="tab" href="#profile"><i class="fa-light fa-user"></i> <?php echo $adminContext->texts['PROFILE']; ?></a></li>
                        </ul>
                    </div>

                    <div class="card-body tab-content">
                        <?php if($_SESSION['user']['type'] == 'administrator'){ ?>
                            <div id="general" class="tab-pane fade show active">
                                <!-- Site Title -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SITE_TITLE']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_site_title']); ?>" name="site_title">
                                    </div>
                                </div>
                                <!-- Public site URL -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $escape($adminContext->texts['CANONICAL_URL']); ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="url" value="<?php echo $escape($config_tmp['pms_canonical_url'] ?? ''); ?>" name="canonical_url" required>
                                        <div class="field-notice text-danger" rel="canonical_url"></div>
                                        <div class="form-text text-muted"><?php echo $escape($adminContext->texts['CANONICAL_URL_NOTICE']); ?></div>
                                    </div>
                                </div>
                                <!-- Maintenance Mode -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['MAINTENANCE_MODE']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="maintenance_mode" value="0" <?php if($config_tmp['pms_maintenance_mode'] == 0) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['NO_OPTION']; ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="maintenance_mode" value="1" <?php if($config_tmp['pms_maintenance_mode'] == 1) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['YES_OPTION']; ?></label>
                                        </div>
                                        <div class="field-notice text-danger" rel="maintenance_mode"></div>
                                    </div>
                                </div>
                                <!-- Maintenance Message -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['MAINTENANCE_MSG']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <textarea class="form-control" name="maintenance_msg"><?php echo $escape($config_tmp['pms_maintenance_msg']); ?></textarea>
                                    </div>
                                </div>
                                <!-- Enable Languages -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['ENABLE_LANGUAGES']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="lang_enabled" value="0" <?php if($config_tmp['pms_lang_enabled'] == 0) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['NO_OPTION']; ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="lang_enabled" value="1" <?php if($config_tmp['pms_lang_enabled'] == 1) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['YES_OPTION']; ?></label>
                                        </div>
                                        <div class="field-notice text-danger" rel="lang_enabled"></div>
                                    </div>
                                </div>
                                <!-- Enable Currencies -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['ENABLE_CURRENCIES']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="currency_enabled" value="0" <?php if($config_tmp['pms_currency_enabled'] == 0) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['NO_OPTION']; ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="currency_enabled" value="1" <?php if($config_tmp['pms_currency_enabled'] == 1) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['YES_OPTION']; ?></label>
                                        </div>
                                        <div class="field-notice text-danger" rel="currency_enabled"></div>
                                    </div>
                                </div>
                                <!-- Currency Position -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['CURRENCY_POS']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="currency_pos" value="before" <?php if($config_tmp['pms_currency_pos'] == 'before') echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $escape(PMS_DEFAULT_CURRENCY_SIGN . ' 123'); ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="currency_pos" value="after" <?php if($config_tmp['pms_currency_pos'] == 'after') echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $escape('123 ' . PMS_DEFAULT_CURRENCY_SIGN); ?></label>
                                        </div>
                                        <div class="field-notice text-danger" rel="currency_pos"></div>
                                    </div>
                                </div>
                                <!-- Template -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['TEMPLATE']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <select name="template" class="form-select">
                                            <?php
                                            $dir = SYSBASE . 'templates/';
                                            $entries = is_dir($dir) ? scandir($dir) : [];
                                            foreach ($entries ?: [] as $entry) {
                                                if (preg_match('/^[a-z0-9_-]+$/i', $entry) && is_dir($dir . $entry)) {
                                                    $selected = ($config_tmp['pms_template'] == $entry) ? ' selected="selected"' : ''; ?>
                                                    <option value="<?php echo $escape($entry); ?>"<?php echo $selected; ?>><?php echo $escape($entry); ?></option>
                                                <?php
                                                }
                                            } ?>
                                        </select>
                                        <div class="field-notice text-danger" rel="template"></div>
                                    </div>
                                </div>
                                <!-- Admin Panel Language -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['ADMIN_PANEL_LANGUAGE']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <select name="admin_lang_file" class="form-select">
                                            <?php
                                            $dir = SYSBASE . PMS_ADMIN_FOLDER . '/includes/langs/';
                                            $entries = is_dir($dir) ? scandir($dir) : [];
                                            foreach ($entries ?: [] as $entry) {
                                                if (preg_match('/^[a-z]{2}\.ini$/i', $entry) && is_file($dir . $entry)) {
                                                    $selected = ($config_tmp['pms_admin_lang_file'] == $entry) ? ' selected="selected"' : ''; ?>
                                                    <option value="<?php echo $escape($entry); ?>"<?php echo $selected; ?>><?php echo $escape($entry); ?></option>
                                                <?php
                                                }
                                            } ?>
                                        </select>
                                        <div class="field-notice text-danger" rel="admin_lang_file"></div>
                                    </div>
                                </div>
                                <!-- Time Zone -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['TIME_ZONE']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <select name="time_zone" class="form-select">
                                            <?php
                                            foreach (timezone_identifiers_list() as $zone) {
                                                $offset = (new DateTimeImmutable('now', new DateTimeZone($zone)))->format('P');
                                                $selected = ($config_tmp['pms_time_zone'] == $zone) ? ' selected="selected"' : ''; ?>
                                                <option value="<?php echo $escape($zone); ?>"<?php echo $selected; ?>><?php echo $escape('UTC/GMT ' . $offset . ' - ' . $zone); ?></option>
                                                <?php
                                            } ?>
                                        </select>
                                        <div class="field-notice text-danger" rel="time_zone"></div>
                                    </div>
                                </div>
                                <!-- Date Format -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['DATE_FORMAT']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <select name="date_format" class="form-select">
                                            <option value='%e %B %Y'<?php if($config_tmp['pms_date_format'] == '%e %B %Y') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%e %B %Y')); ?></option>
                                            <option value="%B %e, %Y"<?php if($config_tmp['pms_date_format'] == '%B %e, %Y') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%B %e, %Y')); ?></option>
                                            <option value="%b %e, %Y"<?php if($config_tmp['pms_date_format'] == '%b %e, %Y') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%b %e, %Y')); ?></option>
                                            <option value="%A %e %B %Y"<?php if($config_tmp['pms_date_format'] == '%A %e %B %Y') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%A %e %B %Y')); ?></option>
                                            <option value="%a %e %b %Y"<?php if($config_tmp['pms_date_format'] == '%a %e %b %Y') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%a %e %b %Y')); ?></option>
                                            <option value="%Y-%m-%d"<?php if($config_tmp['pms_date_format'] == '%Y-%m-%d') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%Y-%m-%d')); ?></option>
                                            <option value="%m/%d/%Y"<?php if($config_tmp['pms_date_format'] == '%m/%d/%Y') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%m/%d/%Y')); ?></option>
                                            <option value="%d/%m/%Y"<?php if($config_tmp['pms_date_format'] == '%d/%m/%Y') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%d/%m/%Y')); ?></option>
                                        </select>
                                        <div class="field-notice text-danger" rel="date_format"></div>
                                    </div>
                                </div>
                                <!-- Time Format -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['TIME_FORMAT']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <select name="time_format" class="form-select">
                                            <option value="%I:%M%P"<?php if($config_tmp['pms_time_format'] == '%I:%M%P') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%I:%M%P')); ?></option>
                                            <option value="%R"<?php if($config_tmp['pms_time_format'] == '%R') echo ' selected="selected"'; ?>><?php echo $escape(DateUtils::strftime('%R')); ?></option>
                                        </select>
                                        <div class="field-notice text-danger" rel="time_format"></div>
                                    </div>
                                </div>
                                <!-- Enable Cookies Notice -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['ENABLE_COOKIES_NOTICE']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="enable_cookies_notice" value="0" <?php if($config_tmp['pms_enable_cookies_notice'] == 0) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['NO_OPTION']; ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="enable_cookies_notice" value="1" <?php if($config_tmp['pms_enable_cookies_notice'] == 1) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['YES_OPTION']; ?></label>
                                        </div>
                                        <div class="field-notice text-danger" rel="enable_cookies_notice"></div>
                                    </div>
                                </div>
                                <!-- Enable Search Form -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['ENABLE_RESEARCH']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="pms_search_enabled" value="0" <?php if($config_tmp['pms_search_enabled'] == 0) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['NO_OPTION']; ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="pms_search_enabled" value="1" <?php if($config_tmp['pms_search_enabled'] == 1) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['YES_OPTION']; ?></label>
                                        </div>
                                        <div class="field-notice text-danger" rel="pms_search_enabled"></div>
                                    </div>
                                </div>
                                <!-- Analytics Code -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['ANALYTICS_CODE']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <textarea class="form-control" name="analytics_code"><?php echo $escape($config_tmp['pms_analytics_code']); ?></textarea>
                                        <div class="form-text text-muted"><?php echo $adminContext->texts['ANALYTICS_CODE_NOTICE']; ?></div>
                                    </div>
                                </div>
                                <!-- Google Maps API Key -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['GMAPS_API_KEY']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_gmaps_api_key']); ?>" name="gmaps_api_key">
                                        <div class="form-text text-muted"><?php echo $adminContext->texts['GMAPS_API_KEY_NOTICE']; ?></div>
                                    </div>
                                </div>
                                <!-- CAPTCHA Public Key -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['CAPTCHA_PKEY']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_captcha_pkey']); ?>" name="captcha_pkey">
                                        <div class="form-text text-muted"><?php echo $adminContext->texts['CAPTCHA_PKEY_NOTICE']; ?></div>
                                    </div>
                                </div>
                                <!-- CAPTCHA Secret Key -->
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['CAPTCHA_SKEY']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="password" value="" name="captcha_skey" autocomplete="new-password" placeholder="Leave blank to keep the current secret">
                                        <div class="form-text text-muted"><?php echo $adminContext->texts['CAPTCHA_SKEY_NOTICE']; ?></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Appearance Section -->
                            <div id="appearance" class="tab-pane fade">
                                <div class="settings-section-heading">
                                    <div>
                                        <h2 class="h5 mb-1"><?php echo $escape($adminContext->texts['BRANDING_IDENTITY']); ?></h2>
                                        <p class="text-muted mb-0"><?php echo $escape($adminContext->texts['BRANDING_INTRO']); ?></p>
                                    </div>
                                </div>

                                <div class="row g-3 branding-assets-grid">
                                    <?php
                                    $assetFields = [
                                        'logo' => ['branding_logo', 'SITE_LOGO', 'image'],
                                        'footer_logo' => ['branding_footer_logo', 'FOOTER_LOGO', 'image'],
                                        'email_banner' => ['branding_email_banner', 'EMAIL_BANNER', 'banner'],
                                        'favicon' => ['branding_favicon', 'FAVICON', 'favicon']
                                    ];
                                    foreach ($assetFields as $assetKey => [$fieldName, $labelKey, $previewType]) {
                                        $asset = is_array($brandingAssets[$assetKey] ?? null) ? $brandingAssets[$assetKey] : [];
                                        $custom = !empty($asset['custom']);
                                        ?>
                                        <div class="col-12 col-xl-6">
                                            <section class="branding-asset-card h-100" aria-labelledby="<?php echo $escape($fieldName); ?>-title">
                                                <div class="branding-asset-preview branding-asset-preview-<?php echo $escape($previewType); ?>">
                                                    <img src="<?php echo HtmlUtils::url($asset['url'] ?? ''); ?>" alt="">
                                                </div>
                                                <div class="branding-asset-content">
                                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                                        <h3 class="h6 mb-0" id="<?php echo $escape($fieldName); ?>-title"><?php echo $escape($adminContext->texts[$labelKey]); ?></h3>
                                                        <span class="badge rounded-pill <?php echo $custom ? 'bg-primary' : 'bg-light text-dark'; ?>">
                                                            <?php echo $escape($adminContext->texts[$custom ? 'BRANDING_CUSTOMIZED' : 'BRANDING_TEMPLATE_DEFAULT']); ?>
                                                        </span>
                                                    </div>
                                                    <input class="form-control" type="file" name="<?php echo $escape($fieldName); ?>" accept="image/png">
                                                    <div class="field-notice text-danger" rel="<?php echo $escape($fieldName); ?>"></div>
                                                    <div class="form-text">
                                                        <?php echo $escape($adminContext->texts[$assetKey === 'favicon' ? 'BRANDING_FAVICON_NOTICE' : 'BRANDING_PNG_NOTICE']); ?>
                                                    </div>
                                                    <?php if ($custom) { ?>
                                                        <div class="form-check mt-2">
                                                            <input class="form-check-input" type="checkbox" name="branding_remove[]" value="<?php echo $escape($assetKey); ?>" id="remove-<?php echo $escape($assetKey); ?>"<?php if (in_array($assetKey, $brandingRemovals, true)) echo ' checked'; ?>>
                                                            <label class="form-check-label" for="remove-<?php echo $escape($assetKey); ?>"><?php echo $escape($adminContext->texts['BRANDING_RESET']); ?></label>
                                                        </div>
                                                    <?php } ?>
                                                </div>
                                            </section>
                                        </div>
                                        <?php
                                    }
                                    ?>
                                </div>

                                <div class="settings-section-heading mt-4">
                                    <div>
                                        <h2 class="h5 mb-1"><?php echo $escape($adminContext->texts['BRANDING_COLORS']); ?></h2>
                                        <p class="text-muted mb-0"><?php echo $escape($adminContext->texts['BRANDING_COLOR_NOTICE']); ?></p>
                                    </div>
                                </div>

                                <div class="branding-colors-panel">
                                    <div class="branding-color-preview" aria-hidden="true">
                                        <span data-branding-preview="main" style="background-color: <?php echo $escape($mainColorPicker); ?>"></span>
                                        <span data-branding-preview="highlight" style="background-color: <?php echo $escape($highlightColorPicker); ?>"></span>
                                    </div>
                                    <div class="row g-3 flex-grow-1">
                                        <div class="col-lg-6">
                                            <label class="form-label" for="main-color"><?php echo $escape($adminContext->texts['MAIN_COLOR']); ?></label>
                                            <div class="input-group branding-color-control">
                                                <input class="form-control form-control-color" type="color" value="<?php echo $escape($mainColorPicker); ?>" data-branding-color-picker data-target="main-color" data-preview="main" data-default="<?php echo $escape($mainTemplateColor); ?>" aria-label="<?php echo $escape($adminContext->texts['MAIN_COLOR']); ?>">
                                                <input class="form-control" type="text" value="<?php echo $escape($mainColor); ?>" name="main_color" id="main-color" maxlength="20" placeholder="<?php echo $escape($mainTemplateColor); ?>" autocomplete="off">
                                                <button class="btn btn-outline-secondary" type="button" data-clear-color="main-color" title="<?php echo $escape($adminContext->texts['BRANDING_RESET']); ?>" aria-label="<?php echo $escape($adminContext->texts['BRANDING_RESET']); ?>"><i class="fa-light fa-rotate-left"></i></button>
                                            </div>
                                            <div class="field-notice text-danger" rel="main_color"></div>
                                        </div>
                                        <div class="col-lg-6">
                                            <label class="form-label" for="highlight-color"><?php echo $escape($adminContext->texts['HIGHLIGHT_COLOR']); ?></label>
                                            <div class="input-group branding-color-control">
                                                <input class="form-control form-control-color" type="color" value="<?php echo $escape($highlightColorPicker); ?>" data-branding-color-picker data-target="highlight-color" data-preview="highlight" data-default="<?php echo $escape($highlightTemplateColor); ?>" aria-label="<?php echo $escape($adminContext->texts['HIGHLIGHT_COLOR']); ?>">
                                                <input class="form-control" type="text" value="<?php echo $escape($highlightColor); ?>" name="highlight_color" id="highlight-color" maxlength="20" placeholder="<?php echo $escape($highlightTemplateColor); ?>" autocomplete="off">
                                                <button class="btn btn-outline-secondary" type="button" data-clear-color="highlight-color" title="<?php echo $escape($adminContext->texts['BRANDING_RESET']); ?>" aria-label="<?php echo $escape($adminContext->texts['BRANDING_RESET']); ?>"><i class="fa-light fa-rotate-left"></i></button>
                                            </div>
                                            <div class="field-notice text-danger" rel="highlight_color"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Contact Section -->
                            <div id="contact" class="tab-pane fade">
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['NAME']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_owner']); ?>" name="owner">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['ADDRESS']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <textarea class="form-control" name="address" rows="4"><?php echo $escape(StrUtils::br2nl($config_tmp['pms_address'])); ?></textarea>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['PHONE']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_phone']); ?>" name="phone">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['MOBILE']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_mobile']); ?>" name="mobile">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['EMAIL']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_email']); ?>" name="email2">
                                    </div>
                                </div>
                            </div>
                        <?php } ?>

                        <!-- Profile Section -->
                        <div id="profile" class="tab-pane fade <?php if($_SESSION['user']['type'] != 'administrator') echo 'show active'; ?>">
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['USER']; ?> <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-6">
                                    <input class="form-control" type="text" value="<?php echo $escape($user_data['login']); ?>" name="user">
                                    <div class="field-notice text-danger" rel="user"></div>
                                </div>
                            </div>
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['PASSWORD']; ?></label>
                                <div class="col-lg-9 col-xxl-6">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="input-group">
                                                <input type="password" class="form-control pr-password" value="" name="password" placeholder="<?php echo $escape($adminContext->texts['PASSWORD_NOTICE']); ?>">
                                                <span class="input-group-text toggle-password"></span>
                                            </div>
                                            <div class="field-notice text-danger" rel="password"></div>
                                            <small class="form-text text-muted"><?php echo $escape($adminContext->texts['PASSWORD_KEEP_EMPTY'] ?? 'Keep empty to preserve the current password.'); ?></small>
                                        </div>
                                        <div class="col-md-6">
                                            <input type="password" class="form-control" value="" name="password2" placeholder="<?php echo $escape($adminContext->texts['PASSWORD_CONFIRM']); ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['EMAIL']; ?> <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-6">
                                    <input class="form-control" type="text" value="<?php echo $escape($user_data['email']); ?>" name="email">
                                    <div class="field-notice text-danger" rel="email"></div>
                                </div>
                            </div>
                        </div>

                        <?php if($_SESSION['user']['type'] == 'administrator'){ ?>
                            <!-- Database Settings -->
                            <div id="database" class="tab-pane fade">
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['NAME']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_db_name']); ?>" name="db_name">
                                        <div class="field-notice text-danger" rel="db_name"></div>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['HOST']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_db_host']); ?>" name="db_host">
                                        <div class="field-notice text-danger" rel="db_host"></div>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['PORT']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_db_port']); ?>" name="db_port">
                                        <div class="field-notice text-danger" rel="db_port"></div>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['USER']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_db_user']); ?>" name="db_user">
                                        <div class="field-notice text-danger" rel="db_user"></div>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['PASSWORD']; ?> <span class="text-danger">*</span></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="password" value="" name="db_pass" autocomplete="new-password" placeholder="<?php echo $escape($adminContext->texts['KEEP_PASSWORD_BLANK'] ?? 'Leave blank to keep the current password'); ?>">
                                        <div class="field-notice text-danger" rel="db_pass"></div>
                                    </div>
                                </div>
                                <!-- The content of a version 7 site, imported into this one. -->
                                <div class="mt-4 row">
                                    <div class="col-lg-9 offset-lg-3 col-xxl-6">
                                        <p class="mb-2"><?php echo $escape($adminContext->texts['IMPORT_SETTINGS_HELP'] ?? 'Moving from DevCarl CMS 7? Import the content of your old site into this one.'); ?></p>
                                        <a class="btn btn-outline-primary btn-sm" href="module=import"><i class="fa-light fa-fw fa-file-arrow-down" aria-hidden="true"></i> <?php echo $escape($adminContext->texts['IMPORT_TITLE'] ?? 'Import a DevCarl CMS 7 site'); ?></a>
                                    </div>
                                </div>
                            </div>

                            <!-- Email Settings -->
                            <div id="email_settings" class="tab-pane fade">
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SENDER_EMAIL']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_sender_email']); ?>" name="sender_email">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SENDER_NAME']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_sender_name']); ?>" name="sender_name">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['USE_SMTP']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="use_smtp" value="0" <?php if($config_tmp['pms_use_smtp'] == 0) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['NO_OPTION']; ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="use_smtp" value="1" <?php if($config_tmp['pms_use_smtp'] == 1) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['YES_OPTION']; ?></label>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SMTP_SECURITY']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <select class="form-select" name="smtp_security">
                                            <option value="" <?php if($config_tmp['pms_smtp_security'] == '') echo 'selected'; ?>>None</option>
                                            <option value="ssl" <?php if($config_tmp['pms_smtp_security'] == 'ssl') echo 'selected'; ?>>SSL</option>
                                            <option value="tls" <?php if($config_tmp['pms_smtp_security'] == 'tls') echo 'selected'; ?>>TLS</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SMTP_AUTH']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="smtp_auth" value="0" <?php if($config_tmp['pms_smtp_auth'] == 0) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['NO_OPTION']; ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="smtp_auth" value="1" <?php if($config_tmp['pms_smtp_auth'] == 1) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['YES_OPTION']; ?></label>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SMTP_HOST']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_smtp_host']); ?>" name="smtp_host">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SMTP_PORT']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_smtp_port']); ?>" name="smtp_port">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SMTP_USER']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_smtp_user']); ?>" name="smtp_user">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SMTP_PASS']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="password" value="" name="smtp_pass" autocomplete="new-password" placeholder="Leave blank to keep the current secret">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['SMTP_OAUTH']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="smtp_oauth" value="0" <?php if($config_tmp['pms_smtp_oauth'] == 0) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['NO_OPTION']; ?></label>
                                        </div>
                                        <div class="form-check form-check-inline mt-1">
                                            <input class="form-check-input" type="radio" name="smtp_oauth" value="1" <?php if($config_tmp['pms_smtp_oauth'] == 1) echo 'checked'; ?>>
                                            <label class="form-check-label"><?php echo $adminContext->texts['YES_OPTION']; ?></label>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['OAUTH_CLIENT_ID']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_oauth_client_id']); ?>" name="oauth_client_id">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['OAUTH_TENANT_ID']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_oauth_tenant_id']); ?>" name="oauth_tenant_id">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['OAUTH_CLIENT_SECRET']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="password" value="" name="oauth_client_secret" autocomplete="new-password" placeholder="Leave blank to keep the current secret">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['OAUTH_REFRESH_TOKEN']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="password" value="" name="oauth_refresh_token" autocomplete="new-password" placeholder="Leave blank to keep the current token">
                                    </div>
                                </div>
                                <div class="mb-2 row">
                                    <label class="col-lg-3 col-form-label"><?php echo $adminContext->texts['OAUTH_REDIRECT_URI']; ?></label>
                                    <div class="col-lg-9 col-xxl-6">
                                        <input class="form-control" type="url" value="<?php echo $escape($config_tmp['pms_oauth_redirect_uri']); ?>" name="oauth_redirect_uri">
                                    </div>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </form>
        </main>
    </div>
</div>


<script>
    $(document).ready(function () {
        const fieldNotices = <?php echo json_encode(
            $fieldNotices,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ); ?>;

        function activateTab(hash) {
            if (!/^#[a-z][a-z0-9_-]*$/i.test(hash)) {
                return;
            }

            const tab = document.querySelector('.nav-tabs .nav-link[href="' + hash + '"]');
            const pane = document.getElementById(hash.substring(1));
            if (!tab || !pane) {
                return;
            }

            $('.nav-tabs .nav-link.active').removeClass('active');
            $('.tab-pane.active').removeClass('active show');
            $(tab).addClass('active');
            $(pane).addClass('active show');
        }

        activateTab(window.location.hash);
        $(window).on('hashchange', function () {
            activateTab(window.location.hash);
        });

        const tabErrors = {};
        Object.keys(fieldNotices).forEach(function (fieldName) {
            const message = fieldNotices[fieldName];
            const controls = Array.from(document.getElementsByName(fieldName));
            if (!controls.length) {
                return;
            }

            controls.forEach(function (control) {
                control.classList.add('is-invalid');
                control.setAttribute('aria-invalid', 'true');
            });

            let notice = Array.from(document.querySelectorAll('.field-notice')).find(function (element) {
                return element.getAttribute('rel') === fieldName;
            });
            if (!notice) {
                notice = document.createElement('div');
                notice.className = 'invalid-feedback d-block field-notice';
                notice.setAttribute('rel', fieldName);
                const container = controls[0].closest('.col-lg-9') || controls[0].parentElement;
                container.appendChild(notice);
            }
            notice.textContent = message;

            const pane = controls[0].closest('.tab-pane');
            if (pane && pane.id) {
                tabErrors[pane.id] = (tabErrors[pane.id] || 0) + 1;
            }
        });

        const invalidTabs = Object.keys(tabErrors);
        invalidTabs.forEach(function (tabId) {
            const tab = document.querySelector('.admin-panel-tabs .nav-link[href="#' + tabId + '"]');
            if (!tab) {
                return;
            }
            tab.classList.add('settings-tab-error');
            tab.setAttribute('aria-invalid', 'true');
            const badge = document.createElement('span');
            badge.className = 'badge rounded-pill settings-error-count ms-1';
            badge.textContent = tabErrors[tabId];
            tab.appendChild(badge);
        });

        if (invalidTabs.length) {
            activateTab('#' + invalidTabs[0]);
        }

        document.querySelectorAll('[data-branding-color-picker]').forEach(function (picker) {
            const target = document.getElementById(picker.getAttribute('data-target'));
            const preview = document.querySelector('[data-branding-preview="' + picker.getAttribute('data-preview') + '"]');
            if (!target) {
                return;
            }

            picker.addEventListener('input', function () {
                target.value = picker.value.toLowerCase();
                if (preview) preview.style.backgroundColor = picker.value;
            });
            target.addEventListener('input', function () {
                // An empty field inherits the color of the template.
                const color = target.value === '' ? picker.getAttribute('data-default') : target.value;
                if (/^#[0-9a-f]{6}$/i.test(color || '')) {
                    picker.value = color;
                    if (preview) preview.style.backgroundColor = color;
                }
            });
        });

        document.querySelectorAll('[data-clear-color]').forEach(function (button) {
            button.addEventListener('click', function () {
                const target = document.getElementById(button.getAttribute('data-clear-color'));
                if (target) {
                    target.value = '';
                    // The picker and the preview show the color of the template, which the empty field inherits.
                    target.dispatchEvent(new Event('input'));
                    target.focus();
                }
            });
        });
    });
</script>
