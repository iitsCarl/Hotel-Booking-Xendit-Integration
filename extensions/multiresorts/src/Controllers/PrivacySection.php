<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingRecaptcha;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Privacy\PrivacyNotice;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * The online bookings in the privacy policy of the site (hook front.privacy
 * of DevCarl CMS), after what the site does, once a property is published.
 */
final class PrivacySection
{
    /** @var \PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function render($myPage, $siteContext): void
    {
        // A site with no property published takes no booking: its policy says nothing of them.
        $hotels = $this->hotelIds();
        if ($hotels === []) {
            return;
        }
        $methods = (array) (Settings::values($this->db)['methods'] ?? []);
        foreach ($hotels as $hotelId) {
            $methods = array_merge($methods, (array) (Settings::hotel($this->db, $hotelId)['methods'] ?? []));
        }
        $providers = [];
        foreach ([PaymentMethod::STRIPE => 'Stripe', PaymentMethod::PAYPAL => 'PayPal', PaymentMethod::XENDIT => 'Xendit'] as $method => $name) {
            if (in_array($method, $methods, true)) {
                $providers[] = $name;
            }
        }
        $privacySections = PrivacyNotice::sections(
            $providers,
            Settings::map($this->db)['tiles'],
            $this->sharesCalendars(),
            BookingRecaptcha::siteKey($this->db) !== '',
            $this->asksReviews()
        );
        require UrlUtils::getFromTemplate('views/partials/multiresorts_privacy.php', false);
    }

    /**
     * @return int[]
     */
    private function hotelIds(): array
    {
        $statement = $this->db->query('SELECT DISTINCT id FROM pm_hotel WHERE checked = 1');

        return $statement !== false ? array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN)) : [];
    }

    /**
     * Whether the site, or one of its hotels, asks its guests for reviews.
     */
    private function asksReviews(): bool
    {
        if (!empty(Settings::values($this->db)['reviews'])) {
            return true;
        }
        $statement = $this->db->query("SELECT 1 FROM pm_hotel WHERE checked = 1 AND reviews = '1' LIMIT 1");

        return $statement !== false && $statement->fetchColumn() !== false;
    }

    private function sharesCalendars(): bool
    {
        $statement = $this->db->query('SELECT 1 FROM pm_room_calendar LIMIT 1');

        return $statement !== false && $statement->fetchColumn() !== false;
    }
}
