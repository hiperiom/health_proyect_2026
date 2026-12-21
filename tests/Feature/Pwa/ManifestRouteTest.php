<?php

declare(strict_types=1);

it('serves the PWA manifest with the application/manifest+json content type', function (): void {
    $response = $this->get('/pwa/manifest.webmanifest');

    $response->assertOk();
    expect((string) $response->headers->get('Content-Type'))
        ->toContain('application/manifest+json');

    $payload = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

    expect($payload)->toBeArray()
        ->and($payload['start_url'] ?? null)->toBe('/')
        ->and($payload['display'] ?? null)->toBe('standalone')
        ->and($payload['icons'] ?? [])->toBeArray();

    $sizes = array_column($payload['icons'], 'sizes');
    expect($sizes)->toContain('192x192')
        ->and($sizes)->toContain('512x512');
});
