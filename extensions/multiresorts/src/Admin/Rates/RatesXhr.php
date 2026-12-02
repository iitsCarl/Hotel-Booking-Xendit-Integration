<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Rates;

use DevCarl\Admin\Models\AdminContext;

/**
 * Writes of the rates screen (POST /{admin}/xhr/mr_rates, JSON body). The
 * router has checked the session, the CSRF token and the edit permission on
 * the rate module; this handler checks that the hotel belongs to the user.
 */
final class RatesXhr
{
    public const NAME = 'mr_rates';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function handle(): void
    {
        $texts = AdminContext::get()->texts;
        $reply = static function (int $status, array $body): void {
            http_response_code($status);
            echo json_encode($body);
        };
        $error = static function (int $status, string $key) use ($reply, $texts): void {
            $reply($status, ['error' => ['code' => $key, 'message' => (string) ($texts[$key] ?? $key)]]);
        };

        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $error(403, 'MR_ERROR_DEMO');
            return;
        }

        $input = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($input) ? $input : [];
        $hotelId = (int) ($input['hotel'] ?? 0);
        $lang = RatesAccess::language();
        if (!(new RatesAccess($this->db, $lang))->canManage($hotelId)) {
            $error(403, 'MR_ERROR_ACCESS');
            return;
        }

        $store = new RatesStore($this->db, $lang);
        $action = (string) ($input['action'] ?? '');
        $id = (int) ($input['id'] ?? 0);
        try {
            switch ($action) {
                case 'save_period':
                    $result = $store->savePeriod($hotelId, $input);
                    break;
                case 'update_rate':
                    $store->updateRate($hotelId, $id, $input);
                    $result = [];
                    break;
                case 'update_rule':
                    $store->updateRestriction($hotelId, $id, $input);
                    $result = [];
                    break;
                case 'delete':
                    $ids = is_array($input['ids'] ?? null) ? $input['ids'] : [$id];
                    $result = ['removed' => $store->delete($hotelId, (string) ($input['type'] ?? ''), $ids)];
                    break;
                case 'save_profile':
                    $roomId = isset($input['room']) && $input['room'] !== null ? (int) $input['room'] : null;
                    $store->saveProfile($hotelId, $roomId, is_array($input['occupancy'] ?? null) ? $input['occupancy'] : []);
                    $result = [];
                    break;
                case 'copy_season':
                    $result = $store->copySeason($hotelId, $input);
                    break;
                default:
                    $error(400, 'MR_ERROR_ACCESS');
                    return;
            }
        } catch (RatesInputException $exception) {
            $error(422, $exception->getMessage());
            return;
        } catch (\Throwable $exception) {
            error_log('Multiresorts rates: ' . $exception->getMessage());
            $error(500, 'MR_ERROR_SAVE');
            return;
        }

        $reply(200, ['success' => true, 'result' => $result, 'message' => (string) ($texts['MR_SAVED'] ?? 'Saved')]);
    }
}
