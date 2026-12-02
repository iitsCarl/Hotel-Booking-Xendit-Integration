<?php

namespace DevCarl\Admin\Models\DTO;

final class ModuleFormData
{
    private $values;

    public function __construct(array $values)
    {
        $this->values = $values;
    }

    public function has($key)
    {
        return array_key_exists($key, $this->values);
    }

    public function value($key, $default = null)
    {
        return $this->values[$key] ?? $default;
    }

    public function scalar($key, $default = '')
    {
        $value = $this->value($key, $default);
        return is_scalar($value) ? (string) $value : (string) $default;
    }

    public function arrayValue($key)
    {
        $value = $this->value($key);
        return is_array($value) ? $value : null;
    }
}
