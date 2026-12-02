<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Bookings;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesFormat;
use DevCarl\Extensions\Multiresorts\Booking\AvailabilityRequests;
use DevCarl\Extensions\Multiresorts\Booking\BookingEditor;
use DevCarl\Extensions\Multiresorts\Booking\BookingEditService;
use DevCarl\Extensions\Multiresorts\Booking\BookingMailer;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\AvailabilityRequestRepository;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;

/**
 * Booking made or changed by the hotel (module=booking&view=edit): a guest
 * who calls, writes or walks in, or a booking changed after a call. Dates,
 * rooms and room numbers, guests, amounts, services, discount and guest
 * details are all editable; every amount left empty follows the rates, and
 * the taxes and the total always follow the amounts. The guest may receive
 * the booking as it is now by e-mail.
 */
final class BookingEditScreen extends ModuleController
{
    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $this->assets['assets_css'][] = UrlUtils::extensionAsset('multiresorts', 'css/admin-booking-edit.css');
        $this->assets['assets_js'][] = UrlUtils::extensionAsset('multiresorts', 'js/admin-booking-edit.js');
    }

    public function edit($action = '', $display = '')
    {
        $texts = $this->adminContext->texts;
        $lang = RatesAccess::language();
        $hotels = (new RatesAccess($this->pms_db, $lang))->hotels();
        $id = (int) ($_GET['id'] ?? 0);
        $booking = null;
        if ($id > 0) {
            $booking = $this->adminContext->ownsItem($this->pms_db, 'pm_booking', $id) ? (new BookingRepository($this->pms_db))->find($id) : null;
            if ($booking === null || !isset($hotels[(int) $booking['id_hotel']])) {
                $this->leave('module=booking&view=list', 'MR_ERROR_ACCESS', 'This booking does not exist or belongs to another hotel.');
            }
            if ($booking['status'] === BookingStatus::CANCELLED) {
                $this->leave('module=booking&view=form&id=' . $id, 'MR_ERROR_EDIT_CANCELLED', 'A cancelled booking cannot be changed.');
            }
            if ($booking['id_calendar'] !== null) {
                $this->leave('module=booking&view=form&id=' . $id, 'MR_ERROR_EDIT_IMPORTED', 'The dates and the room of a stay of a platform change on the platform.');
            }
            $hotelId = (int) $booking['id_hotel'];
        } else {
            $hotelId = (int) ($_POST['hotel'] ?? $_GET['hotel'] ?? 0);
            if (!isset($hotels[$hotelId])) {
                $hotelId = (int) (array_key_first($hotels) ?? 0);
            }
            if ($hotelId === 0) {
                $this->leave('module=booking&view=list', 'MR_NO_HOTEL_RATES', 'No hotel is assigned to your account.');
            }
        }

        $service = new BookingEditService($this->pms_db, $lang);
        $guestLang = $booking !== null ? (int) $booking['lang'] : (int) ($_POST['lang'] ?? 0);
        $standardTitle = $service->standardTitle($guestLang > 0 ? $guestLang : $lang);
        $hotel = $service->hotel($hotelId);
        $errors = [];

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            [$draft, $errors] = BookingEditor::read($_POST, $booking['activities'] ?? []);
            $evaluation = $service->evaluate($hotelId, $draft, $id, $standardTitle);
            $errors += $evaluation['errors'];
            if ($errors === [] && $evaluation['warnings'] !== [] && ($_POST['confirm_overbooking'] ?? '') !== '1') {
                $errors['overbooking'] = 'MR_ERROR_CONFIRM_OVERBOOKING';
            }
            if ($errors === [] && $this->allowed()) {
                $this->save($service, $hotelId, $draft, $evaluation, $booking, $standardTitle);
            }
            if ($errors !== []) {
                $_SESSION['msg_error'][] = $texts['MR_ERROR_BOOKING_FORM'] ?? 'Please check the fields marked in red.';
            }
        } else {
            $draft = $booking !== null ? self::draftOf($booking) : $this->newDraft($hotel, $hotelId);
            $evaluation = $service->evaluate($hotelId, $draft, $id, $standardTitle);
        }

        $this->viewData = array_merge($this->viewData, [
            'editBooking' => $booking,
            'editHotels' => $hotels,
            'editHotelId' => $hotelId,
            'editHotel' => $hotel,
            'editDraft' => $draft,
            'editEvaluation' => $evaluation,
            'editErrors' => $errors,
            'editLanguages' => $this->languages(),
            'editFormat' => new RatesFormat(),
            'editStandardTitle' => $standardTitle,
            'editXhr' => DOCBASE . PMS_ADMIN_FOLDER . '/xhr/' . BookingEditXhr::NAME,
            'editMethods' => PaymentMethod::ALL,
            'csrf_token' => Csrf::generateToken()
        ]);
        $this->render('edit', 'module', $this->module->name);
    }

    /**
     * Hint under a price: at the rates, or typed in with the price at the
     * rates and a button to apply it.
     *
     * @param array{rate:?int}|null $price
     */
    public static function hint(?array $price, ?int $typed, RatesFormat $format, callable $text): string
    {
        $rate = $price['rate'] ?? null;
        $atRates = '<i class="fa-light fa-check" aria-hidden="true"></i> ' . HtmlUtils::escape($text('MR_AT_RATES', 'At the current rates'));
        if ($typed === null || $typed === $rate) {
            return $rate !== null ? $atRates : '';
        }
        if ($rate === null) {
            return HtmlUtils::escape($text('MR_TYPED_PRICE', 'Price typed in'));
        }

        return HtmlUtils::escape(sprintf($text('MR_RATE_IS', 'At the rates: %s'), $format->cents($rate)))
            . ' <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-mr-apply-rate>' . HtmlUtils::escape($text('MR_APPLY_RATE', 'Apply')) . '</button>';
    }

    /**
     * Text of a warning of the form: a room type booked beyond its rooms
     * open, or a session beyond its places.
     *
     * @param array{title:string,date:string,over:int,kind?:string,time?:string} $warning
     */
    public static function warningText(array $warning, RatesFormat $format, callable $text): string
    {
        if (($warning['kind'] ?? '') === 'activity') {
            return sprintf($text('MR_WARNING_ACTIVITY_FULL', '%1$s: %3$d participant(s) more than the places left on %2$s.'), $warning['title'], $format->date($warning['date'], true) . ' ' . ($warning['time'] ?? ''), $warning['over']);
        }

        return sprintf($text('MR_WARNING_OVERBOOKED', '%1$s: %3$d room(s) more than open on %2$s.'), $warning['title'], $format->date($warning['date'], true), $warning['over']);
    }

    /**
     * Sessions offered to an activity added: those of the stay, with their
     * places left; the one chosen stays offered when it is not any more.
     *
     * @param array<string,array{date:string,time:string,left:int}> $slots
     * @return array<int,array{value:string,label:string,full:bool}>
     */
    public static function sessionChoices(array $slots, string $selected, RatesFormat $format, callable $text): array
    {
        $choices = [];
        foreach ($slots as $key => $slot) {
            $places = $slot['left'] > 0 ? sprintf($text('MR_PLACES_LEFT_SHORT', '%d left'), $slot['left']) : $text('MR_SESSION_FULL', 'full');
            $choices[] = ['value' => (string) $key, 'label' => $format->dayDate($slot['date']) . ' · ' . $slot['time'] . ' · ' . $places, 'full' => $slot['left'] <= 0];
        }
        if ($selected !== '' && !isset($slots[$selected])) {
            $choices[] = ['value' => $selected, 'label' => $selected, 'full' => true];
        }

        return $choices;
    }

    /**
     * Draft of a stored booking: every amount as it was agreed.
     */
    public static function draftOf(array $booking): array
    {
        $cents = static function ($amount): int {
            return (int) round((float) $amount * 100);
        };
        $draft = [
            'arrival' => gmdate('Y-m-d', (int) $booking['arrival']),
            'departure' => gmdate('Y-m-d', (int) $booking['departure']),
            'source' => (string) ($booking['source'] ?? 'website'),
            'status' => (string) $booking['status'],
            'payment_method' => (string) ($booking['payment_method'] ?? PaymentMethod::ARRIVAL),
            'due_now' => $cents($booking['due_now'] ?? 0),
            'discount' => $cents($booking['discount_amount'] ?? 0),
            'lang' => (int) $booking['lang'],
            'comments' => (string) ($booking['comments'] ?? ''),
            'notes' => (string) ($booking['notes'] ?? ''),
            'guest' => [],
            'rooms' => [],
            'services' => [],
            'activities' => []
        ];
        foreach (array_keys(BookingEditor::GUEST_FIELDS) as $field) {
            $draft['guest'][$field] = (string) ($booking[$field] ?? '');
        }
        foreach ($booking['rooms'] as $room) {
            $draft['rooms'][] = [
                'line' => (int) $room['id'],
                'id_room' => (int) $room['id_room'],
                'unit' => $room['unit'] !== null && (int) $room['unit'] > 0 ? (int) $room['unit'] : BookingEditor::UNIT_NONE,
                'id_rate_plan' => (int) $room['id_rate_plan'],
                'adults' => (int) $room['adults'],
                'ages' => $room['children_ages'],
                'amount' => $cents($room['amount'])
            ];
        }
        foreach ($booking['services'] as $service) {
            $draft['services'][] = [
                'id_service' => (int) $service['id_service'],
                'title' => (string) $service['title'],
                'quantity' => max(1, (int) $service['quantity']),
                'amount' => $cents($service['amount'])
            ];
        }
        foreach ($booking['activities'] as $index => $activity) {
            $amount = $cents($activity['amount']);
            $vat = $cents($activity['vat_amount'] ?? 0);
            $draft['activities'][] = [
                'index' => $index,
                'id_activity' => (int) $activity['id_activity'],
                'title' => (string) $activity['title'],
                'date' => (int) $activity['date'],
                'time' => (string) $activity['time'],
                'adults' => (int) $activity['adults'],
                'children' => (int) $activity['children'],
                'amount' => $amount,
                'vat_rate' => $amount > $vat && $vat > 0 ? $vat / ($amount - $vat) * 100 : 0.0
            ];
        }

        return $draft;
    }

    /**
     * New booking, from the planning or the list: the dates, room and room
     * number chosen, the mandatory services, prices at the rates. From the
     * request of a guest, its dates, party, guest and message.
     */
    private function newDraft(array $hotel, int $hotelId): array
    {
        $today = Stay::today();
        $request = $this->request($hotelId);
        $arrival = is_string($_GET['arrival'] ?? null) && Stay::isDate($_GET['arrival']) ? $_GET['arrival'] : $today;
        $departure = is_string($_GET['departure'] ?? null) && Stay::isDate($_GET['departure']) && $_GET['departure'] > $arrival
            ? $_GET['departure']
            : Stay::addDays($arrival, 1);
        $roomId = (int) ($_GET['room'] ?? 0);
        if (!isset($hotel['rooms'][$roomId])) {
            $roomId = (int) (array_key_first($hotel['rooms']) ?? 0);
        }
        $unit = (int) ($_GET['unit'] ?? 0);

        $input = ['arrival' => $arrival, 'departure' => $departure, 'source' => 'phone'];
        if ($request !== null) {
            $input = [
                'arrival' => gmdate('Y-m-d', (int) $request['arrival']),
                'departure' => gmdate('Y-m-d', (int) $request['departure']),
                'source' => 'website',
                'lang' => (int) $request['lang'],
                'firstname' => (string) $request['firstname'],
                'lastname' => (string) $request['lastname'],
                'email' => (string) $request['email'],
                'phone' => (string) $request['phone'],
                'comments' => (string) $request['message']
            ];
        }
        $draft = BookingEditor::read($input)[0];
        $draft['rooms'] = [[
            'line' => 0,
            'id_room' => $roomId,
            'unit' => $unit > 0 && $unit <= ($hotel['rooms'][$roomId]['stock'] ?? 0) ? $unit : BookingEditor::UNIT_AUTO,
            'id_rate_plan' => 0,
            'adults' => $request !== null ? max(1, (int) $request['adults']) : 2,
            'ages' => $request !== null ? AvailabilityRequests::ages((string) $request['children_ages']) : [],
            'amount' => null
        ]];
        foreach ($hotel['services'] as $service) {
            if ($service->mandatory) {
                $draft['services'][] = ['id_service' => $service->id, 'title' => $service->title, 'quantity' => 1, 'amount' => null];
            }
        }

        return $draft;
    }

    private function save(BookingEditService $service, int $hotelId, array $draft, array $evaluation, ?array $booking, string $standardTitle): void
    {
        $texts = $this->adminContext->texts;
        try {
            $saved = $service->save($hotelId, $draft, $evaluation, $booking, $standardTitle);
        } catch (\Throwable $exception) {
            error_log('Multiresorts booking edit: ' . $exception->getMessage());
            $_SESSION['msg_error'][] = $texts['MR_ERROR_SAVE'] ?? 'The changes could not be saved.';
            return;
        }

        $_SESSION['msg_success'][] = $booking !== null
            ? ($texts['MR_BOOKING_UPDATED'] ?? 'The booking has been updated.')
            : sprintf($texts['MR_BOOKING_CREATED'] ?? 'Booking %s created.', $saved['reference']);
        // A booking made from the request of a guest answers it.
        $request = $booking === null ? $this->request($hotelId) : null;
        if ($request !== null) {
            (new AvailabilityRequestRepository($this->pms_db))->setStatus((int) $request['id'], AvailabilityRequests::BOOKED, (int) ($_SESSION['user']['id'] ?? 0), time(), (int) $saved['id']);
        }

        $stored = (new BookingRepository($this->pms_db))->find($saved['id']);
        if (($_POST['notify'] ?? '') === '1' && $stored !== null && filter_var((string) $stored['email'], FILTER_VALIDATE_EMAIL)) {
            $templates = [
                BookingStatus::CONFIRMED => BookingMailer::TO_GUEST_CONFIRMED,
                BookingStatus::PENDING => BookingMailer::TO_GUEST_REQUESTED,
                BookingStatus::AWAITING_PAYMENT => BookingMailer::TO_GUEST_AWAITING
            ];
            $template = $booking !== null ? BookingMailer::TO_GUEST_UPDATED : ($templates[$stored['status']] ?? BookingMailer::TO_GUEST_CONFIRMED);
            $mailer = new BookingMailer($this->pms_db);
            if ($mailer->sendToGuest($stored, $mailer->hotel($stored), $template, $mailer->guestLink($stored))) {
                $_SESSION['msg_success'][] = $texts['MR_GUEST_NOTIFIED'] ?? 'The guest has been notified by e-mail.';
            } else {
                $_SESSION['msg_error'][] = $texts['MR_GUEST_NOT_NOTIFIED'] ?? 'The e-mail to the guest could not be sent.';
            }
        }

        header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=booking&view=form&id=' . $saved['id'], true, 303);
        exit;
    }

    /**
     * Request of a guest the new booking comes from (?request=), when it is
     * one of this hotel and not booked yet.
     */
    private function request(int $hotelId): ?array
    {
        $id = (int) ($_GET['request'] ?? 0);
        $request = $id > 0 ? (new AvailabilityRequestRepository($this->pms_db))->find($id) : null;

        return $request !== null && (int) $request['id_hotel'] === $hotelId && $request['status'] !== AvailabilityRequests::BOOKED ? $request : null;
    }

    private function allowed(): bool
    {
        $texts = $this->adminContext->texts;
        if (!Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_FORM_EXPIRED'] ?? 'The form has expired, please try again.';
            return false;
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_DEMO'] ?? 'Changes are disabled in the demo.';
            return false;
        }

        return true;
    }

    /**
     * @return array<int,string> Language id => title, for the e-mails to the guest.
     */
    private function languages(): array
    {
        $languages = [];
        $statement = $this->pms_db->prepare('SELECT id, title FROM pm_lang WHERE checked = 1 ORDER BY `rank`, id');
        if ($statement !== false && $statement->execute()) {
            foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $languages[(int) $row['id']] = (string) $row['title'];
            }
        }

        return $languages;
    }

    /**
     * @return never
     */
    private function leave(string $url, string $key, string $fallback): void
    {
        $_SESSION['msg_error'][] = $this->adminContext->texts[$key] ?? $fallback;
        header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/' . $url);
        exit;
    }
}
