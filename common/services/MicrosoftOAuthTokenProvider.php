<?php

namespace DevCarl\Common\Services;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\OAuthTokenProvider;

/**
 * PHPMailer OAuth provider that persists Microsoft refresh-token rotation.
 */
class MicrosoftOAuthTokenProvider implements OAuthTokenProvider
{
    private object $provider;
    private $oauthToken;
    private string $oauthUserEmail;
    private string $oauthRefreshToken;
    private \Closure $refreshTokenPersister;

    public function __construct(
        object $provider,
        string $userName,
        string $refreshToken,
        callable $refreshTokenPersister
    ) {
        $this->provider = $provider;
        $this->oauthUserEmail = $userName;
        $this->oauthRefreshToken = $refreshToken;
        $this->refreshTokenPersister = \Closure::fromCallable($refreshTokenPersister);
    }

    /**
     * Generate the XOAUTH2 value expected by PHPMailer.
     */
    public function getOauth64()
    {
        if ($this->oauthToken === null || $this->oauthToken->hasExpired()) {
            $this->oauthToken = $this->requestAccessToken();
        }

        return base64_encode(
            'user=' . $this->oauthUserEmail
            . "\001auth=Bearer " . (string) $this->oauthToken
            . "\001\001"
        );
    }

    /**
     * Request an access token and retain any rotated refresh token.
     */
    private function requestAccessToken(): object
    {
        try {
            $token = $this->provider->getAccessToken(
                'refresh_token',
                ['refresh_token' => $this->oauthRefreshToken]
            );
        } catch (\Throwable $exception) {
            if ($this->isInvalidGrant($exception)) {
                throw new PHPMailerException(
                    'Microsoft OAuth authorization is no longer valid (invalid_grant); '
                    . 'administrator reauthorization may be required.'
                );
            }

            throw new PHPMailerException(
                'Microsoft OAuth token refresh failed; check the OAuth and SMTP configuration.'
            );
        }

        if (!is_object($token) || !method_exists($token, 'hasExpired') || !method_exists($token, '__toString')) {
            throw new PHPMailerException('Microsoft OAuth returned an unusable access token.');
        }

        $newRefreshToken = method_exists($token, 'getRefreshToken')
            ? $token->getRefreshToken()
            : null;

        if (!is_string($newRefreshToken) || $newRefreshToken === '') {
            return $token;
        }
        if ($newRefreshToken === $this->oauthRefreshToken) {
            return $token;
        }
        if (strlen($newRefreshToken) > 16384) {
            throw new PHPMailerException('Microsoft OAuth returned an unusable refresh token.');
        }

        try {
            $persisted = ($this->refreshTokenPersister)($newRefreshToken);
        } catch (\Throwable $exception) {
            $persisted = false;
        }

        if ($persisted !== true) {
            throw new PHPMailerException(
                'Microsoft OAuth renewed its credentials, but the refresh token could not be persisted.'
            );
        }

        // The constant remains unchanged until the next request; this instance uses the rotated token immediately.
        $this->oauthRefreshToken = $newRefreshToken;

        return $token;
    }

    /**
     * Detect the provider error without exposing its response or exception message.
     */
    private function isInvalidGrant(\Throwable $exception): bool
    {
        $providerError = '';

        if (method_exists($exception, 'getResponseBody')) {
            try {
                $responseBody = $exception->getResponseBody();
                if (is_array($responseBody)) {
                    $providerError = (string) ($responseBody['error'] ?? '');
                } elseif (is_string($responseBody)) {
                    $decoded = json_decode($responseBody, true);
                    if (is_array($decoded)) {
                        $providerError = (string) ($decoded['error'] ?? '');
                    }
                }
            } catch (\Throwable $ignored) {
                $providerError = '';
            }
        }

        return strcasecmp(trim($providerError), 'invalid_grant') === 0
            || stripos($exception->getMessage(), 'invalid_grant') !== false;
    }
}
