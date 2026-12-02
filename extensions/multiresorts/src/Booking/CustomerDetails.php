<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

/**
 * Guest details sent with the booking form. Errors are front text keys by
 * field name.
 */
final class CustomerDetails
{
    /** Field => maximum length. */
    public const FIELDS = [
        'firstname' => 100,
        'lastname' => 100,
        'email' => 190,
        'phone' => 50,
        'company' => 100,
        'address' => 250,
        'postcode' => 20,
        'city' => 100,
        'country' => 100,
        'comments' => 2000
    ];
    public const REQUIRED = ['firstname', 'lastname', 'email', 'phone'];
    /** Fields kept by a customer area, which fill in the next bookings. */
    public const ACCOUNT_FIELDS = ['firstname', 'lastname', 'phone', 'company', 'address', 'postcode', 'city', 'country'];

    /** @var array<string,string> */
    public $values = [];
    /** @var bool */
    public $consent = false;
    /** @var array<string,string> Field => front text key. */
    public $errors = [];

    public static function fromPost(array $post): self
    {
        $details = new self();
        foreach (self::FIELDS as $field => $length) {
            $value = is_scalar($post[$field] ?? null) ? (string) $post[$field] : '';
            // Line breaks are only kept in the comments.
            $value = $field === 'comments'
                ? str_replace("\r\n", "\n", $value)
                : preg_replace('/\s+/u', ' ', $value);
            $details->values[$field] = mb_substr(trim((string) $value), 0, $length);
        }
        $details->consent = ($post['consent'] ?? '') === '1';

        return $details;
    }

    /**
     * Empty form, with the e-mail of the signed-in user when known.
     */
    public static function blank(string $email = ''): self
    {
        $details = self::fromPost([]);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $details->values['email'] = $email;
        }

        return $details;
    }

    /**
     * Form filled in with the details of the signed-in customer.
     *
     * @param array<string,mixed> $account Values by field of ACCOUNT_FIELDS.
     */
    public static function fromAccount(array $account, string $email): self
    {
        $values = [];
        foreach (self::ACCOUNT_FIELDS as $field) {
            $values[$field] = $account[$field] ?? '';
        }
        $details = self::fromPost($values);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $details->values['email'] = $email;
        }

        return $details;
    }

    /**
     * Checks the details of a customer area: the names are required, the
     * phone may be left empty but not wrong.
     */
    public function validateAccount(): bool
    {
        $this->errors = [];
        foreach (['firstname', 'lastname'] as $field) {
            if ($this->values[$field] === '') {
                $this->errors[$field] = 'MR_ERROR_REQUIRED';
            }
        }
        if ($this->values['phone'] !== '' && !preg_match('/^\+?[0-9 ().\/-]{6,30}$/', $this->values['phone'])) {
            $this->errors['phone'] = 'MR_ERROR_PHONE';
        }

        return $this->errors === [];
    }

    /**
     * Values of the account fields.
     *
     * @return array<string,string>
     */
    public function accountValues(): array
    {
        return array_intersect_key($this->values, array_flip(self::ACCOUNT_FIELDS));
    }

    public function validate(): bool
    {
        $this->errors = [];
        foreach (self::REQUIRED as $field) {
            if ($this->values[$field] === '') {
                $this->errors[$field] = 'MR_ERROR_REQUIRED';
            }
        }
        if (!isset($this->errors['email']) && !filter_var($this->values['email'], FILTER_VALIDATE_EMAIL)) {
            $this->errors['email'] = 'MR_ERROR_EMAIL';
        }
        if (!isset($this->errors['phone']) && !preg_match('/^\+?[0-9 ().\/-]{6,30}$/', $this->values['phone'])) {
            $this->errors['phone'] = 'MR_ERROR_PHONE';
        }
        if (!$this->consent) {
            $this->errors['consent'] = 'MR_ERROR_CONSENT';
        }

        return $this->errors === [];
    }

    public function fullName(): string
    {
        return trim($this->values['firstname'] . ' ' . $this->values['lastname']);
    }
}
