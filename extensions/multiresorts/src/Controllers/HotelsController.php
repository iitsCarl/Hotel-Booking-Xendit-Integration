<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\DemoVisitors;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Controllers\PageController;
use DevCarl\Extensions\Multiresorts\Booking\BookingRecaptcha;
use DevCarl\Extensions\Multiresorts\Booking\AvailabilityRequests;
use DevCarl\Extensions\Multiresorts\Booking\Cart;
use DevCarl\Extensions\Multiresorts\Booking\CustomerDetails;
use DevCarl\Extensions\Multiresorts\Booking\SearchRequest;
use DevCarl\Extensions\Multiresorts\Booking\SelectionService;
use DevCarl\Extensions\Multiresorts\Booking\SelectionSummary;
use DevCarl\Extensions\Multiresorts\Edition;
use DevCarl\Extensions\Multiresorts\Pricing\AvailabilityCalendar;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\ActivityRepository;
use DevCarl\Extensions\Multiresorts\Repositories\CatalogRepository;
use DevCarl\Extensions\Multiresorts\Repositories\ReviewRepository;
use DevCarl\Extensions\Multiresorts\Settings;
use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * Hotels page (page model multiresorts_hotels) and hotel pages (article model
 * multiresorts_hotel). With a stay in the query string, the hotels show the
 * price of the rooms suited to the party and a hotel page lets the visitor
 * choose their rooms. When the stay cannot be booked, the hotel page offers
 * the nearest dates, the other hotels and a request to the hotel. Panda Resort
 * shows its property on the hotels page itself, its Rooms page.
 */
final class HotelsController extends PageController
{
    /** Budgets offered per night, in the currency of the site. */
    public const BUDGETS = [100, 150, 200, 300, 500];
    /** Days shown by the calendar of the dates of a hotel page. */
    private const CALENDAR_DAYS = 365;
    private const REQUEST_FLASH = 'mr_availability_request';
    private const HOTELS_PAGE_MODEL = 'multiresorts_hotels';
    /** Reviews shown by page on a hotel page. */
    private const REVIEWS_PER_PAGE = 10;

    public function index($myPage)
    {
        $catalog = new CatalogRepository($this->pms_db);
        if (Edition::isResort()) {
            $property = $catalog->firstHotel();
            if ($property !== null) {
                $this->show($myPage, $property, true);

                return;
            }
        }
        parent::view($myPage, false);
        $today = Stay::today();
        $search = SearchRequest::fromQuery($_GET, $today);
        $filters = self::filters($_GET);
        $hotels = $catalog->listHotels($filters['destination'] > 0 ? $filters['destination'] : null);
        $hotels = array_values(array_filter($hotels, static function ($hotel) use ($filters) {
            return $hotel->stars >= $filters['stars'];
        }));
        // The themes of the hotels left, then those of the theme chosen.
        $themes = self::themes($hotels);
        if ($filters['tag'] > 0) {
            $hotels = array_values(array_filter($hotels, static function ($hotel) use ($filters) {
                return array_key_exists($filters['tag'], $hotel->tags);
            }));
        }

        // Price of the rooms suggested for the whole party, null when the hotel cannot host it.
        $offers = [];
        if ($search->isValid()) {
            $service = new SelectionService($this->pms_db, (int) PMS_LANG_ID);
            $title = ViewHelper::text('MR_STANDARD_RATE', 'Standard rate');
            foreach ($hotels as $hotel) {
                $best = $service->best((int) $hotel->id, $search, $today, $title);
                $offers[$hotel->id] = $best === null ? null : ['total' => $best['quote']->total, 'rooms' => count($best['units'])];
            }
            usort($hotels, static function ($a, $b) use ($offers) {
                return [$offers[$a->id] === null, $offers[$a->id]['total'] ?? 0] <=> [$offers[$b->id] === null, $offers[$b->id]['total'] ?? 0];
            });
        }
        if ($filters['budget'] > 0) {
            $nights = max(1, $search->nights());
            $hotels = array_values(array_filter($hotels, static function ($hotel) use ($filters, $offers, $nights, $search) {
                $perNight = $search->isValid()
                    ? (($offers[$hotel->id]['total'] ?? null) !== null ? $offers[$hotel->id]['total'] / $nights / 100 : null)
                    : ($hotel->minPrice > 0 ? $hotel->minPrice : null);
                return $perNight === null || $perNight <= $filters['budget'];
            }));
        }

        $this->viewData['hotels'] = $hotels;
        $this->viewData['search'] = $search;
        $this->viewData['filters'] = $filters;
        $this->viewData['stayOffers'] = $offers;
        $this->viewData['destinations'] = $catalog->listDestinations();
        $this->viewData['themes'] = $themes;
        $this->viewData['map'] = Settings::map($this->pms_db);
        $this->render($myPage->getPageTemplate());
    }

    /**
     * @param bool $asPage Whether the hotels page shows the hotel itself (Panda Resort), not a page under it.
     */
    public function show($myPage, $myItem, bool $asPage = false)
    {
        if (Edition::isResort() && !$asPage) {
            // The address of the property or of one of its rooms under the Rooms page, from a link of before: the Rooms page, at that room.
            $query = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
            $path = (new CatalogRepository($this->pms_db))->pageModelPath(self::HOTELS_PAGE_MODEL);
            $room = (string) ($myItem->requestedRoom ?? '');
            UrlUtils::redirectLocal(($path !== '' ? $path : '/') . ($query !== '' ? '?' . $query : '') . ($room !== '' ? '#room-' . rawurlencode($room) : ''), 301);
        }
        $today = Stay::today();
        $search = SearchRequest::fromQuery($_GET, $today);
        $selection = null;
        $unavailable = null;
        $service = new SelectionService($this->pms_db, (int) PMS_LANG_ID);
        $title = ViewHelper::text('MR_STANDARD_RATE', 'Standard rate');
        if ($search->isValid()) {
            $context = $service->context((int) $myItem->id, $search);
            $rooms = $service->rooms($context, $search, $today, $title);
            $units = $this->cartUnits((int) $myItem->id, $search) ?? $service->suggest($rooms, $search);
            $priced = $service->price($context, $search, $units, $today, $title);
            $selection = ['rooms' => $rooms, 'units' => $priced['units'], 'summary' => SelectionSummary::build($priced, $search)];
            // Nothing to book for these dates: the nearest dates, the other hotels, a request to the hotel.
            if ($service->bestIn($context, $search, $today, $title) === null) {
                // The other hotels when there are some: Panda Resort, like a site of one hotel, offers other dates.
                $hotelsPath = $this->severalHotels() ? (new CatalogRepository($this->pms_db))->pageModelPath(self::HOTELS_PAGE_MODEL) : '';
                $unavailable = [
                    'alternatives' => $service->alternatives((int) $myItem->id, $search, $today, $title),
                    'hotelsPath' => $hotelsPath !== '' ? $hotelsPath . '?' . $search->queryString() : '',
                    'requests' => $myItem->availabilityRequests
                ];
            }
        }
        $flash = $_SESSION[self::REQUEST_FLASH] ?? null;
        unset($_SESSION[self::REQUEST_FLASH]);
        $flash = is_array($flash) && (int) ($flash['hotel'] ?? 0) === (int) $myItem->id ? $flash : [];
        $requestDetails = isset($flash['values']) && is_array($flash['values']) ? CustomerDetails::fromPost($flash['values']) : BookingController::accountDetails($this->pms_db);
        $requestDetails->errors = isset($flash['errors']) && is_array($flash['errors']) ? $flash['errors'] : [];

        if ($asPage) {
            parent::view($myPage, false);
            $this->viewData['myItem'] = $myItem;
            $this->viewData['hotelIsPage'] = true;
        } else {
            $this->viewItem($myPage, $myItem, false);
        }
        $this->viewData['search'] = $search;
        $this->viewData['selection'] = $selection;
        $this->viewData['bookingPath'] = (new CatalogRepository($this->pms_db))->pageModelPath(BookingController::PAGE_MODEL);
        $this->viewData['selectionUrl'] = rtrim(DOCBASE, '/') . '/' . (PMS_LANG_ENABLED ? PMS_LANG_TAG . '/' : '') . 'xhr/action/' . SelectionXhr::NAME;
        $this->viewData['bookingNotice'] = BookingController::takeNotice();
        $this->viewData['map'] = Settings::map($this->pms_db);
        $this->viewData['unavailable'] = $unavailable;
        $this->viewData['demoNotice'] = DemoVisitors::isVisitor();
        // The themes of the hotel lead to the other hotels of the same theme, when there are some.
        $this->viewData['hotelsPath'] = $this->severalHotels() ? (new CatalogRepository($this->pms_db))->pageModelPath(self::HOTELS_PAGE_MODEL) : '';
        $this->viewData['fullRequest'] = [
            'sent' => (string) ($flash['sent'] ?? ''),
            'error' => (string) ($flash['error'] ?? ''),
            'details' => $requestDetails,
            'csrf' => Csrf::generateToken()
        ];
        $this->viewData['recaptchaKey'] = BookingRecaptcha::siteKey($this->pms_db);
        // The activities of the hotel, when the site has their pages.
        $activities = new ActivityRepository($this->pms_db);
        $this->viewData['activities'] = $activities->pagePath() !== '' ? $activities->listActivities((int) $myItem->id) : [];
        $this->viewData['today'] = $today;
        $this->viewData['reviews'] = $myItem->reviews ? $this->reviews($myItem) : null;
        // Nights that cannot be booked, marked in the calendar of the dates.
        $this->viewData['calendarNights'] = AvailabilityCalendar::unavailable($service->calendar((int) $myItem->id, $today, Stay::addDays($today, self::CALENDAR_DAYS)));
        $this->render($myPage->getArticleTemplate());
    }

    /**
     * Published reviews of a hotel, the latest first, by page (?reviews=2).
     *
     * @param \DevCarl\Extensions\Multiresorts\Models\Hotel $hotel
     * @return array{list:array,page:int,pages:int,unverified:bool}
     */
    private function reviews($hotel): array
    {
        $count = (int) ($hotel->rating['count'] ?? 0);
        $pages = max(1, (int) ceil($count / self::REVIEWS_PER_PAGE));
        $page = is_string($_GET['reviews'] ?? null) && ctype_digit($_GET['reviews']) ? min($pages, max(1, (int) $_GET['reviews'])) : 1;
        $repository = new ReviewRepository($this->pms_db);

        return [
            'list' => $count > 0 ? $repository->published((int) $hotel->id, self::REVIEWS_PER_PAGE, ($page - 1) * self::REVIEWS_PER_PAGE) : [],
            'page' => $page,
            'pages' => $pages,
            'unverified' => $count > 0 && $repository->hasUnverified((int) $hotel->id)
        ];
    }

    /**
     * POST of a hotel page: the request of a guest for a stay that cannot be
     * booked, then back to the page (Post/Redirect/Get).
     */
    public function request($myPage, $myItem)
    {
        $today = Stay::today();
        $search = SearchRequest::fromQuery($_POST, $today);
        $path = $myItem->path !== '' ? $myItem->path : '/';
        $back = $path . ($search->isValid() ? '?' . $search->queryString() : '') . '#rooms';
        $flash = ['hotel' => (int) $myItem->id];
        $rateKey = 'availability-request:' . (UrlUtils::clientIp() ?: 'unknown');

        if (($_POST['website'] ?? '') !== '' || RateLimiter::tooManyAttempts($rateKey, 5, 600)) {
            RateLimiter::hit($rateKey, 600);
            $_SESSION[self::REQUEST_FLASH] = $flash + ['error' => 'MR_ERROR_TOO_MANY'];
            UrlUtils::redirectLocal($back, 303);
        }
        if (!Csrf::verifyToken('post') || !$search->isValid() || !$myItem->availabilityRequests) {
            $_SESSION[self::REQUEST_FLASH] = $flash + ['error' => 'MR_ERROR_REQUEST'];
            UrlUtils::redirectLocal($back, 303);
        }
        $details = CustomerDetails::fromPost($_POST);
        $robot = BookingRecaptcha::check($this->pms_db, $_POST, BookingRecaptcha::REQUEST);
        if ($robot !== null) {
            RateLimiter::hit($rateKey, 600);
            $_SESSION[self::REQUEST_FLASH] = $flash + ['error' => $robot, 'values' => $details->values + ['consent' => $details->consent ? '1' : '']];
            UrlUtils::redirectLocal($back, 303);
        }
        if (!$details->validate()) {
            $_SESSION[self::REQUEST_FLASH] = $flash + ['values' => $details->values + ['consent' => $details->consent ? '1' : ''], 'errors' => $details->errors];
            UrlUtils::redirectLocal($back, 303);
        }
        // A stay that can be booked is booked, not requested.
        $service = new SelectionService($this->pms_db, (int) PMS_LANG_ID);
        if ($service->best((int) $myItem->id, $search, $today, ViewHelper::text('MR_STANDARD_RATE', 'Standard rate')) !== null) {
            UrlUtils::redirectLocal($back, 303);
        }

        RateLimiter::hit($rateKey, 600);
        $userId = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
        $requestId = (new AvailabilityRequests($this->pms_db))->submit($myItem, $search, $details, $userId, (int) PMS_LANG_ID, time());
        // A request of a visitor of the public demo, removed by its nightly reset.
        DemoVisitors::record($this->pms_db, 'pm_availability_request', $requestId);
        $sent = $requestId > 0;
        $_SESSION[self::REQUEST_FLASH] = $flash + ($sent ? ['sent' => $details->values['email']] : ['error' => 'MR_ERROR_REQUEST', 'values' => $details->values]);
        UrlUtils::redirectLocal($back, 303);
    }

    /**
     * POST of the Rooms page of Panda Resort: the request of a guest for a stay at its property.
     */
    public function requestProperty($myPage)
    {
        $property = (new CatalogRepository($this->pms_db))->firstHotel();
        if ($property === null) {
            UrlUtils::err404();

            return;
        }
        $this->request($myPage, $property);
    }

    /** Whether the site publishes several hotels in this language: then a hotel page leads to the others. */
    private function severalHotels(): bool
    {
        return count((new CatalogRepository($this->pms_db))->publishedAliases('hotel')[(int) PMS_LANG_ID] ?? []) > 1;
    }

    /**
     * Rooms of the cart when they were chosen in this hotel for the same stay
     * and the same party, so that the visitor finds their choice again.
     *
     * @return array<int,array{room:int,plan:int,adults:int,ages:int[]}>|null
     */
    private function cartUnits(int $hotelId, SearchRequest $search): ?array
    {
        $cart = new Cart($_SESSION, time());
        if (!$cart->holds($hotelId, $search->arrival, $search->departure)) {
            return null;
        }
        $adults = 0;
        $ages = [];
        $units = [];
        foreach ($cart->items() as $item) {
            $adults += $item['adults'];
            $ages = array_merge($ages, $item['ages']);
            $units[] = ['room' => $item['room'], 'plan' => $item['plan'], 'adults' => $item['adults'], 'ages' => $item['ages']];
        }
        $searched = $search->childrenAges;
        sort($ages);
        sort($searched);

        return $adults === $search->adults && $ages === $searched ? $units : null;
    }

    /**
     * Themes of hotels, by name, each once.
     *
     * @param array<int,\DevCarl\Extensions\Multiresorts\Models\Hotel> $hotels
     * @return array<int,string> Tag id => name.
     */
    public static function themes(array $hotels): array
    {
        $themes = [];
        foreach ($hotels as $hotel) {
            $themes += $hotel->tags;
        }
        asort($themes, SORT_NATURAL | SORT_FLAG_CASE);

        return $themes;
    }

    /**
     * Filters of the hotels page: destination, minimum stars, budget per
     * night, theme.
     *
     * @return array{destination:int,stars:int,budget:int,tag:int}
     */
    public static function filters(array $query): array
    {
        $integer = static function ($value, int $max): int {
            return is_string($value) && preg_match('/^\d{1,6}$/', $value) ? min($max, (int) $value) : 0;
        };
        $budget = $integer($query['budget'] ?? null, 100000);

        return [
            'destination' => $integer($query['destination'] ?? null, PHP_INT_MAX),
            'stars' => $integer($query['stars'] ?? null, 5),
            'budget' => in_array($budget, self::BUDGETS, true) ? $budget : 0,
            'tag' => $integer($query['tag'] ?? null, PHP_INT_MAX)
        ];
    }
}
