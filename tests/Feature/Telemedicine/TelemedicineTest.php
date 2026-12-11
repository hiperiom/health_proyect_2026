<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function createRoleWithTelemedicinePermissions(string $slug, string $name, array $permissionSlugs): Role
{
    $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    $module = Module::query()->where('name', 'telemedicine')->firstOrFail();

    $role->modules()->syncWithoutDetaching([$module->id]);

    $permissionIds = Permission::query()
        ->whereIn('slug', $permissionSlugs)
        ->pluck('id');

    foreach ($permissionIds as $permissionId) {
        $exists = DB::table('roles_modules_permissions')
            ->where('role_id', $role->id)
            ->where('module_id', $module->id)
            ->where('permission_id', $permissionId)
            ->exists();

        if (! $exists) {
            DB::table('roles_modules_permissions')->insert([
                'role_id' => $role->id,
                'module_id' => $module->id,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    return $role;
}

it('registers telemedicine module and enforces strict participant and clinical policies', function (): void {
    $this->get('/telemedicine')->assertRedirect('/login');

    $module = Module::query()->where('name', 'telemedicine')->firstOrFail();
    expect($module->display_name)->toBe('Telemedicina')
        ->and($module->type)->toBe(ModuleType::Registration);

    expect(Permission::query()->where('slug', 'telemedicine.read')->exists())->toBeTrue()
        ->and(Permission::query()->where('slug', 'telemedicine.create')->exists())->toBeTrue();

    $doctorRole = createRoleWithTelemedicinePermissions('doctor', 'Doctor', ['telemedicine.read', 'telemedicine.create']);
    $patientRole = createRoleWithTelemedicinePermissions('paciente', 'Paciente', ['telemedicine.read']);

    $assignedDoctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $assignedDoctor->roles()->sync([$doctorRole->id]);

    $otherDoctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $otherDoctor->roles()->sync([$doctorRole->id]);

    $assignedPatient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $assignedPatient->roles()->sync([$patientRole->id]);

    $otherPatient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $otherPatient->roles()->sync([$patientRole->id]);

    $session = TelemedicineSession::factory()->create([
        'doctor_user_id' => $assignedDoctor->id,
        'patient_user_id' => $assignedPatient->id,
    ]);

    // Assigned doctor can open telemedicine page
    $this->actingAs($assignedDoctor)
        ->get('/telemedicine')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/Index')
            ->has('sessions', 1)
        );

    // Unassigned doctor cannot request OpenVidu token for another doctor's consultation
    $this->actingAs($otherDoctor)
        ->postJson("/telemedicine/{$session->id}/token")
        ->assertForbidden();

    // Unassigned patient cannot request OpenVidu token
    $this->actingAs($otherPatient)
        ->postJson("/telemedicine/{$session->id}/token")
        ->assertForbidden();

    // Hard lock: the patient role only ever accesses its own dashboard,
    // so even the assigned patient is blocked from the standalone
    // telemedicine routes (token, notes and end all stay forbidden).
    $this->actingAs($assignedPatient)
        ->postJson("/telemedicine/{$session->id}/token")
        ->assertForbidden();

    $this->actingAs($assignedPatient)
        ->patchJson("/telemedicine/{$session->id}/notes", [
            'clinical_notes' => 'Intento no autorizado',
        ])
        ->assertForbidden();

    $this->actingAs($assignedPatient)
        ->postJson("/telemedicine/{$session->id}/end")
        ->assertForbidden();
});

it('communicates with OpenVidu REST API via Laravel Http client to create sessions, issue tokens, and close sessions', function (): void {
    config()->set('services.openvidu.url', 'https://openvidu.test:4443');
    config()->set('services.openvidu.secret', 'MY_SECRET');
    config()->set('services.openvidu.verify_ssl', false);

    Http::fake([
        'https://openvidu.test:4443/openvidu/api/sessions' => Http::response([
            'id' => 'medicalapp_session_abc',
        ], 200),
        'https://openvidu.test:4443/openvidu/api/sessions/medicalapp_session_abc/connection' => Http::response([
            'id' => 'con_12345',
            'token' => 'wss://openvidu.test:4443?sessionId=medicalapp_session_abc&token=tok_xyz',
        ], 200),
        'https://openvidu.test:4443/openvidu/api/sessions/medicalapp_session_abc' => Http::response('', 204),
    ]);

    $doctorRole = createRoleWithTelemedicinePermissions('doctor', 'Doctor', ['telemedicine.read', 'telemedicine.create']);
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $patient = User::factory()->create();

    $session = TelemedicineSession::factory()->create([
        'openvidu_session_id' => 'medicalapp_session_abc',
        'doctor_user_id' => $doctor->id,
        'patient_user_id' => $patient->id,
        'status' => 'scheduled',
    ]);

    $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/token")
        ->assertOk()
        ->assertJsonPath('connection.mode', 'openvidu')
        ->assertJsonPath('connection.session_id', 'medicalapp_session_abc')
        ->assertJsonPath('connection.connection_id', 'con_12345')
        ->assertJsonPath('connection.token', 'wss://openvidu.test:4443?sessionId=medicalapp_session_abc&token=tok_xyz')
        ->assertJsonPath('session_status', 'active');

    $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/end")
        ->assertOk()
        ->assertJsonPath('status', 'completed');

    expect($session->refresh()->status)->toBe('completed')
        ->and($session->ended_at)->not->toBeNull();
});

it('persists clinical notes, recipes, lab orders, and medical certificates via real-time JSON endpoints', function (): void {
    $doctorRole = createRoleWithTelemedicinePermissions('doctor', 'Doctor', ['telemedicine.read', 'telemedicine.create']);
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $patient = User::factory()->create();

    $session = TelemedicineSession::factory()->create([
        'doctor_user_id' => $doctor->id,
        'patient_user_id' => $patient->id,
    ]);

    // 1. Real-time evolution notes autosave
    $this->actingAs($doctor)
        ->patchJson("/telemedicine/{$session->id}/notes", [
            'clinical_notes' => 'Paciente estable, sin disnea, tensión controlada.',
        ])
        ->assertOk()
        ->assertJsonPath('clinical_notes', 'Paciente estable, sin disnea, tensión controlada.');

    // 2. Dynamic prescription creation + validation
    $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/prescriptions", [
            'items' => [],
        ])
        ->assertUnprocessable();

    $rxResponse = $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/prescriptions", [
            'notes' => 'Control en 15 días.',
            'items' => [
                [
                    'drug' => 'Acetaminofén',
                    'presentation' => 'Tabletas 500 mg',
                    'dosage' => '1 tableta',
                    'frequency' => 'Cada 8 horas',
                    'duration' => '5 días',
                    'instructions' => 'Tomar después de comer.',
                ],
            ],
        ])
        ->assertCreated()
        ->assertJsonCount(1, 'prescriptions');

    $rxId = $rxResponse->json('prescription.id');

    // 3. Laboratory / imaging order
    $labResponse = $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/lab-orders", [
            'priority' => 'urgente',
            'studies' => ['Hematología completa', 'Perfil lipídico', 'Rayos X de tórax PA'],
            'observations' => 'Acudir en ayunas de 12 horas.',
        ])
        ->assertCreated()
        ->assertJsonCount(1, 'lab_orders')
        ->assertJsonCount(3, 'lab_order.studies');

    $labId = $labResponse->json('lab_order.id');

    // 4. Medical certificate (rest with CIE-10)
    $certResponse = $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/certificates", [
            'type' => 'rest',
            'rest_days' => 3,
            'start_date' => '2026-12-10',
            'cie10_code' => 'J06.9',
            'diagnosis' => 'Infección aguda de las vías respiratorias superiores',
            'observations' => 'Reposo domiciliario absoluto y control evolutivo.',
        ])
        ->assertCreated()
        ->assertJsonPath('certificate.type_label', 'Reposo Médico')
        ->assertJsonPath('certificate.rest_days', 3)
        ->assertJsonPath('certificate.end_date', '2026-12-12')
        ->assertJsonPath('certificate.cie10_code', 'J06.9');

    $certId = $certResponse->json('certificate.id');

    // Cleanup deletions work cleanly
    $this->actingAs($doctor)
        ->deleteJson("/telemedicine/{$session->id}/prescriptions/{$rxId}")
        ->assertOk()
        ->assertJsonCount(0, 'prescriptions');

    $this->actingAs($doctor)
        ->deleteJson("/telemedicine/{$session->id}/lab-orders/{$labId}")
        ->assertOk()
        ->assertJsonCount(0, 'lab_orders');

    $this->actingAs($doctor)
        ->deleteJson("/telemedicine/{$session->id}/certificates/{$certId}")
        ->assertOk()
        ->assertJsonCount(0, 'certificates');
});

it('allows assigned doctor to end and reopen a consultation to call again while blocking patient', function (): void {
    $doctorRole = createRoleWithTelemedicinePermissions('doctor', 'Doctor', ['telemedicine.read', 'telemedicine.create']);
    $patientRole = createRoleWithTelemedicinePermissions('paciente', 'Paciente', ['telemedicine.read']);

    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $session = TelemedicineSession::factory()->create([
        'doctor_user_id' => $doctor->id,
        'patient_user_id' => $patient->id,
        'status' => 'active',
    ]);

    // End the consultation
    $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/end")
        ->assertOk()
        ->assertJsonPath('status', 'completed');

    expect($session->refresh()->status)->toBe('completed');
    expect($session->ended_at)->not->toBeNull();

    // Patient cannot reopen the consultation
    $this->actingAs($patient)
        ->postJson("/telemedicine/{$session->id}/reopen")
        ->assertForbidden();

    // Assigned doctor can reopen (Volver a llamar) to reactivate the consultation
    $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/reopen")
        ->assertOk()
        ->assertJsonPath('status', 'active')
        ->assertJsonPath('ended_at', null);

    expect($session->refresh()->status)->toBe('active');
    expect($session->ended_at)->toBeNull();
});

it('exposes a shareable invite link so an unauthenticated patient or guest can join in a separate tab', function (): void {
    $doctorRole = createRoleWithTelemedicinePermissions('doctor', 'Doctor', ['telemedicine.read', 'telemedicine.create']);
    $patientRole = createRoleWithTelemedicinePermissions('paciente', 'Paciente', ['telemedicine.read']);

    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $session = TelemedicineSession::factory()->create([
        'doctor_user_id' => $doctor->id,
        'patient_user_id' => $patient->id,
        'status' => 'active',
        'clinical_notes' => 'Nota confidencial solo para el médico',
    ]);

    expect($session->invite_token)->not->toBeEmpty();

    // Doctor sees invite_url on /telemedicine
    $this->actingAs($doctor)
        ->get('/telemedicine')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/Index')
            ->where('sessions.0.invite_token', $session->invite_token)
            ->where('sessions.0.invite_url', route('telemedicine.guest.join', ['inviteToken' => $session->invite_token]))
        );

    // Invalid token returns 404
    $this->get('/telemedicine/join/non-existent-token-123')->assertNotFound();

    // Unauthenticated guest/patient can open the guest room without exposing private clinical data
    $this->get("/telemedicine/join/{$session->invite_token}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/GuestJoin')
            ->where('session.code', $session->code)
            ->where('session.invite_token', $session->invite_token)
            ->missing('session.clinical_notes')
            ->missing('session.prescriptions')
        );

    // Guest can request an OpenVidu / local_preview connection token
    $this->postJson("/telemedicine/join/{$session->invite_token}/token", [
        'guest_name' => 'María Invitada',
    ])
        ->assertOk()
        ->assertJsonPath('participant_role', 'guest')
        ->assertJsonPath('guest_name', 'María Invitada')
        ->assertJsonPath('connection.session_id', $session->openvidu_session_id);

    // If consultation is ended, guest token is rejected with 409 until reopened
    $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/end")
        ->assertOk();

    $this->postJson("/telemedicine/join/{$session->invite_token}/token", [
        'guest_name' => 'María Invitada',
    ])->assertStatus(409);

    // Reopening restores guest access
    $this->actingAs($doctor)
        ->postJson("/telemedicine/{$session->id}/reopen")
        ->assertOk();

    $this->postJson("/telemedicine/join/{$session->invite_token}/token", [
        'guest_name' => 'María Invitada',
    ])->assertOk();
});
