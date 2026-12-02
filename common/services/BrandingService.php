<?php

namespace DevCarl\Common\Services;

final class BrandingService
{
    private const MAX_UPLOAD_BYTES = 1048576;

    private const ASSETS = [
        'logo' => [
            'field' => 'branding_logo',
            'filename' => 'logo.png'
        ],
        'footer_logo' => [
            'field' => 'branding_footer_logo',
            'filename' => 'footer-logo.png'
        ],
        'email_banner' => [
            'field' => 'branding_email_banner',
            'filename' => 'header-mail.png'
        ],
        'favicon' => [
            'field' => 'branding_favicon',
            'filename' => 'favicon.png'
        ]
    ];

    /** Colors of the default theme, when a template does not declare its own. */
    private const TEMPLATE_COLORS = ['main' => '#22235a', 'highlight' => '#7a6bd1'];

    private $rootPath;
    private $docbase;
    private $template;
    private $uploadInspection;
    private $uploadInspectionFingerprint = '';

    public function __construct($rootPath = null, $docbase = null, $template = null)
    {
        $rootPath = is_string($rootPath) && $rootPath !== ''
            ? $rootPath
            : (defined('SYSBASE') ? SYSBASE : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
        $this->rootPath = rtrim($rootPath, '/\\') . DIRECTORY_SEPARATOR;
        $this->docbase = is_string($docbase)
            ? $docbase
            : (defined('DOCBASE') ? DOCBASE : '/');
        $this->template = is_string($template) && preg_match('/^[a-z0-9_-]+$/i', $template)
            ? $template
            : (defined('PMS_TEMPLATE') && preg_match('/^[a-z0-9_-]+$/i', PMS_TEMPLATE) ? PMS_TEMPLATE : 'default');
    }

    public static function current()
    {
        static $instance;

        if (!$instance instanceof self) {
            $instance = new self();
        }

        return $instance;
    }

    public function getAssetUrl($asset)
    {
        $definition = $this->assetDefinition($asset);
        if ($definition === null) {
            return '';
        }

        $override = $this->brandingDirectory() . $definition['filename'];
        if (is_file($override)) {
            return $this->publicUrl('branding/' . $definition['filename']) . '?v=' . (int) @filemtime($override);
        }

        return $this->publicUrl('assets/images/' . $definition['filename']);
    }

    public function getAssetPath($asset)
    {
        $definition = $this->assetDefinition($asset);
        if ($definition === null) {
            return '';
        }

        $override = $this->brandingDirectory() . $definition['filename'];
        if (is_file($override)) {
            return $override;
        }

        return $this->fallbackAssetPath($definition);
    }

    public function getAssetStates()
    {
        $states = [];
        foreach (array_keys(self::ASSETS) as $asset) {
            $definition = self::ASSETS[$asset];
            $override = $this->brandingDirectory() . $definition['filename'];
            $states[$asset] = [
                'url' => $this->getAssetUrl($asset),
                'custom' => is_file($override),
                'filename' => $definition['filename']
            ];
        }

        return $states;
    }

    /**
     * Brand colors of the active template, which a color left empty in the
     * settings inherits: the --main-color and --highlight-color of the :root
     * block of its stylesheet.
     *
     * @return array{main:string,highlight:string}
     */
    public function getTemplateColors()
    {
        $colors = self::TEMPLATE_COLORS;
        $stylesheet = $this->rootPath . 'templates' . DIRECTORY_SEPARATOR . $this->template . DIRECTORY_SEPARATOR
            . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'style.css';
        $css = is_file($stylesheet) ? (string) file_get_contents($stylesheet, false, null, 0, 65536) : '';
        if (preg_match('/:root\s*\{([^}]*)\}/', $css, $root)) {
            foreach (['main' => '--main-color', 'highlight' => '--highlight-color'] as $key => $variable) {
                if (preg_match('/' . preg_quote($variable, '/') . '\s*:\s*(#[0-9a-f]{6})\b/i', $root[1], $match)) {
                    $colors[$key] = strtolower($match[1]);
                }
            }
        }

        return $colors;
    }

    public function getCssVariables()
    {
        $variables = [];
        $colors = [
            '--main-color' => defined('PMS_MAIN_COLOR') ? PMS_MAIN_COLOR : '',
            '--highlight-color' => defined('PMS_HIGHLIGHT_COLOR') ? PMS_HIGHLIGHT_COLOR : ''
        ];

        foreach ($colors as $name => $value) {
            $value = strtolower(trim((string) $value));
            if (preg_match('/^#[0-9a-f]{6}$/', $value)) {
                $variables[] = $name . ': ' . $value . ';';
            }
        }

        return $variables ? ':root {' . implode('', $variables) . '}' : '';
    }

    /**
     * Return field => translation-key errors for branding uploads.
     */
    public function validateUploads(array $files)
    {
        [, $errors] = $this->inspectUploads($files);

        return $errors;
    }

    /**
     * Store optimized PNG overrides and remove requested overrides.
     *
     * All uploads are processed before an existing asset is touched. Replacements
     * are then installed on the same filesystem so each rename stays atomic.
     *
     * @return bool Whether at least one asset changed.
     */
    public function saveAssets(array $files, array $removeAssets = [])
    {
        [$uploads, $errors] = $this->inspectUploads($files);
        // Validation tokens are single-use; never reuse this inspection after a save attempt.
        $this->uploadInspection = null;
        $this->uploadInspectionFingerprint = '';
        if ($errors) {
            throw new \RuntimeException('Invalid branding upload.');
        }

        $removeAssets = array_values(array_intersect(
            array_keys(self::ASSETS),
            array_values(array_filter($removeAssets, 'is_string'))
        ));

        $hasExistingRemoval = false;
        foreach ($removeAssets as $asset) {
            if (!isset($uploads[$asset]) && is_file($this->brandingDirectory() . self::ASSETS[$asset]['filename'])) {
                $hasExistingRemoval = true;
                break;
            }
        }

        if (!$uploads && !$hasExistingRemoval) {
            return false;
        }

        UploadService::ensureDirectory($this->brandingDirectory());
        $staged = [];
        $backups = [];
        $installed = [];
        try {
            foreach ($uploads as $asset => $upload) {
                $temporaryFilename = '.branding-stage-' . bin2hex(random_bytes(8)) . '.png';
                [$maxWidth, $maxHeight] = $this->assetMaximumDimensions($asset, $upload['metadata']);
                $upload['metadata']['filename'] = $temporaryFilename;
                $stored = UploadService::storeValidatedResizedImage(
                    $upload['file'],
                    $this->brandingDirectory(),
                    $maxWidth,
                    $maxHeight,
                    $upload['metadata'],
                    false
                );
                $temporaryPath = (string) ($stored['primary_path'] ?? '');
                if ($temporaryPath === '' || !is_file($temporaryPath)) {
                    throw new \RuntimeException('Unable to optimize the branding image.');
                }
                @chmod($temporaryPath, 0644);
                $staged[$asset] = $temporaryPath;
            }

            $changedAssets = array_values(array_unique(array_merge(array_keys($uploads), $removeAssets)));
            foreach ($changedAssets as $asset) {
                $destination = $this->brandingDirectory() . self::ASSETS[$asset]['filename'];
                if (!is_file($destination)) {
                    continue;
                }

                $backup = $this->brandingDirectory()
                    . '.branding-backup-' . bin2hex(random_bytes(8)) . '.tmp';
                if (!@rename($destination, $backup)) {
                    throw new \RuntimeException('Unable to prepare the branding image replacement.');
                }
                $backups[$asset] = $backup;
            }

            foreach ($staged as $asset => $temporaryPath) {
                $destination = $this->brandingDirectory() . self::ASSETS[$asset]['filename'];
                if (!@rename($temporaryPath, $destination)) {
                    throw new \RuntimeException('Unable to replace the branding image.');
                }
                @chmod($destination, 0644);
                $installed[$asset] = $destination;
                unset($staged[$asset]);
            }

            foreach ($backups as $asset => $backup) {
                if (!@unlink($backup)) {
                    error_log('Unable to remove a completed branding backup: ' . $backup);
                    continue;
                }
                unset($backups[$asset]);
            }
        } catch (\Throwable $exception) {
            foreach ($installed as $asset => $destination) {
                if (is_file($destination) && !@unlink($destination)) {
                    error_log('Unable to remove a failed branding replacement: ' . $destination);
                }
            }
            foreach ($backups as $asset => $backup) {
                $destination = $this->brandingDirectory() . self::ASSETS[$asset]['filename'];
                if (is_file($destination) && !@unlink($destination)) {
                    error_log('Unable to clear a failed branding replacement before restoration: ' . $destination);
                    continue;
                }
                if (@rename($backup, $destination)) {
                    @chmod($destination, 0644);
                    unset($backups[$asset]);
                } else {
                    error_log('Unable to restore a branding backup: ' . $backup);
                }
            }

            throw new \RuntimeException('Unable to update the branding images.', 0, $exception);
        } finally {
            foreach ($staged as $temporaryPath) {
                if (is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
            }
        }

        return true;
    }

    /**
     * Return valid uploads keyed by asset and field errors keyed by input name.
     */
    private function inspectUploads(array $files)
    {
        $fingerprint = $this->uploadFingerprint($files);
        if (is_array($this->uploadInspection)
            && $this->uploadInspectionFingerprint !== ''
            && hash_equals($this->uploadInspectionFingerprint, $fingerprint)
        ) {
            return $this->uploadInspection;
        }

        $uploads = [];
        $errors = [];
        foreach (self::ASSETS as $asset => $definition) {
            $field = $definition['field'];
            if (!isset($files[$field]) || !is_array($files[$field])) {
                continue;
            }

            $file = $files[$field];
            $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            if (!is_scalar($uploadError)) {
                $errors[$field] = 'BRANDING_INVALID_IMAGE';
                continue;
            }
            if ((int) $uploadError === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            try {
                $metadata = UploadService::validate($file, ['png'], self::MAX_UPLOAD_BYTES);
                if ($asset === 'favicon' && ($metadata['width'] !== 32 || $metadata['height'] !== 32)) {
                    $errors[$field] = 'BRANDING_FAVICON_SIZE_ERROR';
                    continue;
                }
                $uploads[$asset] = ['file' => $file, 'metadata' => $metadata];
            } catch (\Throwable $exception) {
                $errors[$field] = 'BRANDING_INVALID_IMAGE';
            }
        }

        $this->uploadInspectionFingerprint = $fingerprint;
        $this->uploadInspection = [$uploads, $errors];

        return $this->uploadInspection;
    }

    private function uploadFingerprint(array $files)
    {
        $data = [];
        foreach (self::ASSETS as $definition) {
            $field = $definition['field'];
            $file = isset($files[$field]) && is_array($files[$field]) ? $files[$field] : [];
            foreach (['name', 'tmp_name', 'error', 'size'] as $key) {
                $value = $file[$key] ?? null;
                $data[$field][$key] = is_scalar($value) || $value === null
                    ? (string) $value
                    : gettype($value);
            }
        }

        return hash('sha256', json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Use the template asset as the visual contract without ever upscaling the upload.
     */
    private function assetMaximumDimensions($asset, array $metadata)
    {
        if ($asset === 'favicon') {
            return [32, 32];
        }

        $definition = self::ASSETS[$asset];
        $fallback = $this->fallbackAssetPath($definition);
        if ($fallback !== '') {
            $dimensions = @getimagesize($fallback);
            if (is_array($dimensions) && (int) $dimensions[0] > 0 && (int) $dimensions[1] > 0) {
                return [(int) $dimensions[0], (int) $dimensions[1]];
            }
        }

        return [(int) $metadata['width'], (int) $metadata['height']];
    }

    private function fallbackAssetPath(array $definition)
    {
        foreach (array_unique([$this->template, 'default']) as $template) {
            $fallback = $this->rootPath . 'templates' . DIRECTORY_SEPARATOR . $template
                . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images'
                . DIRECTORY_SEPARATOR . $definition['filename'];
            if (is_file($fallback)) {
                return $fallback;
            }
        }

        return '';
    }

    private function assetDefinition($asset)
    {
        return is_string($asset) && isset(self::ASSETS[$asset]) ? self::ASSETS[$asset] : null;
    }

    private function brandingDirectory()
    {
        return $this->rootPath . 'public' . DIRECTORY_SEPARATOR . 'branding' . DIRECTORY_SEPARATOR;
    }

    private function publicUrl($path)
    {
        $base = rtrim((string) $this->docbase, '/');
        return ($base === '' ? '' : $base) . '/' . ltrim($path, '/');
    }
}
