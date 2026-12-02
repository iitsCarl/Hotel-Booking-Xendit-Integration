<?php

namespace DevCarl\Services;

use DevCarl\Models\DTO\DynamicFormSubmission;

final class DynamicFormValidator
{
    private $texts;

    public function __construct(array $texts = [])
    {
        $this->texts = $texts;
    }

    public function validate(DynamicFormSubmission $submission, array $fields): array
    {
        $errors = [];
        $values = [];
        $allowedNames = [];

        foreach ($fields as $field) {
            $name = (string) ($field['name'] ?? '');
            if ($name !== '') {
                $allowedNames[$name] = true;
            }
        }

        if ($submission->invalidPayload || array_diff_key($submission->values, $allowedNames) !== []) {
            $errors['_form'] = $this->text('FORM_ERRORS', 'The form contains invalid data.');
        }

        foreach ($fields as $field) {
            $name = (string) ($field['name'] ?? '');
            $type = (string) ($field['type'] ?? 'text');
            $required = (int) ($field['required'] ?? 0) === 1;
            $choices = is_array($field['choices'] ?? null) ? $field['choices'] : [];
            $rawValue = $submission->values[$name] ?? ($type === 'checkbox' ? [] : '');

            if ($type === 'checkbox') {
                $value = is_array($rawValue) ? array_values(array_unique(array_map('strval', $rawValue))) : [];
                $invalidChoices = array_diff($value, array_map('strval', array_keys($choices)));
                if ($invalidChoices !== []) {
                    $errors[$name] = $this->text('FORM_ERRORS', 'Invalid value.');
                }
                if ($required && $value === []) {
                    $errors[$name] = $this->text('REQUIRED_FIELD', 'Required field.');
                }
                $values[$name] = array_values(array_intersect($value, array_map('strval', array_keys($choices))));
                continue;
            }

            if (is_array($rawValue)) {
                $errors[$name] = $this->text('FORM_ERRORS', 'Invalid value.');
                $rawValue = '';
            }
            $value = trim((string) $rawValue);
            $maxLength = $type === 'textarea' ? 20000 : 1000;
            if (mb_strlen($value, 'UTF-8') > $maxLength) {
                $errors[$name] = $this->text('FORM_ERRORS', 'Invalid value.');
                $value = mb_substr($value, 0, $maxLength, 'UTF-8');
            }

            if ($required && $value === '') {
                $errors[$name] = $this->text('REQUIRED_FIELD', 'Required field.');
            }

            if (in_array($type, ['select', 'radio'], true) && $value !== '') {
                if (!array_key_exists($value, $choices)) {
                    $errors[$name] = $this->text('FORM_ERRORS', 'Invalid value.');
                    $value = '';
                }
            }

            if ($value !== '') {
                if ($type === 'email') {
                    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $errors[$name] = $this->text('INVALID_EMAIL', 'Invalid email address.');
                    }
                } elseif ($type === 'number') {
                    if (!is_numeric($value)) {
                        $errors[$name] = $this->text('NUMERIC_EXPECTED', 'Numeric value expected.');
                    }
                } elseif ($type === 'date') {
                    if (
                        !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)
                        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                    ) {
                        $errors[$name] = $this->text('FORM_ERRORS', 'Invalid value.');
                    }
                }
            }

            $values[$name] = $value;
        }

        return ['values' => $values, 'errors' => $errors];
    }

    private function text($key, $fallback)
    {
        $value = trim((string) ($this->texts[$key] ?? ''));
        return $value !== '' ? $value : $fallback;
    }
}
