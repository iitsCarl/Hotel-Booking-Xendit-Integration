<?php

namespace DevCarl\Admin\Services;

use DevCarl\Common\Utils\DbUtils;
use PDO;

class MediaUsageService
{
    private $db;
    private $moduleRoot;

    public function __construct($db)
    {
        $this->db = $db;
        $this->moduleRoot = SYSBASE . PMS_ADMIN_FOLDER . '/modules';
    }

    public function indexItems(array $items)
    {
        $byFileId = [];
        foreach ($items as $item) {
            $fileId = (int) ($item['file_id'] ?? 0);
            if ($fileId > 0) $byFileId[$fileId] = (string) ($item['filename'] ?? '');
        }
        $usages = array_fill_keys(array_keys($byFileId), []);
        if (!$byFileId || !is_dir($this->moduleRoot)) return $usages;

        foreach (glob($this->moduleRoot . '/*/config.xml') ?: [] as $configFile) {
            $definition = $this->readModuleDefinition($configFile);
            if ($definition === null) continue;
            foreach ($this->scanModule($definition) as $usage) {
                foreach ($this->extractFileIds($usage['content']) as $fileId) {
                    if (!isset($byFileId[$fileId])) continue;
                    $key = $usage['module'] . ':' . $usage['item_id'] . ':' . $usage['lang'] . ':' . $usage['field'];
                    $usage['key'] = $key;
                    unset($usage['content']);
                    $usages[$fileId][$key] = $usage;
                }
            }
        }

        foreach ($usages as $fileId => $entries) $usages[$fileId] = array_values($entries);
        return $usages;
    }

    public function getUsagesForMediaIds(array $mediaIds)
    {
        $mediaIds = array_values(array_unique(array_filter(array_map('intval', $mediaIds))));
        if (!$mediaIds) return [];
        $placeholders = implode(',', array_fill(0, count($mediaIds), '?'));
        $stmt = $this->db->prepare('SELECT id AS file_id, id_item AS media_id, file AS filename FROM `pm_media_file` WHERE id_item IN (' . $placeholders . ')');
        $stmt->execute($mediaIds);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $indexed = $this->indexItems($items);
        $result = [];
        foreach ($items as $item) $result[(int) $item['media_id']] = $indexed[(int) $item['file_id']] ?? [];
        return $result;
    }

    private function readModuleDefinition($configFile)
    {
        $dom = new \DOMDocument();
        if (!$dom->load($configFile, LIBXML_NONET | LIBXML_NOBLANKS)) return null;
        $module = $dom->documentElement;
        $name = strtolower((string) $module->getAttribute('name'));
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $name) || $name === 'media') return null;
        $table = 'pm_' . $name;
        if (!DbUtils::dbTableExists($this->db, $table)) return null;
        $columns = DbUtils::dbListColumns($this->db, $table);
        if (!is_array($columns) || !in_array('id', $columns, true)) return null;

        $fields = [];
        $form = $dom->getElementsByTagName('form')->item(0);
        if (!$form) return null;
        foreach ($form->getElementsByTagName('field') as $field) {
            $fieldName = (string) $field->getAttribute('name');
            $type = strtolower((string) $field->getAttribute('type'));
            if (in_array($type, ['text', 'textarea', 'url'], true) && in_array($fieldName, $columns, true)) $fields[] = $fieldName;
        }
        if (!$fields) return null;
        $labelField = null;
        foreach (['title', 'name', 'subject', 'value'] as $candidate) {
            if (in_array($candidate, $columns, true)) { $labelField = $candidate; break; }
        }
        return [
            'module' => $name,
            'table' => $table,
            'fields' => array_values(array_unique($fields)),
            'label_field' => $labelField,
            'has_lang' => in_array('lang', $columns, true)
        ];
    }

    private function scanModule(array $definition)
    {
        $columns = ['id'];
        if ($definition['has_lang']) $columns[] = 'lang';
        if ($definition['label_field']) $columns[] = $definition['label_field'];
        $columns = array_values(array_unique(array_merge($columns, $definition['fields'])));
        $quotedColumns = array_map([DbUtils::class, 'quoteIdentifier'], $columns);
        $conditions = [];
        $parameters = [];
        foreach ($definition['fields'] as $index => $field) {
            $placeholder = ':media_pattern_' . $index;
            $conditions[] = DbUtils::quoteIdentifier($field) . ' LIKE ' . $placeholder;
            $parameters[$placeholder] = '%medias/media/%';
        }
        $sql = 'SELECT ' . implode(', ', $quotedColumns) . ' FROM ' . DbUtils::quoteIdentifier($definition['table'])
            . ' WHERE ' . implode(' OR ', $conditions);
        $stmt = $this->db->prepare($sql);
        $stmt->execute($parameters);
        $usages = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            foreach ($definition['fields'] as $field) {
                $content = (string) ($row[$field] ?? '');
                if (strpos($content, 'medias/media/') === false) continue;
                $usages[] = [
                    'module' => $definition['module'],
                    'item_id' => (int) $row['id'],
                    'lang' => $definition['has_lang'] ? (int) ($row['lang'] ?? 0) : 0,
                    'field' => $field,
                    'label' => (string) ($definition['label_field'] ? ($row[$definition['label_field']] ?? '') : ''),
                    'content' => $content
                ];
            }
        }
        return $usages;
    }

    private function extractFileIds($content)
    {
        preg_match_all('~medias/media/(?:original|big|medium|small|other)/(\d+)/~i', (string) $content, $matches);
        return array_values(array_unique(array_map('intval', $matches[1] ?? [])));
    }
}
