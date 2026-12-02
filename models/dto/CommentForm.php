<?php

namespace DevCarl\Models\DTO;

final class CommentForm
{
    public $name = '';
    public $email = '';
    public $msg = '';
    public $itemId = 0;
    public $itemType = '';
    public $rating = null;
    public $recaptchaToken = '';

    public function __construct(array $formData = [])
    {
        $this->name = self::read($formData, 'name', 101);
        $this->email = self::read($formData, 'email', 101);
        $this->msg = self::read($formData, 'msg', 20001);
        $this->itemType = strtolower(self::read($formData, 'item_type', 20, false));
        $this->recaptchaToken = self::read($formData, 'g-recaptcha-response', 4096, false);

        $itemId = filter_var($formData['item_id'] ?? null, FILTER_VALIDATE_INT);
        $this->itemId = $itemId !== false ? (int) $itemId : 0;

        if (array_key_exists('rating', $formData)) {
            $rating = filter_var($formData['rating'], FILTER_VALIDATE_INT);
            if ($rating !== false && $rating >= 1 && $rating <= 5) {
                $this->rating = (int) $rating;
            }
        }
    }

    private static function read(array $formData, $key, $maxLength, $trim = true)
    {
        $value = $formData[$key] ?? '';
        if (!is_scalar($value)) {
            return '';
        }
        $value = (string) $value;
        if ($trim) {
            $value = trim($value);
        }
        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }
}
