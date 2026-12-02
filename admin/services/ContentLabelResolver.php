<?php

namespace DevCarl\Admin\Services;

/**
 * Resolve a short, human-readable label from configurable module rows.
 *
 * The XML list definition remains the source of truth: the first local list
 * column is normally the label editors already recognise in the module list.
 */
class ContentLabelResolver
{
    private const MAX_LENGTH = 250;

    private $preferredLanguage;

    public function __construct($preferredLanguage = null)
    {
        $this->preferredLanguage = $preferredLanguage === null
            ? (defined('PMS_DEFAULT_LANG') ? (int) PMS_DEFAULT_LANG : 0)
            : max(0, (int) $preferredLanguage);
    }

    /**
     * @param object|null $module
     * @param int         $itemId
     * @param array       $rows
     * @param array       $columns
     */
    public function resolve($module, $itemId, array $rows, array $columns)
    {
        $itemId = max(0, (int) $itemId);
        $moduleName = is_object($module) ? (string) ($module->name ?? '') : '';
        $orderedRows = $this->orderedRows($rows, in_array('lang', $columns, true));

        if ($moduleName === 'user') {
            foreach ($orderedRows as $row) {
                $fullName = trim(
                    (string) ($row['firstname'] ?? '')
                    . ' '
                    . (string) ($row['lastname'] ?? '')
                );
                $label = $this->clean($fullName);
                if ($label !== '') {
                    return $label;
                }
            }
        }

        $candidates = $this->candidateColumns($module, $columns);
        foreach ($orderedRows as $row) {
            foreach ($candidates as $candidate) {
                $label = $this->clean($row[$candidate] ?? '');
                if ($label !== '') {
                    return $label;
                }
            }
        }

        return '#' . $itemId;
    }

    /**
     * Return validated local columns in their editorial display order.
     */
    public function candidateColumns($module, array $columns)
    {
        $available = array_fill_keys($columns, true);
        $candidates = [];

        if (
            is_object($module)
            && isset($module->configDom)
            && $module->configDom instanceof \DOMDocument
        ) {
            $lists = $module->configDom->getElementsByTagName('list');
            if ($lists->length > 0) {
                foreach ($lists->item(0)->getElementsByTagName('col') as $column) {
                    $name = trim((string) $column->getAttribute('name'));
                    $relatedTable = trim((string) $column->getAttribute('table'));
                    if (
                        $relatedTable === ''
                        && preg_match('/^[a-z][a-z0-9_]*$/', $name)
                        && isset($available[$name])
                    ) {
                        $candidates[] = $name;
                    }
                }
            }
        }

        foreach ([
            'title',
            'name',
            'subject',
            'label',
            'login',
            'email',
            'alias',
            'value',
            'legend',
            'code',
            'msg',
            'file'
        ] as $name) {
            if (isset($available[$name])) {
                $candidates[] = $name;
            }
        }

        return array_values(array_unique($candidates));
    }

    private function orderedRows(array $rows, $hasLanguage)
    {
        if (!$hasLanguage || $this->preferredLanguage <= 0) {
            return array_values($rows);
        }

        $preferred = [];
        $fallback = [];
        foreach ($rows as $row) {
            if ((int) ($row['lang'] ?? 0) === $this->preferredLanguage) {
                $preferred[] = $row;
            } else {
                $fallback[] = $row;
            }
        }
        usort($fallback, static function (array $left, array $right) {
            return ((int) ($left['lang'] ?? 0)) <=> ((int) ($right['lang'] ?? 0));
        });

        return array_merge($preferred, $fallback);
    }

    private function clean($value)
    {
        if (!is_scalar($value) && $value !== null) {
            return '';
        }

        $value = html_entity_decode(
            strip_tags((string) $value),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        $value = preg_replace('/\s+/u', ' ', trim($value));
        if (!is_string($value) || $value === '') {
            return '';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, self::MAX_LENGTH, 'UTF-8');
        }
        return substr($value, 0, self::MAX_LENGTH);
    }
}
