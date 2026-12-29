<?php

declare(strict_types=1);

namespace App\Support;

final class WebPushEndpointValidator
{
    /**
     * Official Web Push service host patterns allowed by default.
     *
     * @var list<string>
     */
    public const DEFAULT_ALLOWED_HOSTS = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'updates.push.services.mozilla.com',
        'updates-autopush.stage.mozaws.net',
        'web.push.apple.com',
        '*.push.apple.com',
        '*.notify.windows.com',
        '*.push.opera.com',
    ];

    public static function isAllowed(string $endpoint, bool $resolveDns = true): bool
    {
        $trimmed = trim($endpoint);

        if ($trimmed === '' || strlen($trimmed) > 1000) {
            return false;
        }

        $parts = parse_url($trimmed);

        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }

        $host = rtrim(strtolower((string) ($parts['host'] ?? '')), '.');
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        if (! self::matchesAllowedHost($host)) {
            return false;
        }

        if ($resolveDns && ! app()->runningUnitTests()) {
            return self::resolvesOnlyToPublicIps($host);
        }

        return true;
    }

    public static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    private static function matchesAllowedHost(string $host): bool
    {
        $configured = config('services.webpush.allowed_hosts', self::DEFAULT_ALLOWED_HOSTS);
        $patterns = is_array($configured) && $configured !== []
            ? $configured
            : self::DEFAULT_ALLOWED_HOSTS;

        foreach ($patterns as $rawPattern) {
            if (! is_string($rawPattern)) {
                continue;
            }

            $pattern = rtrim(strtolower(trim($rawPattern)), '.');

            if ($pattern === '') {
                continue;
            }

            if ($host === $pattern) {
                return true;
            }

            if (str_starts_with($pattern, '*.')) {
                $suffix = substr($pattern, 1);
                if (str_ends_with($host, $suffix) && strlen($host) > strlen($suffix)) {
                    $subdomain = substr($host, 0, -strlen($suffix));
                    if ($subdomain !== '' && ! str_starts_with($subdomain, '.') && ! str_ends_with($subdomain, '.')) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private static function resolvesOnlyToPublicIps(string $host): bool
    {
        $ips = [];

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $ipv4s = @gethostbynamel($host);
            if (is_array($ipv4s)) {
                $ips = $ipv4s;
            }
        }

        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }
}
