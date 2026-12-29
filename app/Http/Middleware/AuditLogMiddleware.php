<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Jobs\WriteAuditLogJob;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Response;

class AuditLogMiddleware
{
    /**
     * Sensitive input/query key fragments redacted recursively before logging.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'pass',
        'pin',
        'otp',
        'token',
        'secret',
        'signature',
        'private_key',
        'public_key',
        'recovery_code',
        'nonce',
        'authorization',
        'auth_token',
        'p256dh',
        'api_key',
        'cookie',
    ];

    /**
     * Sensitive exact input/query keys redacted before logging (avoids false positives like `author`).
     *
     * @var list<string>
     */
    private const SENSITIVE_EXACT_KEYS = [
        'auth',
        'p256dh',
        'clinical_notes',
        'chief_complaint',
        'medical_history',
        'surgical_history',
        'family_history',
        'allergies',
        'chronic_medications',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'diagnosis',
        'observations',
        'body',
        'dni',
        'phone_mobile',
        'phone_landline',
        'address',
        'birth_date',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $statusCode = $response->getStatusCode();

        if (in_array($statusCode, [401, 403, 429], true)) {
            Log::channel('security')->warning('http.suspicious_response', [
                'status' => $statusCode,
                'user_id' => Auth::id(),
                'ip' => $request->ip(),
                'method' => $request->method(),
                'path' => $request->path(),
                'route' => $request->route()?->getName(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        WriteAuditLogJob::dispatch([
            'user_id' => Auth::id(),
            'action' => $this->detectAction($request->method()),
            'target_resource' => $this->resolveTargetResource($request),
            'target_id' => $this->resolveTargetId($request),
            'payload' => [
                'method' => $request->method(),
                'path' => $request->path(),
                'status' => $statusCode,
                'query' => $this->sanitizeRequestData($request->query()),
                'body' => $this->sanitizeRequestData($request->input()),
            ],
            'ip_address' => $request->ip(),
            'performed_at' => now()->utc()->toIso8601String(),
        ]);

        return $response;
    }

    /**
     * Recursively strip uploaded files and redact sensitive keys from request data
     * so secrets/tokens/PINs are never persisted into audit logs.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    protected function sanitizeRequestData(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if ($value instanceof File) {
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeRequestData($value);

                continue;
            }

            if (is_scalar($value) || $value === null) {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    protected function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        if (in_array($normalized, self::SENSITIVE_EXACT_KEYS, true)) {
            return true;
        }

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    protected function detectAction(string $method): string
    {
        return match ($method) {
            'POST' => 'INSERT',
            'PUT', 'PATCH' => 'UPDATE',
            'DELETE' => 'DELETE',
            'GET' => 'SELECT',
            default => 'SELECT',
        };
    }

    protected function resolveTargetResource(Request $request): string
    {
        return $request->route()?->getName() ?? 'unknown';
    }

    protected function resolveTargetId(Request $request): ?int
    {
        $route = $request->route();

        if (! $route) {
            return null;
        }

        foreach ($route->parameters() as $value) {
            if (is_object($value) && method_exists($value, 'getKey')) {
                return (int) $value->getKey();
            }

            if (is_numeric($value)) {
                return (int) $value;
            }
        }

        return null;
    }
}
