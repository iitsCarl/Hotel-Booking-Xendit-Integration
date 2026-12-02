<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Models\HotelActivity;
use DevCarl\Services\SiteContext;

/**
 * Published activities of the Activities pages, in the language of the page:
 * their content, their photos, the hotels offering them, and their prices
 * and sessions as the booking has them (PricingRepository).
 */
final class ActivityRepository
{
    public const ACTIVITY_MODEL = 'multiresorts_activity';
    public const ACTIVITIES_PAGE_MODEL = 'multiresorts_activities';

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
     * Item resolver of the multiresorts_activity route.
     */
    public function resolveActivity($page, $alias): ?HotelActivity
    {
        return $this->findActivity((string) $alias);
    }

    /**
     * @return HotelActivity[] Published activities, in their order; those of a hotel when given.
     */
    public function listActivities(?int $hotelId = null): array
    {
        return array_values($this->load(null, $hotelId));
    }

    public function findActivity(string $alias): ?HotelActivity
    {
        $activities = $this->load($alias, null);
        $activity = reset($activities);
        if ($activity === false) {
            return null;
        }
        foreach ($this->fetchAll(
            "SELECT a.lang, a.alias FROM pm_hotel_activity a WHERE a.id = :id AND a.checked = 1 AND a.alias != ''",
            [':id' => $activity->id]
        ) as $row) {
            $activity->translatedAliases[(int) $row['lang']] = (string) $row['alias'];
        }

        return $activity;
    }

    /**
     * Path of the Activities page in the current language, or ''.
     */
    public function pagePath(): string
    {
        foreach (SiteContext::get()->allPages as $page) {
            if ((string) ($page->article_model ?? '') === self::ACTIVITY_MODEL) {
                return rtrim((string) $page->path, '/');
            }
        }

        return '';
    }

    /**
     * Published aliases of the activities, by language id, for the sitemap.
     *
     * @return array<int,array<int,array{alias:string,modified:int}>>
     */
    public function publishedAliases(): array
    {
        $aliases = [];
        foreach ($this->fetchAll(
            "SELECT a.lang, a.alias FROM pm_hotel_activity a WHERE a.checked = 1 AND a.alias != ''"
            . $this->trashCondition('hotel_activity', 'a') . ' ORDER BY a.`rank`, a.id',
            []
        ) as $row) {
            $aliases[(int) $row['lang']][] = ['alias' => (string) $row['alias'], 'modified' => 0];
        }

        return $aliases;
    }

    /**
     * @return array<int,HotelActivity> By id, in their order.
     */
    private function load(?string $alias, ?int $hotelId): array
    {
        $sql = "SELECT * FROM pm_hotel_activity a WHERE a.lang = :lang AND a.checked = 1 AND a.alias != ''";
        $params = [':lang' => $this->lang];
        if ($alias !== null) {
            $sql .= ' AND a.alias = :alias';
            $params[':alias'] = $alias;
        }
        $rows = $this->fetchAll($sql . $this->trashCondition('hotel_activity', 'a') . ' ORDER BY a.`rank`, a.id', $params);
        if ($rows === []) {
            return [];
        }

        // Prices and sessions as the booking sees them.
        $pricing = (new PricingRepository($this->db, $this->lang))->activities($hotelId ?? 0);
        $hotels = $this->hotels();
        $basePath = $this->pagePath();
        $activities = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (!isset($pricing[$id])) {
                continue;
            }
            $activity = new HotelActivity($this->db, SiteContext::get());
            $activity->id = $id;
            foreach (['title', 'subtitle', 'alias', 'descr', 'text'] as $field) {
                $activity->{$field} = (string) ($row[$field] ?? '');
            }
            $activity->activity = $pricing[$id];
            $activity->meetingPoint = (string) ($row['meeting_point'] ?? '');
            $activity->lat = is_numeric($row['lat'] ?? null) ? (float) $row['lat'] : null;
            $activity->lng = is_numeric($row['lng'] ?? null) ? (float) $row['lng'] : null;
            $activity->path = $basePath !== '' ? $basePath . '/' . rawurlencode($activity->alias) : '';
            // Hotels named in the activity and still published; none named: every hotel.
            foreach ($pricing[$id]->hotelIds as $hotel) {
                if (isset($hotels[$hotel])) {
                    $activity->hotels[$hotel] = $hotels[$hotel];
                }
            }
            if ($pricing[$id]->hotelIds !== [] && $activity->hotels === []) {
                continue;
            }
            $activity->hotels = array_values(array_intersect_key($hotels, $activity->hotels));
            $activities[$id] = $activity;
        }
        $this->attachImages($activities);

        return $activities;
    }

    /**
     * Hotels an activity offered by every hotel is booked with.
     *
     * @return array<int,array{id:int,title:string,path:string}> Published hotels, in their order.
     */
    public function publishedHotels(): array
    {
        return array_values($this->hotels());
    }

    /**
     * @return array<int,array{id:int,title:string,path:string}> Published hotels by id, in their order.
     */
    private function hotels(): array
    {
        $catalog = new CatalogRepository($this->db, $this->lang);
        $basePath = $catalog->pagePath(CatalogRepository::HOTEL_MODEL);
        $hotels = [];
        foreach ($this->fetchAll(
            "SELECT h.id, h.title, h.alias FROM pm_hotel h WHERE h.lang = :lang AND h.checked = 1 AND h.alias != ''"
            . $this->trashCondition('hotel', 'h') . ' ORDER BY h.`rank`, h.id',
            [':lang' => $this->lang]
        ) as $row) {
            $hotels[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'path' => CatalogRepository::hotelPath($basePath, (string) $row['alias'])
            ];
        }

        return $hotels;
    }

    /**
     * @param array<int,HotelActivity> $activities
     */
    private function attachImages(array $activities): void
    {
        if ($activities === []) {
            return;
        }
        $placeholders = [];
        $params = [':lang' => $this->lang];
        foreach (array_keys($activities) as $index => $id) {
            $placeholders[] = ':activity_' . $index;
            $params[':activity_' . $index] = $id;
        }
        foreach ($this->fetchAll(
            'SELECT id, id_item, file, label FROM pm_hotel_activity_file WHERE id_item IN (' . implode(', ', $placeholders) . ')'
            . " AND lang = :lang AND checked = 1 AND type = 'image' AND file != '' ORDER BY id_item, `rank`, id",
            $params
        ) as $row) {
            $file = basename((string) $row['file']);
            if (isset($activities[(int) $row['id_item']]) && $file !== '') {
                $activities[(int) $row['id_item']]->images[] = ['id' => (int) $row['id'], 'file' => $file, 'label' => (string) $row['label']];
            }
        }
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
            error_log('Multiresorts activity query failed.');
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
