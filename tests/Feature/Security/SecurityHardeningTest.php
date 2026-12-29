<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\SvgSanitizer;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Psr\Log\LoggerInterface;

it('forbids patients without health-scanner permission from calling POST /api/v1/scanner/resolve (IDOR protection)', function (): void {
    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->postJson('/api/v1/scanner/resolve', ['codigo' => 'PAC-1'])
        ->assertForbidden();
});

it('attaches strict security headers and strips X-Powered-By', function (): void {
    $response = $this->get('/login');

    $response->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=(), payment=(), usb=()')
        ->assertHeaderMissing('X-Powered-By');
});

it('sanitizes malicious SVG payloads and rejects XSS vectors on role creation', function (): void {
    expect(SvgSanitizer::isSafeOrEmpty('<svg><script>alert(1)</script></svg>'))->toBeFalse()
        ->and(SvgSanitizer::isSafeOrEmpty('<svg onload="alert(1)"><path d="M0 0h10"/></svg>'))->toBeFalse()
        ->and(SvgSanitizer::isSafeOrEmpty('<svg><a href="javascript:alert(1)"></a></svg>'))->toBeFalse()
        ->and(SvgSanitizer::isSafeOrEmpty('<svg viewBox="0 0 24 24"><path d="M12 2L2 22h20z"/></svg>'))->toBeTrue();

    $sanitized = SvgSanitizer::sanitize('<svg viewBox="0 0 24 24" onclick="evil()"><foreignObject><body onload="alert(1)"/></foreignObject><path d="M0 0h10v10H0z" fill="currentColor"/></svg>');

    expect($sanitized)->not->toBeNull()
        ->and($sanitized)->not->toContain('onclick')
        ->and($sanitized)->not->toContain('foreignObject')
        ->and($sanitized)->toContain('<path');

    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->post('/dashboard/superusuario/roles', [
            'name' => 'Rol Prueba Seguridad',
            'slug' => 'rol-prueba-seguridad',
            'icon_svg' => '<svg><script>alert(1)</script><path d="M0 0"/></svg>',
        ])
        ->assertSessionHasErrors(['icon_svg']);
});

it('rejects non-numeric route parameters via global route patterns', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/users/not-an-id/edit')
        ->assertNotFound();

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/roles/invalid-slug/edit')
        ->assertNotFound();
});

it('redacts nested secrets, pins, otps, and query tokens inside audit logs', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->postJson('/api/v1/attendance/clock?token=secret-query-token', [
            'pin' => '1234',
            'otp' => '654321',
            'nested' => [
                'secret_key' => 'super-secret',
                'signature' => 'signed-blob',
            ],
            'notes' => 'Ingreso de turno',
        ]);

    $auditLog = AuditLog::query()
        ->where('user_id', $superuser->id)
        ->latest('id')
        ->first();

    expect($auditLog)->not->toBeNull();

    $payload = $auditLog->payload;
    $query = $payload['query'] ?? [];
    $body = $payload['body'] ?? [];

    expect($query['token'] ?? null)->toBe('[REDACTED]')
        ->and($body['pin'] ?? null)->toBe('[REDACTED]')
        ->and($body['otp'] ?? null)->toBe('[REDACTED]')
        ->and($body['nested']['secret_key'] ?? null)->toBe('[REDACTED]')
        ->and($body['nested']['signature'] ?? null)->toBe('[REDACTED]')
        ->and($body['notes'] ?? null)->toBe('Ingreso de turno');
});

it('enforces rate limiting on public locale switcher and logs failed authentication attempts', function (): void {
    RateLimiter::clear('throttle:30,1');

    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->patchJson('/locale', ['locale' => 'es'])->assertOk();
    }

    $this->patchJson('/locale', ['locale' => 'es'])->assertStatus(429);

    $securityLogger = Mockery::mock(LoggerInterface::class);
    $securityLogger->shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $event, array $context): bool => $event === 'auth.login_failed'
            && ($context['email_masked'] ?? null) === 'a***@example.com');

    Log::shouldReceive('channel')
        ->with('security')
        ->andReturn($securityLogger);

    Event::dispatch(new Failed('web', null, ['email' => 'attacker@example.com', 'password' => 'wrong']));
});
