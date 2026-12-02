<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Bookings;

use DevCarl\Admin\Models\AdminContext;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Repositories\PlanningRepository;

/**
 * Moves of the planning (POST /{admin}/xhr/mr_planning, JSON body): a room
 * booked goes to another room of the same type, free over its stay. The
 * router has checked the session, the CSRF token and the edit permission on
 * the booking module; this handler checks that the hotel belongs to the user.
 */
final class PlanningXhr
{
    public const NAME = 'mr_planning';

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
        $error = static function (int $status, string $key, string $fallback) use ($reply, $texts): void {
            $reply($status, ['error' => ['code' => $key, 'message' => (string) ($texts[$key] ?? $fallback)]]);
        };

        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $error(403, 'MR_ERROR_DEMO', 'Changes are disabled in the demo.');
            return;
        }

        $input = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($input) ? $input : [];
        if (($input['action'] ?? '') !== 'move') {
            $error(400, 'MR_ERROR_ACCESS', 'Access denied.');
            return;
        }

        $repository = new PlanningRepository($this->db);
        $line = $repository->line((int) ($input['line'] ?? 0));
        $hotels = (new RatesAccess($this->db, RatesAccess::language()))->hotels();
        if ($line === null || !isset($hotels[(int) $line['id_hotel']]) || !in_array($line['status'], BookingStatus::HOLDING_ROOMS, true)) {
            $error(403, 'MR_ERROR_ACCESS', 'Access denied.');
            return;
        }

        if ($line['id_calendar'] !== null) {
            $error(409, 'MR_ERROR_MOVE_IMPORTED', 'A stay of a platform stays on the room of its calendar.');
            return;
        }

        $unit = (int) ($input['unit'] ?? 0);
        $rooms = $repository->rooms((int) $line['id_hotel'], RatesAccess::language());
        $stock = $rooms[(int) $line['id_room']]['stock'] ?? 0;
        if ($unit < 1 || $unit > $stock) {
            $error(422, 'MR_ERROR_MOVE_ROOM', 'A booking can only move to another room of the same type.');
            return;
        }
        if ($repository->unitTaken((int) $line['id_room'], $unit, (int) $line['arrival'], (int) $line['departure'], (int) $line['line'])) {
            $error(409, 'MR_ERROR_ROOM_TAKEN', 'This room is already booked over these dates.');
            return;
        }

        try {
            $repository->moveLine((int) $line['line'], $unit);
        } catch (\Throwable $exception) {
            error_log('Multiresorts planning: ' . $exception->getMessage());
            $error(500, 'MR_ERROR_SAVE', 'The changes could not be saved.');
            return;
        }

        $reply(200, ['success' => true, 'message' => (string) ($texts['MR_ROOM_MOVED'] ?? 'The booking has been moved.')]);
    }
}
