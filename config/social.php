<?php

return [
    'google_web_client_id' => env('GOOGLE_WEB_CLIENT_ID'),
    'google_app_web_client_id' => env('GOOGLE_APP_WEB_CLIENT_ID'),
    'google_presenter_id' => env('GOOGLE_ANDROID_CLIENT_ID') ?: env('AZP_KEY'),
    'vk_client_id' => env('VK_CLIENT_ID'),
    'vk_web_client_id' => env('VK_WEB_CLIENT_ID'),
    'yandex_client_id' => env('YANDEX_CLIENT_ID'),
    'yandex_web_client_id' => env('YANDEX_WEB_CLIENT_ID'),
];
