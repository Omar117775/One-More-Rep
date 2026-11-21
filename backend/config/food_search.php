<?php

// Food search tuning (docs/architecture/FOOD_DATABASE.md). Config only: no environment variables required.
return [
    // PostgreSQL tier 2 (typo tolerance): pg_trgm word_similarity(food word, term) must reach this value for EVERY food
    // word. 0.4 keeps one- and two-letter typos ("chiken", "brest") while unrelated words stay far below (~0.2).
    'fuzzy_threshold' => 0.4,

    // Most food words of a query that are matched (extra words are ignored).
    'max_tokens' => 8,

    // Processed forms rank below plain foods unless the query itself contains the word (whole words in the English name).
    'processed_words' => [
        'dried', 'dehydrated', 'powder', 'powdered', 'puffed', 'flour', 'lunchmeat', 'luncheon',
        'babyfood', 'baby food', 'mix', 'concentrate', 'crackers', 'chips',
        // Composite restaurant dishes and food parts are not the plain food a user names ("rice", "egg", "chicken").
        'restaurant', 'yolk', 'egg white', 'skin only', 'giblets',
    ],

    // A generic "cooked" request may only AUTO-select these states. Frying, roasting, grilling, baking and broiling
    // change the food's composition (fat, water), so such foods are listed for the user but never chosen automatically.
    'auto_match_generic_cooked' => ['cooked', 'boiled', 'steamed', 'braised', 'stewed'],
];
