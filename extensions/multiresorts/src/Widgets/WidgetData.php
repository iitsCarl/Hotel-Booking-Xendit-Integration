<?php

namespace DevCarl\Extensions\Multiresorts\Widgets;

use DevCarl\Extensions\Multiresorts\Models\Destination;
use DevCarl\Extensions\Multiresorts\Models\Hotel;
use DevCarl\Extensions\Multiresorts\Models\Room;
use DevCarl\Extensions\Multiresorts\Repositories\CatalogRepository;

/**
 * Content of the widgets of the extension (templates/widgets/), in the
 * language of the page.
 */
final class WidgetData
{
    public const TYPES = [
        'multiresorts_search',
        'multiresorts_featured_hotels',
        'multiresorts_featured_destinations',
        'multiresorts_featured_rooms'
    ];
    private const HOTELS_PAGE_MODEL = 'multiresorts_hotels';
    private const DESTINATIONS_PAGE_MODEL = 'multiresorts_destinations';

    /** @var CatalogRepository */
    private $catalog;
    /** @var int */
    private $lang;

    /**
     * @param \PDO $db
     */
    public function __construct($db, ?int $lang = null)
    {
        $this->lang = $lang ?? (int) PMS_LANG_ID;
        $this->catalog = new CatalogRepository($db, $this->lang);
    }

    /**
     * Where the stay search leads: the hotels page, or the rooms of the hotel
     * when the site has only one. Null when neither page exists.
     *
     * @return array{action:string,destinations:Destination[]|null}|null
     */
    public function search(): ?array
    {
        $hotels = $this->catalog->publishedAliases('hotel')[$this->lang] ?? [];
        if (count($hotels) === 1) {
            $hotelPath = CatalogRepository::hotelPath($this->catalog->pagePath(CatalogRepository::HOTEL_MODEL), (string) $hotels[0]['alias']);
            return $hotelPath !== '' ? ['action' => $hotelPath . '#rooms', 'destinations' => null] : null;
        }

        $action = $this->catalog->pageModelPath(self::HOTELS_PAGE_MODEL);
        if ($action === '') {
            return null;
        }
        $destinations = $this->catalog->listDestinations();

        return ['action' => $action, 'destinations' => count($destinations) > 1 ? $destinations : null];
    }

    /**
     * @return array{items:Hotel[],more:string} The hotels, and the page of all of them when some are left out.
     */
    public function hotels(): array
    {
        $hotels = $this->catalog->listHotels();
        $items = Featured::pick($hotels, $this->catalog->homeIds('hotel'));

        return ['items' => $items, 'more' => count($hotels) > count($items) ? $this->catalog->pageModelPath(self::HOTELS_PAGE_MODEL) : ''];
    }

    /**
     * @return array{items:Destination[],hotels:array<int,int>,more:string} The destinations, their numbers of hotels, and the page of all of them when some are left out.
     */
    public function destinations(): array
    {
        $destinations = $this->catalog->listDestinations();
        $items = Featured::pick($destinations, $this->catalog->homeIds('destination'));

        return [
            'items' => $items,
            'hotels' => $this->catalog->hotelCounts(),
            'more' => count($destinations) > count($items) ? $this->catalog->pageModelPath(self::DESTINATIONS_PAGE_MODEL) : ''
        ];
    }

    /**
     * @return array{items:Room[],hotels:bool,more:string} The rooms, whether they belong to several hotels, and where to see all of them when some are left out.
     */
    public function rooms(): array
    {
        $rooms = $this->catalog->listRooms();
        $items = Featured::pick($rooms, $this->catalog->homeIds('room'));
        $hotelIds = array_unique(array_map(static function (Room $room): int {
            return $room->hotelId;
        }, $rooms));
        $more = '';
        if (count($rooms) > count($items)) {
            // One hotel: its rooms; several: the hotels page.
            $more = count($hotelIds) === 1
                ? (string) preg_replace('/#.*$/', '#rooms', $rooms[0]->path)
                : $this->catalog->pageModelPath(self::HOTELS_PAGE_MODEL);
        }

        return ['items' => $items, 'hotels' => count($hotelIds) > 1, 'more' => $more];
    }
}
