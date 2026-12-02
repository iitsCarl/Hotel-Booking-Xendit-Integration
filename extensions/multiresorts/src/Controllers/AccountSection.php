<?php

namespace DevCarl\Extensions\Multiresorts\Controllers;

use DevCarl\Common\Models\UsersModel;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Account\GuestBookings;
use DevCarl\Extensions\Multiresorts\Account\OwnerApplication;
use DevCarl\Extensions\Multiresorts\Account\OwnerDesk;
use DevCarl\Extensions\Multiresorts\Edition;
use DevCarl\Extensions\Multiresorts\Booking\CustomerDetails;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\AccountRepository;
use DevCarl\Extensions\Multiresorts\Repositories\CatalogRepository;
use DevCarl\Extensions\Multiresorts\Repositories\OwnerRequestRepository;
use DevCarl\Extensions\Multiresorts\Settings;
use DevCarl\Extensions\Multiresorts\Models\Hotel;
use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * Customer area, in the "My account" page of DevCarl CMS once signed in
 * (front.account action): the bookings of the customer, then their details,
 * which fill in their next bookings, and when the settings allow it the
 * application of a hotel owner. The forms are sent to system routes, which
 * save them and go back to the page.
 */
final class AccountSection
{
    public const SAVE_PATH = 'multiresorts/account';
    public const OWNER_PATH = 'multiresorts/account/owner';
    private const FLASH = 'mr_account_flash';
    private const TABS = ['bookings', 'details', 'owner'];

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * front.account action.
     */
    public function render($myPage, $siteContext): void
    {
        // The bookings of the customer: in the currency they were paid in.
        ViewHelper::showCharged();
        $userId = (int) ($_SESSION['user']['id'] ?? 0);
        $profile = (new UsersModel($this->db))->getProfile($userId);
        if ($profile === null) {
            return;
        }
        $flash = $_SESSION[self::FLASH] ?? null;
        unset($_SESSION[self::FLASH]);
        $flash = is_array($flash) ? $flash : [];

        $repository = new AccountRepository($this->db);
        $tab = in_array($_GET['tab'] ?? '', self::TABS, true) ? (string) $_GET['tab'] : (string) ($flash['tab'] ?? 'bookings');
        $details = isset($flash['values']) && is_array($flash['values'])
            ? CustomerDetails::fromAccount($flash['values'], $profile['email'])
            : CustomerDetails::fromAccount($profile + $repository->customer($userId), $profile['email']);
        $details->errors = isset($flash['errors']) && is_array($flash['errors']) ? $flash['errors'] : [];

        // The application of an owner: offered to registered accounts, and shown to those who sent one.
        $ownerLatest = (new OwnerRequestRepository($this->db))->latestFor($userId);
        $ownerTab = !Edition::isResort() && !empty(Settings::values($this->db)['owner_applications'])
            && ($profile['type'] === OwnerApplication::APPLICANT_TYPE || $ownerLatest !== null);
        if ($tab === 'owner' && !$ownerTab) {
            $tab = 'bookings';
        }
        $ownerForm = isset($flash['owner']) && is_array($flash['owner'])
            ? OwnerApplication::fromPost($flash['owner'])
            : OwnerApplication::fromPost(['phone' => $details->values['phone'], 'city' => $details->values['city'], 'country' => $details->values['country']]);
        $ownerForm->errors = isset($flash['ownerErrors']) && is_array($flash['ownerErrors']) ? $flash['ownerErrors'] : [];

        $today = Stay::today();
        $catalog = new CatalogRepository($this->db, (int) PMS_LANG_ID);
        $bookings = GuestBookings::split($repository->bookings($userId, $profile['email']), $today);
        $account = [
            'profile' => $profile,
            'tab' => $tab,
            'details' => $details,
            'notice' => (string) ($flash['notice'] ?? ''),
            'bookings' => $bookings,
            'hotels' => $this->hotels($catalog, array_merge($bookings['upcoming'], $bookings['past'])),
            'today' => $today,
            'pagePath' => (string) $myPage->path,
            'saveUrl' => rtrim(DOCBASE, '/') . '/' . self::SAVE_PATH,
            'owner' => [
                'tab' => $ownerTab,
                'latest' => $ownerLatest,
                'canApply' => OwnerApplication::canApply($profile['type'], $ownerLatest),
                'form' => $ownerForm,
                'url' => rtrim(DOCBASE, '/') . '/' . self::OWNER_PATH
            ],
            'bookingPath' => $catalog->pageModelPath(BookingController::PAGE_MODEL),
            'stayLink' => $catalog->stayLink(),
            // The role of the account, which the administration gave it maybe after this session began.
            'adminUrl' => in_array((string) $profile['type'], AuthHandler::adminRoles(), true) ? rtrim(DOCBASE, '/') . '/' . PMS_ADMIN_FOLDER . '/' : '',
            'csrf' => Csrf::generateToken()
        ];
        ViewHelper::addStyles();
        require UrlUtils::getFromTemplate('views/partials/multiresorts_account.php', false);
    }

    /**
     * POST multiresorts/account: saves the details of the signed-in customer,
     * then goes back to their page (Post/Redirect/Get).
     */
    public function save(): void
    {
        $back = self::back($_POST['back'] ?? null);
        if (!AuthHandler::isAuthenticated() || !Csrf::verifyToken('post')) {
            UrlUtils::redirectLocal($back, 303);
        }
        self::refuseOnDemo($back, 'details');
        $userId = (int) ($_SESSION['user']['id'] ?? 0);
        $users = new UsersModel($this->db);
        if ($users->getProfile($userId) === null) {
            UrlUtils::redirectLocal($back, 303);
        }

        $details = CustomerDetails::fromPost($_POST);
        $values = $details->accountValues();
        if (!$details->validateAccount()) {
            $_SESSION[self::FLASH] = ['tab' => 'details', 'values' => $values, 'errors' => $details->errors];
            UrlUtils::redirectLocal($back . '?tab=details', 303);
        }
        $saved = $users->updateProfile($userId, $values)
            && (new AccountRepository($this->db))->saveCustomer($userId, $values);
        $_SESSION[self::FLASH] = ['tab' => 'details', 'notice' => $saved ? 'MR_DETAILS_SAVED' : 'MR_ERROR_SAVE'];
        if (!$saved) {
            $_SESSION[self::FLASH]['values'] = $values;
        }
        UrlUtils::redirectLocal($back . '?tab=details', 303);
    }

    /**
     * POST multiresorts/account/owner: records the application of a hotel
     * owner, then goes back to their page.
     */
    public function apply(): void
    {
        $back = self::back($_POST['back'] ?? null);
        if (!AuthHandler::isAuthenticated() || !Csrf::verifyToken('post') || empty(Settings::values($this->db)['owner_applications'])) {
            UrlUtils::redirectLocal($back, 303);
        }
        self::refuseOnDemo($back, 'owner');
        $profile = (new UsersModel($this->db))->getProfile((int) ($_SESSION['user']['id'] ?? 0));
        if ($profile === null) {
            UrlUtils::redirectLocal($back, 303);
        }
        $application = OwnerApplication::fromPost($_POST);
        if (!$application->validate()) {
            $_SESSION[self::FLASH] = ['tab' => 'owner', 'owner' => $application->values, 'ownerErrors' => $application->errors];
            UrlUtils::redirectLocal($back . '?tab=owner', 303);
        }
        $lang = (int) ($_POST['lang'] ?? 0);
        $sent = (new OwnerDesk($this->db))->submit($profile, $application, $lang, time()) > 0;
        $_SESSION[self::FLASH] = $sent
            ? ['tab' => 'owner', 'notice' => 'MR_OWNER_SENT']
            : ['tab' => 'owner', 'notice' => 'MR_ERROR_OWNER', 'owner' => $application->values];
        UrlUtils::redirectLocal($back . '?tab=owner', 303);
    }

    /**
     * The public demo shares its customer account: nobody changes it.
     */
    private static function refuseOnDemo(string $back, string $tab): void
    {
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION[self::FLASH] = ['tab' => $tab, 'notice' => 'MR_ERROR_DEMO'];
            UrlUtils::redirectLocal($back . '?tab=' . $tab, 303);
        }
    }

    /**
     * Page to go back to after a form: a path of this site, without its
     * query; the home page otherwise.
     *
     * @param mixed $value
     */
    public static function back($value): string
    {
        $value = is_string($value) ? $value : '';

        return preg_match('~^/(?![/\\\\])[^?#]*~', $value, $match) === 1 ? $match[0] : '/';
    }

    /**
     * Hotels of the bookings, by id, in the language of the page.
     *
     * @param array<int,array<string,mixed>> $bookings
     * @return array<int,Hotel>
     */
    private function hotels(CatalogRepository $catalog, array $bookings): array
    {
        $hotels = [];
        foreach (array_unique(array_map(static function (array $booking): int {
            return (int) $booking['id_hotel'];
        }, $bookings)) as $hotelId) {
            $hotel = $catalog->findHotelById($hotelId);
            if ($hotel !== null) {
                $hotels[$hotelId] = $hotel;
            }
        }

        return $hotels;
    }
}
