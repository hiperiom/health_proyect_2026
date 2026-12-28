<?php

use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Enums\EmergencyCareStatus;
use App\Enums\EmergencyEventType;
use App\Enums\EmergencyTriageLevel;
use App\Models\ClinicalEpisode;
use App\Models\Doctor;
use App\Models\EmergencyCare;
use App\Models\MedicalRecord;
use App\Models\Module;
use App\Models\Nurse;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\PatientPasswordSetupNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $module = Module::query()->where('name', 'emergency-care')->first();
    if ($module !== null) {
        $permIds = Permission::query()->where('module', 'emergency-care')->pluck('id')->all();
        foreach (['superusuario', 'administrador', 'asistencial', 'doctor', 'enfermeria'] as $slug) {
            $role = Role::query()->where('slug', $slug)->first();
            if ($role === null) {
                continue;
            }
            $role->modules()->syncWithoutDetaching([$module->id]);
            foreach ($permIds as $permId) {
                DB::table('roles_modules_permissions')->insertOrIgnore([
                    'role_id' => $role->id,
                    'module_id' => $module->id,
                    'permission_id' => $permId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
});

it('enforces auth and role access on emergency care module', function () {
    $this->get('/dashboard/asistencial/emergency-care')
        ->assertRedirect(route('login'));

    $patient = User::factory()->paciente()->create(['email' => fake()->unique()->safeEmail(), 'email_verified_at' => now()]);
    $this->actingAs($patient)
        ->get('/dashboard/paciente/emergency-care')
        ->assertForbidden();

    $assistant = User::factory()->asistencial()->create(['email' => fake()->unique()->safeEmail(), 'email_verified_at' => now()]);
    $doctor = User::factory()->doctor()->create(['email' => fake()->unique()->safeEmail(), 'email_verified_at' => now()]);
    $nurse = User::factory()->enfermeria()->create(['email' => fake()->unique()->safeEmail(), 'email_verified_at' => now()]);

    $this->actingAs($assistant)
        ->get('/dashboard/asistencial/emergency-care')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('emergency_care/Index'));

    $this->actingAs($doctor)
        ->get('/dashboard/doctor/emergency-care')
        ->assertSuccessful();

    $this->actingAs($nurse)
        ->get('/dashboard/enfermeria/emergency-care')
        ->assertSuccessful();
});

it('registers an emergency for an existing patient, attaches team, and auto-creates MedicalRecord and Emergency ClinicalEpisode', function () {
    $assistant = User::factory()->asistencial()->create(['email' => fake()->unique()->safeEmail(), 'email_verified_at' => now()]);
    $patient = User::factory()->paciente()->create(['email' => fake()->unique()->safeEmail(), 'name' => 'Luis Torres']);
    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'created_by_user_id' => $assistant->id,
        'dni' => '20445566',
    ]);

    $doctor = Doctor::factory()->create(['is_active' => true]);
    $nurse = Nurse::factory()->create(['is_active' => true]);

    $this->actingAs($assistant)
        ->getJson('/dashboard/asistencial/emergency-care/lookup-patients?q=20445566')
        ->assertSuccessful()
        ->assertJsonPath('patients.0.id', $patient->id);

    $this->actingAs($assistant)
        ->post('/dashboard/asistencial/emergency-care', [
            'patient_mode' => 'existing',
            'patient_user_id' => $patient->id,
            'event_type' => EmergencyEventType::TrafficAccident->value,
            'triage_level' => EmergencyTriageLevel::Level2->value,
            'status' => EmergencyCareStatus::InAttention->value,
            'incident_location' => 'Av. frente a la sucursal principal',
            'chief_complaint' => 'Traumatismo en extremidad inferior por colisión vehicular',
            'initial_vitals' => [
                'blood_pressure' => '130/85',
                'heart_rate' => 104,
                'spo2' => 96,
            ],
            'procedures_applied' => 'Inmovilización y curación inicial.',
            'doctor_ids' => [$doctor->id],
            'nurse_ids' => [$nurse->id],
        ])
        ->assertRedirect(route('emergency-care.index'));

    $event = EmergencyCare::query()->latest('id')->first();
    expect($event)->not->toBeNull();
    expect($event->is_unidentified)->toBeFalse();
    expect($event->patient_user_id)->toBe($patient->id);
    expect($event->doctors->pluck('id')->all())->toContain($doctor->id);
    expect($event->nurses->pluck('id')->all())->toContain($nurse->id);
    expect($event->medical_record_id)->not->toBeNull();
    expect($event->clinical_episode_id)->not->toBeNull();

    $record = MedicalRecord::query()->find($event->medical_record_id);
    $episode = ClinicalEpisode::query()->find($event->clinical_episode_id);
    expect($record?->patient_user_id)->toBe($patient->id);
    expect($episode?->episode_type)->toBe(ClinicalEpisodeType::Emergency);
    expect($episode?->status)->toBe(ClinicalEpisodeStatus::Open);
    expect($episode?->activities()->count())->toBeGreaterThanOrEqual(1);
});

it('registers an emergency in quick_register mode, sends password setup email, and links EHR episode', function () {
    Notification::fake();

    $assistant = User::factory()->asistencial()->create(['email' => fake()->unique()->safeEmail(), 'email_verified_at' => now()]);
    $nurse = Nurse::factory()->create(['is_active' => true]);

    $this->actingAs($assistant)
        ->post('/dashboard/asistencial/emergency-care', [
            'patient_mode' => 'quick_register',
            'quick_first_name' => 'Pedro',
            'quick_last_name' => 'Castillo',
            'quick_nacionality' => 'V',
            'quick_dni' => '25998877',
            'quick_email' => 'pedro.emergencia@example.com',
            'quick_birth_date' => '1988-03-14',
            'quick_gender' => 'M',
            'quick_phone_mobile' => '04125551234',
            'event_type' => EmergencyEventType::FirstAid->value,
            'triage_level' => EmergencyTriageLevel::Level3->value,
            'status' => EmergencyCareStatus::Stabilized->value,
            'chief_complaint' => 'Corte superficial en antebrazo derecho',
            'procedures_applied' => 'Lavado estéril y vendaje compresivo.',
            'doctor_ids' => [],
            'nurse_ids' => [$nurse->id],
        ])
        ->assertRedirect(route('emergency-care.index'));

    $patient = User::query()->where('email', 'pedro.emergencia@example.com')->first();
    expect($patient)->not->toBeNull();
    Notification::assertSentTo($patient, PatientPasswordSetupNotification::class);

    $event = EmergencyCare::query()->where('patient_user_id', $patient->id)->first();
    expect($event)->not->toBeNull();
    expect($event->clinical_episode_id)->not->toBeNull();
    expect($event->clinicalEpisode?->status)->toBe(ClinicalEpisodeStatus::InFollowup);
});

it('registers an unidentified (NN) emergency and links it to a real patient afterwards', function () {
    $assistant = User::factory()->asistencial()->create(['email' => fake()->unique()->safeEmail(), 'email_verified_at' => now()]);
    $doctor = Doctor::factory()->create(['is_active' => true]);

    $this->actingAs($assistant)
        ->post('/dashboard/asistencial/emergency-care', [
            'patient_mode' => 'unidentified',
            'unidentified_alias' => 'NN Masculino - Choque frente a la sede',
            'unidentified_notes' => 'Camisa azul, ingresa inconsciente sin documentos.',
            'event_type' => EmergencyEventType::TrafficAccident->value,
            'triage_level' => EmergencyTriageLevel::Level1->value,
            'status' => EmergencyCareStatus::InAttention->value,
            'chief_complaint' => 'Politraumatismo severo',
            'doctor_ids' => [$doctor->id],
            'nurse_ids' => [],
        ])
        ->assertRedirect(route('emergency-care.index'));

    $event = EmergencyCare::query()->latest('id')->first();
    expect($event)->not->toBeNull();
    expect($event->is_unidentified)->toBeTrue();
    expect($event->patient_user_id)->toBeNull();
    expect($event->clinical_episode_id)->toBeNull();

    // Now link to an existing patient
    $patient = User::factory()->paciente()->create(['email' => fake()->unique()->safeEmail(), 'name' => 'Jorge Salazar']);
    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'created_by_user_id' => $assistant->id,
        'dni' => '18776655',
    ]);

    $this->actingAs($assistant)
        ->post("/dashboard/asistencial/emergency-care/{$event->id}/link-patient", [
            'patient_mode' => 'existing',
            'patient_user_id' => $patient->id,
        ])
        ->assertRedirect(route('emergency-care.index'));

    $event->refresh();
    expect($event->is_unidentified)->toBeFalse();
    expect($event->patient_user_id)->toBe($patient->id);
    expect($event->medical_record_id)->not->toBeNull();
    expect($event->clinical_episode_id)->not->toBeNull();
});

it('updates emergency status and syncs clinical episode status, validates team requirement, and soft-deletes', function () {
    $assistant = User::factory()->asistencial()->create(['email' => fake()->unique()->safeEmail(), 'email_verified_at' => now()]);
    $doctor = Doctor::factory()->create(['is_active' => true]);
    $nurse = Nurse::factory()->create(['is_active' => true]);
    $patient = User::factory()->paciente()->create(['email' => fake()->unique()->safeEmail()]);
    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'created_by_user_id' => $assistant->id,
    ]);

    // Fails when neither doctor nor nurse is assigned
    $this->actingAs($assistant)
        ->post('/dashboard/asistencial/emergency-care', [
            'patient_mode' => 'unidentified',
            'unidentified_alias' => 'NN Prueba',
            'event_type' => EmergencyEventType::FirstAid->value,
            'triage_level' => EmergencyTriageLevel::Level4->value,
            'chief_complaint' => 'Golpe leve',
            'doctor_ids' => [],
            'nurse_ids' => [],
        ])
        ->assertSessionHasErrors(['doctor_ids']);

    // Invalid route parameter returns 404
    $this->actingAs($assistant)
        ->patch('/dashboard/asistencial/emergency-care/not-a-number', [])
        ->assertNotFound();

    // Create valid event then update to discharged
    $this->actingAs($assistant)
        ->post('/dashboard/asistencial/emergency-care', [
            'patient_mode' => 'existing',
            'patient_user_id' => $patient->id,
            'event_type' => EmergencyEventType::TraumaInjury->value,
            'triage_level' => EmergencyTriageLevel::Level3->value,
            'status' => EmergencyCareStatus::InAttention->value,
            'chief_complaint' => 'Esguince de tobillo',
            'doctor_ids' => [$doctor->id],
            'nurse_ids' => [],
        ])
        ->assertRedirect(route('emergency-care.index'));

    $event = EmergencyCare::query()->latest('id')->firstOrFail();

    $this->actingAs($assistant)
        ->patch("/dashboard/asistencial/emergency-care/{$event->id}", [
            'event_type' => EmergencyEventType::TraumaInjury->value,
            'triage_level' => EmergencyTriageLevel::Level3->value,
            'status' => EmergencyCareStatus::Discharged->value,
            'chief_complaint' => 'Esguince de tobillo grado I',
            'outcome_notes' => 'Alta con reposo y férula.',
            'doctor_ids' => [$doctor->id],
            'nurse_ids' => [$nurse->id],
        ])
        ->assertRedirect(route('emergency-care.index'));

    $event->refresh();
    expect($event->status)->toBe(EmergencyCareStatus::Discharged);
    expect($event->discharged_at)->not->toBeNull();
    expect($event->nurses->pluck('id')->all())->toContain($nurse->id);
    expect($event->clinicalEpisode?->status)->toBe(ClinicalEpisodeStatus::Resolved);

    $this->actingAs($assistant)
        ->delete("/dashboard/asistencial/emergency-care/{$event->id}")
        ->assertRedirect(route('emergency-care.index'));

    expect(EmergencyCare::withTrashed()->find($event->id)?->deleted_at)->not->toBeNull();
});
