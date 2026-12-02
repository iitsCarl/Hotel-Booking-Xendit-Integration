<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Bookings;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesFormat;
use DevCarl\Extensions\Multiresorts\Booking\BookingMailer;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Booking\RoomUnits;
use DevCarl\Extensions\Multiresorts\Calendars\CalendarInput;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Payments\PaymentService;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;
use DevCarl\Extensions\Multiresorts\Repositories\CalendarRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PaymentRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PlanningRepository;

/**
 * Booking sheet of the administration (module=booking&view=form&id=…): the
 * stay, the rooms, the amounts, the payments and the guest, with the status
 * changes the booking allows. A request accepted by the hotel waits for its
 * prepayment when one is due. The hotel records the payments it receives
 * (transfer, check, cash, card terminal); bookings are cancelled, not deleted.
 *
 * A stay imported from a platform keeps the dates and the room of its feed
 * and is cancelled on the platform; the hotel adds the guest, the people, the
 * amount to collect and its notes, or chooses not to block its nights.
 */
class BookingScreen extends ModuleController
{
    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $this->assets['assets_css'][] = UrlUtils::extensionAsset('multiresorts', 'css/admin-platforms.css');
    }

    public function form($action = '', $display = '')
    {
        $id = (int) ($_GET['id'] ?? 0);
        $repository = new BookingRepository($this->pms_db);
        $booking = $id > 0 && $this->adminContext->ownsItem($this->pms_db, 'pm_booking', $id) ? $repository->find($id) : null;
        if ($booking === null) {
            header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=booking&view=list');
            exit;
        }

        // A stay of a platform: its dates and room follow the platform, the hotel adds the rest.
        $calendars = new CalendarRepository($this->pms_db);
        $origin = $booking['id_calendar'] !== null ? $calendars->origin($id) : null;

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            if ($this->allowed()) {
                $do = is_string($_POST['do'] ?? null) ? $_POST['do'] : 'status';
                if ($origin === null && in_array($do, ['guest', 'ignore'], true)) {
                    $do = 'none';
                } elseif ($origin !== null && $do === 'status') {
                    $do = 'refused';
                }
                switch ($do) {
                    case 'none':
                        break;
                    case 'record_payment':
                        $this->recordPayment($booking);
                        break;
                    case 'delete_payment':
                        $this->deletePayment($booking);
                        break;
                    case 'guest':
                        $this->saveGuest($calendars, $booking);
                        break;
                    case 'ignore':
                        if ($calendars->ignoreStay($id, time())) {
                            $_SESSION['msg_success'][] = $this->adminContext->texts['MR_ICAL_IGNORED'] ?? 'The nights of this stay are no longer blocked on your site.';
                        }
                        break;
                    case 'refused':
                        $_SESSION['msg_error'][] = $this->adminContext->texts['MR_ERROR_IMPORTED_STATUS'] ?? 'A stay of a platform is cancelled on the platform.';
                        break;
                    default:
                        $this->changeStatus($repository, $booking, is_string($_POST['status'] ?? null) ? $_POST['status'] : '');
                }
            }
            header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=booking&view=form&id=' . $id);
            exit;
        }

        $mailer = new BookingMailer($this->pms_db);
        $this->viewData = array_merge($this->viewData, [
            'booking' => $booking,
            'bookingOrigin' => $origin,
            'bookingHotel' => $mailer->hotel($booking),
            'bookingPayments' => (new PaymentRepository($this->pms_db))->forBooking($id),
            'bookingDue' => PaymentService::dueNow($booking),
            'bookingBalance' => PaymentService::balance($booking),
            'nextStatuses' => $this->adminContext->editAllowed && $origin === null ? BookingStatus::nextStatuses((string) $booking['status']) : [],
            'canEdit' => $this->adminContext->editAllowed,
            'bookingFormat' => new RatesFormat(),
            'bookingUnits' => $this->unitNames((int) $booking['id_hotel']),
            'csrf_token' => Csrf::generateToken()
        ]);
        $this->render('detail', 'module', $this->module->name);
    }

    /**
     * @return array<int,array<int,string>> Room type => unit => name.
     */
    private function unitNames(int $hotelId): array
    {
        $names = [];
        foreach ((new PlanningRepository($this->pms_db))->rooms($hotelId, RatesAccess::language()) as $room) {
            $names[$room['id']] = RoomUnits::names($room['stock'], $room['unit_names']);
        }

        return $names;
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
        if (!$this->adminContext->editAllowed) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_STATUS'] ?? 'This change is not allowed.';
            return false;
        }

        return true;
    }

    private function changeStatus(BookingRepository $repository, array $booking, string $to): void
    {
        $texts = $this->adminContext->texts;
        $from = (string) $booking['status'];

        if ($from === BookingStatus::PENDING && $to === BookingStatus::CONFIRMED) {
            // An accepted request waits for its prepayment when one is due.
            $method = (string) $booking['payment_method'];
            $to = BookingStatus::accepted($method, PaymentService::cents($booking['due_now']), PaymentService::cents($booking['paid']));
            $days = (new PaymentService($this->pms_db))->config($booking)->paymentDays;
            $done = $repository->accept((int) $booking['id'], $to, $to === BookingStatus::AWAITING_PAYMENT && $days > 0 ? time() + $days * 86400 : null);
        } else {
            $done = $repository->changeStatus((int) $booking['id'], $from, $to);
        }
        if (!$done) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_STATUS'] ?? 'This status cannot be applied to the booking.';
            return;
        }

        $_SESSION['msg_success'][] = $texts['MR_STATUS_SAVED'] ?? 'Status saved.';
        if (($_POST['notify'] ?? '') === '1') {
            $booking = $repository->find((int) $booking['id']) ?? $booking;
            $templates = [
                BookingStatus::CONFIRMED => BookingMailer::TO_GUEST_CONFIRMED,
                BookingStatus::AWAITING_PAYMENT => BookingMailer::TO_GUEST_AWAITING,
                BookingStatus::CANCELLED => BookingMailer::TO_GUEST_CANCELLED
            ];
            $mailer = new BookingMailer($this->pms_db);
            $sent = isset($templates[$to]) && $mailer->sendToGuest($booking, $mailer->hotel($booking), $templates[$to], $mailer->guestLink($booking));
            if ($sent) {
                $_SESSION['msg_success'][] = $texts['MR_GUEST_NOTIFIED'] ?? 'The guest has been notified by e-mail.';
            } else {
                $_SESSION['msg_error'][] = $texts['MR_GUEST_NOT_NOTIFIED'] ?? 'The e-mail to the guest could not be sent.';
            }
        }
    }

    /**
     * Payment received by the hotel; the booking awaiting it is confirmed.
     */
    private function recordPayment(array $booking): void
    {
        $texts = $this->adminContext->texts;
        $raw = is_string($_POST['amount'] ?? null) ? trim(str_replace([' ', ','], ['', '.'], $_POST['amount'])) : '';
        $method = is_string($_POST['method'] ?? null) ? $_POST['method'] : '';
        $date = is_string($_POST['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date']) ? $_POST['date'] : '';
        if (!is_numeric($raw) || (float) $raw <= 0 || (float) $raw > 1000000 || !in_array($method, PaymentMethod::RECORDED, true) || $date === '') {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_PAYMENT_INPUT'] ?? 'Give the amount, the method and the date of the payment.';
            return;
        }

        // Noon of that day in the time zone of the site.
        $timezone = new \DateTimeZone(defined('PMS_TIME_ZONE') ? (string) PMS_TIME_ZONE : date_default_timezone_get());
        $paidDate = (new \DateTimeImmutable($date . ' 12:00:00', $timezone))->getTimestamp();
        $note = is_string($_POST['note'] ?? null) ? trim(mb_substr($_POST['note'], 0, 250)) : '';
        $confirmed = (new PaymentService($this->pms_db))->record(
            $booking,
            (int) round((float) $raw * 100),
            $method,
            $note,
            isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null,
            $paidDate,
            ($_POST['notify'] ?? '') === '1'
        );
        $_SESSION['msg_success'][] = $texts['MR_PAYMENT_RECORDED'] ?? 'The payment has been recorded.';
        if ($confirmed) {
            $_SESSION['msg_success'][] = $texts['MR_BOOKING_CONFIRMED_BY_PAYMENT'] ?? 'The prepayment is paid: the booking is confirmed.';
        }
    }

    private function saveGuest(CalendarRepository $calendars, array $booking): void
    {
        $texts = $this->adminContext->texts;
        [$values, $errors] = CalendarInput::guest($_POST);
        if ($errors !== []) {
            foreach ($errors as $key) {
                $_SESSION['msg_error'][] = $texts[$key] ?? $key;
            }
            return;
        }
        $calendars->saveGuest((int) $booking['id'], $values, time());
        $_SESSION['msg_success'][] = $texts['MR_ICAL_GUEST_SAVED'] ?? 'The stay has been saved.';
    }

    private function deletePayment(array $booking): void
    {
        $payments = new PaymentRepository($this->pms_db);
        if (!$payments->deleteRecorded((int) ($_POST['payment'] ?? 0), (int) $booking['id'])) {
            $_SESSION['msg_error'][] = $this->adminContext->texts['MR_ERROR_PAYMENT_DELETE'] ?? 'Only the payments recorded by hand can be deleted.';
            return;
        }
        $payments->refreshPaid((int) $booking['id']);
        $_SESSION['msg_success'][] = $this->adminContext->texts['MR_PAYMENT_DELETED'] ?? 'The payment has been deleted.';
    }
}
