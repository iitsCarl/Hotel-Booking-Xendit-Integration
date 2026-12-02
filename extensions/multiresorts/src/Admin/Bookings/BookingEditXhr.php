<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Bookings;

use DevCarl\Admin\Models\AdminContext;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesFormat;
use DevCarl\Extensions\Multiresorts\Booking\BookingEditor;
use DevCarl\Extensions\Multiresorts\Booking\BookingEditService;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;

/**
 * Amounts of the booking form while the hotel edits it (POST
 * /{admin}/xhr/mr_booking_edit, the fields of the form): prices at the rates
 * of each room and service, amounts, rooms booked beyond the stock and
 * fields to fix. Nothing is saved. The router has checked the session, the
 * CSRF token and the edit permission on the booking module.
 */
final class BookingEditXhr
{
    public const NAME = 'mr_booking_edit';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function handle(): void
    {
        $context = AdminContext::get();
        $texts = $context->texts;
        $text = static function ($key, $fallback) use ($texts) {
            $value = $texts[$key] ?? '';
            return is_string($value) && $value !== '' ? $value : $fallback;
        };
        $lang = RatesAccess::language();
        $hotels = (new RatesAccess($this->db, $lang))->hotels();

        $bookingId = (int) ($_POST['booking'] ?? 0);
        $booking = null;
        if ($bookingId > 0) {
            $booking = $context->ownsItem($this->db, 'pm_booking', $bookingId) ? (new BookingRepository($this->db))->find($bookingId) : null;
            // A stay of a platform keeps the dates and the room of its feed.
            if ($booking === null || $booking['status'] === BookingStatus::CANCELLED || $booking['id_calendar'] !== null) {
                $booking = null;
                $hotelId = 0;
            } else {
                $hotelId = (int) $booking['id_hotel'];
            }
        } else {
            $hotelId = (int) ($_POST['hotel'] ?? 0);
        }
        if (!isset($hotels[$hotelId])) {
            http_response_code(403);
            echo json_encode(['error' => ['code' => 'MR_ERROR_ACCESS', 'message' => $text('MR_ERROR_ACCESS', 'Access denied.')]]);
            return;
        }

        $service = new BookingEditService($this->db, $lang);
        [$draft, $errors] = BookingEditor::read($_POST, $booking['activities'] ?? []);
        $guestLang = $booking !== null ? (int) $booking['lang'] : $draft['lang'];
        $evaluation = $service->evaluate($hotelId, $draft, $bookingId, $service->standardTitle($guestLang > 0 ? $guestLang : $lang));
        $errors += $evaluation['errors'];
        $format = new RatesFormat();
        $input = static function (?int $cents) use ($format): string {
            return $cents === null ? '' : $format->input($cents / 100);
        };

        $rooms = [];
        foreach ($draft['rooms'] as $index => $line) {
            $price = $evaluation['priced']['rooms'][$index] ?? null;
            $rooms[] = ['placeholder' => $input($price['rate'] ?? null), 'hint' => BookingEditScreen::hint($price, $line['amount'], $format, $text)];
        }
        $services = [];
        foreach ($draft['services'] as $index => $line) {
            $services[] = ['placeholder' => $input($evaluation['priced']['services'][$index]['computed'] ?? null)];
        }
        // Activities added: their price and the sessions of the stay; those kept: nothing to change.
        $activities = [];
        foreach ($draft['activities'] as $index => $line) {
            $activities[] = $line['index'] === null
                ? ['placeholder' => $input($evaluation['priced']['activities'][$index]['computed'] ?? null), 'sessions' => BookingEditScreen::sessionChoices($evaluation['sessions'][$index] ?? [], $line['slot'], $format, $text)]
                : null;
        }
        $warnings = [];
        foreach ($evaluation['warnings'] as $warning) {
            $warnings[] = BookingEditScreen::warningText($warning, $format, $text);
        }
        $messages = [];
        foreach ($errors as $field => $key) {
            $messages[$field] = $text($key, $key);
        }
        $renderSummary = require dirname(__DIR__, 3) . '/admin/modules/booking/views/edit_summary.php';

        echo json_encode([
            'rooms' => $rooms,
            'services' => $services,
            'activities' => $activities,
            'summary' => $renderSummary($evaluation, $booking, $format, $text),
            'warnings' => $warnings,
            'errors' => $messages
        ]);
    }
}
