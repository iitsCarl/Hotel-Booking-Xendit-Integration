<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Rates;

use PDO;
use DevCarl\Common\Utils\DbUtils;

/**
 * Hotels whose prices the current administration user may read and change:
 * every hotel for administrators, managers and editors, their own hotels
 * (users column) for hotel owners.
 */
final class RatesAccess
{
    private const ALL_HOTELS_ROLES = ['administrator', 'manager', 'editor'];

    /** @var PDO */
    private $db;
    /** @var int */
    private $lang;
    /** @var array<int,string>|null */
    private $hotels;

    public function __construct($db, int $lang)
    {
        $this->db = $db;
        $this->lang = $lang;
    }

    /**
     * @return array<int,string> Hotel id => title.
     */
    public function hotels(): array
    {
        if ($this->hotels !== null) {
            return $this->hotels;
        }

        $sql = 'SELECT h.id, h.title FROM pm_hotel h WHERE h.lang = :lang';
        $params = [':lang' => $this->lang];
        if (!in_array($_SESSION['user']['type'] ?? '', self::ALL_HOTELS_ROLES, true)) {
            $sql .= ' AND h.users REGEXP :user_pattern';
            $params[':user_pattern'] = '(^|,)' . (int) ($_SESSION['user']['id'] ?? 0) . '(,|$)';
        }
        $trash = DbUtils::dbTrashExclusion($this->db, 'hotel', 'h');
        $statement = $this->db->prepare($sql . ($trash !== '' ? ' AND ' . $trash : '') . ' ORDER BY h.`rank`, h.id');

        $this->hotels = [];
        if ($statement && $statement->execute($params)) {
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $this->hotels[(int) $row['id']] = (string) $row['title'];
            }
        }

        return $this->hotels;
    }

    public function canManage(int $hotelId): bool
    {
        return isset($this->hotels()[$hotelId]);
    }

    /**
     * Language of the hotel and room titles shown in the administration.
     */
    public static function language(): int
    {
        return defined('PMS_DEFAULT_LANG') ? (int) PMS_DEFAULT_LANG : (defined('PMS_LANG_ID') ? (int) PMS_LANG_ID : 1);
    }
}
