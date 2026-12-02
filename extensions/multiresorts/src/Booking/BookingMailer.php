<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use PDO;
use DevCarl\Common\Utils\MailUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Models\Hotel;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Payments\PaymentService;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * E-mails of a booking, from the templates of the E-mails module in the
 * language of the booking: to the guest (confirmed, request received,
 * prepayment awaited, cancelled, cancelled for lack of payment) and to the
 * hotel (new booking). Texts, dates and the hotel are loaded here so that the
 * administration and the scheduled tasks can send them too.
 */
final class BookingMailer
{
    public const TO_GUEST_CONFIRMED = 'MR_BOOKING_CONFIRMED';
    public const TO_GUEST_REQUESTED = 'MR_BOOKING_REQUESTED';
    public const TO_GUEST_CANCELLED = 'MR_BOOKING_CANCELLED';
    public const TO_GUEST_AWAITING = 'MR_BOOKING_AWAITING_PAYMENT';
    public const TO_GUEST_EXPIRED = 'MR_BOOKING_EXPIRED';
    public const TO_GUEST_UPDATED = 'MR_BOOKING_UPDATED';
    public const TO_GUEST_REMINDER = 'MR_BOOKING_PAYMENT_REMINDER';
    public const TO_HOTEL = 'MR_BOOKING_NOTIFICATION';
    /** Cancellation made online by the guest, to the guest and to the hotel. */
    public const TO_GUEST_CANCELLED_BY_GUEST = 'MR_BOOKING_CANCELLED_GUEST';
    public const TO_HOTEL_CANCELLED_BY_GUEST = 'MR_BOOKING_CANCELLED_HOTEL';

    /** @var PDO */
    private $db;
    /** @var array<int,array<string,string>> Language id => front texts. */
    private $texts = [];

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * E-mail to the guest of a new booking, and to the hotel.
     *
     * @param array $booking Booking read by BookingRepository, with its rooms and taxes.
     * @param array $hotel See hotel().
     * @param string $link Absolute URL of the booking page of the guest.
     */
    public function sendNewBooking(array $booking, array $hotel, string $link): void
    {
        // A booking paid online is announced once its payment is received.
        if ($booking['status'] === BookingStatus::AWAITING_PAYMENT && PaymentMethod::isOnline((string) $booking['payment_method'])) {
            return;
        }
        $templates = [BookingStatus::PENDING => self::TO_GUEST_REQUESTED, BookingStatus::AWAITING_PAYMENT => self::TO_GUEST_AWAITING];
        $this->sendToGuest($booking, $hotel, $templates[$booking['status']] ?? self::TO_GUEST_CONFIRMED, $link);

        $recipients = [];
        foreach ([$hotel['email'], defined('PMS_EMAIL') ? (string) PMS_EMAIL : ''] as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($email), $recipients, true)) {
                $recipients[] = strtolower($email);
            }
        }
        $mail = $this->compose(self::TO_HOTEL, $booking, $hotel, $link);
        if ($mail === null) {
            return;
        }
        foreach ($recipients as $email) {
            $this->deliver($email, $hotel['title'], $mail, (string) $booking['email'], $this->guestName($booking));
        }
    }

    /**
     * E-mails of a booking cancelled online by its guest: to the guest, with
     * what is refunded and how, and to the hotel, with what it has to refund.
     *
     * @param array<int,array{method:string,amount:int,currency:string,state:string}> $refunds See PaymentService::refundForCancellation().
     */
    public function sendCancellationByGuest(array $booking, array $hotel, string $link, array $refunds): void
    {
        $this->sendToGuest($booking, $hotel, self::TO_GUEST_CANCELLED_BY_GUEST, $link, ['{refund}' => $this->refundText($booking, $refunds, false)]);
        $mail = $this->compose(self::TO_HOTEL_CANCELLED_BY_GUEST, $booking, $hotel, $link, ['{refund}' => $this->refundText($booking, $refunds, true)]);
        if ($mail === null) {
            return;
        }
        $recipients = [];
        foreach ([$hotel['email'], defined('PMS_EMAIL') ? (string) PMS_EMAIL : ''] as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($email), $recipients, true)) {
                $recipients[] = strtolower($email);
            }
        }
        foreach ($recipients as $email) {
            $this->deliver($email, $hotel['title'], $mail, (string) $booking['email'], $this->guestName($booking));
        }
    }

    /**
     * What happens to the money of a cancelled booking, in the language of the booking.
     */
    private function refundText(array $booking, array $refunds, bool $forHotel): string
    {
        $lang = (int) $booking['lang'];
        $locale = $this->locale($lang);
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $sentences = [];
        foreach ($refunds as $refund) {
            $amount = $this->money(number_format($refund['amount'] / 100, 2, '.', ''), $refund['currency'], $locale);
            $method = $this->text($lang, 'MR_PAYMENT_' . strtoupper($refund['method']), $refund['method']);
            if ($refund['state'] === 'refunded') {
                $sentences[] = $forHotel
                    ? sprintf($this->text($lang, 'MR_HOTEL_REFUND_ONLINE', '%1$s refunded online to the guest (%2$s).'), $amount, $method)
                    : sprintf($this->text($lang, 'MR_REFUND_ONLINE', '%1$s is refunded to you by %2$s: allow a few days for it to reach your account.'), $amount, $method);
            } elseif ($refund['state'] === 'failed') {
                $sentences[] = $forHotel
                    ? sprintf($this->text($lang, 'MR_HOTEL_REFUND_FAILED', 'The online refund of %1$s (%2$s) did not succeed: refund the guest from your account with the provider.'), $amount, $method)
                    : sprintf($this->text($lang, 'MR_REFUND_BY_HOTEL', 'The hotel refunds you the %s you paid.'), $amount);
            } else {
                $sentences[] = $forHotel
                    ? sprintf($this->text($lang, 'MR_HOTEL_REFUND_TODO', 'To refund to the guest yourself: %1$s (%2$s).'), $amount, $method)
                    : sprintf($this->text($lang, 'MR_REFUND_BY_HOTEL', 'The hotel refunds you the %s you paid.'), $amount);
            }
        }
        if ($sentences === []) {
            $sentences[] = $this->text($lang, $forHotel ? 'MR_HOTEL_REFUND_NOTHING' : 'MR_REFUND_NOTHING', 'Nothing had been paid for this booking.');
        }

        return '<p>' . implode('<br>', array_map($e, $sentences)) . '</p>';
    }

    /**
     * E-mail to the guest: confirmation, request received or cancellation.
     */
    public function sendToGuest(array $booking, array $hotel, string $template, string $link, array $extra = []): bool
    {
        $mail = $this->compose($template, $booking, $hotel, $link, $extra);
        if ($mail === null) {
            return false;
        }

        return $this->deliver(
            (string) $booking['email'],
            $this->guestName($booking),
            $mail,
            filter_var($hotel['email'], FILTER_VALIDATE_EMAIL) ? $hotel['email'] : '',
            $hotel['title']
        );
    }

    /**
     * Subject and content of a template with the values of the booking.
     *
     * @return array{subject:string,content:string}|null
     */
    public function compose(string $template, array $booking, array $hotel, string $link, array $extra = []): ?array
    {
        $lang = (int) $booking['lang'];
        // Activities booked alone have e-mails of their own, else those of a stay.
        $row = self::isActivityOnly($booking) ? $this->template($template . '_ACTIVITY', $lang) : null;
        $row = $row ?? $this->template($template, $lang);
        if ($row === null) {
            error_log('Multiresorts: missing e-mail template ' . $template . '.');
            return null;
        }

        // Placeholders of a template of its own ({refund}), already escaped.
        $vars = $extra + $this->variables($booking, $hotel, $link);
        $replace = static function (string $text, bool $html) use ($vars): string {
            return strtr($text, $html ? $vars : array_map(static function ($value) {
                return html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8');
            }, $vars));
        };

        return [
            'subject' => $replace((string) $row['subject'], false),
            'content' => $replace((string) $row['content'], true)
        ];
    }

    /**
     * Values of the placeholders, escaped for HTML.
     *
     * @return array<string,string>
     */
    public function variables(array $booking, array $hotel, string $link): array
    {
        $lang = (int) $booking['lang'];
        $locale = $this->locale($lang);
        $currency = (string) ($booking['currency'] ?? '');
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $arrival = gmdate('Y-m-d', (int) $booking['arrival']);
        $departure = gmdate('Y-m-d', (int) $booking['departure']);

        $rooms = '<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%">'
            . (self::isActivityOnly($booking)
                ? '<tr style="background:#f3f3f7"><th align="left" colspan="2">' . $e($this->text($lang, 'MR_ACTIVITY', 'Activity')) . '</th>'
                : '<tr style="background:#f3f3f7"><th align="left">' . $e($this->text($lang, 'MR_ROOM', 'Room')) . '</th>'
                    . '<th align="left">' . $e($this->text($lang, 'MR_OFFER', 'Offer')) . '</th>')
            . '<th align="left">' . $e($this->text($lang, 'MR_GUESTS', 'Guests')) . '</th>'
            . '<th align="right">' . $e($this->text($lang, 'MR_AMOUNT', 'Amount')) . '</th></tr>';
        foreach ($booking['rooms'] as $room) {
            $offer = (string) $room['rate_plan_title'];
            if (($room['meal_plan'] ?? 'none') !== 'none' && $room['meal_plan'] !== '') {
                $meal = $this->text($lang, 'MR_MEAL_' . strtoupper((string) $room['meal_plan']), (string) $room['meal_plan']);
                // Not twice when the offer is named after its meals.
                if (mb_strtolower(trim($meal)) !== mb_strtolower(trim($offer))) {
                    $offer .= ' · ' . $meal;
                }
            }
            $rooms .= '<tr style="border-top:1px solid #e5e5ee"><td>' . $e($room['room_title']) . '</td><td>' . $e($offer) . '</td>'
                . '<td>' . $e($this->guestsText($lang, (int) $room['adults'], $room['children_ages'])) . '</td>'
                . '<td align="right">' . $e($this->money((string) $room['amount'], $currency, $locale)) . '</td></tr>';
        }
        foreach ($booking['services'] ?? [] as $service) {
            $rooms .= '<tr style="border-top:1px solid #e5e5ee"><td colspan="3">' . $e($service['title'] . ((int) $service['quantity'] > 1 ? ' × ' . (int) $service['quantity'] : '')) . '</td>'
                . '<td align="right">' . $e($this->money((string) $service['amount'], $currency, $locale)) . '</td></tr>';
        }
        foreach ($booking['activities'] ?? [] as $activity) {
            $rooms .= '<tr style="border-top:1px solid #e5e5ee"><td colspan="2">' . $e($activity['title']) . '<br><small>'
                . $e($this->date(gmdate('Y-m-d', (int) $activity['date']), $locale) . ' ' . $activity['time']) . '</small></td>'
                . '<td>' . $e($this->guestsText($lang, (int) $activity['adults'], array_fill(0, (int) $activity['children'], -1))) . '</td>'
                . '<td align="right">' . $e($this->money((string) $activity['amount'], $currency, $locale)) . '</td></tr>';
        }
        if ((float) ($booking['discount_amount'] ?? 0) > 0) {
            $rooms .= '<tr style="border-top:1px solid #e5e5ee;color:#0f7b52"><td colspan="3">' . $e(sprintf($this->text($lang, 'MR_COUPON_DISCOUNT', 'Code %s'), $booking['coupon_code'])) . '</td>'
                . '<td align="right">− ' . $e($this->money((string) $booking['discount_amount'], $currency, $locale)) . '</td></tr>';
        }
        $rooms .= '</table>';

        $taxes = '';
        foreach ($booking['taxes'] as $tax) {
            $label = (int) $tax['included'] === 1
                ? sprintf($this->text($lang, 'MR_TAX_INCLUDED', '%s included'), $tax['name'])
                : (string) $tax['name'];
            $taxes .= $e($label) . ' : ' . $e($this->money((string) $tax['amount'], $currency, $locale)) . '<br>';
        }

        $adminLink = UrlUtils::absolute(rtrim(DOCBASE, '/') . '/' . (defined('PMS_ADMIN_FOLDER') ? PMS_ADMIN_FOLDER : 'admin')
            . '/module=booking&view=form&id=' . (int) $booking['id']);

        $address = trim(implode("\n", array_filter([
            (string) $booking['address'],
            trim($booking['postcode'] . ' ' . $booking['city']),
            (string) $booking['country']
        ])));

        return [
            '{reference}' => $e($booking['reference']),
            '{status}' => $e($this->text($lang, 'MR_STATUS_' . strtoupper((string) $booking['status']), (string) $booking['status'])),
            '{hotel}' => $e($hotel['title']),
            '{hotel_address}' => $e($hotel['address']),
            '{hotel_phone}' => $e($hotel['phone']),
            '{hotel_email}' => $e($hotel['email']),
            '{check_in}' => $e($hotel['check_in']),
            '{check_out}' => $e($hotel['check_out']),
            '{firstname}' => $e($booking['firstname']),
            '{lastname}' => $e($booking['lastname']),
            '{email}' => $e($booking['email']),
            '{phone}' => $e($booking['phone']),
            '{company}' => $e($booking['company']),
            '{address}' => nl2br($e($address), false),
            '{arrival}' => $e($this->date($arrival, $locale)),
            '{departure}' => $e($this->date($departure, $locale)),
            '{nights}' => $e((string) (int) $booking['nights']),
            '{dates}' => $e($arrival === $departure ? $this->date($arrival, $locale) : $this->date($arrival, $locale) . ' – ' . $this->date($departure, $locale)),
            '{guests}' => $e($this->guestsText($lang, (int) $booking['adults'], array_fill(0, (int) $booking['children'], -1))),
            '{rooms}' => $rooms,
            '{taxes}' => $taxes,
            '{total}' => $e($this->money((string) $booking['total'], $currency, $locale)),
            '{payment}' => $this->payment($booking, $lang, $locale),
            '{payment_instructions}' => $this->instructions($booking, $lang, $locale, $link),
            '{due_now}' => $e($this->money(number_format(PaymentService::dueNow($booking) / 100, 2, '.', ''), $currency, $locale)),
            '{paid}' => $e($this->money((string) ($booking['paid'] ?? 0), $currency, $locale)),
            '{balance}' => $e($this->money(number_format(PaymentService::balance($booking) / 100, 2, '.', ''), $currency, $locale)),
            '{deadline}' => $e(($booking['expires_at'] ?? null) !== null ? $this->instant((int) $booking['expires_at'], $locale) : ''),
            '{comments}' => nl2br($e($booking['comments']), false),
            '{link}' => $link !== '' ? '<a href="' . $e($link) . '">' . $e($link) . '</a>' : '',
            '{admin_link}' => '<a href="' . $e($adminLink) . '">' . $e($adminLink) . '</a>'
        ];
    }

    /**
     * Method of payment, prepayment paid or awaited, balance at the hotel, as
     * lines of HTML.
     */
    private function payment(array $booking, int $lang, string $locale): string
    {
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $currency = (string) ($booking['currency'] ?? '');
        $money = function (int $cents) use ($currency, $locale): string {
            return $this->money(number_format($cents / 100, 2, '.', ''), $currency, $locale);
        };
        $method = (string) $booking['payment_method'];
        $lines = [$this->text($lang, 'MR_PAYMENT_' . strtoupper($method), $method)];
        if ($booking['status'] === BookingStatus::CANCELLED) {
            return $e($lines[0]);
        }

        $dueNow = PaymentService::cents($booking['due_now'] ?? 0);
        $paid = PaymentService::cents($booking['paid'] ?? 0);
        $balance = PaymentService::balance($booking);
        if ($dueNow > 0 && $paid < $dueNow) {
            $lines[] = ($booking['expires_at'] ?? null) !== null
                ? sprintf($this->text($lang, 'MR_DEPOSIT_DUE_BEFORE', 'To pay before %2$s: %1$s'), $money($dueNow - $paid), $this->instant((int) $booking['expires_at'], $locale))
                : sprintf($this->text($lang, 'MR_DEPOSIT_DUE', 'To pay now: %s'), $money($dueNow - $paid));
        } elseif ($paid > 0) {
            $lines[] = sprintf($this->text($lang, 'MR_AMOUNT_PAID', 'Paid: %s'), $money($paid));
        }
        $lines[] = $balance > 0
            ? sprintf($this->text($lang, 'MR_BALANCE_AT_HOTEL', 'Left to pay at the hotel: %s'), $money($dueNow > $paid ? $balance - ($dueNow - $paid) : $balance))
            : $this->text($lang, 'MR_PAID_IN_FULL', 'Stay fully paid');

        return implode('<br>', array_map($e, $lines));
    }

    /**
     * How to pay the prepayment still due: bank details, check, or the link
     * of the booking to pay online. Empty when nothing is due.
     */
    private function instructions(array $booking, int $lang, string $locale, string $link): string
    {
        $due = PaymentService::dueNow($booking);
        if ($due <= 0 || $booking['status'] === BookingStatus::CANCELLED) {
            return '';
        }
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $amount = $this->money(number_format($due / 100, 2, '.', ''), (string) ($booking['currency'] ?? ''), $locale);
        $method = (string) $booking['payment_method'];
        if (PaymentMethod::isOnline($method)) {
            return '<p>' . $e(sprintf($this->text($lang, 'MR_PAY_ONLINE_AT', 'Pay %s online on the page of your booking:'), $amount)) . ' '
                . ($link !== '' ? '<a href="' . $e($link) . '">' . $e($link) . '</a>' : '') . '</p>';
        }
        if (!in_array($method, PaymentMethod::DEFERRED, true)) {
            return '';
        }

        $config = Settings::payment($this->db, (int) $booking['id_hotel']);
        $details = $method === PaymentMethod::TRANSFER ? $config->transferDetails : $config->checkDetails;
        $intro = $method === PaymentMethod::TRANSFER
            ? sprintf($this->text($lang, 'MR_TRANSFER_INSTRUCTIONS', 'Please transfer %1$s with the reference %2$s to:'), $amount, $booking['reference'])
            : sprintf($this->text($lang, 'MR_CHECK_INSTRUCTIONS', 'Please send a check of %1$s with the reference %2$s:'), $amount, $booking['reference']);

        return '<p>' . $e($intro) . '</p><p style="padding:10px;background:#f3f3f7">' . nl2br($e($details), false) . '</p>';
    }

    /**
     * Date and time of an instant, in the time zone of the site.
     */
    private function instant(int $timestamp, string $locale): string
    {
        $timezone = defined('PMS_TIME_ZONE') ? (string) PMS_TIME_ZONE : date_default_timezone_get();
        if (class_exists(\IntlDateFormatter::class)) {
            $value = (new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, $timezone))->format($timestamp);
            if (is_string($value)) {
                return $value;
            }
        }

        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone($timezone))->format('Y-m-d H:i');
    }

    /**
     * "2 adults, 1 child (5 years)". Unknown ages (-1) are not shown.
     *
     * @param int[] $ages
     */
    private function guestsText(int $lang, int $adults, array $ages): string
    {
        $parts = [sprintf($adults > 1 ? $this->text($lang, 'MR_N_ADULTS', '%d adults') : $this->text($lang, 'MR_N_ADULT', '%d adult'), $adults)];
        if ($ages !== []) {
            $children = sprintf(count($ages) > 1 ? $this->text($lang, 'MR_N_CHILDREN', '%d children') : $this->text($lang, 'MR_N_CHILD', '%d child'), count($ages));
            $known = array_filter($ages, static function ($age) {
                return $age >= 0;
            });
            if ($known !== []) {
                $children .= ' (' . sprintf($this->text($lang, 'MR_AGES', '%s years'), implode(', ', $known)) . ')';
            }
            $parts[] = $children;
        }

        return implode(', ', $parts);
    }

    /**
     * Contact details of the hotel used by the e-mails.
     *
     * @return array{title:string,email:string,phone:string,address:string,check_in:string,check_out:string}
     */
    public static function hotelData(Hotel $hotel): array
    {
        return [
            'title' => (string) $hotel->title,
            'email' => (string) $hotel->email,
            'phone' => (string) $hotel->phone,
            'address' => (string) $hotel->address,
            'check_in' => (string) $hotel->checkIn,
            'check_out' => (string) $hotel->checkOut
        ];
    }

    /**
     * Contact details of the hotel of a booking, in its language when translated.
     *
     * @return array{title:string,email:string,phone:string,address:string,check_in:string,check_out:string}
     */
    public function hotel(array $booking): array
    {
        $statement = $this->db->prepare(
            'SELECT title, email, phone, address, check_in, check_out FROM pm_hotel WHERE id = :id ORDER BY lang = :lang DESC LIMIT 1'
        );
        $row = $statement !== false && $statement->execute([':id' => (int) $booking['id_hotel'], ':lang' => (int) $booking['lang']])
            ? $statement->fetch(PDO::FETCH_ASSOC)
            : null;
        $row = is_array($row) ? $row : [];

        return [
            'title' => (string) ($row['title'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
            'address' => (string) ($row['address'] ?? ''),
            'check_in' => (string) ($row['check_in'] ?? ''),
            'check_out' => (string) ($row['check_out'] ?? '')
        ];
    }

    /**
     * Absolute URL of the Booking page showing a booking to its guest, in the
     * language of the booking. Built without the front context.
     */
    public function guestLink(array $booking): string
    {
        $statement = $this->db->prepare(
            'SELECT p.alias, l.tag FROM pm_page p JOIN pm_lang l ON l.id = p.lang'
            . ' WHERE p.page_model = :model ORDER BY p.lang = :lang DESC, l.main DESC LIMIT 1'
        );
        $row = $statement !== false && $statement->execute([':model' => 'multiresorts_booking', ':lang' => (int) $booking['lang']])
            ? $statement->fetch(PDO::FETCH_ASSOC)
            : null;
        if (!is_array($row) || (string) $row['alias'] === '') {
            return '';
        }
        $languageSegment = defined('PMS_LANG_ENABLED') && PMS_LANG_ENABLED ? rawurlencode((string) $row['tag']) . '/' : '';
        $path = rtrim(DOCBASE, '/') . '/' . $languageSegment . rawurlencode((string) $row['alias']);

        return UrlUtils::absolute($path . '?' . http_build_query(['ref' => $booking['reference'], 'key' => $booking['token']]));
    }

    private function deliver(string $email, string $name, array $mail, string $replyEmail, string $replyName): bool
    {
        $sent = MailUtils::sendMail($email, $name, $mail['subject'], $mail['content'], $replyEmail, $replyName);
        if (!$sent) {
            error_log('Multiresorts: a booking e-mail could not be sent.');
        }

        return $sent;
    }

    private function guestName(array $booking): string
    {
        return trim($booking['firstname'] . ' ' . $booking['lastname']);
    }

    /**
     * Whether a booking holds activities booked alone, without rooms.
     */
    public static function isActivityOnly(array $booking): bool
    {
        return ($booking['rooms'] ?? []) === [] && ($booking['activities'] ?? []) !== [];
    }

    /**
     * Template in the language of the booking, else in the main language.
     */
    private function template(string $name, int $lang): ?array
    {
        $statement = $this->db->prepare(
            'SELECT e.subject, e.content FROM pm_email_content e JOIN pm_lang l ON l.id = e.lang'
            . ' WHERE e.name = :name ORDER BY e.lang = :lang DESC, l.main DESC LIMIT 1'
        );
        if ($statement === false || !$statement->execute([':name' => $name, ':lang' => $lang])) {
            return null;
        }
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function text(int $lang, string $key, string $fallback): string
    {
        if (!isset($this->texts[$lang])) {
            $this->texts[$lang] = [];
            $statement = $this->db->prepare("SELECT name, value FROM pm_text WHERE lang = :lang AND name LIKE 'MR\\_%'");
            if ($statement !== false && $statement->execute([':lang' => $lang])) {
                foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $this->texts[$lang][(string) $row['name']] = (string) $row['value'];
                }
            }
        }
        $value = $this->texts[$lang][$key] ?? '';

        return $value !== '' ? $value : $fallback;
    }

    private function locale(int $lang): string
    {
        $statement = $this->db->prepare('SELECT locale, tag FROM pm_lang WHERE id = :lang');
        $row = $statement !== false && $statement->execute([':lang' => $lang]) ? $statement->fetch(PDO::FETCH_ASSOC) : null;
        $locale = is_array($row) ? (string) ($row['locale'] ?: $row['tag']) : '';

        return preg_match('/^[a-z]{2,3}(?:[_-][A-Za-z0-9]{2,8})*$/', $locale) ? $locale : (defined('PMS_LOCALE') ? (string) PMS_LOCALE : 'en_GB');
    }

    private function date(string $date, string $locale): string
    {
        $timestamp = gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
        if (class_exists(\IntlDateFormatter::class)) {
            $value = (new \IntlDateFormatter($locale, \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, 'UTC'))->format($timestamp);
            if (is_string($value)) {
                return $value;
            }
        }

        return gmdate('l j F Y', $timestamp);
    }

    private function money(string $amount, string $currency, string $locale): string
    {
        if ($currency !== '' && class_exists(\NumberFormatter::class)) {
            $value = (new \NumberFormatter($locale, \NumberFormatter::CURRENCY))->formatCurrency((float) $amount, $currency);
            if (is_string($value)) {
                return $value;
            }
        }

        return number_format((float) $amount, 2, '.', ' ') . ($currency !== '' ? ' ' . $currency : '');
    }
}
