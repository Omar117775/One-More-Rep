<?php

// Nutrition day tracker (meal checklist and water). Config only: no environment variables required.
return [
    'water' => [
        // Used while the trainee has not set a goal (trainee_profiles.water_goal_ml is NULL).
        'default_goal_ml' => 2500,
        // A single drink is 50..2000 ml; the day total may never exceed this many ml.
        'max_day_ml' => 20000,
    ],
];
