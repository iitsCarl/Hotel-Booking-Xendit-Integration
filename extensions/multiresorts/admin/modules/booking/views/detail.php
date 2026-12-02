<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Repositories\PaymentRepository;

debug_backtrace() || die('Direct access not permitted');

$text = static function ($key, $fallback) use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$e = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$format = $bookingFormat;
$status = (string) $booking['status'];
$arrival = gmdate('Y-m-d', (int) $booking['arrival']);
$departure = gmdate('Y-m-d', (int) $booking['departure']);
$statusTones = [
    BookingStatus::PENDING => 'warning text-dark',
    BookingStatus::AWAITING_PAYMENT => 'info text-dark',
    BookingStatus::CONFIRMED => 'success',
    BookingStatus::CANCELLED => 'secondary'
];
$paymentTones = [PaymentRepository::PAID => 'success', PaymentRepository::PENDING => 'warning text-dark', PaymentRepository::FAILED => 'danger', PaymentRepository::CANCELLED => 'secondary', PaymentRepository::REFUNDED => 'info text-dark'];
$methodLabel = static function (string $method) use ($text) {
    return $text('MR_METHOD_' . strtoupper($method), $method);
};
$cents = static function (int $value) use ($format) {
    return $format->cents($value);
};
$awaited = in_array($status, [BookingStatus::PENDING, BookingStatus::AWAITING_PAYMENT], true) ? $bookingDue : 0;
$deadline = $booking['expires_at'] !== null ? date('Y-m-d H:i', (int) $booking['expires_at']) : '';
$statusLabel = static function (string $value) use ($text) {
    return $text('MR_STATUS_' . strtoupper($value), $value);
};
$guests = static function (int $adults, array $ages) use ($text) {
    $label = sprintf($text('MR_GUESTS_ADULTS', '%d adult(s)'), $adults);
    if ($ages !== []) {
        $label .= ', ' . sprintf($text('MR_GUESTS_CHILDREN', '%1$d child(ren): %2$s'), count($ages), implode(', ', $ages));
    }
    return $label;
};
$imported = $bookingOrigin !== null;
$platformLabels = ['airbnb' => 'Airbnb', 'booking' => 'Booking.com', 'vrbo' => 'Vrbo / Abritel', 'google' => 'Google Agenda', 'other' => $text('MR_ICAL_PLATFORM_OTHER', 'Other platform')];
$platformLabel = $imported ? ($platformLabels[(string) $bookingOrigin['platform']] ?? (string) $bookingOrigin['platform']) : '';
// The platforms give no amount: an amount still at zero is shown as unknown.
$amount = static function ($value) use ($format, $imported) {
    return $imported && (float) $value === 0.0 ? '—' : $format->amount((string) $value);
};
?>
<div class="container-fluid">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5 mr-booking-sheet">
            <?php
            $contentHeaderTitle = sprintf($text('MR_BOOKING_TITLE', 'Booking %s'), $booking['reference']);
            $contentHeaderIcon = defined('ICON') ? ICON : 'calendar-check';
            $contentHeaderSubtitle = '<p class="mb-0 mt-1"><span class="badge bg-' . $statusTones[$status] . '">' . $e($statusLabel($status)) . '</span> '
                . ($status === BookingStatus::CANCELLED && ($booking['cancelled_by'] ?? '') === 'guest'
                    ? '<span class="badge bg-light text-dark border">' . $e(sprintf($text('MR_CANCELLED_BY_GUEST', 'Cancelled online by the guest on %s'), date('Y-m-d H:i', (int) $booking['cancel_date']))) . '</span> '
                    : '')
                . ($imported ? '<span class="mr-platform mr-platform-' . $e($bookingOrigin['platform']) . '">' . $e($platformLabel) . '</span> ' : '')
                . '<span class="text-muted small">' . $e(sprintf($imported ? $text('MR_IMPORTED_AT', 'Imported on %s') : $text('MR_BOOKED_AT', 'Booked on %s'), date('Y-m-d H:i', (int) $booking['add_date']))) . '</span></p>';
            $contentHeaderActions = ($canEdit && $status !== BookingStatus::CANCELLED && !$imported
                    ? '<a class="btn btn-primary" href="module=booking&amp;view=edit&amp;id=' . (int) $booking['id'] . '"><i class="fa-light fa-fw fa-pen"></i> ' . $e($text('MR_EDIT', 'Change')) . '</a> '
                    : '')
                . '<a class="btn btn-outline-secondary" href="module=booking&amp;view=planning&amp;hotel=' . (int) $booking['id_hotel'] . '&amp;from=' . $e(gmdate('Y-m-d', (int) $booking['arrival'] - 2 * 86400)) . '">'
                . '<i class="fa-light fa-fw fa-calendar-days"></i> ' . $e($text('MR_PLANNING', 'Planning')) . '</a> '
                . '<a class="btn btn-outline-secondary" href="module=booking&amp;view=list"><i class="fa-light fa-fw fa-arrow-left"></i> ' . $e($text('MR_BACK_TO_LIST', 'Bookings')) . '</a>';
            require SYSBASE . PMS_ADMIN_FOLDER . '/views/partials/content_header.php';
            ?>

            <div class="row g-4">
                <div class="col-xl-8">
                    <div class="card mb-4">
                        <div class="card-body">
                            <h2 class="h5 mb-3"><?php echo $e($bookingHotel['title']); ?></h2>
                            <div class="row g-3 mb-2">
                                <div class="col-sm-4">
                                    <div class="text-muted small text-uppercase"><?php echo $e($text('MR_ARRIVAL', 'Arrival')); ?></div>
                                    <strong><?php echo $e($format->dayDate($arrival)); ?> <?php echo (int) substr($arrival, 0, 4); ?></strong>
                                </div>
                                <div class="col-sm-4">
                                    <div class="text-muted small text-uppercase"><?php echo $e($text('MR_DEPARTURE', 'Departure')); ?></div>
                                    <strong><?php echo $e($format->dayDate($departure)); ?> <?php echo (int) substr($departure, 0, 4); ?></strong>
                                </div>
                                <div class="col-sm-4">
                                    <div class="text-muted small text-uppercase"><?php echo $e($text('MR_STAY', 'Stay')); ?></div>
                                    <strong><?php echo $e(sprintf((int) $booking['nights'] > 1 ? $text('MR_NIGHTS', '%d nights') : $text('MR_NIGHT', '%d night'), (int) $booking['nights'])); ?></strong>
                                </div>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table mb-0 align-middle">
                                <thead>
                                    <tr>
                                        <th><?php echo $e($text('MR_ROOM', 'Room')); ?></th>
                                        <th><?php echo $e($text('MR_OFFER', 'Offer')); ?></th>
                                        <th><?php echo $e($text('MR_GUESTS', 'Guests')); ?></th>
                                        <th class="text-end"><?php echo $e($text('MR_AMOUNT', 'Amount')); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($booking['rooms'] as $room): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo $e($room['room_title']); ?></strong>
                                                <?php if ($room['unit'] !== null && isset($bookingUnits[(int) $room['id_room']][(int) $room['unit']])): ?>
                                                    <span class="badge bg-light text-dark border"><?php echo $e($bookingUnits[(int) $room['id_room']][(int) $room['unit']]); ?></span>
                                                <?php elseif ($room['unit'] === null): ?>
                                                    <span class="badge bg-warning text-dark"><?php echo $e($text('MR_TO_PLACE', 'To place')); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php echo $e($room['rate_plan_title']); ?>
                                                <?php if (!(int) $room['refundable']): ?><span class="badge bg-light text-dark border"><?php echo $e($text('MR_NON_REFUNDABLE', 'Non-refundable')); ?></span><?php endif; ?>
                                            </td>
                                            <td><?php echo $e($imported && (int) $room['adults'] === 0 ? '—' : $guests((int) $room['adults'], $room['children_ages'])); ?></td>
                                            <td class="text-end"><?php echo $e($amount($room['amount'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php foreach ($booking['services'] ?? [] as $service): ?>
                                        <tr>
                                            <td colspan="3">
                                                <i class="fa-light fa-fw fa-plus text-muted"></i> <?php echo $e($service['title']); ?><?php echo (int) $service['quantity'] > 1 ? ' × ' . (int) $service['quantity'] : ''; ?>
                                                <?php if ((int) $service['mandatory'] === 1): ?><span class="badge bg-light text-dark border"><?php echo $e($text('MR_SERVICE_MANDATORY', 'Mandatory')); ?></span><?php endif; ?>
                                            </td>
                                            <td class="text-end"><?php echo $e($amount($service['amount'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php foreach ($booking['activities'] ?? [] as $activity): ?>
                                        <tr>
                                            <td colspan="2"><i class="fa-light fa-fw fa-person-hiking text-muted"></i> <?php echo $e($activity['title']); ?> · <?php echo $e(gmdate('Y-m-d', (int) $activity['date']) . ' ' . $activity['time']); ?></td>
                                            <td><?php echo $e(sprintf($text('MR_GUESTS_ADULTS', '%d adult(s)'), (int) $activity['adults']) . ((int) $activity['children'] > 0 ? ', ' . sprintf($text('MR_PARTICIPANT_CHILDREN', '%d child(ren)'), (int) $activity['children']) : '')); ?></td>
                                            <td class="text-end"><?php echo $e($amount($activity['amount'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if ((float) ($booking['discount_amount'] ?? 0) > 0): ?>
                                        <tr class="text-success">
                                            <td colspan="3"><i class="fa-light fa-fw fa-ticket"></i> <?php echo $e((string) $booking['coupon_code'] !== '' ? sprintf($text('MR_DISCOUNT', 'Promo code %s'), $booking['coupon_code']) : $text('MR_DISCOUNT_LABEL', 'Discount')); ?></td>
                                            <td class="text-end">− <?php echo $e($amount($booking['discount_amount'])); ?></td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot>
                                    <?php foreach ($booking['taxes'] as $tax): ?>
                                        <tr class="<?php echo (int) $tax['included'] === 1 ? 'text-muted' : ''; ?>">
                                            <td colspan="3"><?php echo $e($tax['name']); ?><?php echo (int) $tax['included'] === 1 ? ' (' . $e($text('MR_INCLUDED', 'included')) . ')' : ''; ?></td>
                                            <td class="text-end"><?php echo $e($amount($tax['amount'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr>
                                        <th colspan="3"><?php echo $e($text('MR_TOTAL', 'Total')); ?></th>
                                        <th class="text-end"><?php echo $e($amount($booking['total'])); ?></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <h2 class="h6 text-uppercase text-muted mb-0"><?php echo $e($text('MR_PAYMENTS', 'Payments')); ?></h2>
                                <?php if (!$imported): ?>
                                    <span class="small text-muted"><?php echo $e(sprintf($text('MR_CHOSEN_METHOD', 'Chosen by the guest: %s'), $methodLabel((string) $booking['payment_method']))); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="row g-3 text-center mb-3">
                                <div class="col-4">
                                    <div class="text-muted small"><?php echo $e($text('MR_PREPAYMENT_ASKED', 'Prepayment asked')); ?></div>
                                    <strong><?php echo $e($amount($booking['due_now'])); ?></strong>
                                </div>
                                <div class="col-4">
                                    <div class="text-muted small"><?php echo $e($text('MR_AMOUNT_PAID_LABEL', 'Paid')); ?></div>
                                    <strong class="text-success"><?php echo $e($amount($booking['paid'])); ?></strong>
                                </div>
                                <div class="col-4">
                                    <div class="text-muted small"><?php echo $e($text('MR_BALANCE', 'Balance')); ?></div>
                                    <strong><?php echo $e($cents($bookingBalance)); ?></strong>
                                </div>
                            </div>
                            <?php if ($status === BookingStatus::AWAITING_PAYMENT): ?>
                                <div class="alert alert-info small py-2">
                                    <?php echo $e(sprintf($text('MR_AWAITING_AMOUNT', 'Awaiting a prepayment of %s.'), $cents($bookingDue))); ?>
                                    <?php if ($deadline !== ''): ?> <?php echo $e(sprintf($text('MR_HELD_UNTIL', 'Rooms held until %s, then released.'), $deadline)); ?><?php endif; ?>
                                    <?php if (($booking['reminded_at'] ?? null) !== null): ?>
                                        <br><i class="fa-light fa-fw fa-envelope" aria-hidden="true"></i> <?php echo $e(sprintf($text('MR_REMINDER_SENT', 'Payment reminder sent on %s.'), date('Y-m-d H:i', (int) $booking['reminded_at']))); ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($bookingPayments !== []): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-3">
                                        <thead>
                                            <tr>
                                                <th><?php echo $e($text('MR_DATE', 'Date')); ?></th>
                                                <th><?php echo $e($text('MR_PAYMENT_METHOD', 'Method')); ?></th>
                                                <th><?php echo $e($text('MR_PAYMENT_REFERENCE', 'Reference')); ?></th>
                                                <th><?php echo $e($text('MR_STATUS', 'Status')); ?></th>
                                                <th class="text-end"><?php echo $e($text('MR_AMOUNT', 'Amount')); ?></th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($bookingPayments as $payment):
                                                $reference = trim(implode(' · ', array_filter([(string) $payment['transaction_ref'], (string) $payment['note']]))); ?>
                                                <tr class="<?php echo $payment['status'] === PaymentRepository::PAID ? '' : 'text-muted'; ?>">
                                                    <td class="text-nowrap"><?php echo $e(date('Y-m-d H:i', (int) ($payment['paid_date'] ?: $payment['add_date']))); ?></td>
                                                    <td><?php echo $e($methodLabel((string) $payment['method'])); ?></td>
                                                    <td class="small text-break"><?php echo $e($reference !== '' ? $reference : (string) $payment['provider_ref']); ?></td>
                                                    <td><span class="badge bg-<?php echo $e($paymentTones[$payment['status']] ?? 'secondary'); ?>"><?php echo $e($text('MR_PAYMENT_STATUS_' . strtoupper((string) $payment['status']), (string) $payment['status'])); ?></span></td>
                                                    <td class="text-end text-nowrap"><?php echo $e($amount($payment['amount'])); ?></td>
                                                    <td class="text-end">
                                                        <?php if ($canEdit && $payment['provider_ref'] === null): ?>
                                                            <form method="post" action="" class="d-inline" onsubmit="return confirm(<?php echo $e(json_encode($text('MR_CONFIRM_PAYMENT_DELETE', 'Delete this payment?'))); ?>);">
                                                                <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                                                <input type="hidden" name="do" value="delete_payment">
                                                                <input type="hidden" name="payment" value="<?php echo (int) $payment['id']; ?>">
                                                                <button type="submit" class="btn btn-sm btn-link text-danger p-0" title="<?php echo $e($text('MR_DELETE', 'Delete')); ?>"><i class="fa-light fa-trash-can"></i></button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>

                            <?php if ($canEdit && $status !== BookingStatus::CANCELLED): ?>
                                <details class="mr-record-payment"<?php echo $status === BookingStatus::AWAITING_PAYMENT && !PaymentMethod::isOnline((string) $booking['payment_method']) ? ' open' : ''; ?>>
                                    <summary class="btn btn-sm btn-primary"><i class="fa-light fa-plus"></i> <?php echo $e($text('MR_RECORD_PAYMENT', 'Record a payment')); ?></summary>
                                    <form method="post" action="" class="row g-2 align-items-end mt-2">
                                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                        <input type="hidden" name="do" value="record_payment">
                                        <div class="col-sm-3">
                                            <label class="form-label small" for="mr-pay-amount"><?php echo $e($text('MR_AMOUNT', 'Amount')); ?></label>
                                            <input class="form-control" type="text" inputmode="decimal" name="amount" id="mr-pay-amount" required value="<?php echo $e(number_format(($bookingDue > 0 ? $bookingDue : $bookingBalance) / 100, 2, '.', '')); ?>">
                                        </div>
                                        <div class="col-sm-3">
                                            <label class="form-label small" for="mr-pay-method"><?php echo $e($text('MR_PAYMENT_METHOD', 'Method')); ?></label>
                                            <select class="form-select" name="method" id="mr-pay-method">
                                                <?php foreach (PaymentMethod::RECORDED as $method): ?>
                                                    <option value="<?php echo $e($method); ?>"<?php echo $method === $booking['payment_method'] ? ' selected' : ''; ?>><?php echo $e($methodLabel($method)); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-sm-3">
                                            <label class="form-label small" for="mr-pay-date"><?php echo $e($text('MR_DATE', 'Date')); ?></label>
                                            <input class="form-control" type="date" name="date" id="mr-pay-date" required value="<?php echo $e(date('Y-m-d')); ?>">
                                        </div>
                                        <div class="col-sm-3">
                                            <label class="form-label small" for="mr-pay-note"><?php echo $e($text('MR_PAYMENT_NOTE', 'Reference or note')); ?></label>
                                            <input class="form-control" type="text" name="note" id="mr-pay-note" maxlength="250">
                                        </div>
                                        <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="notify" value="1" id="mr-pay-notify"<?php echo $status === BookingStatus::AWAITING_PAYMENT ? ' checked' : ''; ?>>
                                                <label class="form-check-label small" for="mr-pay-notify"><?php echo $e($text('MR_NOTIFY_CONFIRMATION', 'Send the confirmation to the guest when the booking is confirmed')); ?></label>
                                            </div>
                                            <button type="submit" class="btn btn-success"><i class="fa-light fa-check"></i> <?php echo $e($text('MR_SAVE_PAYMENT', 'Save the payment')); ?></button>
                                        </div>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (trim((string) $booking['comments']) !== ''): ?>
                        <div class="card mb-4">
                            <div class="card-body">
                                <h2 class="h6 text-uppercase text-muted"><?php echo $e($text('MR_COMMENTS', 'Special requests')); ?></h2>
                                <p class="mb-0"><?php echo nl2br($e($booking['comments']), false); ?></p>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (!$imported && trim((string) ($booking['notes'] ?? '')) !== ''): ?>
                        <div class="card mb-4 border-warning">
                            <div class="card-body">
                                <h2 class="h6 text-uppercase text-muted"><i class="fa-light fa-lock" aria-hidden="true"></i> <?php echo $e($text('MR_NOTES', 'Notes of the hotel')); ?></h2>
                                <p class="mb-0"><?php echo nl2br($e($booking['notes']), false); ?></p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-xl-4">
                    <?php if ($nextStatuses !== []): ?>
                        <div class="card mb-4 border-primary">
                            <div class="card-body">
                                <h2 class="h6 text-uppercase text-muted"><?php echo $e($text('MR_ACTIONS', 'Actions')); ?></h2>
                                <form method="post" action="" class="d-grid gap-2">
                                    <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                    <input type="hidden" name="do" value="status">
                                    <?php if ($status === BookingStatus::PENDING): ?>
                                        <button type="submit" name="status" value="<?php echo BookingStatus::CONFIRMED; ?>" class="btn btn-success"><i class="fa-light fa-fw fa-check"></i> <?php echo $e($text('MR_ACCEPT_REQUEST', 'Accept the request')); ?></button>
                                        <?php if ($awaited > 0): ?>
                                            <p class="small text-muted mb-0"><?php echo $e(sprintf($text('MR_ACCEPT_NOTE', 'The guest will then be asked to pay %s.'), $cents($awaited))); ?></p>
                                        <?php endif; ?>
                                    <?php elseif (in_array(BookingStatus::CONFIRMED, $nextStatuses, true)): ?>
                                        <button type="submit" name="status" value="<?php echo BookingStatus::CONFIRMED; ?>" class="btn btn-outline-success"><i class="fa-light fa-fw fa-check"></i> <?php echo $e($text('MR_CONFIRM_WITHOUT_PAYMENT', 'Confirm without waiting for the payment')); ?></button>
                                    <?php endif; ?>
                                    <?php if (in_array(BookingStatus::CANCELLED, $nextStatuses, true)): ?>
                                        <button type="submit" name="status" value="<?php echo BookingStatus::CANCELLED; ?>" class="btn btn-outline-danger" onclick="return confirm(<?php echo $e(json_encode($text('MR_CONFIRM_CANCEL', 'Cancel this booking? Its rooms will be for sale again.'))); ?>);"><i class="fa-light fa-fw fa-ban"></i> <?php echo $e($status === BookingStatus::PENDING ? $text('MR_REFUSE_REQUEST', 'Refuse the request') : $text('MR_CANCEL_BOOKING', 'Cancel the booking')); ?></button>
                                    <?php endif; ?>
                                    <div class="form-check mt-1">
                                        <input class="form-check-input" type="checkbox" name="notify" value="1" id="mr-notify" checked>
                                        <label class="form-check-label small" for="mr-notify"><?php echo $e($text('MR_NOTIFY_GUEST', 'Notify the guest by e-mail')); ?></label>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($imported): ?>
                        <div class="card mb-4 border-info">
                            <div class="card-body">
                                <h2 class="h6 text-uppercase text-muted"><i class="fa-light fa-fw fa-calendar" aria-hidden="true"></i> <?php echo $e(sprintf($text('MR_IMPORTED_FROM', 'Imported from %s'), $platformLabel)); ?></h2>
                                <p class="small mb-2"><?php echo $e(sprintf($text('MR_IMPORTED_NOTICE', 'Its dates and its room follow the calendar of %s: change or cancel it on the platform, the next read brings the change here.'), $platformLabel)); ?></p>
                                <?php if ((string) ($bookingOrigin['summary'] ?? '') !== ''): ?>
                                    <p class="small text-muted mb-2">« <?php echo $e($bookingOrigin['summary']); ?> »</p>
                                <?php endif; ?>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php if ((string) ($bookingOrigin['link'] ?? '') !== ''): ?>
                                        <a class="btn btn-sm btn-outline-primary" href="<?php echo $e($bookingOrigin['link']); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-light fa-arrow-up-right-from-square"></i> <?php echo $e(sprintf($text('MR_SEE_ON_PLATFORM', 'See it on %s'), $platformLabel)); ?></a>
                                    <?php endif; ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="module=hotel&amp;view=calendars&amp;hotel=<?php echo (int) $booking['id_hotel']; ?>#calendar-<?php echo (int) $bookingOrigin['id']; ?>"><i class="fa-light fa-sliders"></i> <?php echo $e($text('MR_HOTEL_CALENDARS', 'Calendars')); ?></a>
                                </div>
                                <?php if ($canEdit && $status !== BookingStatus::CANCELLED): ?>
                                    <form method="post" action="" class="mt-3" onsubmit="return confirm(<?php echo $e(json_encode($text('MR_ICAL_IGNORE_CONFIRM', 'The room will be for sale again on your site while the platform keeps this stay. Continue?'))); ?>);">
                                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                        <input type="hidden" name="do" value="ignore">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-light fa-eye-slash"></i> <?php echo $e($text('MR_ICAL_IGNORE', 'Do not block these nights')); ?></button>
                                        <p class="small text-muted mt-1 mb-0"><?php echo $e($text('MR_ICAL_IGNORE_NOTICE', 'Only for nights blocked by mistake: a closing of Booking.com, one of your own bookings sent back by the platform.')); ?></p>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($canEdit && $status !== BookingStatus::CANCELLED): ?>
                            <div class="card mb-4">
                                <div class="card-body">
                                    <h2 class="h6 text-uppercase text-muted"><?php echo $e($text('MR_GUEST', 'Guest')); ?></h2>
                                    <p class="small text-muted"><?php echo $e($text('MR_IMPORTED_GUEST_NOTICE', 'The platforms do not share the guest: add what you know, and the amount to collect at the hotel if the guest pays here.')); ?></p>
                                    <form method="post" action="" class="row g-2">
                                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                        <input type="hidden" name="do" value="guest">
                                        <?php foreach (['firstname' => ['MR_FIRSTNAME', 'First name', 'text', 100], 'lastname' => ['MR_LASTNAME', 'Last name', 'text', 100], 'phone' => ['MR_PHONE', 'Phone', 'tel', 50], 'email' => ['MR_EMAIL', 'E-mail', 'email', 190]] as $field => [$key, $fallback, $type, $limit]): ?>
                                            <div class="col-sm-6 col-xl-12 col-xxl-6">
                                                <label class="form-label small" for="mr-guest-<?php echo $field; ?>"><?php echo $e($text($key, $fallback)); ?></label>
                                                <input class="form-control form-control-sm" type="<?php echo $type; ?>" name="<?php echo $field; ?>" id="mr-guest-<?php echo $field; ?>" maxlength="<?php echo $limit; ?>" value="<?php echo $e($booking[$field] ?? ''); ?>">
                                            </div>
                                        <?php endforeach; ?>
                                        <div class="col-4">
                                            <label class="form-label small" for="mr-guest-adults"><?php echo $e($text('MR_ADULTS', 'Adults')); ?></label>
                                            <input class="form-control form-control-sm" type="number" min="0" max="50" name="adults" id="mr-guest-adults" value="<?php echo (int) $booking['adults'] > 0 ? (int) $booking['adults'] : ''; ?>">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label small" for="mr-guest-children"><?php echo $e($text('MR_CHILDREN', 'Children')); ?></label>
                                            <input class="form-control form-control-sm" type="number" min="0" max="20" name="children" id="mr-guest-children" value="<?php echo (int) $booking['children'] > 0 ? (int) $booking['children'] : ''; ?>">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label small" for="mr-guest-total"><?php echo $e($text('MR_TO_COLLECT_AMOUNT', 'To collect')); ?></label>
                                            <input class="form-control form-control-sm" type="text" inputmode="decimal" name="total" id="mr-guest-total" value="<?php echo (float) $booking['total'] > 0 ? $e(number_format((float) $booking['total'], 2, '.', '')) : ''; ?>">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label small" for="mr-guest-notes"><i class="fa-light fa-lock" aria-hidden="true"></i> <?php echo $e($text('MR_NOTES', 'Notes of the hotel')); ?></label>
                                            <textarea class="form-control form-control-sm" name="notes" id="mr-guest-notes" rows="3" maxlength="2000"><?php echo $e($booking['notes'] ?? ''); ?></textarea>
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-sm btn-success"><i class="fa-light fa-save"></i> <?php echo $e($text('SAVE', 'Save')); ?></button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if (!$imported || !$canEdit || $status === BookingStatus::CANCELLED): ?>
                    <div class="card mb-4">
                        <div class="card-body">
                            <h2 class="h6 text-uppercase text-muted"><?php echo $e($text('MR_GUEST', 'Guest')); ?></h2>
                            <p class="mb-1"><strong><?php echo $e(trim($booking['firstname'] . ' ' . $booking['lastname'])); ?></strong></p>
                            <?php if ((string) $booking['company'] !== ''): ?><p class="mb-1"><?php echo $e($booking['company']); ?></p><?php endif; ?>
                            <?php $source = (string) ($booking['source'] ?? 'website'); ?>
                            <p class="mb-1 small text-muted"><?php echo $e(sprintf($text('MR_BOOKED_BY', 'Booked by: %s'), $text('MR_SOURCE_' . strtoupper($source), $source))); ?></p>
                            <p class="mb-1"><i class="fa-light fa-fw fa-envelope"></i> <a href="mailto:<?php echo $e($booking['email']); ?>"><?php echo $e($booking['email']); ?></a></p>
                            <p class="mb-1"><i class="fa-light fa-fw fa-phone"></i> <a href="tel:<?php echo $e(preg_replace('/[^0-9+]/', '', (string) $booking['phone'])); ?>"><?php echo $e($booking['phone']); ?></a></p>
                            <?php
                            $address = array_filter([(string) $booking['address'], trim($booking['postcode'] . ' ' . $booking['city']), (string) $booking['country']]);
                            if ($address !== []): ?>
                                <p class="mb-0 text-muted"><?php echo implode('<br>', array_map($e, $address)); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>
