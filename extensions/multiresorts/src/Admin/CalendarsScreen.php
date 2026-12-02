<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Booking\RoomUnits;
use DevCarl\Extensions\Multiresorts\Calendars\CalendarImporter;
use DevCarl\Extensions\Multiresorts\Calendars\CalendarInput;
use DevCarl\Extensions\Multiresorts\Controllers\CalendarFeed;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\CalendarRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PlanningRepository;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Calendars of a hotel shared with the platforms (module=hotel&view=calendars):
 * for each room, the listings it has on Airbnb, Booking.com, Vrbo…, the
 * address of its feed to give to each platform and the address of the
 * platform feed to read. A calendar saved with an address is read at once,
 * so that the hotel sees right away whether the link works. Owners manage the
 * calendars of their own hotels.
 */
final class CalendarsScreen extends ModuleController
{
    private const LOGS_SHOWN = 8;

    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $this->assets['assets_css'][] = UrlUtils::extensionAsset('multiresorts', 'css/admin-calendars.css');
        $this->assets['assets_css'][] = UrlUtils::extensionAsset('multiresorts', 'css/admin-platforms.css');
        $this->assets['assets_js'][] = UrlUtils::extensionAsset('multiresorts', 'js/admin-calendars.js');
    }

    public function show($action = '', $display = '')
    {
        $lang = RatesAccess::language();
        $hotels = (new RatesAccess($this->pms_db, $lang))->hotels();
        $hotelId = (int) ($_POST['hotel'] ?? $_GET['hotel'] ?? 0);
        if (!isset($hotels[$hotelId])) {
            $hotelId = (int) (array_key_first($hotels) ?? 0);
        }
        $calendars = new CalendarRepository($this->pms_db);
        $rooms = $hotelId > 0 ? (new PlanningRepository($this->pms_db))->rooms($hotelId, $lang) : [];

        if (in_array($action, ['add', 'save', 'sync', 'renew', 'delete'], true) && $hotelId > 0) {
            $anchor = $this->act($action, $hotelId, $rooms, $calendars);
            header('Location: module=hotel&view=calendars&hotel=' . $hotelId . ($anchor !== '' ? '#' . $anchor : ''), true, 303);
            exit;
        }

        $today = Stay::today();
        $list = $hotelId > 0 ? $calendars->hotelCalendars($hotelId, $today) : [];
        $units = [];
        foreach ($rooms as $roomId => $room) {
            $units[$roomId] = RoomUnits::names($room['stock'], $room['unit_names']);
        }
        $feeds = [];
        foreach ($list as $id => $calendar) {
            $feeds[$id] = CalendarFeed::url((string) $calendar['token']);
        }

        $this->viewData = array_merge($this->viewData, [
            'calendarHotels' => $hotels,
            'calendarHotelId' => $hotelId,
            'calendarRooms' => $rooms,
            'calendarUnits' => $units,
            'calendarList' => $list,
            'calendarFeeds' => $feeds,
            'calendarLogs' => $calendars->logs(array_keys($list), self::LOGS_SHOWN),
            'calendarInterval' => Settings::calendarInterval($this->pms_db),
            'calendarNow' => time(),
            'calendarSettingsUrl' => ($_SESSION['user']['type'] ?? '') === 'administrator' ? 'module=extensions&view=settings&display=' . Settings::SCOPE : '',
            'csrf_token' => Csrf::generateToken()
        ]);
        $this->render('calendars', 'module', $this->module->name);
    }

    /**
     * Run an action of the form and say how it went.
     *
     * @param array<int,array{id:int,title:string,stock:int,unit_names:string,published:bool}> $rooms
     * @return string Anchor of the calendar concerned.
     */
    private function act(string $action, int $hotelId, array $rooms, CalendarRepository $calendars): string
    {
        $texts = $this->adminContext->texts;
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $texts['BAD_TOKEN1'] ?? 'The security token is invalid.';
            return '';
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_DEMO'] ?? 'This action is disabled in the demo mode';
            return '';
        }

        $now = time();
        $calendar = null;
        if ($action !== 'add') {
            $calendar = $calendars->find((int) ($_POST['id'] ?? 0));
            if ($calendar === null || (int) $calendar['id_hotel'] !== $hotelId) {
                $_SESSION['msg_error'][] = $texts['MR_ERROR_ACCESS'] ?? 'This item does not exist or belongs to another hotel.';
                return '';
            }
        }

        if ($action === 'add' || $action === 'save') {
            $roomId = $calendar !== null ? (int) $calendar['id_room'] : (int) ($_POST['room'] ?? 0);
            if (!isset($rooms[$roomId])) {
                $_SESSION['msg_error'][] = $texts['MR_ERROR_ACCESS'] ?? 'This item does not exist or belongs to another hotel.';
                return '';
            }
            [$values, $errors] = CalendarInput::read($_POST, $rooms[$roomId]['stock'], CalendarFeed::domain());
            if ($errors === [] && $values['url'] !== '') {
                $used = $calendars->urlUsedBy($values['url'], $calendar !== null ? (int) $calendar['id'] : 0);
                if ($used !== null) {
                    $errors['url'] = 'MR_ICAL_ERROR_DUPLICATE';
                }
            }
            if ($errors !== []) {
                foreach ($errors as $key) {
                    $_SESSION['msg_error'][] = $texts[$key] ?? $key;
                }
                return $calendar !== null ? 'calendar-' . $calendar['id'] : 'room-' . $roomId;
            }
            if ($calendar === null) {
                $id = $calendars->create($hotelId, $roomId, $values, $now);
            } else {
                $id = (int) $calendar['id'];
                $calendars->update($calendar, $values, $now);
            }
            $_SESSION['msg_success'][] = $texts['MR_ICAL_SAVED'] ?? 'The calendar has been saved.';
            $saved = $calendars->find($id);
            if ($saved !== null && $values['url'] !== '' && $values['checked'] === 1) {
                $this->report((new CalendarImporter($this->pms_db))->sync($saved, Settings::calendarInterval($this->pms_db)));
            }
            return 'calendar-' . $id;
        }

        $id = (int) $calendar['id'];
        switch ($action) {
            case 'sync':
                if ((string) $calendar['url'] === '') {
                    $_SESSION['msg_error'][] = $texts['MR_ICAL_NO_IMPORT'] ?? 'This calendar reads no platform feed.';
                    break;
                }
                $this->report((new CalendarImporter($this->pms_db))->sync($calendar, Settings::calendarInterval($this->pms_db)));
                break;
            case 'renew':
                $calendars->renewToken($id, $now);
                $_SESSION['msg_success'][] = $texts['MR_ICAL_RENEWED'] ?? 'The address of the feed has changed: give the new one to the platform.';
                break;
            case 'delete':
                $cancelled = $calendars->remove($id, ($_POST['stays'] ?? 'keep') !== 'cancel', Stay::today(), $now);
                $_SESSION['msg_success'][] = sprintf($texts['MR_ICAL_DELETED'] ?? 'The calendar has been removed (%d stays cancelled).', $cancelled);
                return 'room-' . (int) $calendar['id_room'];
        }

        return 'calendar-' . $id;
    }

    /**
     * Message telling the result of a sync.
     *
     * @param array{status:string,reason:string,events:int,created:int,updated:int,cancelled:int,conflicts:int,moved:string[]} $result
     */
    private function report(array $result): void
    {
        $texts = $this->adminContext->texts;
        switch ($result['status']) {
            case 'error':
                $key = 'MR_ICAL_ERROR_' . strtoupper($result['reason']);
                $_SESSION['msg_error'][] = $texts[$key] ?? ($texts['MR_ICAL_ERROR_INTERNAL'] ?? 'The calendar could not be read.');
                return;
            case 'unchanged':
                $_SESSION['msg_success'][] = $texts['MR_ICAL_UNCHANGED'] ?? 'The platform calendar has not changed since it was last read.';
                return;
            case 'held':
                $_SESSION['msg_notice'][] = $texts['MR_ICAL_HELD'] ?? 'The platform calendar is empty while stays are to come: nothing is cancelled yet, it will be read again.';
                return;
        }
        $_SESSION['msg_success'][] = sprintf(
            $texts['MR_ICAL_READ'] ?? 'Platform calendar read: %d events, %d stays imported, %d changed, %d cancelled.',
            $result['events'], $result['created'], $result['updated'], $result['cancelled']
        );
        if ($result['moved'] !== []) {
            $_SESSION['msg_notice'][] = sprintf($texts['MR_ICAL_MOVED'] ?? 'Bookings moved to another room: %s.', implode(', ', $result['moved']));
        }
        if ($result['conflicts'] > 0) {
            $_SESSION['msg_error'][] = sprintf($texts[$result['conflicts'] > 1 ? 'MR_ICAL_CONFLICTS' : 'MR_ICAL_CONFLICT'] ?? '%d stays share a room with another booking: see the planning.', $result['conflicts']);
        }
    }
}
