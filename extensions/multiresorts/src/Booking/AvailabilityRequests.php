<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Mail\TemplateMailer;
use DevCarl\Extensions\Multiresorts\Models\Hotel;
use DevCarl\Extensions\Multiresorts\Repositories\AvailabilityRequestRepository;
use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * Request of a guest for a stay the hotel cannot sell (full, or not for sale
 * yet), as the legacy offered: kept for the hotel, which answers it or turns
 * it into a booking, and told to the hotel and to the guest by e-mail.
 * Nothing is booked nor paid.
 */
final class AvailabilityRequests
{
    public const NEW = 'new';
    public const ANSWERED = 'answered';
    public const BOOKED = 'booked';
    public const STATUSES = [self::NEW, self::ANSWERED, self::BOOKED];

    public const TO_HOTEL = 'MR_AVAILABILITY_REQUEST';
    public const TO_GUEST = 'MR_AVAILABILITY_REQUEST_GUEST';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Records a request and tells the hotel and the guest.
     *
     * @return int Id of the request, 0 when it could not be kept.
     */
    public function submit(Hotel $hotel, SearchRequest $search, CustomerDetails $details, ?int $userId, int $lang, int $now): int
    {
        $values = $details->values;
        $id = (new AvailabilityRequestRepository($this->db))->create([
            'id_hotel' => (int) $hotel->id,
            'lang' => $lang,
            'arrival' => self::timestamp($search->arrival),
            'departure' => self::timestamp($search->departure),
            'adults' => $search->adults,
            'children_ages' => self::agesText($search->childrenAges),
            'firstname' => $values['firstname'],
            'lastname' => $values['lastname'],
            'email' => $values['email'],
            'phone' => $values['phone'],
            'message' => $values['comments'],
            'id_user' => $userId !== null && $userId > 0 ? $userId : null,
            'add_date' => $now
        ]);
        if ($id === 0) {
            return 0;
        }

        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $name = trim($values['firstname'] . ' ' . $values['lastname']);
        $nights = $search->nights();
        $vars = [
            '{hotel}' => $e($hotel->title),
            '{arrival}' => $e(ViewHelper::date($search->arrival)),
            '{departure}' => $e(ViewHelper::date($search->departure)),
            '{nights}' => (string) $nights,
            '{guests}' => $e(SelectionSummary::guests($search->adults, count($search->childrenAges))),
            '{name}' => $e($name),
            '{firstname}' => $e($values['firstname']),
            '{email}' => $e($values['email']),
            '{phone}' => $e($values['phone']),
            '{message}' => nl2br($e($values['comments'])),
            '{hotel_phone}' => $e($hotel->phone),
            '{hotel_email}' => $e($hotel->email),
            '{admin_url}' => $e(UrlUtils::absolute(rtrim(DOCBASE, '/') . '/' . PMS_ADMIN_FOLDER . '/module=availability_request&view=list&hotel=' . (int) $hotel->id))
        ];
        $mailer = new TemplateMailer($this->db);
        foreach (self::recipients((string) $hotel->email, defined('PMS_EMAIL') ? (string) PMS_EMAIL : '') as $email) {
            $mailer->send(self::TO_HOTEL, $lang, $vars, $email, (string) $hotel->title, $values['email'], $name);
        }
        $mailer->send(self::TO_GUEST, $lang, $vars, $values['email'], $name, filter_var($hotel->email, FILTER_VALIDATE_EMAIL) ? (string) $hotel->email : '', (string) $hotel->title);

        return $id;
    }

    /**
     * Addresses told of a request: the hotel and the site, once each.
     *
     * @return string[]
     */
    public static function recipients(string ...$emails): array
    {
        $recipients = [];
        foreach ($emails as $email) {
            $email = strtolower(trim($email));
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && !in_array($email, $recipients, true)) {
                $recipients[] = $email;
            }
        }

        return $recipients;
    }

    /**
     * @param int[] $ages
     */
    public static function agesText(array $ages): string
    {
        return implode(',', array_map('intval', $ages));
    }

    /**
     * @return int[]
     */
    public static function ages(string $text): array
    {
        return $text === '' ? [] : array_values(array_filter(array_map('intval', explode(',', $text)), static function (int $age): bool {
            return $age >= 0;
        }));
    }

    private static function timestamp(string $date): int
    {
        return (int) gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }
}
