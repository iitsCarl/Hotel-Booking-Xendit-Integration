<?php

use DevCarl\Common\Utils\HtmlUtils;

/*
 * Amounts of a booking being edited (module=booking&view=edit), rendered in
 * the page and again by the mr_booking_edit XHR after each change.
 *
 * Returns a function (evaluation, stored booking or null, RatesFormat,
 * text function) => HTML.
 */
return static function (array $evaluation, ?array $booking, $format, callable $text): string {
    $e = static function ($value) {
        return HtmlUtils::escape((string) $value);
    };
    $priced = $evaluation['priced'];
    $row = static function (string $label, string $value, string $class = '') use ($e) {
        return '<div class="mr-edit-sum__row' . ($class !== '' ? ' ' . $class : '') . '"><span>' . $e($label) . '</span><span>' . $e($value) . '</span></div>';
    };
    $rooms = count($priced['rooms']);

    $html = $row(
        sprintf($text('MR_EDIT_SUM_ROOMS', 'Rooms (%1$d) · %2$s'), $rooms, sprintf($priced['nights'] > 1 ? $text('MR_NIGHTS', '%d nights') : $text('MR_NIGHT', '%d night'), $priced['nights'])),
        $format->cents($priced['room_amount'])
    );
    if ($priced['extras_amount'] > 0 || $priced['services'] !== []) {
        $html .= $row($text('MR_SERVICES', 'Services'), $format->cents($priced['extras_amount']));
    }
    if ($priced['activities_amount'] > 0 || $priced['activities'] !== []) {
        $html .= $row($text('MR_ACTIVITIES', 'Activities'), $format->cents($priced['activities_amount']));
    }
    if ($priced['discount'] > 0) {
        $html .= $row($text('MR_DISCOUNT_LABEL', 'Discount'), '−' . $format->cents($priced['discount']), 'is-discount');
    }
    foreach ($priced['taxes'] as $line) {
        if (!$line['tax']->isIncluded()) {
            $html .= $row($line['tax']->name, $format->cents($line['amount']));
        }
    }
    $html .= $row($text('MR_TOTAL', 'Total'), $format->cents($priced['total']), 'is-total');
    if ($priced['vat_amount'] > 0) {
        $html .= $row($text('MR_INCLUDING_VAT', 'including VAT'), $format->cents($priced['vat_amount']), 'is-muted');
    }

    if ($booking !== null) {
        $before = (int) round((float) $booking['total'] * 100);
        $paid = (int) round((float) $booking['paid'] * 100);
        if ($before !== $priced['total']) {
            $difference = $priced['total'] - $before;
            $html .= $row(
                sprintf($text('MR_EDIT_BEFORE', 'Before: %s'), $format->cents($before)),
                ($difference > 0 ? '+' : '−') . $format->cents(abs($difference)),
                'is-muted is-change'
            );
        }
        $html .= '<hr class="my-2">' . $row($text('MR_AMOUNT_PAID_LABEL', 'Paid'), $format->cents($paid));
        if ($paid > $priced['total']) {
            $html .= $row($text('MR_OVERPAID', 'Overpaid, to refund'), $format->cents($paid - $priced['total']), 'is-overpaid');
        } else {
            $html .= $row($text('MR_BALANCE', 'Balance'), $format->cents($priced['total'] - $paid), 'is-balance');
        }
    }

    return $html;
};
