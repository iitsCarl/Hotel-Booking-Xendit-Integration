<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Controllers\PageController;
use DevCarl\Extensions\Multiresorts\Booking\Cart;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\ActivityRepository;
use DevCarl\Extensions\Multiresorts\Repositories\CatalogRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PricingRepository;

/**
 * Activities page (page model multiresorts_activities) and activity pages
 * (article model multiresorts_activity). An activity is booked with a stay,
 * at the options step, and, unless kept for the guests of a stay, alone
 * from its page, with one of the hotels offering it.
 */
final class ActivitiesController extends PageController
{
    /** Days looked at for the next sessions. */
    public const HORIZON = 60;
    /** Days with sessions shown. */
    public const DAYS_SHOWN = 6;
    /** Days with sessions offered by the booking form of an activity page. */
    public const DAYS_BOOKABLE = 30;

    public function index($myPage)
    {
        parent::view($myPage, false);
        $activities = new ActivityRepository($this->pms_db);
        $this->viewData['activities'] = $activities->listActivities();
        // The cards name the hotels of an activity when the site has several.
        $this->viewData['severalHotels'] = count($activities->publishedHotels()) > 1;
        $this->viewData['today'] = Stay::today();
        $this->render($myPage->getPageTemplate());
    }

    public function show($myPage, $myItem)
    {
        $today = Stay::today();
        $booked = (new PricingRepository($this->pms_db, (int) PMS_LANG_ID))->activityParticipants(
            [(int) $myItem->id],
            $today,
            Stay::addDays($today, self::HORIZON - 1)
        )[(int) $myItem->id] ?? [];

        $this->viewItem($myPage, $myItem, false);
        $this->viewData['today'] = $today;
        // Today, the sessions already started are over for the guest.
        $now = (new \DateTimeImmutable('now', new \DateTimeZone(date_default_timezone_get())))->format('H:i');
        $this->viewData['upcoming'] = $myItem->activity->upcomingDays($today, self::HORIZON, self::DAYS_SHOWN, $booked, $now);
        $catalog = new CatalogRepository($this->pms_db);
        $this->viewData['stayLink'] = $catalog->stayLink();

        // Booked alone: the sessions to come, with one of the hotels offering the activity.
        $this->viewData['bookingPath'] = $catalog->pageModelPath(BookingController::PAGE_MODEL);
        $this->viewData['bookHotels'] = $myItem->activity->standalone
            ? ($myItem->hotels !== [] ? $myItem->hotels : (new ActivityRepository($this->pms_db))->publishedHotels())
            : [];
        $this->viewData['bookSlots'] = $this->viewData['bookHotels'] !== []
            ? $myItem->activity->upcomingDays($today, self::HORIZON, self::DAYS_BOOKABLE, $booked, $now)
            : [];
        $this->viewData['bookNotice'] = BookingController::takeNotice();
        $cart = session_status() === PHP_SESSION_ACTIVE ? new Cart($_SESSION, time()) : null;
        $this->viewData['cartHasRooms'] = $cart !== null && $cart->items() !== [];
        $this->render($myPage->getArticleTemplate());
    }
}
