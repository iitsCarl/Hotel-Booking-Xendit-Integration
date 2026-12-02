<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Rates;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Pricing\PriceCalculator;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\PricingRepository;

/**
 * Rates screen of a hotel (module=rate&view=list), in three tabs: a calendar
 * of the month to change prices, rules and closings over a selection, the
 * seasons of a year in chronological order, and the occupancy pricing of the
 * hotel and its rooms.
 */
class RatesScreen extends ModuleController
{
    public const TABS = ['calendar', 'seasons', 'occupancy'];

    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $this->assets['assets_css'][] = UrlUtils::extensionAsset('multiresorts', 'css/admin-rates.css');
        $this->assets['assets_js'][] = UrlUtils::extensionAsset('multiresorts', 'js/admin-rates.js');
    }

    public function list($action = '', $display = '')
    {
        $lang = RatesAccess::language();
        $hotels = (new RatesAccess($this->pms_db, $lang))->hotels();
        $hotelId = (int) ($_GET['hotel'] ?? 0);
        if (!isset($hotels[$hotelId])) {
            $hotelId = (int) (array_key_first($hotels) ?? 0);
        }
        $tab = in_array($_GET['tab'] ?? '', self::TABS, true) ? $_GET['tab'] : 'calendar';
        $today = Stay::today();
        $month = is_string($_GET['month'] ?? null) && preg_match('/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', $_GET['month'])
            ? $_GET['month']
            : substr($today, 0, 7);
        $year = is_string($_GET['year'] ?? null) && preg_match('/^(19|20)\d{2}$/', $_GET['year'])
            ? (int) $_GET['year']
            : (int) substr($today, 0, 4);
        $format = new RatesFormat();

        $data = [
            'ratesHotels' => $hotels,
            'ratesHotelId' => $hotelId,
            'ratesTab' => $tab,
            'ratesToday' => $today,
            'ratesMonth' => $month,
            'ratesYear' => $year,
            'ratesFormat' => $format,
            'ratesRooms' => [],
            'ratesHotelPricing' => null,
            'ratesDays' => [],
            'ratesCells' => [],
            'ratesSeasons' => [],
            'ratesRules' => [],
            'ratesClosings' => [],
            'ratesGantt' => [],
            'ratesConfig' => []
        ];

        if ($hotelId > 0) {
            $store = new RatesStore($this->pms_db, $lang);
            $rooms = $store->rooms($hotelId);
            $hotelPricing = $store->hotelPricing($hotelId);
            $data['ratesRooms'] = $rooms;
            $data['ratesHotelPricing'] = $hotelPricing;

            $periods = array_map([self::class, 'periodRow'], $store->periods($hotelId));
            $rules = array_map([self::class, 'ruleRow'], $store->restrictions($hotelId));
            $closings = array_map([self::class, 'closingRow'], $store->closings($hotelId));

            if ($tab === 'calendar') {
                [$data['ratesDays'], $data['ratesCells']] = $this->calendar($hotelId, $lang, $month, $rooms, $closings);
            } elseif ($tab === 'seasons') {
                $data = array_merge($data, $this->seasons($year, $rooms, $periods, $rules, $closings));
            }

            $data['ratesConfig'] = [
                'baseUrl' => DOCBASE . PMS_ADMIN_FOLDER,
                'xhr' => RatesXhr::NAME,
                'hotel' => $hotelId,
                'today' => $today,
                'locale' => str_replace('_', '-', $format->locale()),
                'currency' => ['sign' => $format->currencySign(), 'after' => $format->currencyAfter()],
                'maxChildAge' => Stay::MAX_CHILD_AGE,
                'rooms' => array_values(array_map(static function (array $room) {
                    return ['id' => $room['id'], 'title' => $room['title'], 'stock' => $room['stock'], 'pricing' => $room['pricing']];
                }, $rooms)),
                'hotelPricing' => $hotelPricing,
                'rates' => array_column($periods, null, 'id'),
                'rules' => array_column($rules, null, 'id'),
                'closings' => array_column($closings, null, 'id'),
                'cells' => $data['ratesCells'],
                'weekdays' => $format->weekdays(),
                'texts' => $this->scriptTexts()
            ];
        }

        $this->viewData = array_merge($this->viewData, $data, ['csrf_token' => Csrf::generateToken()]);
        $this->render('list', 'module', $this->module->name);
    }

    /**
     * Days of the month and, per room and day, the price for the guests
     * included, the rooms left and the stay rules.
     *
     * @return array{0:string[],1:array<int,array<string,array>>}
     */
    private function calendar(int $hotelId, int $lang, string $month, array $rooms, array $closings): array
    {
        $first = $month . '-01';
        $last = gmdate('Y-m-t', gmmktime(0, 0, 0, (int) substr($month, 5, 2), 1, (int) substr($month, 0, 4)));
        $days = [];
        for ($date = $first; $date <= $last; $date = Stay::addDays($date, 1)) {
            $days[] = $date;
        }

        $repository = new PricingRepository($this->pms_db, $lang);
        $calculator = new PriceCalculator();
        $rates = $repository->rates($hotelId, $first, $last);
        $restrictions = $repository->restrictions($hotelId, $first, $last);

        $closed = [];
        foreach ($closings as $closing) {
            if ($closing['end'] < $first || $closing['start'] > $last || !$closing['checked']) {
                continue;
            }
            for ($date = max($first, $closing['start']); $date <= min($last, $closing['end']); $date = Stay::addDays($date, 1)) {
                $closed[$closing['room']][$date] = ($closed[$closing['room']][$date] ?? 0) + max(0, $closing['quantity']);
            }
        }

        $booked = $repository->bookedUnits(array_keys($rooms), $first, $last);
        $cells = [];
        foreach ($rooms as $roomId => $room) {
            foreach ($days as $date) {
                $rate = $calculator->rateFor($date, $roomId, $rates);
                $shut = min($room['stock'], $closed[$roomId][$date] ?? 0);
                $taken = min($room['stock'] - $shut, $booked[$roomId][$date] ?? 0);
                $cells[$roomId][$date] = [
                    'rate' => $rate !== null ? $rate->id : null,
                    'price' => $rate !== null ? $rate->nightPrice($date, max(1, $rate->baseOccupancy), []) : null,
                    'people' => $rate !== null ? $rate->baseOccupancy : null,
                    'closed' => $shut,
                    'booked' => $taken,
                    'left' => $room['stock'] - $shut - $taken,
                    'rules' => $calculator->rulesAt($date, $roomId, $restrictions)
                ];
            }
        }

        return [$days, $cells];
    }

    /**
     * Rate periods of the year grouped by dates, restrictions and closings of
     * the year, and the bars of the year strip of each room.
     */
    private function seasons(int $year, array $rooms, array $periods, array $rules, array $closings): array
    {
        $yearStart = sprintf('%04d-01-01', $year);
        $yearEnd = sprintf('%04d-12-31', $year);
        $yearDays = Stay::daysBetween($yearStart, $yearEnd) + 1;
        $inYear = static function (array $row) use ($yearStart, $yearEnd) {
            return $row['end'] >= $yearStart && $row['start'] <= $yearEnd;
        };

        $seasons = [];
        $gantt = [];
        foreach (array_filter($periods, $inYear) as $period) {
            if (!isset($rooms[$period['room']])) {
                continue;
            }
            $key = $period['start'] . '|' . $period['end'];
            $seasons[$key] = $seasons[$key] ?? ['start' => $period['start'], 'end' => $period['end'], 'nights' => Stay::daysBetween($period['start'], $period['end']) + 1, 'rates' => []];
            $seasons[$key]['rates'][] = $period;

            $start = max($yearStart, $period['start']);
            $end = min($yearEnd, $period['end']);
            $gantt[$period['room']][] = [
                'id' => $period['id'],
                'start' => $period['start'],
                'end' => $period['end'],
                'price' => $period['price'],
                'left' => round(Stay::daysBetween($yearStart, $start) / $yearDays * 100, 3),
                'width' => round((Stay::daysBetween($start, $end) + 1) / $yearDays * 100, 3),
                'length' => Stay::daysBetween($period['start'], $period['end'])
            ];
        }
        ksort($seasons);
        $roomOrder = array_flip(array_keys($rooms));
        foreach ($seasons as &$season) {
            usort($season['rates'], static function (array $a, array $b) use ($roomOrder) {
                return [$roomOrder[$a['room']] ?? 0, $a['id']] <=> [$roomOrder[$b['room']] ?? 0, $b['id']];
            });
        }
        unset($season);
        // Longer periods first: the shorter ones, which win, are drawn above.
        foreach ($gantt as &$bars) {
            usort($bars, static function (array $a, array $b) {
                return [$b['length'], $a['id']] <=> [$a['length'], $b['id']];
            });
        }
        unset($bars);

        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $first = sprintf('%04d-%02d-01', $year, $month);
            $months[] = ['date' => $first, 'left' => round(Stay::daysBetween($yearStart, $first) / $yearDays * 100, 3)];
        }
        $today = Stay::today();
        $todayLeft = substr($today, 0, 4) === (string) $year ? round(Stay::daysBetween($yearStart, $today) / $yearDays * 100, 3) : null;

        return [
            'ratesSeasons' => array_values($seasons),
            'ratesRules' => array_values(array_filter($rules, $inYear)),
            'ratesClosings' => array_values(array_filter($closings, static function (array $closing) use ($inYear, $rooms) {
                return $inYear($closing) && isset($rooms[$closing['room']]);
            })),
            'ratesGantt' => $gantt,
            'ratesMonths' => $months,
            'ratesTodayLeft' => $todayLeft
        ];
    }

    private static function periodRow(array $row): array
    {
        $weekdays = [];
        for ($day = 1; $day <= 7; $day++) {
            if ($row['price_' . $day] !== null && $row['price_' . $day] !== '') {
                $weekdays[$day] = (string) $row['price_' . $day];
            }
        }

        return [
            'id' => (int) $row['id'],
            'room' => (int) $row['id_room'],
            'start' => gmdate('Y-m-d', (int) $row['start_date']),
            'end' => gmdate('Y-m-d', (int) $row['end_date']),
            'price' => (string) $row['price'],
            'weekdays' => $weekdays,
            'occupancy' => [
                'people' => $row['people'] !== null ? (int) $row['people'] : null,
                'extra_adult' => $row['price_extra_adult'],
                'extra_child' => $row['price_extra_child'],
                'children' => self::brackets($row['child_prices'] ?? null)
            ],
            'checked' => (int) $row['checked'] === 1
        ];
    }

    private static function ruleRow(array $row): array
    {
        $days = static function ($csv): ?array {
            return $csv === null ? null : array_values(array_filter(array_map('intval', explode(',', (string) $csv))));
        };

        return [
            'id' => (int) $row['id'],
            'rooms' => array_values(array_filter(array_map('intval', explode(',', (string) $row['rooms'])))),
            'start' => gmdate('Y-m-d', (int) $row['start_date']),
            'end' => gmdate('Y-m-d', (int) $row['end_date']),
            'min_stay' => $row['min_stay'] !== null ? (int) $row['min_stay'] : null,
            'max_stay' => $row['max_stay'] !== null ? (int) $row['max_stay'] : null,
            'closed_arrival' => $days($row['closed_arrival']),
            'closed_departure' => $days($row['closed_departure']),
            'stop_sell' => $row['stop_sell'] !== null && $row['stop_sell'] !== '' ? (string) $row['stop_sell'] === '1' : null,
            'checked' => (int) $row['checked'] === 1
        ];
    }

    private static function closingRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'room' => (int) $row['id_room'],
            'start' => gmdate('Y-m-d', (int) $row['start_date']),
            'end' => gmdate('Y-m-d', (int) $row['end_date']),
            'quantity' => (int) $row['quantity'],
            'note' => (string) $row['note'],
            'checked' => (int) $row['checked'] === 1
        ];
    }

    /**
     * Age brackets as stored, or null when inherited.
     */
    public static function brackets($json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }
        $brackets = json_decode((string) $json, true);

        return is_array($brackets) ? array_values($brackets) : null;
    }

    /**
     * Texts used by the script, from the administration language.
     *
     * @return array<string,string>
     */
    private function scriptTexts(): array
    {
        $keys = [
            'MR_ADD_BRACKET', 'MR_ALL_ROOMS', 'MR_AS_ADULT', 'MR_CHILD_PRICES', 'MR_CONFIRM_DELETE',
            'MR_CONFIRM_DELETE_SEASON', 'MR_COPY_DONE', 'MR_COPY_PREVIEW', 'MR_DELETE', 'MR_DELETED', 'MR_EDIT',
            'MR_EDIT_RATE', 'MR_EDIT_RULE', 'MR_EDIT_SELECTION', 'MR_ERROR_NOTHING', 'MR_ERROR_ROOMS', 'MR_ERROR_SAVE',
            'MR_EXTRA_CHILD', 'MR_FROM_AGE', 'MR_INHERITED', 'MR_LAST_DEPARTURE', 'MR_NEW_PERIOD', 'MR_NIGHT',
            'MR_NIGHTS', 'MR_NO_CHILD_PRICES', 'MR_ON_SELECTION', 'MR_OPEN_SALE', 'MR_OWN_CHILD_PRICES_LABEL',
            'MR_REMOVE', 'MR_ROOMS_CLOSED', 'MR_RULE_ARRIVAL_ANY', 'MR_RULE_DEPARTURE_ANY', 'MR_RULE_MAX_STAY',
            'MR_RULE_MIN_STAY', 'MR_RULE_NO_ARRIVAL', 'MR_RULE_NO_DEPARTURE', 'MR_RULE_NO_MAX_STAY', 'MR_SAVED',
            'MR_SEVERAL_VALUES', 'MR_STOP_SELL', 'MR_TO_AGE', 'MR_YEARS'
        ];
        $texts = [];
        foreach ($keys as $key) {
            $texts[$key] = (string) ($this->adminContext->texts[$key] ?? $key);
        }

        return $texts;
    }
}
