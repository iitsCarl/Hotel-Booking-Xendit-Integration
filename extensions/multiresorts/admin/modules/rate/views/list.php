<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

$text = static function ($key, $fallback) use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$e = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$screenUrl = static function (array $params) use ($ratesHotelId, $ratesTab) {
    return 'module=rate&view=list&' . http_build_query($params + ['hotel' => $ratesHotelId, 'tab' => $ratesTab]);
};
$canEdit = $adminContext->can('rate', 'edit');
$format = $ratesFormat;
$weekdayShort = $format->weekdays('EEE');
$weekdayMini = $format->weekdays('EEEEEE');
$ratesMonths = $ratesMonths ?? [];
$ratesTodayLeft = $ratesTodayLeft ?? null;
$roomTitle = static function (int $roomId) use ($ratesRooms) {
    return $ratesRooms[$roomId]['title'] ?? ('#' . $roomId);
};
$nights = static function (int $count) use ($text) {
    return sprintf($count > 1 ? $text('MR_NIGHTS', '%d nights') : $text('MR_NIGHT', '%d night'), $count);
};
$dayList = static function (array $days) use ($weekdayShort) {
    return implode(', ', array_map(static function ($day) use ($weekdayShort) {
        return $weekdayShort[$day] ?? $day;
    }, $days));
};
$ruleChips = static function (array $rule) use ($text, $dayList) {
    $chips = [];
    if ($rule['min_stay'] !== null) {
        $chips[] = ['info', sprintf($text('MR_RULE_MIN_STAY', 'Min. %d nights'), $rule['min_stay'])];
    }
    if ($rule['max_stay'] !== null) {
        $chips[] = ['info', $rule['max_stay'] > 0 ? sprintf($text('MR_RULE_MAX_STAY', 'Max. %d nights'), $rule['max_stay']) : $text('MR_RULE_NO_MAX_STAY', 'No maximum stay')];
    }
    if ($rule['closed_arrival'] !== null) {
        $chips[] = $rule['closed_arrival'] === []
            ? ['success', $text('MR_RULE_ARRIVAL_ANY', 'Arrivals every day')]
            : ['warning', sprintf($text('MR_RULE_NO_ARRIVAL', 'No arrival: %s'), $dayList($rule['closed_arrival']))];
    }
    if ($rule['closed_departure'] !== null) {
        $chips[] = $rule['closed_departure'] === []
            ? ['success', $text('MR_RULE_DEPARTURE_ANY', 'Departures every day')]
            : ['warning', sprintf($text('MR_RULE_NO_DEPARTURE', 'No departure: %s'), $dayList($rule['closed_departure']))];
    }
    if ($rule['stop_sell'] !== null) {
        $chips[] = $rule['stop_sell'] ? ['danger', $text('MR_STOP_SELL', 'Closed to sale')] : ['success', $text('MR_OPEN_SALE', 'Open to sale')];
    }

    return $chips;
};
$occupancySummary = static function (array $occupancy) use ($text, $format) {
    $parts = [];
    if ($occupancy['people'] !== null) {
        $parts[] = sprintf($text('MR_PEOPLE_INCLUDED', '%d guests included'), $occupancy['people']);
    }
    if ($occupancy['extra_adult'] !== null) {
        $parts[] = sprintf($text('MR_PER_EXTRA_ADULT', '+%s per extra adult'), $format->amount($occupancy['extra_adult']));
    }
    if ($occupancy['extra_child'] !== null) {
        $parts[] = sprintf($text('MR_PER_EXTRA_CHILD', '+%s per extra child'), $format->amount($occupancy['extra_child']));
    }
    if ($occupancy['children'] !== null) {
        $parts[] = $text('MR_OWN_CHILD_PRICES', 'own child prices');
    }

    return implode(' · ', $parts);
};
$hotelPricing = $ratesHotelPricing ?? ['people' => null, 'extra_adult' => null, 'extra_child' => null, 'children' => null];
$contentHeaderActions = '';
if (count($ratesHotels) > 1) {
    $options = '';
    foreach ($ratesHotels as $hotelId => $hotelTitle) {
        $options .= '<option value="' . (int) $hotelId . '"' . ($hotelId === $ratesHotelId ? ' selected' : '') . '>' . $e($hotelTitle) . '</option>';
    }
    $contentHeaderActions = '<form method="get" action="" class="d-flex align-items-center gap-2" data-mr-autosubmit>'
        . '<input type="hidden" name="module" value="rate"><input type="hidden" name="view" value="list">'
        . '<input type="hidden" name="tab" value="' . $e($ratesTab) . '">'
        . '<label class="text-muted small text-nowrap" for="mr-hotel">' . $e($text('MR_HOTEL', 'Hotel')) . '</label>'
        . '<select id="mr-hotel" name="hotel" class="form-select">' . $options . '</select></form>';
}
?>
<div class="container-fluid">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5 mr-rates<?php echo $canEdit ? ' is-editable' : ''; ?>" data-mr-rates data-csrf="<?php echo $e($csrf_token); ?>">
            <?php
            $contentHeaderTitle = $ratesHotelId > 0
                ? $text('MR_RATES', 'Rates') . ' · ' . ($ratesHotels[$ratesHotelId] ?? '')
                : $text('MR_RATES', 'Rates');
            $contentHeaderIcon = defined('ICON') ? ICON : 'coins';
            $contentHeaderSubtitle = '';
            require SYSBASE . PMS_ADMIN_FOLDER . '/views/partials/content_header.php';
            ?>

            <?php if ($ratesHotelId === 0): ?>
                <div class="alert alert-info"><?php echo $e($text('MR_NO_HOTEL_RATES', 'No hotel is assigned to your account.')); ?></div>
            <?php else: ?>

            <ul class="nav nav-tabs mb-3">
                <?php foreach ([
                    'calendar' => ['calendar', $text('MR_TAB_CALENDAR', 'Calendar')],
                    'seasons' => ['layer-group', $text('MR_TAB_SEASONS', 'Seasons')],
                    'occupancy' => ['users', $text('MR_TAB_OCCUPANCY', 'Guests & children')]
                ] as $tabName => [$tabIcon, $tabLabel]): ?>
                    <li class="nav-item">
                        <a class="nav-link<?php echo $tabName === $ratesTab ? ' active' : ''; ?>"<?php echo $tabName === $ratesTab ? ' aria-current="page"' : ''; ?> href="<?php echo $e($screenUrl(['tab' => $tabName])); ?>">
                            <i class="fa-light fa-fw fa-<?php echo $tabIcon; ?>" aria-hidden="true"></i> <?php echo $e($tabLabel); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($ratesRooms === []): ?>
                <div class="alert alert-info"><?php echo $e($text('MR_NO_ROOMS', 'This hotel has no room yet.')); ?></div>
            <?php elseif ($ratesTab === 'calendar'):
                $monthTime = gmmktime(0, 0, 0, (int) substr($ratesMonth, 5, 2), 1, (int) substr($ratesMonth, 0, 4));
                $previousMonth = gmdate('Y-m', gmmktime(0, 0, 0, (int) substr($ratesMonth, 5, 2) - 1, 1, (int) substr($ratesMonth, 0, 4)));
                $nextMonth = gmdate('Y-m', gmmktime(0, 0, 0, (int) substr($ratesMonth, 5, 2) + 1, 1, (int) substr($ratesMonth, 0, 4)));
                ?>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <div class="btn-group" role="group">
                        <a class="btn btn-sm btn-outline-secondary" href="<?php echo $e($screenUrl(['month' => $previousMonth])); ?>" title="<?php echo $e($text('MR_PREVIOUS_MONTH', 'Previous month')); ?>"><i class="fa-light fa-fw fa-chevron-left"></i></a>
                        <a class="btn btn-sm btn-outline-secondary" href="<?php echo $e($screenUrl(['month' => substr($ratesToday, 0, 7)])); ?>"><?php echo $e($text('MR_TODAY', 'Today')); ?></a>
                        <a class="btn btn-sm btn-outline-secondary" href="<?php echo $e($screenUrl(['month' => $nextMonth])); ?>" title="<?php echo $e($text('MR_NEXT_MONTH', 'Next month')); ?>"><i class="fa-light fa-fw fa-chevron-right"></i></a>
                    </div>
                    <h2 class="h5 mb-0 mx-2"><?php echo $e($format->month($ratesMonth)); ?></h2>
                    <input type="month" class="form-control form-control-sm w-auto" value="<?php echo $e($ratesMonth); ?>" data-mr-month="<?php echo $e($screenUrl(['month' => '__MONTH__'])); ?>" aria-label="<?php echo $e($text('MR_MONTH', 'Month')); ?>">
                    <?php if ($canEdit): ?>
                        <button type="button" class="btn btn-sm btn-primary ms-auto" data-mr-new-period><i class="fa-light fa-fw fa-plus"></i> <?php echo $e($text('MR_NEW_PERIOD', 'New period')); ?></button>
                    <?php endif; ?>
                </div>
                <?php if ($canEdit): ?>
                    <p class="text-muted small mb-2"><i class="fa-light fa-fw fa-hand-point-up"></i> <?php echo $e($text('MR_CALENDAR_NOTICE', 'Select days (click and drag, over one or several rooms) to change prices, stay rules or close rooms. Click a room or a day to select the whole row or column.')); ?></p>
                <?php endif; ?>

                <div class="card mr-calendar-card">
                    <div class="mr-calendar-scroll admin-scroll">
                        <table class="mr-calendar" data-mr-calendar>
                            <thead>
                                <tr>
                                    <th scope="col" class="mr-room-col"><?php echo $e($text('MR_ROOM', 'Room')); ?></th>
                                    <?php foreach ($ratesDays as $col => $date):
                                        $weekday = (int) gmdate('N', gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)));
                                        $classes = ['mr-day'];
                                        if ($weekday >= 6) $classes[] = 'is-weekend';
                                        if ($date === $ratesToday) $classes[] = 'is-today';
                                        if ($date < $ratesToday) $classes[] = 'is-past';
                                        ?>
                                        <th scope="col" class="<?php echo implode(' ', $classes); ?>" data-col="<?php echo (int) $col; ?>" data-date="<?php echo $e($date); ?>" title="<?php echo $e($format->dayDate($date)); ?>">
                                            <span class="mr-dow"><?php echo $e($weekdayMini[$weekday]); ?></span>
                                            <span class="mr-dom"><?php echo (int) substr($date, 8, 2); ?></span>
                                        </th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $row = 0; foreach ($ratesRooms as $roomId => $room): ?>
                                    <tr data-room="<?php echo (int) $roomId; ?>">
                                        <th scope="row" class="mr-room-col" data-row="<?php echo $row; ?>">
                                            <span class="mr-room-title"><?php echo $e($room['title']); ?></span>
                                            <span class="mr-room-meta"><?php echo $e(sprintf($room['stock'] > 1 ? $text('MR_ROOMS_IN_STOCK', '%d rooms') : $text('MR_ROOM_IN_STOCK', '%d room'), $room['stock'])); ?><?php echo $room['published'] ? '' : ' · ' . $e($text('MR_UNPUBLISHED', 'unpublished')); ?></span>
                                        </th>
                                        <?php foreach ($ratesDays as $col => $date):
                                            $cell = $ratesCells[$roomId][$date];
                                            $rules = $cell['rules'];
                                            $weekday = (int) gmdate('N', gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)));
                                            $classes = ['mr-cell'];
                                            if ($weekday >= 6) $classes[] = 'is-weekend';
                                            if ($date < $ratesToday) $classes[] = 'is-past';
                                            if ($date === $ratesToday) $classes[] = 'is-today';
                                            if ($cell['price'] === null) $classes[] = 'no-rate';
                                            if ($rules['stop_sell']) $classes[] = 'is-stop';
                                            if ($cell['left'] <= 0) $classes[] = 'is-full';
                                            $tip = [$format->dayDate($date)];
                                            $tip[] = $cell['price'] !== null
                                                ? sprintf($text('MR_PRICE_FOR', '%1$s for %2$d guests'), $format->cents($cell['price']), $cell['people'])
                                                : $text('MR_NO_RATE', 'No rate: not for sale');
                                            $tip[] = sprintf($text('MR_ROOMS_LEFT', '%1$d of %2$d rooms open'), $cell['left'], $room['stock']);
                                            if ($cell['booked'] > 0) $tip[] = sprintf($text('MR_ROOMS_BOOKED', '%d booked'), $cell['booked']);
                                            if ($cell['closed'] > 0) $tip[] = sprintf($text('MR_ROOMS_CLOSED', '%d closed'), $cell['closed']);
                                            if ($rules['min_stay'] !== null) $tip[] = sprintf($text('MR_RULE_MIN_STAY', 'Min. %d nights'), $rules['min_stay']);
                                            if ($rules['max_stay'] !== null) $tip[] = sprintf($text('MR_RULE_MAX_STAY', 'Max. %d nights'), $rules['max_stay']);
                                            if ($rules['closed_arrival']) $tip[] = $text('MR_NO_ARRIVAL_DAY', 'No arrival this day');
                                            if ($rules['closed_departure']) $tip[] = $text('MR_NO_DEPARTURE_DAY', 'No departure this day');
                                            if ($rules['stop_sell']) $tip[] = $text('MR_STOP_SELL', 'Closed to sale');
                                            ?>
                                            <td class="<?php echo implode(' ', $classes); ?>" data-row="<?php echo $row; ?>" data-col="<?php echo (int) $col; ?>" title="<?php echo $e(implode("\n", $tip)); ?>">
                                                <span class="mr-price"><?php echo $cell['price'] !== null ? $e($format->number($cell['price'] / 100)) : '–'; ?></span>
                                                <span class="mr-left<?php echo $cell['closed'] + $cell['booked'] > 0 ? ' is-reduced' : ''; ?>"><?php echo (int) $cell['left']; ?>/<?php echo (int) $room['stock']; ?></span>
                                                <span class="mr-flags">
                                                    <?php if ($rules['min_stay'] !== null): ?><span class="mr-flag">≥<?php echo (int) $rules['min_stay']; ?></span><?php endif; ?>
                                                    <?php if ($rules['closed_arrival']): ?><i class="fa-light fa-right-to-bracket mr-flag-no" aria-hidden="true"></i><?php endif; ?>
                                                    <?php if ($rules['closed_departure']): ?><i class="fa-light fa-right-to-bracket fa-flip-horizontal mr-flag-no" aria-hidden="true"></i><?php endif; ?>
                                                </span>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php $row++; endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <ul class="mr-legend list-inline small text-muted mt-2">
                    <li class="list-inline-item"><strong>145</strong> <?php echo $e(sprintf($text('MR_LEGEND_PRICE', 'price per night (%s) for the guests included'), $format->currencySign())); ?></li>
                    <li class="list-inline-item"><strong>3/5</strong> <?php echo $e($text('MR_LEGEND_LEFT', 'rooms open')); ?></li>
                    <li class="list-inline-item"><span class="mr-flag">≥3</span> <?php echo $e($text('MR_LEGEND_MIN_STAY', 'minimum stay')); ?></li>
                    <li class="list-inline-item"><i class="fa-light fa-right-to-bracket mr-flag-no"></i> <?php echo $e($text('MR_LEGEND_NO_ARRIVAL', 'no arrival')); ?></li>
                    <li class="list-inline-item"><i class="fa-light fa-right-to-bracket fa-flip-horizontal mr-flag-no"></i> <?php echo $e($text('MR_LEGEND_NO_DEPARTURE', 'no departure')); ?></li>
                    <li class="list-inline-item"><span class="mr-swatch is-stop"></span> <?php echo $e($text('MR_STOP_SELL', 'Closed to sale')); ?></li>
                    <li class="list-inline-item"><span class="mr-swatch is-full"></span> <?php echo $e($text('MR_LEGEND_FULL', 'all rooms closed')); ?></li>
                </ul>

            <?php elseif ($ratesTab === 'seasons'):
                $countPast = static function (array $items) use ($ratesToday) {
                    return count(array_filter($items, static function (array $item) use ($ratesToday) {
                        return $item['end'] < $ratesToday;
                    }));
                };
                $pastSeasons = $countPast($ratesSeasons);
                $pastRules = $countPast($ratesRules);
                $pastClosings = $countPast($ratesClosings);
                $pastCount = $pastSeasons + $pastRules + $pastClosings;
                // A list whose items are all past is hidden with them.
                $pastOnly = static function (array $items, int $past) {
                    return $items !== [] && $past === count($items) ? ' mr-past-only' : '';
                };
                $pastOnlyNote = static function (array $items, int $past) use ($e, $text) {
                    return $items !== [] && $past === count($items)
                        ? '<p class="text-muted mb-4 mr-past-only-note">' . $e($text('MR_NOTHING_UPCOMING', 'Nothing upcoming. Show the past periods to see the history.')) . '</p>'
                        : '';
                };
                ?>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <div class="btn-group" role="group">
                        <a class="btn btn-sm btn-outline-secondary" href="<?php echo $e($screenUrl(['year' => $ratesYear - 1])); ?>" title="<?php echo $ratesYear - 1; ?>"><i class="fa-light fa-fw fa-chevron-left"></i></a>
                        <a class="btn btn-sm btn-outline-secondary" href="<?php echo $e($screenUrl(['year' => (int) substr($ratesToday, 0, 4)])); ?>"><?php echo $e($text('MR_THIS_YEAR', 'This year')); ?></a>
                        <a class="btn btn-sm btn-outline-secondary" href="<?php echo $e($screenUrl(['year' => $ratesYear + 1])); ?>" title="<?php echo $ratesYear + 1; ?>"><i class="fa-light fa-fw fa-chevron-right"></i></a>
                    </div>
                    <h2 class="h5 mb-0 mx-2"><?php echo (int) $ratesYear; ?></h2>
                    <?php if ($pastCount > 0): ?>
                        <div class="form-check form-switch mb-0 ms-2">
                            <input class="form-check-input" type="checkbox" id="mr-history" data-mr-history>
                            <label class="form-check-label small" for="mr-history"><?php echo $e(sprintf($text('MR_SHOW_HISTORY', 'Show past periods (%d)'), $pastCount)); ?></label>
                        </div>
                    <?php endif; ?>
                    <?php if ($canEdit): ?>
                        <div class="ms-auto d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-mr-copy-open data-year="<?php echo (int) $ratesYear; ?>"><i class="fa-light fa-fw fa-copy"></i> <?php echo $e($text('MR_COPY_SEASON', 'Copy a season')); ?></button>
                            <button type="button" class="btn btn-sm btn-primary" data-mr-new-period><i class="fa-light fa-fw fa-plus"></i> <?php echo $e($text('MR_NEW_PERIOD', 'New period')); ?></button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card mb-4">
                    <div class="card-body mr-year admin-scroll">
                        <div class="mr-year-row mr-year-head">
                            <div class="mr-year-room"></div>
                            <div class="mr-year-track">
                                <?php foreach ($ratesMonths as $month): ?>
                                    <span class="mr-year-month" style="left: <?php echo $month['left']; ?>%"><?php echo $e($format->monthShort($month['date'])); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php foreach ($ratesRooms as $roomId => $room): ?>
                            <div class="mr-year-row">
                                <div class="mr-year-room" title="<?php echo $e($room['title']); ?>"><?php echo $e($room['title']); ?></div>
                                <div class="mr-year-track">
                                    <?php foreach ($ratesMonths as $month): ?>
                                        <span class="mr-year-grid" style="left: <?php echo $month['left']; ?>%"></span>
                                    <?php endforeach; ?>
                                    <?php foreach ($ratesGantt[$roomId] ?? [] as $bar): ?>
                                        <button type="button" class="mr-bar<?php echo $bar['end'] < $ratesToday ? ' is-past' : ''; ?>" style="left: <?php echo $bar['left']; ?>%; width: <?php echo $bar['width']; ?>%"<?php echo $canEdit ? ' data-mr-edit-rate="' . (int) $bar['id'] . '"' : ' disabled'; ?> title="<?php echo $e($format->range($bar['start'], $bar['end']) . ' · ' . $format->amount($bar['price'])); ?>">
                                            <span><?php echo $e($format->number($bar['price'])); ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                    <?php if ($ratesTodayLeft !== null): ?>
                                        <span class="mr-year-today" style="left: <?php echo $ratesTodayLeft; ?>%" title="<?php echo $e($text('MR_TODAY', 'Today')); ?>"></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <h3 class="h6 text-uppercase text-muted mb-2"><?php echo $e($text('MR_RATE_PERIODS', 'Rate periods')); ?></h3>
                <?php if ($ratesSeasons === []): ?>
                    <p class="text-muted mb-4"><?php echo $e($text('MR_NO_PERIOD_YEAR', 'No rate this year. Create a period or copy a season.')); ?></p>
                <?php endif; ?>
                <?php echo $pastOnlyNote($ratesSeasons, $pastSeasons); ?>
                <div class="mb-4<?php echo $pastOnly($ratesSeasons, $pastSeasons); ?>">
                    <?php foreach ($ratesSeasons as $season):
                        $isPast = $season['end'] < $ratesToday;
                        $isCurrent = !$isPast && $season['start'] <= $ratesToday;
                        ?>
                        <section class="card mb-2 mr-season<?php echo $isPast ? ' is-past' : ''; ?>">
                            <div class="card-header d-flex flex-wrap align-items-center gap-2 bg-transparent">
                                <i class="fa-light fa-fw fa-calendar text-primary" aria-hidden="true"></i>
                                <strong><?php echo $e($format->range($season['start'], $season['end'])); ?></strong>
                                <span class="text-muted small"><?php echo $e($nights($season['nights'])); ?></span>
                                <?php if ($isCurrent): ?><span class="badge bg-success"><?php echo $e($text('MR_CURRENT', 'Current')); ?></span><?php endif; ?>
                                <?php if ($isPast): ?><span class="badge bg-secondary"><?php echo $e($text('MR_PAST', 'Past')); ?></span><?php endif; ?>
                                <?php if ($canEdit && count($season['rates']) > 1): ?>
                                    <button type="button" class="btn btn-sm btn-link text-danger ms-auto" data-mr-delete="rate" data-ids="<?php echo $e(implode(',', array_column($season['rates'], 'id'))); ?>" data-confirm="season"><i class="fa-light fa-fw fa-trash-can"></i> <?php echo $e($text('MR_DELETE_SEASON', 'Delete the period')); ?></button>
                                <?php endif; ?>
                            </div>
                            <ul class="list-group list-group-flush">
                                <?php foreach ($season['rates'] as $rate):
                                    $summary = $occupancySummary($rate['occupancy']);
                                    ?>
                                    <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                                        <span class="mr-season-room"><?php echo $e($roomTitle($rate['room'])); ?></span>
                                        <strong class="mr-season-price"><?php echo $e($format->amount($rate['price'])); ?></strong>
                                        <?php if ($rate['weekdays'] !== []): ?>
                                            <span class="small text-muted">
                                                <?php echo $e(implode(' · ', array_map(static function ($day, $price) use ($weekdayShort, $format) {
                                                    return $weekdayShort[$day] . ' ' . $format->amount($price);
                                                }, array_keys($rate['weekdays']), $rate['weekdays']))); ?>
                                            </span>
                                        <?php endif; ?>
                                        <span class="small <?php echo $summary !== '' ? 'text-body' : 'text-muted'; ?>"><?php echo $e($summary !== '' ? $summary : $text('MR_ROOM_SETTINGS', 'guests and children: room settings')); ?></span>
                                        <?php if (!$rate['checked']): ?><span class="badge bg-warning text-dark"><?php echo $e($text('MR_DISABLED', 'Disabled')); ?></span><?php endif; ?>
                                        <?php if ($canEdit): ?>
                                            <span class="ms-auto text-nowrap">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-mr-edit-rate="<?php echo (int) $rate['id']; ?>" title="<?php echo $e($text('MR_EDIT', 'Edit')); ?>"><i class="fa-light fa-fw fa-pen"></i></button>
                                                <button type="button" class="btn btn-sm btn-outline-danger" data-mr-delete="rate" data-ids="<?php echo (int) $rate['id']; ?>" title="<?php echo $e($text('MR_DELETE', 'Delete')); ?>"><i class="fa-light fa-fw fa-trash-can"></i></button>
                                            </span>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endforeach; ?>
                </div>

                <h3 class="h6 text-uppercase text-muted mb-2"><?php echo $e($text('MR_STAY_RULES', 'Stay rules')); ?></h3>
                <?php if ($ratesRules === []): ?>
                    <p class="text-muted mb-4"><?php echo $e($text('MR_NO_RULE_YEAR', 'No stay rule this year.')); ?></p>
                <?php else: ?>
                    <?php echo $pastOnlyNote($ratesRules, $pastRules); ?>
                    <div class="card mb-4<?php echo $pastOnly($ratesRules, $pastRules); ?>">
                        <ul class="list-group list-group-flush">
                            <?php foreach ($ratesRules as $rule): ?>
                                <li class="list-group-item d-flex flex-wrap align-items-center gap-2 mr-dated<?php echo $rule['end'] < $ratesToday ? ' is-past' : ''; ?>">
                                    <strong class="mr-dates"><?php echo $e($format->range($rule['start'], $rule['end'])); ?></strong>
                                    <span class="small text-muted"><?php echo $e($rule['rooms'] === [] ? $text('MR_ALL_ROOMS', 'All rooms') : implode(', ', array_map($roomTitle, $rule['rooms']))); ?></span>
                                    <?php foreach ($ruleChips($rule) as [$tone, $label]): ?>
                                        <span class="badge mr-chip mr-chip-<?php echo $tone; ?>"><?php echo $e($label); ?></span>
                                    <?php endforeach; ?>
                                    <?php if ($canEdit): ?>
                                        <span class="ms-auto text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-mr-edit-rule="<?php echo (int) $rule['id']; ?>" title="<?php echo $e($text('MR_EDIT', 'Edit')); ?>"><i class="fa-light fa-fw fa-pen"></i></button>
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-mr-delete="rule" data-ids="<?php echo (int) $rule['id']; ?>" title="<?php echo $e($text('MR_DELETE', 'Delete')); ?>"><i class="fa-light fa-fw fa-trash-can"></i></button>
                                        </span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <h3 class="h6 text-uppercase text-muted mb-2"><?php echo $e($text('MR_CLOSINGS', 'Closed rooms')); ?></h3>
                <?php if ($ratesClosings === []): ?>
                    <p class="text-muted"><?php echo $e($text('MR_NO_CLOSING_YEAR', 'No room closed this year.')); ?></p>
                <?php else: ?>
                    <?php echo $pastOnlyNote($ratesClosings, $pastClosings); ?>
                    <div class="card mb-4<?php echo $pastOnly($ratesClosings, $pastClosings); ?>">
                        <ul class="list-group list-group-flush">
                            <?php foreach ($ratesClosings as $closing): ?>
                                <li class="list-group-item d-flex flex-wrap align-items-center gap-2 mr-dated<?php echo $closing['end'] < $ratesToday ? ' is-past' : ''; ?>">
                                    <strong class="mr-dates"><?php echo $e($format->range($closing['start'], $closing['end'])); ?></strong>
                                    <span class="small text-muted"><?php echo $e($roomTitle($closing['room'])); ?></span>
                                    <span class="badge mr-chip mr-chip-danger"><?php echo $e(sprintf($text('MR_ROOMS_CLOSED', '%d closed'), $closing['quantity'])); ?></span>
                                    <?php if ($closing['note'] !== ''): ?><span class="small"><?php echo $e($closing['note']); ?></span><?php endif; ?>
                                    <?php if ($canEdit): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-mr-delete="closing" data-ids="<?php echo (int) $closing['id']; ?>" title="<?php echo $e($text('MR_REOPEN', 'Reopen')); ?>"><i class="fa-light fa-fw fa-trash-can"></i></button>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

            <?php else: /* occupancy */
                $fallbackPeople = $hotelPricing['people'] ?? 2;
                $fallbackAdult = $hotelPricing['extra_adult'] ?? '0';
                ?>
                <div class="alert alert-light border small mb-3">
                    <i class="fa-light fa-fw fa-folder-tree text-primary"></i>
                    <?php echo $e($text('MR_OCCUPANCY_NOTICE', 'Set the hotel defaults once. A room, or a rate period, only needs a value when it differs: an empty field takes the value of the level above (period, then room, then hotel).')); ?>
                </div>
                <div class="row g-3">
                    <?php
                    $profiles = [['room' => null, 'title' => $text('MR_HOTEL_DEFAULTS', 'Hotel defaults'), 'values' => $hotelPricing, 'icon' => 'hotel']];
                    foreach ($ratesRooms as $roomId => $room) {
                        $profiles[] = ['room' => $roomId, 'title' => $room['title'], 'values' => $room['pricing'], 'icon' => 'bed'];
                    }
                    foreach ($profiles as $profile):
                        $values = $profile['values'];
                        $isHotel = $profile['room'] === null;
                        $inherits = !$isHotel && $values['people'] === null && $values['extra_adult'] === null && $values['extra_child'] === null && $values['children'] === null;
                        $formId = 'mr-profile-' . ($isHotel ? 'hotel' : (int) $profile['room']);
                        ?>
                        <div class="col-xl-6">
                            <form class="card h-100 mr-profile<?php echo $isHotel ? ' border-primary' : ''; ?>" data-mr-profile data-room="<?php echo $isHotel ? '' : (int) $profile['room']; ?>" data-children="<?php echo $e(json_encode(\DevCarl\Extensions\Multiresorts\Admin\Rates\RatesScreen::brackets($values['children']))); ?>" novalidate>
                                <div class="card-header bg-transparent d-flex align-items-center gap-2">
                                    <i class="fa-light fa-fw fa-<?php echo $profile['icon']; ?> text-primary" aria-hidden="true"></i>
                                    <strong><?php echo $e($profile['title']); ?></strong>
                                    <?php if ($inherits): ?><span class="badge bg-light text-muted border ms-auto"><?php echo $e($text('MR_INHERITS_HOTEL', 'Same as the hotel')); ?></span><?php endif; ?>
                                </div>
                                <div class="card-body">
                                    <div class="row g-2">
                                        <div class="col-sm-4">
                                            <label class="form-label small" for="<?php echo $formId; ?>-people"><?php echo $e($text('MR_BASE_OCCUPANCY', 'Guests included')); ?></label>
                                            <input type="number" min="0" max="50" class="form-control" id="<?php echo $formId; ?>-people" name="people" value="<?php echo $values['people'] !== null ? (int) $values['people'] : ''; ?>" placeholder="<?php echo $isHotel ? '2' : (int) $fallbackPeople; ?>"<?php echo $canEdit ? '' : ' disabled'; ?>>
                                        </div>
                                        <div class="col-sm-4">
                                            <label class="form-label small" for="<?php echo $formId; ?>-adult"><?php echo $e($text('MR_EXTRA_ADULT', 'Extra adult / night')); ?></label>
                                            <div class="input-group">
                                                <input type="text" inputmode="decimal" class="form-control" id="<?php echo $formId; ?>-adult" name="extra_adult" value="<?php echo $e($format->input($values['extra_adult'])); ?>" placeholder="<?php echo $e($format->input($isHotel ? '0' : $fallbackAdult)); ?>"<?php echo $canEdit ? '' : ' disabled'; ?>>
                                                <span class="input-group-text"><?php echo $e($format->currencySign()); ?></span>
                                            </div>
                                        </div>
                                        <div class="col-sm-4">
                                            <label class="form-label small" for="<?php echo $formId; ?>-child"><?php echo $e($text('MR_EXTRA_CHILD', 'Extra child / night')); ?></label>
                                            <div class="input-group">
                                                <input type="text" inputmode="decimal" class="form-control" id="<?php echo $formId; ?>-child" name="extra_child" value="<?php echo $e($format->input($values['extra_child'])); ?>" placeholder="<?php echo $e(!$isHotel && $hotelPricing['extra_child'] !== null ? $format->input($hotelPricing['extra_child']) : $text('MR_AS_ADULT', 'as adult')); ?>"<?php echo $canEdit ? '' : ' disabled'; ?>>
                                                <span class="input-group-text"><?php echo $e($format->currencySign()); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-3" data-mr-children-editor data-inheritable="<?php echo $isHotel ? '0' : '1'; ?>"></div>
                                    <div class="alert alert-danger small py-2 mt-3 mb-0 d-none" data-mr-error role="alert"></div>
                                </div>
                                <?php if ($canEdit): ?>
                                    <div class="card-footer bg-transparent text-end">
                                        <button type="submit" class="btn btn-sm btn-primary"><i class="fa-light fa-fw fa-floppy-disk"></i> <?php echo $e($text('MR_SAVE', 'Save')); ?></button>
                                    </div>
                                <?php endif; ?>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="small text-muted mt-3"><?php echo $e($text('MR_CHILDREN_NOTICE', 'Guests included are filled by the adults first, then by the oldest children. Children beyond them pay the price of their age bracket, or the extra child price when no bracket matches.')); ?></p>
            <?php endif; ?>

            <?php endif; ?>
        </main>
    </div>
</div>

<?php if ($ratesHotelId > 0 && $ratesRooms !== [] && $canEdit): ?>
<div class="offcanvas offcanvas-end mr-panel" tabindex="-1" id="mr-panel" aria-labelledby="mr-panel-title" data-bs-scroll="true">
    <div class="offcanvas-header border-bottom">
        <h2 class="offcanvas-title h5" id="mr-panel-title"><?php echo $e($text('MR_EDIT_SELECTION', 'Change the selection')); ?></h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?php echo $e($text('MR_CLOSE', 'Close')); ?>"></button>
    </div>
    <form class="offcanvas-body" id="mr-panel-form" data-mr-panel-form novalidate>
        <div class="alert alert-danger small py-2 d-none" data-mr-error role="alert"></div>

        <fieldset class="mb-3" data-mr-rooms-field>
            <legend class="form-label small fw-semibold mb-1"><?php echo $e($text('MR_ROOMS', 'Rooms')); ?></legend>
            <div class="d-flex flex-wrap gap-1">
                <?php foreach ($ratesRooms as $roomId => $room): ?>
                    <input type="checkbox" class="btn-check" id="mr-panel-room-<?php echo (int) $roomId; ?>" name="rooms" value="<?php echo (int) $roomId; ?>" autocomplete="off">
                    <label class="btn btn-sm btn-outline-primary" for="mr-panel-room-<?php echo (int) $roomId; ?>"><?php echo $e($room['title']); ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div class="row g-2">
            <div class="col-6">
                <label class="form-label small fw-semibold" for="mr-panel-start"><?php echo $e($text('MR_FIRST_NIGHT', 'First night')); ?></label>
                <input type="date" class="form-control form-control-sm" id="mr-panel-start" name="start" required>
            </div>
            <div class="col-6">
                <label class="form-label small fw-semibold" for="mr-panel-end"><?php echo $e($text('MR_LAST_NIGHT', 'Last night')); ?></label>
                <input type="date" class="form-control form-control-sm" id="mr-panel-end" name="end" required>
            </div>
        </div>
        <p class="form-text mt-1 mb-3" data-mr-nights></p>

        <section class="mr-section" data-mr-section="price">
            <div class="form-check form-switch mr-section-toggle">
                <input class="form-check-input" type="checkbox" id="mr-toggle-price" data-mr-toggle>
                <label class="form-check-label fw-semibold" for="mr-toggle-price"><i class="fa-light fa-fw fa-coins"></i> <?php echo $e($text('MR_NIGHT_PRICE', 'Night price')); ?></label>
            </div>
            <div class="mr-section-body">
                <div class="input-group">
                    <input type="text" inputmode="decimal" class="form-control" name="price" aria-label="<?php echo $e($text('MR_NIGHT_PRICE', 'Night price')); ?>">
                    <span class="input-group-text"><?php echo $e($format->currencySign()); ?></span>
                </div>
                <div class="form-text" data-mr-price-hint><?php echo $e($text('MR_PRICE_HINT', 'For the guests included in the room.')); ?></div>
                <details class="mt-2" data-mr-weekdays-details>
                    <summary class="small"><?php echo $e($text('MR_WEEKDAY_PRICES', 'Different price on some weekdays')); ?></summary>
                    <div class="mr-weekdays mt-2">
                        <?php foreach ($weekdayShort as $day => $label): ?>
                            <label class="small"><span><?php echo $e($label); ?></span>
                                <input type="text" inputmode="decimal" class="form-control form-control-sm" name="weekday_<?php echo (int) $day; ?>">
                            </label>
                        <?php endforeach; ?>
                    </div>
                </details>
                <details class="mt-2" data-mr-occupancy-details>
                    <summary class="small"><?php echo $e($text('MR_PERIOD_OCCUPANCY', 'Guests and children for this period')); ?></summary>
                    <p class="form-text"><?php echo $e($text('MR_PERIOD_OCCUPANCY_HINT', 'Leave empty to use the room settings.')); ?></p>
                    <div class="row g-2">
                        <div class="col-4">
                            <label class="form-label small" for="mr-panel-people"><?php echo $e($text('MR_BASE_OCCUPANCY', 'Guests included')); ?></label>
                            <input type="number" min="0" max="50" class="form-control form-control-sm" id="mr-panel-people" name="people">
                        </div>
                        <div class="col-4">
                            <label class="form-label small" for="mr-panel-adult"><?php echo $e($text('MR_EXTRA_ADULT', 'Extra adult / night')); ?></label>
                            <input type="text" inputmode="decimal" class="form-control form-control-sm" id="mr-panel-adult" name="extra_adult">
                        </div>
                        <div class="col-4">
                            <label class="form-label small" for="mr-panel-child"><?php echo $e($text('MR_EXTRA_CHILD', 'Extra child / night')); ?></label>
                            <input type="text" inputmode="decimal" class="form-control form-control-sm" id="mr-panel-child" name="extra_child">
                        </div>
                    </div>
                    <div class="mt-2" data-mr-children-editor data-inheritable="1"></div>
                </details>
            </div>
        </section>

        <section class="mr-section" data-mr-section="rules">
            <div class="form-check form-switch mr-section-toggle">
                <input class="form-check-input" type="checkbox" id="mr-toggle-rules" data-mr-toggle>
                <label class="form-check-label fw-semibold" for="mr-toggle-rules"><i class="fa-light fa-fw fa-sliders"></i> <?php echo $e($text('MR_STAY_RULES', 'Stay rules')); ?></label>
            </div>
            <div class="mr-section-body">
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small" for="mr-panel-min"><?php echo $e($text('MR_MIN_STAY', 'Minimum stay (nights)')); ?></label>
                        <input type="number" min="0" max="365" class="form-control form-control-sm" id="mr-panel-min" name="min_stay">
                    </div>
                    <div class="col-6">
                        <label class="form-label small" for="mr-panel-max"><?php echo $e($text('MR_MAX_STAY', 'Maximum stay (nights)')); ?></label>
                        <input type="number" min="0" max="365" class="form-control form-control-sm" id="mr-panel-max" name="max_stay">
                    </div>
                </div>
                <?php foreach (['closed_arrival' => [$text('MR_ARRIVALS', 'Arrivals'), $text('MR_ARRIVAL_ANY', 'Every day'), $text('MR_ARRIVAL_SOME', 'Not on some days')], 'closed_departure' => [$text('MR_DEPARTURES', 'Departures'), $text('MR_DEPARTURE_ANY', 'Every day'), $text('MR_DEPARTURE_SOME', 'Not on some days')]] as $rule => [$label, $any, $some]): ?>
                    <div class="mt-2" data-mr-days="<?php echo $rule; ?>">
                        <label class="form-label small mb-1" for="mr-panel-<?php echo $rule; ?>"><?php echo $e($label); ?></label>
                        <select class="form-select form-select-sm" id="mr-panel-<?php echo $rule; ?>" data-mr-days-mode>
                            <option value="inherit"><?php echo $e($text('MR_RULE_INHERIT', 'Unchanged (general rule)')); ?></option>
                            <option value="any"><?php echo $e($any); ?></option>
                            <option value="some"><?php echo $e($some); ?></option>
                        </select>
                        <div class="d-flex flex-wrap gap-1 mt-1 d-none" data-mr-days-list>
                            <?php foreach ($weekdayShort as $day => $dayLabel): ?>
                                <input type="checkbox" class="btn-check" id="mr-panel-<?php echo $rule . '-' . (int) $day; ?>" value="<?php echo (int) $day; ?>" autocomplete="off">
                                <label class="btn btn-sm btn-outline-danger" for="mr-panel-<?php echo $rule . '-' . (int) $day; ?>"><?php echo $e($dayLabel); ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="mt-2">
                    <label class="form-label small mb-1" for="mr-panel-stop"><?php echo $e($text('MR_SALE', 'Sale')); ?></label>
                    <select class="form-select form-select-sm" id="mr-panel-stop" name="stop_sell">
                        <option value=""><?php echo $e($text('MR_RULE_INHERIT', 'Unchanged (general rule)')); ?></option>
                        <option value="0"><?php echo $e($text('MR_OPEN_SALE', 'Open to sale')); ?></option>
                        <option value="1"><?php echo $e($text('MR_STOP_SELL', 'Closed to sale')); ?></option>
                    </select>
                </div>
                <p class="form-text mb-0"><?php echo $e($text('MR_RULES_HINT', 'An empty field keeps the rule of a longer period or of the whole hotel. Set 1 night to lift a minimum stay.')); ?></p>
            </div>
        </section>

        <section class="mr-section" data-mr-section="closing">
            <div class="form-check form-switch mr-section-toggle">
                <input class="form-check-input" type="checkbox" id="mr-toggle-closing" data-mr-toggle>
                <label class="form-check-label fw-semibold" for="mr-toggle-closing"><i class="fa-light fa-fw fa-door-closed"></i> <?php echo $e($text('MR_CLOSE_ROOMS', 'Close rooms')); ?></label>
            </div>
            <div class="mr-section-body">
                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label small" for="mr-panel-quantity"><?php echo $e($text('MR_QUANTITY', 'Rooms')); ?></label>
                        <input type="number" min="1" max="999" class="form-control form-control-sm" id="mr-panel-quantity" name="quantity" value="1">
                    </div>
                    <div class="col-8">
                        <label class="form-label small" for="mr-panel-note"><?php echo $e($text('MR_NOTE', 'Note')); ?></label>
                        <input type="text" maxlength="250" class="form-control form-control-sm" id="mr-panel-note" name="note">
                    </div>
                </div>
                <p class="form-text mb-0"><?php echo $e($text('MR_CLOSING_HINT', 'Per room type. Closings add up; delete one to reopen.')); ?></p>
            </div>
        </section>

        <div class="mr-existing mt-3" data-mr-existing></div>
    </form>
    <div class="border-top p-3 d-flex gap-2">
        <button type="submit" form="mr-panel-form" class="btn btn-primary" data-mr-save><i class="fa-light fa-fw fa-floppy-disk"></i> <?php echo $e($text('MR_SAVE', 'Save')); ?></button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas"><?php echo $e($text('MR_CANCEL', 'Cancel')); ?></button>
    </div>
</div>

<div class="modal fade" id="mr-copy" tabindex="-1" aria-labelledby="mr-copy-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form class="modal-content" data-mr-copy-form novalidate>
            <div class="modal-header">
                <h2 class="modal-title h5" id="mr-copy-title"><i class="fa-light fa-fw fa-copy"></i> <?php echo $e($text('MR_COPY_SEASON', 'Copy a season')); ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo $e($text('MR_CLOSE', 'Close')); ?>"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger small py-2 d-none" data-mr-error role="alert"></div>
                <p class="small text-muted"><?php echo $e($text('MR_COPY_NOTICE', 'Copies the rate periods of the source dates, shifted to the new dates, with an optional price change.')); ?></p>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold" for="mr-copy-from"><?php echo $e($text('MR_COPY_FROM', 'Copy from')); ?></label>
                        <input type="date" class="form-control form-control-sm" id="mr-copy-from" name="source_start" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold" for="mr-copy-to"><?php echo $e($text('MR_COPY_TO', 'to')); ?></label>
                        <input type="date" class="form-control form-control-sm" id="mr-copy-to" name="source_end" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold" for="mr-copy-target"><?php echo $e($text('MR_COPY_TARGET', 'New first night')); ?></label>
                        <input type="date" class="form-control form-control-sm" id="mr-copy-target" name="target_start" required>
                    </div>
                    <div class="col-6 d-flex align-items-end">
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" id="mr-copy-align" name="align" checked>
                            <label class="form-check-label small" for="mr-copy-align"><?php echo $e($text('MR_COPY_ALIGN', 'Keep the same weekdays')); ?></label>
                        </div>
                    </div>
                </div>
                <p class="form-text" data-mr-copy-preview></p>
                <fieldset class="mb-3">
                    <legend class="form-label small fw-semibold mb-1"><?php echo $e($text('MR_ROOMS', 'Rooms')); ?></legend>
                    <div class="d-flex flex-wrap gap-1">
                        <?php foreach ($ratesRooms as $roomId => $room): ?>
                            <input type="checkbox" class="btn-check" id="mr-copy-room-<?php echo (int) $roomId; ?>" name="rooms" value="<?php echo (int) $roomId; ?>" autocomplete="off" checked>
                            <label class="btn btn-sm btn-outline-primary" for="mr-copy-room-<?php echo (int) $roomId; ?>"><?php echo $e($room['title']); ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold" for="mr-copy-percent"><?php echo $e($text('MR_COPY_PERCENT', 'Price change')); ?></label>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.1" min="-90" max="500" class="form-control" id="mr-copy-percent" name="percent" value="0">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold" for="mr-copy-rounding"><?php echo $e($text('MR_COPY_ROUNDING', 'Rounding')); ?></label>
                        <select class="form-select form-select-sm" id="mr-copy-rounding" name="rounding">
                            <option value="none"><?php echo $e($text('MR_ROUND_CENT', 'To the cent')); ?></option>
                            <option value="unit"><?php echo $e($text('MR_ROUND_UNIT', 'To the unit')); ?></option>
                        </select>
                    </div>
                </div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="mr-copy-rules" name="rules" checked>
                    <label class="form-check-label small" for="mr-copy-rules"><?php echo $e($text('MR_COPY_RULES', 'Also copy the stay rules')); ?></label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="mr-copy-replace" name="replace">
                    <label class="form-check-label small" for="mr-copy-replace"><?php echo $e($text('MR_COPY_REPLACE', 'Replace the rates already set within the new dates')); ?></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo $e($text('MR_CANCEL', 'Cancel')); ?></button>
                <button type="submit" class="btn btn-primary"><i class="fa-light fa-fw fa-copy"></i> <?php echo $e($text('MR_COPY', 'Copy')); ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($ratesConfig !== []): ?>
<script type="application/json" id="mr-rates-config"><?php echo json_encode($ratesConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
<?php endif; ?>
