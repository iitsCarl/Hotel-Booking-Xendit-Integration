<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\Cart;
use DevCarl\Extensions\Multiresorts\Booking\CheckoutView;
use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * Services, activities and promo code chosen on the booking form (POST
 * /{lang}/xhr/action/mr_checkout, JSON body {extras: {id: quantity},
 * activity_add: {activity, slot, adults, children}, activity_remove, coupon,
 * payment}, CSRF token checked by the router): kept in the cart, then the
 * activities, the summary and the payment methods are rendered again.
 */
final class CheckoutXhr
{
    public const NAME = 'mr_checkout';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function handle(): void
    {
        // The summary of the booking page: in the currency charged.
        ViewHelper::showCharged();
        $input = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($input) ? $input : [];
        $cart = new Cart($_SESSION, time());
        if ($cart->isEmpty()) {
            http_response_code(422);
            echo json_encode(['error' => 'empty']);
            return;
        }
        if (is_array($input['extras'] ?? null)) {
            $cart->setExtras($input['extras'], time());
        }
        if (is_string($input['coupon'] ?? null)) {
            $cart->setCoupon($input['coupon'], time());
        }
        if (is_string($input['activity_remove'] ?? null)) {
            $cart->removeActivity($input['activity_remove'], time());
        }
        $error = is_array($input['activity_add'] ?? null)
            ? self::addActivity($this->db, $cart, $input['activity_add'])
            : null;

        $view = CheckoutView::data($this->db, $cart, is_string($input['payment'] ?? null) ? $input['payment'] : '');
        echo json_encode([
            'error' => $error !== null ? ViewHelper::text($error, $error) : null,
            'activities' => self::render('multiresorts_checkout_activities.php', $view),
            'summary' => self::render('multiresorts_checkout_summary.php', $view),
            'payment' => self::render('multiresorts_checkout_payment.php', $view),
            'total' => $view['cartQuote']->total,
            'bookable' => $view['cartQuote']->isBookable()
        ]);
    }

    /**
     * Add an activity session when it has the places asked.
     *
     * @return string|null Front text key of the refusal.
     */
    public static function addActivity($db, Cart $cart, array $input): ?string
    {
        $activity = (int) ($input['activity'] ?? 0);
        $slot = is_string($input['slot'] ?? null) ? $input['slot'] : '';
        $adults = (int) ($input['adults'] ?? 0);
        $children = (int) ($input['children'] ?? 0);
        if (!preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/', $slot, $parts) || $adults + $children < 1) {
            return 'MR_ERROR_ACTIVITY_CHOICE';
        }
        $left = null;
        foreach (CheckoutView::data($db, $cart)['activitiesOffered'] as $offer) {
            if ($offer['activity']->id === $activity && isset($offer['slots'][$slot])) {
                $left = $offer['slots'][$slot]['left'];
            }
        }
        if ($left === null) {
            return 'MR_ERROR_ACTIVITY_GONE';
        }
        if ($adults + $children > $left) {
            return 'MR_ERROR_ACTIVITY_FULL';
        }
        try {
            $cart->addActivity($activity, $parts[1], $parts[2], max(0, $adults), max(0, $children), time());
        } catch (\InvalidArgumentException $exception) {
            return 'MR_ERROR_ACTIVITY_CHOICE';
        }

        return null;
    }

    /**
     * A part of the booking page, with the helpers of the page.
     */
    private static function render(string $partial, array $view): string
    {
        extract($view);
        $hotel = $cartHotel;
        $quote = $cartQuote;
        $csrf_token = Csrf::generateToken();
        ob_start();
        require UrlUtils::getFromTemplate('views/partials/multiresorts_booking_helpers.php', false);
        require UrlUtils::getFromTemplate('views/partials/' . $partial, false);

        return (string) ob_get_clean();
    }
}
