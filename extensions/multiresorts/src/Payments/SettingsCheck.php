<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

/**
 * Checks of the payment settings that concern several fields: the keys of a
 * Stripe account belong to the same mode (test or live).
 */
final class SettingsCheck
{
    public function __construct($db = null)
    {
    }

    /**
     * Settings validator declared to DevCarl CMS, also used for the hotels.
     *
     * @param array<string,mixed> $values
     * @return array<string,string> Field => "[TEXT_KEY]".
     */
    public function validate(array $values): array
    {
        return self::accounts($values, in_array(PaymentMethod::STRIPE, (array) ($values['methods'] ?? []), true));
    }

    /**
     * @param bool $required Whether the Stripe keys must be given.
     * @return array<string,string>
     */
    public static function accounts(array $values, bool $required): array
    {
        $errors = [];
        $public = trim((string) ($values['stripe_public_key'] ?? ''));
        $secret = trim((string) ($values['stripe_secret_key'] ?? ''));
        $webhook = trim((string) ($values['stripe_webhook_secret'] ?? ''));
        if ($public !== '' || $secret !== '' || $required) {
            if (!preg_match('/^pk_(test|live)_[A-Za-z0-9]{10,}$/', $public, $publicMode)) {
                $errors['stripe_public_key'] = '[MR_STRIPE_KEY_INVALID]';
            }
            if (!preg_match('/^(?:sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', $secret, $secretMode)) {
                $errors['stripe_secret_key'] = '[MR_STRIPE_KEY_INVALID]';
            }
            if ($errors === [] && $publicMode[1] !== $secretMode[1]) {
                $errors['stripe_secret_key'] = '[MR_STRIPE_KEYS_MODES]';
            }
        }
        if ($webhook !== '' && !preg_match('/^whsec_[A-Za-z0-9]{10,}$/', $webhook)) {
            $errors['stripe_webhook_secret'] = '[MR_STRIPE_KEY_INVALID]';
        }

        $client = trim((string) ($values['paypal_client_id'] ?? ''));
        $paypalSecret = trim((string) ($values['paypal_secret'] ?? ''));
        if (($client === '') !== ($paypalSecret === '')) {
            $errors[$client === '' ? 'paypal_client_id' : 'paypal_secret'] = '[MR_PAYPAL_BOTH_KEYS]';
        }

        $xenditSecret = trim((string) ($values['xendit_secret_key'] ?? ''));
        $xenditRequired = in_array(PaymentMethod::XENDIT, (array) ($values['methods'] ?? []), true);
        if ($xenditRequired && $xenditSecret === '') {
            $errors['xendit_secret_key'] = '[MR_XENDIT_KEY_REQUIRED]';
        } elseif ($xenditSecret !== '' && !preg_match('/^xnd_(?:development|production)_[A-Za-z0-9_-]+$/', $xenditSecret)) {
            $errors['xendit_secret_key'] = '[MR_XENDIT_KEY_INVALID]';
        }

        return $errors;
    }
}
