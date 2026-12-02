<?php

use DevCarl\Common\Utils\HtmlUtils;

$escape = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<body class="bg-gray d-flex justify-content-center vh-100">
    <div id="overlay"><div class="loader"></div></div>
    <div class="container">
        <div class="row justify-content-center vh-100 mt-5 align-items-center">
            <div class="col-sm-8 col-md-8">
                <form id="form" class="form-horizontal" role="form" action="module=setup&action=install" method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo $escape($csrf_token); ?>">
                    <div id="setup" class="card pt-4 pb-4 ps-5 pe-5 shadow-sm">
                        
                        <div class="mb-4 d-flex">
                            <div>
                                <img src="assets/images/logo-admin.png" alt="Logo" class="me-5 mt-4">
                            </div>
                            <div class="mt-4">
                                <h1>Welcome to DevCarl CMS</h1>
                                <p>Fill fields with your information. It will take only a few seconds. You can always modify these parameters later.</p>
                            </div>
                        </div>

                        <div class="alert-container">
                            <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                            <div class="alert alert-info alert-dismissible fade show" role="alert"></div>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
                        </div>

                        <?php
                        if(!$installed){ ?>
                            
                            <legend>General</legend>

                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Site title</label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_site_title']); ?>" name="site_title">
                                    <div class="field-notice text-danger" rel="site_title"></div>
                                </div>
                            </div>

                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Public site URL <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="url" value="<?php echo $escape($config_tmp['pms_canonical_url'] ?? ''); ?>" name="canonical_url" required>
                                    <div class="field-notice text-danger" rel="canonical_url"></div>
                                    <div class="form-text text-muted">Public origin used for canonical URLs, the sitemap and absolute links. Do not include a path or trailing slash.</div>
                                </div>
                            </div>

                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Email</label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_email']); ?>" name="email">
                                    <div class="field-notice text-danger" rel="email"></div>
                                </div>
                            </div>

                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Username <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="text" value="<?php echo $escape($user_data['login']); ?>" name="user">
                                    <div class="field-notice text-danger" rel="user"></div>
                                </div>
                            </div>
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Password</label>
                                <div class="col-md-4">
                                    <div class="input-group">
                                        <input type="password" class="form-control pr-password" value="" name="password" placeholder=">= 12 characters" autocomplete="new-password" minlength="12">
                                        <span class="input-group-text toggle-password"></span>
                                    </div>
                                    <div class="field-notice text-danger" rel="password"></div>
                                </div>
                                <div class="col-md-4">
                                    <input class="form-control" type="password" value="" name="password2" placeholder="Confirm password" autocomplete="new-password" minlength="12">
                                </div>
                            </div>
                            
                            <legend>Database</legend>
                        
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Name <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_db_name']); ?>" name="db_name" id="db_name">
                                    <div class="field-notice text-danger" rel="db_name"></div>
                                </div>
                            </div>
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Host <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_db_host']); ?>" name="db_host">
                                    <div class="field-notice text-danger" rel="db_host"></div>
                                </div>
                            </div>
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Port <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_db_port']); ?>" name="db_port">
                                    <div class="field-notice text-danger" rel="db_port"></div>
                                </div>
                            </div>
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">User <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="text" value="<?php echo $escape($config_tmp['pms_db_user']); ?>" name="db_user" id="db_user">
                                    <div class="field-notice text-danger" rel="db_user"></div>
                                </div>
                            </div>
                            <div class="mb-2 row">
                                <label class="col-lg-3 col-form-label">Password <span class="text-danger">*</span></label>
                                <div class="col-lg-9 col-xxl-8">
                                    <input class="form-control" type="password" value="" name="db_pass" autocomplete="new-password">
                                    <div class="field-notice text-danger" rel="db_pass"></div>
                                </div>
                            </div>

                            <div class="mb-3 mt-4 d-grid">
                                <button class="btn btn-secondary" type="submit" value="" name="install"><i class="fa-light fa-fw fa-rocket"></i> Install</button>
                            </div>

                            <?php 
                        }else{ ?>
                        
                            <br><a class="btn btn-secondary" href="module=login">Log in</a>

                            <?php
                        } ?>
                    </div>
                    
                    <footer class="text-center pb-3 pt-3 text-muted">
                        &copy; DevCarl CMS 2024-<?php echo date('Y'); ?> - All rights reserved
                    </footer>
                </div>
            </form>
        </div>
    </div>
    <script>
        $(function(){
            $('#db_name').bind('blur keyup', function(){
                if($('#db_user').val() === '') {
                    $('#db_user').val($(this).val());
                }
            });
            const fieldNotices = <?php echo json_encode((array) $field_notice, $jsonFlags); ?>;
            Object.keys(fieldNotices).forEach(function (field) {
                $('.field-notice').filter(function () {
                    return $(this).attr('rel') === field;
                }).text(String(fieldNotices[field]))
                    .fadeIn('slow')
                    .parent()
                    .addClass('error')
                    .find('.form-control, .form-select')
                    .addClass('is-invalid');
            });
        });
    </script>
</body>
