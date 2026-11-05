<?php

return [
    // Usually supplied by the React build's seo-pages.json.
    'site_url' => env('SITE_URL'),
    'manifest_path' => env('SITE_MANIFEST_PATH', public_path('seo-pages.json')),
    'home_aliases' => ['index.php', 'index.html', 'index.htm'],
    'pages' => [
        ['key' => 'HOME', 'path' => '/'],
        ['key' => 'ABOUT', 'path' => '/about'],
        ['key' => 'HOW_PLAY', 'path' => '/how-play'],
        ['key' => 'CONTACTS', 'path' => '/contacts'],
        ['key' => 'USER_AGREEMENT', 'path' => '/user-agreement'],
        ['key' => 'PRIVACY_POLICY', 'path' => '/privacy-policy'],
    ],
    'reserved_paths' => [
        '/', '/about', '/how-play', '/contacts', '/user-agreement', '/privacy-policy',
        '/profile', '/settings', '/auth', '/password-reset', '/purchase',
    ],
];
