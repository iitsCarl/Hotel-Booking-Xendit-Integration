<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Booking\AvailabilityRequests;
use DevCarl\Extensions\Multiresorts\Repositories\AvailabilityRequestRepository;
use DevCarl\Extensions\Multiresorts\Booking\RequestPolicy;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Requests of the guests for stays that could not be booked
 * (module=availability_request&view=list), for the hotels of the user: the
 * new ones first, the oldest first. The hotel answers the guest, then marks
 * the request answered, or turns it into a booking in the booking form,
 * filled in with the request.
 */
class AvailabilityRequestsScreen extends ModuleController
{
    public function list($action = '', $display = '')
    {
        $hotels = (new RatesAccess($this->pms_db, RatesAccess::language()))->hotels();
        $hotelId = (int) ($_POST['hotel'] ?? $_GET['hotel'] ?? 0);
        $hotelId = isset($hotels[$hotelId]) ? $hotelId : 0;
        $back = 'module=availability_request&view=list' . ($hotelId > 0 ? '&hotel=' . $hotelId : '');
        if (in_array($action, ['answered', 'reopen'], true)) {
            $this->act($action, array_keys($hotels));
            header('Location: ' . $back, true, 303);
            exit;
        }
        $requests = new AvailabilityRequestRepository($this->pms_db);
        $this->viewData = array_merge($this->viewData, [
            'requestHotels' => $hotels,
            'requestHotelId' => $hotelId,
            'requestList' => $requests->forHotels($hotelId > 0 ? [$hotelId] : array_keys($hotels)),
            'requestEnabled' => $this->requestsEnabled($hotelId > 0 ? [$hotelId] : array_keys($hotels)),
            'requestSettingsUrl' => ($_SESSION['user']['type'] ?? '') === 'administrator' ? 'module=extensions&view=settings&display=' . Settings::SCOPE : '',
            'csrf_token' => Csrf::generateToken()
        ]);
        $this->render('list', 'module', $this->module->name);
    }

    public function form($action = '', $display = '')
    {
        header('Location: module=availability_request&view=list', true, 303);
        exit;
    }

    /**
     * @param int[] $hotelIds Hotels of the user.
     */
    private function act(string $action, array $hotelIds): void
    {
        $texts = $this->adminContext->texts ?? [];
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $texts['BAD_TOKEN1'] ?? 'The security token is invalid.';
            return;
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_DEMO'] ?? 'This action is disabled in the demo mode';
            return;
        }
        $repository = new AvailabilityRequestRepository($this->pms_db);
        $request = $repository->find((int) ($_POST['id'] ?? 0));
        if ($request === null || !in_array((int) $request['id_hotel'], $hotelIds, true)) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_ACCESS'] ?? 'This item does not exist or belongs to another hotel.';
            return;
        }
        $status = $action === 'answered' ? AvailabilityRequests::ANSWERED : AvailabilityRequests::NEW;
        if ($repository->setStatus((int) $request['id'], $status, (int) ($_SESSION['user']['id'] ?? 0), time())) {
            $_SESSION['msg_success'][] = $action === 'answered'
                ? ($texts['MR_REQUEST_MARKED_ANSWERED'] ?? 'The request is marked as answered.')
                : ($texts['MR_REQUEST_REOPENED'] ?? 'The request is waiting for an answer again.');
        }
    }

    /**
     * Whether guests can send requests to one of these hotels: their own
     * setting, else that of the site.
     *
     * @param int[] $hotelIds
     */
    private function requestsEnabled(array $hotelIds): bool
    {
        $site = !empty(Settings::values($this->pms_db)['availability_requests']);
        if ($hotelIds === []) {
            return $site;
        }
        $params = [];
        foreach (array_values($hotelIds) as $index => $id) {
            $params[':hotel' . $index] = (int) $id;
        }
        $statement = $this->pms_db->prepare('SELECT DISTINCT id, availability_requests FROM pm_hotel WHERE id IN (' . implode(', ', array_keys($params)) . ')');
        $statement->execute($params);
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (RequestPolicy::allowed($row['availability_requests'] ?? null, $site)) {
                return true;
            }
        }

        return false;
    }
}
