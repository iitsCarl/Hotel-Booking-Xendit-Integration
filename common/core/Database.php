<?php

namespace DevCarl\Common\Core;

use \PDO;
use \PDOException;

class Database extends PDO
{
    public $isConnected = false;

    /**
     * Database constructor. Establishes a database connection using PDO.
     *
     * @param string $host Database host
     * @param string $dbname Database name
     * @param int $port Database port
     * @param string $username Database username
     * @param string $password Database password
     * @param array $options PDO options (optional)
     */
    public function __construct($host, $dbname, $port, $username, $password, $options = [])
    {
        $host = trim((string) $host);
        $dbname = trim((string) $dbname);
        $port = (int) $port;
        if (
            (!filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $host))
            || !self::isValidName($dbname)
            || $port < 1
            || $port > 65535
        ) {
            error_log('Database connection rejected because its endpoint is invalid.');
            if (isset($_SESSION) && is_array($_SESSION)) {
                $_SESSION['msg_error'][] = 'Unable to connect to the database. Please check the database connection parameters.';
            }
            return;
        }

        $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
        $defaultOptions = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ];

        $options = array_replace($defaultOptions, $options);

        try {
            parent::__construct($dsn, $username, $password, $options);
            $this->isConnected = true;
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            $_SESSION['msg_error'][] = 'Unable to connect to the database. Please check the database connection parameters.';
            $this->isConnected = false;
        }
    }

    /**
     * Whether a database name can be used: letters, digits, underscores and hyphens, up to
     * the 64 characters of MySQL. Hosting panels make such names, and some add a suffix after
     * a hyphen (mysite-3a1f9c); a semicolon would end the name in the connection string.
     *
     * @param mixed $name Database name
     * @return bool
     */
    public static function isValidName($name): bool
    {
        return is_string($name) && preg_match('/^[a-z0-9_-]{1,64}$/i', $name) === 1;
    }
}
