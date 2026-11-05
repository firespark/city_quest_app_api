<?php

return [
    'key_id' => env('RUSTORE_KEY_ID'),
    'private_key' => env('RUSTORE_PRIVATE_KEY'),
    'app_id' => env('RUSTORE_APP_ID'),
    'environment' => env('RUSTORE_ENVIRONMENT', 'production'),
    'products' => [
        'quest' => env('RUSTORE_QUEST_PRODUCT_ID'),
        'hints' => env('RUSTORE_HINTS_PRODUCT_ID'),
        'skips' => env('RUSTORE_SKIPS_PRODUCT_ID'),
    ],
];
