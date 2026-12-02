<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Common\Core\Extensions\BundledExtensions;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Models\UsersModel;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Utils\MailUtils;

class LoginController extends Controller
{
    protected $usersModel;

    public function __construct($db)
    {
        parent::__construct($db);
        $this->usersModel = new UsersModel($db);
    }

    /**
     * Display the login page.
     *
     */
    public function index($action, $display)
    {
        $returnTo = $this->normalizeReturnTo($_POST['return_to'] ?? $_GET['return_to'] ?? '');
        $display = in_array($display, ['login', 'reset', 'reset_password'], true) ? $display : 'login';
        if ($display === 'reset_password') {
            header('Referrer-Policy: no-referrer');
        }

        // Action to perform
        if ($action == 'login' && isset($_POST['login'])) $this->login();
        if ($action == 'reset' && isset($_POST['email'])) $this->reset();
        if ($action == 'reset_password' && isset($_POST['reset_password'])) {
            $display = $this->resetPassword() ? 'login' : 'reset_password';
        }
        if ($action === 'logout') {
            if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
                http_response_code(405);
                header('Allow: POST');
                exit('Method Not Allowed');
            }
            $this->logout();
        }

        // Redirection to dashboard if already logged 
        if (AuthHandler::isAdmin()) {
            header('Location: ' . $this->adminDestination($returnTo));
            exit;
        }

        // Sent here from the administration, with an account of the site that has no access to it.
        if (($_GET['no_access'] ?? '') === '1' && AuthHandler::isAuthenticated() && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
            $_SESSION['msg_error'][] = sprintf($this->adminContext->texts['ADMIN_NO_ACCESS'] ?? 'The account %s has no access to the administration: sign in with an account of the administration.',
                (string) ($_SESSION['user']['login'] ?? ''));
        }

        $this->viewData['csrf_token'] = Csrf::generateToken();
        $this->viewData['display'] = $display;
        $this->viewData['reset_token'] = '';
        $this->viewData['return_to'] = $returnTo;

        if ($display === 'reset_password') {
            $rawToken = $_GET['reset_token'] ?? $_POST['reset_token'] ?? '';
            $token = is_string($rawToken) ? trim($rawToken) : '';
            $user = preg_match('/^[a-f0-9]{64}$/', $token)
                ? $this->usersModel->getUserByResetToken($token)
                : false;
            if (
                !$user
                || empty($user['reset_expire'])
                || (int) $user['reset_expire'] < time()
                || !in_array($user['type'] ?? '', AuthHandler::adminRoles(), true)
            ) {
                $_SESSION['msg_error'][] = $this->adminContext->texts['INVALID_RESET_LINK'];
                $this->viewData['display'] = 'reset';
            } else {
                $this->viewData['reset_token'] = $token;
            }
        }

        $this->render('login', 'system');
    }

    /**
     * Handle the login form submission.
     *
     */
    public function login()
    {
        if (Csrf::verifyToken('post')) {
            $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $username = mb_substr($username, 0, 255, 'UTF-8');
            $password = mb_substr($password, 0, 1025, 'UTF-8');
            $ipKey = 'admin-login-ip:' . (UrlUtils::clientIp() ?: 'unknown');
            $accountKey = $ipKey . ':' . mb_strtolower($username, 'UTF-8');

            if (
                RateLimiter::tooManyAttempts($ipKey, 30, 900)
                || RateLimiter::tooManyAttempts($accountKey, 10, 900)
            ) {
                $_SESSION['msg_error'][] = $this->adminContext->texts['LOGIN_FAILED'];
                return;
            }

            $user = $this->usersModel->validateLogin($username, $password);
            
            if ($user
                && (int) ($user['checked'] ?? 0) === 1
                && in_array($user['type'] ?? '', AuthHandler::adminRoles(), true)
            ) {
                RateLimiter::clear($accountKey);
                AuthHandler::login($user);
                // At the first login after the installation: the extensions shipped with the site.
                if (($user['type'] ?? '') === 'administrator') {
                    $this->enableBundledExtensions();
                }
                $returnTo = $this->normalizeReturnTo($_POST['return_to'] ?? '');
                header('Location: ' . $this->adminDestination($returnTo));
                exit;
            } else {
                RateLimiter::hit($ipKey, 900);
                RateLimiter::hit($accountKey, 900);
                $_SESSION['msg_error'][] = $this->adminContext->texts['LOGIN_FAILED'];
            }
        } else {
            $_SESSION['msg_error'][] = $this->adminContext->texts['BAD_TOKEN2'];
        }
    }

    /**
     * The extensions shipped with the site, noted by the installer, enabled once, as the
     * Enable button of the Extensions page does.
     */
    private function enableBundledExtensions()
    {
        $manager = new ExtensionManager($this->pms_db);
        $results = BundledExtensions::enablePending($this->pms_db, $manager);
        if ($results === []) {
            return;
        }
        $titles = [];
        foreach ($manager->listExtensions() as $name => $extension) {
            $titles[$name] = $extension['manifest'] ? $extension['manifest']->title : $name;
        }
        foreach ($results as $name => $reason) {
            $texts = $this->adminContext->texts;
            if ($reason === null) {
                $_SESSION['msg_success'][] = sprintf($texts['EXTENSION_BUNDLED_ENABLED'] ?? '%s, shipped with the site, is enabled.', $titles[$name] ?? $name);
            } else {
                $_SESSION['msg_error'][] = sprintf($texts['EXTENSION_BUNDLED_FAILED'] ?? '%s, shipped with the site, could not be enabled: the Extensions page tells why.', $titles[$name] ?? $name);
            }
        }
    }

    /**
     * Handle the reset form submission.
     *
     */
    public function reset()
    {
        if (!Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $this->adminContext->texts['BAD_TOKEN2'];
            return;
        }

        $rawEmail = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $email = filter_var($rawEmail, FILTER_VALIDATE_EMAIL);
        if ($email === false) {
            $_SESSION['msg_success'][] = $this->adminContext->texts['RESET_LINK_SENT'];
            return;
        }

        $resetRateKey = 'admin-reset:' . (UrlUtils::clientIp() ?: 'unknown');
        if (RateLimiter::tooManyAttempts($resetRateKey, 5, 900)) {
            $_SESSION['msg_success'][] = $this->adminContext->texts['RESET_LINK_SENT'];
            return;
        }
        RateLimiter::hit($resetRateKey, 900);

        $user = $this->usersModel->getUserByEmail($email);
        
        if ($user && in_array($user['type'] ?? '', AuthHandler::adminRoles(), true)) {
            $token = bin2hex(random_bytes(32));
            $this->usersModel->setResetToken((int) $user['id'], $token, time() + 3600);
            $resetPath = DOCBASE . PMS_ADMIN_FOLDER
                . '/module=login&display=reset_password&reset_token=' . $token;
            $resetUrl = UrlUtils::absolute($resetPath);
            
            $mail = MailUtils::getMail($this->pms_db, 'RESET_PASSWORD_REQUEST', [
                '{name}' => htmlspecialchars(trim($user['firstname'] . ' ' . $user['lastname']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                '{site_url}' => htmlspecialchars(UrlUtils::getUrl(true), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                '{reset_url}' => htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ]);

            if ($mail !== false) {
                MailUtils::sendMail($email, $user['firstname'], $mail['subject'], $mail['content']);
            }
        }
        $_SESSION['msg_success'][] = $this->adminContext->texts['RESET_LINK_SENT'];
    }

    private function resetPassword()
    {
        if (!Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $this->adminContext->texts['BAD_TOKEN2'];
            return false;
        }

        $token = is_string($_POST['reset_token'] ?? null) ? trim($_POST['reset_token']) : '';
        $password = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmation = is_string($_POST['new_password2'] ?? null) ? $_POST['new_password2'] : '';
        if (
            !preg_match('/^[a-f0-9]{64}$/', $token)
            || mb_strlen($password, 'UTF-8') < 12
            || mb_strlen($password, 'UTF-8') > 1024
            || $password !== $confirmation
        ) {
            $_SESSION['msg_error'][] = $this->adminContext->texts['FORM_ERRORS'];
            return false;
        }

        if (!$this->usersModel->consumeResetToken(
            $token,
            password_hash($password, PASSWORD_DEFAULT),
            AuthHandler::adminRoles()
        )) {
            $_SESSION['msg_error'][] = $this->adminContext->texts['INVALID_RESET_LINK'];
            return false;
        }

        $_SESSION['msg_success'][] = $this->adminContext->texts['PASSWORD_RESET_SUCCESS'];
        return true;
    }

    /**
     * Handle the logout action
     *
     */
    public function logout()
    {
        if (!Csrf::verifyToken('post')) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }
        AuthHandler::logout();
        header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=login');
        exit;
    }

    private function normalizeReturnTo($value)
    {
        $parameters = $this->decodeReturnTo($value);
        if ($parameters === null) {
            return '';
        }

        $module = $parameters['module'];
        $target = ['module' => strtolower($module)];
        foreach (['view', 'display'] as $key) {
            if (isset($parameters[$key])) {
                $target[$key] = strtolower($parameters[$key]);
            }
        }
        if (isset($parameters['id'])) {
            $target['id'] = (int) $parameters['id'];
        }

        $json = json_encode($target, JSON_UNESCAPED_SLASHES);
        return is_string($json)
            ? rtrim(strtr(base64_encode($json), '+/', '-_'), '=')
            : '';
    }

    private function decodeReturnTo($value)
    {
        if (!is_string($value)
            || $value === ''
            || strlen($value) > 500
            || !preg_match('/^[A-Za-z0-9_-]+$/', $value)
        ) {
            return null;
        }

        $padding = (4 - strlen($value) % 4) % 4;
        $json = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', $padding), true);
        $parameters = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($parameters) || array_diff(array_keys($parameters), ['module', 'view', 'id', 'display'])) {
            return null;
        }

        $module = $parameters['module'] ?? null;
        if (!is_string($module)
            || !preg_match('/^[a-z][a-z0-9_]*$/i', $module)
            || in_array(strtolower($module), ['login', 'setup'], true)
        ) {
            return null;
        }

        foreach (['view', 'display'] as $key) {
            if (isset($parameters[$key])) {
                if (!is_string($parameters[$key]) || !preg_match('/^[a-z][a-z0-9_]*$/i', $parameters[$key])) {
                    return null;
                }
            }
        }
        if (isset($parameters['id'])) {
            if (!is_scalar($parameters['id']) || !ctype_digit((string) $parameters['id']) || (int) $parameters['id'] <= 0) {
                return null;
            }
        }

        return $parameters;
    }

    private function adminDestination($returnTo)
    {
        $parameters = $this->decodeReturnTo($returnTo);
        $target = $parameters === null
            ? 'module=dashboard'
            : http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
        return DOCBASE . PMS_ADMIN_FOLDER . '/' . $target;
    }
}
