<?php

/*
| Family movement challenge. Minutes only: no weights, calories or personal targets, and no points (children log
| their own minutes, so nothing here is spendable).
*/
return [
    'kinds' => [
        'walk' => 'Walk', 'run' => 'Run', 'bike' => 'Bike', 'swim' => 'Swim', 'hike' => 'Hike',
        'play' => 'Play outside', 'sport' => 'Sport', 'other' => 'Other',
    ],

    'max_minutes' => 600,
    'max_per_day' => 720, // per person, per day, across all their taps
    'back_days' => 30,

    // Things the family already records count by themselves. They are estimates, labelled as such on the page.
    'pet_walk_minutes' => 15,          // a pet walk logged without minutes
    'outing_minutes' => 45,            // a visit to one of these kinds of place
    'outing_categories' => ['park', 'playground', 'trail', 'water'],
];
