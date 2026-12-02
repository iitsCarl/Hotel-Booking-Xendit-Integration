<?php

namespace DevCarl\Common\Utils;

/**
 * Class GeoUtils
 * - getDistance
 * - getCoords
 */

class GeoUtils
{
    /**
     * Calculates the distance between two geographic coordinates.
     *
     * @param float $lat1 The latitude of the first point.
     * @param float $lng1 The longitude of the first point.
     * @param float $lat2 The latitude of the second point.
     * @param float $lng2 The longitude of the second point.
     * @return float The distance in meters.
     */
    public static function getDistance($lat1, $lng1, $lat2, $lng2)
    {
        foreach ([$lat1, $lng1, $lat2, $lng2] as $coordinate) {
            if (!is_numeric($coordinate)) {
                return INF;
            }
        }
        $earth_radius = 6378137; // Earth radius in meters
        $rlo1 = deg2rad($lng1);
        $rla1 = deg2rad($lat1);
        $rlo2 = deg2rad($lng2);
        $rla2 = deg2rad($lat2);
        $dlo = ($rlo2 - $rlo1) / 2;
        $dla = ($rla2 - $rla1) / 2;
        $a = (sin($dla) * sin($dla)) + cos($rla1) * cos($rla2) * (sin($dlo) * sin($dlo));
        $a = max(0.0, min(1.0, $a));
        $d = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return ($earth_radius * $d);
    }

    /**
     * Retrieves the geographic coordinates of an address using Google Maps API.
     *
     * @param string $address The address to geocode.
     * @return array|bool An array containing the latitude and longitude, or false if not found.
     */
    public static function getCoords($address)
    {
        if (!is_scalar($address)) {
            return false;
        }
        $address = mb_substr(trim((string) $address), 0, 500, 'UTF-8');
        if ($address === '') {
            return false;
        }

        $query = ['address' => $address];
        if (defined('PMS_GMAPS_API_KEY') && PMS_GMAPS_API_KEY !== '') {
            $query['key'] = (string) PMS_GMAPS_API_KEY;
        }
        $ch = curl_init();
        if ($ch === false) {
            return false;
        }
        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://maps.googleapis.com/maps/api/geocode/json?'
                . http_build_query($query, '', '&', PHP_QUERY_RFC3986),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false
        ]);
        $result = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($result) || $status !== 200) {
            return false;
        }

        $decoded = json_decode($result);
        $location = $decoded->results[0]->geometry->location ?? null;
        if (!is_object($location) || !is_numeric($location->lat ?? null) || !is_numeric($location->lng ?? null)) {
            return false;
        }

        $lat = (float) $location->lat;
        $lng = (float) $location->lng;
        return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180
            ? [$lat, $lng]
            : false;
    }
}
