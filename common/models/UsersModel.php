<?php

namespace DevCarl\Common\Models;

use DevCarl\Common\Utils\AuthUtils;
use DevCarl\Common\Utils\DbUtils;

class UsersModel
{
    /** Fields of the profile that a user changes himself, with their length. */
    public const PROFILE_FIELDS = ['firstname' => 100, 'lastname' => 100, 'company' => 255];

    protected $pms_db;

    /**
     * UsersModel constructor. Initializes the UsersModel with the database connection.
     *
     * @param Database $db Database connection.
     */
    public function __construct($db)
    {
        $this->pms_db = $db;
    }

    /**
     * Validate user login credentials.
     *
     * @param string $username Username or email address provided by the user.
     * @param string $password Password provided by the user.
     *
     * @return array|false User data if valid, false otherwise.
     */
    public function validateLogin($username, $password)
    {
        if($this->pms_db !== false){
            $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'user', 'pm_user');
            $stmt = $this->pms_db->prepare(
                'SELECT * FROM pm_user
                 WHERE (login = :login_value OR email = :email_value)'
                 . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . '
                 ORDER BY CASE WHEN login = :login_identifier THEN 0 ELSE 1 END
                 LIMIT 1'
            );
            $stmt->execute([
                ':login_value' => $username,
                ':email_value' => $username,
                ':login_identifier' => $username
            ]);
            $user = $stmt->fetch();
            
            if (!$user) {
                // Spend the same hashing time as a real verification so the
                // response time does not reveal whether the account exists.
                password_hash((string) $password, PASSWORD_DEFAULT);
                return false;
            }
            if (AuthUtils::verifyPassword((string) $password, (string) $user['pass'])) {
                if (AuthUtils::passwordNeedsRehash($user['pass'])) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $rehash = $this->pms_db->prepare('UPDATE pm_user SET pass = :pass WHERE id = :id');
                    if ($rehash->execute([':pass' => $newHash, ':id' => (int) $user['id']])) {
                        $user['pass'] = $newHash;
                    }
                }
                return $user;
            }
        }
        return false;
    }
    
    /**
     * Validate email credentials.
     *
     * @param string $email Email provided by the user.
     *
     * @return array|false User data if valid, false otherwise.
     */
    public function getUserByEmail($email)
    {
        if($this->pms_db !== false){
            $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'user', 'pm_user');
            $stmt = $this->pms_db->prepare(
                'SELECT * FROM pm_user WHERE email = ?'
                . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
                . ' LIMIT 1'
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) return $user;
        }
        return false;
    }

    /**
     * Create a public account awaiting e-mail confirmation.
     *
     * The public form cannot choose the login, role or publication state.
     */
    public function createPendingRegisteredUser(array $profile, $passwordHash, $token, $expire)
    {
        $email = trim((string) ($profile['email'] ?? ''));
        if (
            $this->pms_db === false
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !is_string($passwordHash)
            || $passwordHash === ''
            || !is_string($token)
            || !preg_match('/^[a-f0-9]{64}$/', $token)
            || (int) $expire <= time()
        ) {
            return false;
        }

        $statement = DbUtils::dbPrepareInsert($this->pms_db, 'pm_user', [
            'id' => '',
            'firstname' => (string) ($profile['firstname'] ?? ''),
            'lastname' => (string) ($profile['lastname'] ?? ''),
            'company' => (string) ($profile['company'] ?? ''),
            'email' => $email,
            'login' => $email,
            'pass' => $passwordHash,
            'type' => 'registered',
            'checked' => 0,
            'confirm_token' => hash('sha256', $token),
            'confirm_expire' => (int) $expire,
            'add_date' => time(),
            'edit_date' => null
        ]);

        return $statement->execute();
    }

    /**
     * Get user by confirmation token.
     *
     * @param string $token
     * @return array|false
     */
    public function getUserByToken($token)
    {
        if ($this->pms_db !== false) {
            $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'user', 'pm_user');
            $stmt = $this->pms_db->prepare(
                'SELECT * FROM pm_user WHERE confirm_token = ? AND checked = 0'
                . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
                . ' LIMIT 1'
            );
            $stmt->execute([hash('sha256', (string) $token)]);

            return $stmt->fetch();
        }

        return false;
    }

    /**
     * Validate user account.
     *
     * @param int $id
     * @return bool
     */
    public function validateAccount($id)
    {
        if ($this->pms_db !== false) {

            $sql = "UPDATE pm_user 
                    SET checked = 1,
                        confirm_token = NULL,
                        confirm_expire = NULL,
                        edit_date = :edit_date
                    WHERE id = :id";

            $stmt = $this->pms_db->prepare($sql);

            $edit_date = time();

            $stmt->bindParam(':edit_date', $edit_date);
            $stmt->bindParam(':id', $id);

            return $stmt->execute();
        }

        return false;
    }

    /**
     * Atomically consume a valid email-confirmation token.
     */
    public function consumeConfirmationToken($token)
    {
        if (
            $this->pms_db === false
            || !is_string($token)
            || !preg_match('/^[a-f0-9]{64}$/', $token)
        ) {
            return false;
        }

        $statement = $this->pms_db->prepare(
            'UPDATE pm_user
             SET checked = 1,
                 confirm_token = NULL,
                 confirm_expire = NULL,
                 edit_date = :edit_date
             WHERE confirm_token = :token
               AND confirm_expire >= :now
               AND checked = 0'
        );
        return $statement->execute([
            ':edit_date' => time(),
            ':token' => hash('sha256', $token),
            ':now' => time()
        ]) && $statement->rowCount() === 1;
    }

    /**
     * Issue a new confirmation token only for a pending registered account.
     */
    public function setConfirmationToken($userId, $token, $expire)
    {
        if (
            $this->pms_db === false
            || (int) $userId <= 0
            || !is_string($token)
            || !preg_match('/^[a-f0-9]{64}$/', $token)
            || (int) $expire <= time()
        ) {
            return false;
        }

        $statement = $this->pms_db->prepare(
            'UPDATE pm_user
             SET confirm_token = :token,
                 confirm_expire = :expire,
                 edit_date = :edit_date
             WHERE id = :id
               AND checked = 0
               AND type = \'registered\''
        );
        return $statement->execute([
            ':token' => hash('sha256', $token),
            ':expire' => (int) $expire,
            ':edit_date' => time(),
            ':id' => (int) $userId
        ]) && $statement->rowCount() === 1;
    }

    /**
     * Returns a user by reset token.
     *
     * @param string $token Reset token.
     * @return array|false
     */
    public function getUserByResetToken($token)
    {
        if ($this->pms_db === false || !is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'user', 'pm_user');
        $sql = 'SELECT * FROM pm_user WHERE reset_token = :token'
            . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
            . ' LIMIT 1';
        $stmt = $this->pms_db->prepare($sql);
        $stmt->bindValue(':token', hash('sha256', (string) $token));
        $stmt->execute();

        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }

    /**
     * Stores a password reset token for a user.
     *
     * @param int $userId User ID.
     * @param string $token Reset token.
     * @param int $expire Expiration timestamp.
     * @return bool
     */
    public function setResetToken($userId, $token, $expire)
    {
        if (
            $this->pms_db === false
            || (int) $userId <= 0
            || !is_string($token)
            || !preg_match('/^[a-f0-9]{64}$/', $token)
            || (int) $expire <= time()
        ) {
            return false;
        }
        $sql = "UPDATE pm_user
                SET reset_token = :token,
                    reset_expire = :expire,
                    edit_date = :edit_date
                WHERE id = :id";

        $stmt = $this->pms_db->prepare($sql);

        return $stmt->execute([
            ':token' => hash('sha256', (string) $token),
            ':expire' => $expire,
            ':edit_date' => time(),
            ':id' => (int) $userId
        ]);
    }

    /**
     * Whether a password is that of an account.
     *
     * @param int $userId User ID.
     * @param string $password Password typed.
     * @return bool
     */
    public function verifyPassword($userId, $password)
    {
        if ($this->pms_db === false || (int) $userId <= 0 || !is_string($password) || $password === '') {
            return false;
        }
        $stmt = $this->pms_db->prepare('SELECT pass FROM pm_user WHERE id = :id');
        if ($stmt === false || !$stmt->execute([':id' => (int) $userId])) {
            return false;
        }
        $hash = $stmt->fetchColumn();

        return is_string($hash) && AuthUtils::verifyPassword($password, $hash);
    }

    /**
     * Deletes a customer account (type "registered" only: an account of the
     * administration is never deleted from the site).
     *
     * @param int $userId User ID.
     * @return bool Whether an account was deleted.
     */
    public function deleteRegisteredUser($userId)
    {
        if ($this->pms_db === false || (int) $userId <= 0) {
            return false;
        }
        $stmt = $this->pms_db->prepare("DELETE FROM pm_user WHERE id = :id AND type = 'registered'");

        return $stmt !== false && $stmt->execute([':id' => (int) $userId]) && $stmt->rowCount() === 1;
    }

    /**
     * Profile of an active account.
     *
     * @param int $userId User ID.
     * @return array{id:int,firstname:string,lastname:string,company:string,email:string,type:string}|null
     */
    public function getProfile($userId)
    {
        if ($this->pms_db === false || (int) $userId <= 0) {
            return null;
        }
        $stmt = $this->pms_db->prepare('SELECT id, firstname, lastname, company, email, type FROM pm_user WHERE id = :id AND checked = 1');
        if ($stmt === false || !$stmt->execute([':id' => (int) $userId])) {
            return null;
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'firstname' => (string) ($row['firstname'] ?? ''),
            'lastname' => (string) ($row['lastname'] ?? ''),
            'company' => (string) ($row['company'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'type' => (string) ($row['type'] ?? '')
        ];
    }

    /**
     * Updates the names and the company of an account, on one line and cut
     * to the length of their columns. The e-mail, the login and the type are
     * never changed here: the e-mail proves who owns the account.
     *
     * @param int $userId User ID.
     * @param array<string,mixed> $profile Values by field of PROFILE_FIELDS; the others are ignored.
     * @return bool
     */
    public function updateProfile($userId, array $profile)
    {
        $values = [];
        foreach (self::PROFILE_FIELDS as $field => $length) {
            if (array_key_exists($field, $profile) && is_scalar($profile[$field])) {
                $values[$field] = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $profile[$field])), 0, $length);
            }
        }
        if ($this->pms_db === false || (int) $userId <= 0 || $values === []) {
            return false;
        }
        $set = [];
        $params = [':edit_date' => time(), ':id' => (int) $userId];
        foreach ($values as $field => $value) {
            $set[] = $field . ' = :' . $field;
            $params[':' . $field] = $value;
        }
        $stmt = $this->pms_db->prepare('UPDATE pm_user SET ' . implode(', ', $set) . ', edit_date = :edit_date WHERE id = :id');

        return $stmt !== false && $stmt->execute($params);
    }

    /**
     * Changes the type (role) of an account, only from the type it has now:
     * an extension that grants a role to a user never changes an
     * administrator by mistake. The user gets it at their next log-in.
     *
     * @param int $userId User ID.
     * @param string $from Type the account must have.
     * @param string $to New type.
     * @return bool Whether the account had the type $from and now has $to.
     */
    public function changeType($userId, $from, $to)
    {
        $pattern = '/^[a-z][a-z0-9_]{0,19}$/';
        if (
            $this->pms_db === false
            || (int) $userId <= 0
            || !preg_match($pattern, (string) $from)
            || !preg_match($pattern, (string) $to)
            || $from === $to
        ) {
            return false;
        }
        $stmt = $this->pms_db->prepare('UPDATE pm_user SET type = :new_type, edit_date = :edit_date WHERE id = :id AND type = :old_type');

        return $stmt !== false
            && $stmt->execute([':new_type' => (string) $to, ':edit_date' => time(), ':id' => (int) $userId, ':old_type' => (string) $from])
            && $stmt->rowCount() === 1;
    }

    /**
     * Updates a user password.
     *
     * @param int $userId User ID.
     * @param string $passwordHash Password hash.
     * @return bool
     */
    public function updatePassword($userId, $passwordHash)
    {
        $sql = "UPDATE pm_user
                SET pass = :pass,
                    edit_date = :edit_date
                WHERE id = :id";

        $stmt = $this->pms_db->prepare($sql);

        return $stmt->execute([
            ':pass' => $passwordHash,
            ':edit_date' => time(),
            ':id' => (int) $userId
        ]);
    }

    /**
     * Atomically consume a valid reset token and replace the password.
     */
    public function consumeResetToken($token, $passwordHash, array $allowedTypes = [])
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }

        $params = [
            ':pass' => $passwordHash,
            ':edit_date' => time(),
            ':token' => hash('sha256', $token),
            ':now' => time()
        ];
        $typeCondition = '';
        if ($allowedTypes) {
            $placeholders = [];
            foreach (array_values(array_unique($allowedTypes)) as $index => $type) {
                $placeholder = ':type_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = (string) $type;
            }
            $typeCondition = ' AND type IN (' . implode(', ', $placeholders) . ')';
        }

        $stmt = $this->pms_db->prepare(
            'UPDATE pm_user
             SET pass = :pass,
                 reset_token = NULL,
                 reset_expire = NULL,
                 edit_date = :edit_date
             WHERE reset_token = :token
               AND reset_expire >= :now
               AND checked = 1' . $typeCondition
        );

        return $stmt->execute($params) && $stmt->rowCount() === 1;
    }

    /**
     * Clears reset token fields for a user.
     *
     * @param int $userId User ID.
     * @return bool
     */
    public function clearResetToken($userId)
    {
        $sql = "UPDATE pm_user
                SET reset_token = NULL,
                    reset_expire = NULL,
                    edit_date = :edit_date
                WHERE id = :id";

        $stmt = $this->pms_db->prepare($sql);

        return $stmt->execute([
            ':edit_date' => time(),
            ':id' => (int) $userId
        ]);
    }
}
