<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Calendars\CalendarPlatform;
use DevCarl\Extensions\Multiresorts\Edition;

debug_backtrace() || die('Direct access not permitted');

/**
 * Calendars of the rooms of a hotel shared with the platforms.
 *
 * @var array<int,array<string,mixed>> $calendarList Calendars of the hotel, by id.
 * @var array<int,array<int,string>> $calendarUnits Room type => unit => name.
 */
$text = static function ($key, $fallback) use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$e = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$platformLabels = [
    CalendarPlatform::AIRBNB => 'Airbnb',
    CalendarPlatform::BOOKING => 'Booking.com',
    CalendarPlatform::VRBO => 'Vrbo / Abritel',
    CalendarPlatform::GOOGLE => 'Google Agenda',
    CalendarPlatform::OTHER => $text('MR_ICAL_PLATFORM_OTHER', 'Other platform')
];
$helps = [
    CalendarPlatform::AIRBNB => $text('MR_ICAL_HELP_AIRBNB', 'On Airbnb, in the calendar of the listing, open Availability then Connect calendars: import the address of your calendar above, then copy the export link of Airbnb (…/calendar/ical/….ics) and paste it here.'),
    CalendarPlatform::BOOKING => $text('MR_ICAL_HELP_BOOKING', 'In the Booking.com extranet, open Rates & Availability then Sync calendars: import the address of your calendar above, then export the Booking.com calendar with booked dates only and paste its link here. Booking.com syncs only room types of a single unit.'),
    CalendarPlatform::VRBO => $text('MR_ICAL_HELP_VRBO', 'In the calendar of the listing, find the import and export of calendars (iCal): import the address above, then paste the export link here.'),
    CalendarPlatform::GOOGLE => $text('MR_ICAL_HELP_GOOGLE', 'To see the bookings of the room in Google Calendar, add the address above from its URL. To block the room with a Google calendar, paste its secret address in iCal format here.'),
    CalendarPlatform::OTHER => $text('MR_ICAL_HELP_OTHER', 'Import the address above on the platform, then paste here the iCal (.ics) address it gives.')
];
$now = (int) $calendarNow;
$ago = static function ($time) use ($text, $now): string {
    $minutes = max(0, intdiv($now - (int) $time, 60));
    if ($minutes < 1) {
        return $text('MR_AGO_NOW', 'just now');
    }
    if ($minutes < 60) {
        return sprintf($text('MR_AGO_MINUTES', '%d min ago'), $minutes);
    }
    if ($minutes < 2880) {
        return sprintf($text('MR_AGO_HOURS', '%d h ago'), intdiv($minutes, 60));
    }
    return sprintf($text('MR_AGO_DAYS', '%d days ago'), intdiv($minutes, 1440));
};
// Import side: what the last reads of the platform feed tell.
$importState = static function (array $calendar) use ($text, $ago, $now, $calendarInterval): array {
    if ((string) $calendar['url'] === '') {
        return ['muted', $text('MR_ICAL_EXPORT_ONLY', 'Export only: no platform calendar is read.')];
    }
    if ((int) $calendar['checked'] !== 1) {
        return ['muted', $text('MR_ICAL_PAUSED', 'Paused: the platform calendar is not read.')];
    }
    if ($calendar['last_sync_at'] === null) {
        return ['muted', $text('MR_ICAL_WAITING', 'Waiting for its first read.')];
    }
    if ($calendar['last_status'] === 'error') {
        $reason = 'MR_ICAL_ERROR_' . strtoupper((string) $calendar['last_error']);
        return ['danger', sprintf($text('MR_ICAL_FAILED', 'Not read %s: %s'), $ago($calendar['last_sync_at']), $text($reason, $text('MR_ICAL_ERROR_INTERNAL', 'The calendar could not be read.')))];
    }
    $late = max(3 * (int) $calendarInterval, 360) * 60;
    if ($calendar['last_success_at'] !== null && $now - (int) $calendar['last_success_at'] > $late) {
        return ['warning', sprintf($text('MR_ICAL_LATE', 'Last read %s: is the scheduled task (cron) running?'), $ago($calendar['last_success_at']))];
    }
    return ['success', sprintf($text('MR_ICAL_READ_AGO', 'Read %s.'), $ago($calendar['last_success_at']))];
};
// Export side: whether the platform reads the feed of the room.
$exportState = static function (array $calendar) use ($text, $ago, $now): array {
    if ($calendar['exported_at'] !== null) {
        return ['success', sprintf($text('MR_ICAL_EXPORTED_AGO', 'The platform read your calendar %s.'), $ago($calendar['exported_at']))];
    }
    if ($now - (int) $calendar['add_date'] > 6 * 3600) {
        return ['warning', $text('MR_ICAL_NEVER_EXPORTED', 'The platform has never read your calendar: paste its address on the platform.')];
    }
    return ['muted', $text('MR_ICAL_NOT_EXPORTED', 'Not read by the platform yet.')];
};
$byUnit = [];
foreach ($calendarList as $calendar) {
    $byUnit[(int) $calendar['id_room']][(int) $calendar['unit']][] = $calendar;
}
$hotelField = '<input type="hidden" name="csrf_token" value="' . $e($csrf_token) . '"><input type="hidden" name="hotel" value="' . (int) $calendarHotelId . '">';

// The form of a calendar, to add one to a room or to change it.
$form = static function (int $roomId, int $unit, ?array $calendar) use ($e, $text, $platformLabels, $helps, $hotelField, $calendarUnits): string {
    $key = $calendar !== null ? 'c' . (int) $calendar['id'] : 'r' . $roomId . '-' . $unit;
    $platform = $calendar !== null ? (string) $calendar['platform'] : CalendarPlatform::AIRBNB;
    ob_start(); ?>
    <form method="post" action="module=hotel&amp;view=calendars" class="mr-calendar-form" data-mr-calendar-form>
        <?php echo $hotelField; ?>
        <input type="hidden" name="action" value="<?php echo $calendar !== null ? 'save' : 'add'; ?>">
        <?php if ($calendar !== null): ?>
            <input type="hidden" name="id" value="<?php echo (int) $calendar['id']; ?>">
        <?php else: ?>
            <input type="hidden" name="room" value="<?php echo $roomId; ?>">
        <?php endif; ?>
        <div class="row g-2">
            <div class="col-sm-6">
                <label class="form-label small" for="mr-platform-<?php echo $e($key); ?>"><?php echo $e($text('MR_ICAL_PLATFORM', 'Platform')); ?></label>
                <select class="form-select form-select-sm" id="mr-platform-<?php echo $e($key); ?>" name="platform" data-mr-platform>
                    <?php foreach ($platformLabels as $value => $label): ?>
                        <option value="<?php echo $e($value); ?>"<?php echo $value === $platform ? ' selected' : ''; ?>><?php echo $e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6">
                <?php if ($calendar !== null && count($calendarUnits[$roomId] ?? []) > 1): ?>
                    <label class="form-label small" for="mr-unit-<?php echo $e($key); ?>"><?php echo $e($text('MR_ROOM_NUMBER', 'Room')); ?></label>
                    <select class="form-select form-select-sm" id="mr-unit-<?php echo $e($key); ?>" name="unit">
                        <?php foreach ($calendarUnits[$roomId] as $number => $name): ?>
                            <option value="<?php echo (int) $number; ?>"<?php echo $number === $unit ? ' selected' : ''; ?>><?php echo $e($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="hidden" name="unit" value="<?php echo $unit; ?>">
                    <label class="form-label small" for="mr-title-<?php echo $e($key); ?>"><?php echo $e($text('MR_ICAL_TITLE', 'Name (optional)')); ?></label>
                    <input class="form-control form-control-sm" id="mr-title-<?php echo $e($key); ?>" name="title" maxlength="100" value="<?php echo $e($calendar['title'] ?? ''); ?>">
                <?php endif; ?>
            </div>
            <?php if ($calendar !== null && count($calendarUnits[$roomId] ?? []) > 1): ?>
                <div class="col-12">
                    <label class="form-label small" for="mr-title-<?php echo $e($key); ?>"><?php echo $e($text('MR_ICAL_TITLE', 'Name (optional)')); ?></label>
                    <input class="form-control form-control-sm" id="mr-title-<?php echo $e($key); ?>" name="title" maxlength="100" value="<?php echo $e($calendar['title'] ?? ''); ?>">
                </div>
            <?php endif; ?>
            <div class="col-12">
                <label class="form-label small" for="mr-url-<?php echo $e($key); ?>"><?php echo $e($text('MR_ICAL_IMPORT_URL', 'Address of the platform calendar (to import)')); ?></label>
                <input class="form-control form-control-sm" type="url" id="mr-url-<?php echo $e($key); ?>" name="url" maxlength="1000" inputmode="url" placeholder="https://…/….ics" value="<?php echo $e($calendar['url'] ?? ''); ?>" data-mr-url>
                <?php foreach ($helps as $value => $help): ?>
                    <div class="form-text" data-mr-help="<?php echo $e($value); ?>"<?php echo $value !== $platform ? ' hidden' : ''; ?>><?php echo $e($help); ?></div>
                <?php endforeach; ?>
            </div>
            <div class="col-12 d-flex flex-wrap gap-3">
                <div class="form-check" data-mr-blocks<?php echo $platform !== CalendarPlatform::AIRBNB ? ' hidden' : ''; ?>>
                    <input class="form-check-input" type="checkbox" name="import_blocks" value="1" id="mr-blocks-<?php echo $e($key); ?>"<?php echo !empty($calendar['import_blocks']) ? ' checked' : ''; ?>>
                    <label class="form-check-label small" for="mr-blocks-<?php echo $e($key); ?>"><?php echo $e($text('MR_ICAL_IMPORT_BLOCKS', 'Also block the nights Airbnb closes without a reservation')); ?></label>
                </div>
                <div class="form-check">
                    <input type="hidden" name="checked" value="0">
                    <input class="form-check-input" type="checkbox" name="checked" value="1" id="mr-checked-<?php echo $e($key); ?>"<?php echo $calendar === null || (int) $calendar['checked'] === 1 ? ' checked' : ''; ?>>
                    <label class="form-check-label small" for="mr-checked-<?php echo $e($key); ?>"><?php echo $e($text('MR_ICAL_ACTIVE', 'Active')); ?></label>
                </div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-sm btn-success"><i class="fa-light fa-save"></i> <?php echo $e($calendar !== null ? $text('SAVE', 'Save') : $text('MR_ICAL_CONNECT', 'Connect')); ?></button>
            </div>
        </div>
    </form>
    <?php
    return (string) ob_get_clean();
};
?>
<div class="container-fluid mr-calendars">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            ob_start();
            // Panda Resort has no list of the properties to go back to.
            if (!Edition::isResort()): ?>
                <a class="btn btn-secondary" href="module=hotel&amp;view=list"><i class="fa-light fa-arrow-left"></i> <?php echo $e($text('BACK_TO_LIST', 'Back to the list')); ?></a>
            <?php endif; ?>
            <a class="btn btn-outline-primary" href="module=booking&amp;view=planning&amp;hotel=<?php echo (int) $calendarHotelId; ?>"><i class="fa-light fa-calendar-days"></i> <?php echo $e($text('MR_PLANNING', 'Planning')); ?></a>
            <?php
            $contentHeaderActions = (string) ob_get_clean();
            $contentHeaderTitle = $text('MR_ICAL_TITLE_SCREEN', 'Platform calendars');
            $contentHeaderIcon = 'calendar';
            require SYSBASE . PMS_ADMIN_FOLDER . '/views/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <?php if ($calendarHotels === []): ?>
                <div class="alert alert-info"><?php echo $e($text('MR_NO_HOTEL', 'No hotel yet.')); ?></div>
            <?php else: ?>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <?php if (count($calendarHotels) > 1): ?>
                <label class="fw-semibold" for="mr-calendars-hotel"><?php echo $e($text('MR_HOTEL', 'Hotel')); ?></label>
                <select class="form-select w-auto mw-100" id="mr-calendars-hotel" data-mr-hotel-switch>
                    <?php foreach ($calendarHotels as $id => $title): ?>
                        <option value="<?php echo (int) $id; ?>"<?php echo $id === $calendarHotelId ? ' selected' : ''; ?>><?php echo $e($title); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php else: ?>
                <span class="fw-semibold"><?php echo $e((string) reset($calendarHotels)); ?></span>
                <?php endif; ?>
                <span class="ms-md-auto small text-muted">
                    <?php echo $e(sprintf($text('MR_ICAL_EVERY', 'Platform calendars are read every %d min.'), (int) $calendarInterval)); ?>
                    <?php if ($calendarSettingsUrl !== ''): ?>
                        <a href="<?php echo $e($calendarSettingsUrl); ?>"><i class="fa-light fa-sliders"></i> <?php echo $e($text('MR_SETTINGS', 'Settings')); ?></a>
                    <?php endif; ?>
                </span>
            </div>

            <details class="card admin-panel-card mb-4 mr-calendars-intro"<?php echo $calendarList === [] ? ' open' : ''; ?>>
                <summary class="card-body fw-semibold"><i class="fa-light fa-circle-info"></i> <?php echo $e($text('MR_ICAL_HOW', 'How calendar sync works')); ?></summary>
                <div class="card-body pt-0">
                    <p><?php echo $e($text('MR_ICAL_INTRO', 'Link each room to its listings on the platforms. Each listing has two addresses: the calendar of your room, to paste on the platform, and the calendar of the platform, to paste here. The stays of the platform close the room on your site, and your bookings close the dates on the platform.')); ?></p>
                    <p class="mb-0 text-muted small"><?php echo $e($text('MR_ICAL_LIMITS', 'The platforms read your calendar every 2 to 3 hours. In between, the same room can be booked on both sides: the planning then shows a conflict, to be solved with the guest or on the platform.')); ?></p>
                </div>
            </details>

            <?php if ($calendarRooms === []): ?>
                <div class="alert alert-info"><?php echo $e($text('MR_NO_ROOM', 'This hotel has no room yet.')); ?></div>
            <?php endif; ?>

            <?php foreach ($calendarRooms as $roomId => $room): ?>
                <section class="card admin-panel-card mb-4" id="room-<?php echo (int) $roomId; ?>">
                    <div class="card-body">
                        <h2 class="h5 mb-3"><?php echo $e($room['title']); ?> <span class="text-muted small fw-normal"><?php echo $e(sprintf($text('MR_ICAL_ROOMS_COUNT', '%d room(s)'), $room['stock'])); ?></span></h2>
                        <?php
                        $units = $calendarUnits[$roomId] ?? [];
                        foreach (array_keys($byUnit[$roomId] ?? []) as $number) {
                            if (!isset($units[$number])) {
                                $units[$number] = '#' . $number;
                            }
                        }
                        foreach ($units as $unit => $unitName):
                            $unitCalendars = $byUnit[$roomId][$unit] ?? [];
                            $missing = $unit > $room['stock']; ?>
                            <div class="mr-calendar-unit">
                                <div class="mr-calendar-unit-head">
                                    <h3 class="h6 mb-0 me-auto">
                                        <i class="fa-light fa-door-closed"></i> <?php echo $e($unitName); ?>
                                        <?php if ($missing): ?>
                                            <span class="badge bg-danger"><?php echo $e($text('MR_ICAL_UNIT_MISSING', 'No longer in the stock: closed on the platforms')); ?></span>
                                        <?php endif; ?>
                                    </h3>
                                    <?php if (!$missing): ?>
                                        <details class="mr-calendar-add"<?php echo $unitCalendars === [] && count($units) === 1 && $calendarList === [] ? ' open' : ''; ?>>
                                            <summary class="btn btn-sm btn-outline-primary"><i class="fa-light fa-plus"></i> <?php echo $e($text('MR_ICAL_ADD', 'Connect a platform')); ?></summary>
                                            <div class="mr-calendar-panel"><?php echo $form($roomId, $unit, null); ?></div>
                                        </details>
                                    <?php endif; ?>
                                </div>
                                <?php foreach ($unitCalendars as $calendar):
                                    $id = (int) $calendar['id'];
                                    $platform = (string) $calendar['platform'];
                                    [$importTone, $importText] = $importState($calendar);
                                    [$exportTone, $exportText] = $exportState($calendar);
                                    $logs = $calendarLogs[$id] ?? []; ?>
                                    <article class="mr-calendar" id="calendar-<?php echo $id; ?>">
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                            <span class="mr-platform mr-platform-<?php echo $e($platform); ?>"><?php echo $e($platformLabels[$platform] ?? $platform); ?></span>
                                            <?php if ((string) $calendar['title'] !== ''): ?>
                                                <span class="fw-semibold"><?php echo $e($calendar['title']); ?></span>
                                            <?php endif; ?>
                                            <?php if ((int) $calendar['upcoming'] > 0): ?>
                                                <span class="badge bg-light text-dark"><?php echo $e(sprintf($text('MR_ICAL_UPCOMING', '%d stays to come'), (int) $calendar['upcoming'])); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <ul class="list-unstyled small mb-2">
                                            <li class="mr-state mr-state-<?php echo $e($importTone); ?>"><i class="fa-light fa-fw fa-arrow-down-to-bracket"></i> <?php echo $e($importText); ?></li>
                                            <li class="mr-state mr-state-<?php echo $e($exportTone); ?>"><i class="fa-light fa-fw fa-arrow-up-from-bracket"></i> <?php echo $e($exportText); ?></li>
                                            <?php if ((int) $calendar['excluded'] > 0 && (int) $calendar['import_blocks'] !== 1): ?>
                                                <li class="text-muted"><i class="fa-light fa-fw fa-eye-slash"></i> <?php echo $e(sprintf((int) $calendar['excluded'] === 1
                                                    ? $text('MR_ICAL_EXCLUDED_ONE', '%d period closed by Airbnb without a reservation is not imported.')
                                                    : $text('MR_ICAL_EXCLUDED', '%d periods closed by Airbnb without a reservation are not imported.'), (int) $calendar['excluded'])); ?></li>
                                            <?php endif; ?>
                                        </ul>
                                        <label class="form-label small mb-1" for="mr-feed-<?php echo $id; ?>"><?php echo $e($text('MR_ICAL_EXPORT_URL', 'Address of your calendar, to paste on the platform')); ?></label>
                                        <div class="input-group input-group-sm mb-2">
                                            <input class="form-control font-monospace" id="mr-feed-<?php echo $id; ?>" value="<?php echo $e($calendarFeeds[$id] ?? ''); ?>" readonly data-mr-feed>
                                            <button type="button" class="btn btn-outline-primary" data-mr-copy="#mr-feed-<?php echo $id; ?>" data-mr-copied="<?php echo $e($text('MR_COPIED', 'Copied')); ?>"><i class="fa-light fa-copy"></i> <span class="d-none d-sm-inline"><?php echo $e($text('MR_COPY', 'Copy')); ?></span></button>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <?php if ((string) $calendar['url'] !== ''): ?>
                                                <form method="post" action="module=hotel&amp;view=calendars">
                                                    <?php echo $hotelField; ?><input type="hidden" name="action" value="sync"><input type="hidden" name="id" value="<?php echo $id; ?>">
                                                    <button type="submit" class="btn btn-sm btn-primary"><i class="fa-light fa-arrows-rotate"></i> <?php echo $e($text('MR_ICAL_SYNC_NOW', 'Read now')); ?></button>
                                                </form>
                                            <?php endif; ?>
                                            <details class="mr-calendar-more">
                                                <summary class="btn btn-sm btn-outline-secondary"><i class="fa-light fa-pen"></i> <?php echo $e($text('MR_EDIT', 'Edit')); ?></summary>
                                                <div class="mr-calendar-panel">
                                                    <?php echo $form($roomId, $unit, $calendar); ?>
                                                    <hr>
                                                    <div class="d-flex flex-wrap gap-2 align-items-start">
                                                        <form method="post" action="module=hotel&amp;view=calendars" data-mr-confirm="<?php echo $e($text('MR_ICAL_RENEW_CONFIRM', 'The current address will stop working: the platform must receive the new one. Continue?')); ?>">
                                                            <?php echo $hotelField; ?><input type="hidden" name="action" value="renew"><input type="hidden" name="id" value="<?php echo $id; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fa-light fa-key"></i> <?php echo $e($text('MR_ICAL_RENEW', 'New address')); ?></button>
                                                        </form>
                                                        <form method="post" action="module=hotel&amp;view=calendars" class="mr-calendar-delete" data-mr-confirm="<?php echo $e($text('MR_ICAL_DELETE_CONFIRM', 'Remove this calendar?')); ?>">
                                                            <?php echo $hotelField; ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo $id; ?>">
                                                            <?php if ((int) $calendar['upcoming'] > 0): ?>
                                                                <div class="form-check small">
                                                                    <input class="form-check-input" type="radio" name="stays" value="keep" id="mr-keep-<?php echo $id; ?>" checked>
                                                                    <label class="form-check-label" for="mr-keep-<?php echo $id; ?>"><?php echo $e($text('MR_ICAL_KEEP_STAYS', 'Keep its stays to come as bookings of the hotel')); ?></label>
                                                                </div>
                                                                <div class="form-check small mb-1">
                                                                    <input class="form-check-input" type="radio" name="stays" value="cancel" id="mr-cancel-<?php echo $id; ?>">
                                                                    <label class="form-check-label" for="mr-cancel-<?php echo $id; ?>"><?php echo $e($text('MR_ICAL_CANCEL_STAYS', 'Cancel its stays to come')); ?></label>
                                                                </div>
                                                            <?php endif; ?>
                                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-light fa-trash"></i> <?php echo $e($text('MR_ICAL_DELETE', 'Remove')); ?></button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </details>
                                            <?php if ($logs !== []): ?>
                                                <details class="mr-calendar-more">
                                                    <summary class="btn btn-sm btn-outline-secondary"><i class="fa-light fa-list"></i> <?php echo $e($text('MR_ICAL_LOG', 'History')); ?></summary>
                                                    <div class="mr-calendar-panel">
                                                        <table class="table table-sm small mb-0">
                                                            <?php foreach ($logs as $log): ?>
                                                                <tr>
                                                                    <td class="text-nowrap"><?php echo $e($ago($log['run_at'])); ?></td>
                                                                    <td>
                                                                        <?php if ($log['status'] === 'error'): ?>
                                                                            <span class="text-danger"><?php echo $e($log['message']); ?></span>
                                                                        <?php elseif ($log['status'] === 'held'): ?>
                                                                            <?php echo $e($text('MR_ICAL_HELD', 'The platform calendar is empty while stays are to come: nothing is cancelled yet, it will be read again.')); ?>
                                                                        <?php else: ?>
                                                                            <?php echo $e(sprintf($text('MR_ICAL_LOG_LINE', '%d imported, %d changed, %d cancelled'), $log['created'], $log['updated'], $log['cancelled'])); ?>
                                                                            <?php if ((int) $log['conflicts'] > 0): ?>
                                                                                · <span class="text-danger"><?php echo $e(sprintf($text('MR_ICAL_LOG_CONFLICTS', '%d conflicts'), $log['conflicts'])); ?></span>
                                                                            <?php endif; ?>
                                                                            <?php if ((string) $log['message'] !== ''): ?>
                                                                                · <?php echo $e($log['message']); ?>
                                                                            <?php endif; ?>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </table>
                                                    </div>
                                                </details>
                                            <?php endif; ?>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
            <?php endif; ?>
        </main>
    </div>
</div>
