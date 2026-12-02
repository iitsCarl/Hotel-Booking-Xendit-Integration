<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

use PDO;
use DevCarl\Common\Utils\MailUtils;
use DevCarl\Common\Utils\UrlUtils;

/**
 * E-mails telling the hotel what needs it about its platform calendars: a
 * double booking found by a sync, and a calendar no longer read. They go to
 * the hotel and to the site, in the main language, with a link to the screen
 * where the hotel acts. The scheduled task sends them; when it stops, the
 * dashboard still shows the same problems.
 */
final class CalendarMailer
{
    public const CONFLICT = 'MR_CALENDAR_CONFLICT';
    public const FAILING = 'MR_CALENDAR_FAILING';

    /** @var PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param array<int,array{start:string,end:string,bookings:string[]}> $conflicts
     */
    public function conflicts(array $calendar, string $room, array $conflicts): bool
    {
        if ($conflicts === []) {
            return false;
        }
        $locale = $this->locale();
        $dates = [];
        $bookings = [];
        foreach ($conflicts as $conflict) {
            $dates[] = $this->date($conflict['start'], $locale) . ' → ' . $this->date($conflict['end'], $locale);
            $bookings = array_merge($bookings, $conflict['bookings']);
        }
        $first = $conflicts[0]['start'];
        $from = gmdate('Y-m-d', gmmktime(0, 0, 0, (int) substr($first, 5, 2), (int) substr($first, 8, 2) - 2, (int) substr($first, 0, 4)));

        return $this->send((int) $calendar['id_hotel'], self::CONFLICT, [
            '{room}' => $room,
            '{platform}' => CalendarPlatform::label((string) $calendar['platform']),
            '{dates}' => implode(', ', array_unique($dates)),
            '{bookings}' => implode(', ', array_unique($bookings))
        ], 'module=booking&view=planning&hotel=' . (int) $calendar['id_hotel'] . '&from=' . $from);
    }

    /**
     * @param int $since Last successful read, or the creation of the calendar.
     */
    public function failing(array $calendar, string $room, int $since): bool
    {
        $locale = $this->locale();
        $moment = date('Y-m-d H:i', $since);
        if (class_exists(\IntlDateFormatter::class)) {
            $value = (new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, date_default_timezone_get()))->format($since);
            $moment = is_string($value) ? $value : $moment;
        }

        return $this->send((int) $calendar['id_hotel'], self::FAILING, [
            '{room}' => $room,
            '{platform}' => CalendarPlatform::label((string) $calendar['platform']),
            '{since}' => $moment
        ], 'module=hotel&view=calendars&hotel=' . (int) $calendar['id_hotel'] . '#calendar-' . (int) $calendar['id']);
    }

    /**
     * @param array<string,string> $values Placeholders of the template, as text.
     * @param string $screen Screen of the administration to open.
     */
    private function send(int $hotelId, string $template, array $values, string $screen): bool
    {
        $lang = $this->mainLanguage();
        $row = $this->fetch(
            'SELECT e.subject, e.content FROM pm_email_content e JOIN pm_lang l ON l.id = e.lang WHERE e.name = :name ORDER BY e.lang = :lang DESC, l.main DESC LIMIT 1',
            [':name' => $template, ':lang' => $lang]
        );
        $hotel = $this->fetch('SELECT title, email FROM pm_hotel WHERE id = :id ORDER BY lang = :lang DESC LIMIT 1', [':id' => $hotelId, ':lang' => $lang]);
        if ($row === null || $hotel === null) {
            error_log('Multiresorts: missing e-mail template ' . $template . ' or hotel ' . $hotelId . '.');
            return false;
        }

        $link = UrlUtils::absolute(rtrim(DOCBASE, '/') . '/' . PMS_ADMIN_FOLDER . '/' . $screen);
        $values['{hotel}'] = (string) $hotel['title'];
        $html = array_map(static function (string $value): string {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }, $values);
        $html['{link}'] = '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a>';
        $values['{link}'] = $link;
        $subject = strtr((string) $row['subject'], $values);
        $content = strtr((string) $row['content'], $html);

        $sent = false;
        $recipients = [];
        foreach ([(string) $hotel['email'], defined('PMS_EMAIL') ? (string) PMS_EMAIL : ''] as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($email), $recipients, true)) {
                $recipients[] = strtolower($email);
                $sent = MailUtils::sendMail($email, (string) $hotel['title'], $subject, $content) || $sent;
            }
        }
        if (!$sent) {
            error_log('Multiresorts: a calendar alert could not be sent.');
        }

        return $sent;
    }

    private function mainLanguage(): int
    {
        $statement = $this->db->query('SELECT id FROM pm_lang ORDER BY main DESC, `rank`, id LIMIT 1');

        return $statement !== false ? (int) $statement->fetchColumn() : 1;
    }

    private function locale(): string
    {
        $row = $this->fetch('SELECT locale, tag FROM pm_lang WHERE id = :lang', [':lang' => $this->mainLanguage()]);
        $locale = $row !== null ? (string) ($row['locale'] ?: $row['tag']) : '';

        return preg_match('/^[a-z]{2,3}(?:[_-][A-Za-z0-9]{2,8})*$/', $locale) ? $locale : 'en_GB';
    }

    private function date(string $date, string $locale): string
    {
        $timestamp = gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
        if (class_exists(\IntlDateFormatter::class)) {
            $value = (new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, 'UTC'))->format($timestamp);
            if (is_string($value)) {
                return $value;
            }
        }

        return gmdate('Y-m-d', $timestamp);
    }

    private function fetch(string $sql, array $params): ?array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            return null;
        }
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }
}
