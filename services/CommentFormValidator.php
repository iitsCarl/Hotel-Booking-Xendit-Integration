<?php

namespace DevCarl\Services;

use DevCarl\Models\DTO\CommentForm;

final class CommentFormValidator
{
    private $texts;

    public function __construct(array $texts)
    {
        $this->texts = $texts;
    }

    public function validate(CommentForm $form)
    {
        $notices = [];

        if ($form->name === '' || mb_strlen($form->name, 'UTF-8') > 100) {
            $notices['name'] = $this->text('REQUIRED_FIELD');
        }
        if ($form->msg === '' || mb_strlen($form->msg, 'UTF-8') > 20000) {
            $notices['msg'] = $this->text('REQUIRED_FIELD');
        }
        if (!filter_var($form->email, FILTER_VALIDATE_EMAIL) || mb_strlen($form->email, 'UTF-8') > 100) {
            $notices['email'] = $this->text('INVALID_EMAIL');
        }

        return [
            'notices' => $notices,
            'valid_target' => $form->itemId > 0 && in_array($form->itemType, ['page', 'article'], true)
        ];
    }

    private function text($key)
    {
        return (string) ($this->texts[$key] ?? $key);
    }
}
