<?php

namespace DevCarl\Services;

use DevCarl\Admin\Models\SettingsModel;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Utils\UrlUtils;
use League\OAuth2\Client\Provider\GenericProvider;

class OAuthCallback
{
    private $pms_db;

    public function __construct($db)
    {
        $this->pms_db = $db;
    }

    public function handle()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        header('Cache-Control: no-store, private');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');

        if (
            !AuthHandler::validateAdminSession($this->pms_db)
            || ($_SESSION['user']['type'] ?? '') !== 'administrator'
        ) {
            http_response_code(403);
            exit('Access denied');
        }
        if (!class_exists(GenericProvider::class)) {
            http_response_code(503);
            exit('OAuth support is not installed');
        }

        $requiredConstants = [
            'PMS_OAUTH_CLIENT_ID',
            'PMS_OAUTH_CLIENT_SECRET',
            'PMS_OAUTH_REDIRECT_URI',
            'PMS_OAUTH_TENANT_ID'
        ];
        foreach ($requiredConstants as $constant) {
            if (!defined($constant) || trim((string) constant($constant)) === '') {
                http_response_code(503);
                exit('OAuth is not configured');
            }
        }

        $tenantId = trim((string) PMS_OAUTH_TENANT_ID);
        if (!preg_match('/^[a-z0-9.-]{1,255}$/i', $tenantId)) {
            http_response_code(503);
            exit('OAuth is not configured');
        }

        $provider = new GenericProvider([
            'clientId'                => PMS_OAUTH_CLIENT_ID,
            'clientSecret'            => PMS_OAUTH_CLIENT_SECRET,
            'redirectUri'             => PMS_OAUTH_REDIRECT_URI,
            'urlAuthorize'            => 'https://login.microsoftonline.com/' . $tenantId . '/oauth2/v2.0/authorize',
            'urlAccessToken'          => 'https://login.microsoftonline.com/' . $tenantId . '/oauth2/v2.0/token',
            'urlResourceOwnerDetails' => '',
        ]);

        $scope = 'offline_access https://outlook.office.com/SMTP.Send';

        $code = isset($_GET['code']) && is_string($_GET['code']) ? trim($_GET['code']) : '';
        if ($code === '') {
            $authorizationUrl = $provider->getAuthorizationUrl([
                'scope' => $scope,
            ]);

            $_SESSION['oauth2state'] = $provider->getState();

            header('Location: ' . $authorizationUrl);
            exit;
        }

        if (
            !isset($_GET['state']) ||
            !is_string($_GET['state']) ||
            empty($_SESSION['oauth2state']) ||
            !is_string($_SESSION['oauth2state']) ||
            !hash_equals($_SESSION['oauth2state'], $_GET['state'])
        ) {
            unset($_SESSION['oauth2state']);
            http_response_code(400);
            exit('Invalid OAuth state');
        }

        unset($_SESSION['oauth2state']);
        if (strlen($code) > 4096) {
            http_response_code(400);
            exit('Invalid OAuth response');
        }

        try {
            $token = $provider->getAccessToken('authorization_code', [
                'code' => $code,
            ]);

            $refreshToken = $token->getRefreshToken();
            if (!is_string($refreshToken) || $refreshToken === '' || strlen($refreshToken) > 16384) {
                throw new \RuntimeException('The provider did not return a usable refresh token.');
            }

            $settings = new SettingsModel($this->pms_db);
            if (!$settings->updateOAuthRefreshToken($refreshToken)) {
                throw new \RuntimeException('Unable to persist the refresh token.');
            }

            $_SESSION['msg_success'][] = 'OAuth authorization completed successfully.';
            UrlUtils::redirectLocal(DOCBASE . PMS_ADMIN_FOLDER . '/module=settings#email_settings');

        } catch (\Throwable $e) {
            error_log('OAuth callback failed (' . get_class($e) . ').');
            http_response_code(500);
            exit('OAuth authorization failed');
        }
    }
}
