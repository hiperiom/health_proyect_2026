<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | HTTPS & Reverse Proxy Enforcement
    |--------------------------------------------------------------------------
    |
    | When enabled (or in production), generated URLs will always use HTTPS
    | and HSTS headers will be emitted on secure connections.
    |
    */
    'force_https' => (bool) env('FORCE_HTTPS', false),

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated proxy IP addresses, CIDR ranges, or "*" when running
    | behind a controlled load balancer / TLS terminator (e.g. Nginx/Cloudflare).
    |
    */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Enables a restrictive Content-Security-Policy header outside local/testing
    | Vite dev environments.
    |
    */
    'csp_enabled' => (bool) env('SECURITY_CSP_ENABLED', true),
];
