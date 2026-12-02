<?php

namespace DevCarl\Common\Services;

class Csrf
{
    private const TOKEN_BYTES = 32;

    /**
     * Generate and retrieve a CSRF token.
     * If the token does not exist in the session, a new one is generated.
     *
     * @return string The generated or existing CSRF token.
     */
    public static function generateToken()
    {
        self::ensureSession();

        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(self::TOKEN_BYTES));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Verify the CSRF token sent via a form.
     *
     * @param string $type The type of request ('post' or 'get') to check.
     * @return bool Returns true if the token is valid, false otherwise.
     */
    public static function verifyToken($type)
    {
        self::ensureSession();
        $type = strtolower((string) $type);

        if ($type === 'post') {
            $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? false);
        } elseif ($type === 'get') {
            $token = $_GET['csrf_token'] ?? false;
        } else {
            $token = false;
        }

        return is_string($token)
            && isset($_SESSION['csrf_token'])
            && is_string($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * Invalidate the CSRF token, typically after successful validation or session expiration.
     */
    public static function invalidateToken()
    {
        unset($_SESSION['csrf_token']);
    }

    /**
     * Rotate the token after a change of authentication state.
     */
    public static function rotateToken()
    {
        self::invalidateToken();
        return self::generateToken();
    }

    private static function ensureSession()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
}
