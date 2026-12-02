<?php

namespace DevCarl\Common\Core\Extensions;

/**
 * Settings of an extension, declared with ExtensionRegistry::settings(): tabs
 * of typed fields, edited in the administration (Extensions > Settings) and
 * kept in pm_option under the scope of the extension, one option per field.
 *
 * Field types: text, textarea, number, email, url, time, select, radio,
 * toggle (yes/no), checkboxes (several values), secret (never displayed
 * again; left empty, it keeps its value) and heading (a title between
 * fields, without value). Labels and notices are plain text or "[TEXT_KEY]"
 * of the administration texts.
 */
final class SettingsSchema
{
    public const TYPES = ['text', 'textarea', 'number', 'email', 'url', 'time', 'select', 'radio', 'toggle', 'checkboxes', 'secret', 'heading'];
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    private const CHOICE_TYPES = ['select', 'radio', 'checkboxes'];
    private const FIELD_KEYS = ['type', 'label', 'notice', 'default', 'options', 'required', 'min', 'max', 'step', 'maxlength', 'placeholder', 'suffix', 'show_if'];

    /** @var array<string,array{label:string,icon:string,fields:array<string,array>}> */
    private $tabs;

    /**
     * @param array<string,array{label:string,icon?:string,fields:array<string,array>}> $tabs
     * @throws \InvalidArgumentException When the declaration is invalid.
     */
    public function __construct(array $tabs)
    {
        if ($tabs === []) {
            throw new \InvalidArgumentException('The settings declare no tab.');
        }

        $names = [];
        $normalized = [];
        foreach ($tabs as $tabName => $tab) {
            if (!is_string($tabName) || !preg_match(self::NAME_PATTERN, $tabName) || !is_array($tab)) {
                throw new \InvalidArgumentException('Invalid settings tab "' . $tabName . '".');
            }
            if (!isset($tab['label']) || !is_string($tab['label']) || trim($tab['label']) === '' || !is_array($tab['fields'] ?? null) || $tab['fields'] === []) {
                throw new \InvalidArgumentException("The settings tab {$tabName} needs a label and fields.");
            }
            $icon = (string) ($tab['icon'] ?? 'sliders');
            if (!preg_match('/^[a-z0-9-]{1,40}$/', $icon)) {
                throw new \InvalidArgumentException("Invalid icon of the settings tab {$tabName}.");
            }
            $fields = [];
            foreach ($tab['fields'] as $name => $field) {
                if (!is_string($name) || !preg_match(self::NAME_PATTERN, $name) || isset($names[$name])) {
                    throw new \InvalidArgumentException('Invalid or duplicate settings field "' . $name . '".');
                }
                $names[$name] = true;
                $fields[$name] = self::field($name, $field);
            }
            $normalized[$tabName] = ['label' => trim($tab['label']), 'icon' => $icon, 'fields' => $fields];
        }

        foreach ($normalized as $tab) {
            foreach ($tab['fields'] as $name => $field) {
                if ($field['show_if'] !== null && (!isset($names[$field['show_if']['field']]) || $field['show_if']['field'] === $name)) {
                    throw new \InvalidArgumentException("The settings field {$name} depends on an unknown field.");
                }
            }
        }

        $this->tabs = $normalized;
    }

    /**
     * @return array<string,array{label:string,icon:string,fields:array<string,array>}>
     */
    public function tabs(): array
    {
        return $this->tabs;
    }

    /**
     * @return array<string,array> Every field with a value, by name.
     */
    public function fields(): array
    {
        $fields = [];
        foreach ($this->tabs as $tab) {
            foreach ($tab['fields'] as $name => $field) {
                if ($field['type'] !== 'heading') {
                    $fields[$name] = $field;
                }
            }
        }

        return $fields;
    }

    /**
     * Stored values completed with the defaults; a stored value that no longer
     * fits its field (an option removed since) gives way to the default.
     *
     * @param array<string,mixed> $stored
     * @return array<string,mixed>
     */
    public function values(array $stored): array
    {
        $values = [];
        foreach ($this->fields() as $name => $field) {
            $values[$name] = $field['default'];
            if (array_key_exists($name, $stored) && self::fits($field, $stored[$name])) {
                $values[$name] = $stored[$name];
            }
        }

        return $values;
    }

    /**
     * Read the submitted form.
     *
     * @param array<string,mixed> $input Submitted values ($_POST).
     * @param array<string,mixed> $current Values in force, for the secrets left empty.
     * @return array{values:array<string,mixed>,errors:array<string,string>} Errors are text keys of the core.
     */
    public function read(array $input, array $current): array
    {
        $values = [];
        $errors = [];
        $fields = $this->fields();
        foreach ($fields as $name => $field) {
            $raw = $input[$name] ?? null;
            [$value, $error] = self::parse($field, $raw);
            if ($field['type'] === 'secret') {
                if (!empty($input[$name . '__clear'])) {
                    $value = '';
                } elseif ($value === '') {
                    $value = (string) ($current[$name] ?? '');
                }
            }
            $values[$name] = $error === null ? $value : ($current[$name] ?? $field['default']);
            if ($error !== null) {
                $errors[$name] = $error;
            }
        }

        // A required field hidden by its condition may stay empty.
        foreach ($fields as $name => $field) {
            if ($field['required'] && !isset($errors[$name]) && self::isEmpty($values[$name]) && $this->isShown($name, $values)) {
                $errors[$name] = 'REQUIRED_FIELD';
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Whether a field is shown with these values (its show_if condition).
     *
     * @param array<string,mixed> $values
     */
    public function isShown(string $name, array $values): bool
    {
        $field = $this->fields()[$name] ?? null;
        if ($field === null || $field['show_if'] === null) {
            return $field !== null;
        }
        $other = $field['show_if']['field'];
        if (!$this->isShown($other, $values)) {
            return false;
        }
        $value = $values[$other] ?? null;
        foreach ($field['show_if']['values'] as $expected) {
            if (is_array($value) ? in_array($expected, $value, true) : $value === $expected) {
                return true;
            }
        }

        return false;
    }

    private static function field(string $name, $field): array
    {
        if (!is_array($field) || array_diff(array_keys($field), self::FIELD_KEYS) !== []) {
            throw new \InvalidArgumentException("Invalid settings field {$name}.");
        }
        $type = $field['type'] ?? '';
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Unknown type of the settings field {$name}.");
        }
        if (!is_string($field['label'] ?? null) || trim($field['label']) === '') {
            throw new \InvalidArgumentException("The settings field {$name} needs a label.");
        }

        $options = [];
        if (in_array($type, self::CHOICE_TYPES, true)) {
            if (!is_array($field['options'] ?? null) || $field['options'] === []) {
                throw new \InvalidArgumentException("The settings field {$name} needs options.");
            }
            foreach ($field['options'] as $value => $label) {
                if (!is_string($label) || trim($label) === '') {
                    throw new \InvalidArgumentException("Invalid option of the settings field {$name}.");
                }
                $options[(string) $value] = $label;
            }
        }

        $normalized = [
            'type' => $type,
            'label' => trim($field['label']),
            'notice' => (string) ($field['notice'] ?? ''),
            'options' => $options,
            'required' => !empty($field['required']),
            'min' => isset($field['min']) ? (float) $field['min'] : null,
            'max' => isset($field['max']) ? (float) $field['max'] : null,
            'step' => isset($field['step']) ? (float) $field['step'] : 1.0,
            'maxlength' => (int) ($field['maxlength'] ?? ($type === 'textarea' ? 10000 : 1000)),
            'placeholder' => (string) ($field['placeholder'] ?? ''),
            'suffix' => (string) ($field['suffix'] ?? ''),
            'show_if' => null,
            'default' => null
        ];
        if ($normalized['step'] <= 0 || $normalized['maxlength'] < 1) {
            throw new \InvalidArgumentException("Invalid step or length of the settings field {$name}.");
        }

        if (isset($field['show_if'])) {
            $condition = $field['show_if'];
            if (!is_array($condition) || !is_string($condition['field'] ?? null) || !array_key_exists('value', $condition)) {
                throw new \InvalidArgumentException("Invalid condition of the settings field {$name}.");
            }
            $normalized['show_if'] = ['field' => $condition['field'], 'values' => is_array($condition['value']) ? array_values($condition['value']) : [$condition['value']]];
        }

        if ($type !== 'heading') {
            $default = array_key_exists('default', $field) ? $field['default'] : self::emptyValue($normalized);
            if ($type === 'checkboxes' && is_array($default)) {
                $default = array_map('strval', $default);
            } elseif (in_array($type, ['select', 'radio'], true) && is_int($default)) {
                $default = (string) $default;
            }
            if (!self::fits($normalized, $default)) {
                throw new \InvalidArgumentException("Invalid default value of the settings field {$name}.");
            }
            $normalized['default'] = $default;
        }

        return $normalized;
    }

    /**
     * @return array{0:mixed,1:?string} Value and error (text key).
     */
    private static function parse(array $field, $raw): array
    {
        switch ($field['type']) {
            case 'toggle':
                return [in_array($raw, ['1', 1, true, 'on'], true), null];

            case 'checkboxes':
                $raw = is_array($raw) ? array_map('strval', array_filter($raw, 'is_scalar')) : [];
                $values = array_values(array_filter(array_map('strval', array_keys($field['options'])), static function ($option) use ($raw) {
                    return in_array($option, $raw, true);
                }));
                return [$values, null];

            case 'select':
            case 'radio':
                $raw = is_scalar($raw) ? (string) $raw : '';
                if ($raw === '' && !$field['required']) {
                    return ['', null];
                }
                return isset($field['options'][$raw]) ? [$raw, null] : ['', 'INVALID_VALUE'];

            case 'number':
                $raw = is_scalar($raw) ? trim(str_replace(',', '.', (string) $raw)) : '';
                if ($raw === '') {
                    return [null, null];
                }
                if (!is_numeric($raw)) {
                    return [null, 'NUMERIC_EXPECTED'];
                }
                $number = self::isInteger($field) ? (int) round((float) $raw) : (float) $raw;
                if (($field['min'] !== null && $number < $field['min']) || ($field['max'] !== null && $number > $field['max'])) {
                    return [null, 'INVALID_VALUE'];
                }
                return [$number, null];

            default:
                $raw = is_scalar($raw) ? (string) $raw : '';
                $value = $field['type'] === 'textarea'
                    ? trim(str_replace("\r\n", "\n", $raw))
                    : trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $raw));
                if (mb_strlen($value) > $field['maxlength']) {
                    return ['', 'INVALID_VALUE'];
                }
                if ($value !== '' && $field['type'] === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return ['', 'INVALID_EMAIL'];
                }
                if ($value !== '' && $field['type'] === 'url' && (!filter_var($value, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $value))) {
                    return ['', 'INVALID_VALUE'];
                }
                if ($value !== '' && $field['type'] === 'time' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
                    return ['', 'INVALID_VALUE'];
                }
                return [$value, null];
        }
    }

    private static function fits(array $field, $value): bool
    {
        switch ($field['type']) {
            case 'toggle':
                return is_bool($value);
            case 'checkboxes':
                return is_array($value) && array_diff(array_map('strval', $value), array_map('strval', array_keys($field['options']))) === [];
            case 'select':
            case 'radio':
                return is_string($value) && ($value === '' || isset($field['options'][$value]));
            case 'number':
                return $value === null || ((is_int($value) || is_float($value))
                    && ($field['min'] === null || $value >= $field['min'])
                    && ($field['max'] === null || $value <= $field['max']));
            default:
                return is_string($value);
        }
    }

    private static function emptyValue(array $field)
    {
        switch ($field['type']) {
            case 'toggle':
                return false;
            case 'checkboxes':
                return [];
            case 'number':
                return null;
            default:
                return '';
        }
    }

    private static function isEmpty($value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    private static function isInteger(array $field): bool
    {
        return floor($field['step']) === $field['step'];
    }
}
