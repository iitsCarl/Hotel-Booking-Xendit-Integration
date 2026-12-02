<?php

namespace DevCarl\Extensions\Multiresorts\Account;

/**
 * Application of a hotel owner, sent from their customer area and examined
 * in the administration. Once accepted, the account becomes an owner account
 * and a draft hotel is created for it. Errors are front text keys by field.
 */
final class OwnerApplication
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';

    /** Type of the accounts that may apply (DevCarl CMS sign-up), and of an owner. */
    public const APPLICANT_TYPE = 'registered';
    public const OWNER_TYPE = 'hotel';

    /** Field => maximum length. */
    public const FIELDS = [
        'hotel_name' => 250,
        'city' => 100,
        'country' => 100,
        'phone' => 50,
        'website' => 250,
        'rooms' => 5,
        'message' => 2000
    ];
    public const REQUIRED = ['hotel_name', 'city', 'country', 'phone'];

    /** @var array<string,string> */
    public $values = [];
    /** @var array<string,string> */
    public $errors = [];

    public static function fromPost(array $post): self
    {
        $application = new self();
        foreach (self::FIELDS as $field => $length) {
            $value = is_scalar($post[$field] ?? null) ? (string) $post[$field] : '';
            $value = $field === 'message' ? str_replace("\r\n", "\n", $value) : preg_replace('/\s+/u', ' ', $value);
            $application->values[$field] = mb_substr(trim((string) $value), 0, $length);
        }

        return $application;
    }

    public function validate(): bool
    {
        $this->errors = [];
        foreach (self::REQUIRED as $field) {
            if ($this->values[$field] === '') {
                $this->errors[$field] = 'MR_ERROR_REQUIRED';
            }
        }
        if (!isset($this->errors['phone']) && !preg_match('/^\+?[0-9 ().\/-]{6,30}$/', $this->values['phone'])) {
            $this->errors['phone'] = 'MR_ERROR_PHONE';
        }
        if ($this->values['website'] !== '' && self::website($this->values['website']) === '') {
            $this->errors['website'] = 'MR_ERROR_URL';
        }
        if ($this->values['rooms'] !== '' && (!ctype_digit($this->values['rooms']) || (int) $this->values['rooms'] < 1)) {
            $this->errors['rooms'] = 'MR_ERROR_NUMBER';
        }

        return $this->errors === [];
    }

    /**
     * Web address of the property, with https:// when the owner left it out;
     * empty when it is not one.
     */
    public static function website(string $value): string
    {
        $value = trim($value);
        if ($value !== '' && !preg_match('~^https?://~i', $value)) {
            $value = 'https://' . $value;
        }
        $host = (string) parse_url($value, PHP_URL_HOST);

        return filter_var($value, FILTER_VALIDATE_URL) && strpos($host, '.') !== false ? $value : '';
    }

    /**
     * Whether an account may send an application: a registered account, with
     * no application waiting for an answer.
     */
    public static function canApply(string $userType, ?array $latest): bool
    {
        return $userType === self::APPLICANT_TYPE && ($latest === null || (string) $latest['status'] !== self::PENDING);
    }
}
