<?php

namespace DevCarl\Common\Services;

class AuthHandler
{
    /** Administration roles of the core. */
    public const ADMIN_ROLES = ['administrator', 'manager', 'editor'];

    /** @var array<string,string> Administration roles declared by the loaded extensions, role => label. */
    private static $extensionRoles = [];

    private const REGENERATION_INTERVAL = 900;
    private const REGENERATION_GRACE = 60;

    /**
     * Roles allowed in the administration: those of the core, then those of
     * the loaded extensions.
     *
     * @return string[]
     */
    public static function adminRoles()
    {
        return array_merge(self::ADMIN_ROLES, array_keys(self::$extensionRoles));
    }

    /**
     * @return array<string,string> Roles declared by the loaded extensions, role => label.
     */
    public static function extensionRoles()
    {
        return self::$extensionRoles;
    }

    /**
     * Administration roles of the loaded extensions (ExtensionRegistry::adminRole()).
     *
     * @param array<string,string> $roles Role => label.
     */
    public static function useExtensionRoles(array $roles)
    {
        self::$extensionRoles = [];
        foreach ($roles as $role => $label) {
            if (
                is_string($role)
                && preg_match('/^[a-z][a-z0-9_]{1,30}$/', $role)
                && !in_array($role, array_merge(self::ADMIN_ROLES, ['registered']), true)
            ) {
                self::$extensionRoles[$role] = (string) $label;
            }
        }
    }

    /**
     * Log in the user by storing user information in session.
     *
     * @param array $user Associative array containing user data.
     */
    public static function login($user)
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($user['id'], $user['login'], $user['type'], $user['email'])) {
            throw new \InvalidArgumentException('Incomplete user data.');
        }

        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'login' => (string) $user['login'],
            'type' => (string) $user['type'],
            'email' => (string) $user['email'],
            'login_time' => time(),
            'last_activity' => time(),
            'last_regenerated' => time()
        ];

        // Authentication changes invalidate request-bound secrets.
        unset($_SESSION['csrf_token'], $_SESSION['upload_token']);
    }

    /**
     * Check if the user is authenticated.
     *
     * @return bool Returns true if the user is authenticated, false otherwise.
     */
    public static function isAuthenticated()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['user']['id']) || !is_numeric($_SESSION['user']['id'])) {
            return false;
        }

        $now = time();
        $role = (string) ($_SESSION['user']['type'] ?? '');
        $lastActivity = (int) ($_SESSION['user']['last_activity'] ?? $_SESSION['user']['login_time'] ?? 0);
        $loginTime = (int) ($_SESSION['user']['login_time'] ?? 0);
        $isAdminRole = in_array($role, self::adminRoles(), true);
        $idleTimeout = $isAdminRole ? 7200 : 43200;
        $absoluteTimeout = $isAdminRole ? 43200 : 604800;

        if (
            $lastActivity <= 0
            || $loginTime <= 0
            || $lastActivity > $now + 60
            || $now - $lastActivity > $idleTimeout
            || $now - $loginTime > $absoluteTimeout
        ) {
            self::logout();
            return false;
        }

        // A superseded identifier stays usable for a short grace period only.
        $supersededAt = (int) ($_SESSION['user']['superseded_at'] ?? 0);
        if ($supersededAt > 0 && $now - $supersededAt > self::REGENERATION_GRACE) {
            self::logout();
            return false;
        }

        $_SESSION['user']['last_activity'] = $now;
        $lastRegenerated = (int) ($_SESSION['user']['last_regenerated'] ?? 0);
        if ($supersededAt === 0 && $now - $lastRegenerated >= self::REGENERATION_INTERVAL) {
            self::regenerateIdentifier($now);
        }

        return true;
    }

    /**
     * New identifier for the session. Deleting the old session at once would
     * log out concurrent requests (autosave, edit-lock heartbeat) still sent
     * with the previous cookie: it is kept, marked as superseded.
     */
    private static function regenerateIdentifier(int $now): void
    {
        if (headers_sent() || session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION['user']['superseded_at'] = $now;
        $regenerated = session_regenerate_id(false);
        unset($_SESSION['user']['superseded_at']);
        if ($regenerated) {
            $_SESSION['user']['last_regenerated'] = $now;
        }
    }

    /**
     * Check whether the authenticated account may access the administration.
     */
    public static function isAdmin()
    {
        return self::isAuthenticated()
            && isset($_SESSION['user']['type'])
            && in_array($_SESSION['user']['type'], self::adminRoles(), true);
    }

    /**
     * Revalidate a privileged session against the current account state.
     */
    public static function validateAdminSession($db)
    {
        // Every signed-in account is checked, not only those the session calls administrators: an
        // account given a role of the administration while signed in on the site (an owner accepted)
        // uses it at once, instead of after a new login.
        if (!self::isAuthenticated() || $db === false) {
            return false;
        }
        $wasAdmin = self::isAdmin();

        try {
            $statement = $db->prepare(
                'SELECT login, email, type, checked FROM pm_user WHERE id = :id LIMIT 1'
            );
            if (!$statement->execute([':id' => (int) $_SESSION['user']['id']])) {
                return false;
            }
            $account = $statement->fetch(\PDO::FETCH_ASSOC);
        } catch (\Throwable $exception) {
            error_log('Administrative session revalidation failed.');
            return false;
        }

        if (
            !is_array($account)
            || (int) ($account['checked'] ?? 0) !== 1
            || !in_array($account['type'] ?? '', self::adminRoles(), true)
        ) {
            // An account of the administration that lost its access is logged out; a customer of
            // the site keeps its session there.
            if ($wasAdmin) {
                self::logout();
            }
            return false;
        }

        $_SESSION['user']['login'] = (string) $account['login'];
        $_SESSION['user']['email'] = (string) $account['email'];
        $_SESSION['user']['type'] = (string) $account['type'];
        if (!$wasAdmin) {
            // More rights under the same identifier would let a stolen cookie of a customer reach them.
            self::regenerateIdentifier(time());
        }
        return true;
    }

    /**
     * Log out the user by destroying the session.
     */
    public static function logout()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            // With the attributes it was set with: a partitioned cookie (in the frame
            // of a marketplace) is only removed by a removal marked the same.
            $params = session_get_cookie_params();
            $options = [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly']
            ];
            if ((string) ($params['samesite'] ?? '') !== '') {
                $options['samesite'] = $params['samesite'];
            }
            if (!empty($params['partitioned'])) {
                $options['partitioned'] = true;
            }
            setcookie(session_name(), '', $options);
        }

        session_destroy();
    }
}
