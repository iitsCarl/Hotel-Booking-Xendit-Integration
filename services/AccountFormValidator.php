<?php

namespace DevCarl\Services;

use DevCarl\Models\DTO\SignupForm;

final class AccountFormValidator
{
    public const PASSWORD_MIN_LENGTH = 12;

    /** Rule of the password, shown under the field and when it is too short (text PASSWORD_MIN_LENGTH). */
    public const PASSWORD_RULE = ['fr' => '12 caractères au minimum.', 'en' => 'At least 12 characters.'];

    private $texts;

    public function __construct(array $texts)
    {
        $this->texts = $texts;
    }

    public function validateSignup(SignupForm $form)
    {
        $errors = [];

        if ($form->firstname === '') $errors['firstname'] = $this->text('REQUIRED_FIELD');
        if ($form->lastname === '') $errors['lastname'] = $this->text('REQUIRED_FIELD');
        if (mb_strlen($form->firstname, 'UTF-8') > 100) $errors['firstname'] = $this->text('FORM_ERRORS');
        if (mb_strlen($form->lastname, 'UTF-8') > 100) $errors['lastname'] = $this->text('FORM_ERRORS');
        if (mb_strlen($form->company, 'UTF-8') > 150) $errors['company'] = $this->text('FORM_ERRORS');
        if ($form->email === '' || !filter_var($form->email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = $this->text('INVALID_EMAIL');
        }
        if ($form->password === '') {
            $errors['password'] = $this->text('REQUIRED_FIELD');
        } elseif (mb_strlen($form->password, 'UTF-8') < self::PASSWORD_MIN_LENGTH) {
            $errors['password'] = $this->passwordRule();
        } elseif (mb_strlen($form->password, 'UTF-8') > 1024) {
            $errors['password'] = $this->text('FORM_ERRORS');
        } elseif ($form->password !== $form->password2) {
            $errors['password2'] = $this->text('PASS_DONT_MATCH');
        }
        if (!$form->privacy_agreement) {
            $errors['privacy_agreement'] = $this->text('REQUIRED_FIELD');
        }

        return $errors;
    }

    public function validateForgotPassword(SignupForm $form)
    {
        if ($form->forgot_email === '' || !filter_var($form->forgot_email, FILTER_VALIDATE_EMAIL)) {
            return ['forgot_email' => $this->text('INVALID_EMAIL')];
        }
        return [];
    }

    public function validateResetPassword(SignupForm $form)
    {
        if ($form->new_password === '') {
            return ['new_password' => $this->text('REQUIRED_FIELD')];
        }
        if (mb_strlen($form->new_password, 'UTF-8') < self::PASSWORD_MIN_LENGTH) {
            return ['new_password' => $this->passwordRule()];
        }
        if (mb_strlen($form->new_password, 'UTF-8') > 1024) {
            return ['new_password' => $this->text('FORM_ERRORS')];
        }
        if ($form->new_password !== $form->new_password2) {
            return ['new_password2' => $this->text('PASS_DONT_MATCH')];
        }
        return [];
    }

    private function passwordRule(): string
    {
        return SiteContext::pickText($this->texts, 'PASSWORD_MIN_LENGTH', self::PASSWORD_RULE, defined('PMS_LANG_TAG') ? (string) PMS_LANG_TAG : '');
    }

    private function text($key)
    {
        return (string) ($this->texts[$key] ?? $key);
    }
}
