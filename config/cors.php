<?php

declare(strict_types=1);

$rawOrigins = (string) env('CORS_ALLOWED_ORIGINS', '');
$parsedOrigins = array_values(array_filter(array_map(
    static fn (string $origin): string => trim($origin),
    explode(',', $rawOrigins)
)));

if ($parsedOrigins === []) {
    $appUrl = trim((string) env('APP_URL', 'http://localhost:8080'));
    $parsedOrigins = $appUrl !== '' ? [$appUrl] : [];
}

return [
    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Only allow explicit origins configured via CORS_ALLOWED_ORIGINS (or APP_URL)
    | rather than a wildcard "*" so authenticated API routes stay protected.
    |
    */
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $parsedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Content-Type',
        'X-Requested-With',
        'X-CSRF-TOKEN',
        'X-XSRF-TOKEN',
        'Accept',
        'Authorization',
    ],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => true,
];
