<?php

namespace DevCarl\Models;

use DevCarl\Common\Utils\DbUtils;

class Location
{
    protected $pms_db;

    public $name;
    public $address;
    public $lat;
    public $lng;

    /**
     * Constructor to initialize a location with name, address, latitude, and longitude.
     *
     * @param string $name    The name of the location.
     * @param string $address The address of the location.
     * @param float  $lat     The latitude of the location.
     * @param float  $lng     The longitude of the location.
     */
    public function __construct($name, $address, $lat, $lng)
    {
        $this->name = $name;
        $this->address = $address;
        $this->lat = $lat;
        $this->lng = $lng;
    }

    /**
     * Retrieves a list of locations associated with a given page ID from the database.
     *
     * @param Database   $db      The database connection object.
     * @param int    $page_id The ID of the page to filter locations by.
     *
     * @return array An array of Location objects corresponding to the specified page ID.
     */
    public static function getLocations($db, $page_id)
    {
        $locations = [];
        if ($db === false || !is_numeric($page_id)) {
            return $locations;
        }

        $trashExclusion = DbUtils::dbTrashExclusion($db, 'location', 'pm_location');
        $result_location = $db->prepare(
            "SELECT name, address, lat, lng FROM pm_location
             WHERE checked = 1 AND CONCAT(',', pages, ',') LIKE :page_pattern"
            . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . "
             ORDER BY id"
        );
        if ($result_location === false
            || !$result_location->execute(['page_pattern' => '%,'.(int) $page_id.',%'])
        ) {
            return $locations;
        }

        foreach ($result_location as $row) {
            $locations[] = new self(
                (string) $row['name'],
                (string) $row['address'],
                is_numeric($row['lat']) ? (float) $row['lat'] : null,
                is_numeric($row['lng']) ? (float) $row['lng'] : null
            );
        }
        return $locations;
    }

    /**
     * Converts the location object to an associative array.
     *
     * @return array An associative array representing the location.
     */
    public function toArray()
    {
        return [
            'name' => $this->name,
            'address' => $this->address,
            'lat' => $this->lat,
            'lng' => $this->lng,
        ];
    }
}
