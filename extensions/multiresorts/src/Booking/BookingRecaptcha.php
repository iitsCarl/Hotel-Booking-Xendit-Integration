<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Common\Services\RecaptchaVerifier;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * reCAPTCHA v3 on the booking form and on the request of a guest for a full
 * hotel, with the keys of the site settings (DevCarl CMS) and the setting of
 * the extension that allows it. The page of the form gets a token from Google
 * (public/js/multiresorts.js), the server checks it here.
 *
 * A missing token or a low score is refused: robots send no token. When
 * Google cannot be asked from the server, the form goes through: a booking
 * lost costs more than a robot, which the rate limit and the honeypot of the
 * forms still hold back.
 */
final class BookingRecaptcha
{
    /** Name of the hidden field that carries the token. */
    public const FIELD = 'mr_recaptcha';

    /** Actions given to Google, checked with the token. */
    public const BOOKING = 'booking';
    public const REQUEST = 'availability_request';

    /** Lowest score accepted: the threshold Google advises to start with. */
    public const MIN_SCORE = 0.5;

    /** Text of a refused check. */
    public const ERROR = 'MR_ERROR_RECAPTCHA';

    /**
     * Public key of the site when the forms are checked, else an empty string.
     */
    public static function siteKey($db): string
    {
        $public = defined('PMS_CAPTCHA_PKEY') ? trim((string) PMS_CAPTCHA_PKEY) : '';
        $secret = defined('PMS_CAPTCHA_SKEY') ? trim((string) PMS_CAPTCHA_SKEY) : '';
        if ($public === '' || $secret === '' || empty(Settings::values($db)['recaptcha'])) {
            return '';
        }

        return $public;
    }

    /**
     * Null when the form may go on, else the key of the text to show.
     *
     * @param array<string,mixed> $post
     */
    public static function check($db, array $post, string $action): ?string
    {
        if (self::siteKey($db) === '') {
            return null;
        }
        $token = is_string($post[self::FIELD] ?? null) ? trim($post[self::FIELD]) : '';
        $result = $token === '' ? null : RecaptchaVerifier::verify($token, UrlUtils::clientIp(), $action);
        $error = self::decide($token, $result);
        if ($error === null && $result !== null && !empty($result->unreachable)) {
            error_log('reCAPTCHA could not be reached: the ' . $action . ' form went through without its check.');
        }

        return $error;
    }

    /**
     * The decision on a token and on the answer of Google.
     *
     * @param object|null $result Answer of RecaptchaVerifier::verify(), null when there is no token.
     */
    public static function decide(string $token, $result): ?string
    {
        if ($token === '' || !is_object($result)) {
            return self::ERROR;
        }
        if (!empty($result->unreachable)) {
            return null;
        }
        if (empty($result->success) || !isset($result->score) || (float) $result->score < self::MIN_SCORE) {
            return self::ERROR;
        }

        return null;
    }
}
