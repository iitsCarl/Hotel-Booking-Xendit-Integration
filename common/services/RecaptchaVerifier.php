<?php

namespace DevCarl\Common\Services;

use DevCarl\Common\Utils\UrlUtils;

class RecaptchaVerifier
{
    /**
     * Verify a reCAPTCHA v3 token. The result has success and score; it also
     * has unreachable = true when Google could not be asked (no cURL, network
     * error, unexpected answer), so that a form whose loss costs more than a
     * robot (a booking) may let it through, while a refused token never is.
     */
    public static function verify($response, $remoteAddress = '', $expectedAction = 'homepage')
    {
        if (
            !defined('PMS_CAPTCHA_SKEY')
            || trim((string) PMS_CAPTCHA_SKEY) === ''
            || !is_string($response)
            || $response === ''
            || strlen($response) > 4096
        ) {
            return (object) ['success' => false, 'score' => 0.0];
        }

        $remoteAddress = filter_var($remoteAddress, FILTER_VALIDATE_IP)
            ? (string) $remoteAddress
            : '';

        $payload = http_build_query([
            'secret' => PMS_CAPTCHA_SKEY,
            'response' => $response,
            'remoteip' => (string) $remoteAddress
        ], '', '&', PHP_QUERY_RFC3986);

        if (!function_exists('curl_init')) {
            return (object) ['success' => false, 'score' => 0.0, 'unreachable' => true];
        }

        $curl = curl_init('https://www.google.com/recaptcha/api/siteverify');
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_USERAGENT => 'DevCarlCMS-reCAPTCHA/1.0'
        ];
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($curl, $options);
        $rawResponse = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if (!is_string($rawResponse) || $status !== 200 || strlen($rawResponse) > 65536) {
            return (object) ['success' => false, 'score' => 0.0, 'unreachable' => true];
        }

        $decoded = json_decode($rawResponse);
        if (!is_object($decoded)) {
            return (object) ['success' => false, 'score' => 0.0, 'unreachable' => true];
        }
        $decoded->unreachable = false;

        $expectedAction = is_string($expectedAction) ? trim($expectedAction) : '';
        $score = isset($decoded->score) && is_numeric($decoded->score)
            ? (float) $decoded->score
            : 0.0;
        $expectedHostname = self::expectedHostname();
        $verifiedHostname = strtolower(rtrim((string) ($decoded->hostname ?? ''), '.'));
        $challengeTime = isset($decoded->challenge_ts)
            ? strtotime((string) $decoded->challenge_ts)
            : false;
        if (
            empty($decoded->success)
            || $score < 0.0
            || $score > 1.0
            || ($expectedAction !== '' && ($decoded->action ?? '') !== $expectedAction)
            || ($expectedHostname !== '' && !hash_equals($expectedHostname, $verifiedHostname))
            || $challengeTime === false
            || $challengeTime < time() - 300
            || $challengeTime > time() + 60
        ) {
            $decoded->success = false;
            $decoded->score = 0.0;
        }

        return $decoded;
    }

    private static function expectedHostname()
    {
        if (!defined('PMS_CANONICAL_URL')) {
            return '';
        }

        $origin = UrlUtils::normalizeOrigin((string) PMS_CANONICAL_URL);
        $hostname = strtolower(rtrim((string) parse_url($origin, PHP_URL_HOST), '.'));
        if (
            $hostname === 'localhost'
            || filter_var($hostname, FILTER_VALIDATE_IP)
            || filter_var($hostname, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        ) {
            return $hostname;
        }
        return '';
    }
}
