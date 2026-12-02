<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Account\GuestBookings;
use DevCarl\Extensions\Multiresorts\Account\OwnerApplication;
use DevCarl\Extensions\Multiresorts\Booking\CustomerDetails;
use DevCarl\Extensions\Multiresorts\Booking\SelectionSummary;
use DevCarl\Extensions\Multiresorts\Controllers\BookingController;
use DevCarl\Extensions\Multiresorts\Payments\PaymentService;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Customer area of the "My account" page: the bookings of the customer and
 * their details. A theme may replace this file.
 *
 * @var array<string,mixed> $account See AccountSection::render().
 */
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
$t = static function (string $key, string $fallback): string {
    return ViewHelper::text($key, $fallback);
};
// Where to book a stay: the rooms of the hotel when the site has one.
$stayLabel = $account['stayLink']['hotel'] !== ''
    ? sprintf($t('MR_BOOK_STAY_AT', 'Book a stay at %s'), $account['stayLink']['hotel'])
    : $t('MR_FIND_HOTEL', 'Find a hotel');
$profile = $account['profile'];
/** @var CustomerDetails $details */
$details = $account['details'];
$upcoming = $account['bookings']['upcoming'];
$past = $account['bookings']['past'];
$tabUrl = static function (string $tab) use ($account): string {
    return $account['pagePath'] . '?tab=' . $tab;
};
$states = [
    GuestBookings::CONFIRMED => ['success', $t('MR_STATE_CONFIRMED', 'Confirmed')],
    GuestBookings::PENDING => ['info', $t('MR_STATE_PENDING', 'Request sent')],
    GuestBookings::AWAITING => ['warning', $t('MR_STATE_AWAITING', 'Awaiting payment')],
    GuestBookings::CANCELLED => ['muted', $t('MR_STATE_CANCELLED', 'Cancelled')],
    GuestBookings::STAYED => ['muted', $t('MR_STATE_STAYED', 'Completed')]
];
$card = static function (array $booking) use ($account, $states, $e, $t): void {
    $hotel = $account['hotels'][(int) $booking['id_hotel']] ?? null;
    $state = GuestBookings::state($booking, $account['today']);
    [$tone, $label] = $states[$state];
    $link = $account['bookingPath'] !== '' ? $account['bookingPath'] . '?' . http_build_query(['ref' => $booking['reference'], 'key' => $booking['token'], 'from' => BookingController::FROM_ACCOUNT]) : '';
    $image = $hotel !== null ? $hotel->getMainImage('small') : ['path' => ''];
    $nights = (int) $booking['nights'];
    $rooms = (int) $booking['rooms'];
    $balance = GuestBookings::balance($booking);
    $stay = implode(' · ', array_filter([
        // Activities booked alone have no night.
        $rooms > 0 ? sprintf($nights > 1 ? $t('MR_N_NIGHTS', '%d nights') : $t('MR_N_NIGHT', '%d night'), $nights) : '',
        $rooms > 0 ? sprintf($rooms > 1 ? $t('MR_N_ROOMS', '%d rooms') : $t('MR_N_ROOM', '%d room'), $rooms) : '',
        SelectionSummary::guests((int) $booking['adults'], (int) $booking['children'])
    ])); ?>
    <article class="mr-account-booking is-<?php echo $e($state); ?>">
        <a class="mr-account-booking__media" href="<?php echo HtmlUtils::url($link); ?>" tabindex="-1" aria-hidden="true">
            <?php if ($image['path'] !== ''): ?>
                <img src="<?php echo HtmlUtils::url($image['path']); ?>" alt="" loading="lazy" decoding="async">
            <?php else: ?>
                <span class="mr-account-booking__placeholder"><i class="fa-light fa-hotel" aria-hidden="true"></i></span>
            <?php endif; ?>
        </a>
        <div class="mr-account-booking__body">
            <p class="mr-account-booking__meta">
                <span class="mr-state mr-state--<?php echo $tone; ?>"><?php echo $e($label); ?></span>
                <span class="mr-account-booking__reference"><?php echo $e($booking['reference']); ?></span>
            </p>
            <h4 class="mr-account-booking__title"><a href="<?php echo HtmlUtils::url($link); ?>"><?php echo $e($hotel !== null ? $hotel->title : $booking['reference']); ?></a></h4>
            <p class="mr-account-booking__dates">
                <i class="fa-light fa-calendar-days" aria-hidden="true"></i>
                <?php echo $e(ViewHelper::date(gmdate('Y-m-d', (int) $booking['arrival']), 'EEE d MMM') . ' → ' . ViewHelper::date(gmdate('Y-m-d', (int) $booking['departure']), 'EEE d MMM y')); ?>
            </p>
            <p class="mr-account-booking__stay"><?php echo $e($stay); ?></p>
        </div>
        <div class="mr-account-booking__side">
            <p class="mr-account-booking__total"><?php echo ViewHelper::cents(PaymentService::cents($booking['total'])); ?></p>
            <?php if ($balance > 0 && $state === GuestBookings::AWAITING): ?>
                <p class="mr-account-booking__balance is-due"><?php echo $e(sprintf($t('MR_BALANCE_DUE', 'Left to pay: %s'), strip_tags(ViewHelper::cents($balance)))); ?></p>
            <?php elseif ($balance > 0 && $state === GuestBookings::CONFIRMED): ?>
                <p class="mr-account-booking__balance"><?php echo $e(sprintf($t('MR_BALANCE_AT_HOTEL', 'Left to pay at the hotel: %s'), strip_tags(ViewHelper::cents($balance)))); ?></p>
            <?php endif; ?>
            <?php if ($link !== ''): ?>
                <a class="btn btn-primary btn-sm" href="<?php echo HtmlUtils::url($link); ?>"><?php echo $e($t('MR_SEE_BOOKING', 'See the booking')); ?></a>
            <?php endif; ?>
        </div>
    </article>
    <?php
};
?>
<div class="mr-account">
    <div class="mr-account__head">
        <h2 class="mr-account__hello"><?php echo $e(sprintf($t('MR_ACCOUNT_HELLO', 'Hello %s'), $profile['firstname'] !== '' ? $profile['firstname'] : $profile['email'])); ?></h2>
        <?php if ($account['adminUrl'] !== ''): ?>
            <a class="mr-account__admin" href="<?php echo HtmlUtils::url($account['adminUrl']); ?>"><i class="fa-light fa-hotel" aria-hidden="true"></i> <?php echo $e($t('MR_MANAGE_HOTELS', 'Manage my properties')); ?></a>
        <?php endif; ?>
    </div>

    <nav class="mr-account__tabs" aria-label="<?php echo $e($t('MR_MY_ACCOUNT', 'My account')); ?>">
        <a href="<?php echo HtmlUtils::url($tabUrl('bookings')); ?>"<?php echo $account['tab'] === 'bookings' ? ' class="is-active" aria-current="page"' : ''; ?>>
            <i class="fa-light fa-suitcase-rolling" aria-hidden="true"></i> <?php echo $e($t('MR_MY_BOOKINGS', 'My bookings')); ?>
            <?php if ($upcoming): ?><span class="mr-account__count"><?php echo count($upcoming); ?></span><?php endif; ?>
        </a>
        <a href="<?php echo HtmlUtils::url($tabUrl('details')); ?>"<?php echo $account['tab'] === 'details' ? ' class="is-active" aria-current="page"' : ''; ?>>
            <i class="fa-light fa-user" aria-hidden="true"></i> <?php echo $e($t('MR_MY_DETAILS', 'My details')); ?>
        </a>
        <?php if ($account['owner']['tab']): ?>
            <a href="<?php echo HtmlUtils::url($tabUrl('owner')); ?>"<?php echo $account['tab'] === 'owner' ? ' class="is-active" aria-current="page"' : ''; ?>>
                <i class="fa-light fa-hotel" aria-hidden="true"></i> <?php echo $e($t('MR_OWNER_TAB', 'List my property')); ?>
            </a>
        <?php endif; ?>
    </nav>

    <?php if ($account['notice'] !== ''): ?>
        <div class="alert alert-<?php echo in_array($account['notice'], ['MR_DETAILS_SAVED', 'MR_OWNER_SENT'], true) ? 'success' : 'danger'; ?>" role="status"><?php echo $e($t($account['notice'], $account['notice'])); ?></div>
    <?php endif; ?>

    <?php if ($account['tab'] === 'bookings'): ?>
        <?php if (!$upcoming && !$past): ?>
            <div class="mr-account__empty">
                <p><?php echo $e($t('MR_NO_BOOKING_YET', 'You have no booking yet.')); ?></p>
                <?php if ($account['stayLink']['path'] !== ''): ?>
                    <a class="btn btn-primary" href="<?php echo HtmlUtils::url($account['stayLink']['path']); ?>"><?php echo $e($stayLabel); ?></a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <section class="mr-account__section">
                <h3 class="mr-account__title"><?php echo $e($t('MR_UPCOMING_STAYS', 'Upcoming stays')); ?></h3>
                <?php if ($upcoming): ?>
                    <?php foreach ($upcoming as $booking) {
                        $card($booking);
                    } ?>
                <?php else: ?>
                    <p class="mr-account__none">
                        <?php echo $e($t('MR_NO_UPCOMING_STAY', 'No stay to come.')); ?>
                        <?php if ($account['stayLink']['path'] !== ''): ?>
                            <a href="<?php echo HtmlUtils::url($account['stayLink']['path']); ?>"><?php echo $e($stayLabel); ?></a>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </section>
            <?php if ($past): ?>
                <section class="mr-account__section">
                    <h3 class="mr-account__title"><?php echo $e($t('MR_PAST_STAYS', 'Past and cancelled')); ?></h3>
                    <?php foreach ($past as $booking) {
                        $card($booking);
                    } ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
        <p class="mr-account__hint"><i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo $e(sprintf($t('MR_ACCOUNT_BOOKINGS_NOTICE', 'The bookings made with %s appear here, even those made before you created your account.'), $profile['email'])); ?></p>
    <?php elseif ($account['tab'] === 'owner'):
        $owner = $account['owner'];
        $latest = $owner['latest'];
        /** @var OwnerApplication $ownerForm */
        $ownerForm = $owner['form']; ?>
        <?php if ($latest !== null && $latest['status'] === OwnerApplication::PENDING): ?>
            <div class="alert alert-info" role="status"><i class="fa-light fa-hourglass-half" aria-hidden="true"></i> <?php echo $e(sprintf($t('MR_OWNER_PENDING', 'Your application for %s is being examined. We will answer you by e-mail.'), $latest['hotel_name'])); ?></div>
        <?php elseif ($latest !== null && $latest['status'] === OwnerApplication::APPROVED): ?>
            <div class="alert alert-success" role="status">
                <?php echo $e(sprintf($t('MR_OWNER_APPROVED_NOTE', 'Your application for %s is accepted: log in to the administration to complete your property.'), $latest['hotel_name'])); ?>
                <a class="alert-link" href="<?php echo HtmlUtils::url(rtrim(DOCBASE, '/') . '/' . PMS_ADMIN_FOLDER . '/'); ?>"><?php echo $e($t('MR_MANAGE_HOTELS', 'Manage my properties')); ?></a>
            </div>
        <?php elseif ($latest !== null && $latest['status'] === OwnerApplication::DECLINED): ?>
            <div class="alert alert-secondary" role="status"><?php echo $e(sprintf($t('MR_OWNER_DECLINED_NOTE', 'Your last application (%s) was not accepted. You can send a new one.'), $latest['hotel_name'])); ?></div>
        <?php endif; ?>
        <?php if ($owner['canApply']): ?>
            <form method="post" action="<?php echo HtmlUtils::url($owner['url']); ?>" class="mr-panel mr-account__form mr-owner-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo $e($account['csrf']); ?>">
                <input type="hidden" name="back" value="<?php echo $e($account['pagePath']); ?>">
                <input type="hidden" name="lang" value="<?php echo (int) PMS_LANG_ID; ?>">
                <p class="text-muted"><?php echo $e($t('MR_OWNER_INTRO', 'You run a hotel, a resort or guest rooms? Tell us about it.')); ?></p>
                <div class="row g-3">
                    <?php foreach ([
                        ['hotel_name', 'MR_OWNER_HOTEL_NAME', 'Name of the property', 'organization', 'text', 'col-12'],
                        ['city', 'MR_CITY', 'City', 'address-level2', 'text', 'col-sm-6'],
                        ['country', 'MR_COUNTRY', 'Country', 'country-name', 'text', 'col-sm-6'],
                        ['phone', 'MR_PHONE', 'Phone', 'tel', 'tel', 'col-sm-6'],
                        ['rooms', 'MR_OWNER_ROOMS', 'Number of rooms', 'off', 'number', 'col-sm-6'],
                        ['website', 'MR_WEBSITE', 'Website', 'url', 'text', 'col-12']
                    ] as [$field, $labelKey, $labelFallback, $autocomplete, $type, $col]):
                        $required = in_array($field, OwnerApplication::REQUIRED, true);
                        $error = $ownerForm->errors[$field] ?? ''; ?>
                        <div class="<?php echo $col; ?>">
                            <label class="form-label" for="mr-owner-<?php echo $field; ?>"><?php echo $e($t($labelKey, $labelFallback)); ?><?php echo $required ? ' <span class="text-danger" aria-hidden="true">*</span>' : ''; ?></label>
                            <input type="<?php echo $type; ?>" class="form-control<?php echo $error !== '' ? ' is-invalid' : ''; ?>" id="mr-owner-<?php echo $field; ?>" name="<?php echo $field; ?>"
                                   value="<?php echo $e($ownerForm->values[$field]); ?>" maxlength="<?php echo OwnerApplication::FIELDS[$field]; ?>" autocomplete="<?php echo $autocomplete; ?>"<?php echo $type === 'number' ? ' min="1" step="1"' : ''; ?><?php echo $required ? ' required' : ''; ?>>
                            <?php if ($error !== ''): ?>
                                <div class="invalid-feedback"><?php echo $e($t($error, $error)); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="col-12">
                        <label class="form-label" for="mr-owner-message"><?php echo $e($t('MR_OWNER_MESSAGE', 'A few words about it')); ?></label>
                        <textarea class="form-control" id="mr-owner-message" name="message" rows="4" maxlength="<?php echo OwnerApplication::FIELDS['message']; ?>"><?php echo $e($ownerForm->values['message']); ?></textarea>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary mt-4"><?php echo $e($t('MR_OWNER_SEND', 'Send my application')); ?></button>
            </form>
        <?php endif; ?>
    <?php else: ?>
        <form method="post" action="<?php echo HtmlUtils::url($account['saveUrl']); ?>" class="mr-panel mr-account__form" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo $e($account['csrf']); ?>">
            <input type="hidden" name="back" value="<?php echo $e($account['pagePath']); ?>">
            <p class="text-muted"><?php echo $e($t('MR_DETAILS_NOTICE', 'They fill in your next bookings.')); ?></p>
            <div class="row g-3">
                <?php foreach ([
                    ['firstname', 'MR_FIRSTNAME', 'First name', 'given-name', 'text', 'col-sm-6', true],
                    ['lastname', 'MR_LASTNAME', 'Last name', 'family-name', 'text', 'col-sm-6', true],
                    ['phone', 'MR_PHONE', 'Phone', 'tel', 'tel', 'col-sm-6', false],
                    ['company', 'MR_COMPANY', 'Company', 'organization', 'text', 'col-sm-6', false],
                    ['address', 'MR_ADDRESS', 'Address', 'street-address', 'text', 'col-12', false],
                    ['postcode', 'MR_POSTCODE', 'Postcode', 'postal-code', 'text', 'col-sm-4', false],
                    ['city', 'MR_CITY', 'City', 'address-level2', 'text', 'col-sm-8', false],
                    ['country', 'MR_COUNTRY', 'Country', 'country-name', 'text', 'col-12', false]
                ] as [$field, $labelKey, $labelFallback, $autocomplete, $type, $col, $required]):
                    $error = $details->errors[$field] ?? ''; ?>
                    <div class="<?php echo $col; ?>">
                        <label class="form-label" for="mr-account-<?php echo $field; ?>"><?php echo $e($t($labelKey, $labelFallback)); ?><?php echo $required ? ' <span class="text-danger" aria-hidden="true">*</span>' : ''; ?></label>
                        <input type="<?php echo $type; ?>" class="form-control<?php echo $error !== '' ? ' is-invalid' : ''; ?>" id="mr-account-<?php echo $field; ?>" name="<?php echo $field; ?>"
                               value="<?php echo $e($details->values[$field]); ?>" maxlength="<?php echo CustomerDetails::FIELDS[$field]; ?>" autocomplete="<?php echo $autocomplete; ?>"<?php echo $required ? ' required' : ''; ?>>
                        <?php if ($error !== ''): ?>
                            <div class="invalid-feedback"><?php echo $e($t($error, $error)); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <div class="col-12">
                    <label class="form-label" for="mr-account-email"><?php echo $e($t('MR_EMAIL', 'E-mail')); ?></label>
                    <input type="email" class="form-control" id="mr-account-email" value="<?php echo $e($profile['email']); ?>" readonly aria-describedby="mr-account-email-help">
                    <div id="mr-account-email-help" class="form-text"><?php echo $e($t('MR_EMAIL_LOCKED', 'Your e-mail address identifies your account and your bookings: it is not changed here.')); ?></div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary mt-4"><?php echo $e($t('MR_SAVE', 'Save')); ?></button>
        </form>
    <?php endif; ?>
</div>
