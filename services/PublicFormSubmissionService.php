<?php

namespace DevCarl\Services;

use DOMDocument;
use DevCarl\Common\Services\DemoVisitors;
use DevCarl\Common\Utils\DbUtils;

/**
 * Stores validated public form data in an explicitly registered module.
 *
 * Validation remains the controller's responsibility. This service only
 * authorizes the target module and fields, then performs a single INSERT.
 */
final class PublicFormSubmissionService
{
    private const REGISTRY_FILE = '/config/public_forms.json';

    /**
     * These workflows require their existing dedicated security checks.
     */
    private const SPECIALIZED_MODULES = ['comment', 'user'];

    /**
     * Fields that must never be supplied by a public visitor.
     */
    private const SERVER_ONLY_FIELDS = [
        'id',
        'lang',
        'checked',
        'rank',
        'home',
        'main',
        'users',
        'add_date',
        'edit_date',
        'publish_date',
        'unpublish_date',
        'pass',
        'password',
        'type',
        'reset_token',
        'reset_expire',
        'confirm_token',
        'confirm_expire'
    ];

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param string $formKey          Trusted registry key selected by code.
     * @param array  $validatedPayload Data already validated by the caller.
     * @param array  $serverDefaults   Optional trusted contextual values.
     */
    public function store(string $formKey, array $validatedPayload, array $serverDefaults = []): bool
    {
        try {
            $definition = $this->loadDefinition($formKey);
            if ($definition === null) {
                return false;
            }

            $table = 'pm_' . $definition['module'];
            $schemaColumns = DbUtils::dbListColumns($this->db, $table);
            if (!is_array($schemaColumns) || $schemaColumns === []) {
                return false;
            }
            foreach ($definition['fields'] as $field) {
                if (!in_array($field, $schemaColumns, true)) {
                    return false;
                }
            }

            $data = [];
            foreach ($definition['fields'] as $field) {
                if (!array_key_exists($field, $validatedPayload)) {
                    continue;
                }
                if (!$this->isDatabaseValue($validatedPayload[$field])) {
                    return false;
                }
                $data[$field] = $validatedPayload[$field];
            }

            foreach ($serverDefaults as $field => $value) {
                if (
                    !$this->isIdentifier($field)
                    || $field === 'id'
                    || !in_array($field, $schemaColumns, true)
                    || !$this->isDatabaseValue($value)
                ) {
                    return false;
                }
                $data[$field] = $value;
            }

            if (in_array('add_date', $schemaColumns, true) && !array_key_exists('add_date', $data)) {
                $data['add_date'] = time();
            }
            if (in_array('edit_date', $schemaColumns, true) && !array_key_exists('edit_date', $data)) {
                $data['edit_date'] = null;
            }
            if (in_array('checked', $schemaColumns, true)) {
                $data['checked'] = 0;
            }

            foreach (array_keys($data) as $field) {
                if (!in_array($field, $schemaColumns, true)) {
                    return false;
                }
            }
            if ($data === []) {
                return false;
            }

            if (DbUtils::dbPrepareInsert($this->db, $table, $data)->execute() !== true) {
                return false;
            }
            DemoVisitors::recordInsert($this->db, $table);

            return true;
        } catch (\Throwable) {
            error_log('Public form submission could not be stored.');
            return false;
        }
    }

    /**
     * Load the public allowlist and ensure every registered field still exists
     * as a direct field of the corresponding configurable admin module.
     */
    private function loadDefinition(string $formKey): ?array
    {
        if (!$this->isIdentifier($formKey)) {
            return null;
        }

        $registryPath = dirname(__DIR__) . self::REGISTRY_FILE;
        if (!is_file($registryPath)) {
            return null;
        }
        $registryContents = file_get_contents($registryPath);
        if ($registryContents === false) {
            return null;
        }

        $registry = json_decode($registryContents, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($registry)) {
            return null;
        }
        $definition = $registry[$formKey] ?? null;
        if (!is_array($definition)) {
            return null;
        }

        $module = $definition['module'] ?? null;
        $registeredFields = $definition['fields'] ?? null;
        if (
            !$this->isIdentifier($module)
            || in_array($module, self::SPECIALIZED_MODULES, true)
            || !is_array($registeredFields)
            || $registeredFields === []
        ) {
            return null;
        }

        $moduleFields = $this->loadModuleFields($module);
        if ($moduleFields === []) {
            return null;
        }

        $allowedFields = [];
        foreach ($registeredFields as $field) {
            if (
                !$this->isIdentifier($field)
                || in_array($field, self::SERVER_ONLY_FIELDS, true)
                || !in_array($field, $moduleFields, true)
            ) {
                return null;
            }
            $allowedFields[$field] = $field;
        }

        return [
            'module' => $module,
            'fields' => array_values($allowedFields)
        ];
    }

    /**
     * Read only the direct <form><field> declarations. Related tables and
     * admin-only controls are deliberately outside this public contract.
     */
    private function loadModuleFields(string $module): array
    {
        $adminFolder = defined('PMS_ADMIN_FOLDER')
            ? trim((string) PMS_ADMIN_FOLDER, '/\\')
            : 'admin';
        if (!$this->isFolderName($adminFolder)) {
            return [];
        }

        $configPath = dirname(__DIR__) . '/' . $adminFolder . '/modules/' . $module . '/config.xml';
        if (!is_file($configPath)) {
            return [];
        }

        $previousUseInternalErrors = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument();
            if (!$document->load($configPath, LIBXML_NONET | LIBXML_NOBLANKS)) {
                return [];
            }

            $moduleElement = $document->documentElement;
            if (
                $moduleElement === null
                || $moduleElement->nodeName !== 'module'
                || $moduleElement->getAttribute('name') !== $module
            ) {
                return [];
            }

            $formElement = null;
            foreach ($moduleElement->childNodes as $child) {
                if ($child->nodeType === XML_ELEMENT_NODE && $child->nodeName === 'form') {
                    $formElement = $child;
                    break;
                }
            }
            if ($formElement === null) {
                return [];
            }

            $fields = [];
            foreach ($formElement->childNodes as $child) {
                if ($child->nodeType !== XML_ELEMENT_NODE || $child->nodeName !== 'field') {
                    continue;
                }
                $field = $child->attributes?->getNamedItem('name')?->nodeValue;
                if ($this->isIdentifier($field)) {
                    $fields[$field] = $field;
                }
            }

            return array_values($fields);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseInternalErrors);
        }
    }

    private function isIdentifier($value): bool
    {
        return is_string($value) && preg_match('/^[a-z][a-z0-9_]{0,63}$/', $value) === 1;
    }

    private function isDatabaseValue($value): bool
    {
        return is_scalar($value) || $value === null;
    }

    private function isFolderName($value): bool
    {
        return is_string($value) && preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/i', $value) === 1;
    }
}
