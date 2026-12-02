<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Common\Models\UsersModel;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\DemoVisitors;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Controllers\PageController;
use DevCarl\Extensions\Multiresorts\Booking\GuestCancellation;
use DevCarl\Extensions\Multiresorts\Booking\BookingRecaptcha;
use DevCarl\Extensions\Multiresorts\Booking\BookingMailer;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Booking\BookingService;
use DevCarl\Extensions\Multiresorts\Booking\Cart;
use DevCarl\Extensions\Multiresorts\Booking\CartQuote;
use DevCarl\Extensions\Multiresorts\Booking\CheckoutView;
use DevCarl\Extensions\Multiresorts\Booking\CustomerDetails;
use DevCarl\Extensions\Multiresorts\Booking\SearchRequest;
use DevCarl\Extensions\Multiresorts\Booking\SelectionInput;
use DevCarl\Extensions\Multiresorts\Booking\SelectionService;
use DevCarl\Extensions\Multiresorts\Payments\PaymentException;
use DevCarl\Extensions\Multiresorts\Payments\PaymentMethod;
use DevCarl\Extensions\Multiresorts\Payments\PaymentRedirect;
use DevCarl\Extensions\Multiresorts\Payments\PaymentService;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\AccountRepository;
use DevCarl\Extensions\Multiresorts\Repositories\ActivityRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PricingRepository;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;
use DevCarl\Extensions\Multiresorts\Repositories\CatalogRepository;
use DevCarl\Extensions\Multiresorts\Repositories\ReviewRepository;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewMailer;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewRules;
use DevCarl\Extensions\Multiresorts\Settings;
use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * Booking page (page model multiresorts_booking): the rooms chosen, the guest
 * form and the payment method, then the booking itself, shown to its guest
 * with its reference and private key, where the prepayment can be paid
 * online. Every POST redirects, so a reload never books twice.
 */
final class BookingController extends PageController
{
    public const PAGE_MODEL = 'multiresorts_booking';
    /** Booking conditions page, linked from the guest form. */
    public const TERMS_PAGE_MODEL = 'multiresorts_terms';
    private const NOTICE_KEY = 'mr_booking_notice';
    private const BOOKED_KEY = 'mr_booking_done';
    /** Page of the last booking made in the session, for a form sent twice. */
    private const LAST_KEY = 'mr_booking_last';
    private const LAST_TTL = 600;
    /** Review form sent with an error, filled in again. */
    private const REVIEW_KEY = 'mr_booking_review';
    /** Attempts of an address on the reviews: unknown bookings and reviews saved. */
    private const REVIEW_RATE = 'booking-review';
    /** Page model of the "My account" page of DevCarl CMS. */
    private const ACCOUNT_PAGE_MODEL = 'signup';
    /** Origin of the page of a booking opened from the bookings of My account (?from=account). */
    public const FROM_ACCOUNT = 'account';

    public function show($myPage)
    {
        // What the guest pays, and has paid: in the currency charged.
        ViewHelper::showCharged();
        $reference = is_string($_GET['ref'] ?? null) ? strtoupper(trim($_GET['ref'])) : '';
        $key = is_string($_GET['key'] ?? null) ? strtolower(trim($_GET['key'])) : '';
        if ($reference === '' && $key === '') {
            $this->checkout($myPage, self::accountDetails($this->pms_db));
            return;
        }

        $rateKey = 'booking-view:' . (UrlUtils::clientIp() ?: 'unknown');
        $booking = RateLimiter::tooManyAttempts($rateKey, 20, 600)
            ? null
            : (new BookingRepository($this->pms_db))->findForGuest($reference, $key);
        if ($booking === null) {
            RateLimiter::hit($rateKey, 600);
            UrlUtils::err404('Unknown booking.');
            return;
        }

        // Back from a payment page: the payment is recorded, then the page is shown without its parameters.
        if (is_string($_GET['payment'] ?? null)) {
            $this->paymentReturn($booking, $this->pagePath($myPage));
        }
        // On the way to the payment page: a plain navigation, which the policy of the forms does not cover.
        $toProvider = null;
        if (($_GET['pay'] ?? '') === 'go') {
            $toProvider = PaymentRedirect::take($_SESSION, (string) $booking['reference'], time());
            if ($toProvider === null) {
                UrlUtils::redirectLocal($this->pagePath($myPage) . self::bookingQuery($booking), 303);
            }
            // In a frame, the button of the page opens the provider in the whole window.
            $toProvider['framed'] = PaymentRedirect::framed($_SERVER);
            if (!$toProvider['framed']) {
                header('Refresh: 0; url=' . $toProvider['url']);
            }
        }

        parent::view($myPage, false);
        $justBooked = ($_SESSION[self::BOOKED_KEY] ?? '') === $booking['reference'];
        unset($_SESSION[self::BOOKED_KEY]);
        $payments = new PaymentService($this->pms_db);
        $config = $payments->config($booking);
        $method = (string) $booking['payment_method'];
        $this->viewData['booking'] = $booking;
        $this->viewData['bookingHotel'] = (new CatalogRepository($this->pms_db))->findHotelById((int) $booking['id_hotel']);
        $this->viewData['cancellation'] = GuestCancellation::evaluate($booking, $this->cancellationAllowed($booking), Stay::today());
        $this->viewData['justBooked'] = $justBooked;
        // Opened from My account: the way back to its bookings, instead of the steps of a new booking.
        $accountPath = self::fromAccount() ? (new CatalogRepository($this->pms_db))->pageModelPath(self::ACCOUNT_PAGE_MODEL) : '';
        $this->viewData['accountBack'] = $accountPath !== '' ? $accountPath . '?tab=bookings' : '';
        $notice = self::takeNotice();
        // The notices of the review are shown with its form, where the page opens after sending it.
        $reviewNotice = $notice !== null && strpos($notice, 'MR_REVIEW_') === 0 ? $notice : null;
        $this->viewData['bookingNotice'] = $reviewNotice === null ? $notice : null;
        $this->viewData['review'] = $this->reviewState($booking, $reviewNotice);
        $this->viewData['paymentRedirect'] = $toProvider;
        // Just booked without an account: the account page, to find all the bookings made with this address
        // (not on the public demo, whose sign-up is closed and which sends no e-mail to its visitors).
        $this->viewData['demoNotice'] = DemoVisitors::isVisitor();
        $this->viewData['accountPath'] = $justBooked && !AuthHandler::isAuthenticated() && !DemoVisitors::isVisitor()
            ? (new CatalogRepository($this->pms_db))->pageModelPath(self::ACCOUNT_PAGE_MODEL)
            : '';
        $this->viewData['bookingPayment'] = [
            'due' => PaymentService::dueNow($booking),
            'paid' => PaymentService::cents($booking['paid']),
            'balance' => PaymentService::balance($booking),
            'online' => $payments->canPayOnline($booking, time())
                ? array_values(array_filter($config->methods, [PaymentMethod::class, 'isOnline']))
                : [],
            'details' => $method === PaymentMethod::TRANSFER ? $config->transferDetails : ($method === PaymentMethod::CHECK ? $config->checkDetails : '')
        ];
        $this->render($myPage->getPageTemplate());
    }

    public function submit($myPage)
    {
        $path = $this->pagePath($myPage);
        if (!Csrf::verifyToken('post')) {
            $this->redirect($path, 'MR_ERROR_FORM_EXPIRED');
        }

        $cart = new Cart($_SESSION, time());
        switch (is_string($_POST['action'] ?? null) ? $_POST['action'] : '') {
            case 'select':
                $this->select($cart, $path);
                break;
            case 'remove':
                $cart->remove(is_string($_POST['item'] ?? null) ? $_POST['item'] : '', time());
                $this->redirect($path);
                break;
            case 'book':
                $this->book($myPage, $cart, $path);
                break;
            case 'pay':
                $this->pay($path);
                break;
            case 'cancel':
                $this->cancel($path);
                break;
            case 'review':
                $this->review($path);
                break;
            case 'review_delete':
                $this->deleteReview($path);
                break;
            case 'coupon':
                // Without script, the promo code is sent with its form.
                $cart->setCoupon(is_string($_POST['coupon'] ?? null) ? $_POST['coupon'] : '', time());
                $this->redirect($path);
                break;
            case 'activity_add':
                // Without script, an activity is added with its form.
                $error = CheckoutXhr::addActivity($this->pms_db, $cart, $_POST);
                $this->redirect($path, $error);
                break;
            case 'activity_book':
                $this->bookActivity($cart, $path);
                break;
            case 'activity_remove':
                $cart->removeActivity(is_string($_POST['key'] ?? null) ? $_POST['key'] : '', time());
                $this->redirect($path);
                break;
            case 'extras':
                // Without script, the services are sent with this form.
                $cart->setExtras(is_array($_POST['extras'] ?? null) ? $_POST['extras'] : [], time());
                $this->redirect($path);
                break;
            default:
                $this->redirect($path);
        }
    }

    /**
     * Rooms chosen on a hotel page for the searched stay: they replace the
     * content of the cart, then the guest fills in the booking form.
     */
    private function select(Cart $cart, string $path): void
    {
        $today = Stay::today();
        $search = SearchRequest::fromQuery($_POST, $today);
        $hotelId = (int) ($_POST['hotel'] ?? 0);
        $hotel = $search->isValid() && $hotelId > 0 ? (new CatalogRepository($this->pms_db))->findHotelById($hotelId) : null;
        if ($hotel === null) {
            $this->redirect($path, 'MR_ERROR_OFFER_GONE');
        }
        $back = ($hotel->path !== '' ? $hotel->path : $path) . '?' . $search->queryString() . '#rooms';

        $service = new SelectionService($this->pms_db, (int) PMS_LANG_ID);
        $context = $service->context($hotelId, $search);
        $units = array_values(array_filter(SelectionInput::units($_POST['units'] ?? [], $_POST['qty'] ?? null), static function (array $unit) use ($context) {
            return isset($context->rooms[$unit['room']]);
        }));
        if ($units === []) {
            $this->redirect($back, 'MR_ERROR_NO_ROOM_CHOSEN');
        }
        $priced = $service->price($context, $search, $units, $today, ViewHelper::text('MR_STANDARD_RATE', 'Standard rate'));
        $cart->replace($hotelId, $search->arrival, $search->departure, $priced['units'], time());
        $this->redirect($path);
    }

    /**
     * An activity booked from its page, at a session to come with the places
     * asked: alone, or with the rooms of its hotel whose stay covers its day.
     */
    private function bookActivity(Cart $cart, string $path): void
    {
        $activityId = (int) ($_POST['activity'] ?? 0);
        $repository = new ActivityRepository($this->pms_db);
        $item = null;
        foreach ($repository->listActivities() as $candidate) {
            if ($candidate->id === $activityId) {
                $item = $candidate;
            }
        }
        if ($item === null || !$item->activity->standalone) {
            $this->redirect($path, 'MR_ERROR_ACTIVITY_GONE');
        }
        $back = ($item->path !== '' ? $item->path : $path) . '#mr-book-activity';

        $hotels = array_column($item->hotels !== [] ? $item->hotels : $repository->publishedHotels(), 'id');
        $hotelId = count($hotels) === 1 ? $hotels[0] : (int) ($_POST['hotel'] ?? 0);
        if (!in_array($hotelId, $hotels, true)) {
            $this->redirect($back, 'MR_ERROR_ACTIVITY_HOTEL');
        }
        $slot = is_string($_POST['slot'] ?? null) ? $_POST['slot'] : '';
        $adults = max(0, (int) ($_POST['adults'] ?? 0));
        $children = max(0, (int) ($_POST['children'] ?? 0));
        if (!preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/', $slot, $parts) || !Stay::isDate($parts[1]) || $adults + $children < 1) {
            $this->redirect($back, 'MR_ERROR_ACTIVITY_CHOICE');
        }

        // A session to come, with the places left once those of the cart are counted.
        $today = Stay::today();
        $now = (new \DateTimeImmutable('now', new \DateTimeZone(date_default_timezone_get())))->format('H:i');
        $booked = (new PricingRepository($this->pms_db, (int) PMS_LANG_ID))->activityParticipants([$activityId], $parts[1], $parts[1])[$activityId] ?? [];
        $session = $item->activity->slots($parts[1], $parts[1], $booked)[$slot] ?? null;
        if ($session === null || $parts[1] < $today || ($parts[1] === $today && $parts[2] < $now)) {
            $this->redirect($back, 'MR_ERROR_ACTIVITY_GONE');
        }
        $taken = 0;
        foreach ($cart->hotelId() === $hotelId ? $cart->activities() : [] as $chosen) {
            if ((int) $chosen['activity'] === $activityId && $chosen['date'] . ' ' . $chosen['time'] === $slot) {
                $taken += (int) $chosen['adults'] + (int) $chosen['children'];
            }
        }
        if ($adults + $children > $session['left'] - $taken) {
            $this->redirect($back, 'MR_ERROR_ACTIVITY_FULL');
        }
        try {
            $cart->bookActivity($hotelId, $activityId, $parts[1], $parts[2], $adults, $children, time());
        } catch (\InvalidArgumentException $exception) {
            $this->redirect($back, 'MR_ERROR_ACTIVITY_CHOICE');
        }
        $this->redirect($path);
    }

    private function book($myPage, Cart $cart, string $path): void
    {
        $details = CustomerDetails::fromPost($_POST);
        $rateKey = 'booking:' . (UrlUtils::clientIp() ?: 'unknown');
        if (($_POST['website'] ?? '') !== '' || RateLimiter::tooManyAttempts($rateKey, 5, 600)) {
            RateLimiter::hit($rateKey, 600);
            $this->checkout($myPage, $details, 'MR_ERROR_TOO_MANY');
            return;
        }
        $robot = BookingRecaptcha::check($this->pms_db, $_POST, BookingRecaptcha::BOOKING);
        if ($robot !== null) {
            RateLimiter::hit($rateKey, 600);
            $this->checkout($myPage, $details, $robot);
            return;
        }
        if (!$details->validate()) {
            $this->checkout($myPage, $details, 'MR_ERROR_DETAILS');
            return;
        }

        // The form sent a second time (double click, slow network): the booking is already made.
        $last = $_SESSION[self::LAST_KEY] ?? null;
        if ($cart->isEmpty() && is_array($last) && time() - (int) ($last['at'] ?? 0) <= self::LAST_TTL && is_string($last['link'] ?? null)) {
            UrlUtils::redirectLocal($last['link'], 303);
        }

        $catalog = new CatalogRepository($this->pms_db);
        $hotel = $cart->isEmpty() ? null : $catalog->findHotelById($cart->hotelId());
        if ($hotel === null) {
            $cart->clear();
            $this->redirect($path, 'MR_ERROR_CART_EMPTY');
        }
        $roomTitles = [];
        foreach ($hotel->rooms as $room) {
            $roomTitles[(int) $room->id] = (string) $room->title;
        }

        RateLimiter::hit($rateKey, 600);
        $payment = Settings::payment($this->pms_db, (int) $hotel->id);
        // The form always sends a method; without one, the first offered is taken.
        $method = is_string($_POST['payment'] ?? null) ? $_POST['payment'] : (string) ($payment->methods[0] ?? '');
        $service = new BookingService($this->pms_db, (int) PMS_LANG_ID);
        $result = $service->place(
            $cart,
            $details,
            $hotel,
            $roomTitles,
            (int) ($_POST['expected_total'] ?? -1),
            $method,
            $payment,
            isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null,
            Stay::today(),
            ViewHelper::text('MR_STANDARD_RATE', 'Standard rate')
        );
        if (!$result->isPlaced()) {
            $this->checkout($myPage, $details, $result->error, $result->quote);
            return;
        }
        // A booking of a visitor of the public demo, removed by its nightly reset.
        DemoVisitors::record($this->pms_db, 'pm_booking', (int) $result->id);

        $link = $path . '?' . http_build_query(['ref' => $result->reference, 'key' => $result->key]);
        $booking = (new BookingRepository($this->pms_db))->find($result->id);
        if ($booking !== null) {
            (new BookingMailer($this->pms_db))->sendNewBooking($booking, BookingMailer::hotelData($hotel), UrlUtils::absolute($link));
        }
        $_SESSION[self::BOOKED_KEY] = $result->reference;
        $_SESSION[self::LAST_KEY] = ['link' => $link, 'at' => time()];
        // Booked while signed in: the details left empty in the account are those of this booking
        // (not on the public demo, whose visitors share its public account).
        if (isset($_SESSION['user']['id']) && !DemoVisitors::isVisitor()) {
            (new AccountRepository($this->pms_db))->learn((int) $_SESSION['user']['id'], $details->values);
        }

        // The prepayment is paid at once on the page of the provider; that of a request, once the hotel has accepted it.
        if ($booking !== null && PaymentService::paysAtBooking($booking, $method)) {
            $this->startPayment($booking, $method, $link, (string) $hotel->title);
        }
        UrlUtils::redirectLocal($link, 303);
    }

    /**
     * Pay the prepayment of a booking from its page (again after a page left).
     */
    private function pay(string $path): void
    {
        $reference = is_string($_POST['ref'] ?? null) ? strtoupper(trim($_POST['ref'])) : '';
        $key = is_string($_POST['key'] ?? null) ? strtolower(trim($_POST['key'])) : '';
        $booking = (new BookingRepository($this->pms_db))->findForGuest($reference, $key);
        if ($booking === null) {
            $this->redirect($path, 'MR_ERROR_FORM_EXPIRED');
        }
        $link = $path . self::bookingQuery($booking);
        $hotel = (new CatalogRepository($this->pms_db))->findHotelById((int) $booking['id_hotel']);
        $this->startPayment($booking, is_string($_POST['payment'] ?? null) ? $_POST['payment'] : '', $link, $hotel !== null ? (string) $hotel->title : '');
        $this->redirect($link, 'MR_ERROR_PAYMENT_START');
    }

    /**
     * Send the guest to the payment page; back on the booking page with a
     * message when the provider cannot be reached.
     */
    private function startPayment(array $booking, string $method, string $link, string $hotelTitle): void
    {
        try {
            $url = (new PaymentService($this->pms_db))->start(
                $booking,
                $method,
                UrlUtils::absolute($link),
                $hotelTitle,
                defined('PMS_LANG_TAG') ? strtolower(substr((string) PMS_LANG_TAG, 0, 2)) : 'auto'
            );
        } catch (PaymentException $exception) {
            error_log('Multiresorts payment of ' . $booking['reference'] . ' not started: ' . $exception->getMessage());
            $this->redirect($link, 'MR_ERROR_PAYMENT_START');
        }
        // A form cannot redirect to another site (form-action 'self' covers its redirects):
        // the booking page of the site sends the guest on to the provider.
        if (!PaymentRedirect::remember($_SESSION, (string) $booking['reference'], $method, $url, time())) {
            error_log('Multiresorts payment of ' . $booking['reference'] . ' not started: unexpected address of the provider.');
            $this->redirect($link, 'MR_ERROR_PAYMENT_START');
        }
        UrlUtils::redirectLocal($link . '&pay=go', 303);
    }

    /**
     * Back from Stripe, PayPal or Xendit: the payment is checked with the provider,
     * then the booking page is shown with the outcome.
     */
    private function paymentReturn(array $booking, string $path): void
    {
        $service = new PaymentService($this->pms_db);
        try {
            switch ($_GET['payment']) {
                case PaymentMethod::STRIPE:
                    $outcome = $service->returnFromStripe($booking, is_string($_GET['session_id'] ?? null) ? $_GET['session_id'] : '');
                    break;
                case PaymentMethod::PAYPAL:
                    $outcome = $service->returnFromPayPal($booking, is_string($_GET['token'] ?? null) ? $_GET['token'] : '');
                    break;
                case PaymentMethod::XENDIT:
                    $invoiceId = is_string($_GET['id'] ?? null) ? $_GET['id'] : (is_string($_GET['invoice_id'] ?? null) ? $_GET['invoice_id'] : '');
                    $paymentId = is_numeric($_GET['payment_id'] ?? null) ? (int) $_GET['payment_id'] : 0;
                    $outcome = $service->returnFromXendit($booking, $invoiceId, $paymentId);
                    break;
                case 'cancelled':
                    $outcome = 'cancelled';
                    break;
                default:
                    $outcome = 'failed';
            }
        } catch (PaymentException $exception) {
            error_log('Multiresorts payment of ' . $booking['reference'] . ' not checked: ' . $exception->getMessage());
            $outcome = 'failed';
        }

        if ($outcome === 'paid') {
            $_SESSION[self::BOOKED_KEY] = $booking['reference'];
        }
        $notices = [
            'paid' => 'MR_PAYMENT_RECEIVED',
            'processing' => 'MR_PAYMENT_PROCESSING',
            'cancelled' => 'MR_PAYMENT_CANCELLED',
            'expired' => 'MR_PAYMENT_EXPIRED'
        ];
        $this->redirect($path . self::bookingQuery($booking), $notices[$outcome] ?? 'MR_PAYMENT_FAILED');
    }

    /**
     * Rooms chosen, their current prices and the guest form.
     */
    private function checkout($myPage, CustomerDetails $details, ?string $error = null, ?CartQuote $quote = null): void
    {
        ViewHelper::showCharged();
        parent::view($myPage, false);
        $view = CheckoutView::data($this->pms_db, new Cart($_SESSION, time()), is_string($_POST['payment'] ?? null) ? $_POST['payment'] : '');
        // Prices at the time of a refused booking, as they were checked.
        if ($quote !== null && $view['cartHotel'] !== null) {
            $view['cartQuote'] = $quote;
        }
        $this->viewData = array_merge($this->viewData, $view, [
            'details' => $details,
            'bookingError' => $error,
            'bookingNotice' => self::takeNotice(),
            'recaptchaKey' => BookingRecaptcha::siteKey($this->pms_db),
            'termsPath' => (new CatalogRepository($this->pms_db))->pageModelPath(self::TERMS_PAGE_MODEL),
            'demoNotice' => DemoVisitors::isVisitor()
        ]);
        $this->render($myPage->getPageTemplate());
    }

    /**
     * Guest form of the signed-in customer, filled in with the details of
     * their account; else empty.
     */
    public static function accountDetails($db): CustomerDetails
    {
        $userId = AuthHandler::isAuthenticated() ? (int) ($_SESSION['user']['id'] ?? 0) : 0;
        $profile = $userId > 0 ? (new UsersModel($db))->getProfile($userId) : null;
        if ($profile === null) {
            return CustomerDetails::blank();
        }

        return CustomerDetails::fromAccount($profile + (new AccountRepository($db))->customer($userId), $profile['email']);
    }

    /**
     * Message left by the last redirection (front text key), read once.
     */
    /**
     * Cancellation of a booking by its guest, from its page (reference and key):
     * while its terms allow it, confirmed by the guest; the payments made
     * online are refunded, the guest and the hotel are told by e-mail.
     */
    private function cancel(string $path): void
    {
        $rateKey = 'booking-cancel:' . (UrlUtils::clientIp() ?: 'unknown');
        $reference = is_string($_POST['ref'] ?? null) ? strtoupper(trim($_POST['ref'])) : '';
        $key = is_string($_POST['key'] ?? null) ? strtolower(trim($_POST['key'])) : '';
        $repository = new BookingRepository($this->pms_db);
        $booking = RateLimiter::tooManyAttempts($rateKey, 10, 600) ? null : $repository->findForGuest($reference, $key);
        if ($booking === null) {
            RateLimiter::hit($rateKey, 600);
            UrlUtils::err404('Unknown booking.');
            return;
        }
        $back = $path . self::bookingQuery($booking);
        $decision = GuestCancellation::evaluate($booking, $this->cancellationAllowed($booking), Stay::today());
        if (!$decision['possible']) {
            $this->redirect($back, 'MR_CANCEL_IMPOSSIBLE');
        }
        if (($_POST['confirm'] ?? '') !== '1') {
            $this->redirect($back . '#mr-cancel', 'MR_CANCEL_CONFIRM_REQUIRED');
        }
        RateLimiter::hit($rateKey, 600);
        if (!$repository->changeStatus((int) $booking['id'], (string) $booking['status'], BookingStatus::CANCELLED)) {
            $this->redirect($back, 'MR_CANCEL_IMPOSSIBLE');
        }
        $repository->markCancelledBy((int) $booking['id'], 'guest');
        $refunds = (new PaymentService($this->pms_db))->refundForCancellation($booking);
        $cancelled = $repository->find((int) $booking['id']) ?? $booking;
        $mailer = new BookingMailer($this->pms_db);
        $mailer->sendCancellationByGuest($cancelled, $mailer->hotel($cancelled), $mailer->guestLink($cancelled), $refunds);
        $this->redirect($back, 'MR_CANCEL_DONE');
    }

    /**
     * The setting of the hotel of a booking, else that of the site.
     */
    private function cancellationAllowed(array $booking): bool
    {
        $statement = $this->pms_db->prepare('SELECT online_cancellation FROM pm_hotel WHERE id = :id LIMIT 1');
        $statement->execute([':id' => (int) $booking['id_hotel']]);

        return GuestCancellation::allowedBy($statement->fetchColumn(), !empty(Settings::values($this->pms_db)['online_cancellation']));
    }

    /**
     * Review of a stay by its guest, from the page of the booking (reference
     * and key), while the stay may be reviewed: new or changed, it waits for
     * the check of the site, which is told by e-mail.
     */
    private function review(string $path): void
    {
        $booking = $this->postedBooking(self::REVIEW_RATE);
        $back = $path . self::bookingQuery($booking) . '#mr-review';
        if (!ReviewRules::evaluate($booking, $this->reviewsAllowed($booking), Stay::today())['possible']) {
            $this->redirect($back, 'MR_REVIEW_IMPOSSIBLE');
        }
        $form = ReviewRules::validate($_POST);
        if ($form['errors'] !== []) {
            $_SESSION[self::REVIEW_KEY] = ['booking' => (int) $booking['id'], 'values' => $form['values'], 'errors' => $form['errors']];
            $this->redirect($back, $form['errors'][0] === 'rating' ? 'MR_REVIEW_ERROR_RATING' : 'MR_REVIEW_ERROR_NAME');
        }
        // Each review saved is sent to the site to check: counted, as the unknown bookings.
        RateLimiter::hit(self::rateKey(self::REVIEW_RATE), 600);
        $reviews = new ReviewRepository($this->pms_db);
        if ($reviews->saveForBooking($booking, $form['values'], time())) {
            (new ReviewMailer($this->pms_db))->toCheck($booking, $reviews->forBooking((int) $booking['id']) ?? $form['values']);
        }
        $this->redirect($back, 'MR_REVIEW_THANKS');
    }

    /**
     * Review deleted by its guest, at any time.
     */
    private function deleteReview(string $path): void
    {
        $booking = $this->postedBooking(self::REVIEW_RATE);
        (new ReviewRepository($this->pms_db))->deleteForBooking((int) $booking['id']);
        $this->redirect($path . self::bookingQuery($booking) . '#mr-review', 'MR_REVIEW_DELETED');
    }

    /**
     * Booking named by the reference and the key of a form of its page; a
     * 404 otherwise, the unknown bookings of an address being limited.
     */
    private function postedBooking(string $scope): array
    {
        $rateKey = self::rateKey($scope);
        $reference = is_string($_POST['ref'] ?? null) ? strtoupper(trim($_POST['ref'])) : '';
        $key = is_string($_POST['key'] ?? null) ? strtolower(trim($_POST['key'])) : '';
        $booking = RateLimiter::tooManyAttempts($rateKey, 10, 600) ? null : (new BookingRepository($this->pms_db))->findForGuest($reference, $key);
        if ($booking === null) {
            RateLimiter::hit($rateKey, 600);
            UrlUtils::err404('Unknown booking.');
            exit;
        }

        return $booking;
    }

    private static function rateKey(string $scope): string
    {
        return $scope . ':' . (UrlUtils::clientIp() ?: 'unknown');
    }

    /**
     * The review of a booking on its page: the form while the stay may be
     * reviewed, else the review already written; null when there is nothing to show.
     *
     * @return array{decision:array,review:?array,values:array,errors:string[],notice:?string}|null
     */
    private function reviewState(array $booking, ?string $notice): ?array
    {
        $decision = ReviewRules::evaluate($booking, $this->reviewsAllowed($booking), Stay::today());
        $review = (new ReviewRepository($this->pms_db))->forBooking((int) $booking['id']);
        $flash = $_SESSION[self::REVIEW_KEY] ?? null;
        unset($_SESSION[self::REVIEW_KEY]);
        if (!$decision['possible'] && $review === null) {
            return null;
        }
        $flash = is_array($flash) && (int) ($flash['booking'] ?? 0) === (int) $booking['id'] ? $flash : [];
        $values = $flash['values'] ?? ($review !== null
            ? ['rating' => (int) $review['rating'], 'title' => (string) $review['title'], 'text' => (string) $review['text'], 'name' => (string) $review['name'], 'trip' => (string) $review['trip']]
            : ['rating' => 0, 'title' => '', 'text' => '', 'name' => ReviewRules::displayName((string) $booking['firstname'], (string) $booking['lastname']), 'trip' => '']);

        return ['decision' => $decision, 'review' => $review, 'values' => $values, 'errors' => $flash['errors'] ?? [], 'notice' => $notice];
    }

    /**
     * The setting of the hotel of a booking, else that of the site.
     */
    private function reviewsAllowed(array $booking): bool
    {
        $statement = $this->pms_db->prepare('SELECT reviews FROM pm_hotel WHERE id = :id LIMIT 1');
        $statement->execute([':id' => (int) $booking['id_hotel']]);

        return ReviewRules::allowedBy($statement->fetchColumn(), !empty(Settings::values($this->pms_db)['reviews']));
    }

    /**
     * Query of the page of a booking for its guest: its reference and its
     * key, and the account it was opened from, kept through its forms and
     * the payment pages.
     */
    private static function bookingQuery(array $booking): string
    {
        $query = ['ref' => $booking['reference'], 'key' => $booking['token']];
        if (self::fromAccount()) {
            $query['from'] = self::FROM_ACCOUNT;
        }

        return '?' . http_build_query($query);
    }

    /**
     * Whether the page of a booking was opened from My account, by a customer signed in.
     */
    private static function fromAccount(): bool
    {
        return ($_GET['from'] ?? '') === self::FROM_ACCOUNT && AuthHandler::isAuthenticated();
    }

    public static function takeNotice(): ?string
    {
        $notice = is_string($_SESSION[self::NOTICE_KEY] ?? null) ? $_SESSION[self::NOTICE_KEY] : null;
        unset($_SESSION[self::NOTICE_KEY]);

        return $notice;
    }

    private function pagePath($myPage): string
    {
        $path = (new CatalogRepository($this->pms_db))->pageModelPath(self::PAGE_MODEL);

        return $path !== '' ? $path : (string) ($myPage->path ?? '/');
    }

    /**
     * @return never
     */
    private function redirect(string $path, ?string $notice = null): void
    {
        if ($notice !== null) {
            $_SESSION[self::NOTICE_KEY] = $notice;
        }
        UrlUtils::redirectLocal($path, 303);
    }
}
