<?php

namespace DevCarl\Controllers;

use DevCarl\Models\DTO\SignupForm;
use DevCarl\Common\Utils\MailUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Models\UsersModel;
use DevCarl\Services\SiteContext;
use DevCarl\Services\AccountFormValidator;
use DevCarl\Common\Core\Extensions\Hooks;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Services\RecaptchaVerifier;

class SignupController extends PageController
{
    protected $usersModel;

    public function __construct($db)
    {
        parent::__construct($db);
        $this->usersModel = new UsersModel($db);
    }

    public function view($myPage, $autoRender = true)
    {
        if (isset($_GET['token']) || isset($_GET['reset_token'])) {
            header('Cache-Control: no-store, private');
            header('Referrer-Policy: no-referrer');
        }
        parent::view($myPage, false);

        $this->viewData['signupForm'] = $this->viewData['signupForm'] ?? new SignupForm();
        if (($_GET['account_deleted'] ?? '') === '1' && !AuthHandler::isAuthenticated()) {
            $this->viewData['signupForm']->success_msg = SiteContext::get()->text('ACCOUNT_DELETED', ['fr' => 'Votre compte a été supprimé.', 'en' => 'Your account has been deleted.']);
        }

        // Handle confirmation token on GET
        $this->handleConfirmationToken($this->viewData['signupForm']);

        // Handle reset token on GET
        $this->handleResetPasswordToken($this->viewData['signupForm']);

        $this->viewData = array_merge($this->viewData, [
            'field_notice' => $this->viewData['signupForm']->field_notice,
            'msg_error' => $this->viewData['signupForm']->error_msg,
            'msg_success' => $this->viewData['signupForm']->success_msg,
        ]);

        if ($autoRender) {
            $this->render($myPage->getPageTemplate());
        }
    }

    public function submitForm()
    {
        $siteContext = SiteContext::get();
        $dto = new SignupForm($_POST);
        $formType = $dto->form_type;
        $validator = new AccountFormValidator($siteContext->texts);
        $clientKey = UrlUtils::clientIp() ?: 'unknown';

        if (!Csrf::verifyToken('post')) {
            $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
            $this->viewData['signupForm'] = $dto;
            $this->view($siteContext->currentPage);
            return;
        }

        if ($dto->captchaHoney !== '') {
            RateLimiter::hit('site-form-abuse:' . $clientKey, 3600);
            $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
            $this->viewData['signupForm'] = $dto;
            $this->view($siteContext->currentPage);
            return;
        }

        // Verify Google reCAPTCHA if configured
        if ($formType === 'signup' && PMS_CAPTCHA_PKEY !== '' && PMS_CAPTCHA_SKEY !== '') {
            $recaptcha_token = $dto->recaptchaToken;

            if ($recaptcha_token === '') {
                $dto->field_notice['captcha'] = $siteContext->text('INVALID_RECAPTCHA', ['fr' => 'La vérification anti-robot a échoué. Merci de réessayer.', 'en' => 'The anti-robot check failed. Please try again.']);
            } else {
                $recaptcha_data = RecaptchaVerifier::verify(
                    $recaptcha_token,
                    UrlUtils::clientIp()
                );

                if (
                    empty($recaptcha_data->success)
                    || !isset($recaptcha_data->score)
                    || (float) $recaptcha_data->score < 0.7
                ) {
                    $dto->field_notice['captcha'] = $siteContext->text('INVALID_RECAPTCHA', ['fr' => 'La vérification anti-robot a échoué. Merci de réessayer.', 'en' => 'The anti-robot check failed. Please try again.']);
                }
            }
        }

        if ($formType === 'logout') {
            $this->logout($siteContext->currentPage->path);
        }

        // The public demo sends no e-mail to the addresses its visitors type.
        if (in_array($formType, ['signup', 'forgot_password', 'delete_account'], true) && defined('PMS_DEMO') && PMS_DEMO == 1) {
            $dto->error_msg = $siteContext->text('DEMO_DISABLED', ['fr' => 'Cette action n’est pas disponible sur la démo.', 'en' => 'This action is not available in the demo.']);
            $this->viewData['signupForm'] = $dto;
            $this->view($siteContext->currentPage);
            return;
        }

        if ($formType === 'delete_account') {
            $this->deleteAccount($dto);
            $this->viewData['signupForm'] = $dto;
            $this->view($siteContext->currentPage);
            return;
        }

        if ($formType === 'signup') {

            $signupRateKey = 'signup:' . $clientKey;
            if (RateLimiter::tooManyAttempts($signupRateKey, 5, 3600)) {
                $dto->error_msg = $siteContext->text('TOO_MANY_SIGNUPS', ['fr' => 'Trop d’inscriptions depuis votre connexion. Réessayez dans une heure.', 'en' => 'Too many sign-ups from your connection. Please try again in an hour.']);
                $this->viewData['signupForm'] = $dto;
                $this->view($siteContext->currentPage);
                return;
            }

            $dto->field_notice = array_merge($dto->field_notice, $validator->validateSignup($dto));

            if (empty($dto->field_notice)) {
                RateLimiter::hit($signupRateKey, 3600);

                $token = bin2hex(random_bytes(32));
                // Pay the password-hashing cost for every valid submission so
                // the account-existence branch does not create a cheap timing oracle.
                $passwordHash = password_hash($dto->password, PASSWORD_DEFAULT);
                $confirmationUser = null;
                $existingUser = $this->usersModel->getUserByEmail($dto->email);

                if ($existingUser) {
                    // Keep the response indistinguishable for existing and new
                    // addresses. Pending public accounts may request a fresh link.
                    if (
                        ($existingUser['type'] ?? '') === 'registered'
                        && (int) ($existingUser['checked'] ?? 0) === 0
                        && $this->usersModel->setConfirmationToken(
                            (int) $existingUser['id'],
                            $token,
                            time() + 86400
                        )
                    ) {
                        $confirmationUser = $existingUser;
                    }
                } else {
                    $profile = [
                        'firstname' => $dto->firstname,
                        'lastname' => $dto->lastname,
                        'company' => $dto->company,
                        'email' => $dto->email
                    ];

                    if ($this->usersModel->createPendingRegisteredUser(
                        $profile,
                        $passwordHash,
                        $token,
                        time() + 86400
                    )) {
                        $confirmationUser = $profile;
                    } else {
                        $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
                    }
                }

                if ($confirmationUser) {
                    $confirmPath = $siteContext->currentPage->path . '?token=' . $token;
                    $mail = MailUtils::getMail($this->pms_db, 'SIGNUP_CONFIRMATION', [
                        '{name}' => htmlspecialchars((string) ($confirmationUser['firstname'] ?? ''), ENT_QUOTES, 'UTF-8'),
                        '{site_url}' => htmlspecialchars(UrlUtils::getUrl(true), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                        '{confirm_url}' => htmlspecialchars(UrlUtils::getUrl(true) . $confirmPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    ]);

                    if (
                        $mail === false
                        || !MailUtils::sendMail(
                            (string) $confirmationUser['email'],
                            (string) ($confirmationUser['firstname'] ?? ''),
                            $mail['subject'],
                            $mail['content']
                        )
                    ) {
                        error_log('Signup confirmation email could not be delivered.');
                    }
                }
                if ($dto->error_msg === '') {
                    $dto->success_msg = $siteContext->texts['SIGNUP_SUCCESS_MSG'];
                    $dto->reset();
                }
            } else {
                $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
            }
        }

        if ($formType === 'login') {
            $loginRateKey = 'site-login:' . $clientKey . ':' . mb_strtolower($dto->login_email, 'UTF-8');
            if (RateLimiter::tooManyAttempts($loginRateKey, 10, 900)) {
                $dto->error_msg = $siteContext->texts['INVALID_CREDENTIALS'];
                $this->viewData['signupForm'] = $dto;
                $this->view($siteContext->currentPage);
                return;
            }

            $user = $this->usersModel->validateLogin($dto->login_email, $dto->login_password);

            if ($user && (int)$user['checked'] === 1) {
                RateLimiter::clear($loginRateKey);
                AuthHandler::login($user);
                UrlUtils::redirectLocal($siteContext->currentPage->path);
            } else {
                RateLimiter::hit($loginRateKey, 900);
                $dto->error_msg = $siteContext->texts['INVALID_CREDENTIALS'];
            }
        }

        if ($formType === 'forgot_password') {

            $resetRateKey = 'site-reset:' . $clientKey;

            $dto->field_notice = array_merge(
                $dto->field_notice,
                $validator->validateForgotPassword($dto)
            );
            if (!empty($dto->field_notice)) {
                $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
            } elseif (RateLimiter::tooManyAttempts($resetRateKey, 5, 900)) {
                $dto->success_msg = $siteContext->texts['RESET_LINK_SENT'];
            } else {

                RateLimiter::hit($resetRateKey, 900);

                $user = $this->usersModel->getUserByEmail($dto->forgot_email);

                if ($user && ($user['type'] ?? '') === 'registered') {
                    $token = bin2hex(random_bytes(32));
                    $expire = time() + 3600;

                    $this->usersModel->setResetToken($user['id'], $token, $expire);

                    $resetPath = $siteContext->currentPage->path . '?reset_token=' . $token;

                    $mail = MailUtils::getMail($this->pms_db, 'RESET_PASSWORD_REQUEST', [
                        '{name}' => htmlspecialchars($user['firstname'], ENT_QUOTES, 'UTF-8'),
                        '{site_url}' => htmlspecialchars(UrlUtils::getUrl(true), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                        '{reset_url}' => htmlspecialchars(UrlUtils::getUrl(true) . $resetPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    ]);

                    if ($mail !== false) {
                        MailUtils::sendMail($user['email'], $user['firstname'], $mail['subject'], $mail['content']);
                    }
                }

                $dto->success_msg = $siteContext->texts['RESET_LINK_SENT'];
            }
        }

        if ($formType === 'reset_password') {

            if (empty($dto->reset_token)) {
                $dto->error_msg = $siteContext->texts['INVALID_RESET_LINK'];
                $dto->reset_mode = true;
            } else {

                $dto->field_notice = array_merge(
                    $dto->field_notice,
                    $validator->validateResetPassword($dto)
                );

                $user = $this->usersModel->getUserByResetToken($dto->reset_token);

                if (
                    !$user
                    || ($user['type'] ?? '') !== 'registered'
                    || empty($user['reset_expire'])
                    || (int) $user['reset_expire'] < time()
                ) {
                    $dto->error_msg = $siteContext->texts['INVALID_RESET_LINK'];
                    $dto->reset_mode = true;
                } elseif (!empty($dto->field_notice)) {
                    $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
                    $dto->reset_mode = true;
                } else {
                    if ($this->usersModel->consumeResetToken(
                        $dto->reset_token,
                        password_hash($dto->new_password, PASSWORD_DEFAULT),
                        ['registered']
                    )) {
                        $dto->success_msg = $siteContext->texts['PASSWORD_RESET_SUCCESS'];
                        $dto->reset();
                    } else {
                        $dto->error_msg = $siteContext->texts['INVALID_RESET_LINK'];
                    }
                }
            }
        }

        $this->viewData['signupForm'] = $dto;
        $this->view($siteContext->currentPage);
    }

    /**
     * Right to erasure: a customer deletes his account after typing his
     * password. The extensions first delete what they keep for it (hook
     * account.deleting); what the law requires to keep, such as bookings and
     * invoices, stays without link to the account.
     */
    private function deleteAccount(SignupForm $dto)
    {
        $siteContext = SiteContext::get();
        $user = $_SESSION['user'] ?? [];
        $userId = (int) ($user['id'] ?? 0);
        if (!AuthHandler::isAuthenticated() || $userId <= 0 || ($user['type'] ?? '') !== 'registered') {
            $dto->error_msg = $siteContext->texts['FORM_ERRORS'] ?? '';
            return;
        }
        $rateKey = 'account-delete:' . $userId;
        if (RateLimiter::tooManyAttempts($rateKey, 5, 900)) {
            $dto->error_msg = $siteContext->texts['INVALID_CREDENTIALS'] ?? '';
            return;
        }
        if (!$dto->delete_confirm || !$this->usersModel->verifyPassword($userId, $dto->delete_password)) {
            RateLimiter::hit($rateKey, 900);
            $dto->error_msg = $siteContext->text('DELETE_ACCOUNT_ERROR', ['fr' => 'Cochez la confirmation et tapez votre mot de passe.', 'en' => 'Tick the confirmation and type your password.']);
            return;
        }

        Hooks::dispatch('account.deleting', $userId);
        if (!$this->usersModel->deleteRegisteredUser($userId)) {
            $dto->error_msg = $siteContext->texts['FORM_ERRORS'] ?? '';
            return;
        }
        RateLimiter::clear($rateKey);
        AuthHandler::logout();
        UrlUtils::redirectLocal($siteContext->currentPage->path . '?account_deleted=1');
    }

    public function logout($redirectUrl = null)
    {
        AuthHandler::logout();

        UrlUtils::redirectLocal($redirectUrl ?: DOCBASE);
    }

    private function handleConfirmationToken(SignupForm $dto)
    {
        $siteContext = SiteContext::get();

        if (!isset($_GET['token']) || !is_string($_GET['token']) || $_GET['token'] === '') {
            return;
        }

        $token = trim($_GET['token']);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            $dto->error_msg = $siteContext->text('INVALID_CONFIRMATION_LINK', ['fr' => 'Ce lien de confirmation n’est plus valable. Inscrivez-vous de nouveau pour en recevoir un autre.', 'en' => 'This confirmation link is no longer valid. Sign up again to receive a new one.']);
            return;
        }
        if ($this->usersModel->consumeConfirmationToken($token)) {
            $dto->success_msg = $siteContext->texts['EMAIL_CONFIRM_SUCCESS'];
        } else {
            $dto->error_msg = $siteContext->text('INVALID_CONFIRMATION_LINK', ['fr' => 'Ce lien de confirmation n’est plus valable. Inscrivez-vous de nouveau pour en recevoir un autre.', 'en' => 'This confirmation link is no longer valid. Sign up again to receive a new one.']);
        }
    }

    private function handleResetPasswordToken(SignupForm $dto)
    {
        $siteContext = SiteContext::get();

        if (!isset($_GET['reset_token']) || !is_string($_GET['reset_token']) || $_GET['reset_token'] === '') {
            return;
        }

        $token = trim($_GET['reset_token']);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            $dto->error_msg = $siteContext->texts['INVALID_RESET_LINK'];
            return;
        }
        $user = $this->usersModel->getUserByResetToken($token);

        if (
            $user
            && ($user['type'] ?? '') === 'registered'
            && !empty($user['reset_expire'])
            && (int) $user['reset_expire'] > time()
        ) {
            $dto->reset_mode = true;
            $dto->reset_token = $token;
        } else {
            $dto->error_msg = $siteContext->texts['INVALID_RESET_LINK'];
        }
    }
}
