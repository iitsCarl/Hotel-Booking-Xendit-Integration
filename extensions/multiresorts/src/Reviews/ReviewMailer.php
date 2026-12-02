<?php

namespace DevCarl\Extensions\Multiresorts\Reviews;

use DevCarl\Common\Utils\MailUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingMailer;

/**
 * E-mails of the reviews, from the templates of the E-mails module in the
 * language of the booking: the invitation after the stay, the review to
 * check (to the site), its publication or its refusal with the reason (to
 * the guest), and the review published (to the hotel, which may answer it).
 */
final class ReviewMailer
{
    public const INVITATION = 'MR_REVIEW_INVITATION';
    public const TO_CHECK = 'MR_REVIEW_NEW';
    public const PUBLISHED = 'MR_REVIEW_PUBLISHED';
    public const REFUSED = 'MR_REVIEW_REFUSED';
    public const TO_HOTEL = 'MR_REVIEW_PUBLISHED_HOTEL';

    private $db;
    /** @var BookingMailer */
    private $bookings;

    public function __construct($db)
    {
        $this->db = $db;
        $this->bookings = new BookingMailer($db);
    }

    /**
     * @param array $booking Booking read by BookingRepository, with its rooms.
     */
    public function invite(array $booking): bool
    {
        if (!ReviewRules::deliverable((string) $booking['email'])) {
            return false;
        }

        return $this->bookings->sendToGuest($booking, $this->bookings->hotel($booking), self::INVITATION, $this->bookings->guestLink($booking),
            $this->variables($booking, null));
    }

    /**
     * A review written or changed by its guest: to the site, which checks it.
     */
    public function toCheck(array $booking, array $review): void
    {
        $email = defined('PMS_EMAIL') ? (string) PMS_EMAIL : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $hotel = $this->bookings->hotel($booking);
        $mail = $this->bookings->compose(self::TO_CHECK, $booking, $hotel, $this->bookings->guestLink($booking), $this->variables($booking, $review));
        if ($mail !== null) {
            $this->deliver($email, defined('PMS_SITE_TITLE') ? (string) PMS_SITE_TITLE : '', $mail);
        }
    }

    /**
     * The review checked: to its guest (published, or refused with its
     * reason), and to the hotel once published.
     */
    public function moderated(array $booking, array $review): void
    {
        $hotel = $this->bookings->hotel($booking);
        $link = $this->bookings->guestLink($booking);
        $published = (string) $review['status'] === ReviewRules::PUBLISHED;
        if (ReviewRules::deliverable((string) $booking['email'])) {
            $this->bookings->sendToGuest($booking, $hotel, $published ? self::PUBLISHED : self::REFUSED, $link, $this->variables($booking, $review));
        }
        if (!$published || !filter_var($hotel['email'], FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $mail = $this->bookings->compose(self::TO_HOTEL, $booking, $hotel, $link, $this->variables($booking, $review));
        if ($mail !== null) {
            $this->deliver((string) $hotel['email'], $hotel['title'], $mail);
        }
    }

    /**
     * Placeholders of the review e-mails, escaped for HTML.
     *
     * @return array<string,string>
     */
    private function variables(array $booking, ?array $review): array
    {
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $link = $this->bookings->guestLink($booking);
        $reviewLink = $link !== '' ? $link . '#mr-review' : '';
        $adminLink = UrlUtils::absolute(rtrim(DOCBASE, '/') . '/' . (defined('PMS_ADMIN_FOLDER') ? PMS_ADMIN_FOLDER : 'admin')
            . '/module=hotel_review&view=list&hotel=' . (int) $booking['id_hotel']);
        $until = ReviewRules::evaluate($booking, true, gmdate('Y-m-d', (int) $booking['departure']))['until'];
        $vars = [
            '{review_link}' => $reviewLink !== '' ? '<a href="' . $e($reviewLink) . '">' . $e($reviewLink) . '</a>' : '',
            '{review_admin_link}' => '<a href="' . $e($adminLink) . '">' . $e($adminLink) . '</a>',
            '{review_until}' => $e($until)
        ];
        if ($review !== null) {
            $lang = (int) $booking['lang'];
            $reason = (string) ($review['refusal'] ?? '');
            $vars += [
                '{rating}' => $e((int) $review['rating'] . '/5'),
                '{review_name}' => $e($review['name']),
                '{review}' => ($review['title'] !== '' ? '<strong>' . $e($review['title']) . '</strong><br>' : '') . nl2br($e($review['text']), false),
                '{reason}' => $e($reason !== '' ? $this->text($lang, 'MR_REVIEW_REASON_' . strtoupper($reason), $reason) : '')
            ];
        }

        return $vars;
    }

    private function deliver(string $email, string $name, array $mail): void
    {
        if (!MailUtils::sendMail($email, $name, $mail['subject'], $mail['content'])) {
            error_log('Multiresorts: a review e-mail could not be sent.');
        }
    }

    /**
     * Front text in a language, else in the main language.
     */
    private function text(int $lang, string $key, string $fallback): string
    {
        $statement = $this->db->prepare(
            'SELECT t.value FROM pm_text t JOIN pm_lang l ON l.id = t.lang WHERE t.name = :name ORDER BY t.lang = :lang DESC, l.main DESC LIMIT 1'
        );
        $value = $statement !== false && $statement->execute([':name' => $key, ':lang' => $lang]) ? $statement->fetchColumn() : false;

        return is_string($value) && $value !== '' ? $value : $fallback;
    }
}
