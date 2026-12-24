<?php

/*
| "How far is it?" is a straight line from the family's home, with a rough drive time. There is no routing
| service, so this is the whole model: roads wind (factor), and speed depends on how far the trip is.
*/
return [
    'road_factor' => 1.3,

    // [road miles this tier covers, mph]: the first 10 miles at 25, the next 50 at 40, everything after at 55.
    'speeds' => [[10, 25], [50, 40], [PHP_INT_MAX, 55]],
];
