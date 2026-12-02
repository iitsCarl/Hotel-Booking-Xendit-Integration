<?php

namespace DevCarl\Models\DTO;

class SignupForm
{
    public $firstname = '';
    public $lastname = '';
    public $company = '';
    public $email = '';
    public $password = '';
    public $password2 = '';

    public $form_type = '';
    public $login_email = '';
    public $login_password = '';
    public $recaptchaToken = '';

    public $captchaHoney = '';
    public $privacy_agreement = false;

    public $forgot_email = '';
    public $reset_token = '';
    public $reset_mode = false;
    public $new_password = '';
    public $new_password2 = '';
    public $delete_password = '';
    public $delete_confirm = false;

    public $field_notice = [];
    public $success_msg = '';
    public $error_msg = '';

    public function __construct(array $formData = [])
    {
        $read = static function ($key, $maxLength, $trim = true) use ($formData) {
            $value = $formData[$key] ?? '';
            if (!is_scalar($value)) {
                return '';
            }
            $value = (string) $value;
            if ($trim) {
                $value = trim($value);
            }
            return mb_substr($value, 0, $maxLength, 'UTF-8');
        };

        $this->firstname = $read('firstname', 101);
        $this->lastname = $read('lastname', 101);
        $this->company = $read('company', 151);
        $this->email = $read('email', 255);

        $this->password = $read('password', 1025, false);
        $this->password2 = $read('password2', 1025, false);

        $this->form_type = $read('form_type', 50, false);
        $this->login_email = $read('login_email', 255);
        $this->login_password = $read('login_password', 1025, false);
        $this->recaptchaToken = $read('g-recaptcha-response', 4096, false);

        $this->forgot_email = $read('forgot_email', 255);
        $this->reset_token = $read('reset_token', 128);
        $this->new_password = $read('new_password', 1025, false);
        $this->new_password2 = $read('new_password2', 1025, false);
        $this->delete_password = $read('delete_password', 1025, false);
        $this->delete_confirm = isset($formData['delete_confirm']);

        $this->captchaHoney = $read('captchaHoney', 500);
        $this->privacy_agreement = isset($formData['privacy_agreement']);
    }

    public function reset()
    {
        $this->firstname = '';
        $this->lastname = '';
        $this->company = '';
        $this->email = '';
        $this->password = '';
        $this->password2 = '';
        $this->form_type = '';
        $this->login_email = '';
        $this->login_password = '';
        $this->recaptchaToken = '';
        $this->privacy_agreement = false;
        $this->forgot_email = '';
        $this->reset_token = '';
        $this->reset_mode = false;
        $this->new_password = '';
        $this->new_password2 = '';
    }
}
