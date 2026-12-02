<?php

namespace DevCarl\Admin\Models;

use DevCarl\Common\Core\Database;
use DevCarl\Common\Utils\UrlUtils;

class SettingsModel
{
    protected $pms_db;
    protected $configFile;

    /**
     * SettingsModel constructor. Initializes the SettingsModel with the database connection and the config file path.
     *
     * @param Database $db Database connection.
     */
    public function __construct($db)
    {
        $this->pms_db = $db;
        $this->configFile = SYSBASE . 'config/config.php';
    }

    /**
     * Get current configuration constants.
     *
     * @return array Current configuration values.
     */
    public function getConfig()
    {
        $config = [];
        $constants = get_defined_constants(true);
        if (isset($constants['user'])) {
            foreach ($constants['user'] as $key => $value) {
                if (strpos($key, 'PMS_') === 0) {
                    $config[mb_strtolower($key)] = $value;
                }
            }
        }
        return $config;
    }

    /**
     * Check if a user already exists (excluding the current user).
     *
     * @param string $user Username to check.
     * @param int $currentUserId Current user's ID.
     *
     * @return bool True if the user exists.
     */
    public function userExists($user, $currentUserId)
    {
        $stmt = $this->pms_db->prepare('SELECT 1 FROM pm_user WHERE login = :login AND id != :id LIMIT 1');
        $stmt->execute(['login' => $user, 'id' => $currentUserId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Test database connection with new configuration parameters.
     *
     * @param array $config_tmp Temporary configuration array.
     *
     * @return \PDO|false The PDO connection object or false on failure.
     */
    public function testDbConnection($config_tmp)
    {
        $host = trim((string) ($config_tmp['pms_db_host'] ?? ''));
        $database = trim((string) ($config_tmp['pms_db_name'] ?? ''));
        $port = (int) ($config_tmp['pms_db_port'] ?? 0);
        if (
            (!filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $host))
            || !Database::isValidName($database)
            || $port < 1
            || $port > 65535
        ) {
            return false;
        }
        try {
            $db = new \PDO(
                'mysql:host=' . $host
                . ';port=' . $port
                . ';dbname=' . $database
                . ';charset=utf8mb4',
                $config_tmp['pms_db_user'],
                $config_tmp['pms_db_pass'],
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
            return $db;
        } catch (\PDOException $e) {
            return false;
        }
    }

    /**
     * Update the configuration file with new values.
     *
     * @param array $config_tmp New configuration array.
     *
     * @return bool True on successful update.
     */
    public function updateConfigFile($config_tmp)
    {
        $originalConfig = file_get_contents($this->configFile);
        if ($originalConfig === false) {
            return false;
        }
        $config_str = $originalConfig;

        foreach ($config_tmp as $key => $value) {
            // The administration folder is fixed: the .htaccess files are the same on every site.
            if ($key !== 'pms_admin_folder') {
                $key_upper = mb_strtoupper($key, 'UTF-8');
                if (!preg_match('/^PMS_[A-Z0-9_]+$/', $key_upper)) {
                    return false;
                }

                $pattern = '/^(\s*)define\(\s*(["\'])' . preg_quote($key_upper, '/')
                    . '\2\s*,.*?\);\s*(\/\/[^\r\n]*)?\s*(?=\r?\n\s*define\(|\z)/msi';
                $replacement = "define('" . $key_upper . "', " . var_export($value, true) . ');';
                $config_str = preg_replace_callback(
                    $pattern,
                    static function ($matches) use ($replacement) {
                        $indent = (string) ($matches[1] ?? '');
                        $comment = trim((string) ($matches[3] ?? ''));
                        return $indent . $replacement . ($comment !== '' ? ' ' . $comment : '');
                    },
                    $config_str,
                    1,
                    $replacementCount
                );
                if ($config_str === null) {
                    return false;
                }
                if (
                    $replacementCount === 0
                    && in_array($key_upper, ['PMS_MAIN_COLOR', 'PMS_HIGHLIGHT_COLOR', 'PMS_CANONICAL_URL'], true)
                ) {
                    $config_str = rtrim($config_str) . PHP_EOL . $replacement . PHP_EOL;
                    continue;
                }
                if ($replacementCount !== 1) {
                    return false;
                }
            }
        }

        if ($config_str === '') {
            return false;
        }

        if (!$this->atomicWrite($this->configFile, $config_str, 0640)) {
            return false;
        }

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->configFile, true);
        }

        if (
            isset($config_tmp['pms_canonical_url'])
            && !$this->updateRobotsSitemapUrl($config_tmp['pms_canonical_url'])
        ) {
            error_log('The robots.txt sitemap URL could not be synchronized with PMS_CANONICAL_URL.');
        }
        
        return true;
    }

    /**
     * Keep the static robots.txt sitemap entry aligned with the public origin.
     */
    private function updateRobotsSitemapUrl($origin)
    {
        $origin = UrlUtils::normalizeOrigin($origin);
        $robotsFile = SYSBASE . 'public/robots.txt';
        if ($origin === '') {
            return false;
        }
        if (!is_file($robotsFile)) {
            return true;
        }

        $robots = file_get_contents($robotsFile);
        if ($robots === false) {
            return false;
        }

        $basePath = '/' . trim((string) DOCBASE, '/');
        $basePath = $basePath === '/' ? '/' : $basePath . '/';
        $sitemapLine = 'Sitemap: ' . $origin . $basePath . 'sitemap.xml';
        $updated = preg_replace('/^Sitemap:\s*.*$/mi', $sitemapLine, $robots, 1, $replacementCount);
        if ($updated === null) {
            return false;
        }
        if ($replacementCount === 0) {
            $updated = rtrim($robots) . PHP_EOL . $sitemapLine . PHP_EOL;
        }

        return $this->atomicWrite($robotsFile, $updated, 0644);
    }

    /**
     * Persist a newly issued OAuth refresh token without exposing it to the browser.
     */
    public function updateOAuthRefreshToken($refreshToken)
    {
        if (!is_string($refreshToken) || $refreshToken === '' || strlen($refreshToken) > 16384) {
            return false;
        }

        $config = file_get_contents($this->configFile);
        if ($config === false) {
            return false;
        }

        $pattern = '/^\s*define\(\s*(["\'])PMS_OAUTH_REFRESH_TOKEN\1\s*,.*\);\s*$/mi';
        $replacement = "define('PMS_OAUTH_REFRESH_TOKEN', " . var_export($refreshToken, true) . ');';
        $updated = preg_replace_callback(
            $pattern,
            static function () use ($replacement) {
                return $replacement;
            },
            $config,
            1,
            $replacementCount
        );
        if ($updated === null || $replacementCount !== 1) {
            return false;
        }

        if (!$this->atomicWrite($this->configFile, $updated, 0640)) {
            return false;
        }
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->configFile, true);
        }
        return true;
    }

    /**
     * Update user information in the database.
     *
     * @param array $data User data array.
     *
     * @return bool True on success.
     */
    public function updateUser($data)
    {
        $allowedFields = ['login', 'email', 'pass'];
        $sql = 'UPDATE pm_user SET ';
        $fields = [];
        foreach ($data as $key => $value) {
            if ($key != 'id') {
                if (!in_array($key, $allowedFields, true)) {
                    throw new \InvalidArgumentException('Invalid user field.');
                }
                $fields[] = '`' . $key . '` = :' . $key;
            }
        }
        $sql .= implode(', ', $fields);
        $sql .= ' WHERE id = :id';

        $stmt = $this->pms_db->prepare($sql);
        return $stmt->execute($data);
    }

    private function atomicWrite($path, $content, $permissions)
    {
        $directory = dirname($path);
        if (!is_dir($directory) || !is_writable($directory)) {
            return false;
        }
        $temporaryFile = tempnam($directory, '.pms-');
        if ($temporaryFile === false) {
            return false;
        }
        $success = file_put_contents($temporaryFile, $content, LOCK_EX) !== false;
        if ($success) {
            chmod($temporaryFile, $permissions);
            $success = rename($temporaryFile, $path);
        }
        if (is_file($temporaryFile)) {
            unlink($temporaryFile);
        }
        return $success;
    }
}
