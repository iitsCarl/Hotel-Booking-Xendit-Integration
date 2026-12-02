<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\CustomerDetails;
use DevCarl\Extensions\Multiresorts\Booking\SelectionSummary;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * A stay that cannot be booked on a hotel page: the nearest dates that can,
 * the other hotels for the same dates, and the request to the hotel. A theme
 * may replace this file.
 *
 * @var array{alternatives:array,hotelsPath:string,requests:bool} $unavailable
 * @var array{sent:string,error:string,details:CustomerDetails,csrf:string} $fullRequest
 * @var \DevCarl\Extensions\Multiresorts\Booking\SearchRequest $search
 * @var \DevCarl\Extensions\Multiresorts\Models\Hotel $hotel
 */
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
$t = [ViewHelper::class, 'text'];
$details = $fullRequest['details'];
$party = SelectionSummary::guests($search->adults, count($search->childrenAges));
$nightsText = static function (int $nights) use ($t): string {
    return sprintf($nights > 1 ? $t('MR_N_NIGHTS', '%d nights') : $t('MR_N_NIGHT', '%d night'), $nights);
};
$fieldError = static function (string $field) use ($details, $e, $t): string {
    return isset($details->errors[$field]) ? '<div class="invalid-feedback">' . $e($t($details->errors[$field], $details->errors[$field])) . '</div>' : '';
};
$invalid = static function (string $field) use ($details): string {
    return isset($details->errors[$field]) ? ' is-invalid' : '';
};
?>
<section class="mr-full" id="mr-full" aria-labelledby="mr-full-title">
    <h3 class="mr-full__title" id="mr-full-title"><i class="fa-light fa-calendar-xmark" aria-hidden="true"></i> <?php echo $e($t('MR_FULL_TITLE', 'No room is available for these dates')); ?></h3>

    <?php if ($unavailable['alternatives'] !== []): ?>
        <p class="mr-full__lead"><?php echo $e(sprintf($t('MR_FULL_NEAR', 'Available near your dates, for %s:'), $nightsText($search->nights()) . ' · ' . $party)); ?></p>
        <ul class="mr-full__dates nostyle">
            <?php foreach ($unavailable['alternatives'] as $alternative):
                $stay = $alternative['search']; ?>
                <li>
                    <a href="<?php echo HtmlUtils::url($hotel->path . '?' . $stay->queryString() . '#rooms'); ?>">
                        <strong><?php echo $e(ViewHelper::date($stay->arrival, 'EEE d MMM') . ' → ' . ViewHelper::date($stay->departure, 'EEE d MMM')); ?></strong>
                        <span class="mr-full__price"><?php echo ViewHelper::cents((int) $alternative['total']); ?></span>
                        <small><?php echo $e(sprintf($t('MR_FOR_STAY_ROOMS', 'for %1$s, %2$s'), $nightsText($stay->nights()), sprintf((int) $alternative['rooms'] > 1 ? $t('MR_N_ROOMS', '%d rooms') : $t('MR_N_ROOM', '%d room'), (int) $alternative['rooms']))); ?></small>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($unavailable['hotelsPath'] !== ''): ?>
        <p class="mr-full__other"><a href="<?php echo HtmlUtils::url($unavailable['hotelsPath']); ?>"><i class="fa-light fa-hotel" aria-hidden="true"></i> <?php echo $e($t('MR_FULL_OTHER_HOTELS', 'See the other hotels available on these dates')); ?></a></p>
    <?php endif; ?>

    <?php if ($fullRequest['error'] !== ''): ?>
        <div class="alert alert-danger" role="alert"><?php echo $e($t($fullRequest['error'], $fullRequest['error'])); ?></div>
    <?php endif; ?>

    <?php if ($unavailable['requests']): ?>
        <?php if ($fullRequest['sent'] !== ''): ?>
            <div class="alert alert-success mr-full__sent" role="status"><i class="fa-light fa-paper-plane" aria-hidden="true"></i> <?php echo $e(sprintf($t('MR_FULL_REQUEST_SENT', 'Your request has been sent to the hotel. It will answer you by e-mail at %s.'), $fullRequest['sent'])); ?></div>
        <?php else: ?>
            <details class="mr-full__request"<?php echo $details->errors !== [] ? ' open' : ''; ?>>
                <summary><i class="fa-light fa-paper-plane" aria-hidden="true"></i> <?php echo $e($t('MR_FULL_REQUEST_TITLE', 'Ask the hotel')); ?></summary>
                <form method="post" action="<?php echo HtmlUtils::url($hotel->path); ?>" class="mr-full__form" novalidate<?php echo ViewHelper::recaptchaAttributes($recaptchaKey ?? '', 'availability_request'); ?>>
                    <input type="hidden" name="csrf_token" value="<?php echo $e($fullRequest['csrf']); ?>">
                    <input type="hidden" name="arrival" value="<?php echo $e($search->arrival); ?>">
                    <input type="hidden" name="departure" value="<?php echo $e($search->departure); ?>">
                    <input type="hidden" name="adults" value="<?php echo (int) $search->adults; ?>">
                    <input type="hidden" name="children" value="<?php echo count($search->childrenAges); ?>">
                    <?php foreach ($search->childrenAges as $age): ?>
                        <input type="hidden" name="ages[]" value="<?php echo (int) $age; ?>">
                    <?php endforeach; ?>
                    <div class="mr-hp" aria-hidden="true">
                        <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                    </div>
                    <?php require UrlUtils::getFromTemplate('views/partials/multiresorts_demo_notice.php', false); ?>
                    <p class="mr-full__intro"><?php echo $e($t('MR_FULL_REQUEST_INTRO', 'Your dates are set? Send your request: the hotel answers you by e-mail if a room frees up or can be arranged. Nothing is booked or paid now.')); ?></p>
                    <p class="mr-full__stay"><i class="fa-light fa-calendar-days" aria-hidden="true"></i> <?php echo $e(ViewHelper::date($search->arrival, 'EEE d MMM') . ' → ' . ViewHelper::date($search->departure, 'EEE d MMM y') . ' · ' . $nightsText($search->nights()) . ' · ' . $party); ?></p>
                    <div class="row g-3">
                        <?php foreach ([
                            ['firstname', 'MR_FIRSTNAME', 'First name', 'given-name', 'text', 'col-sm-6'],
                            ['lastname', 'MR_LASTNAME', 'Last name', 'family-name', 'text', 'col-sm-6'],
                            ['email', 'MR_EMAIL', 'E-mail', 'email', 'email', 'col-sm-6'],
                            ['phone', 'MR_PHONE', 'Phone', 'tel', 'tel', 'col-sm-6']
                        ] as [$field, $labelKey, $labelFallback, $autocomplete, $type, $col]): ?>
                            <div class="<?php echo $col; ?>">
                                <label class="form-label" for="mr-full-<?php echo $field; ?>"><?php echo $e($t($labelKey, $labelFallback)); ?> <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="<?php echo $type; ?>" class="form-control<?php echo $invalid($field); ?>" id="mr-full-<?php echo $field; ?>" name="<?php echo $field; ?>" value="<?php echo $e($details->values[$field]); ?>" maxlength="<?php echo CustomerDetails::FIELDS[$field]; ?>" autocomplete="<?php echo $autocomplete; ?>" required>
                                <?php echo $fieldError($field); ?>
                            </div>
                        <?php endforeach; ?>
                        <div class="col-12">
                            <label class="form-label" for="mr-full-comments"><?php echo $e($t('MR_COMMENTS', 'Special requests')); ?></label>
                            <textarea class="form-control" id="mr-full-comments" name="comments" rows="3" maxlength="<?php echo CustomerDetails::FIELDS['comments']; ?>"><?php echo $e($details->values['comments']); ?></textarea>
                        </div>
                    </div>
                    <div class="form-check mt-3">
                        <input class="form-check-input<?php echo $invalid('consent'); ?>" type="checkbox" name="consent" id="mr-full-consent" value="1"<?php echo $details->consent ? ' checked' : ''; ?> required>
                        <label class="form-check-label" for="mr-full-consent"><?php echo $e($t('MR_FULL_REQUEST_CONSENT', 'I agree that the hotel uses my details to answer this request.')); ?></label>
                        <?php echo $fieldError('consent'); ?>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3"><?php echo $e($t('MR_FULL_REQUEST_SEND', 'Send my request')); ?></button>
                    <?php echo ViewHelper::recaptchaFields($recaptchaKey ?? ''); ?>
                </form>
            </details>
        <?php endif; ?>
    <?php endif; ?>
</section>
