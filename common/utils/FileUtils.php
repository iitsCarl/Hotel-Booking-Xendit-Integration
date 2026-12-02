<?php

namespace DevCarl\Common\Utils;

/**
 * Class FileUtils
 * - imgResize
 * - getFileMimeType
 * - preferredImagePath
 * - fileSizeConvert
 * - isRwx
 * - getNewSize
 */

class FileUtils
{
    /**
     * Resizes an image, corrects EXIF orientation, and optionally adds a watermark.
     * Accepts JPEG/PNG/GIF and now WEBP as source. Saves the resized image in the
     * original format and can also write a WEBP sidecar for JPEG and PNG sources.
     * Animated GIFs are copied unchanged because GD cannot preserve their frames.
     *
     * @param string      $source_file Path to the source image.
     * @param string      $dest_dir    Destination directory.
     * @param int         $max_w       Maximum width.
     * @param int         $max_h       Maximum height.
     * @param string|null $stamp_file  Optional watermark image.
     * @param string|null $outputFilename Optional safe output filename.
     * @param bool        $generateWebp Whether to generate a WEBP sidecar.
     * @return string|bool Path to resized image (original format) or false on failure.
     */
    public static function imgResize($source_file, $dest_dir, $max_w, $max_h, $stamp_file = null, $outputFilename = null, $generateWebp = true)
    {
        $max_w = max(1, min(10000, (int) $max_w));
        $max_h = max(1, min(10000, (int) $max_h));

        if (substr($dest_dir, -1) !== '/') {
            $dest_dir .= '/';
        }

        if (!is_file($source_file) || !is_dir($dest_dir)) {
            return false;
        }

        $filename         = $outputFilename !== null ? basename($outputFilename) : basename($source_file);
        $filename_no_ext  = pathinfo($filename, PATHINFO_FILENAME);

        $im_size = @getimagesize($source_file);
        if ($im_size === false) {
            return false;
        }
        [$w, $h] = [$im_size[0], $im_size[1]];
        if ($w <= 0 || $h <= 0 || ($w * $h) > 40000000) {
            return false;
        }
        $im_type = $im_size[2];

        if ($im_type === IMAGETYPE_GIF && self::isAnimatedGif($source_file)) {
            if ($outputFilename !== null && strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'gif') {
                return false;
            }
            if ($stamp_file && is_file($stamp_file)) {
                return false;
            }

            $primaryPath = $dest_dir . $filename;
            $temporaryPath = self::temporaryImagePath($dest_dir);
            if ($temporaryPath === false || !@copy($source_file, $temporaryPath)) {
                if (is_string($temporaryPath) && is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
                return false;
            }

            return self::installImageOutputs([
                ['temporary' => $temporaryPath, 'final' => $primaryPath]
            ]) ? $primaryPath : false;
        }

        $rotate_angle = 0;

        // EXIF orientation for JPEG only
        if ($im_type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($source_file);
            if (!empty($exif['Orientation'])) {
                switch ($exif['Orientation']) {
                    case 3:
                        $rotate_angle = 180;
                        break;
                    case 6:
                        $rotate_angle = -90;
                        [$w, $h] = [$h, $w];
                        break;
                    case 8:
                        $rotate_angle = 90;
                        [$w, $h] = [$h, $w];
                        break;
                }
            }
        }

        [$new_w, $new_h] = self::getNewSize($w, $h, $max_w, $max_h);

        if (!self::hasEnoughMemoryForImage($w, $h, $new_w, $new_h)) {
            return false;
        }

        // Load source (add WEBP)
        switch ($im_type) {
            case IMAGETYPE_JPEG:
                if (!function_exists('imagecreatefromjpeg')) return false;
                $tmp_image = @imagecreatefromjpeg($source_file);
                break;
            case IMAGETYPE_PNG:
                if (!function_exists('imagecreatefrompng')) return false;
                $tmp_image = @imagecreatefrompng($source_file);
                break;
            case IMAGETYPE_GIF:
                if (!function_exists('imagecreatefromgif')) return false;
                $tmp_image = @imagecreatefromgif($source_file);
                break;
            case IMAGETYPE_WEBP:
                if (!function_exists('imagecreatefromwebp')) return false;
                $tmp_image = @imagecreatefromwebp($source_file);
                break;
            default:
                return false;
        }
        if (!$tmp_image) return false;

        // Rotate if needed
        if ($rotate_angle !== 0) {
            $rotated = @imagerotate($tmp_image, $rotate_angle, 0);
            if ($rotated) {
                imagedestroy($tmp_image);
                $tmp_image = $rotated;
            }
        }

        // Create destination
        $new_image = imagecreatetruecolor($new_w, $new_h);

        // Preserve alpha for formats that support it (PNG/WEBP/GIF when palette not used)
        if (in_array($im_type, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            imagealphablending($new_image, false);
            imagesavealpha($new_image, true);
            $trans_colour = imagecolorallocatealpha($new_image, 0, 0, 0, 127);
            imagefill($new_image, 0, 0, $trans_colour);
        }

        imagecopyresampled($new_image, $tmp_image, 0, 0, 0, 0, $new_w, $new_h, $w, $h);

        // Watermark
        if ($stamp_file && is_file($stamp_file)) {
            $stamp_size = @getimagesize($stamp_file);
            if ($stamp_size !== false) {
                [$sw, $sh, $s_type] = [$stamp_size[0], $stamp_size[1], $stamp_size[2]];

                switch ($s_type) {
                    case IMAGETYPE_JPEG:
                        $tmp_stamp = @imagecreatefromjpeg($stamp_file);
                        break;
                    case IMAGETYPE_PNG:
                        $tmp_stamp = @imagecreatefrompng($stamp_file);
                        break;
                    case IMAGETYPE_GIF:
                        $tmp_stamp = @imagecreatefromgif($stamp_file);
                        break;
                    case IMAGETYPE_WEBP:
                        $tmp_stamp = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($stamp_file) : null;
                        break;
                    default:
                        $tmp_stamp = null;
                }

                if ($tmp_stamp) {
                    $new_sw   = (int) round($sw * $new_w / $max_w);
                    $new_sw   = max(1, min($new_sw, $new_w)); // safety
                    $new_sh   = (int) round($new_sw * $sh / $sw);
                    $new_sh   = max(1, min($new_sh, $new_h)); // safety
                    $new_stamp = imagecreatetruecolor($new_sw, $new_sh);

                    // preserve alpha on watermark if PNG/WEBP/GIF
                    if (in_array($s_type, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
                        imagealphablending($new_stamp, false);
                        imagesavealpha($new_stamp, true);
                        $trans_colour2 = imagecolorallocatealpha($new_stamp, 0, 0, 0, 127);
                        imagefill($new_stamp, 0, 0, $trans_colour2);
                    }

                    imagecopyresampled($new_stamp, $tmp_stamp, 0, 0, 0, 0, $new_sw, $new_sh, $sw, $sh);

                    // bottom-right 10px padding
                    imagecopy($new_image, $new_stamp, $new_w - $new_sw - 10, $new_h - $new_sh - 10, 0, 0, $new_sw, $new_sh);

                    imagedestroy($new_stamp);
                    imagedestroy($tmp_stamp);
                }
            }
        }

        // Encode to temporary files first so an existing output remains
        // recoverable if one of the encoders or final renames fails.
        $primary_path = $dest_dir . $filename;
        $temporary_primary_path = self::temporaryImagePath($dest_dir);
        if ($temporary_primary_path === false) {
            imagedestroy($new_image);
            imagedestroy($tmp_image);
            return false;
        }

        $primary_saved = false;
        switch ($im_type) {
            case IMAGETYPE_JPEG:
                $primary_saved = @imagejpeg($new_image, $temporary_primary_path, 80);
                break;
            case IMAGETYPE_PNG:
                // compression 0 (no) to 9 (max); 8 is a good trade-off
                $primary_saved = @imagepng($new_image, $temporary_primary_path, 8);
                break;
            case IMAGETYPE_GIF:
                $primary_saved = @imagegif($new_image, $temporary_primary_path);
                break;
            case IMAGETYPE_WEBP:
                if (!function_exists('imagewebp')) {
                    // If GD lacks WebP encode support, fallback to PNG to avoid failure
                    $primary_path = $dest_dir . $filename_no_ext . '.png';
                    $primary_saved = @imagepng($new_image, $temporary_primary_path, 8);
                } else {
                    // Quality 0..100
                    $primary_saved = @imagewebp($new_image, $temporary_primary_path, 80);
                }
                break;
        }

        if (!$primary_saved || !is_file($temporary_primary_path)) {
            // Something went wrong while saving
            @unlink($temporary_primary_path);
            imagedestroy($new_image);
            imagedestroy($tmp_image);
            return false;
        }

        $outputs = [
            ['temporary' => $temporary_primary_path, 'final' => $primary_path]
        ];

        // A GIF sidecar would contain only GD's first frame and break the animation.
        if ($generateWebp && in_array($im_type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) && function_exists('imagewebp')) {
            $webp_path = $dest_dir . $filename_no_ext . '.webp';
            $temporary_webp_path = self::temporaryImagePath($dest_dir);
            $webp_saved = $temporary_webp_path !== false
                && @imagewebp($new_image, $temporary_webp_path, 80);
            if (!$webp_saved || !is_string($temporary_webp_path) || !is_file($temporary_webp_path)) {
                if (is_string($temporary_webp_path) && is_file($temporary_webp_path)) {
                    @unlink($temporary_webp_path);
                }
                @unlink($temporary_primary_path);
                imagedestroy($new_image);
                imagedestroy($tmp_image);
                return false;
            }
            $outputs[] = ['temporary' => $temporary_webp_path, 'final' => $webp_path];
        }

        imagedestroy($new_image);
        imagedestroy($tmp_image);

        return self::installImageOutputs($outputs) ? $primary_path : false;
    }

    /**
     * Detect a multi-frame GIF without decoding it through GD.
     */
    private static function isAnimatedGif($path)
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            $header = fread($handle, 13);
            if (strlen($header) !== 13 || !in_array(substr($header, 0, 6), ['GIF87a', 'GIF89a'], true)) {
                return false;
            }

            $packed = ord($header[10]);
            if (($packed & 0x80) !== 0 && !self::skipGifBytes($handle, 3 * (1 << (($packed & 0x07) + 1)))) {
                return false;
            }

            $frames = 0;
            while (!feof($handle)) {
                $marker = fread($handle, 1);
                if ($marker === '' || $marker === false || $marker === "\x3B") {
                    break;
                }

                if ($marker === "\x21") {
                    if (fread($handle, 1) === false || !self::skipGifSubBlocks($handle)) {
                        return false;
                    }
                    continue;
                }

                if ($marker !== "\x2C") {
                    return false;
                }

                $descriptor = fread($handle, 9);
                if (strlen($descriptor) !== 9) {
                    return false;
                }
                $frames++;
                if ($frames > 1) {
                    return true;
                }

                $imagePacked = ord($descriptor[8]);
                if (($imagePacked & 0x80) !== 0
                    && !self::skipGifBytes($handle, 3 * (1 << (($imagePacked & 0x07) + 1)))
                ) {
                    return false;
                }
                if (strlen((string) fread($handle, 1)) !== 1 || !self::skipGifSubBlocks($handle)) {
                    return false;
                }
            }
        } finally {
            fclose($handle);
        }

        return false;
    }

    private static function skipGifSubBlocks($handle)
    {
        while (!feof($handle)) {
            $lengthByte = fread($handle, 1);
            if (strlen((string) $lengthByte) !== 1) {
                return false;
            }
            $length = ord($lengthByte);
            if ($length === 0) {
                return true;
            }
            if (!self::skipGifBytes($handle, $length)) {
                return false;
            }
        }

        return false;
    }

    private static function skipGifBytes($handle, $length)
    {
        $length = (int) $length;
        if ($length <= 0) {
            return true;
        }
        if (@fseek($handle, $length, SEEK_CUR) === 0) {
            return true;
        }

        while ($length > 0 && !feof($handle)) {
            $chunk = fread($handle, min(8192, $length));
            if ($chunk === false || $chunk === '') {
                return false;
            }
            $length -= strlen($chunk);
        }
        return $length === 0;
    }

    /**
     * Keep enough headroom for GD's decoded source and destination buffers.
     */
    private static function hasEnoughMemoryForImage($sourceWidth, $sourceHeight, $targetWidth, $targetHeight)
    {
        $limit = self::phpMemoryLimitBytes();
        if ($limit <= 0) {
            return true;
        }

        $sourcePixels = max(1, (int) $sourceWidth) * max(1, (int) $sourceHeight);
        $targetPixels = max(1, (int) $targetWidth) * max(1, (int) $targetHeight);
        $estimatedBytes = (($sourcePixels + $targetPixels) * 6) + (16 * 1024 * 1024);
        $availableBytes = max(0, $limit - (int) memory_get_usage(true));

        return $estimatedBytes <= (int) floor($availableBytes * 0.8);
    }

    private static function phpMemoryLimitBytes()
    {
        $value = trim((string) ini_get('memory_limit'));
        if ($value === '' || $value === '-1') {
            return -1;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;
        if ($unit === 'g') {
            $number *= 1024;
            $unit = 'm';
        }
        if ($unit === 'm') {
            $number *= 1024;
            $unit = 'k';
        }
        if ($unit === 'k') {
            $number *= 1024;
        }

        return $number > 0 ? (int) floor($number) : -1;
    }

    private static function temporaryImagePath($directory)
    {
        $path = @tempnam($directory, '.devcarl-img-');
        return is_string($path) && $path !== '' ? $path : false;
    }

    /**
     * Atomically install one or more encoded outputs and restore prior files on failure.
     */
    private static function installImageOutputs(array $outputs)
    {
        $backups = [];
        $installed = [];
        $finalPaths = [];

        try {
            foreach ($outputs as $index => $output) {
                $temporary = (string) ($output['temporary'] ?? '');
                $final = (string) ($output['final'] ?? '');
                if ($temporary === '' || $final === '' || !is_file($temporary) || isset($finalPaths[$final])) {
                    throw new \RuntimeException('The encoded image output is unavailable.');
                }
                $finalPaths[$final] = true;
                if (is_file($final) || is_link($final)) {
                    $backup = $final . '.devcarl-backup-' . bin2hex(random_bytes(6));
                    if (!@rename($final, $backup)) {
                        throw new \RuntimeException('Unable to back up the existing image output.');
                    }
                    $backups[$index] = ['backup' => $backup, 'final' => $final];
                }
            }

            foreach ($outputs as $index => $output) {
                $temporary = (string) $output['temporary'];
                $final = (string) $output['final'];
                if (!@rename($temporary, $final)) {
                    throw new \RuntimeException('Unable to install the encoded image output.');
                }
                @chmod($final, 0644);
                $installed[$index] = $final;
            }
        } catch (\Throwable $exception) {
            foreach (array_reverse($installed, true) as $final) {
                if ((is_file($final) || is_link($final)) && !@unlink($final)) {
                    error_log('Unable to remove a failed encoded image output: ' . $final);
                }
            }
            foreach (array_reverse($backups, true) as $paths) {
                if ((is_file($paths['final']) || is_link($paths['final'])) && !@unlink($paths['final'])) {
                    error_log('Unable to clear a failed image output before restoration: ' . $paths['final']);
                    continue;
                }
                if (!@rename($paths['backup'], $paths['final'])) {
                    error_log('Unable to restore an encoded image backup: ' . $paths['backup']);
                }
            }
            foreach ($outputs as $output) {
                $temporary = (string) ($output['temporary'] ?? '');
                if ($temporary !== '' && is_file($temporary)) {
                    @unlink($temporary);
                }
            }
            return false;
        }

        foreach ($backups as $paths) {
            if (!@unlink($paths['backup'])) {
                error_log('Unable to remove an encoded image backup: ' . $paths['backup']);
            }
        }

        return true;
    }

    /**
     * Gets the MIME type of a file.
     *
     * @param string $file The path to the file.
     * @return string The MIME type of the file.
     */
    public static function getFileMimeType($file)
    {
        $type = 'application/octet-stream';
        if (function_exists('finfo_file')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $type = finfo_file($finfo, $file);
            finfo_close($finfo);
        } elseif (function_exists('mime_content_type')) {
            $type = mime_content_type($file);
        } else {
            $dim = @getimagesize($file);
            if (is_array($dim) && isset($dim['mime'])) {
                $type = $dim['mime'];
            }
        }

        return is_string($type) && $type !== '' ? strtolower($type) : 'application/octet-stream';
    }

    /**
     * Prefer an existing WEBP sidecar for JPEG/PNG assets.
     *
     * GIF is deliberately excluded because the GD-generated sidecar would only
     * contain its first frame and would replace an animated image with a still one.
     *
     * @param string $absolutePath Absolute path to the primary image.
     * @return string Absolute path to the preferred image.
     */
    public static function preferredImagePath($absolutePath)
    {
        $absolutePath = (string) $absolutePath;
        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        if (!in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            return $absolutePath;
        }

        $webpPath = preg_replace('/\.[^.]+$/', '.webp', $absolutePath);
        return is_string($webpPath) && is_file($webpPath) ? $webpPath : $absolutePath;
    }

    /**
     * Public URL of a file stored under public/, versioned by its modification
     * time. Replacing a media keeps its filename, so an unversioned URL would
     * stay cached by browsers and proxies after the replacement.
     *
     * @param string $absolutePath Absolute path of an existing file under public/.
     * @return string Root-relative URL, or an empty string outside public/.
     */
    public static function publicFileUrl($absolutePath)
    {
        $absolutePath = str_replace('\\', '/', (string) $absolutePath);
        $publicRoot = SYSBASE . 'public/';
        if (strpos($absolutePath, $publicRoot) !== 0) {
            return '';
        }

        $url = DOCBASE . substr($absolutePath, strlen($publicRoot));
        $modifiedAt = @filemtime($absolutePath);
        return $modifiedAt ? $url . '?v=' . (int) $modifiedAt : $url;
    }

    /**
     * Units of the file sizes and their decimal separator, in the languages of
     * the administration: bytes, kilobytes, megabytes, gigabytes, terabytes.
     */
    private const SIZE_UNITS = [
        'en' => [['bytes', 'KB', 'MB', 'GB', 'TB'], '.'],
        'fr' => [['octets', 'Ko', 'Mo', 'Go', 'To'], ','],
        'es' => [['bytes', 'KB', 'MB', 'GB', 'TB'], ','],
        'pt' => [['bytes', 'KB', 'MB', 'GB', 'TB'], ','],
        'nl' => [['bytes', 'KB', 'MB', 'GB', 'TB'], ','],
        'ru' => [['байт', 'КБ', 'МБ', 'ГБ', 'ТБ'], ','],
        'tr' => [['bayt', 'KB', 'MB', 'GB', 'TB'], ',']
    ];

    /**
     * Converts a file size in bytes to a human-readable format, in the language
     * of the administration ("2.5 MB", "2,5 Mo"), English when it has none.
     *
     * @param float $bytes The size in bytes.
     * @param string|null $language Two letters; the language of the administration by default.
     * @return string The formatted size.
     */
    public static function fileSizeConvert($bytes, ?string $language = null)
    {
        $language = $language ?? (defined('PMS_ADMIN_LANG_FILE') ? substr((string) PMS_ADMIN_LANG_FILE, 0, 2) : 'en');
        [$units, $separator] = self::SIZE_UNITS[$language] ?? self::SIZE_UNITS['en'];
        $bytes = max(0, (float) $bytes);
        for ($power = 4; $power > 0; $power--) {
            if ($bytes >= pow(1024, $power)) {
                return str_replace('.', $separator, strval(round($bytes / pow(1024, $power), 2))) . ' ' . $units[$power];
            }
        }

        return str_replace('.', $separator, strval(round($bytes, 2))) . ' ' . $units[0];
    }

    /**
     * Checks if a file has read, write, and execute permissions (777).
     *
     * @param string $file The file path.
     * @return bool True if the file has 777 permissions, false otherwise.
     */
    public static function isRwx($file)
    {
        return (file_exists($file) && substr(sprintf('%o', fileperms($file)), -3) === '777');
    }

    /**
     * Returns new width and height values for an image, respecting max limits.
     *
     * @param int $w The current width.
     * @param int $h The current height.
     * @param int $max_w The maximum width.
     * @param int $max_h The maximum height.
     * @return array An array containing the new width and height.
     */
    public static function getNewSize($w, $h, $max_w, $max_h)
    {
        $w = max(1, (int) $w);
        $h = max(1, (int) $h);
        $max_w = max(1, (int) $max_w);
        $max_h = max(1, (int) $max_h);
        $ratio = min(1, $max_w / $w, $max_h / $h);

        return [
            max(1, (int) round($w * $ratio)),
            max(1, (int) round($h * $ratio))
        ];
    }
}
