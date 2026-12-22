<?php
// Road distance and duration helper (Google Maps Directions API with Haversine fallback)

function maps_haversine_km($lat1, $lng1, $lat2, $lng2)
{
    $earth_radius_km = 6371.0;
    $d_lat = deg2rad($lat2 - $lat1);
    $d_lng = deg2rad($lng2 - $lng1);
    $a = sin($d_lat / 2) * sin($d_lat / 2)
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($d_lng / 2) * sin($d_lng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earth_radius_km * $c;
}

function maps_format_point($lat, $lng, $address)
{
    if ($lat !== null && $lng !== null && $lat !== '' && $lng !== '') {
        return $lat . ',' . $lng;
    }
    return trim((string)$address);
}

// Returns array('distance_km' => float, 'duration_min' => int, 'source' => string) or null if unavailable
function maps_calculate_route($pickup_lat, $pickup_lng, $dest_lat, $dest_lng, $stops = array(), $pickup_address = '', $dest_address = '')
{
    $origin = maps_format_point($pickup_lat, $pickup_lng, $pickup_address);
    $destination = maps_format_point($dest_lat, $dest_lng, $dest_address);

    if (defined('GOOGLE_MAPS_API_KEY') && GOOGLE_MAPS_API_KEY !== '' && $origin !== '' && $destination !== '') {
        $query = array(
            'origin' => $origin,
            'destination' => $destination,
            'mode' => 'driving',
            'key' => GOOGLE_MAPS_API_KEY,
        );
        if (count($stops) > 0) {
            $waypoints = array();
            foreach ($stops as $stop) {
                $wp = maps_format_point(
                    isset($stop['lat']) ? $stop['lat'] : null,
                    isset($stop['lng']) ? $stop['lng'] : null,
                    isset($stop['stop_address']) ? $stop['stop_address'] : ''
                );
                if ($wp !== '') {
                    $waypoints[] = $wp;
                }
            }
            if (count($waypoints) > 0) {
                $query['waypoints'] = implode('|', $waypoints);
            }
        }

        $url = 'https://maps.googleapis.com/maps/api/directions/json?' . http_build_query($query);
        $context = stream_context_create(array('http' => array('timeout' => 8)));
        $raw = @file_get_contents($url, false, $context);
        if ($raw !== false) {
            $decoded = json_decode($raw, true);
            if (isset($decoded['status']) && $decoded['status'] === 'OK' && !empty($decoded['routes'][0]['legs'])) {
                $meters = 0;
                $seconds = 0;
                foreach ($decoded['routes'][0]['legs'] as $leg) {
                    $meters += isset($leg['distance']['value']) ? (int)$leg['distance']['value'] : 0;
                    $seconds += isset($leg['duration']['value']) ? (int)$leg['duration']['value'] : 0;
                }
                return array(
                    'distance_km' => round($meters / 1000, 2),
                    'duration_min' => max(1, (int)round($seconds / 60)),
                    'source' => 'google_maps',
                );
            }
        }
    }

    // Fallback: road-adjusted Haversine when coordinates are available
    if ($pickup_lat !== null && $pickup_lng !== null && $dest_lat !== null && $dest_lng !== null
        && $pickup_lat !== '' && $pickup_lng !== '' && $dest_lat !== '' && $dest_lng !== '') {
        $points = array(array((float)$pickup_lat, (float)$pickup_lng));
        foreach ($stops as $stop) {
            if (isset($stop['lat'], $stop['lng']) && $stop['lat'] !== null && $stop['lng'] !== null && $stop['lat'] !== '' && $stop['lng'] !== '') {
                $points[] = array((float)$stop['lat'], (float)$stop['lng']);
            }
        }
        $points[] = array((float)$dest_lat, (float)$dest_lng);

        $straight_km = 0.0;
        for ($i = 0; $i < count($points) - 1; $i++) {
            $straight_km += maps_haversine_km($points[$i][0], $points[$i][1], $points[$i + 1][0], $points[$i + 1][1]);
        }
        $road_km = round($straight_km * 1.25, 2);
        $duration_min = max(1, (int)round(($road_km / 40.0) * 60));
        return array(
            'distance_km' => $road_km,
            'duration_min' => $duration_min,
            'source' => 'haversine_estimate',
        );
    }

    return null;
}

