<?php

namespace DevCarl\Common\Services;

use DevCarl\Common\Utils\FileUtils;
use DevCarl\Common\Utils\StrUtils;

class UploadService
{
    public const MAX_FILE_SIZE = 16777216;
    private const MAX_IMAGE_PIXELS = 25000000;

    /**
     * Request-local validation registry used by storeValidated().
     *
     * Keeping the trusted metadata here prevents callers from forging the
     * private fields returned by validate() while still allowing a stable
     * destination filename during a replacement.
     *
     * @var array<string, array<string, mixed>>
     */
    private static $validatedUploads = [];

    private const IMAGE_MIMES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp']
    ];

    private const DOCUMENT_MIMES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip'],
        'txt' => ['text/plain'],
        'csv' => ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'],
        'mp4' => ['video/mp4', 'application/octet-stream'],
        'mov' => ['video/quicktime', 'application/octet-stream'],
        'webm' => ['video/webm', 'application/octet-stream']
    ];

    /**
     * Return the application, PHP and effective limits applied to one upload.
     * A zero PHP value is treated as unlimited and therefore does not lower
     * the effective application limit.
     *
     * @return array<string, int>
     */
    public static function getUploadLimits()
    {
        $applicationMax = max(0, (int) self::MAX_FILE_SIZE);
        $serverFileMax = self::iniSizeToBytes(ini_get('upload_max_filesize'));
        $serverRequestMax = self::iniSizeToBytes(ini_get('post_max_size'));
        $effectiveCandidates = array_filter(
            [$applicationMax, $serverFileMax, $serverRequestMax],
            static function ($limit) {
                return $limit > 0;
            }
        );

        return [
            'application_max' => $applicationMax,
            'server_file_max' => $serverFileMax,
            'server_request_max' => $serverRequestMax,
            'effective_max' => $effectiveCandidates ? min($effectiveCandidates) : 0
        ];
    }

    /**
     * Validate an HTTP upload against a server-controlled extension allowlist.
     */
    public static function validate(array $file, array $allowedExtensions, $maxBytes = self::MAX_FILE_SIZE)
    {
        foreach (['name', 'tmp_name', 'error', 'size'] as $key) {
            if (!array_key_exists($key, $file)) {
                throw new \RuntimeException('Malformed upload.');
            }
        }

        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('The upload did not complete successfully.');
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException('Invalid upload source.');
        }

        $reportedSize = (int) $file['size'];
        $actualSize = @filesize($file['tmp_name']);
        if ($actualSize === false || $reportedSize !== (int) $actualSize) {
            throw new \RuntimeException('The uploaded file size is inconsistent.');
        }
        $size = (int) $actualSize;
        if ($size <= 0 || $size > (int) $maxBytes) {
            throw new \RuntimeException('The uploaded file has an invalid size.');
        }

        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $allowedExtensions = array_map('strtolower', array_values($allowedExtensions));
        if ($extension === '' || !in_array($extension, $allowedExtensions, true)) {
            throw new \RuntimeException('This file extension is not allowed.');
        }

        $mime = FileUtils::getFileMimeType($file['tmp_name']);
        $isImage = isset(self::IMAGE_MIMES[$extension]);
        $width = 0;
        $height = 0;

        if ($isImage) {
            $dimensions = @getimagesize($file['tmp_name']);
            if ($dimensions === false || !isset($dimensions['mime'])) {
                throw new \RuntimeException('The uploaded image is invalid.');
            }

            $mime = strtolower($dimensions['mime']);
            if (!in_array($mime, self::IMAGE_MIMES[$extension], true)) {
                throw new \RuntimeException('The image content does not match its extension.');
            }

            $width = (int) $dimensions[0];
            $height = (int) $dimensions[1];
            if ($width <= 0 || $height <= 0 || ($width * $height) > self::MAX_IMAGE_PIXELS) {
                throw new \RuntimeException('The image dimensions are not allowed.');
            }
        } else {
            $allowedMimes = self::DOCUMENT_MIMES[$extension] ?? [];
            if (!$allowedMimes || !in_array(strtolower((string) $mime), $allowedMimes, true)) {
                throw new \RuntimeException('The file content does not match its extension.');
            }
        }

        $baseName = StrUtils::textFormat(pathinfo((string) $file['name'], PATHINFO_FILENAME));
        if ($baseName === '') {
            $baseName = 'file';
        }

        $metadata = [
            'extension' => $extension,
            'mime' => $mime,
            'is_image' => $isImage,
            'width' => $width,
            'height' => $height,
            'size' => $size,
            'filename' => $baseName . '-' . bin2hex(random_bytes(4)) . '.' . $extension
        ];

        $validationToken = bin2hex(random_bytes(16));
        self::$validatedUploads[$validationToken] = [
            'tmp_name' => (string) $file['tmp_name'],
            'size' => $size,
            'metadata' => $metadata
        ];
        $metadata['_validation_token'] = $validationToken;

        return $metadata;
    }

    public static function store(array $file, $destinationDirectory, array $allowedExtensions)
    {
        $metadata = self::validate($file, $allowedExtensions);
        return self::storeValidated($file, $destinationDirectory, $metadata);
    }

    /**
     * Store an upload already checked by validate() during the same request.
     *
     * A one-use request-local token binds the metadata to the same PHP upload
     * without repeating MIME and image decoding. It is removed from returned data.
     */
    public static function storeValidated(array $file, $destinationDirectory, array $metadata)
    {
        [$tmpName, $filename, $trustedMetadata] = self::consumeValidatedUpload($file, $metadata);

        self::ensureDirectory($destinationDirectory);

        $destination = rtrim($destinationDirectory, '/\\') . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($tmpName, $destination)) {
            throw new \RuntimeException('Unable to store the uploaded file.');
        }
        @chmod($destination, 0644);

        $trustedMetadata['filename'] = $filename;
        $trustedMetadata['path'] = $destination;
        return $trustedMetadata;
    }

    /**
     * Resize an upload already validated during the same request.
     *
     * Unlike storeValidated(), the HTTP temporary file is read directly because
     * only the optimized output must be retained. The validation token remains
     * single-use and binds the operation to the exact PHP upload.
     */
    public static function storeValidatedResizedImage(
        array $file,
        $destinationDirectory,
        $maxWidth,
        $maxHeight,
        array $metadata,
        $generateWebp = true
    ) {
        [$tmpName, $filename, $trustedMetadata] = self::consumeValidatedUpload($file, $metadata);
        if (empty($trustedMetadata['is_image'])) {
            throw new \RuntimeException('The validated upload is not an image.');
        }

        self::ensureDirectory($destinationDirectory);
        $storedPath = FileUtils::imgResize(
            $tmpName,
            $destinationDirectory,
            (int) $maxWidth,
            (int) $maxHeight,
            null,
            $filename,
            (bool) $generateWebp
        );

        if ($storedPath === false || !is_file($storedPath)) {
            throw new \RuntimeException('Unable to process the uploaded image.');
        }

        $storedFilename = basename($storedPath);
        if ($storedFilename !== $filename) {
            $isWebpFallback = $trustedMetadata['extension'] === 'webp'
                && strtolower(pathinfo($storedFilename, PATHINFO_EXTENSION)) === 'png';
            if (!$isWebpFallback) {
                @unlink($storedPath);
                throw new \RuntimeException('Unable to process the uploaded image.');
            }
            $trustedMetadata['extension'] = 'png';
            $trustedMetadata['mime'] = 'image/png';
        }

        $dimensions = @getimagesize($storedPath);
        $storedSize = @filesize($storedPath);
        if (!is_array($dimensions) || $storedSize === false) {
            @unlink($storedPath);
            throw new \RuntimeException('Unable to read the processed image.');
        }

        $trustedMetadata['filename'] = $storedFilename;
        $trustedMetadata['width'] = (int) $dimensions[0];
        $trustedMetadata['height'] = (int) $dimensions[1];
        $trustedMetadata['mime'] = (string) ($dimensions['mime'] ?? $trustedMetadata['mime']);
        $trustedMetadata['size'] = (int) $storedSize;
        $trustedMetadata['primary_path'] = $storedPath;
        $trustedMetadata['optimized_path'] = FileUtils::preferredImagePath($storedPath);
        // Keep the historical optimized `path` while exposing both paths explicitly.
        $trustedMetadata['path'] = $trustedMetadata['optimized_path'];

        return $trustedMetadata;
    }

    public static function storeResizedImage(
        array $file,
        $destinationDirectory,
        $maxWidth,
        $maxHeight,
        $generateWebp = true
    )
    {
        $metadata = self::validate($file, array_keys(self::IMAGE_MIMES));
        return self::storeValidatedResizedImage(
            $file,
            $destinationDirectory,
            $maxWidth,
            $maxHeight,
            $metadata,
            $generateWebp
        );
    }

    /**
     * Consume a one-use validation and return trusted source/output metadata.
     */
    private static function consumeValidatedUpload(array $file, array $metadata)
    {
        $tmpName = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $validationToken = is_string($metadata['_validation_token'] ?? null)
            ? $metadata['_validation_token']
            : '';
        $validated = $validationToken !== ''
            ? (self::$validatedUploads[$validationToken] ?? null)
            : null;
        if ($validationToken !== '') {
            unset(self::$validatedUploads[$validationToken]);
        }

        $validatedTmpName = is_array($validated) ? (string) ($validated['tmp_name'] ?? '') : '';
        $validatedSize = is_array($validated) ? (int) ($validated['size'] ?? 0) : 0;
        $actualSize = $tmpName !== '' ? @filesize($tmpName) : false;
        if (
            (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || $tmpName === ''
            || $validatedTmpName === ''
            || !hash_equals($validatedTmpName, $tmpName)
            || !is_uploaded_file($tmpName)
            || $actualSize === false
            || (int) $actualSize !== $validatedSize
            || (int) ($file['size'] ?? 0) !== $validatedSize
            || !is_array($validated['metadata'] ?? null)
        ) {
            throw new \RuntimeException('The validated upload source is no longer available.');
        }

        $trustedMetadata = $validated['metadata'];
        $extension = strtolower((string) ($trustedMetadata['extension'] ?? ''));
        $requestedFilename = (string) ($metadata['filename'] ?? '');
        $filename = basename($requestedFilename);
        if (
            $extension === ''
            || $filename === ''
            || $filename === '.'
            || $filename === '..'
            || strlen($filename) > 255
            || strpbrk($requestedFilename, "/\\\0") !== false
            || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== $extension
            || strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== $extension
        ) {
            throw new \RuntimeException('The validated upload filename is invalid.');
        }

        return [$tmpName, $filename, $trustedMetadata];
    }

    /**
     * Convert a PHP shorthand ini value such as 16M or 1G to bytes.
     */
    private static function iniSizeToBytes($value)
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '-1') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;
        if ($number <= 0) {
            return 0;
        }

        $multipliers = [
            'k' => 1024,
            'm' => 1024 ** 2,
            'g' => 1024 ** 3,
            't' => 1024 ** 4
        ];
        $bytes = $number * ($multipliers[$unit] ?? 1);

        return (int) min($bytes, PHP_INT_MAX);
    }

    public static function ensureDirectory($directory)
    {
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create the upload directory.');
        }

        if (!is_writable($directory)) {
            throw new \RuntimeException('The upload directory is not writable.');
        }
    }
}
