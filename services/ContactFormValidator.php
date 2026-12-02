<?php

namespace DevCarl\Services;

use DevCarl\Models\DTO\ContactForm;

final class ContactFormValidator
{
    private $texts;

    public function __construct(array $texts)
    {
        $this->texts = $texts;
    }

    public function validate(ContactForm $form)
    {
        $errors = [];

        if ($form->name === '') $errors['name'] = $this->text('REQUIRED_FIELD');
        if ($form->email === '' || !filter_var($form->email, FILTER_VALIDATE_EMAIL)) $errors['email'] = $this->text('INVALID_EMAIL');
        if ($form->msg === '') $errors['msg'] = $this->text('REQUIRED_FIELD');
        if (!$form->privacy_agreement) $errors['privacy_agreement'] = $this->text('REQUIRED_FIELD');
        if (mb_strlen($form->name, 'UTF-8') > 100) $errors['name'] = $this->text('FORM_ERRORS');
        if (mb_strlen($form->email, 'UTF-8') > 100) $errors['email'] = $this->text('INVALID_EMAIL');
        if (mb_strlen($form->address, 'UTF-8') > 1000) $errors['address'] = $this->text('FORM_ERRORS');
        if (mb_strlen($form->phone, 'UTF-8') > 100) $errors['phone'] = $this->text('FORM_ERRORS');
        if (mb_strlen($form->subject, 'UTF-8') > 250) $errors['subject'] = $this->text('FORM_ERRORS');
        if (mb_strlen($form->msg, 'UTF-8') > 20000) $errors['msg'] = $this->text('FORM_ERRORS');

        return $errors;
    }

    private function text($key)
    {
        return (string) ($this->texts[$key] ?? $key);
    }
}
