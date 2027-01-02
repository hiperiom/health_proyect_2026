<?php

use App\Enums\ClinicalActivityType;
use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Enums\ModuleType;
use App\Models\ClinicalActivity;
use App\Models\ClinicalEpisode;
use App\Models\MedicalRecord;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers clinical-timeline as a consulta module and enforces role and permission access', function (): void {
    $this->get('/clinical-timeline')->assertRedirect('/login');

    $module = Module::query()->where('name', 'clinical-timeline')->firstOrFail();
    expect($module->display_name)->toBe('Línea de Tiempo Clínica')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'clinical-timeline.read')->exists())->toBeTrue();

    // Patient now has scoped access to their own longitudinal timeline
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id, 'requires_profile_completion' => false]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/clinical-timeline')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clinical_timeline/Index')
            ->where('roleView', 'patient')
            ->has('events')
            ->has('stats')
        );

    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $this->actingAs($doctor)
        ->get('/dashboard/doctor/clinical-timeline')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clinical_timeline/Index')
            ->where('roleView', 'doctor')
            ->has('patients')
            ->has('events')
            ->has('stats')
            ->has('capabilities')
        );
});

it('loads a specific patient EHR vertical timeline including opening milestone, episodes, and longitudinal events', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $record = MedicalRecord::factory()->create([
        'opened_by_user_id' => $superuser->id,
        'opened_at' => now()->subDays(5),
    ]);

    $episode = ClinicalEpisode::query()->create([
        'medical_record_id' => $record->id,
        'episode_code' => 'EP-EMG-2026-8881',
        'episode_type' => ClinicalEpisodeType::Emergency,
        'status' => ClinicalEpisodeStatus::Resolved,
        'triage_level' => 'II',
        'chief_complaint' => 'Crisis asmática aguda',
        'discharge_summary' => 'Egreso estable tras nebulización.',
        'opened_by_user_id' => $superuser->id,
        'opened_at' => now()->subDays(2),
        'closed_at' => now()->subDay(),
    ]);

    ClinicalActivity::query()->create([
        'medical_record_id' => $record->id,
        'clinical_episode_id' => $episode->id,
        'activity_code' => 'ACT-2026-88801',
        'activity_type' => ClinicalActivityType::EmergencyAttention,
        'title' => 'Atención inicial en shock trauma',
        'assessment' => 'Broncoespasmo moderado.',
        'plan' => 'Salbutamol nebulizado.',
        'performed_by_user_id' => $superuser->id,
        'occurred_at' => now()->subDays(2),
    ]);

    ClinicalActivity::query()->create([
        'medical_record_id' => $record->id,
        'clinical_episode_id' => $episode->id,
        'activity_code' => 'ACT-2026-88802',
        'activity_type' => ClinicalActivityType::LabExam,
        'title' => 'Gasometría arterial',
        'lab_test_name' => 'Gasometría arterial',
        'lab_result_summary' => 'pH 7.41 · PaO2 94 mmHg',
        'lab_flag' => 'normal',
        'performed_by_user_id' => $superuser->id,
        'occurred_at' => now()->subDays(2)->addHour(),
    ]);

    $this->actingAs($superuser)
        ->get("/dashboard/superusuario/clinical-timeline?record={$record->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clinical_timeline/Index')
            ->where('selectedRecord.id', $record->id)
            ->where('selectedRecord.mrn', $record->mrn)
            ->has('episodes', 1)
            // 1 episode_resolved milestone + 1 record_opened milestone = 2 milestone events (legacy activities are backfilled on migration)
            ->has('events', 2)
        );
});
