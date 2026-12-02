<?php

namespace DevCarl\Models\DTO;

final class DynamicFormSubmission
{
    private const MAX_PAYLOAD_BYTES = 100000;

    public $formSlug = '';
    public $values = [];
    public $honeypot = '';
    public $invalidPayload = false;

    public function __construct(array $formData = [])
    {
        $slug = $formData['_pms_form'] ?? '';
        if (is_scalar($slug)) {
            $slug = strtolower(trim((string) $slug));
            if (preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/', $slug)) {
                $this->formSlug = $slug;
            }
        }

        $honeypot = $formData['_pms_form_website'] ?? '';
        if (is_scalar($honeypot)) {
            $this->honeypot = mb_substr(trim((string) $honeypot), 0, 500, 'UTF-8');
        }

        $submittedValues = $formData['form'] ?? [];
        if (!is_array($submittedValues) || count($submittedValues) > 100) {
            $this->invalidPayload = true;
            return;
        }

        $payloadBytes = 0;
        foreach ($submittedValues as $name => $value) {
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_-]{0,99}$/', $name)) {
                $this->invalidPayload = true;
                continue;
            }

            if (is_array($value)) {
                if (count($value) > 100) {
                    $this->invalidPayload = true;
                    continue;
                }
                $choices = [];
                foreach ($value as $choice) {
                    if (!is_scalar($choice)) {
                        $this->invalidPayload = true;
                        continue;
                    }
                    $normalizedChoice = mb_substr(trim((string) $choice), 0, 20001, 'UTF-8');
                    $payloadBytes += strlen($normalizedChoice);
                    if ($payloadBytes > self::MAX_PAYLOAD_BYTES) {
                        $this->invalidPayload = true;
                        return;
                    }
                    $choices[] = $normalizedChoice;
                }
                $this->values[$name] = $choices;
                continue;
            }

            if (!is_scalar($value)) {
                $this->invalidPayload = true;
                continue;
            }
            $normalizedValue = mb_substr(trim((string) $value), 0, 20001, 'UTF-8');
            $payloadBytes += strlen($normalizedValue);
            if ($payloadBytes > self::MAX_PAYLOAD_BYTES) {
                $this->invalidPayload = true;
                return;
            }
            $this->values[$name] = $normalizedValue;
        }
    }
}
