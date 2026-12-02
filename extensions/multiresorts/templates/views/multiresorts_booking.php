<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Booking\CustomerDetails;
use DevCarl\Extensions\Multiresorts\Booking\SelectionSummary;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Payments\PaymentService;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

ViewHelper::addScript();

require UrlUtils::getFromTemplate('views/partials/multiresorts_booking_helpers.php', false);
$booking = $booking ?? null;
$changeUrl = $changeUrl ?? '';
// Activities booked alone, without rooms: their days instead of a stay.
$alone = $booking !== null
    ? $booking['rooms'] === [] && ($booking['activities'] ?? []) !== []
    : !empty($activityOnly);
// Steps of the booking: the rooms (hotel page) or the activity, the guest details, the confirmation.
$currentStep = $booking !== null ? 3 : 2;
$steps = [
    1 => [$alone ? $t('MR_STEP_ACTIVITY', 'Activity') : $t('MR_STEP_ROOMS', 'Rooms'), $booking === null ? $changeUrl : ''],
    2 => [$t('MR_STEP_DETAILS', 'Your details'), ''],
    3 => [$t('MR_STEP_CONFIRMATION', 'Confirmation'), '']
];
?>
<section id="page" class="mr-booking">
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
    $myPage->renderWidgets('main_before');
    ?>
    <div class="content section-padding">
        <div class="container">

        <?php if (($accountBack ?? '') !== ''): ?>
            <p class="mr-account-back"><a href="<?php echo HtmlUtils::url($accountBack); ?>"><i class="fa-light fa-arrow-left" aria-hidden="true"></i> <?php echo $e($t('MR_MY_BOOKINGS', 'My bookings')); ?></a></p>
        <?php elseif ($booking !== null || ($cartHotel ?? null) !== null): ?>
            <ol class="mr-steps nostyle" aria-label="<?php echo $e($t('MR_BOOKING_STEPS', 'Booking steps')); ?>">
                <?php foreach ($steps as $number => [$label, $link]):
                    $state = $number < $currentStep ? 'is-done' : ($number === $currentStep ? 'is-current' : ''); ?>
                    <li class="<?php echo $state; ?>"<?php echo $number === $currentStep ? ' aria-current="step"' : ''; ?>>
                        <?php if ($link !== ''): ?>
                            <a href="<?php echo HtmlUtils::url($link); ?>"><span class="mr-steps__number"><i class="fa-light fa-check" aria-hidden="true"></i></span> <span class="mr-steps__label"><?php echo $e($label); ?></span></a>
                        <?php else: ?>
                            <span class="mr-steps__number"><?php echo $number < $currentStep || $booking !== null ? '<i class="fa-light fa-check" aria-hidden="true"></i>' : $number; ?></span> <span class="mr-steps__label"><?php echo $e($label); ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <?php if ($booking !== null):
            $status = (string) $booking['status'];
            $arrival = gmdate('Y-m-d', (int) $booking['arrival']);
            $departure = gmdate('Y-m-d', (int) $booking['departure']);
            $payment = $bookingPayment;
            $deadline = $booking['expires_at'] !== null ? ViewHelper::instant((int) $booking['expires_at']) : '';
            $statusMessages = [
                BookingStatus::CONFIRMED => ['success', 'circle-check', $t('MR_BOOKING_IS_CONFIRMED', 'Your booking is confirmed.')],
                BookingStatus::AWAITING_PAYMENT => ['warning', 'hourglass-half', $alone
                    ? ($deadline !== ''
                        ? sprintf($t('MR_BOOKING_IS_AWAITING_PLACES_UNTIL', 'Your places are held until %s: pay the prepayment to confirm your booking.'), $deadline)
                        : $t('MR_BOOKING_IS_AWAITING_PLACES', 'Your places are held: pay the prepayment to confirm your booking.'))
                    : ($deadline !== ''
                        ? sprintf($t('MR_BOOKING_IS_AWAITING_UNTIL', 'Your rooms are held until %s: pay the prepayment to confirm your booking.'), $deadline)
                        : $t('MR_BOOKING_IS_AWAITING', 'Your rooms are held: pay the prepayment to confirm your booking.'))],
                BookingStatus::PENDING => ['info', 'hourglass-half', $t('MR_BOOKING_IS_PENDING', 'Your booking request has been received. The hotel will confirm it by e-mail.')],
                BookingStatus::CANCELLED => ['secondary', 'ban', $t('MR_BOOKING_IS_CANCELLED', 'This booking has been cancelled.')]
            ];
            [$tone, $icon, $message] = $statusMessages[$status] ?? $statusMessages[BookingStatus::PENDING]; ?>

            <?php if (($bookingNotice ?? null) !== null): ?>
                <div class="alert alert-info" role="status"><?php echo $e($t($bookingNotice, $bookingNotice)); ?></div>
            <?php endif; ?>

            <?php if (($paymentRedirect ?? null) !== null):
                // The page goes on to the provider by itself (Refresh header); the button is there in case it does not.
                // In a frame, the button opens the provider in the whole window: Stripe and PayPal refuse to be framed.
                $provider = ['stripe' => 'Stripe', 'paypal' => 'PayPal', 'xendit' => 'Xendit'][$paymentRedirect['method']] ?? $t('MR_PAYMENT_' . strtoupper($paymentRedirect['method']), $paymentRedirect['method']); ?>
                <div class="mr-payment-redirect alert alert-info" role="status">
                    <?php if (empty($paymentRedirect['framed'])): ?>
                        <p class="mb-2"><i class="fa-light fa-spinner-third fa-spin" aria-hidden="true"></i> <?php echo $e(sprintf($t('MR_PAYMENT_REDIRECTING', 'Taking you to %s to pay…'), $provider)); ?></p>
                    <?php endif; ?>
                    <a class="btn btn-primary" href="<?php echo $e($paymentRedirect['url']); ?>" target="_top"><?php echo $e(sprintf($t('MR_PAYMENT_CONTINUE', 'Continue to %s'), $provider)); ?></a>
                    <?php if (!empty($paymentRedirect['framed'])): ?>
                        <p class="small mt-2 mb-0"><i class="fa-light fa-lock" aria-hidden="true"></i> <?php echo $e($t('MR_SECURE_PAYMENT', 'Secure payment: your card details never reach this site.')); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="mr-booking-status alert alert-<?php echo $tone; ?>" role="status">
                <i class="fa-light fa-<?php echo $icon; ?>" aria-hidden="true"></i>
                <div>
                    <?php if ($justBooked): ?>
                        <strong><?php echo $e(sprintf($t('MR_THANK_YOU', 'Thank you, %s!'), $booking['firstname'])); ?></strong>
                    <?php endif; ?>
                    <p class="mb-0"><?php echo $e($message); ?></p>
                    <?php if ($justBooked && !empty($demoNotice)): ?>
                        <p class="mb-0 small"><?php echo $e($t('MR_DEMO_NO_EMAIL', 'Demo: no e-mail is sent. Keep the address of this page: it gives access to your booking.')); ?></p>
                    <?php elseif ($justBooked): ?>
                        <p class="mb-0 small"><?php echo $e(sprintf($t('MR_EMAIL_SENT', 'A summary has been sent to %s. Keep it: its link gives access to this page.'), $booking['email'])); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (($accountPath ?? '') !== ''): ?>
                <div class="mr-account-suggest">
                    <p><i class="fa-light fa-user" aria-hidden="true"></i> <?php echo $e(sprintf($t('MR_ACCOUNT_SUGGEST', 'Create an account with %s to find all your bookings in one place.'), $booking['email'])); ?></p>
                    <a class="btn btn-primary btn-sm" href="<?php echo HtmlUtils::url($accountPath); ?>"><?php echo $e($t('MR_CREATE_ACCOUNT', 'Create an account')); ?></a>
                </div>
            <?php endif; ?>

            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="mr-panel">
                        <div class="mr-panel__head">
                            <span><?php echo $e($t('MR_REFERENCE', 'Booking reference')); ?></span>
                            <strong class="mr-reference"><?php echo $e($booking['reference']); ?></strong>
                        </div>
                        <?php if ($bookingHotel !== null): ?>
                            <h2 class="h4 mb-1"><?php echo $bookingHotel->path !== '' ? '<a href="' . HtmlUtils::url($bookingHotel->path) . '">' . $e($bookingHotel->title) . '</a>' : $e($bookingHotel->title); ?></h2>
                            <?php if ($bookingHotel->address !== ''): ?>
                                <p class="text-muted mb-3"><i class="fa-light fa-location-dot" aria-hidden="true"></i> <?php echo $e($bookingHotel->address); ?></p>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($alone): ?>
                        <dl class="mr-stay-dates">
                            <div>
                                <dt><?php echo $e($arrival === $departure ? $t('MR_ACTIVITY_DATE', 'Date') : $t('MR_ACTIVITY_DATES', 'Dates')); ?></dt>
                                <dd><?php echo $e($arrival === $departure ? ViewHelper::date($arrival, 'EEEE d MMMM y') : ViewHelper::date($arrival, 'd MMMM') . ' → ' . ViewHelper::date($departure, 'd MMMM y')); ?></dd>
                            </div>
                        </dl>
                        <?php else: ?>
                        <dl class="mr-stay-dates">
                            <div>
                                <dt><?php echo $e($t('MR_CHECK_IN', 'Check-in')); ?></dt>
                                <dd><?php echo $e(ViewHelper::date($arrival, 'EEEE d MMMM y')); ?><?php if ($bookingHotel !== null && $bookingHotel->checkIn !== ''): ?> <small><?php echo $e(sprintf($t('MR_FROM_TIME', 'from %s'), $bookingHotel->checkIn)); ?></small><?php endif; ?></dd>
                            </div>
                            <div>
                                <dt><?php echo $e($t('MR_CHECK_OUT', 'Check-out')); ?></dt>
                                <dd><?php echo $e(ViewHelper::date($departure, 'EEEE d MMMM y')); ?><?php if ($bookingHotel !== null && $bookingHotel->checkOut !== ''): ?> <small><?php echo $e(sprintf($t('MR_UNTIL_TIME', 'until %s'), $bookingHotel->checkOut)); ?></small><?php endif; ?></dd>
                            </div>
                            <div>
                                <dt><?php echo $e($t('MR_LENGTH', 'Length of stay')); ?></dt>
                                <dd><?php echo $e(sprintf((int) $booking['nights'] > 1 ? $t('MR_N_NIGHTS', '%d nights') : $t('MR_N_NIGHT', '%d night'), (int) $booking['nights'])); ?></dd>
                            </div>
                        </dl>
                        <?php endif; ?>
                        <ul class="mr-lines nostyle">
                            <?php foreach ($booking['rooms'] as $bookedRoom): ?>
                                <li>
                                    <div>
                                        <strong><?php echo $e($bookedRoom['room_title']); ?></strong>
                                        <small><?php echo $e($offerText((string) $bookedRoom['rate_plan_title'], (string) $bookedRoom['meal_plan'])); ?></small>
                                        <small><?php echo $e($guestsText((int) $bookedRoom['adults'], $bookedRoom['children_ages'])); ?></small>
                                    </div>
                                    <span><?php echo ViewHelper::price((float) $bookedRoom['amount']); ?></span>
                                </li>
                            <?php endforeach; ?>
                            <?php foreach ($booking['services'] ?? [] as $bookedService): ?>
                                <li>
                                    <div>
                                        <strong><?php echo $e($bookedService['title']); ?><?php echo (int) $bookedService['quantity'] > 1 ? ' × ' . (int) $bookedService['quantity'] : ''; ?></strong>
                                        <?php if ((int) $bookedService['mandatory'] === 1): ?><small><?php echo $e($t('MR_SERVICE_INCLUDED', 'Mandatory, included in the price')); ?></small><?php endif; ?>
                                    </div>
                                    <span><?php echo ViewHelper::price((float) $bookedService['amount']); ?></span>
                                </li>
                            <?php endforeach; ?>
                            <?php foreach ($booking['activities'] ?? [] as $bookedActivity): ?>
                                <li>
                                    <div>
                                        <strong><?php echo $e($bookedActivity['title']); ?></strong>
                                        <small><?php echo $e(sprintf($t('MR_ACTIVITY_ON', '%1$s at %2$s'), ViewHelper::date(gmdate('Y-m-d', (int) $bookedActivity['date']), 'EEEE d MMMM'), $bookedActivity['time'])); ?></small>
                                        <small><?php echo $e(SelectionSummary::guests((int) $bookedActivity['adults'], (int) $bookedActivity['children'])); ?></small>
                                    </div>
                                    <span><?php echo ViewHelper::price((float) $bookedActivity['amount']); ?></span>
                                </li>
                            <?php endforeach; ?>
                            <?php if ((float) ($booking['discount_amount'] ?? 0) > 0): ?>
                                <li class="mr-lines__discount">
                                    <div><strong><?php echo $e(sprintf($t('MR_COUPON_DISCOUNT', 'Code %s'), $booking['coupon_code'])); ?></strong></div>
                                    <span>− <?php echo ViewHelper::price((float) $booking['discount_amount']); ?></span>
                                </li>
                            <?php endif; ?>
                        </ul>
                        <ul class="mr-totals nostyle">
                            <?php foreach ($booking['taxes'] as $bookedTax): ?>
                                <li class="<?php echo (int) $bookedTax['included'] === 1 ? 'is-included' : ''; ?>">
                                    <span><?php echo $e((int) $bookedTax['included'] === 1 ? sprintf($t('MR_TAX_INCLUDED', '%s included'), $bookedTax['name']) : $bookedTax['name']); ?></span>
                                    <span><?php echo ViewHelper::price((float) $bookedTax['amount']); ?></span>
                                </li>
                            <?php endforeach; ?>
                            <li class="mr-totals__total">
                                <span><?php echo $e($t('MR_TOTAL', 'Total')); ?></span>
                                <span><?php echo ViewHelper::price((float) $booking['total']); ?></span>
                            </li>
                        </ul>
                        <?php if (ViewHelper::currencyNote(PaymentService::cents($booking['total'])) !== ''): ?>
                            <p class="mr-currency-note"><i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo $e(ViewHelper::currencyNote(PaymentService::cents($booking['total']))); ?></p>
                        <?php endif; ?>
                        <?php $method = (string) $booking['payment_method']; ?>
                        <?php
                        // Left to pay at the hotel: the prepayment still awaited is asked apart.
                        $awaited = in_array($status, [BookingStatus::AWAITING_PAYMENT, BookingStatus::PENDING], true) ? $payment['due'] : 0; ?>
                        <div class="mr-payment-state<?php echo $status === BookingStatus::AWAITING_PAYMENT ? ' is-due' : ''; ?>">
                            <h3 class="h6"><i class="fa-light <?php echo $e($methodIcons[$method] ?? 'fa-hotel'); ?>" aria-hidden="true"></i> <?php echo $e($t('MR_PAYMENT_' . strtoupper($method), $method)); ?></h3>
                            <?php if ($status !== BookingStatus::CANCELLED): ?>
                                <?php if ($status === BookingStatus::PENDING && $awaited > 0): ?>
                                    <p class="mb-1"><?php echo $e(sprintf($t('MR_DEPOSIT_AFTER_ACCEPTANCE', 'Prepayment of %s asked once the hotel accepts'), strip_tags(ViewHelper::cents($awaited)))); ?></p>
                                <?php elseif ($status === BookingStatus::AWAITING_PAYMENT && $awaited > 0): ?>
                                    <p class="mr-payment-state__due">
                                        <?php echo $e($deadline !== '' ? sprintf($t('MR_DEPOSIT_DUE_BEFORE', 'To pay before %2$s: %1$s'), strip_tags(ViewHelper::cents($payment['due'])), $deadline) : sprintf($t('MR_DEPOSIT_DUE', 'To pay now: %s'), strip_tags(ViewHelper::cents($payment['due'])))); ?>
                                    </p>
                                    <?php if ($payment['online'] !== []): ?>
                                        <form method="post" action="" class="mr-pay-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                            <input type="hidden" name="action" value="pay">
                                            <input type="hidden" name="ref" value="<?php echo $e($booking['reference']); ?>">
                                            <input type="hidden" name="key" value="<?php echo $e($booking['token']); ?>">
                                            <?php foreach ($payment['online'] as $online): ?>
                                                <button type="submit" name="payment" value="<?php echo $e($online); ?>" class="btn btn-primary">
                                                    <i class="fa-light <?php echo $e($methodIcons[$online]); ?>" aria-hidden="true"></i>
                                                    <?php echo $e(sprintf($t('MR_PAY_WITH', 'Pay %1$s by %2$s'), strip_tags(ViewHelper::cents($payment['due'])), $t('MR_PAYMENT_' . strtoupper($online), $online))); ?>
                                                </button>
                                            <?php endforeach; ?>
                                            <small><i class="fa-light fa-lock" aria-hidden="true"></i> <?php echo $e($t('MR_SECURE_PAYMENT', 'Secure payment: your card details never reach this site.')); ?></small>
                                        </form>
                                    <?php elseif ($payment['details'] !== ''): ?>
                                        <p class="mb-1"><?php echo $e(sprintf(
                                            $method === PaymentMethod::TRANSFER ? $t('MR_TRANSFER_INSTRUCTIONS', 'Please transfer %1$s with the reference %2$s to:') : $t('MR_CHECK_INSTRUCTIONS', 'Please send a check of %1$s with the reference %2$s:'),
                                            strip_tags(ViewHelper::cents($payment['due'])),
                                            $booking['reference']
                                        )); ?></p>
                                        <p class="mr-payment-state__details"><?php echo nl2br($e($payment['details']), false); ?></p>
                                    <?php endif; ?>
                                <?php elseif ($payment['paid'] > 0): ?>
                                    <p class="mb-1"><?php echo $e(sprintf($t('MR_AMOUNT_PAID', 'Paid: %s'), strip_tags(ViewHelper::cents($payment['paid'])))); ?></p>
                                <?php endif; ?>
                                <p class="mb-0 text-muted"><?php echo $e($payment['balance'] - $awaited > 0
                                    ? sprintf($t('MR_BALANCE_AT_HOTEL', 'Left to pay at the hotel: %s'), strip_tags(ViewHelper::cents($payment['balance'] - $awaited)))
                                    : ($alone ? $t('MR_PAID_IN_FULL_ACTIVITY', 'Fully paid') : $t('MR_PAID_IN_FULL', 'Stay fully paid'))); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_booking_review.php', false); ?>
                </div>
                <aside class="col-lg-4">
                    <div class="mr-panel">
                        <h2 class="h6 text-uppercase text-muted"><?php echo $e($t('MR_GUEST', 'Guest')); ?></h2>
                        <p class="mb-1"><strong><?php echo $e(trim($booking['firstname'] . ' ' . $booking['lastname'])); ?></strong></p>
                        <p class="mb-1"><?php echo $e($booking['email']); ?></p>
                        <p class="mb-1"><?php echo $e($booking['phone']); ?></p>
                        <?php if (trim((string) $booking['comments']) !== ''): ?>
                            <h2 class="h6 text-uppercase text-muted mt-3"><?php echo $e($t('MR_COMMENTS', 'Special requests')); ?></h2>
                            <p class="mb-0"><?php echo nl2br($e($booking['comments']), false); ?></p>
                        <?php endif; ?>
                        <?php if ($bookingHotel !== null && ($bookingHotel->phone !== '' || $bookingHotel->email !== '')): ?>
                            <h2 class="h6 text-uppercase text-muted mt-3"><?php echo $e($t('MR_CONTACT', 'Contact')); ?></h2>
                            <?php if ($bookingHotel->phone !== ''): ?><p class="mb-1"><i class="fa-light fa-phone" aria-hidden="true"></i> <?php echo $e($bookingHotel->phone); ?></p><?php endif; ?>
                            <?php if (filter_var($bookingHotel->email, FILTER_VALIDATE_EMAIL)): ?><p class="mb-0"><i class="fa-light fa-envelope" aria-hidden="true"></i> <a href="mailto:<?php echo $e($bookingHotel->email); ?>"><?php echo $e($bookingHotel->email); ?></a></p><?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_booking_cancel.php', false); ?>
                </aside>
            </div>

        <?php else:
            $hotel = $cartHotel;
            $quote = $cartQuote;
            ?>

            <?php if ($bookingNotice !== null): ?>
                <div class="alert alert-info" role="status"><?php echo $e($t($bookingNotice, $bookingNotice)); ?></div>
            <?php endif; ?>
            <?php if ($bookingError !== null): ?>
                <div class="alert alert-danger" role="alert"><?php echo $e($t($bookingError, $bookingError)); ?></div>
            <?php endif; ?>

            <?php if ($hotel === null): ?>
                <div class="mr-empty-cart">
                    <i class="fa-light fa-bed" aria-hidden="true"></i>
                    <p><?php echo $e($t('MR_CART_EMPTY', 'You have not chosen any room yet.')); ?></p>
                    <?php if (($stayLink['path'] ?? '') !== ''): ?>
                        <a class="btn btn-primary" href="<?php echo HtmlUtils::url($stayLink['path']); ?>"><?php echo $e($stayLink['hotel'] !== '' ? sprintf($t('MR_BOOK_STAY_AT', 'Book a stay at %s'), $stayLink['hotel']) : $t('MR_FIND_HOTEL', 'Find a hotel')); ?></a>
                    <?php endif; ?>
                </div>
            <?php else:
                $bookable = $quote->isBookable();
                $isRequest = $hotel->bookingMode === BookingStatus::MODE_REQUEST;
                $fieldError = static function (string $field) use ($details, $t, $e): string {
                    return isset($details->errors[$field]) ? '<div class="invalid-feedback d-block">' . $e($t($details->errors[$field], $details->errors[$field])) . '</div>' : '';
                };
                $fieldClass = static function (string $field) use ($details): string {
                    return isset($details->errors[$field]) ? ' is-invalid' : '';
                }; ?>

                <div class="row g-4 g-lg-5">
                    <aside class="col-lg-5 order-lg-2">
                        <div class="mr-panel mr-summary" data-mr-checkout-summary data-url="<?php echo $e($checkoutUrl); ?>" data-csrf="<?php echo $e($csrf_token); ?>">
                            <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_checkout_summary.php', false); ?>
                        </div>
                    </aside>

                    <div class="col-lg-7 order-lg-1">
                        <?php if ($extrasOffered !== []) {
                            require UrlUtils::getFromTemplate('views/partials/multiresorts_checkout_extras.php', false);
                        } ?>
                        <?php if ($activitiesOffered !== [] || $quote->activities !== []): ?>
                            <section class="mr-panel mr-activities" data-mr-activities>
                                <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_checkout_activities.php', false); ?>
                            </section>
                        <?php endif; ?>
                        <form method="post" action="" class="mr-panel mr-guest-form mr-fields" novalidate<?php echo ViewHelper::recaptchaAttributes($recaptchaKey ?? '', 'booking'); ?>>
                            <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                            <input type="hidden" name="action" value="book">
                            <input type="hidden" name="expected_total" value="<?php echo (int) $quote->total; ?>" data-mr-expected-total>
                            <div class="mr-hp" aria-hidden="true">
                                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                            </div>

                            <h2 class="h5 mb-3"><?php echo $e($t('MR_YOUR_DETAILS', 'Your details')); ?></h2>
                            <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_demo_notice.php', false); ?>
                            <div class="row g-3">
                                <?php foreach ([
                                    ['firstname', 'MR_FIRSTNAME', 'First name', 'given-name', 'text', 'col-sm-6'],
                                    ['lastname', 'MR_LASTNAME', 'Last name', 'family-name', 'text', 'col-sm-6'],
                                    ['email', 'MR_EMAIL', 'E-mail', 'email', 'email', 'col-sm-6'],
                                    ['phone', 'MR_PHONE', 'Phone', 'tel', 'tel', 'col-sm-6'],
                                    ['company', 'MR_COMPANY', 'Company', 'organization', 'text', 'col-12'],
                                    ['address', 'MR_ADDRESS', 'Address', 'street-address', 'text', 'col-12'],
                                    ['postcode', 'MR_POSTCODE', 'Postcode', 'postal-code', 'text', 'col-sm-4'],
                                    ['city', 'MR_CITY', 'City', 'address-level2', 'text', 'col-sm-8'],
                                    ['country', 'MR_COUNTRY', 'Country', 'country-name', 'text', 'col-12']
                                ] as [$field, $labelKey, $labelFallback, $autocomplete, $type, $col]):
                                    $required = in_array($field, CustomerDetails::REQUIRED, true); ?>
                                    <div class="<?php echo $col; ?>">
                                        <label class="form-label" for="mr-<?php echo $field; ?>"><?php echo $e($t($labelKey, $labelFallback)); ?><?php echo $required ? ' <span class="text-danger" aria-hidden="true">*</span>' : ''; ?></label>
                                        <input type="<?php echo $type; ?>" class="form-control<?php echo $fieldClass($field); ?>" id="mr-<?php echo $field; ?>" name="<?php echo $field; ?>" value="<?php echo $e($details->values[$field]); ?>" maxlength="<?php echo CustomerDetails::FIELDS[$field]; ?>" autocomplete="<?php echo $autocomplete; ?>"<?php echo $required ? ' required' : ''; ?>>
                                        <?php echo $fieldError($field); ?>
                                    </div>
                                <?php endforeach; ?>
                                <div class="col-12">
                                    <label class="form-label" for="mr-comments"><?php echo $e($t('MR_COMMENTS', 'Special requests')); ?></label>
                                    <textarea class="form-control" id="mr-comments" name="comments" rows="3" maxlength="<?php echo CustomerDetails::FIELDS['comments']; ?>" placeholder="<?php echo $e($t('MR_COMMENTS_HINT', 'Arrival time, baby cot, dietary needs…')); ?>"><?php echo $e($details->values['comments']); ?></textarea>
                                </div>
                            </div>

                            <h2 class="h5 mt-4 mb-3"><?php echo $e($t('MR_PAYMENT', 'Payment')); ?></h2>
                            <div data-mr-checkout-payment>
                                <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_checkout_payment.php', false); ?>
                            </div>

                            <div class="form-check mt-4">
                                <input class="form-check-input<?php echo $fieldClass('consent'); ?>" type="checkbox" name="consent" id="mr-consent" value="1"<?php echo $details->consent ? ' checked' : ''; ?> required>
                                <label class="form-check-label" for="mr-consent"><?php echo $e($t('MR_CONSENT', 'I accept the booking conditions of the hotel and the processing of my data to manage this booking.')); ?></label>
                                <?php if (($termsPath ?? '') !== ''): ?>
                                    <a class="small ms-1" href="<?php echo HtmlUtils::url($termsPath); ?>" target="_blank" rel="noopener"><?php echo $e($t('MR_READ_TERMS', 'Read the booking conditions')); ?></a>
                                <?php endif; ?>
                                <?php echo $fieldError('consent'); ?>
                            </div>

                            <?php if (!$bookable): ?>
                                <div class="alert alert-warning mt-4 mb-0"><?php echo $e($alone ? $t('MR_REMOVE_UNAVAILABLE_ACTIVITY', 'Remove the sessions that are no longer available to go on.') : $t('MR_REMOVE_UNAVAILABLE', 'Remove the rooms that are no longer available to go on.')); ?></div>
                            <?php endif; ?>
                            <?php
                            $selectedDue = $paymentOptions[$paymentSelected] ?? 0;
                            $submitLabel = $isRequest
                                ? $t('MR_SEND_REQUEST', 'Send my booking request')
                                : (PaymentMethod::isOnline($paymentSelected) && $selectedDue > 0
                                    ? sprintf($t('MR_PAY_AND_BOOK', 'Pay %s and book'), strip_tags(ViewHelper::cents($selectedDue)))
                                    : $t('MR_CONFIRM_BOOKING', 'Confirm my booking') . ' · ' . strip_tags(ViewHelper::cents($quote->total))); ?>
                            <button type="submit" class="btn btn-primary btn-lg w-100 mt-4" data-mr-submit<?php echo $bookable ? '' : ' disabled'; ?>>
                                <i class="fa-light fa-lock" aria-hidden="true"></i> <span><?php echo $e($submitLabel); ?></span>
                            </button>
                            <?php if ($isRequest): ?>
                                <p class="small text-muted mt-2 mb-0"><?php echo $e($t('MR_REQUEST_NOTE', 'The hotel confirms each booking by e-mail.')); ?></p>
                            <?php endif; ?>
                            <?php echo ViewHelper::recaptchaFields($recaptchaKey ?? ''); ?>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        </div>
    </div>
    <?php $myPage->renderWidgets('main_after'); ?>
</section>
