<?php
//-----------------------------------
// CSS / JS used in this model

use DevCarl\Core\Services\AssetsManager;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

AssetsManager::addCss(DOCBASE . 'common/js/plugins/validate-password/css/jquery.validate-password.css');
AssetsManager::addJs(DOCBASE . 'common/js/plugins/validate-password/js/jquery.validate-password.min.js');

//----------------------------------- ?>

<section id="page">
    
    <?php require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false); ?>
    
    <?php $myPage->renderWidgets('main_before'); ?>

    <div class="content section-padding">
        <div class="container">

        <?php
        if (!AuthHandler::isAuthenticated()) {

            if (!empty($signupForm->reset_mode) && !empty($signupForm->reset_token)) {
                require __DIR__ . '/partials/reset_password_form.php';
            } else {
                require __DIR__ . '/partials/signup_form.php';
            }

        } else { ?>
            <form method="post" action="<?php echo HtmlUtils::url($myPage->path); ?>">
                <input type="hidden" name="form_type" value="logout">
                <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                <button type="submit" class="btn btn-secondary float-end">
                    <?php echo HtmlUtils::escape($siteContext->texts['LOG_OUT'] ?? ''); ?>
                </button>
            </form>
            <?php if (!empty($msg_error)) { ?>
                <div class="alert alert-danger clearfix"><?php echo HtmlUtils::escape($msg_error); ?></div>
            <?php } ?>
            <?php
            DevCarl\Common\Core\Extensions\Hooks::dispatch('front.account', $myPage, $siteContext);
            $myPage->renderWidgets('main_restricted');
            // Right to erasure: a customer deletes his account himself.
            if ((($_SESSION['user']['type'] ?? '') === 'registered')) {
                require __DIR__ . '/partials/delete_account_form.php';
            }
        } ?>
    </div>
</section>
