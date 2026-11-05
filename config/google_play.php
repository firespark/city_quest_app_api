<?php

return [
    'enabled' => env('GOOGLE_PLAY_BILLING_ENABLED', false),
    'allow_test_purchases' => env('GOOGLE_PLAY_ALLOW_TEST_PURCHASES', false),
    'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME'),
    'service_account_email' => env('GOOGLE_PLAY_SERVICE_ACCOUNT_EMAIL'),
    'private_key' => env('GOOGLE_PLAY_PRIVATE_KEY'),
    'products' => [
        'quest' => env('GOOGLE_PLAY_QUEST_PRODUCT_ID'),
        'hints' => env('GOOGLE_PLAY_HINTS_PRODUCT_ID'),
        'skips' => env('GOOGLE_PLAY_SKIPS_PRODUCT_ID'),
    ],
];
