<?php

/*
| Points a parent can approve for school work. They are spendable on rewards like chore points, which is why a
| parent approves them (children can add and tick their own items).
*/
return [
    'points' => [
        'assignment' => 5,
        'form' => 2,
        // Reading: one point per this many minutes, at most `reading_max` for a single log.
        'reading_minutes_per_point' => 10,
        'reading_max' => 5,
    ],

    // Only recent work can be approved, so switching this on never floods the queue with old items.
    'approve_within_days' => 14,
];
