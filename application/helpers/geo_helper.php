<?php
function haversine_distance($lat1, $lon1, $lat2, $lon2)
{
    $earth = 6371000; // meter

    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat/2) * sin($dLat/2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon/2) * sin($dLon/2);

    $c = 2 * atan2(sqrt($a), sqrt(1-$a));

    return $earth * $c;
}

function calc_speed($lat1, $lng1, $t1, $lat2, $lng2, $t2)
{
    $distance = haversine_distance($lat1, $lng1, $lat2, $lng2);
    $time = max(1, abs($t2 - $t1));
    return $distance / $time; // meter per second
}

