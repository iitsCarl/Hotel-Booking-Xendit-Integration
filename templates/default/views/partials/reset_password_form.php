<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Services\AccountFormValidator;

if(!empty($myPage->text)){ ?>
    <div class="clearfix mb20"><?php echo $myPage->text; ?></div>
<?php } ?>

<div class="row">
    <div class="col-sm-6 offset-sm-3">

        <?php if(!empty($msg_success)){ ?>
            <div class="alert alert-success"><?php echo HtmlUtils::escape($msg_success); ?></div>
        <?php } ?>
        <?php if(!empty($msg_error)){ ?>
            <div class="alert alert-danger"><?php echo HtmlUtils::escape($msg_error); ?></div>
        <?php } ?>

        <form method="post" action="<?php echo HtmlUtils::url($myPage->path); ?>">
            <input type="hidden" name="form_type" value="reset_password">
            <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
            <input type="hidden" name="reset_token" value="<?php echo HtmlUtils::escape($signupForm->reset_token ?? ''); ?>">
            <input type="hidden" name="captchaHoney" value="" class="hide">

            <h4 class="mb-3"><?php echo HtmlUtils::escape($siteContext->texts['RESET_PASSWORD'] ?? ''); ?></h4>

            <div class="mb-3">
                <div class="input-group">
                    <input type="password" class="form-control pr-password" name="new_password" placeholder="<?php echo HtmlUtils::escape($siteContext->texts['NEW_PASSWORD'] ?? ''); ?> *">
                    <span class="input-group-text toggle-password"></span>
                </div>
                <?php if(!empty($field_notice['new_password'])){ ?>
                    <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['new_password']); ?></div>
                <?php } else { ?>
                    <div class="form-text"><?php echo HtmlUtils::escape($siteContext->text('PASSWORD_MIN_LENGTH', AccountFormValidator::PASSWORD_RULE)); ?></div>
                <?php } ?>
            </div>

            <div class="mb-3">
                <input type="password" class="form-control" name="new_password2" placeholder="<?php echo HtmlUtils::escape($siteContext->texts['CONFIRM_PASSWORD'] ?? ''); ?> *">
                <?php if(!empty($field_notice['new_password2'])){ ?>
                    <div class="field-notice text-danger"><?php echo HtmlUtils::escape($field_notice['new_password2']); ?></div>
                <?php } ?>
            </div>

            <div class="text-center">
                <button type="submit" class="btn btn-primary">
                    <?php echo HtmlUtils::escape($siteContext->texts['RESET_PASSWORD'] ?? ''); ?>
                </button>
            </div>
        </form>

    </div>
</div>
