<?php

namespace DevCarl\Common\Utils;

class PathUtils
{
    /**
     * Resolve an existing file and guarantee that it remains inside the root.
     */
    public static function resolveExistingFile($root, $relativePath)
    {
        $root = realpath($root);
        if ($root === false || !is_dir($root) || !is_string($relativePath)) {
            return false;
        }

        $relativePath = rawurldecode($relativePath);
        if (strpos($relativePath, "\0") !== false) {
            return false;
        }

        $relativePath = str_replace('\\', '/', $relativePath);
        $segments = explode('/', trim($relativePath, '/'));
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        $path = realpath($root . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments));
        if ($path === false || !is_file($path)) {
            return false;
        }

        return self::isWithin($root, $path) ? $path : false;
    }

    /**
     * Resolve a browser URL that points into public/medias/uploads.
     */
    public static function resolvePublicUpload($uploadsRoot, $url)
    {
        if (!is_string($url)) {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path)) {
            return false;
        }

        $normalized = '/' . ltrim(str_replace('\\', '/', $path), '/');
        $marker = '/medias/uploads/';
        $position = strpos($normalized, $marker);
        if ($position === false) {
            return false;
        }

        $relativePath = substr($normalized, $position + strlen($marker));
        return self::resolveExistingFile($uploadsRoot, $relativePath);
    }

    /**
     * Check that an existing path is strictly below an existing directory.
     */
    public static function isWithin($root, $path)
    {
        $root = realpath((string) $root);
        $path = realpath((string) $path);
        if ($root === false || $path === false || !is_dir($root)) {
            return false;
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return strpos($path, $rootPrefix) === 0;
    }
}
