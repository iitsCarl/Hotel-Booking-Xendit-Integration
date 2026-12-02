<?php

namespace DevCarl\Core\Services;

/**
 * Shared data registry kept as a front-extension point for custom widgets.
 */
class WidgetData
{
    private static $data = [];

    public static function set($key, $value)
    {
        self::$data[$key] = $value;
    }

    public static function get($key)
    {
        return self::$data[$key] ?? null;
    }
}
