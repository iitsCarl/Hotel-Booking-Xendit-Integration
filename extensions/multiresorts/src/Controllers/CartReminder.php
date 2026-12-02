<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingService;
use DevCarl\Extensions\Multiresorts\Booking\Cart;
use DevCarl\Extensions\Multiresorts\Booking\CartReminderData;
use DevCarl\Extensions\Multiresorts\Booking\SearchRequest;
use DevCarl\Extensions\Multiresorts\Models\Hotel;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\CatalogRepository;
use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * "Complete your booking": a visitor who chose rooms and went on to another
 * page of the site finds them in a card at the bottom of the page, with the
 * total at the current prices, or a word when they are no longer available.
 * Not on the booking page nor on the page of the hotel chosen, which show the
 * choice already. Hiding the card keeps the choice: it is hidden for the
 * session and for this choice only.
 */
final class CartReminder
{
    private $db;

    /** @var array<string,mixed>|null|false What the card shows, once worked out; false when there is none. */
    private static $card = null;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * front.head action: the styles of the card, on the pages that show it.
     */
    public function head($siteContext): void
    {
        if ($this->card($siteContext) !== null) {
            echo '<link rel="stylesheet" href="' . htmlspecialchars(UrlUtils::extensionAsset('multiresorts', 'css/cart-reminder.css'), ENT_QUOTES, 'UTF-8') . '">' . "\n";
        }
    }

    /**
     * front.footer action: the card.
     */
    public function footer($siteContext): void
    {
        $reminder = $this->card($siteContext);
        if ($reminder === null) {
            return;
        }
        require UrlUtils::getFromTemplate('views/partials/multiresorts_cart_reminder.php', false);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function card($siteContext): ?array
    {
        if (self::$card === null) {
            self::$card = $this->build($siteContext) ?? false;
        }

        return self::$card !== false ? self::$card : null;
    }

    private function build($siteContext): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION[Cart::SESSION_KEY])) {
            return null;
        }
        $cart = new Cart($_SESSION, time());
        if ($cart->isEmpty()) {
            return null;
        }
        $page = $siteContext->currentPage ?? null;
        $item = $siteContext->currentItem ?? null;
        if ((is_object($page) && (string) ($page->page_model ?? '') === BookingController::PAGE_MODEL)
            || ($item instanceof Hotel && (int) $item->id === $cart->hotelId())) {
            return null;
        }

        $catalog = new CatalogRepository($this->db);
        $hotel = $catalog->findHotelById($cart->hotelId());
        $bookingPath = $catalog->pageModelPath(BookingController::PAGE_MODEL);
        if ($hotel === null || $bookingPath === '') {
            return null;
        }
        try {
            $quote = (new BookingService($this->db, (int) PMS_LANG_ID))->quote($cart, Stay::today(), ViewHelper::text('MR_STANDARD_RATE', 'Standard rate'));
        } catch (\Throwable $exception) {
            error_log('Multiresorts cart reminder: ' . $exception->getMessage());
            $quote = null;
        }

        $adults = 0;
        $ages = [];
        foreach ($cart->items() as $line) {
            $adults += $line['adults'];
            $ages = array_merge($ages, $line['ages']);
        }
        $image = $hotel->images[0] ?? null;

        return CartReminderData::build($cart, $quote) + [
            'hotel' => (string) $hotel->title,
            'image' => is_array($image) ? ViewHelper::imageUrl(Hotel::TYPE, $image, 'small') : '',
            'bookingUrl' => $bookingPath,
            'roomsUrl' => $hotel->path !== '' && !$cart->isActivityOnly()
                ? $hotel->path . '?' . SearchRequest::forStay($cart->arrival(), $cart->departure(), max(1, $adults), $ages)->queryString() . '#rooms'
                : ''
        ];
    }
}
