<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureModuleAccess;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Ocr\TesseractOcrDocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('redacts clinical PHI and PII fields in audit logs while keeping generic notes', function (): void {
    $superRole = Role::query()->firstOrCreate(['slug' => Role::SUPERUSER_SLUG], ['name' => 'Superusuario']);
    $actor = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $superRole->id,
    ]);
    $actor->roles()->sync([$superRole->id]);

    $this->actingAs($actor)
        ->postJson('/api/v1/attendance/clock', [
            'clinical_notes' => 'Paciente con hipertensión severa',
            'chief_complaint' => 'Dolor torácico',
            'dni' => '22334455',
            'phone_mobile' => '04141234567',
            'address' => 'Av. Principal Caracas',
            'body' => 'Mensaje clínico privado',
            'notes' => 'Ingreso de turno regular',
        ]);

    $auditLog = AuditLog::query()
        ->where('user_id', $actor->id)
        ->latest('id')
        ->first();

    expect($auditLog)->not->toBeNull();

    $body = $auditLog->payload['body'] ?? [];

    expect($body['clinical_notes'] ?? null)->toBe('[REDACTED]')
        ->and($body['chief_complaint'] ?? null)->toBe('[REDACTED]')
        ->and($body['dni'] ?? null)->toBe('[REDACTED]')
        ->and($body['phone_mobile'] ?? null)->toBe('[REDACTED]')
        ->and($body['address'] ?? null)->toBe('[REDACTED]')
        ->and($body['body'] ?? null)->toBe('[REDACTED]')
        ->and($body['notes'] ?? null)->toBe('Ingreso de turno regular');
});

it('regenerates the session when updating password in SecurityController', function (): void {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    $oldSessionId = session()->getId();

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'NewSecurePass1!',
            'password_confirmation' => 'NewSecurePass1!',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('NewSecurePass1!', $user->refresh()->password))->toBeTrue()
        ->and(session()->getId())->not->toBe($oldSessionId);
});

it('emits a nonce-based script-src CSP without unsafe-inline when CSP is enabled outside local/testing', function (): void {
    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');
    config()->set('security.csp_enabled', true);

    try {
        $middleware = new SecurityHeadersMiddleware;
        $request = Request::create('https://rjdev.bond/login', 'GET');
        $response = $middleware->handle($request, static fn (): Response => new Response('ok', 200));

        $csp = (string) $response->headers->get('Content-Security-Policy', '');
        $nonce = Vite::cspNonce();

        expect($nonce)->not->toBeNull()->not->toBe('')
            ->and($csp)->toContain("script-src 'self' 'nonce-{$nonce}'")
            ->and($csp)->not->toContain("script-src 'self' 'unsafe-inline'");
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }
});

it('authorizes ScanDocumentRequest by permission and enforces EnsureRoleSelection on API routes', function (): void {
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);

    $patient = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $patientRole->id,
    ]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->postJson('/api/ocr/escanear', [
            'documento' => UploadedFile::fake()->image('doc.png', 100, 100),
        ])
        ->assertForbidden();

    $multiRoleUser = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => null,
    ]);
    $multiRoleUser->roles()->sync([$patientRole->id, $doctorRole->id]);

    $this->actingAs($multiRoleUser)
        ->get('/api/v1/attendance/status')
        ->assertRedirect(route('role.selection'));
});

it('attaches verified middleware to profile check-email and check-dni endpoints', function (): void {
    $routes = app('router')->getRoutes();

    $checkEmailRoute = $routes->getByName('profile.check-email');
    $checkDniRoute = $routes->getByName('profile.check-dni');

    expect($checkEmailRoute)->not->toBeNull()
        ->and($checkEmailRoute->gatherMiddleware())->toContain('verified')
        ->and($checkDniRoute)->not->toBeNull()
        ->and($checkDniRoute->gatherMiddleware())->toContain('verified');

    $verified = User::factory()->create([
        'email' => 'verified.lookup@example.test',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($verified)
        ->getJson('/settings/profile/check-email?email=otro@example.com')
        ->assertOk()
        ->assertJson(['exists' => false]);
});

it('fails closed on unregistered dashboard module segments for non-superusers in EnsureModuleAccess', function (): void {
    $middleware = new EnsureModuleAccess;

    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $doctorRequest = Request::create('/dashboard/doctor/non-existent-module-xyz', 'GET');
    $doctorRequest->setUserResolver(static fn (): User => $doctor);

    expect(fn () => $middleware->handle($doctorRequest, static fn (): Response => new Response('allowed', 200)))
        ->toThrow(HttpException::class);

    $superRole = Role::query()->firstOrCreate(['slug' => Role::SUPERUSER_SLUG], ['name' => 'Superusuario']);
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $superRequest = Request::create('/dashboard/superusuario/non-existent-module-xyz', 'GET');
    $superRequest->setUserResolver(static fn (): User => $superuser);

    $response = $middleware->handle($superRequest, static fn (): Response => new Response('allowed', 200));
    expect($response->getStatusCode())->toBe(200);
});

it('caps PDF OCR processing to MAX_PDF_PAGES = 5 and strictly allowlists temp extensions', function (): void {
    expect(TesseractOcrDocumentService::MAX_PDF_PAGES)->toBe(5);

    $service = app(TesseractOcrDocumentService::class);
    $method = new ReflectionMethod($service, 'resolveSafeExtension');
    $method->setAccessible(true);

    $pngFile = UploadedFile::fake()->image('scan.png', 10, 10);
    $pdfFile = UploadedFile::fake()->create('order.pdf', 10, 'application/pdf');
    $disguisedPhp = UploadedFile::fake()->create('fake.php', 10, 'text/x-php');

    expect($method->invoke($service, $pngFile))->toBe('png')
        ->and($method->invoke($service, $pdfFile))->toBe('pdf')
        ->and($method->invoke($service, $disguisedPhp))->toBe('bin');
});
