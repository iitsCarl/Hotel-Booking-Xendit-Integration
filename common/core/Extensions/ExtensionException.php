<?php

namespace DevCarl\Common\Core\Extensions;

/**
 * Failure raised while reading, loading or migrating an extension.
 *
 * The reason is a stable code the administration maps to a translated
 * message; the exception message holds the detail written to the error log.
 */
final class ExtensionException extends \RuntimeException
{
    public const MANIFEST = 'manifest';
    public const INCOMPATIBLE = 'incompatible';
    public const CLASS_UNAVAILABLE = 'class';
    public const REGISTRATION = 'registration';
    public const MIGRATION = 'migration';
    public const STORAGE = 'storage';
    public const NOT_INSTALLED = 'not_installed';
    public const FILES_MISSING = 'files_missing';
    public const UPDATE_REQUIRED = 'update_required';

    /** @var string */
    private $reason;

    public function __construct(string $reason, string $message = '', ?\Throwable $previous = null)
    {
        parent::__construct($message !== '' ? $message : $reason, 0, $previous);
        $this->reason = $reason;
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
