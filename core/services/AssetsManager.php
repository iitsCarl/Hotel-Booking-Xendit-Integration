<?php

namespace DevCarl\Core\Services;

class AssetsManager
{
    private static $css = [];
    private static $js = [];
    private static $imagePreloads = [];

    /**
     * Add a CSS file path to the collection.
     *
     * @param string $path Path to the CSS file.
     */
    public static function addCss($path)
    {
        $path = trim((string) $path);
        if ($path === '' || in_array($path, self::$css, true)) {
            return;
        }

        self::$css[] = $path;
    }

    /**
     * Add a JavaScript file path to the collection.
     *
     * @param string $path Path to the JavaScript file.
     */
    public static function addJs($path)
    {
        $path = trim((string) $path);
        if ($path === '' || in_array($path, self::$js, true)) {
            return;
        }

        self::$js[] = $path;
    }

    /**
     * Preload an image the browser cannot discover early, such as a CSS
     * background that is usually the largest contentful paint element.
     *
     * @param string $url Image URL.
     * @param string $media Optional media query restricting the preload.
     */
    public static function preloadImage($url, $media = '')
    {
        $url = trim((string) $url);
        if ($url === '') {
            return;
        }

        self::$imagePreloads[$url . '|' . $media] = ['url' => $url, 'media' => trim((string) $media)];
    }

    /**
     * @return array<int, array{url: string, media: string}>
     */
    public static function getImagePreloads()
    {
        return array_values(self::$imagePreloads);
    }

    /**
     * Get the collection of added CSS file paths.
     *
     * @return array List of CSS file paths.
     */
    public static function getCss()
    {
        return self::$css;
    }

    /**
     * Get the collection of added JavaScript file paths.
     *
     * @return array List of JavaScript file paths.
     */
    public static function getJs()
    {
        return self::$js;
    }
}
