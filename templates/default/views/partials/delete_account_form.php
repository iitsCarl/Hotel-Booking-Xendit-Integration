<?php

use DevCarl\Common\Utils\HtmlUtils;

/**
 * Deletion of the account by the customer (right to erasure), confirmed by
 * his password. Folded, so that nobody deletes his account by mistake.
 */
$deleteText = static function (string $name, string $fr, string $en) use ($siteContext): string {
    return HtmlUtils::escape($siteContext->text($name, ['fr' => $fr, 'en' => $en]));
};
?>
<details class="account-delete mt-5">
    <summary><?php echo $deleteText('DELETE_ACCOUNT', 'Supprimer mon compte', 'Delete my account'); ?></summary>
    <form method="post" action="<?php echo HtmlUtils::url($myPage->path); ?>" class="account-delete__form mt-3">
        <input type="hidden" name="form_type" value="delete_account">
        <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
        <input type="hidden" name="captchaHoney" value="" class="hide">
        <p><?php echo $deleteText('DELETE_ACCOUNT_NOTICE', 'Votre compte et vos coordonnées sont effacés. Ce que la loi impose de garder, comme vos réservations et vos factures, est conservé sans lien avec un compte.', 'Your account and your details are erased. What the law requires to keep, such as your bookings and invoices, is kept without link to an account.'); ?></p>
        <div class="form-group mb-3">
            <label for="delete-password"><?php echo $deleteText('DELETE_ACCOUNT_PASSWORD', 'Votre mot de passe', 'Your password'); ?></label>
            <input type="password" class="form-control" id="delete-password" name="delete_password" autocomplete="current-password" required>
        </div>
        <div class="form-check mb-3">
            <input type="checkbox" class="form-check-input" id="delete-confirm" name="delete_confirm" value="1" required>
            <label class="form-check-label" for="delete-confirm"><?php echo $deleteText('DELETE_ACCOUNT_CONFIRM', 'Je veux supprimer définitivement mon compte.', 'I want to delete my account for good.'); ?></label>
        </div>
        <button type="submit" class="btn btn-outline-danger"><?php echo $deleteText('DELETE_ACCOUNT_BUTTON', 'Supprimer mon compte', 'Delete my account'); ?></button>
    </form>
</details>
