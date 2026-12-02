<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Admin\Bookings\BookingEditScreen;
use DevCarl\Extensions\Multiresorts\Booking\BookingEditor;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;

debug_backtrace() || die('Direct access not permitted');

$text = static function ($key, $fallback) use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$e = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$format = $editFormat;
$draft = $editDraft;
$priced = $editEvaluation['priced'];
$isNew = $editBooking === null;
$errorTexts = [
    'MR_ERROR_DATE' => 'Choose a date.',
    'MR_ERROR_NIGHTS' => 'The departure must follow the arrival (90 nights at most).',
    'MR_ERROR_GUEST_NAME' => 'Give the name of the guest or of the company.',
    'MR_ERROR_EMAIL' => 'This e-mail address is not valid.',
    'MR_ERROR_AMOUNT' => 'Type an amount, for example 120 or 99.50.',
    'MR_ERROR_ROOM_TYPE' => 'Choose a room of the hotel.',
    'MR_ERROR_RATE_PLAN' => 'This offer does not exist any more.',
    'MR_ERROR_ADULTS' => 'At least one adult.',
    'MR_ERROR_AGES' => 'Ages from 0 to 17, separated by commas.',
    'MR_ERROR_NO_ROOM' => 'Add at least one room.',
    'MR_ERROR_NO_RATE' => 'No rate for these dates: type the amount.',
    'MR_ERROR_ROOM_TAKEN' => 'This room is already booked over these dates.',
    'MR_ERROR_CONFIRM_OVERBOOKING' => 'Confirm that you book more rooms than open.',
    'MR_ERROR_ACTIVITY_GONE' => 'This session is no longer offered.',
    'MR_ERROR_ACTIVITY_CHOICE' => 'Choose a session and at least one participant.',
    'MR_ERROR_ACTIVITY_DATES' => 'This session is outside the stay.'
];
$error = static function (string $field) use ($editErrors, $text, $errorTexts): string {
    $key = $editErrors[$field] ?? '';
    return $key === '' ? '' : $text($key, $errorTexts[$key] ?? $key);
};
$invalid = static function (string $field) use ($error): string {
    return $error($field) !== '' ? ' is-invalid' : '';
};
$feedback = static function (string $field) use ($error, $e): string {
    $message = $error($field);
    return $message === '' ? '' : '<div class="invalid-feedback d-block">' . $e($message) . '</div>';
};
$input = static function (?int $cents) use ($format): string {
    return $cents === null ? '' : $format->input($cents / 100);
};
$hotel = $editHotel;
$roomsConfig = [];
foreach ($hotel['rooms'] as $roomId => $room) {
    $plans = [];
    foreach ($hotel['plans'] as $plan) {
        if ($plan->appliesTo($roomId)) {
            $plans[] = $plan->id;
        }
    }
    $roomsConfig[$roomId] = ['title' => $room['title'], 'units' => $room['units'], 'plans' => $plans];
}
$plansConfig = [0 => $editStandardTitle];
foreach ($hotel['plans'] as $plan) {
    $plansConfig[$plan->id] = $plan->title;
}
$storedLines = [];
foreach ($editBooking['rooms'] ?? [] as $stored) {
    $storedLines[(int) $stored['id']] = $stored;
}
$sources = [];
foreach (BookingEditor::SOURCES as $source) {
    $sources[$source] = $text('MR_SOURCE_' . strtoupper($source), ucfirst(str_replace('_', ' ', $source)));
}
$statusLabels = [
    BookingStatus::CONFIRMED => $text('MR_STATUS_CONFIRMED', 'Confirmed'),
    BookingStatus::PENDING => $text('MR_STATUS_PENDING', 'To confirm'),
    BookingStatus::AWAITING_PAYMENT => $text('MR_STATUS_AWAITING_PAYMENT', 'Awaiting payment')
];
$currency = $format->currencySign();

$roomLine = static function ($index, array $line, ?array $price) use ($e, $text, $hotel, $plansConfig, $storedLines, $input, $invalid, $feedback, $format, $currency): string {
    $name = static function (string $field) use ($index) {
        return 'rooms[' . $index . '][' . $field . ']';
    };
    $room = $hotel['rooms'][$line['id_room']] ?? null;
    $typeOptions = '';
    foreach ($hotel['rooms'] as $roomId => $candidate) {
        $typeOptions .= '<option value="' . (int) $roomId . '"' . ($roomId === $line['id_room'] ? ' selected' : '') . '>' . $e($candidate['title']) . '</option>';
    }
    $unitOptions = '<option value="' . BookingEditor::UNIT_AUTO . '"' . ($line['unit'] === BookingEditor::UNIT_AUTO ? ' selected' : '') . '>' . $e($text('MR_UNIT_AUTO', 'First one free')) . '</option>';
    foreach ($room['units'] ?? [] as $unit => $unitName) {
        $unitOptions .= '<option value="' . (int) $unit . '"' . ($line['unit'] === $unit ? ' selected' : '') . '>' . $e($unitName) . '</option>';
    }
    $unitOptions .= '<option value="' . BookingEditor::UNIT_NONE . '"' . ($line['unit'] === BookingEditor::UNIT_NONE ? ' selected' : '') . '>' . $e($text('MR_TO_PLACE', 'To place')) . '</option>';
    $planOptions = '';
    $planIds = array_merge([0], array_values(array_filter(array_keys($plansConfig), static function ($id) use ($hotel, $line) {
        return $id > 0 && $hotel['plans'][$id]->appliesTo($line['id_room']);
    })));
    if (!in_array($line['id_rate_plan'], $planIds, true)) {
        $planIds[] = $line['id_rate_plan'];
    }
    foreach ($planIds as $planId) {
        $title = $plansConfig[$planId] ?? (string) ($storedLines[$line['line']]['rate_plan_title'] ?? ('#' . $planId));
        $planOptions .= '<option value="' . (int) $planId . '"' . ($planId === $line['id_rate_plan'] ? ' selected' : '') . '>' . $e($title) . '</option>';
    }
    $ages = is_array($line['ages']) ? implode(', ', $line['ages']) : (string) $line['ages'];
    $rate = $price['rate'] ?? null;

    return '<div class="mr-edit-line mr-edit-line--room" data-mr-line="rooms">'
        . '<input type="hidden" name="' . $name('line') . '" value="' . (int) $line['line'] . '">'
        . '<div class="mr-edit-field mr-edit-field--type"><label class="form-label">' . $e($text('MR_ROOM', 'Room')) . '</label>'
        . '<select class="form-select form-select-sm' . $invalid('rooms.' . $index . '.id_room') . '" name="' . $name('id_room') . '" data-mr-room-type>' . $typeOptions . '</select>' . $feedback('rooms.' . $index . '.id_room') . '</div>'
        . '<div class="mr-edit-field"><label class="form-label">' . $e($text('MR_ROOM_NUMBER', 'Room number')) . '</label>'
        . '<select class="form-select form-select-sm' . $invalid('rooms.' . $index . '.unit') . '" name="' . $name('unit') . '" data-mr-room-unit>' . $unitOptions . '</select>' . $feedback('rooms.' . $index . '.unit') . '</div>'
        . '<div class="mr-edit-field"><label class="form-label">' . $e($text('MR_OFFER', 'Offer')) . '</label>'
        . '<select class="form-select form-select-sm' . $invalid('rooms.' . $index . '.id_rate_plan') . '" name="' . $name('id_rate_plan') . '" data-mr-room-plan>' . $planOptions . '</select>' . $feedback('rooms.' . $index . '.id_rate_plan') . '</div>'
        . '<div class="mr-edit-field mr-edit-field--small"><label class="form-label">' . $e($text('MR_ADULTS', 'Adults')) . '</label>'
        . '<input type="number" min="1" max="99" class="form-control form-control-sm' . $invalid('rooms.' . $index . '.adults') . '" name="' . $name('adults') . '" value="' . (int) $line['adults'] . '">' . $feedback('rooms.' . $index . '.adults') . '</div>'
        . '<div class="mr-edit-field"><label class="form-label">' . $e($text('MR_CHILDREN_AGES', 'Children’s ages')) . '</label>'
        . '<input type="text" class="form-control form-control-sm' . $invalid('rooms.' . $index . '.ages') . '" name="' . $name('ages') . '" value="' . $e($ages) . '" placeholder="' . $e($text('MR_AGES_PLACEHOLDER', 'e.g. 4, 9')) . '" inputmode="numeric">' . $feedback('rooms.' . $index . '.ages') . '</div>'
        . '<div class="mr-edit-field mr-edit-field--amount"><label class="form-label">' . $e($text('MR_AMOUNT_STAY', 'Price of the stay')) . '</label>'
        . '<div class="input-group input-group-sm"><input type="text" inputmode="decimal" class="form-control' . $invalid('rooms.' . $index . '.amount') . '" name="' . $name('amount') . '" value="' . $e($input($line['amount'])) . '" placeholder="' . $e($input($rate)) . '" data-mr-amount>'
        . '<span class="input-group-text">' . $e($currency) . '</span></div>' . $feedback('rooms.' . $index . '.amount')
        . '<div class="mr-edit-hint" data-mr-hint>' . BookingEditScreen::hint($price, $line['amount'], $format, $text) . '</div></div>'
        . '<button type="button" class="btn btn-sm btn-link text-danger mr-edit-remove" data-mr-remove title="' . $e($text('MR_REMOVE', 'Remove')) . '"><i class="fa-light fa-trash-can" aria-hidden="true"></i><span class="visually-hidden">' . $e($text('MR_REMOVE', 'Remove')) . '</span></button>'
        . '</div>';
};

$serviceLine = static function ($index, array $line, ?array $price) use ($e, $text, $hotel, $input, $invalid, $feedback, $currency): string {
    $name = static function (string $field) use ($index) {
        return 'services[' . $index . '][' . $field . ']';
    };
    $options = '';
    $known = false;
    foreach ($hotel['services'] as $serviceId => $service) {
        $known = $known || $serviceId === $line['id_service'];
        $options .= '<option value="' . (int) $serviceId . '"' . ($serviceId === $line['id_service'] ? ' selected' : '') . '>' . $e($service->title) . '</option>';
    }
    if (!$known && $line['id_service'] > 0) {
        $options .= '<option value="' . (int) $line['id_service'] . '" selected>' . $e($line['title']) . '</option>';
    }
    $free = $line['id_service'] === 0;
    $options .= '<option value="0"' . ($free ? ' selected' : '') . '>' . $e($text('MR_OTHER_SERVICE', 'Other…')) . '</option>';
    $computed = $price['computed'] ?? null;

    return '<div class="mr-edit-line mr-edit-line--service" data-mr-line="services">'
        . '<div class="mr-edit-field mr-edit-field--type"><label class="form-label">' . $e($text('MR_SERVICE', 'Service')) . '</label>'
        . '<select class="form-select form-select-sm" name="' . $name('id_service') . '" data-mr-service>' . $options . '</select>'
        . '<input type="text" class="form-control form-control-sm mt-1" name="' . $name('title') . '" value="' . $e($free ? $line['title'] : '') . '" placeholder="' . $e($text('MR_SERVICE_LABEL', 'Label')) . '" maxlength="250" data-mr-service-title' . ($free ? '' : ' hidden') . '></div>'
        . '<div class="mr-edit-field mr-edit-field--small"><label class="form-label">' . $e($text('MR_SERVICE_QUANTITY', 'Quantity')) . '</label>'
        . '<input type="number" min="1" max="99" class="form-control form-control-sm" name="' . $name('quantity') . '" value="' . (int) $line['quantity'] . '"></div>'
        . '<div class="mr-edit-field mr-edit-field--amount"><label class="form-label">' . $e($text('MR_AMOUNT', 'Amount')) . '</label>'
        . '<div class="input-group input-group-sm"><input type="text" inputmode="decimal" class="form-control' . $invalid('services.' . $index . '.amount') . '" name="' . $name('amount') . '" value="' . $e($input($line['amount'])) . '" placeholder="' . $e($input($computed)) . '" data-mr-amount>'
        . '<span class="input-group-text">' . $e($currency) . '</span></div>' . $feedback('services.' . $index . '.amount') . '</div>'
        . '<button type="button" class="btn btn-sm btn-link text-danger mr-edit-remove" data-mr-remove title="' . $e($text('MR_REMOVE', 'Remove')) . '"><i class="fa-light fa-trash-can" aria-hidden="true"></i><span class="visually-hidden">' . $e($text('MR_REMOVE', 'Remove')) . '</span></button>'
        . '</div>';
};

// An activity added: its session among those of the stay, its participants, its price.
$sessions = $editEvaluation['sessions'] ?? [];
$activityLine = static function ($index, array $line, ?array $price, array $slots) use ($e, $text, $hotel, $input, $invalid, $feedback, $format, $currency): string {
    $name = static function (string $field) use ($index) {
        return 'activities[' . $index . '][' . $field . ']';
    };
    $options = '';
    foreach ($hotel['activities'] as $activityId => $activity) {
        $options .= '<option value="' . (int) $activityId . '"' . ($activityId === $line['id_activity'] ? ' selected' : '') . '>' . $e($activity->title) . '</option>';
    }
    $slotOptions = '<option value="">' . $e($text('MR_CHOOSE_SESSION', 'Choose a session')) . '</option>';
    foreach (BookingEditScreen::sessionChoices($slots, $line['slot'], $format, $text) as $choice) {
        $slotOptions .= '<option value="' . $e($choice['value']) . '"' . ($choice['value'] === $line['slot'] ? ' selected' : '') . ' data-full="' . ($choice['full'] ? '1' : '0') . '">' . $e($choice['label']) . '</option>';
    }

    return '<div class="mr-edit-line mr-edit-line--activity" data-mr-line="activities" data-mr-activity-line>'
        . '<div class="mr-edit-field mr-edit-field--type"><label class="form-label">' . $e($text('MR_ACTIVITY', 'Activity')) . '</label>'
        . '<select class="form-select form-select-sm' . $invalid('activities.' . $index . '.id_activity') . '" name="' . $name('id_activity') . '" data-mr-activity>' . $options . '</select>' . $feedback('activities.' . $index . '.id_activity') . '</div>'
        . '<div class="mr-edit-field mr-edit-field--session"><label class="form-label">' . $e($text('MR_SESSION', 'Session')) . '</label>'
        . '<select class="form-select form-select-sm' . $invalid('activities.' . $index . '.slot') . '" name="' . $name('slot') . '" data-mr-activity-slot>' . $slotOptions . '</select>' . $feedback('activities.' . $index . '.slot') . '</div>'
        . '<div class="mr-edit-field mr-edit-field--small"><label class="form-label">' . $e($text('MR_ADULTS', 'Adults')) . '</label>'
        . '<input type="number" min="0" max="99" class="form-control form-control-sm' . $invalid('activities.' . $index . '.adults') . '" name="' . $name('adults') . '" value="' . (int) $line['adults'] . '">' . $feedback('activities.' . $index . '.adults') . '</div>'
        . '<div class="mr-edit-field mr-edit-field--small"><label class="form-label">' . $e($text('MR_CHILDREN', 'Children')) . '</label>'
        . '<input type="number" min="0" max="99" class="form-control form-control-sm" name="' . $name('children') . '" value="' . (int) $line['children'] . '"></div>'
        . '<div class="mr-edit-field mr-edit-field--amount"><label class="form-label">' . $e($text('MR_AMOUNT', 'Amount')) . '</label>'
        . '<div class="input-group input-group-sm"><input type="text" inputmode="decimal" class="form-control' . $invalid('activities.' . $index . '.amount') . '" name="' . $name('amount') . '" value="' . $e($input($line['amount'])) . '" placeholder="' . $e($input($price['computed'] ?? null)) . '" data-mr-amount>'
        . '<span class="input-group-text">' . $e($currency) . '</span></div>' . $feedback('activities.' . $index . '.amount') . '</div>'
        . '<button type="button" class="btn btn-sm btn-link text-danger mr-edit-remove" data-mr-remove title="' . $e($text('MR_REMOVE', 'Remove')) . '"><i class="fa-light fa-trash-can" aria-hidden="true"></i><span class="visually-hidden">' . $e($text('MR_REMOVE', 'Remove')) . '</span></button>'
        . '</div>';
};
$emptyActivity = ['index' => null, 'id_activity' => (int) (array_key_first($hotel['activities']) ?? 0), 'slot' => '', 'adults' => 2, 'children' => 0, 'amount' => null];

$emptyRoom = ['line' => 0, 'id_room' => (int) (array_key_first($hotel['rooms']) ?? 0), 'unit' => BookingEditor::UNIT_AUTO, 'id_rate_plan' => 0, 'adults' => 2, 'ages' => [], 'amount' => null];
$emptyService = ['id_service' => (int) (array_key_first($hotel['services']) ?? 0), 'title' => '', 'quantity' => 1, 'amount' => null];
$renderSummary = require __DIR__ . '/edit_summary.php';
$warningText = static function (array $warning) use ($text, $format) {
    return BookingEditScreen::warningText($warning, $format, $text);
};

$contentHeaderActions = $isNew
    ? '<a class="btn btn-outline-secondary" href="module=booking&amp;view=list"><i class="fa-light fa-fw fa-arrow-left"></i> ' . $e($text('MR_BACK_TO_LIST', 'Bookings')) . '</a>'
    : '<a class="btn btn-outline-secondary" href="module=booking&amp;view=form&amp;id=' . (int) $editBooking['id'] . '"><i class="fa-light fa-fw fa-arrow-left"></i> ' . $e($text('MR_BACK_TO_BOOKING', 'Back to the booking')) . '</a>';
?>
<div class="container-fluid">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5 mr-booking-edit">
            <?php
            $contentHeaderTitle = $isNew ? $text('MR_NEW_BOOKING', 'New booking') : sprintf($text('MR_EDIT_BOOKING_TITLE', 'Change booking %s'), $editBooking['reference']);
            $contentHeaderIcon = defined('ICON') ? ICON : 'calendar-check';
            $contentHeaderSubtitle = '<p class="mb-0 mt-1 text-muted small">' . $e($editHotels[$editHotelId] ?? '') . '</p>';
            require SYSBASE . PMS_ADMIN_FOLDER . '/views/partials/content_header.php';
            ?>

            <form method="post" action="" class="mr-edit" novalidate data-mr-edit
                  data-xhr="<?php echo $e($editXhr); ?>" data-csrf="<?php echo $e($csrf_token); ?>"
                  data-rooms="<?php echo $e(json_encode($roomsConfig)); ?>" data-plans="<?php echo $e(json_encode($plansConfig)); ?>"
                  data-text-auto="<?php echo $e($text('MR_UNIT_AUTO', 'First one free')); ?>" data-text-none="<?php echo $e($text('MR_TO_PLACE', 'To place')); ?>"
                  data-text-leave="<?php echo $e($text('MR_EDIT_LEAVE', 'Your changes are not saved.')); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                <?php if ($isNew): ?>
                    <input type="hidden" name="hotel" value="<?php echo (int) $editHotelId; ?>">
                <?php else: ?>
                    <input type="hidden" name="booking" value="<?php echo (int) $editBooking['id']; ?>">
                <?php endif; ?>

                <div class="row g-4">
                    <div class="col-xl-8">
                        <section class="card mb-4">
                            <div class="card-body">
                                <h2 class="h5 mb-3"><i class="fa-light fa-fw fa-calendar" aria-hidden="true"></i> <?php echo $e($text('MR_STAY', 'Stay')); ?></h2>
                                <div class="row g-3">
                                    <?php if ($isNew && count($editHotels) > 1): ?>
                                        <div class="col-md-12">
                                            <label class="form-label" for="mr-edit-hotel"><?php echo $e($text('MR_HOTEL', 'Hotel')); ?></label>
                                            <select id="mr-edit-hotel" class="form-select" data-mr-hotel="<?php echo $e('module=booking&view=edit&hotel=__HOTEL__'); ?>">
                                                <?php foreach ($editHotels as $hotelId => $hotelTitle): ?>
                                                    <option value="<?php echo (int) $hotelId; ?>"<?php echo $hotelId === $editHotelId ? ' selected' : ''; ?>><?php echo $e($hotelTitle); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php endif; ?>
                                    <div class="col-sm-6 col-md-4">
                                        <label class="form-label" for="mr-edit-arrival"><?php echo $e($text('MR_ARRIVAL', 'Arrival')); ?></label>
                                        <input type="date" id="mr-edit-arrival" name="arrival" class="form-control<?php echo $invalid('arrival'); ?>" value="<?php echo $e($draft['arrival']); ?>" required>
                                        <?php echo $feedback('arrival'); ?>
                                    </div>
                                    <div class="col-sm-6 col-md-4">
                                        <label class="form-label" for="mr-edit-departure"><?php echo $e($text('MR_DEPARTURE', 'Departure')); ?></label>
                                        <input type="date" id="mr-edit-departure" name="departure" class="form-control<?php echo $invalid('departure'); ?>" value="<?php echo $e($draft['departure']); ?>" required>
                                        <?php echo $feedback('departure'); ?>
                                    </div>
                                    <div class="col-sm-6 col-md-4">
                                        <label class="form-label" for="mr-edit-source"><?php echo $e($text('MR_SOURCE', 'Booked by')); ?></label>
                                        <select id="mr-edit-source" name="source" class="form-select">
                                            <?php foreach ($sources as $source => $sourceLabel): ?>
                                                <option value="<?php echo $e($source); ?>"<?php echo $source === $draft['source'] ? ' selected' : ''; ?>><?php echo $e($sourceLabel); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <?php if ($isNew): ?>
                                        <div class="col-sm-6 col-md-4">
                                            <label class="form-label" for="mr-edit-status"><?php echo $e($text('MR_STATUS', 'Status')); ?></label>
                                            <select id="mr-edit-status" name="status" class="form-select">
                                                <?php foreach ($statusLabels as $status => $statusLabel): ?>
                                                    <option value="<?php echo $e($status); ?>"<?php echo $status === $draft['status'] ? ' selected' : ''; ?>><?php echo $e($statusLabel); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <p class="mr-edit-dates-changed small text-warning-emphasis mt-3 mb-0" data-mr-dates-changed hidden>
                                    <i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo $e($text('MR_DATES_CHANGED', 'The dates have changed: the prices typed in are kept.')); ?>
                                    <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-mr-reprice><?php echo $e($text('MR_REPRICE_ALL', 'Take every price at the rates')); ?></button>
                                </p>
                            </div>
                        </section>

                        <section class="card mb-4">
                            <div class="card-body">
                                <h2 class="h5 mb-3"><i class="fa-light fa-fw fa-bed" aria-hidden="true"></i> <?php echo $e($text('MR_ROOMS', 'Rooms')); ?></h2>
                                <?php if ($error('rooms') !== ''): ?>
                                    <div class="alert alert-danger py-2"><?php echo $e($error('rooms')); ?></div>
                                <?php endif; ?>
                                <div data-mr-lines="rooms">
                                    <?php foreach ($draft['rooms'] as $index => $line) {
                                        echo $roomLine($index, $line, $priced['rooms'][$index] ?? null);
                                    } ?>
                                </div>
                                <template data-mr-template="rooms"><?php echo $roomLine('__i__', $emptyRoom, null); ?></template>
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-mr-add="rooms"><i class="fa-light fa-plus" aria-hidden="true"></i> <?php echo $e($text('MR_ADD_ROOM', 'Add a room')); ?></button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-mr-reprice><i class="fa-light fa-arrows-rotate" aria-hidden="true"></i> <?php echo $e($text('MR_REPRICE_ALL', 'Take every price at the rates')); ?></button>
                                </div>
                                <p class="small text-muted mt-2 mb-0"><?php echo $e($text('MR_EDIT_PRICE_NOTICE', 'Leave a price empty to follow the rates; type it to keep the price agreed with the guest. Taxes and total follow.')); ?></p>
                            </div>
                        </section>

                        <section class="card mb-4">
                            <div class="card-body">
                                <h2 class="h5 mb-3"><i class="fa-light fa-fw fa-bell-concierge" aria-hidden="true"></i> <?php echo $e($text('MR_SERVICES', 'Services')); ?></h2>
                                <div data-mr-lines="services">
                                    <?php foreach ($draft['services'] as $index => $line) {
                                        echo $serviceLine($index, $line, $priced['services'][$index] ?? null);
                                    } ?>
                                </div>
                                <template data-mr-template="services"><?php echo $serviceLine('__i__', $emptyService, null); ?></template>
                                <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-mr-add="services"><i class="fa-light fa-plus" aria-hidden="true"></i> <?php echo $e($text('MR_ADD_SERVICE', 'Add a service')); ?></button>
                            </div>
                        </section>

                        <?php if ($draft['activities'] !== [] || $hotel['activities'] !== []): ?>
                            <section class="card mb-4">
                                <div class="card-body">
                                    <h2 class="h5 mb-3"><i class="fa-light fa-fw fa-ticket" aria-hidden="true"></i> <?php echo $e($text('MR_ACTIVITIES', 'Activities')); ?></h2>
                                    <div data-mr-lines="activities">
                                        <?php foreach ($draft['activities'] as $index => $line):
                                            if ($line['index'] === null) {
                                                echo $activityLine($index, $line, $priced['activities'][$index] ?? null, $sessions[$index] ?? []);
                                                continue;
                                            } ?>
                                            <div class="mr-edit-line mr-edit-line--activity" data-mr-line="activities">
                                                <input type="hidden" name="activities[<?php echo (int) $index; ?>][index]" value="<?php echo (int) $line['index']; ?>">
                                                <div class="mr-edit-field mr-edit-field--type">
                                                    <div class="fw-semibold"><?php echo $e($line['title']); ?></div>
                                                    <div class="small text-muted"><?php echo $e($format->dayDate(gmdate('Y-m-d', $line['date'])) . ' · ' . $line['time'] . ' · ' . sprintf($text('MR_GUESTS_ADULTS', '%d adult(s)'), $line['adults']) . ($line['children'] > 0 ? ', ' . sprintf($text('MR_PARTICIPANT_CHILDREN', '%d child(ren)'), $line['children']) : '')); ?></div>
                                                </div>
                                                <div class="mr-edit-field mr-edit-field--amount">
                                                    <label class="form-label"><?php echo $e($text('MR_AMOUNT', 'Amount')); ?></label>
                                                    <div class="input-group input-group-sm"><input type="text" inputmode="decimal" class="form-control<?php echo $invalid('activities.' . $index . '.amount'); ?>" name="activities[<?php echo (int) $index; ?>][amount]" value="<?php echo $e($input($line['amount'])); ?>" data-mr-amount><span class="input-group-text"><?php echo $e($currency); ?></span></div>
                                                </div>
                                                <button type="button" class="btn btn-sm btn-link text-danger mr-edit-remove" data-mr-remove title="<?php echo $e($text('MR_REMOVE', 'Remove')); ?>"><i class="fa-light fa-trash-can" aria-hidden="true"></i><span class="visually-hidden"><?php echo $e($text('MR_REMOVE', 'Remove')); ?></span></button>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if ($hotel['activities'] !== []): ?>
                                        <template data-mr-template="activities"><?php echo $activityLine('__i__', $emptyActivity, null, []); ?></template>
                                        <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-mr-add="activities"><i class="fa-light fa-plus" aria-hidden="true"></i> <?php echo $e($text('MR_ADD_ACTIVITY', 'Add an activity')); ?></button>
                                        <p class="small text-muted mt-2 mb-0"><?php echo $e($text('MR_EDIT_ACTIVITY_NOTICE', 'The sessions of the stay, with their places left. Leave the amount empty to follow the prices of the activity.')); ?></p>
                                    <?php endif; ?>
                                </div>
                            </section>
                        <?php endif; ?>

                        <section class="card mb-4">
                            <div class="card-body">
                                <h2 class="h5 mb-3"><i class="fa-light fa-fw fa-coins" aria-hidden="true"></i> <?php echo $e($text('MR_DISCOUNT_PAYMENT', 'Discount and payment')); ?></h2>
                                <div class="row g-3">
                                    <div class="col-sm-6 col-md-4">
                                        <label class="form-label" for="mr-edit-discount"><?php echo $e($text('MR_DISCOUNT_LABEL', 'Discount')); ?></label>
                                        <div class="input-group"><input type="text" inputmode="decimal" id="mr-edit-discount" name="discount" class="form-control<?php echo $invalid('discount'); ?>" value="<?php echo $e($draft['discount'] > 0 ? $input($draft['discount']) : ''); ?>" placeholder="0" data-mr-amount><span class="input-group-text"><?php echo $e($currency); ?></span></div>
                                        <?php echo $feedback('discount'); ?>
                                        <?php if (!$isNew && !empty($editBooking['coupon_code'])): ?>
                                            <div class="form-text"><?php echo $e(sprintf($text('MR_COUPON_USED', 'Promo code %s'), $editBooking['coupon_code'])); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-sm-6 col-md-4">
                                        <label class="form-label" for="mr-edit-method"><?php echo $e($text('MR_PAYMENT_METHOD_LABEL', 'Payment method')); ?></label>
                                        <select id="mr-edit-method" name="payment_method" class="form-select">
                                            <?php foreach ($editMethods as $method): ?>
                                                <option value="<?php echo $e($method); ?>"<?php echo $method === $draft['payment_method'] ? ' selected' : ''; ?>><?php echo $e($text('MR_METHOD_' . strtoupper($method), $method)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-sm-6 col-md-4">
                                        <label class="form-label" for="mr-edit-due"><?php echo $e($text('MR_DUE_NOW', 'Prepayment asked')); ?></label>
                                        <div class="input-group"><input type="text" inputmode="decimal" id="mr-edit-due" name="due_now" class="form-control<?php echo $invalid('due_now'); ?>" value="<?php echo $e($draft['due_now'] !== null && $draft['due_now'] > 0 ? $input($draft['due_now']) : ''); ?>" placeholder="0"><span class="input-group-text"><?php echo $e($currency); ?></span></div>
                                        <?php echo $feedback('due_now'); ?>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="card mb-4">
                            <div class="card-body">
                                <h2 class="h5 mb-3"><i class="fa-light fa-fw fa-user" aria-hidden="true"></i> <?php echo $e($text('MR_GUEST', 'Guest')); ?></h2>
                                <div class="row g-3">
                                    <?php foreach ([
                                        'firstname' => ['MR_FIRSTNAME', 'First name', 'col-md-6', 'given-name', 'text'],
                                        'lastname' => ['MR_LASTNAME', 'Last name', 'col-md-6', 'family-name', 'text'],
                                        'email' => ['MR_EMAIL', 'E-mail', 'col-md-6', 'email', 'email'],
                                        'phone' => ['MR_PHONE', 'Phone', 'col-md-6', 'tel', 'tel'],
                                        'company' => ['MR_COMPANY', 'Company', 'col-md-6', 'organization', 'text'],
                                        'address' => ['MR_ADDRESS', 'Address', 'col-md-6', 'street-address', 'text'],
                                        'postcode' => ['MR_POSTCODE', 'Postcode', 'col-sm-4 col-md-3', 'postal-code', 'text'],
                                        'city' => ['MR_CITY', 'City', 'col-sm-8 col-md-5', 'address-level2', 'text'],
                                        'country' => ['MR_COUNTRY', 'Country', 'col-md-4', 'country-name', 'text']
                                    ] as $field => [$key, $fallback, $column, $autocomplete, $type]): ?>
                                        <div class="<?php echo $column; ?>">
                                            <label class="form-label" for="mr-edit-<?php echo $field; ?>"><?php echo $e($text($key, $fallback)); ?></label>
                                            <input type="<?php echo $type; ?>" id="mr-edit-<?php echo $field; ?>" name="<?php echo $field; ?>" class="form-control<?php echo $invalid($field); ?>" value="<?php echo $e($draft['guest'][$field] ?? ''); ?>" maxlength="<?php echo BookingEditor::GUEST_FIELDS[$field]; ?>" autocomplete="off"<?php echo $field === 'email' ? ' data-mr-email' : ''; ?>>
                                            <?php echo $feedback($field); ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if (count($editLanguages) > 1): ?>
                                        <div class="col-md-6">
                                            <label class="form-label" for="mr-edit-lang"><?php echo $e($text('MR_GUEST_LANGUAGE', 'Language of the e-mails')); ?></label>
                                            <select id="mr-edit-lang" name="lang" class="form-select">
                                                <?php foreach ($editLanguages as $languageId => $languageTitle): ?>
                                                    <option value="<?php echo (int) $languageId; ?>"<?php echo $languageId === $draft['lang'] ? ' selected' : ''; ?>><?php echo $e($languageTitle); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php endif; ?>
                                    <div class="col-md-6">
                                        <label class="form-label" for="mr-edit-comments"><?php echo $e($text('MR_GUEST_REQUESTS', 'Requests of the guest')); ?></label>
                                        <textarea id="mr-edit-comments" name="comments" class="form-control" rows="3"><?php echo $e($draft['comments']); ?></textarea>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="mr-edit-notes"><?php echo $e($text('MR_NOTES', 'Notes of the hotel')); ?></label>
                                        <textarea id="mr-edit-notes" name="notes" class="form-control" rows="3"><?php echo $e($draft['notes']); ?></textarea>
                                        <div class="form-text"><?php echo $e($text('MR_NOTES_NOTICE', 'Never shown to the guest.')); ?></div>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <div class="col-xl-4">
                        <aside class="mr-edit-aside card">
                            <div class="card-body">
                                <h2 class="h5 mb-3"><?php echo $e($text('MR_AMOUNTS', 'Amounts')); ?></h2>
                                <div class="mr-edit-sum" data-mr-summary aria-live="polite"><?php echo $renderSummary($editEvaluation, $editBooking, $format, $text); ?></div>
                                <div class="alert alert-warning small mt-3 mb-0" data-mr-warnings<?php echo $editEvaluation['warnings'] === [] ? ' hidden' : ''; ?>>
                                    <ul class="mb-2 ps-3" data-mr-warning-list>
                                        <?php foreach ($editEvaluation['warnings'] as $warning): ?>
                                            <li><?php echo $e($warningText($warning)); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <div class="form-check mb-0">
                                        <input class="form-check-input<?php echo $invalid('overbooking'); ?>" type="checkbox" name="confirm_overbooking" value="1" id="mr-edit-overbooking">
                                        <label class="form-check-label" for="mr-edit-overbooking"><?php echo $e($text('MR_CONFIRM_OVERBOOKING', 'Book anyway (overbooking)')); ?></label>
                                    </div>
                                </div>
                                <div class="form-check mt-3">
                                    <input class="form-check-input" type="checkbox" name="notify" value="1" id="mr-edit-notify" data-mr-notify<?php echo filter_var($draft['guest']['email'] ?? '', FILTER_VALIDATE_EMAIL) ? '' : ' disabled'; ?>>
                                    <label class="form-check-label" for="mr-edit-notify"><?php echo $e($isNew ? $text('MR_NOTIFY_NEW', 'Send the booking to the guest by e-mail') : $text('MR_NOTIFY_UPDATED', 'Send the updated booking to the guest by e-mail')); ?></label>
                                </div>
                                <button type="submit" class="btn btn-primary w-100 mt-3"><i class="fa-light fa-floppy-disk" aria-hidden="true"></i> <?php echo $e($isNew ? $text('MR_CREATE_BOOKING', 'Create the booking') : $text('MR_SAVE', 'Save')); ?></button>
                            </div>
                        </aside>
                    </div>
                </div>
            </form>
        </main>
    </div>
</div>
