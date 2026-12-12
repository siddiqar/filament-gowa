<?php

declare(strict_types=1);

return [
    'connection' => [
        'base_url' => env('GOWA_BASE_URL'),
        'username' => env('GOWA_USERNAME'),
        'password' => env('GOWA_PASSWORD'),
        'timeout' => (int) env('GOWA_TIMEOUT', 15),
        'media_timeout' => (int) env('GOWA_MEDIA_TIMEOUT', 30),
    ],

    'webhook' => [
        'url' => env('GOWA_WEBHOOK_URL'),
        'events' => [
            'message',
            'message.ack',
        ],
        'insecure_skip_verify' => (bool) env('GOWA_WEBHOOK_INSECURE_SKIP_VERIFY', false),
    ],

    'pairing' => [
        'qr_ttl_seconds' => max(5, (int) env('GOWA_QR_TTL_SECONDS', 30)),
    ],

    'platform' => [
        'device_id' => env('GOWA_PLATFORM_DEVICE_ID'),
        'webhook_secret' => env('GOWA_PLATFORM_WEBHOOK_SECRET'),
        'webhook_url' => env('GOWA_PLATFORM_WEBHOOK_URL'),
        'webhook_path' => env('GOWA_PLATFORM_WEBHOOK_PATH', 'webhooks/gowa/platform'),
        'label' => env('GOWA_PLATFORM_DEVICE_LABEL', 'Nomor Asisten Platform'),
    ],

    'support_contact' => null,

    'test_message' => null,

    'default_country_code' => '62',

    'inbox' => [
        'poll_seconds' => 10,
        'conversation_limit' => 50,
        'message_limit' => 300,
    ],
];
