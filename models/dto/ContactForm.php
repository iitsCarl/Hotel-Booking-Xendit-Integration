<?php

namespace DevCarl\Models\DTO;

class ContactForm
{
    public $name = '';
    public $email = '';
    public $address = '';
    public $phone = '';
    public $subject = '';
    public $msg = '';
    public $captchaHoney = '';
    public $recaptchaToken = '';
    public $privacy_agreement = false;
    public $field_notice = [];
    public $success_msg = '';
    public $error_msg = '';
    
    /**
     * Initializes a Contact object with form data.
     *
     * @param array $formData The data from the contact form.
     */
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

        $this->name = $read('name', 101);
        $this->email = $read('email', 255);
        $this->address = $read('address', 1001);
        $this->phone = $read('phone', 101);
        $this->subject = $read('subject', 251);
        $this->msg = $read('msg', 20001);
        $this->captchaHoney = $read('captchaHoney', 500);
        $this->recaptchaToken = $read('g-recaptcha-response', 4096, false);
        $this->privacy_agreement = isset($formData['privacy_agreement']);
    }

    /**
     * Resets the properties of the Contact DTO object to their default values.
     *
     * @return void
     */
    public function reset()
    {
        $this->name = '';
        $this->email = '';
        $this->address = '';
        $this->phone = '';
        $this->subject = '';
        $this->msg = '';
        $this->captchaHoney = '';
        $this->recaptchaToken = '';
        $this->privacy_agreement = false;
    }
}
