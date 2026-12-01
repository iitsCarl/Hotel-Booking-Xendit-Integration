<?php

namespace Pandao\Extensions\Multiresorts\Controllers;

use Pandao\Extensions\Multiresorts\Booking\SearchRequest;
use Pandao\Extensions\Multiresorts\Booking\SelectionInput;
use Pandao\Extensions\Multiresorts\Booking\SelectionService;
use Pandao\Extensions\Multiresorts\Booking\SelectionSummary;
use Pandao\Extensions\Multiresorts\Pricing\Stay;
use Pandao\Extensions\Multiresorts\Repositories\CatalogRepository;
use Pandao\Extensions\Multiresorts\ViewHelper;

/**
 * Prices of the rooms chosen on a hotel page, sent again at each change
 * (POST /{lang}/xhr/action/mr_selection, JSON body, CSRF token checked by
 * the router). Nothing is stored.
 */
final class SelectionXhr
{
    public const NAME = 'mr_selection';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function handle(): void
    {
        $input = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($input) ? $input : [];
        $ages = is_array($input['ages'] ?? null) ? array_values($input['ages']) : [];
        $today = Stay::today();
        $search = SearchRequest::fromQuery([
            'arrival' => $input['arrival'] ?? '',
            'departure' => $input['departure'] ?? '',
            'adults' => (string) ($input['adults'] ?? ''),
            'children' => (string) count($ages),
            'ages' => array_map('strval', $ages)
        ], $today);
        $hotel = $search->isValid() ? (new CatalogRepository($this->db))->findHotelById((int) ($input['hotel'] ?? 0)) : null;
        if ($hotel === null) {
            http_response_code(422);
            echo json_encode(['error' => ViewHelper::text('MR_ERROR_OFFER_GONE', 'This offer is no longer available.')]);
            return;
        }

        $service = new SelectionService($this->db, (int) PMS_LANG_ID);
        $context = $service->context((int) $hotel->id, $search);
        $units = array_values(array_filter(SelectionInput::units($input['units'] ?? []), static function (array $unit) use ($context) {
            return isset($context->rooms[$unit['room']]);
        }));
        $priced = $service->price($context, $search, $units, $today, ViewHelper::text('MR_STANDARD_RATE', 'Standard rate'));

        echo json_encode(SelectionSummary::build($priced, $search));
    }
}
