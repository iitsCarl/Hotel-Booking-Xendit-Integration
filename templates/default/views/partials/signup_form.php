<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Services\AccountFormValidator;

if(!empty($myPage->text)){ ?>
    <div class="clearfix mb20"><?php echo $myPage->text; ?></div>
<?php } ?>

<div class="row">
    <div class="col-sm-6 offset-sm-3">

        <!-- ALERTS -->
        <?php if(!empty($msg_success)){ ?>
            <div class="alert alert-success"><?php echo HtmlUtils::escape($msg_success); ?></div>
        <?php } ?>
        <?php if(!empty($msg_error)){ ?>
            <div class="alert alert-danger"><?php echo HtmlUtils::escape($msg_error); ?></div>
        <?php } ?>

        <?php
        // The public demo gives an account to try the customer area.
        $demoHint = defined('PMS_DEMO') && PMS_DEMO == 1 ? $siteContext->text('DEMO_ACCOUNT_HINT') : '';
        if ($demoHint !== '') { ?>
            <div class="alert alert-info"><?php echo HtmlUtils::escape($demoHint); ?></div>
        <?php } ?>

        <!-- ================= LOGIN ================= -->
        <div id="login-block">
            <form method="post" action="<?php echo HtmlUtils::url($myPage->path); ?>">
                <input type="hidden" name="form_type" value="login">
                <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                <input type="hidden" name="captchaHoney" value="" class="hide">

                <h4 class="mb-3"><?php echo HtmlUtils::escape($siteContext->texts['ALREADY_HAVE_ACCOUNT'] ?? ''); ?></h4>

                <div class="form-group mb-3">
                    <input type="text" class="form-control" name="login_email"
                           value="<?php echo htmlspecialchars($signupForm->login_email ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="<?php echo HtmlUtils::escape($siteContext->texts['EMAIL'] ?? ''); ?> *">
                    <?php if(!empty($field_notice['login_email'])){ ?>
                        <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['login_email']); ?></div>
                    <?php } else { ?>
                        <div class="field-notice" rel="login_email"></div>
                    <?php } ?>
                </div>

                <div class="form-group mb-2">
                    <input type="password" class="form-control" name="login_password"
                           placeholder="<?php echo HtmlUtils::escape($siteContext->texts['PASSWORD'] ?? ''); ?> *">
                    <?php if(!empty($field_notice['login_password'])){ ?>
                        <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['login_password']); ?></div>
                    <?php } else { ?>
                        <div class="field-notice" rel="login_password"></div>
                    <?php } ?>
                </div>

                <div class="text-end mb-3">
                    <a href="#" id="show-forgot-password"><?php echo HtmlUtils::escape($siteContext->texts['FORGOT_PASSWORD'] ?? ''); ?> <i class="fa-light fa-circle-question"></i></a>
                </div>

                <div class="text-center mb-4">
                    <button type="submit" class="btn btn-primary" name="login" value="1">
                        <?php echo HtmlUtils::escape($siteContext->texts['LOG_IN'] ?? ''); ?>
                    </button>
                </div>
            </form>
        </div>

        <!-- ================= FORGOT PASSWORD ================= -->
        <div id="forgot-password-block" style="display:none;">
            <form method="post" action="<?php echo HtmlUtils::url($myPage->path); ?>" class="mb-4">
                <input type="hidden" name="form_type" value="forgot_password">
                <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                <input type="hidden" name="captchaHoney" value="" class="hide">

                <h4 class="mb-3"><?php echo HtmlUtils::escape($siteContext->texts['FORGOT_PASSWORD'] ?? ''); ?></h4>

                <div class="form-group mb-3">
                    <input type="text" class="form-control" name="forgot_email"
                           value="<?php echo htmlspecialchars($signupForm->forgot_email ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="<?php echo HtmlUtils::escape($siteContext->texts['EMAIL'] ?? ''); ?> *">
                    <?php if(!empty($field_notice['forgot_email'])){ ?>
                        <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['forgot_email']); ?></div>
                    <?php } else { ?>
                        <div class="field-notice" rel="forgot_email"></div>
                    <?php } ?>
                </div>

                <div class="text-center mb-3">
                    <button type="submit" class="btn btn-primary">
                        <?php echo HtmlUtils::escape($siteContext->texts['SEND_RESET_LINK'] ?? ''); ?>
                    </button>
                </div>

                <div class="text-center">
                    <a href="#" id="hide-forgot-password"><i class="fal fa-arrow-left-long"></i> <?php echo HtmlUtils::escape($siteContext->texts['BACK_TO_LOGIN'] ?? ''); ?></a>
                </div>
            </form>
        </div>

        <div class="text-center mb-4"><strong>- <?php echo HtmlUtils::escape($siteContext->text('OR', ['fr' => 'ou', 'en' => 'or'])); ?> -</strong></div>

        <!-- ================= SIGNUP ================= -->
        <form method="post" action="<?php echo HtmlUtils::url($myPage->path); ?>">
            <input type="hidden" name="form_type" value="signup">
            <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
            <input type="hidden" name="captchaHoney" value="" class="hide">

            <h4 class="mb-3"><?php echo HtmlUtils::escape($siteContext->texts['I_SIGN_UP'] ?? ''); ?></h4>

            <div class="form-group mb-3">
                <input type="text" class="form-control" name="firstname"
                       value="<?php echo htmlspecialchars($signupForm->firstname ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="<?php echo HtmlUtils::escape($siteContext->texts['FIRSTNAME'] ?? ''); ?> *">
                <?php if(!empty($field_notice['firstname'])){ ?>
                    <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['firstname']); ?></div>
                <?php } else { ?>
                    <div class="field-notice" rel="firstname"></div>
                <?php } ?>
            </div>

            <div class="form-group mb-3">
                <input type="text" class="form-control" name="lastname"
                       value="<?php echo htmlspecialchars($signupForm->lastname ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="<?php echo HtmlUtils::escape($siteContext->texts['LASTNAME'] ?? ''); ?> *">
                <?php if(!empty($field_notice['lastname'])){ ?>
                    <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['lastname']); ?></div>
                <?php } else { ?>
                    <div class="field-notice" rel="lastname"></div>
                <?php } ?>
            </div>

            <div class="form-group mb-3">
                <input type="text" class="form-control" name="company"
                       value="<?php echo htmlspecialchars($signupForm->company ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="<?php echo HtmlUtils::escape($siteContext->text('COMPANY', ['fr' => 'Société', 'en' => 'Company'])); ?>">
                <?php if(!empty($field_notice['company'])){ ?>
                    <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['company']); ?></div>
                <?php } else { ?>
                    <div class="field-notice" rel="company"></div>
                <?php } ?>
            </div>

            <div class="form-group mb-3">
                <input type="text" class="form-control" name="email"
                       value="<?php echo htmlspecialchars($signupForm->email ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="<?php echo HtmlUtils::escape($siteContext->texts['EMAIL'] ?? ''); ?> *">
                <?php if(!empty($field_notice['email'])){ ?>
                    <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['email']); ?></div>
                <?php } else { ?>
                    <div class="field-notice" rel="email"></div>
                <?php } ?>
            </div>

            <div class="mb-3 row">
                <div class="col-md-6">
                    <div class="input-group">
                        <input type="password" class="form-control pr-password" value="" name="password" placeholder="<?php echo HtmlUtils::escape($siteContext->texts['PASSWORD'] ?? ''); ?> *">
                        <span class="input-group-text toggle-password"></span>
                    </div>
                    <?php if(!empty($field_notice['password'])){ ?>
                        <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['password']); ?></div>
                    <?php } else { ?>
                        <div class="field-notice text-danger" rel="password"></div>
                        <div class="form-text"><?php echo HtmlUtils::escape($siteContext->text('PASSWORD_MIN_LENGTH', AccountFormValidator::PASSWORD_RULE)); ?></div>
                    <?php } ?>
                </div>
                <div class="col-md-6">
                    <input class="form-control" type="password" value="" name="password2" placeholder="<?php echo HtmlUtils::escape($siteContext->text('CONFIRM_PASSWORD', ['fr' => 'Confirmer le mot de passe', 'en' => 'Confirm password'])); ?> *">
                    <?php if(!empty($field_notice['password2'])){ ?>
                        <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['password2']); ?></div>
                    <?php } ?>
                </div>
            </div>

            <div class="form-group mb-3">
                <input class="form-check-input" type="checkbox"
                       name="privacy_agreement" value="1"
                       <?php if(!empty($signupForm->privacy_agreement)) echo 'checked'; ?>>
                <?php echo HtmlUtils::sanitizeRichText($siteContext->texts['PRIVACY_POLICY_AGREEMENT'] ?? ''); ?>
                <?php if(!empty($field_notice['privacy_agreement'])){ ?>
                    <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['privacy_agreement']); ?></div>
                <?php } else { ?>
                    <div class="field-notice" rel="privacy_agreement"></div>
                <?php } ?>
            </div>

            <input type="hidden" id="g-recaptcha-response" name="g-recaptcha-response">
            <?php if(!empty($field_notice['captcha'])){ ?>
                <div class="field-notice text-danger mb-3"><?php echo HtmlUtils::escape($field_notice['captcha']); ?></div>
            <?php } ?>

            <div class="text-center">
                <button type="submit" class="btn btn-primary" name="signup" value="1">
                    <?php echo HtmlUtils::escape($siteContext->text('SIGN_UP', ['fr' => 'Inscription', 'en' => 'Sign up'])); ?>
                </button>
            </div>

        </form>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const showForgot = document.getElementById('show-forgot-password');
    const hideForgot = document.getElementById('hide-forgot-password');
    const loginBlock = document.getElementById('login-block');
    const forgotBlock = document.getElementById('forgot-password-block');

    if (showForgot && loginBlock && forgotBlock) {
        showForgot.addEventListener('click', function (e) {
            e.preventDefault();
            loginBlock.style.display = 'none';
            forgotBlock.style.display = 'block';
        });
    }

    if (hideForgot && loginBlock && forgotBlock) {
        hideForgot.addEventListener('click', function (e) {
            e.preventDefault();
            forgotBlock.style.display = 'none';
            loginBlock.style.display = 'block';
        });
    }
});
</script>
<?php if(!empty($field_notice['forgot_email'])){ ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const loginBlock = document.getElementById('login-block');
    const forgotBlock = document.getElementById('forgot-password-block');

    if (loginBlock && forgotBlock) {
        loginBlock.style.display = 'none';
        forgotBlock.style.display = 'block';
    }
});
</script>
<?php } ?>
