<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Choice of the rooms of a hotel for the searched stay: the room types with
 * their offers, the number of rooms of each offer and the guests of each
 * room, beside a summary with the total and the booking button. The script
 * sends every change to the server, which prices the rooms again.
 *
 * @var array{rooms:array,units:array,summary:array} $selection
 * @var \DevCarl\Extensions\Multiresorts\Models\Hotel $hotel
 * @var \DevCarl\Extensions\Multiresorts\Booking\SearchRequest $search
 */
$summary = $selection['summary'];
$roomsById = [];
foreach ($hotel->rooms as $catalogRoom) {
    $roomsById[(int) $catalogRoom->id] = $catalogRoom;
}
$unitsByOffer = [];
foreach ($selection['units'] as $index => $unit) {
    $unitsByOffer[$unit['room'] . ':' . $unit['plan']][] = $unit + [
        'price' => $summary['units'][$index]['price'] ?? '',
        'error' => $summary['units'][$index]['error'] ?? null
    ];
}
$unitNumber = 0;
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
$ageOption = static function (int $age): string {
    return sprintf(ViewHelper::text('MR_AGE_YEARS', '%d years'), $age);
};

/**
 * One room chosen: its guests and its price. The script builds the same
 * markup for the rooms added afterwards.
 */
$renderUnit = static function (array $unit, $room, int $number) use ($e, $ageOption): string {
    $name = 'units[' . $number . ']';
    $html = '<div class="mr-unit" data-mr-unit>'
        . '<input type="hidden" name="' . $name . '[room]" value="' . (int) $unit['room'] . '">'
        . '<input type="hidden" name="' . $name . '[plan]" value="' . (int) $unit['plan'] . '">'
        . '<span class="mr-unit__label"><i class="fa-light fa-bed" aria-hidden="true"></i> ' . $e(sprintf(ViewHelper::text('MR_ROOM_N', 'Room %d'), $number + 1)) . '</span>'
        . '<label class="mr-unit__field"><select name="' . $name . '[adults]" data-mr-adults>';
    for ($count = 1; $count <= max(1, (int) $room->maxAdults); $count++) {
        $html .= '<option value="' . $count . '"' . ($count === (int) $unit['adults'] ? ' selected' : '') . '>' . $count . '</option>';
    }
    $html .= '</select> <span>' . $e(ViewHelper::text('MR_ADULTS_SHORT', 'adult(s)')) . '</span></label>'
        . '<label class="mr-unit__field"><select data-mr-children>';
    for ($count = 0; $count <= max(0, (int) $room->maxChildren); $count++) {
        $html .= '<option value="' . $count . '"' . ($count === count($unit['ages']) ? ' selected' : '') . '>' . $count . '</option>';
    }
    $html .= '</select> <span>' . $e(ViewHelper::text('MR_CHILDREN_SHORT', 'child(ren)')) . '</span></label>'
        . '<span class="mr-unit__ages" data-mr-ages>';
    foreach ($unit['ages'] as $age) {
        $html .= '<select name="' . $name . '[ages][]" data-mr-age aria-label="' . $e(ViewHelper::text('MR_AGE', 'Age')) . '">';
        for ($value = 0; $value <= Stay::MAX_CHILD_AGE; $value++) {
            $html .= '<option value="' . $value . '"' . ($value === (int) $age ? ' selected' : '') . '>' . $e($ageOption($value)) . '</option>';
        }
        $html .= '</select>';
    }

    return $html . '</span>'
        . '<strong class="mr-unit__price" data-mr-price>' . ($unit['price'] ?? '') . '</strong>'
        . '<span class="mr-unit__error" data-mr-error' . (($unit['error'] ?? null) === null ? ' hidden' : '') . '>' . $e($unit['error'] ?? '') . '</span>'
        . '</div>';
};

$texts = [
    'room' => ViewHelper::text('MR_ROOM_N', 'Room %d'),
    'adults' => ViewHelper::text('MR_ADULTS_SHORT', 'adult(s)'),
    'children' => ViewHelper::text('MR_CHILDREN_SHORT', 'child(ren)'),
    'age' => ViewHelper::text('MR_AGE', 'Age'),
    'ageYears' => ViewHelper::text('MR_AGE_YEARS', '%d years'),
    'agesMissing' => ViewHelper::text('MR_AGES_MISSING', 'Give the age of each child.'),
    'noRoom' => ViewHelper::text('MR_NO_ROOM_CHOSEN', 'No room chosen yet.'),
    'error' => ViewHelper::text('MR_ERROR_PRICES', 'The prices could not be updated. Book to see them.')
];
?>
<form method="post" action="<?php echo HtmlUtils::url($bookingPath); ?>" class="mr-selection" data-mr-selection
    data-url="<?php echo $e($selectionUrl); ?>" data-csrf="<?php echo $e($csrf_token); ?>" data-hotel="<?php echo (int) $hotel->id; ?>"
    data-arrival="<?php echo $e($search->arrival); ?>" data-departure="<?php echo $e($search->departure); ?>"
    data-adults="<?php echo (int) $search->adults; ?>" data-ages="<?php echo $e(json_encode(array_values($search->childrenAges))); ?>"
    data-max-age="<?php echo Stay::MAX_CHILD_AGE; ?>" data-texts="<?php echo $e(json_encode($texts)); ?>">
    <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
    <input type="hidden" name="action" value="select">
    <input type="hidden" name="hotel" value="<?php echo (int) $hotel->id; ?>">
    <input type="hidden" name="arrival" value="<?php echo $e($search->arrival); ?>">
    <input type="hidden" name="departure" value="<?php echo $e($search->departure); ?>">
    <input type="hidden" name="adults" value="<?php echo (int) $search->adults; ?>">
    <input type="hidden" name="children" value="<?php echo count($search->childrenAges); ?>">
    <?php foreach ($search->childrenAges as $age): ?>
        <input type="hidden" name="ages[]" value="<?php echo (int) $age; ?>">
    <?php endforeach; ?>

    <div class="row g-4">
        <div class="col-lg-8">
            <?php foreach ($selection['rooms'] as $roomId => $roomRow) {
                $room = $roomsById[$roomId] ?? null;
                if ($room !== null) {
                    require UrlUtils::getFromTemplate('views/partials/multiresorts_room_card.php', false);
                }
            } ?>
        </div>
        <aside class="col-lg-4">
            <div class="mr-summary-box" data-mr-summary>
                <h3 class="mr-summary-box__title"><?php echo $e(ViewHelper::text('MR_YOUR_SELECTION', 'Your selection')); ?></h3>
                <p class="mr-summary-box__stay">
                    <i class="fa-light fa-calendar" aria-hidden="true"></i>
                    <?php echo $e(ViewHelper::date($search->arrival, 'EEE d MMM')); ?> → <?php echo $e(ViewHelper::date($search->departure, 'EEE d MMM y')); ?>
                    <span><?php echo $e(sprintf($search->nights() > 1 ? ViewHelper::text('MR_N_NIGHTS', '%d nights') : ViewHelper::text('MR_N_NIGHT', '%d night'), $search->nights())); ?></span>
                </p>
                <p class="mr-summary-box__rooms" data-mr-summary-rooms><?php echo $summary['count'] > 0 ? $e($summary['rooms'] . ' · ' . $summary['guests']) : $e(ViewHelper::text('MR_NO_ROOM_CHOSEN', 'No room chosen yet.')); ?></p>
                <div class="mr-summary-box__total">
                    <span><?php echo $e(ViewHelper::text('MR_TOTAL', 'Total')); ?></span>
                    <strong data-mr-summary-total><?php echo $summary['count'] > 0 ? $summary['total'] : '–'; ?></strong>
                </div>
                <ul class="mr-summary-box__taxes nostyle" data-mr-summary-taxes>
                    <?php foreach ($summary['taxes'] as $tax): ?>
                        <li><span><?php echo $e($tax['label']); ?></span> <span><?php echo $tax['amount']; ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (ViewHelper::currencyNote() !== ''): ?>
                    <p class="mr-currency-note"><i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo $e(ViewHelper::currencyNote()); ?></p>
                <?php endif; ?>
                <p class="mr-summary-box__warning" data-mr-summary-unplaced<?php echo $summary['unplaced'] === '' ? ' hidden' : ''; ?>><i class="fa-light fa-triangle-exclamation" aria-hidden="true"></i> <span><?php echo $e($summary['unplaced']); ?></span></p>
                <button type="submit" class="btn btn-primary w-100" data-mr-book<?php echo $summary['count'] > 0 && $summary['bookable'] ? '' : ' disabled'; ?>><?php echo $e(ViewHelper::text('MR_BOOK_SELECTION', 'Book')); ?></button>
                <ul class="mr-summary-box__assurance nostyle">
                    <li><i class="fa-light fa-check" aria-hidden="true"></i> <?php echo $e(ViewHelper::text('MR_PAYMENT_ARRIVAL', 'Payment at the hotel')); ?></li>
                    <li><i class="fa-light fa-check" aria-hidden="true"></i> <?php echo $e(ViewHelper::text('MR_NO_BOOKING_FEES', 'No booking fees')); ?></li>
                    <li><i class="fa-light fa-check" aria-hidden="true"></i> <?php echo $e($hotel->bookingMode === BookingStatus::MODE_REQUEST ? ViewHelper::text('MR_CONFIRMED_BY_HOTEL', 'Confirmed by the hotel by e-mail') : ViewHelper::text('MR_INSTANT_CONFIRMATION', 'Instant confirmation')); ?></li>
                </ul>
            </div>
        </aside>
    </div>

    <div class="mr-selection-bar" data-mr-bar>
        <div class="mr-selection-bar__total">
            <strong data-mr-summary-total><?php echo $summary['count'] > 0 ? $summary['total'] : '–'; ?></strong>
            <small data-mr-summary-rooms><?php echo $summary['count'] > 0 ? $e($summary['rooms'] . ' · ' . $summary['guests']) : $e(ViewHelper::text('MR_NO_ROOM_CHOSEN', 'No room chosen yet.')); ?></small>
        </div>
        <button type="submit" class="btn btn-primary" data-mr-book<?php echo $summary['count'] > 0 && $summary['bookable'] ? '' : ' disabled'; ?>><?php echo $e(ViewHelper::text('MR_BOOK_SELECTION', 'Book')); ?></button>
    </div>
</form>
