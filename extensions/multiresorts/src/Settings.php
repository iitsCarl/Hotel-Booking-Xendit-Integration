<?php

namespace DevCarl\Extensions\Multiresorts;

use DevCarl\Common\Core\Extensions\SettingsSchema;
use DevCarl\Common\Services\OptionStore;
use DevCarl\Extensions\Multiresorts\Maps\MapConfig;
use DevCarl\Extensions\Multiresorts\Pricing\StandardTerms;
use DevCarl\Extensions\Multiresorts\Payments\PaymentConfig;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;

/**
 * Settings of the extension (Extensions > Panda Multi Resorts > Settings),
 * and the values set on a hotel that replace them. Both are kept in pm_option:
 * one option per setting, and one option "hotel.{id}" per hotel.
 */
final class Settings
{
    public const SCOPE = 'multiresorts';

    /** @var array<string,array>|null Values of the request. */
    private static $values;

    /**
     * Free cancellation of the standard rate: none, or a number of days before arrival.
     *
     * @return array<string,string>
     */
    public static function cancellationOptions(): array
    {
        return StandardTerms::options('[MR_STANDARD_CANCELLATION_NONE]', static function (int $days): string {
            return '[MR_CANCEL_DAYS_' . $days . ']';
        });
    }

    /**
     * Tabs and fields declared to DevCarl CMS.
     */
    public static function tabs(): array
    {
        $onlineOrDeferred = [PaymentMethod::STRIPE, PaymentMethod::PAYPAL, PaymentMethod::XENDIT, PaymentMethod::TRANSFER, PaymentMethod::CHECK];

        $tabs = [
            'payment' => ['label' => '[MR_SETTINGS_PAYMENT]', 'icon' => 'credit-card', 'fields' => [
                'methods' => [
                    'type' => 'checkboxes',
                    'label' => '[MR_PAYMENT_METHODS]',
                    'notice' => '[MR_PAYMENT_METHODS_NOTICE]',
                    'options' => [
                        PaymentMethod::ARRIVAL => '[MR_METHOD_ARRIVAL]',
                        PaymentMethod::STRIPE => '[MR_METHOD_STRIPE]',
                        PaymentMethod::PAYPAL => '[MR_METHOD_PAYPAL]',
                        PaymentMethod::XENDIT => '[MR_METHOD_XENDIT]',
                        PaymentMethod::TRANSFER => '[MR_METHOD_TRANSFER]',
                        PaymentMethod::CHECK => '[MR_METHOD_CHECK]'
                    ],
                    'default' => [PaymentMethod::ARRIVAL],
                    'required' => true
                ],
                'prepayment_heading' => ['type' => 'heading', 'label' => '[MR_PREPAYMENT]', 'notice' => '[MR_PREPAYMENT_NOTICE]', 'show_if' => ['field' => 'methods', 'value' => $onlineOrDeferred]],
                'prepayment' => [
                    'type' => 'select',
                    'label' => '[MR_PREPAYMENT_ASKED]',
                    'options' => [
                        PaymentConfig::FULL => '[MR_PREPAYMENT_FULL]',
                        PaymentConfig::PERCENT => '[MR_PREPAYMENT_PERCENT]',
                        PaymentConfig::FIRST_NIGHT => '[MR_PREPAYMENT_FIRST_NIGHT]',
                        PaymentConfig::FIXED => '[MR_PREPAYMENT_FIXED]'
                    ],
                    'default' => PaymentConfig::PERCENT,
                    'required' => true,
                    'show_if' => ['field' => 'methods', 'value' => $onlineOrDeferred]
                ],
                'prepayment_rate' => ['type' => 'number', 'label' => '[MR_PREPAYMENT_RATE]', 'min' => 1, 'max' => 100, 'default' => 30, 'suffix' => '%', 'required' => true, 'show_if' => ['field' => 'prepayment', 'value' => PaymentConfig::PERCENT]],
                'prepayment_amount' => ['type' => 'number', 'label' => '[MR_PREPAYMENT_AMOUNT]', 'min' => 1, 'step' => 0.01, 'default' => 100.0, 'suffix' => '{currency}', 'required' => true, 'show_if' => ['field' => 'prepayment', 'value' => PaymentConfig::FIXED]],
                'prepayment_threshold' => ['type' => 'number', 'label' => '[MR_PREPAYMENT_THRESHOLD]', 'notice' => '[MR_PREPAYMENT_THRESHOLD_NOTICE]', 'min' => 0, 'step' => 0.01, 'default' => 0.0, 'suffix' => '{currency}', 'show_if' => ['field' => 'prepayment', 'value' => [PaymentConfig::PERCENT, PaymentConfig::FIRST_NIGHT, PaymentConfig::FIXED]]],
                'hold_minutes' => ['type' => 'number', 'label' => '[MR_HOLD_MINUTES]', 'notice' => '[MR_HOLD_MINUTES_NOTICE]', 'min' => 30, 'max' => 1440, 'default' => 30, 'suffix' => 'min', 'required' => true, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::ONLINE]],
                'payment_days' => ['type' => 'number', 'label' => '[MR_PAYMENT_DAYS]', 'notice' => '[MR_PAYMENT_DAYS_NOTICE]', 'min' => 0, 'max' => 60, 'default' => 7, 'suffix' => '[MR_DAYS]', 'show_if' => ['field' => 'methods', 'value' => $onlineOrDeferred]],
                'payment_reminders' => ['type' => 'toggle', 'label' => '[MR_PAYMENT_REMINDERS]', 'notice' => '[MR_PAYMENT_REMINDERS_NOTICE]', 'default' => true, 'show_if' => ['field' => 'methods', 'value' => $onlineOrDeferred]],

                'transfer_heading' => ['type' => 'heading', 'label' => '[MR_METHOD_TRANSFER]', 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::TRANSFER]],
                'transfer_details' => ['type' => 'textarea', 'label' => '[MR_TRANSFER_DETAILS]', 'notice' => '[MR_TRANSFER_DETAILS_NOTICE]', 'maxlength' => 1000, 'required' => true, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::TRANSFER]],
                'check_heading' => ['type' => 'heading', 'label' => '[MR_METHOD_CHECK]', 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::CHECK]],
                'check_details' => ['type' => 'textarea', 'label' => '[MR_CHECK_DETAILS]', 'notice' => '[MR_CHECK_DETAILS_NOTICE]', 'maxlength' => 1000, 'required' => true, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::CHECK]],

                'stripe_heading' => ['type' => 'heading', 'label' => 'Stripe', 'notice' => '[MR_STRIPE_NOTICE]', 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::STRIPE]],
                'stripe_public_key' => ['type' => 'text', 'label' => '[MR_STRIPE_PUBLIC_KEY]', 'placeholder' => 'pk_live_…', 'maxlength' => 255, 'required' => true, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::STRIPE]],
                'stripe_secret_key' => ['type' => 'secret', 'label' => '[MR_STRIPE_SECRET_KEY]', 'placeholder' => 'sk_live_…', 'maxlength' => 255, 'required' => true, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::STRIPE]],
                'stripe_webhook_secret' => ['type' => 'secret', 'label' => '[MR_STRIPE_WEBHOOK_SECRET]', 'notice' => '[MR_STRIPE_WEBHOOK_NOTICE]', 'placeholder' => 'whsec_…', 'maxlength' => 255, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::STRIPE]],

                'paypal_heading' => ['type' => 'heading', 'label' => 'PayPal', 'notice' => '[MR_PAYPAL_NOTICE]', 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::PAYPAL]],
                'paypal_client_id' => ['type' => 'text', 'label' => '[MR_PAYPAL_CLIENT_ID]', 'maxlength' => 255, 'required' => true, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::PAYPAL]],
                'paypal_secret' => ['type' => 'secret', 'label' => '[MR_PAYPAL_SECRET]', 'maxlength' => 255, 'required' => true, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::PAYPAL]],
                'paypal_sandbox' => ['type' => 'toggle', 'label' => '[MR_PAYPAL_SANDBOX]', 'notice' => '[MR_PAYPAL_SANDBOX_NOTICE]', 'default' => false, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::PAYPAL]],

                'xendit_heading' => ['type' => 'heading', 'label' => 'Xendit', 'notice' => '[MR_XENDIT_NOTICE]', 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::XENDIT]],
                'xendit_secret_key' => ['type' => 'secret', 'label' => '[MR_XENDIT_SECRET_KEY]', 'placeholder' => 'xnd_development_… or xnd_production_…', 'maxlength' => 255, 'required' => true, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::XENDIT]],
                'xendit_webhook_token' => ['type' => 'secret', 'label' => '[MR_XENDIT_WEBHOOK_TOKEN]', 'notice' => '[MR_XENDIT_WEBHOOK_NOTICE]', 'maxlength' => 255, 'show_if' => ['field' => 'methods', 'value' => PaymentMethod::XENDIT]]
            ]],
            'calendars' => ['label' => '[MR_SETTINGS_CALENDARS]', 'icon' => 'calendar', 'fields' => [
                'ical_interval' => [
                    'type' => 'select',
                    'label' => '[MR_ICAL_INTERVAL]',
                    'notice' => '[MR_ICAL_INTERVAL_NOTICE]',
                    'options' => ['15' => '15 min', '30' => '30 min', '60' => '1 h', '120' => '2 h', '360' => '6 h'],
                    'default' => '30',
                    'required' => true
                ]
            ]],
            'booking' => ['label' => '[MR_SETTINGS_BOOKING]', 'icon' => 'calendar-check', 'fields' => [
                'availability_requests' => ['type' => 'toggle', 'label' => '[MR_AVAILABILITY_REQUESTS]', 'notice' => '[MR_AVAILABILITY_REQUESTS_NOTICE]', 'default' => true],
                'recaptcha' => ['type' => 'toggle', 'label' => '[MR_BOOKING_RECAPTCHA]', 'notice' => '[MR_BOOKING_RECAPTCHA_NOTICE]', 'default' => true],
                'online_cancellation' => ['type' => 'toggle', 'label' => '[MR_ONLINE_CANCELLATION]', 'notice' => '[MR_ONLINE_CANCELLATION_NOTICE]', 'default' => true],
                'standard_cancellation' => [
                    'type' => 'select',
                    'label' => '[MR_STANDARD_CANCELLATION]',
                    'notice' => '[MR_STANDARD_CANCELLATION_NOTICE]',
                    'options' => self::cancellationOptions(),
                    'default' => StandardTerms::NONE
                ]
            ]],
            'reviews' => ['label' => '[MR_SETTINGS_REVIEWS]', 'icon' => 'star', 'fields' => [
                'reviews' => ['type' => 'toggle', 'label' => '[MR_REVIEWS_SETTING]', 'notice' => '[MR_REVIEWS_SETTING_NOTICE]', 'default' => true],
                'review_invitations' => ['type' => 'toggle', 'label' => '[MR_REVIEW_INVITATIONS]', 'notice' => '[MR_REVIEW_INVITATIONS_NOTICE]', 'default' => true]
            ]],
            'accounts' => ['label' => '[MR_SETTINGS_ACCOUNTS]', 'icon' => 'user', 'fields' => [
                'owner_applications' => ['type' => 'toggle', 'label' => '[MR_OWNER_APPLICATIONS]', 'notice' => '[MR_OWNER_APPLICATIONS_NOTICE]', 'default' => false]
            ]],
            'map' => ['label' => '[MR_SETTINGS_MAP]', 'icon' => 'map', 'fields' => [
                'map_lists' => ['type' => 'toggle', 'label' => '[MR_MAP_LISTS]', 'notice' => '[MR_MAP_LISTS_NOTICE]', 'default' => true],
                'map_tiles' => ['type' => 'text', 'label' => '[MR_MAP_TILES]', 'notice' => '[MR_MAP_TILES_NOTICE]', 'placeholder' => MapConfig::OSM_TILES, 'maxlength' => 500],
                'map_credit' => ['type' => 'text', 'label' => '[MR_MAP_CREDIT]', 'notice' => '[MR_MAP_CREDIT_NOTICE]', 'placeholder' => MapConfig::OSM_CREDIT, 'maxlength' => 250]
            ]]
        ];
        if (Edition::isResort()) {
            // One property: no owner applies for one, and there is no list of properties to show on a map. The
            // values read as off.
            unset($tabs['accounts'], $tabs['map']['fields']['map_lists']);
        }

        return $tabs;
    }

    /**
     * Background and credit of the maps, and whether the lists of hotels
     * show a map.
     *
     * @return array{tiles:string,credit:string,creditUrl:string,lists:bool}
     */
    public static function map($db): array
    {
        $values = self::values($db);
        $tiles = MapConfig::tiles((string) ($values['map_tiles'] ?? ''));
        $credit = MapConfig::credit((string) ($values['map_credit'] ?? ''), $tiles);

        return ['tiles' => $tiles, 'credit' => $credit['text'], 'creditUrl' => $credit['url'], 'lists' => !empty($values['map_lists'])];
    }

    /**
     * Minutes between two reads of a platform calendar.
     */
    public static function calendarInterval($db): int
    {
        return max(15, (int) (self::values($db)['ical_interval'] ?? 30));
    }

    /**
     * Values of the extension settings, completed with their defaults.
     *
     * @return array<string,mixed>
     */
    public static function values($db): array
    {
        if (self::$values === null) {
            self::$values = (new SettingsSchema(self::tabs()))->values((new OptionStore($db))->all(self::SCOPE));
        }

        return self::$values;
    }

    /**
     * Values set on a hotel; missing or empty ones inherit from the site.
     *
     * @return array<string,mixed>
     */
    public static function hotel($db, int $hotelId): array
    {
        $values = (new OptionStore($db))->get(self::SCOPE, 'hotel.' . $hotelId, []);

        return is_array($values) ? array_intersect_key($values, array_flip(PaymentConfig::HOTEL_KEYS)) : [];
    }

    /**
     * @param array<string,mixed> $values
     */
    public static function saveHotel($db, int $hotelId, array $values): bool
    {
        $values = array_filter(array_intersect_key($values, array_flip(PaymentConfig::HOTEL_KEYS)), static function ($value) {
            return $value !== null && $value !== '' && $value !== [];
        });

        return (new OptionStore($db))->set(self::SCOPE, 'hotel.' . $hotelId, $values);
    }

    /**
     * Payment settings in force for a hotel.
     */
    public static function payment($db, int $hotelId): PaymentConfig
    {
        return PaymentConfig::resolve(self::values($db), self::hotel($db, $hotelId));
    }

    /**
     * Forget the values read, after a change.
     */
    public static function reset(): void
    {
        self::$values = null;
    }

}
