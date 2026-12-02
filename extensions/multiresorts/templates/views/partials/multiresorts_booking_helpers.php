<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/*
 * Helpers of the booking page and of its parts rendered again when the guest
 * changes the services (see ExtrasXhr).
 */
$t = static function (string $key, string $fallback): string {
    return ViewHelper::text($key, $fallback);
};
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
// "2 adults, 1 child (5 years)".
$guestsText = static function (int $adults, array $ages) use ($t): string {
    $text = sprintf($adults > 1 ? $t('MR_N_ADULTS', '%d adults') : $t('MR_N_ADULT', '%d adult'), $adults);
    if ($ages !== []) {
        $text .= ', ' . sprintf(count($ages) > 1 ? $t('MR_N_CHILDREN', '%d children') : $t('MR_N_CHILD', '%d child'), count($ages))
            . ' (' . sprintf($t('MR_AGES', '%s years'), implode(', ', $ages)) . ')';
    }

    return $text;
};
$mealText = static function (string $mealPlan) use ($t): string {
    return $mealPlan !== '' && $mealPlan !== 'none' ? $t('MR_MEAL_' . strtoupper($mealPlan), $mealPlan) : '';
};
// An offer and its meals, without saying the same twice ("Breakfast included · Breakfast included").
$offerText = static function (string $title, string $mealPlan) use ($mealText): string {
    $meal = $mealText($mealPlan);
    if ($meal === '' || mb_strtolower(trim($meal)) === mb_strtolower(trim($title))) {
        return $title;
    }

    return implode(' · ', array_filter([$title, $meal], 'strlen'));
};
$methodIcons = [
    PaymentMethod::ARRIVAL => 'fa-hotel',
    PaymentMethod::STRIPE => 'fa-credit-card',
    PaymentMethod::PAYPAL => 'fa-wallet',
    PaymentMethod::XENDIT => 'fa-building-columns',
    PaymentMethod::TRANSFER => 'fa-building-columns',
    PaymentMethod::CHECK => 'fa-money-check-pen'
];
