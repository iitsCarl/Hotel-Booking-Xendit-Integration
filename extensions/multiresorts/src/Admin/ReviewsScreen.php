<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;
use DevCarl\Extensions\Multiresorts\Repositories\ReviewRepository;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewMailer;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewRules;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Reviews of the hotels of the user (module=hotel_review&view=list): those
 * to check first. The administration publishes a review or refuses it for
 * one of the rules (the guest is told why); the hotel answers it, and
 * cannot remove it: a review is never refused because it is negative.
 */
class ReviewsScreen extends ModuleController
{
    private const MODULE = 'hotel_review';
    private const REPLY_LENGTH = 2000;

    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $this->assets['assets_css'][] = UrlUtils::extensionAsset('multiresorts', 'css/admin-reviews.css');
        $this->assets['assets_js'][] = UrlUtils::extensionAsset('multiresorts', 'js/admin-reviews.js');
    }

    public function list($action = '', $display = '')
    {
        $hotels = (new RatesAccess($this->pms_db, RatesAccess::language()))->hotels();
        $hotelId = (int) ($_POST['hotel'] ?? $_GET['hotel'] ?? 0);
        $hotelId = isset($hotels[$hotelId]) ? $hotelId : 0;
        $status = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ReviewRules::STATUSES, true) ? $_GET['status'] : '';
        $back = 'module=' . self::MODULE . '&view=list' . ($hotelId > 0 ? '&hotel=' . $hotelId : '') . ($status !== '' ? '&status=' . $status : '');
        if (in_array($action, ['publish', 'refuse', 'reply', 'delete'], true)) {
            $id = $this->act($action, array_keys($hotels));
            header('Location: ' . $back . ($id > 0 && $action !== 'delete' ? '#review-' . $id : ''), true, 303);
            exit;
        }
        $reviews = new ReviewRepository($this->pms_db);
        $ids = $hotelId > 0 ? [$hotelId] : array_keys($hotels);
        $this->viewData = array_merge($this->viewData, [
            'reviewHotels' => $hotels,
            'reviewHotelId' => $hotelId,
            'reviewStatus' => $status,
            'reviewList' => $reviews->forHotels($ids, $status),
            'reviewPending' => $reviews->countPending($ids),
            'reviewSummaries' => $reviews->summaries($ids),
            'reviewEnabled' => $this->reviewsEnabled($ids),
            'reviewModerate' => $this->adminContext->can(self::MODULE, 'publish'),
            'reviewDelete' => $this->adminContext->can(self::MODULE, 'delete'),
            'reviewSettingsUrl' => ($_SESSION['user']['type'] ?? '') === 'administrator' ? 'module=extensions&view=settings&display=' . Settings::SCOPE : '',
            'csrf_token' => Csrf::generateToken()
        ]);
        $this->render('list', 'module', $this->module->name);
    }

    public function form($action = '', $display = '')
    {
        header('Location: module=' . self::MODULE . '&view=list', true, 303);
        exit;
    }

    /**
     * @param int[] $hotelIds Hotels of the user.
     * @return int Id of the review acted on, 0 when refused.
     */
    private function act(string $action, array $hotelIds): int
    {
        $texts = $this->adminContext->texts ?? [];
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $texts['BAD_TOKEN1'] ?? 'The security token is invalid.';
            return 0;
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_DEMO'] ?? 'This action is disabled in the demo mode';
            return 0;
        }
        $permission = ['publish' => 'publish', 'refuse' => 'publish', 'reply' => 'edit', 'delete' => 'delete'][$action];
        $repository = new ReviewRepository($this->pms_db);
        $review = $repository->find((int) ($_POST['id'] ?? 0));
        if ($review === null || !in_array((int) $review['id_hotel'], $hotelIds, true) || !$this->adminContext->can(self::MODULE, $permission)) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_ACCESS'] ?? 'This item does not exist or belongs to another hotel.';
            return 0;
        }
        $id = (int) $review['id'];
        switch ($action) {
            case 'publish':
            case 'refuse':
                $reason = is_string($_POST['reason'] ?? null) && in_array($_POST['reason'], ReviewRules::REASONS, true) ? $_POST['reason'] : null;
                if ($action === 'refuse' && $reason === null) {
                    $_SESSION['msg_error'][] = $texts['MR_REVIEW_REASON_REQUIRED'] ?? 'Choose why the review is refused: the guest is told.';
                    return $id;
                }
                if (!$repository->moderate($id, $action === 'publish' ? ReviewRules::PUBLISHED : ReviewRules::REFUSED, $reason, time())) {
                    return $id;
                }
                $booking = $review['id_booking'] !== null ? (new BookingRepository($this->pms_db))->find((int) $review['id_booking']) : null;
                if ($booking !== null) {
                    (new ReviewMailer($this->pms_db))->moderated($booking, $repository->find($id) ?? $review);
                }
                $_SESSION['msg_success'][] = $action === 'publish'
                    ? ($texts['MR_REVIEW_DONE_PUBLISHED'] ?? 'The review is published.')
                    : ($texts['MR_REVIEW_DONE_REFUSED'] ?? 'The review is refused. The guest is told why and may change it.');
                break;
            case 'reply':
                $reply = is_string($_POST['reply'] ?? null) ? mb_substr(trim(strip_tags($_POST['reply'])), 0, self::REPLY_LENGTH) : '';
                if ($repository->reply($id, $reply, (int) ($_SESSION['user']['id'] ?? 0), time())) {
                    $_SESSION['msg_success'][] = $reply !== ''
                        ? ($texts['MR_REVIEW_DONE_REPLY'] ?? 'Your answer is saved. It is shown under the review once published.')
                        : ($texts['MR_REVIEW_DONE_REPLY_REMOVED'] ?? 'Your answer is removed.');
                }
                break;
            case 'delete':
                if ($repository->delete($id)) {
                    $_SESSION['msg_success'][] = $texts['MR_REVIEW_DONE_DELETED'] ?? 'The review is deleted.';
                }
                break;
        }

        return $id;
    }

    /**
     * Whether one of these hotels asks for reviews: its own setting, else that of the site.
     *
     * @param int[] $hotelIds
     */
    private function reviewsEnabled(array $hotelIds): bool
    {
        $site = !empty(Settings::values($this->pms_db)['reviews']);
        if ($hotelIds === []) {
            return $site;
        }
        $params = [];
        foreach (array_values($hotelIds) as $index => $id) {
            $params[':hotel' . $index] = (int) $id;
        }
        $statement = $this->pms_db->prepare('SELECT DISTINCT id, reviews FROM pm_hotel WHERE id IN (' . implode(', ', array_keys($params)) . ')');
        $statement->execute($params);
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (ReviewRules::allowedBy($row['reviews'] ?? null, $site)) {
                return true;
            }
        }

        return false;
    }
}
