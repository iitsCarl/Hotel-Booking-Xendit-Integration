<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Rates;

use PDO;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Reads and writes of the rates screen: rate periods, restrictions, closings
 * and occupancy pricing of a hotel and its rooms. Callers check that the user
 * may manage the hotel; every write checks that the rooms belong to it.
 */
final class RatesStore
{
    /** @var PDO */
    private $db;
    /** @var int */
    private $lang;

    public function __construct($db, int $lang)
    {
        $this->db = $db;
        $this->lang = $lang;
    }

    /**
     * @return array<int,array{id:int,title:string,stock:int,pricing:array}> Rooms of the hotel, in order.
     */
    public function rooms(int $hotelId): array
    {
        $trash = DbUtils::dbTrashExclusion($this->db, 'room', 'r');
        $rooms = [];
        foreach ($this->fetchAll(
            'SELECT r.id, r.title, r.stock, r.checked, r.pricing_people, r.pricing_extra_adult, r.pricing_extra_child, r.pricing_children'
            . ' FROM pm_room r WHERE r.id_hotel = :hotel AND r.lang = :lang' . ($trash !== '' ? ' AND ' . $trash : '') . ' ORDER BY r.`rank`, r.id',
            [':hotel' => $hotelId, ':lang' => $this->lang]
        ) as $row) {
            $rooms[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'stock' => (int) $row['stock'],
                'published' => (int) $row['checked'] === 1,
                'pricing' => self::pricingRow($row)
            ];
        }

        return $rooms;
    }

    /**
     * @return array{people:?int,extra_adult:?string,extra_child:?string,children:?string}
     */
    public function hotelPricing(int $hotelId): array
    {
        $row = $this->fetchAll(
            'SELECT pricing_people, pricing_extra_adult, pricing_extra_child, pricing_children FROM pm_hotel WHERE id = :hotel ORDER BY lang = :lang DESC LIMIT 1',
            [':hotel' => $hotelId, ':lang' => $this->lang]
        )[0] ?? [];

        return self::pricingRow($row);
    }

    /**
     * @return array<int,array> Rate periods of the hotel, by room then start date.
     */
    public function periods(int $hotelId): array
    {
        return $this->fetchAll('SELECT * FROM pm_rate WHERE id_hotel = :hotel ORDER BY id_room, start_date, id', [':hotel' => $hotelId]);
    }

    /**
     * @return array<int,array>
     */
    public function restrictions(int $hotelId): array
    {
        return $this->fetchAll('SELECT * FROM pm_restriction WHERE id_hotel = :hotel ORDER BY start_date, id', [':hotel' => $hotelId]);
    }

    /**
     * @return array<int,array>
     */
    public function closings(int $hotelId): array
    {
        return $this->fetchAll('SELECT * FROM pm_room_closing WHERE id_hotel = :hotel ORDER BY start_date, id', [':hotel' => $hotelId]);
    }

    /**
     * Apply the sections of the period panel to the selected rooms and dates:
     * a rate period per room, one restriction, a closing per room.
     *
     * @return array{rates:int,rules:int,closings:int}
     */
    public function savePeriod(int $hotelId, array $input): array
    {
        [$start, $end] = RatesInput::period($input['start'] ?? null, $input['end'] ?? null);
        $roomIds = $this->hotelRooms($hotelId, $input['rooms'] ?? null);
        $counts = ['rates' => 0, 'rules' => 0, 'closings' => 0];

        $rate = null;
        if (isset($input['price']) && is_array($input['price'])) {
            $rate = $this->rateValues($input['price'], $input['occupancy'] ?? null);
        } elseif (isset($input['occupancy'])) {
            throw new RatesInputException('MR_ERROR_OCCUPANCY_PRICE');
        }
        $rules = isset($input['rules']) && is_array($input['rules']) ? RatesInput::rules($input['rules']) : null;
        if ($rules !== null && count(array_filter($rules, static function ($value) {
            return $value !== null;
        })) === 0) {
            $rules = null;
        }
        $closed = isset($input['closing']) && is_array($input['closing'])
            ? RatesInput::integer($input['closing']['quantity'] ?? null, 1, 999, 'MR_ERROR_CLOSING')
            : null;
        if ($rate === null && $rules === null && $closed === null) {
            throw new RatesInputException('MR_ERROR_NOTHING');
        }

        $this->transaction(function () use ($hotelId, $roomIds, $start, $end, $rate, $rules, $closed, $input, &$counts) {
            foreach ($roomIds as $roomId) {
                if ($rate !== null) {
                    $this->insert('pm_rate', array_merge($rate, [
                        'id_hotel' => $hotelId,
                        'id_room' => $roomId,
                        'start_date' => self::timestamp($start),
                        'end_date' => self::timestamp($end),
                        'checked' => 1
                    ]));
                    $counts['rates']++;
                }
                if ($closed !== null) {
                    $this->insert('pm_room_closing', [
                        'id_hotel' => $hotelId,
                        'id_room' => $roomId,
                        'start_date' => self::timestamp($start),
                        'end_date' => self::timestamp($end),
                        'quantity' => $closed,
                        'note' => mb_substr(trim((string) ($input['closing']['note'] ?? '')), 0, 250),
                        'checked' => 1
                    ]);
                    $counts['closings']++;
                }
            }
            if ($rules !== null) {
                $this->insert('pm_restriction', array_merge($rules, [
                    'id_hotel' => $hotelId,
                    'rooms' => $this->roomsColumn($hotelId, $roomIds),
                    'start_date' => self::timestamp($start),
                    'end_date' => self::timestamp($end),
                    'checked' => 1
                ]));
                $counts['rules']++;
            }
        });

        return $counts;
    }

    public function updateRate(int $hotelId, int $rateId, array $input): void
    {
        $row = $this->row('pm_rate', $hotelId, $rateId);
        [$start, $end] = RatesInput::period($input['start'] ?? null, $input['end'] ?? null);
        if (!isset($input['price']) || !is_array($input['price'])) {
            throw new RatesInputException('MR_ERROR_PRICE');
        }

        $this->update('pm_rate', $rateId, array_merge($this->rateValues($input['price'], $input['occupancy'] ?? null), [
            'id_room' => $this->hotelRooms($hotelId, [(int) $row['id_room']])[0],
            'start_date' => self::timestamp($start),
            'end_date' => self::timestamp($end)
        ]));
    }

    public function updateRestriction(int $hotelId, int $restrictionId, array $input): void
    {
        $this->row('pm_restriction', $hotelId, $restrictionId);
        [$start, $end] = RatesInput::period($input['start'] ?? null, $input['end'] ?? null);
        $roomIds = $this->hotelRooms($hotelId, $input['rooms'] ?? null);

        $this->update('pm_restriction', $restrictionId, array_merge(RatesInput::rules($input['rules'] ?? []), [
            'rooms' => $this->roomsColumn($hotelId, $roomIds),
            'start_date' => self::timestamp($start),
            'end_date' => self::timestamp($end)
        ]));
    }

    /**
     * Delete rate periods, restrictions or closings of the hotel.
     *
     * @param int[] $ids
     */
    public function delete(int $hotelId, string $type, array $ids): int
    {
        $tables = ['rate' => 'pm_rate', 'rule' => 'pm_restriction', 'closing' => 'pm_room_closing'];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
            return $id > 0;
        })));
        if (!isset($tables[$type]) || $ids === [] || count($ids) > 500) {
            throw new RatesInputException('MR_ERROR_ACCESS');
        }
        foreach ($ids as $id) {
            $this->row($tables[$type], $hotelId, $id);
        }

        [$in, $params] = self::idList($ids, 'item');
        $statement = $this->db->prepare("DELETE FROM {$tables[$type]} WHERE id_hotel = :hotel AND id IN ({$in})");
        $statement->execute($params + [':hotel' => $hotelId]);

        return $statement->rowCount();
    }

    /**
     * Occupancy pricing of the hotel (room id null) or of one of its rooms.
     */
    public function saveProfile(int $hotelId, ?int $roomId, array $input): void
    {
        $occupancy = RatesInput::occupancy($input);
        $values = [
            ':people' => $occupancy['people'],
            ':adult' => $occupancy['extra_adult'],
            ':child' => $occupancy['extra_child'],
            ':children' => $occupancy['children'],
            ':hotel' => $hotelId
        ];
        $set = 'pricing_people = :people, pricing_extra_adult = :adult, pricing_extra_child = :child, pricing_children = :children';

        if ($roomId === null) {
            $statement = $this->db->prepare("UPDATE pm_hotel SET {$set} WHERE id = :hotel");
        } else {
            $values[':room'] = $this->hotelRooms($hotelId, [$roomId])[0];
            $statement = $this->db->prepare("UPDATE pm_room SET {$set} WHERE id = :room AND id_hotel = :hotel");
        }
        if (!$statement->execute($values)) {
            throw new \RuntimeException('Unable to save the occupancy pricing.');
        }
    }

    /**
     * Copy the rate periods (and optionally the restrictions) of a source
     * period to a target start date, with a price adjustment.
     *
     * @return array{rates:int,rules:int,removed:int}
     */
    public function copySeason(int $hotelId, array $input): array
    {
        [$sourceStart, $sourceEnd] = RatesInput::period($input['source_start'] ?? null, $input['source_end'] ?? null);
        $targetStart = RatesInput::date($input['target_start'] ?? null);
        $offset = Stay::daysBetween($sourceStart, $targetStart);
        if ($offset === 0) {
            throw new RatesInputException('MR_ERROR_COPY');
        }
        $targetEnd = Stay::addDays($sourceEnd, $offset);
        $roomIds = $this->hotelRooms($hotelId, $input['rooms'] ?? null);
        $percent = $input['percent'] ?? 0;
        if (!is_numeric($percent) || (float) $percent < -90 || (float) $percent > 500) {
            throw new RatesInputException('MR_ERROR_COPY');
        }
        $factor = 1 + (float) $percent / 100;
        $rounding = ($input['rounding'] ?? 'none') === 'unit' ? 0 : 2;
        $adjust = static function ($amount) use ($factor, $rounding) {
            return $amount === null || $amount === '' ? null : number_format(round((float) $amount * $factor, $rounding), 2, '.', '');
        };

        [$roomsIn, $roomParams] = self::idList($roomIds, 'room');
        $overlap = ' AND start_date <= :source_end AND end_date >= :source_start';
        $params = $roomParams + [':hotel' => $hotelId, ':source_start' => self::timestamp($sourceStart), ':source_end' => self::timestamp($sourceEnd)];
        $rates = $this->fetchAll("SELECT * FROM pm_rate WHERE id_hotel = :hotel AND id_room IN ({$roomsIn})" . $overlap, $params);
        $allRooms = count($roomIds) === count($this->hotelRooms($hotelId, null));
        // Rules of the selected rooms, restricted to them.
        $roomsOf = static function (array $row) use ($roomIds, $allRooms): ?string {
            if ((string) $row['rooms'] === '') {
                return $allRooms ? '' : implode(',', $roomIds);
            }
            $rooms = array_values(array_intersect(array_map('intval', explode(',', (string) $row['rooms'])), $roomIds));
            return $rooms === [] ? null : implode(',', $rooms);
        };
        $rules = [];
        if (!empty($input['rules'])) {
            foreach ($this->fetchAll('SELECT * FROM pm_restriction WHERE id_hotel = :hotel' . $overlap, [':hotel' => $hotelId, ':source_start' => $params[':source_start'], ':source_end' => $params[':source_end']]) as $row) {
                if (($row['rooms'] = $roomsOf($row)) !== null) {
                    $rules[] = $row;
                }
            }
        }
        $counts = ['rates' => 0, 'rules' => 0, 'removed' => 0];

        $this->transaction(function () use ($hotelId, $input, $roomsIn, $roomParams, $roomIds, $allRooms, $rates, $rules, $sourceStart, $sourceEnd, $targetStart, $targetEnd, $offset, $adjust, &$counts) {
            if (!empty($input['replace'])) {
                // Only the items entirely inside the target dates are replaced.
                $target = [':hotel' => $hotelId, ':target_start' => self::timestamp($targetStart), ':target_end' => self::timestamp($targetEnd)];
                $delete = $this->db->prepare(
                    "DELETE FROM pm_rate WHERE id_hotel = :hotel AND id_room IN ({$roomsIn}) AND start_date >= :target_start AND end_date <= :target_end"
                );
                $delete->execute($roomParams + $target);
                $counts['removed'] = $delete->rowCount();

                if (!empty($input['rules'])) {
                    $replaced = [];
                    foreach ($this->fetchAll('SELECT id, rooms FROM pm_restriction WHERE id_hotel = :hotel AND start_date >= :target_start AND end_date <= :target_end', $target) as $row) {
                        $rooms = array_map('intval', array_filter(explode(',', (string) $row['rooms'])));
                        if ($rooms === [] ? $allRooms : array_diff($rooms, $roomIds) === []) {
                            $replaced[] = (int) $row['id'];
                        }
                    }
                    if ($replaced !== []) {
                        [$in, $ids] = self::idList($replaced, 'rule');
                        $this->db->prepare("DELETE FROM pm_restriction WHERE id_hotel = :hotel AND id IN ({$in})")->execute($ids + [':hotel' => $hotelId]);
                    }
                }
            }

            $shift = static function (array $row) use ($sourceStart, $sourceEnd, $offset): array {
                $start = max($sourceStart, gmdate('Y-m-d', (int) $row['start_date']));
                $end = min($sourceEnd, gmdate('Y-m-d', (int) $row['end_date']));
                return [self::timestamp(Stay::addDays($start, $offset)), self::timestamp(Stay::addDays($end, $offset))];
            };

            foreach ($rates as $row) {
                [$start, $end] = $shift($row);
                $copy = [
                    'id_hotel' => $hotelId,
                    'id_room' => (int) $row['id_room'],
                    'start_date' => $start,
                    'end_date' => $end,
                    'price' => $adjust($row['price']),
                    'people' => $row['people'],
                    'price_extra_adult' => $adjust($row['price_extra_adult']),
                    'price_extra_child' => $adjust($row['price_extra_child']),
                    'child_prices' => self::adjustChildPrices($row['child_prices'], $adjust),
                    'checked' => (int) $row['checked']
                ];
                for ($day = 1; $day <= 7; $day++) {
                    $copy['price_' . $day] = $adjust($row['price_' . $day]);
                }
                $this->insert('pm_rate', $copy);
                $counts['rates']++;
            }
            foreach ($rules as $row) {
                [$start, $end] = $shift($row);
                $this->insert('pm_restriction', [
                    'id_hotel' => $hotelId,
                    'rooms' => $row['rooms'],
                    'start_date' => $start,
                    'end_date' => $end,
                    'min_stay' => $row['min_stay'],
                    'max_stay' => $row['max_stay'],
                    'closed_arrival' => $row['closed_arrival'],
                    'closed_departure' => $row['closed_departure'],
                    'stop_sell' => $row['stop_sell'],
                    'checked' => (int) $row['checked']
                ]);
                $counts['rules']++;
            }
        });

        return $counts;
    }

    /**
     * Stored values of a price section and of its optional occupancy section.
     */
    private function rateValues(array $price, $occupancyInput): array
    {
        $amount = RatesInput::amount($price['price'] ?? null, 'MR_ERROR_PRICE');
        if ($amount === null) {
            throw new RatesInputException('MR_ERROR_PRICE');
        }
        $occupancy = RatesInput::occupancy(is_array($occupancyInput) ? $occupancyInput : []);
        $values = [
            'price' => $amount,
            'people' => $occupancy['people'],
            'price_extra_adult' => $occupancy['extra_adult'],
            'price_extra_child' => $occupancy['extra_child'],
            'child_prices' => $occupancy['children']
        ];
        $weekdays = is_array($price['weekdays'] ?? null) ? $price['weekdays'] : [];
        for ($day = 1; $day <= 7; $day++) {
            $values['price_' . $day] = RatesInput::amount($weekdays[$day] ?? $weekdays[(string) $day] ?? null, 'MR_ERROR_PRICE');
        }

        return $values;
    }

    /**
     * Rooms of the hotel among the requested ones; every room when none is requested.
     *
     * @return int[]
     */
    private function hotelRooms(int $hotelId, $requested): array
    {
        $rooms = array_map('intval', array_column(
            $this->fetchAll('SELECT DISTINCT id FROM pm_room WHERE id_hotel = :hotel ORDER BY id', [':hotel' => $hotelId]),
            'id'
        ));
        if ($requested === null || $requested === [] || $requested === '') {
            if ($rooms === []) {
                throw new RatesInputException('MR_ERROR_ROOMS');
            }
            return $rooms;
        }
        if (!is_array($requested)) {
            throw new RatesInputException('MR_ERROR_ROOMS');
        }

        $selected = [];
        foreach ($requested as $roomId) {
            if (!is_scalar($roomId) || !in_array((int) $roomId, $rooms, true)) {
                throw new RatesInputException('MR_ERROR_ROOMS');
            }
            $selected[(int) $roomId] = (int) $roomId;
        }

        return array_values($selected);
    }

    /**
     * Stored rooms of a restriction: empty when it concerns every room.
     *
     * @param int[] $roomIds
     */
    private function roomsColumn(int $hotelId, array $roomIds): string
    {
        return count($roomIds) === count($this->hotelRooms($hotelId, null)) ? '' : implode(',', $roomIds);
    }

    private function row(string $table, int $hotelId, int $id): array
    {
        $row = $this->fetchAll("SELECT * FROM {$table} WHERE id = :id AND id_hotel = :hotel", [':id' => $id, ':hotel' => $hotelId])[0] ?? null;
        if ($row === null) {
            throw new RatesInputException('MR_ERROR_ACCESS');
        }

        return $row;
    }

    private static function pricingRow(array $row): array
    {
        return [
            'people' => ($row['pricing_people'] ?? null) !== null ? (int) $row['pricing_people'] : null,
            'extra_adult' => $row['pricing_extra_adult'] ?? null,
            'extra_child' => $row['pricing_extra_child'] ?? null,
            'children' => $row['pricing_children'] ?? null
        ];
    }

    private static function adjustChildPrices($json, callable $adjust): ?string
    {
        if ($json === null || $json === '') {
            return null;
        }
        $brackets = json_decode((string) $json, true);
        if (!is_array($brackets)) {
            return null;
        }
        foreach ($brackets as &$bracket) {
            $bracket['price'] = $adjust($bracket['price'] ?? 0);
        }

        return json_encode($brackets);
    }

    private function insert(string $table, array $values): void
    {
        $columns = array_keys($values);
        $statement = $this->db->prepare(
            "INSERT INTO {$table} (`" . implode('`, `', $columns) . '`) VALUES (:' . implode(', :', $columns) . ')'
        );
        if (!$statement->execute(array_combine(array_map(static function ($column) {
            return ':' . $column;
        }, $columns), array_values($values)))) {
            throw new \RuntimeException("Unable to write to {$table}.");
        }
    }

    private function update(string $table, int $id, array $values): void
    {
        $assignments = [];
        $params = [':id' => $id];
        foreach ($values as $column => $value) {
            $assignments[] = "`{$column}` = :{$column}";
            $params[':' . $column] = $value;
        }
        $statement = $this->db->prepare("UPDATE {$table} SET " . implode(', ', $assignments) . ' WHERE id = :id');
        if (!$statement->execute($params)) {
            throw new \RuntimeException("Unable to update {$table}.");
        }
    }

    private function transaction(callable $operations): void
    {
        $this->db->beginTransaction();
        try {
            $operations();
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    /**
     * @param int[] $ids
     * @return array{0:string,1:array<string,int>}
     */
    private static function idList(array $ids, string $prefix): array
    {
        $placeholders = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $placeholders[] = ':' . $prefix . '_' . $index;
            $params[':' . $prefix . '_' . $index] = (int) $id;
        }

        return [implode(', ', $placeholders), $params];
    }

    public static function timestamp(string $date): int
    {
        return gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private function fetchAll(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            error_log('Multiresorts rates query failed.');
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
