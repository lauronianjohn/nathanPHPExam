<?php
$data = <<<CSV
device_id,lat,lon,timestamp
van007,14.670985,120.748402,2025-05-13 5:15:30
van007,15.872421,120.706506,2025-05-12 14:53:30
van007,14.781635,120.441766,2025-05-13 8:57:30
van007,14.616657,120.898917,2025-05-13 3:26:30
van007,14.828633,120.311308,2025-05-13 10:32:00
van007,14.959658,120.89699,2025-05-12 10:42:00
van007,14.732485,120.577876,2025-05-13 7:19:00
van007,16.217157,120.634644,2025-05-12 16:28:30
van007,14.812741,120.355518,2025-05-13 10:00:00
van007,15.15379,120.856416,2025-05-12 11:35:30
van007,14.649315,120.961667,2025-05-12 9:16:30
van007,15.565801,120.770547,2025-05-12 13:29:00
van007,14.448561,120.988468,2025-05-12 19:10:30
van007,14.05983,121.02761,2025-05-12 23:03:30
van007,14.154104,121.018095,2025-05-12 22:07:00
van007,13.894789,121.044341,2025-05-13 0:42:30
van007,15.054024,120.877323,2025-05-12 11:08:00
van007,15.092163,120.869386,2025-05-12 11:18:30
van007,14.189197,121.014553,2025-05-12 21:46:00
van007,14.732814,120.944252,2025-05-12 9:39:30
van007,13.771379,121.056737,2025-05-13 1:56:30
van007,14.656458,120.788503,2025-05-13 4:46:30
van007,14.301789,121.003179,2025-05-12 20:38:30
van007,16.08653,120.661884,2025-05-12 15:52:30
van007,14.59745,120.95209,2025-05-13 2:48:00
van007,999,999,2025-05-12 15:32:59
CSV;

$rows = array_map('str_getcsv', explode("\n", trim($data)));
$headers = array_shift($rows);

$clean = [];
$rejects = [];
foreach ($rows as $row) {
    [$device, $lat, $lon, $ts] = $row;
    $lat = floatval($lat);
    $lon = floatval($lon);
    $time = strtotime($ts);
    if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180 || !$time) {
        $rejects[] = $row;
        continue;
    }
    $clean[] = ['device' => $device, 'lat' => $lat, 'lon' => $lon, 'timestamp' => $time];
}

usort($clean, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);

function haversine($lat1, $lon1, $lat2, $lon2) {
    $R = 6371; // Earth's radius in kilometers

    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $halfLat = $dLat / 2;
    $halfLon = $dLon / 2;

    $sinHalfLat = sin($halfLat);
    $sinHalfLon = sin($halfLon);

    $sinHalfLatSquared = $sinHalfLat * $sinHalfLat;
    $sinHalfLonSquared = $sinHalfLon * $sinHalfLon;

    $cosLat1 = cos(deg2rad($lat1));
    $cosLat2 = cos(deg2rad($lat2));

    $a = $sinHalfLatSquared + ($cosLat1 * $cosLat2 * $sinHalfLonSquared);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

    return $R * $c;
}

$trips = [];
$currentTrip = [];
$lastPoint = null;
foreach ($clean as $point) {
    if ($lastPoint) {
        $timeGap = ($point['timestamp'] - $lastPoint['timestamp']) / 60;
        $distGap = haversine($point['lat'], $point['lon'], $lastPoint['lat'], $lastPoint['lon']);
        if ($timeGap > 25 || $distGap > 2) {
            $trips[] = $currentTrip;
            $currentTrip = [];
        }
    }
    $currentTrip[] = $point;
    $lastPoint = $point;
}
if ($currentTrip) {
    $trips[] = $currentTrip;
} 

$colors = ['#FF0000','#00FF00','#0000FF','#FFA500','#800080'];
$features = [];
foreach ($trips as $i => $trip) {
    $totalDist = 0;
    $maxSpeed = 0;
    for ($j=1; $j<count($trip); $j++) {
        $d = haversine($trip[$j-1]['lat'], $trip[$j-1]['lon'], $trip[$j]['lat'], $trip[$j]['lon']);
        $tHours = ($trip[$j]['timestamp'] - $trip[$j-1]['timestamp']) / 3600;
        $speed = $tHours > 0 ? $d / $tHours : 0;
        $totalDist += $d;
        $maxSpeed = max($maxSpeed, $speed);
    }
    $durationMin = ($trip[count($trip)-1]['timestamp'] - $trip[0]['timestamp']) / 60;
    $avgSpeed = $durationMin > 0 ? $totalDist / ($durationMin/60) : 0;

    $coords = array_map(fn($p) => [$p['lon'], $p['lat']], $trip);
    $features[] = [
        'type' => 'Feature',
        'properties' => [
            'trip_id' => 'trip_' . ($i+1),
            'total_distance_km' => round($totalDist, 3),
            'duration_min' => round($durationMin, 2),
            'avg_speed_kmh' => round($avgSpeed, 2),
            'max_speed_kmh' => round($maxSpeed, 2),
            'color' => $colors[$i % count($colors)]
        ],
        'geometry' => [
            'type' => 'LineString',
            'coordinates' => $coords
        ]
    ];
}

$geojson = ['type' => 'FeatureCollection', 'features' => $features];

var_dump($geojson,$rejects)

?>