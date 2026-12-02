<?php

namespace DevCarl\Extensions\Multiresorts\Mail;

use PDO;
use DevCarl\Common\Utils\MailUtils;

/**
 * E-mail from a template of pm_email_content, in a language (else in the
 * main language), with its placeholders replaced by values already escaped
 * for HTML. The subject is sent as plain text.
 */
final class TemplateMailer
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param array<string,string> $vars Placeholder ({name}) => HTML value.
     */
    public function send(string $template, int $lang, array $vars, string $email, string $name, string $replyEmail = '', string $replyName = ''): bool
    {
        $mail = $this->template($template, $lang);
        if ($mail === null) {
            error_log('Multiresorts: missing e-mail template ' . $template . '.');
            return false;
        }
        $subject = html_entity_decode(strip_tags(strtr($mail['subject'], $vars)), ENT_QUOTES, 'UTF-8');
        $sent = MailUtils::sendMail($email, $name, $subject, strtr($mail['content'], $vars), $replyEmail, $replyName);
        if (!$sent) {
            error_log('Multiresorts: the e-mail ' . $template . ' could not be sent.');
        }

        return $sent;
    }

    /**
     * @return array{subject:string,content:string}|null
     */
    private function template(string $name, int $lang): ?array
    {
        $statement = $this->db->prepare(
            'SELECT e.subject, e.content FROM pm_email_content e JOIN pm_lang l ON l.id = e.lang'
            . ' WHERE e.name = :name ORDER BY e.lang = :lang DESC, l.main DESC LIMIT 1'
        );
        $row = $statement !== false && $statement->execute([':name' => $name, ':lang' => $lang]) ? $statement->fetch(PDO::FETCH_ASSOC) : false;

        return is_array($row) ? ['subject' => (string) $row['subject'], 'content' => (string) $row['content']] : null;
    }
}
