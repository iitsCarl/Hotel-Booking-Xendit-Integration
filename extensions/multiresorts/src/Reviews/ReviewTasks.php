<?php

namespace DevCarl\Extensions\Multiresorts\Reviews;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;
use DevCarl\Extensions\Multiresorts\Repositories\ReviewRepository;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Scheduled task (php bin/devcarl cron): the guests of the stays that ended
 * in the last days are invited once, by e-mail and in the day, to review
 * their stay, where the site and their hotel ask for reviews.
 */
final class ReviewTasks
{
    public const NAME = 'mr_review_invitations';
    public const INTERVAL = 60;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function invite(): void
    {
        $settings = Settings::values($this->db);
        if (empty($settings['review_invitations']) || !ReviewRules::inviteHour((int) date('G'))) {
            return;
        }
        $today = Stay::today();
        [$from, $to] = ReviewRules::inviteRange($today);
        $reviews = new ReviewRepository($this->db);
        $bookings = new BookingRepository($this->db);
        $mailer = new ReviewMailer($this->db);
        $hotels = [];
        foreach ($reviews->toInvite($from, $to) as $id) {
            $booking = $bookings->find($id);
            if ($booking === null) {
                continue;
            }
            $hotelId = (int) $booking['id_hotel'];
            if (!isset($hotels[$hotelId])) {
                $statement = $this->db->prepare('SELECT reviews FROM pm_hotel WHERE id = :id LIMIT 1');
                $statement->execute([':id' => $hotelId]);
                $hotels[$hotelId] = ReviewRules::allowedBy($statement->fetchColumn(), !empty($settings['reviews']));
            }
            // Marked first: an e-mail that fails is not sent again every hour.
            $reviews->markInvited($id, time());
            if ($hotels[$hotelId] && ReviewRules::evaluate($booking, true, $today)['possible']) {
                $mailer->invite($booking);
            }
        }
    }
}
