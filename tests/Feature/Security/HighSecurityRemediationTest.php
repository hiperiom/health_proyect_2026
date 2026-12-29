<?php

declare(strict_types=1);

use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\HealthCenter;
use App\Models\MedicalRecord;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Psr\Log\LoggerInterface;

function ensureRoleModulePermission(string $roleSlug, string $moduleName, array $permissionSlugs): Role
{
    $role = Role::query()->firstOrCreate(
        ['slug' => $roleSlug],
        ['name' => ucfirst($roleSlug)],
    );

    $module = Module::query()->firstOrCreate(
        ['name' => $moduleName],
        ['display_name' => ucfirst($moduleName), 'description' => $moduleName],
    );

    $role->modules()->syncWithoutDetaching([$module->id]);

    foreach ($permissionSlugs as $slug) {
        $perm = Permission::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'module' => $moduleName],
        );

        DB::table('roles_modules_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'module_id' => $module->id,
            'permission_id' => $perm->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return $role;
}

it('forbids patients from mutating active health center or branch via facility-selection endpoints', function (): void {
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);

    $patient = User::factory()->paciente()->create([
        'email_verified_at' => now(),
        'requires_profile_completion' => false,
        'active_health_center_id' => null,
        'active_ambulatory_id' => null,
    ]);
    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'created_by_user_id' => $patient->id,
    ]);

    $this->actingAs($patient)
        ->post('/facility-selection', [
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
        ])
        ->assertForbidden();

    $this->actingAs($patient)
        ->post('/branch-selection', [
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
        ])
        ->assertForbidden();

    $patient->refresh();
    expect($patient->active_health_center_id)->toBeNull()
        ->and($patient->active_ambulatory_id)->toBeNull();
});

it('requires assistance-dashboard permission to call patients from digital queue', function (): void {
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);

    $readOnlyRole = ensureRoleModulePermission('solo-turnero-test', 'digital-queue', ['digital-queue.read']);
    $viewer = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $readOnlyRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $viewer->roles()->sync([$readOnlyRole->id]);

    $assistantRole = ensureRoleModulePermission('asistencial', 'digital-queue', ['digital-queue.read']);
    ensureRoleModulePermission('asistencial', 'assistance-dashboard', ['assistance-dashboard.read']);
    $assistant = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $assistantRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $assistant->roles()->sync([$assistantRole->id]);

    $booking = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'arrival_order' => 1,
    ]);

    $this->actingAs($viewer)
        ->postJson(route('digital-queue.bookings.call', ['role' => 'solo-turnero-test', 'booking' => $booking]))
        ->assertForbidden();

    $this->actingAs($assistant)
        ->postJson(route('digital-queue.bookings.call', ['role' => 'asistencial', 'booking' => $booking]))
        ->assertOk();
});

it('blocks patients from medical records policy even with a direct permission and logs doctor PHI reads', function (): void {
    $doctorRole = ensureRoleModulePermission('doctor', 'medical-records', ['medical-records.read']);
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $readPerm = Permission::query()->firstOrCreate(
        ['slug' => 'medical-records.read'],
        ['name' => 'medical-records.read', 'module' => 'medical-records'],
    );

    $patient = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $patientRole->id,
        'requires_profile_completion' => false,
    ]);
    $patient->roles()->sync([$patientRole->id]);
    $patient->permissions()->syncWithoutDetaching([$readPerm->id]);

    $doctor = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $doctorRole->id,
    ]);
    $doctor->roles()->sync([$doctorRole->id]);

    $record = MedicalRecord::query()->create([
        'mrn' => 'MRN-2026-SEC-01',
        'fhir_uuid' => (string) Str::uuid(),
        'patient_user_id' => $patient->id,
        'status' => 'active',
        'opened_by_user_id' => $doctor->id,
    ]);

    expect($patient->can('viewAny', MedicalRecord::class))->toBeFalse()
        ->and($patient->can('view', $record))->toBeFalse();

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')
        ->once()
        ->withArgs(fn (string $event, array $ctx): bool => $event === 'phi.medical_record_viewed'
            && ($ctx['medical_record_id'] ?? null) === $record->id
            && ($ctx['actor_id'] ?? null) === $doctor->id);

    Log::shouldReceive('channel')
        ->with('security')
        ->andReturn($logger);

    $this->actingAs($doctor)
        ->get(route('medical-records.show', ['role' => 'doctor', 'medicalRecord' => $record]))
        ->assertOk();
});

it('hardens telemedicine guest room privacy, expiry, status transitions, and reopen refresh', function (): void {
    $doctorRole = ensureRoleModulePermission('doctor', 'telemedicine', ['telemedicine.read', 'telemedicine.create']);
    $doctor = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $doctorRole->id,
    ]);
    $doctor->roles()->sync([$doctorRole->id]);

    $patient = User::factory()->paciente()->create([
        'name' => 'Paciente Privado Real',
    ]);

    $session = TelemedicineSession::factory()->create([
        'doctor_user_id' => $doctor->id,
        'patient_user_id' => $patient->id,
        'reason' => 'Diagnóstico confidencial reservado',
        'status' => 'scheduled',
        'invite_token_expires_at' => now()->addHours(2),
    ]);

    // Guest room hides PHI reason and patient full name, and sets privacy headers
    $guestPage = $this->get("/telemedicine/join/{$session->invite_token}");
    $guestPage->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/GuestJoin')
            ->missing('session.reason')
            ->where('session.default_guest_name', 'Paciente Invitado')
        );

    // Guest token does NOT activate a scheduled session
    $this->postJson("/telemedicine/join/{$session->invite_token}/token", [
        'guest_name' => 'Visitante',
    ])
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertJsonPath('session_status', 'scheduled');

    expect($session->refresh()->status)->toBe('scheduled');

    // Expired token returns 410 on both room and token endpoint
    $session->update(['invite_token_expires_at' => now()->subMinute()]);

    $this->get("/telemedicine/join/{$session->invite_token}")->assertStatus(410);
    $this->postJson("/telemedicine/join/{$session->invite_token}/token", [
        'guest_name' => 'Visitante',
    ])->assertStatus(410);

    // Ended consultation returns 410 on room and 409 on token endpoint
    $session->update([
        'status' => 'completed',
        'invite_token_expires_at' => now()->addHours(2),
    ]);

    $this->get("/telemedicine/join/{$session->invite_token}")->assertStatus(410);
    $this->postJson("/telemedicine/join/{$session->invite_token}/token", [
        'guest_name' => 'Visitante',
    ])->assertStatus(409);

    // Reopening refreshes expiry and restores guest access
    $session->update(['invite_token_expires_at' => now()->subHour()]);
    $this->actingAs($doctor)
        ->postJson(route('telemedicine.reopen', ['role' => 'doctor', 'telemedicineSession' => $session]))
        ->assertOk();

    expect($session->refresh()->invite_token_expires_at?->isFuture())->toBeTrue();

    $this->get("/telemedicine/join/{$session->invite_token}")->assertOk();
});

it('prevents scanner from resolving non-patient accounts, masks contact PII, and logs PHI lookups', function (): void {
    $superRole = Role::query()->firstOrCreate(['slug' => Role::SUPERUSER_SLUG], ['name' => 'Superusuario']);
    $operator = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $superRole->id,
    ]);
    $operator->roles()->sync([$superRole->id]);

    // Non-patient account must NOT resolve via PAC-{id}
    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', ['codigo' => 'PAC-'.$operator->id])
        ->assertNotFound();

    $patient = User::factory()->paciente()->create([
        'name' => 'Lucía Méndez',
        'email' => 'lucia.mendez@example.test',
    ]);
    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'created_by_user_id' => $operator->id,
        'first_name' => 'Lucía',
        'last_name' => 'Méndez',
        'dni' => '25001122',
        'phone_mobile' => '04141234567',
    ]);

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('info')
        ->once()
        ->withArgs(fn (string $event, array $ctx): bool => $event === 'phi.scanner_lookup'
            && ($ctx['entity_type'] ?? null) === 'patient'
            && ($ctx['target_id'] ?? null) === $patient->id);

    Log::shouldReceive('channel')
        ->with('security')
        ->andReturn($logger);

    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', ['codigo' => 'PAC-'.$patient->id])
        ->assertOk()
        ->assertJsonPath('data.email', 'l***@example.test')
        ->assertJsonPath('data.phone_mobile', '*******4567');
});

it('forbids staff and already-completed patients from self-attaching paciente role via onboarding endpoint', function (): void {
    $doctor = User::factory()->doctor()->create([
        'email_verified_at' => now(),
        'requires_profile_completion' => true,
    ]);

    $payload = [
        'first_name' => 'Nombre',
        'last_name' => 'Apellido',
        'nacionality' => 'V',
        'dni' => '28999888',
        'birth_date' => '1990-01-01',
        'gender' => 'M',
        'phone_mobile' => '04149998877',
    ];

    $this->actingAs($doctor)
        ->post('/patient-profile/complete', $payload)
        ->assertForbidden();

    expect($doctor->fresh()->roles()->where('slug', 'paciente')->exists())->toBeFalse();

    $completedPatient = User::factory()->paciente()->create([
        'email' => 'completed.patient@example.test',
        'email_verified_at' => now(),
        'requires_profile_completion' => false,
    ]);
    UsersProfile::factory()->create([
        'user_id' => $completedPatient->id,
        'created_by_user_id' => $completedPatient->id,
    ]);

    $this->actingAs($completedPatient)
        ->post('/patient-profile/complete', $payload)
        ->assertForbidden();

    $pendingPatient = User::factory()->paciente()->create([
        'email' => 'pending.patient@example.test',
        'email_verified_at' => now(),
        'requires_profile_completion' => true,
    ]);

    $this->actingAs($pendingPatient)
        ->post('/patient-profile/complete', array_merge($payload, ['dni' => '28999777']))
        ->assertRedirect(route('role.dashboard', ['role' => 'paciente']));

    expect($pendingPatient->fresh()->requires_profile_completion)->toBeFalse();
});
