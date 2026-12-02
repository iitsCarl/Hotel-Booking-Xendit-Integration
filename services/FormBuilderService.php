<?php

namespace DevCarl\Services;

use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\DemoVisitors;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\MailUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Models\DTO\DynamicFormSubmission;
use PDO;

final class FormBuilderService
{
    private const FLASH_KEY = 'pms_dynamic_form_flash';
    private const ALLOWED_TYPES = [
        'text',
        'email',
        'tel',
        'number',
        'date',
        'textarea',
        'select',
        'checkbox',
        'radio'
    ];
    private $db;
    private $siteContext;
    private $definitions = [];
    private $flash = [];
    private $flashLoaded = false;
    private $renderCount = 0;

    public function __construct($db, $siteContext = null)
    {
        $this->db = $db;
        $this->siteContext = $siteContext;
    }

    public function isSubmission(array $post): bool
    {
        return array_key_exists('_pms_form', $post);
    }

    public function handleSubmission(array $post, string $sourcePath): void
    {
        $submission = new DynamicFormSubmission($post);
        if ($submission->formSlug === '') {
            return;
        }

        $definition = $this->loadDefinition($submission->formSlug, (int) PMS_LANG_ID);
        if ($definition === null) {
            $this->storeFlash($submission->formSlug, [
                'status' => 'error',
                'message' => $this->text('FORM_ERRORS', 'The form contains errors.'),
                'errors' => [],
                'values' => []
            ]);
            return;
        }

        if (!Csrf::verifyToken('post')) {
            $this->storeErrorFlash($submission->formSlug, [], []);
            return;
        }

        $rateKey = 'dynamic-form:' . (int) $definition['id'] . ':'
            . (UrlUtils::clientIp() ?: 'unknown');
        if ($submission->honeypot !== '') {
            RateLimiter::hit($rateKey, 600);
            $this->storeSuccessFlash($definition);
            return;
        }
        if (RateLimiter::tooManyAttempts($rateKey, 5, 600)) {
            $this->storeErrorFlash($submission->formSlug, [], []);
            return;
        }

        $validator = new DynamicFormValidator($this->texts());
        $result = $validator->validate($submission, $definition['fields']);
        if ($result['errors'] !== []) {
            $this->storeErrorFlash($submission->formSlug, $result['errors'], $result['values']);
            return;
        }

        RateLimiter::hit($rateKey, 600);
        $stored = null;
        if ($definition['store_submissions']) {
            $stored = $this->storeSubmission($definition, $result['values'], $sourcePath);
        }

        $delivered = null;
        if ($definition['recipients'] !== []) {
            $delivered = $this->sendNotification($definition, $result['values'], $sourcePath);
        }

        if (
            ($definition['store_submissions'] && $stored !== true)
            || (!$definition['store_submissions'] && $definition['recipients'] === [])
            || (!$definition['store_submissions'] && $delivered !== true)
        ) {
            error_log('Dynamic form submission could not be completed.');
            $this->storeErrorFlash($submission->formSlug, [], $result['values']);
            return;
        }

        if ($delivered === false) {
            error_log('Dynamic form submission stored, but its notification email could not be delivered.');
        }
        $this->storeSuccessFlash($definition);
    }

    public function renderShortcodes(string $html): string
    {
        $wrappedPattern = '~<p\b[^>]*>\s*\[form\s+id=(["\'])([a-z0-9][a-z0-9_-]{0,99})\1\s*/?\]\s*</p>~i';
        $shortcodePattern = '~\[form\s+id=(["\'])([a-z0-9][a-z0-9_-]{0,99})\1\s*/?\]~i';

        $html = (string) preg_replace_callback(
            $wrappedPattern,
            function ($matches) {
                return $this->renderForm(strtolower((string) $matches[2]));
            },
            $html
        );

        return (string) preg_replace_callback(
            $shortcodePattern,
            function ($matches) {
                return $this->renderForm(strtolower((string) $matches[2]));
            },
            $html
        );
    }

    public function stripShortcodes(string $content): string
    {
        $content = (string) preg_replace(
            '~<p\b[^>]*>\s*\[form\s+id=(["\'])[a-z0-9][a-z0-9_-]{0,99}\1\s*/?\]\s*</p>~i',
            '',
            $content
        );
        return (string) preg_replace(
            '~\[form\s+id=(["\'])[a-z0-9][a-z0-9_-]{0,99}\1\s*/?\]~i',
            '',
            $content
        );
    }

    private function renderForm(string $slug): string
    {
        $definition = $this->loadDefinition($slug, (int) PMS_LANG_ID);
        if ($definition === null) {
            return '';
        }

        $this->loadFlash();
        $state = is_array($this->flash[$slug] ?? null) ? $this->flash[$slug] : [];
        $fields = $definition['fields'];
        $texts = $this->texts();
        $csrfToken = Csrf::generateToken();
        $instanceId = 'pms-form-' . (int) $definition['id'] . '-' . (++$this->renderCount);
        $template = UrlUtils::getFromTemplate('forms/form.php', false);
        if ($template === '' || !is_file($template)) {
            return '';
        }

        ob_start();
        require $template;
        return (string) ob_get_clean();
    }

    private function loadDefinition(string $slug, int $lang): ?array
    {
        $cacheKey = $lang . ':' . $slug;
        if (array_key_exists($cacheKey, $this->definitions)) {
            return $this->definitions[$cacheKey];
        }
        $this->definitions[$cacheKey] = null;

        if (
            $this->db === false
            || !DbUtils::dbTableExists($this->db, 'pm_form')
            || !DbUtils::dbTableExists($this->db, 'pm_form_field')
        ) {
            return null;
        }

        $trashExclusion = DbUtils::dbTrashExclusion($this->db, 'form', 'f');
        $stmt = $this->db->prepare(
            'SELECT id, lang, title, slug, recipients, store_submissions, email_subject,
                    submit_label, success_message
             FROM pm_form f
             WHERE f.slug = :slug
               AND f.lang = :lang
               AND f.checked = 1'
            . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . '
             LIMIT 1'
        );
        if (!$stmt->execute([':slug' => $slug, ':lang' => $lang])) {
            return null;
        }
        $form = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($form)) {
            return null;
        }

        $fieldStmt = $this->db->prepare(
            'SELECT id, name, label, type, placeholder, `required`, options, `rank`
             FROM pm_form_field
             WHERE id_form = :id_form AND lang = :lang
             ORDER BY `rank`, id'
        );
        if (!$fieldStmt->execute([':id_form' => (int) $form['id'], ':lang' => $lang])) {
            return null;
        }

        $fields = [];
        $names = [];
        foreach (array_slice($fieldStmt->fetchAll(PDO::FETCH_ASSOC), 0, 100) as $field) {
            $name = strtolower(trim((string) ($field['name'] ?? '')));
            $type = strtolower(trim((string) ($field['type'] ?? '')));
            if (
                !preg_match('/^[a-z][a-z0-9_-]{0,99}$/', $name)
                || isset($names[$name])
                || !in_array($type, self::ALLOWED_TYPES, true)
            ) {
                error_log('Dynamic form definition is invalid.');
                return null;
            }

            $choices = $this->parseChoices((string) ($field['options'] ?? ''));
            if (in_array($type, ['select', 'checkbox', 'radio'], true) && $choices === []) {
                error_log('Dynamic form choice field has no option.');
                return null;
            }

            $names[$name] = true;
            $fields[] = [
                'id' => (int) $field['id'],
                'name' => $name,
                'label' => mb_substr(trim((string) ($field['label'] ?? '')), 0, 250, 'UTF-8'),
                'type' => $type,
                'placeholder' => mb_substr(trim((string) ($field['placeholder'] ?? '')), 0, 250, 'UTF-8'),
                'required' => (int) ($field['required'] ?? 0) === 1 ? 1 : 0,
                'choices' => $choices
            ];
        }
        if ($fields === []) {
            return null;
        }

        $recipients = $this->parseRecipients((string) ($form['recipients'] ?? ''));
        $storeSubmissions = (int) ($form['store_submissions'] ?? 0) === 1;
        if (!$storeSubmissions && $recipients === []) {
            error_log('Dynamic form has no submission destination.');
            return null;
        }

        $definition = [
            'id' => (int) $form['id'],
            'lang' => (int) $form['lang'],
            'title' => mb_substr(trim((string) ($form['title'] ?? '')), 0, 250, 'UTF-8'),
            'slug' => $slug,
            'recipients' => $recipients,
            'store_submissions' => $storeSubmissions,
            'email_subject' => mb_substr(trim((string) ($form['email_subject'] ?? '')), 0, 250, 'UTF-8'),
            'submit_label' => mb_substr(trim((string) ($form['submit_label'] ?? '')), 0, 100, 'UTF-8'),
            'success_message' => mb_substr(trim((string) ($form['success_message'] ?? '')), 0, 2000, 'UTF-8'),
            'fields' => $fields
        ];
        $this->definitions[$cacheKey] = $definition;
        return $definition;
    }

    private function parseChoices(string $options): array
    {
        $choices = [];
        $lines = preg_split('/\R/u', $options) ?: [];
        foreach (array_slice($lines, 0, 100) as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line, 2));
            $value = mb_substr((string) $parts[0], 0, 250, 'UTF-8');
            $label = mb_substr((string) ($parts[1] ?? $parts[0]), 0, 250, 'UTF-8');
            if ($value !== '' && !array_key_exists($value, $choices)) {
                $choices[$value] = $label;
            }
        }
        return $choices;
    }

    private function parseRecipients(string $recipients): array
    {
        $valid = [];
        foreach (array_slice(preg_split('/[;,\r\n]+/', $recipients) ?: [], 0, 20) as $recipient) {
            $recipient = trim((string) $recipient);
            if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                $valid[strtolower($recipient)] = $recipient;
            }
        }
        return array_values($valid);
    }

    private function storeSubmission(array $definition, array $values, string $sourcePath): bool
    {
        if (!DbUtils::dbTableExists($this->db, 'pm_form_submission')) {
            return false;
        }

        try {
            $payload = [];
            foreach ($definition['fields'] as $field) {
                $name = $field['name'];
                $payload[$name] = [
                    'label' => $field['label'],
                    'value' => $values[$name] ?? ($field['type'] === 'checkbox' ? [] : '')
                ];
            }
            $encodedPayload = json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
            $data = [
                'id_form' => (int) $definition['id'],
                'lang' => (int) $definition['lang'],
                'form_slug' => $definition['slug'],
                'form_title' => $definition['title'],
                'source_path' => $this->normalizeSourcePath($sourcePath),
                'payload' => $encodedPayload,
                'add_date' => time()
            ];
            if (DbUtils::dbPrepareInsert($this->db, 'pm_form_submission', $data)->execute() !== true) {
                return false;
            }
            DemoVisitors::recordInsert($this->db, 'pm_form_submission');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function sendNotification(array $definition, array $values, string $sourcePath): bool
    {
        $rows = '';
        $replyEmail = '';
        foreach ($definition['fields'] as $field) {
            $value = $values[$field['name']] ?? ($field['type'] === 'checkbox' ? [] : '');
            if ($field['type'] === 'email' && is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $replyEmail = $replyEmail ?: $value;
            }
            $displayValue = $this->displayValue($field, $value);
            $rows .= '<tr><th style="text-align:left;padding:6px 12px 6px 0;vertical-align:top;">'
                . HtmlUtils::escape($field['label'])
                . '</th><td style="padding:6px 0;">'
                . nl2br(HtmlUtils::escape($displayValue))
                . '</td></tr>';
        }

        $content = '<p><strong>' . HtmlUtils::escape($definition['title']) . '</strong></p>'
            . '<table>' . $rows . '</table>'
            . '<p><small>' . HtmlUtils::escape($this->normalizeSourcePath($sourcePath)) . '</small></p>';
        $subject = $definition['email_subject'] !== ''
            ? $definition['email_subject']
            : $definition['title'];
        $recipients = $definition['recipients'];
        $primaryRecipient = array_shift($recipients);

        return MailUtils::sendMail(
            $primaryRecipient,
            '',
            $subject,
            $content,
            $replyEmail,
            '',
            '',
            '',
            [],
            implode(';', $recipients)
        );
    }

    private function displayValue(array $field, $value): string
    {
        if (is_array($value)) {
            $labels = [];
            foreach ($value as $choice) {
                $labels[] = (string) ($field['choices'][$choice] ?? $choice);
            }
            return implode(', ', $labels);
        }
        if (in_array($field['type'], ['select', 'radio'], true)) {
            return (string) ($field['choices'][$value] ?? $value);
        }
        return (string) $value;
    }

    private function normalizeSourcePath(string $sourcePath): string
    {
        $sourcePath = preg_replace('/[\x00-\x1F\x7F]+/', '', $sourcePath);
        return mb_substr((string) $sourcePath, 0, 500, 'UTF-8');
    }

    private function storeSuccessFlash(array $definition): void
    {
        $message = $definition['success_message'] !== ''
            ? $definition['success_message']
            : $this->text('MAIL_DELIVERY_SUCCESS', 'Thank you. Your message has been sent.');
        $this->storeFlash($definition['slug'], [
            'status' => 'success',
            'message' => $message,
            'errors' => [],
            'values' => []
        ]);
    }

    private function storeErrorFlash(string $slug, array $errors, array $values): void
    {
        $this->storeFlash($slug, [
            'status' => 'error',
            'message' => $this->text('FORM_ERRORS', 'The form contains errors.'),
            'errors' => $errors,
            'values' => $values
        ]);
    }

    private function storeFlash(string $slug, array $flash): void
    {
        if (!isset($_SESSION[self::FLASH_KEY]) || !is_array($_SESSION[self::FLASH_KEY])) {
            $_SESSION[self::FLASH_KEY] = [];
        }
        $_SESSION[self::FLASH_KEY][$slug] = $flash;
        if (count($_SESSION[self::FLASH_KEY]) > 20) {
            $_SESSION[self::FLASH_KEY] = array_slice($_SESSION[self::FLASH_KEY], -20, null, true);
        }
    }

    private function loadFlash(): void
    {
        if ($this->flashLoaded) {
            return;
        }
        $this->flashLoaded = true;
        $this->flash = is_array($_SESSION[self::FLASH_KEY] ?? null)
            ? $_SESSION[self::FLASH_KEY]
            : [];
        unset($_SESSION[self::FLASH_KEY]);
    }

    private function texts(): array
    {
        return is_object($this->siteContext) && is_array($this->siteContext->texts ?? null)
            ? $this->siteContext->texts
            : [];
    }

    private function text(string $key, string $fallback): string
    {
        $value = trim((string) ($this->texts()[$key] ?? ''));
        return $value !== '' ? $value : $fallback;
    }
}
