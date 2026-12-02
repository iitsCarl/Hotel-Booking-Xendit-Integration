<?php

namespace DevCarl\Common\Utils;

/**
 * Class AuthUtils
 * - getToken
 * - checkToken
 * - genPass
 * - verifyPassword, passwordNeedsRehash, wrapLegacyMd5
 */

class AuthUtils
{
    /**
     * Prefix of a password imported from an older site, whose hash was an
     * unsalted MD5: the MD5 is kept wrapped in password_hash() (never as it
     * was), and replaced by a hash of the password at the first login.
     */
    public const LEGACY_MD5_PREFIX = 'md5:';

    /**
     * Generates a unique token for a given name.
     *
     * @param string $name The name to associate with the token.
     * @return string The generated token.
     */
    public static function getToken($name)
    {
        $name = self::normalizeTokenName($name);
        $token = bin2hex(random_bytes(32));
        $_SESSION[$name . '_token'] = $token;
        $_SESSION[$name . '_token_time'] = time();
        return $token;
    }

    /**
     * Validates a CSRF token for a given request type.
     *
     * @param string $referer The referer URL to validate against.
     * @param string $name The name associated with the token.
     * @param string $type The request type ('post' or 'get').
     * @return bool True if the token is valid, otherwise false.
     */
    public static function checkToken($referer, $name, $type)
    {
        $name = self::normalizeTokenName($name);
        $type = strtolower((string) $type);
        if (!in_array($type, ['get', 'post'], true)) {
            return false;
        }

        $source = $type === 'post' ? $_POST : $_GET;
        $provided = $source['csrf_token'] ?? null;
        $stored = $_SESSION[$name . '_token'] ?? null;
        $created = $_SESSION[$name . '_token_time'] ?? null;

        return is_string($provided)
            && is_string($stored)
            && is_int($created)
            && $created >= time() - 1800
            && hash_equals($stored, $provided);
    }

    /**
     * Generates a random password.
     *
     * @param int $len The length of the generated password (default is 16).
     * @return string The generated password.
     */
    public static function genPass($len = 16)
    {
        $len = max(12, min(256, (int) $len));

        $lowercase = 'abcdefghijkmnpqrstuvwxyz';
        $uppercase = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '123456789';
        $specials = '!%$_&*+=@/"?#';

        $pass = [];

        $pass[] = $lowercase[random_int(0, strlen($lowercase) - 1)];
        $pass[] = $uppercase[random_int(0, strlen($uppercase) - 1)];
        $pass[] = $digits[random_int(0, strlen($digits) - 1)];
        $pass[] = $specials[random_int(0, strlen($specials) - 1)];

        $all_chars = $lowercase . $uppercase . $digits . $specials;

        while (count($pass) < $len) {
            $next_char = $all_chars[random_int(0, strlen($all_chars) - 1)];
            if (end($pass) !== $next_char) {
                $pass[] = $next_char;
            }
        }
        for ($i = count($pass) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$pass[$i], $pass[$j]] = [$pass[$j], $pass[$i]];
        }

        return implode('', $pass);
    }

    /**
     * Whether a password matches a stored hash: a password_hash() hash, or an
     * unsalted MD5 imported from an older site and wrapped by wrapLegacyMd5().
     *
     * @param string $password The password typed.
     * @param string $hash The stored hash.
     * @return bool
     */
    public static function verifyPassword($password, $hash)
    {
        if (!is_string($password) || !is_string($hash) || $hash === '') {
            return false;
        }
        if (strpos($hash, self::LEGACY_MD5_PREFIX) === 0) {
            return password_verify(md5($password), substr($hash, strlen(self::LEGACY_MD5_PREFIX)));
        }

        return password_verify($password, $hash);
    }

    /**
     * Whether a stored hash must be replaced after a successful login: an
     * imported hash always, a password_hash() hash when its algorithm or cost
     * is outdated.
     *
     * @param string $hash The stored hash.
     * @return bool
     */
    public static function passwordNeedsRehash($hash)
    {
        return strpos((string) $hash, self::LEGACY_MD5_PREFIX) === 0 || password_needs_rehash((string) $hash, PASSWORD_DEFAULT);
    }

    /**
     * Stored form of an unsalted MD5 password hash imported from an older
     * site (DevCarl CMS 7 and its products): the MD5 wrapped in password_hash().
     *
     * @param string $md5 The 32 hexadecimal characters of the old hash.
     * @return string|null Null when the value is not an MD5 hash.
     */
    public static function wrapLegacyMd5($md5)
    {
        $md5 = strtolower(trim((string) $md5));
        if (!preg_match('/^[a-f0-9]{32}$/', $md5)) {
            return null;
        }

        return self::LEGACY_MD5_PREFIX . password_hash($md5, PASSWORD_DEFAULT);
    }

    /**
     * Checks if a session has been started.
     *
     * @return bool True if a session is active, otherwise false.
     */
    public static function isSessionStarted()
    {
        if (php_sapi_name() !== 'cli') {
            return session_status() === PHP_SESSION_ACTIVE ? true : false;
        }
        return false;
    }

    private static function normalizeTokenName($name)
    {
        $name = (string) $name;
        if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/i', $name)) {
            throw new \InvalidArgumentException('Invalid token name.');
        }
        return $name;
    }
}
