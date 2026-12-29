<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'openvidu' => [
        'url' => env('OPENVIDU_URL', ''),
        'secret' => env('OPENVIDU_SECRET', ''),
        'verify_ssl' => (bool) env('OPENVIDU_VERIFY_SSL', true),
        'timeout' => (int) env('OPENVIDU_TIMEOUT', 8),
    ],

    'icd11' => [
        'driver' => env('ICD11_DRIVER', 'auto'), // auto | docker | cloud | local
        'docker_url' => rtrim((string) env('ICD11_DOCKER_URL', 'http://icd11-api'), '/'),
        'cloud_url' => rtrim((string) env('ICD11_CLOUD_URL', 'https://id.who.int'), '/'),
        'token_url' => env('ICD11_TOKEN_URL', 'https://icdaccessmanagement.who.int/connect/token'),
        'client_id' => env('ICD11_CLIENT_ID', ''),
        'client_secret' => env('ICD11_CLIENT_SECRET', ''),
        'release' => env('ICD11_RELEASE', '2025-01'),
        'language' => env('ICD11_LANGUAGE', 'es'),
        'timeout' => (int) env('ICD11_TIMEOUT', 3),
    ],

    'webpush' => [
        'vapid_subject' => env('VAPID_SUBJECT', 'mailto:soporte@medicaraguaney.local'),
        'vapid_public_key' => env('VAPID_PUBLIC_KEY', ''),
        'vapid_private_key' => env('VAPID_PRIVATE_KEY', ''),
        'allowed_hosts' => array_values(array_filter(array_map(
            static fn (string $host): string => strtolower(trim($host)),
            explode(',', (string) env(
                'WEBPUSH_ALLOWED_HOSTS',
                'fcm.googleapis.com,android.googleapis.com,updates.push.services.mozilla.com,updates-autopush.stage.mozaws.net,web.push.apple.com,*.push.apple.com,*.notify.windows.com,*.push.opera.com'
            )),
        ))),
    ],

];
