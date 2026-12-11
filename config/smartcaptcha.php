<?php

declare(strict_types=1);

return [
    'oauth_token' => env('YANDEX_SMARTCAPTCHA_OAUTH_TOKEN'),
    'iam_token' => env('YANDEX_SMARTCAPTCHA_IAM_TOKEN'),
    'secret_key' => env('YANDEX_SMARTCAPTCHA_SECRET_KEY'),
    'client_key' => env('YANDEX_SMARTCAPTCHA_CLIENT_KEY'),
    'folder_id' => env('YANDEX_SMARTCAPTCHA_FOLDER_ID'),

    // Exact hostnames separated by commas. An empty list uses Yandex-side domain validation.
    'expected_hosts' => env('YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS', ''),

    'http' => [
        'timeout' => env('YANDEX_SMARTCAPTCHA_TIMEOUT', 30),
        'validation_timeout' => env('YANDEX_SMARTCAPTCHA_VALIDATION_TIMEOUT', 10),
        'connect_timeout' => env('YANDEX_SMARTCAPTCHA_CONNECT_TIMEOUT', 5),
    ],
    'operations' => [
        'timeout' => env('YANDEX_SMARTCAPTCHA_OPERATION_TIMEOUT', 30),
        'poll_interval' => env('YANDEX_SMARTCAPTCHA_POLL_INTERVAL', 0.5),
    ],
    'logging' => [
        'enabled' => env('YANDEX_SMARTCAPTCHA_LOGGING', false),
        'channel' => env('YANDEX_SMARTCAPTCHA_LOG_CHANNEL', 'stack'),
    ],
];
