<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Edition;
use DevCarl\Extensions\Multiresorts\Booking\GuestCancellation;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewRules;
use DevCarl\Extensions\Multiresorts\Booking\RequestPolicy;
use DevCarl\Extensions\Multiresorts\Models\Destination;
use DevCarl\Extensions\Multiresorts\Models\Facility;
use DevCarl\Extensions\Multiresorts\Models\Hotel;
use DevCarl\Extensions\Multiresorts\Models\Room;
use DevCarl\Extensions\Multiresorts\Settings;
use DevCarl\Services\SiteContext;

/**
 * Published destinations, hotels and rooms in the current language.
 */
final class CatalogRepository
{
    public const HOTEL_MODEL = 'multiresorts_hotel';
    public const HOTELS_PAGE_MODEL = 'multiresorts_hotels';
    public const DESTINATION_MODEL = 'multiresorts_destination';

    /** @var PDO */
    private $db;
    /** @var int */
    private $lang;

    /**
     * @param PDO $db
     * @param int|null $lang Language id, the current one by default.
     */
    public function __construct($db, ?int $lang = null)
    {
        $this->db = $db;
        $this->lang = $lang ?? (int) PMS_LANG_ID;
    }

    /**
     * Item resolver of the multiresorts_hotel route.
     */
    public function resolveHotel($page, $alias): ?Hotel
    {
        $hotel = $this->findHotel((string) $alias);
        if ($hotel === null && Edition::isResort() && $this->roomPublished((string) $alias)) {
            // The page of a room of Panda Resort 8 (/rooms/{room}): the property, at that room.
            $hotel = $this->firstHotel();
            if ($hotel !== null) {
                $hotel->requestedRoom = (string) $alias;
            }
        }

        return $hotel;
    }

    /**
     * Item resolver of the multiresorts_destination route.
     */
    public function resolveDestination($page, $alias): ?Destination
    {
        return $this->findDestination((string) $alias);
    }

    /**
     * @return Hotel[] Published hotels, optionally of one destination.
     */
    public function listHotels(?int $destinationId = null): array
    {
        $sql = 'SELECT * FROM pm_hotel h WHERE h.lang = :lang AND h.checked = 1 AND h.alias != \'\'';
        $params = [':lang' => $this->lang];
        if ($destinationId !== null) {
            $sql .= ' AND h.id_destination = :destination';
            $params[':destination'] = $destinationId;
        }
        $rows = $this->fetchAll($sql . $this->trashCondition('hotel', 'h') . ' ORDER BY h.`rank`, h.id', $params);

        $hotels = [];
        $basePath = $this->pagePath(self::HOTEL_MODEL);
        $destinations = [];
        foreach ($this->listDestinations() as $destination) {
            $destinations[(int) $destination->id] = $destination;
        }
        foreach ($rows as $row) {
            $hotel = $this->hydrateHotel($row);
            $hotel->path = self::hotelPath($basePath, $hotel->alias);
            $hotel->facilities = $this->facilities((string) ($row['facilities'] ?? ''));
            $hotel->destination = $hotel->destinationId !== null ? ($destinations[$hotel->destinationId] ?? null) : null;
            $hotels[$hotel->id] = $hotel;
        }
        $this->attachTags($hotels);
        $this->attachImages('hotel', $hotels);
        $this->attachMinPrices($hotels);
        $this->attachRatings($hotels);

        return array_values($hotels);
    }

    public function findHotel(string $alias): ?Hotel
    {
        $row = $this->fetchOne(
            'SELECT * FROM pm_hotel h WHERE h.lang = :lang AND h.alias = :alias AND h.checked = 1'
            . $this->trashCondition('hotel', 'h') . ' LIMIT 1',
            [':lang' => $this->lang, ':alias' => $alias]
        );

        return $row !== null ? $this->loadHotel($row) : null;
    }

    /**
     * Published hotel with its rooms and its page path, by id.
     */
    public function findHotelById(int $id): ?Hotel
    {
        $row = $this->fetchOne(
            'SELECT * FROM pm_hotel h WHERE h.lang = :lang AND h.id = :id AND h.checked = 1'
            . $this->trashCondition('hotel', 'h') . ' LIMIT 1',
            [':lang' => $this->lang, ':id' => $id]
        );
        if ($row === null) {
            return null;
        }
        $hotel = $this->loadHotel($row);
        $basePath = $this->pagePath(self::HOTEL_MODEL);
        $hotel->path = self::hotelPath($basePath, $hotel->alias);

        return $hotel;
    }

    private function loadHotel(array $row): Hotel
    {
        $hotel = $this->hydrateHotel($row);
        $hotels = [$hotel->id => $hotel];
        $this->attachTags($hotels);
        $this->attachImages('hotel', $hotels);
        $hotel->facilities = $this->facilities((string) ($row['facilities'] ?? ''));
        $hotel->rooms = $this->rooms($hotel->id);
        $hotel->translatedAliases = $this->translatedAliases('hotel', $hotel->id);
        $this->attachRatings($hotels);
        if ($hotel->destinationId !== null) {
            $hotel->destination = $this->destinationById($hotel->destinationId);
        }
        foreach ($hotel->rooms as $room) {
            if ($room->price > 0 && ($hotel->minPrice <= 0 || $room->price < $hotel->minPrice)) {
                $hotel->minPrice = $room->price;
            }
        }

        return $hotel;
    }

    /**
     * @return Destination[]
     */
    public function listDestinations(): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_destination d WHERE d.lang = :lang AND d.checked = 1 AND d.alias != \'\''
            . $this->trashCondition('destination', 'd') . ' ORDER BY d.`rank`, d.id',
            [':lang' => $this->lang]
        );

        $destinations = [];
        $basePath = $this->pagePath(self::DESTINATION_MODEL);
        foreach ($rows as $row) {
            $destination = $this->hydrateDestination($row);
            $destination->path = $basePath !== '' ? $basePath . '/' . rawurlencode($destination->alias) : '';
            $destinations[$destination->id] = $destination;
        }
        $this->attachImages('destination', $destinations);

        return array_values($destinations);
    }

    public function findDestination(string $alias): ?Destination
    {
        $row = $this->fetchOne(
            'SELECT * FROM pm_destination d WHERE d.lang = :lang AND d.alias = :alias AND d.checked = 1'
            . $this->trashCondition('destination', 'd') . ' LIMIT 1',
            [':lang' => $this->lang, ':alias' => $alias]
        );
        if ($row === null) {
            return null;
        }

        $destination = $this->hydrateDestination($row);
        $destinations = [$destination->id => $destination];
        $this->attachImages('destination', $destinations);
        $destination->hotels = $this->listHotels($destination->id);
        $destination->translatedAliases = $this->translatedAliases('destination', $destination->id);

        return $destination;
    }

    /**
     * Published aliases of the hotels or destinations, by language id, for
     * the sitemap.
     *
     * @return array<int,array<int,array{alias:string,modified:int}>> Language id => items.
     */
    public function publishedAliases(string $module): array
    {
        $table = $module === 'destination' ? 'pm_destination' : 'pm_hotel';
        $rows = $this->fetchAll(
            "SELECT t.lang, t.alias, COALESCE(t.edit_date, t.add_date, 0) AS modified FROM {$table} t"
            . ' WHERE t.checked = 1 AND t.alias != \'\'' . $this->trashCondition($module, 't') . ' ORDER BY t.`rank`, t.id',
            []
        );

        $aliases = [];
        foreach ($rows as $row) {
            $aliases[(int) $row['lang']][] = ['alias' => (string) $row['alias'], 'modified' => (int) $row['modified']];
        }

        return $aliases;
    }

    /**
     * Path of the first page displaying the items of an article model, in the
     * current language, or an empty string.
     */
    public function pagePath(string $articleModel): string
    {
        foreach (SiteContext::get()->allPages as $page) {
            if ((string) ($page->article_model ?? '') === $articleModel) {
                return rtrim((string) $page->path, '/');
            }
        }

        return '';
    }

    /**
     * Path of the page using a page model (the Booking page), or an empty string.
     */
    public function pageModelPath(string $pageModel): string
    {
        foreach (SiteContext::get()->allPages as $page) {
            if ((string) ($page->page_model ?? '') === $pageModel) {
                return rtrim((string) $page->path, '/');
            }
        }

        return '';
    }

    /**
     * Path of the page of a hotel, under the hotels page ($basePath). Panda Resort shows its property on the hotels
     * page itself, its Rooms page.
     */
    public static function hotelPath(string $basePath, string $alias): string
    {
        if ($basePath === '' || $alias === '') {
            return '';
        }

        return Edition::isResort() ? $basePath : $basePath . '/' . rawurlencode($alias);
    }

    /**
     * Whether a published room has this alias in the current language.
     */
    private function roomPublished(string $alias): bool
    {
        return $alias !== '' && $this->fetchOne(
            'SELECT r.id FROM pm_room r WHERE r.lang = :lang AND r.alias = :alias AND r.checked = 1' . $this->trashCondition('room', 'r') . ' LIMIT 1',
            [':lang' => $this->lang, ':alias' => $alias]
        ) !== null;
    }

    /**
     * The first published hotel, with its rooms and its page path: the property of Panda Resort.
     */
    public function firstHotel(): ?Hotel
    {
        $row = $this->fetchOne(
            'SELECT * FROM pm_hotel h WHERE h.lang = :lang AND h.checked = 1 AND h.alias != \'\''
            . $this->trashCondition('hotel', 'h') . ' ORDER BY h.`rank`, h.id LIMIT 1',
            [':lang' => $this->lang]
        );
        if ($row === null) {
            return null;
        }
        $hotel = $this->loadHotel($row);
        $hotel->path = self::hotelPath($this->pagePath(self::HOTEL_MODEL), $hotel->alias);

        return $hotel;
    }

    /**
     * Where a visitor goes to book a stay: the rooms of the hotel, with its name for the button, when the site
     * publishes only one, the hotels page otherwise. An empty path when that page does not exist.
     *
     * @return array{path:string,hotel:string}
     */
    public function stayLink(): array
    {
        $hotels = $this->fetchAll(
            'SELECT h.title, h.alias FROM pm_hotel h WHERE h.lang = :lang AND h.checked = 1 AND h.alias != \'\''
            . $this->trashCondition('hotel', 'h') . ' ORDER BY h.`rank`, h.id LIMIT 2',
            [':lang' => $this->lang]
        );
        if (count($hotels) === 1) {
            $path = self::hotelPath($this->pagePath(self::HOTEL_MODEL), (string) $hotels[0]['alias']);

            return ['path' => $path !== '' ? $path . '#rooms' : '', 'hotel' => (string) $hotels[0]['title']];
        }

        return ['path' => $this->pageModelPath(self::HOTELS_PAGE_MODEL), 'hotel' => ''];
    }

    private function hydrateHotel(array $row): Hotel
    {
        $hotel = new Hotel($this->db, SiteContext::get());
        $this->hydrateContent($hotel, $row);
        $hotel->stars = max(0, min(5, (int) ($row['class'] ?? 0)));
        $hotel->address = (string) ($row['address'] ?? '');
        $hotel->lat = is_numeric($row['lat'] ?? null) ? (float) $row['lat'] : null;
        $hotel->lng = is_numeric($row['lng'] ?? null) ? (float) $row['lng'] : null;
        $hotel->email = (string) ($row['email'] ?? '');
        $hotel->phone = (string) ($row['phone'] ?? '');
        $hotel->web = (string) ($row['web'] ?? '');
        $hotel->checkIn = (string) ($row['check_in'] ?? '');
        $hotel->checkOut = (string) ($row['check_out'] ?? '');
        $hotel->bookingMode = ($row['booking_mode'] ?? '') === 'request' ? 'request' : 'instant';
        $hotel->availabilityRequests = RequestPolicy::allowed($row['availability_requests'] ?? null, !empty(Settings::values($this->db)['availability_requests']));
        $hotel->onlineCancellation = GuestCancellation::allowedBy($row['online_cancellation'] ?? null, !empty(Settings::values($this->db)['online_cancellation']));
        $hotel->reviews = ReviewRules::allowedBy($row['reviews'] ?? null, !empty(Settings::values($this->db)['reviews']));
        $hotel->owners = (string) ($row['users'] ?? '');
        $hotel->destinationId = (int) ($row['id_destination'] ?? 0) > 0 ? (int) $row['id_destination'] : null;
        $hotel->video = (string) ($row['video'] ?? '');
        // Ids first; attachTags() gives them their names.
        $hotel->tags = array_fill_keys(self::csvIds((string) ($row['tags'] ?? '')), '');

        return $hotel;
    }

    private function hydrateDestination(array $row): Destination
    {
        $destination = new Destination($this->db, SiteContext::get());
        $this->hydrateContent($destination, $row);
        $destination->name = (string) ($row['name'] ?? '');
        if ($destination->title === '') {
            $destination->title = $destination->name;
        }
        $destination->lat = is_numeric($row['lat'] ?? null) ? (float) $row['lat'] : null;
        $destination->lng = is_numeric($row['lng'] ?? null) ? (float) $row['lng'] : null;
        $destination->video = (string) ($row['video'] ?? '');

        return $destination;
    }

    private function hydrateContent($item, array $row): void
    {
        $item->id = (int) $row['id'];
        foreach (['title', 'subtitle', 'title_tag', 'alias', 'descr', 'text', 'robots'] as $field) {
            $item->{$field} = (string) ($row[$field] ?? '');
        }
        $item->add_date = (int) ($row['add_date'] ?? 0);
        $item->edit_date = (int) ($row['edit_date'] ?? 0);
    }

    private function destinationById(int $id): ?Destination
    {
        $row = $this->fetchOne(
            'SELECT * FROM pm_destination d WHERE d.lang = :lang AND d.id = :id AND d.checked = 1'
            . $this->trashCondition('destination', 'd') . ' LIMIT 1',
            [':lang' => $this->lang, ':id' => $id]
        );
        if ($row === null) {
            return null;
        }

        $destination = $this->hydrateDestination($row);
        $basePath = $this->pagePath(self::DESTINATION_MODEL);
        $destination->path = $basePath !== '' ? $basePath . '/' . rawurlencode($destination->alias) : '';

        return $destination;
    }

    /**
     * @return Room[]
     */
    private function rooms(int $hotelId): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM pm_room r WHERE r.lang = :lang AND r.id_hotel = :hotel AND r.checked = 1'
            . $this->trashCondition('room', 'r') . ' ORDER BY r.`rank`, r.id',
            [':lang' => $this->lang, ':hotel' => $hotelId]
        );

        $rooms = [];
        foreach ($rows as $row) {
            $room = $this->hydrateRoom($row);
            $rooms[$room->id] = $room;
        }
        $this->attachImages('room', $rooms);

        return array_values($rooms);
    }

    /**
     * Published rooms of the published hotels, in the order of the hotels,
     * each with the name of its hotel and the path to it on the hotel page.
     *
     * @return Room[]
     */
    public function listRooms(): array
    {
        $rows = $this->fetchAll(
            'SELECT r.*, h.title AS hotel_title, h.alias AS hotel_alias FROM pm_room r'
            . ' INNER JOIN pm_hotel h ON h.id = r.id_hotel AND h.lang = r.lang AND h.checked = 1 AND h.alias != \'\''
            . ' WHERE r.lang = :lang AND r.checked = 1' . $this->trashCondition('room', 'r') . $this->trashCondition('hotel', 'h')
            . ' ORDER BY h.`rank`, h.id, r.`rank`, r.id',
            [':lang' => $this->lang]
        );

        $rooms = [];
        $basePath = $this->pagePath(self::HOTEL_MODEL);
        foreach ($rows as $row) {
            $room = $this->hydrateRoom($row);
            $room->hotelId = (int) ($row['id_hotel'] ?? 0);
            $room->hotelTitle = (string) ($row['hotel_title'] ?? '');
            $hotelPath = self::hotelPath($basePath, (string) $row['hotel_alias']);
            $room->path = $hotelPath !== '' ? $hotelPath . ($room->alias !== '' ? '#room-' . rawurlencode($room->alias) : '#rooms') : '';
            $rooms[$room->id] = $room;
        }
        $this->attachImages('room', $rooms);

        return array_values($rooms);
    }

    /**
     * Ids of the published items marked "Home" in the administration, in the
     * order of their list.
     *
     * @return int[]
     */
    public function homeIds(string $module): array
    {
        if (!in_array($module, ['hotel', 'destination', 'room'], true)) {
            return [];
        }

        return array_map('intval', array_column($this->fetchAll(
            "SELECT t.id FROM pm_{$module} t WHERE t.lang = :lang AND t.checked = 1 AND t.home = 1"
            . $this->trashCondition($module, 't') . ' ORDER BY t.`rank`, t.id',
            [':lang' => $this->lang]
        ), 'id'));
    }

    /**
     * @return array<int,int> Destination id => number of its published hotels.
     */
    public function hotelCounts(): array
    {
        $counts = [];
        foreach ($this->fetchAll(
            'SELECT h.id_destination, COUNT(*) AS hotels FROM pm_hotel h WHERE h.lang = :lang AND h.checked = 1 AND h.alias != \'\''
            . ' AND h.id_destination > 0' . $this->trashCondition('hotel', 'h') . ' GROUP BY h.id_destination',
            [':lang' => $this->lang]
        ) as $row) {
            $counts[(int) $row['id_destination']] = (int) $row['hotels'];
        }

        return $counts;
    }

    private function hydrateRoom(array $row): Room
    {
        $room = new Room($this->db, SiteContext::get());
        $room->id = (int) $row['id'];
        foreach (['title', 'subtitle', 'alias', 'descr', 'text'] as $field) {
            $room->{$field} = (string) ($row[$field] ?? '');
        }
        $room->maxAdults = (int) ($row['max_adults'] ?? 0);
        $room->maxChildren = (int) ($row['max_children'] ?? 0);
        $room->maxPeople = (int) ($row['max_people'] ?? 0);
        $room->minPeople = max(1, (int) ($row['min_people'] ?? 1));
        $room->stock = (int) ($row['stock'] ?? 0);
        $room->price = (float) ($row['price'] ?? 0);
        $room->size = (int) ($row['size'] ?? 0) > 0 ? (int) $row['size'] : null;
        $room->facilities = $this->facilities((string) ($row['facilities'] ?? ''));

        return $room;
    }

    /**
     * @return Facility[]
     */
    private function facilities(string $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $ids)), static function ($id) {
            return $id > 0;
        })));
        if ($ids === []) {
            return [];
        }

        [$in, $params] = $this->idList($ids, 'facility');
        $params[':lang'] = $this->lang;
        $rows = $this->fetchAll(
            "SELECT f.id, f.name, f.icon FROM pm_facility f WHERE f.lang = :lang AND f.checked = 1 AND f.id IN ($in)"
            . $this->trashCondition('facility', 'f') . ' ORDER BY f.`rank`, f.id',
            $params
        );

        $facilities = [];
        foreach ($rows as $row) {
            $icon = preg_match('/^[a-z0-9-]{1,50}$/', (string) $row['icon']) ? (string) $row['icon'] : '';
            $facilities[] = new Facility((int) $row['id'], (string) $row['name'], $icon);
        }

        return $facilities;
    }

    /**
     * Names of the themes of hotels (tags of DevCarl CMS, published, in the
     * language of the page), in the order of the Tags module; a theme no
     * longer published is left out.
     *
     * @param array<int,Hotel> $hotels
     */
    private function attachTags(array $hotels): void
    {
        $ids = [];
        foreach ($hotels as $hotel) {
            $ids = array_merge($ids, array_keys($hotel->tags));
        }
        $names = [];
        if ($ids !== []) {
            [$in, $params] = $this->idList(array_values(array_unique($ids)), 'tag');
            $params[':lang'] = $this->lang;
            foreach ($this->fetchAll(
                "SELECT t.id, t.value FROM pm_tag t WHERE t.lang = :lang AND t.checked = 1 AND t.id IN ($in)"
                . $this->trashCondition('tag', 't') . ' ORDER BY t.`rank`, t.value',
                $params
            ) as $row) {
                $names[(int) $row['id']] = (string) $row['value'];
            }
        }
        foreach ($hotels as $hotel) {
            $tags = [];
            foreach ($names as $id => $name) {
                if (array_key_exists($id, $hotel->tags)) {
                    $tags[$id] = $name;
                }
            }
            $hotel->tags = $tags;
        }
    }

    /**
     * @return int[]
     */
    private static function csvIds(string $csv): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $csv)), static function (int $id): bool {
            return $id > 0;
        })));
    }

    /**
     * @param array<int,object> $items Items with an "images" property, by id.
     */
    private function attachImages(string $module, array $items): void
    {
        if ($items === []) {
            return;
        }

        [$in, $params] = $this->idList(array_keys($items), $module . '_file');
        $params[':lang'] = $this->lang;
        $rows = $this->fetchAll(
            "SELECT id, id_item, file, label FROM pm_{$module}_file"
            . " WHERE id_item IN ($in) AND lang = :lang AND checked = 1 AND type = 'image' AND file != ''"
            . ' ORDER BY id_item, `rank`, id',
            $params
        );

        foreach ($rows as $row) {
            $item = $items[(int) $row['id_item']] ?? null;
            $file = basename((string) $row['file']);
            if ($item !== null && (int) $row['id'] > 0 && $file !== '') {
                $item->images[] = ['id' => (int) $row['id'], 'file' => $file, 'label' => (string) $row['label']];
            }
        }
    }

    /**
     * Published reviews of the hotels that show them.
     *
     * @param array<int,Hotel> $hotels
     */
    private function attachRatings(array $hotels): void
    {
        $shown = array_filter($hotels, static function (Hotel $hotel): bool {
            return $hotel->reviews;
        });
        if ($shown === []) {
            return;
        }
        foreach ((new ReviewRepository($this->db))->summaries(array_keys($shown)) as $hotelId => $summary) {
            if (isset($shown[$hotelId]) && $summary['count'] > 0) {
                $shown[$hotelId]->rating = $summary;
            }
        }
    }

    /**
     * @param array<int,Hotel> $hotels
     */
    private function attachMinPrices(array $hotels): void
    {
        if ($hotels === []) {
            return;
        }

        [$in, $params] = $this->idList(array_keys($hotels), 'hotel');
        $params[':lang'] = $this->lang;
        $rows = $this->fetchAll(
            "SELECT r.id_hotel, MIN(r.price) AS price FROM pm_room r WHERE r.id_hotel IN ($in) AND r.lang = :lang"
            . ' AND r.checked = 1 AND r.price > 0' . $this->trashCondition('room', 'r') . ' GROUP BY r.id_hotel',
            $params
        );
        foreach ($rows as $row) {
            if (isset($hotels[(int) $row['id_hotel']])) {
                $hotels[(int) $row['id_hotel']]->minPrice = (float) $row['price'];
            }
        }
    }

    /**
     * @return array<int,string> Language id => alias of the published translations.
     */
    private function translatedAliases(string $module, int $id): array
    {
        $table = $module === 'destination' ? 'pm_destination' : 'pm_hotel';
        $rows = $this->fetchAll(
            "SELECT t.lang, t.alias FROM {$table} t WHERE t.id = :id AND t.checked = 1 AND t.alias != ''",
            [':id' => $id]
        );

        $aliases = [];
        foreach ($rows as $row) {
            $aliases[(int) $row['lang']] = (string) $row['alias'];
        }

        return $aliases;
    }

    /**
     * @param int[] $ids
     * @return array{0:string,1:array<string,int>}
     */
    private function idList(array $ids, string $prefix): array
    {
        $placeholders = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $placeholder = ':' . $prefix . '_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = (int) $id;
        }

        return [implode(', ', $placeholders), $params];
    }

    private function trashCondition(string $module, string $alias): string
    {
        $condition = DbUtils::dbTrashExclusion($this->db, $module, $alias);
        return $condition !== '' ? ' AND ' . $condition : '';
    }

    private function fetchAll(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            error_log('Multiresorts catalogue query failed.');
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetchOne(string $sql, array $params): ?array
    {
        $rows = $this->fetchAll($sql, $params);
        return $rows[0] ?? null;
    }
}
