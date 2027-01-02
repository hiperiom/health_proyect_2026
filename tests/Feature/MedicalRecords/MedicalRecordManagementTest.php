<?php

use App\Enums\ClinicalActivityType;
use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Enums\ModuleType;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\ClinicalActivity;
use App\Models\ClinicalEpisode;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\MrnGenerator;
use Inertia\Testing\AssertableInertia as Assert;

it('generates and verifies international Luhn-checked MRNs', function (): void {
    $mrn = MrnGenerator::format(2026, 142);

    expect($mrn)->toMatch('/^HCE-2026-000142-\d$/')
        ->and(MrnGenerator::verify($mrn))->toBeTrue();

    // Tampered check digit fails Luhn verification
    $lastDigit = (int) substr($mrn, -1);
    $tampered = substr($mrn, 0, -1).(string) (($lastDigit + 1) % 10);

    expect(MrnGenerator::verify($tampered))->toBeFalse();
});

it('registers medical-records as a CRUD module and enforces role and permission access', function (): void {
    $this->get('/medical-records')->assertRedirect('/login');

    $module = Module::query()->where('name', 'medical-records')->firstOrFail();
    expect($module->display_name)->toBe('Historias Médicas')
        ->and($module->type)->toBe(ModuleType::Crud);

    foreach (['read', 'create', 'update', 'delete'] as $action) {
        expect(Permission::query()->where('slug', "medical-records.{$action}")->exists())->toBeTrue();
    }

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id, 'requires_profile_completion' => false]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/medical-records')
        ->assertForbidden();

    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $this->actingAs($doctor)
        ->get('/dashboard/doctor/medical-records')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_records/Index')
            ->has('records.data')
            ->has('metrics')
        );
});

it('supports full longitudinal EHR lifecycle: quick patient creation, episodes, follow-ups, lab exams, and emergency specialist referral', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $specialty = MedicalSpecialty::query()->first()
        ?? MedicalSpecialty::query()->create(['name' => 'Cardiología', 'description' => 'Corazón']);
    $ambulatory = Ambulatory::query()->first()
        ?? Ambulatory::query()->create(['name' => 'Ambulatorio Central', 'is_active' => true]);

    $doctorUser = User::factory()->create(['name' => 'Dra. Elena Mendoza']);
    $doctor = Doctor::query()->create([
        'user_id' => $doctorUser->id,
        'license_number' => 'MPPS-99001',
        'is_active' => true,
    ]);
    $doctor->specialties()->sync([$specialty->id]);

    // 1. Open new EHR via quick patient registration
    $createResponse = $this->actingAs($superuser)->post('/dashboard/superusuario/medical-records', [
        'patient_mode' => 'new',
        'first_name' => 'Carlos',
        'last_name' => 'Medina',
        'nacionality' => 'V',
        'dni' => '19888777',
        'email' => 'carlos.medina@ehr.test',
        'birth_date' => '1985-06-20',
        'gender' => 'M',
        'phone_mobile' => '+58 414-7778899',
        'blood_type' => 'A+',
        'allergies' => ['Penicilina', 'Sulfas'],
        'chronic_medications' => ['Metformina 850 mg'],
        'medical_history' => 'Diabetes mellitus tipo 2.',
        'emergency_contact_name' => 'Laura Medina',
        'emergency_contact_phone' => '+58 412-1112233',
        'emergency_contact_relationship' => 'Hermana',
    ]);

    $record = MedicalRecord::query()->latest('id')->firstOrFail();

    $createResponse->assertRedirect(route('medical-records.show', ['role' => Role::SUPERUSER_SLUG, 'medicalRecord' => $record]));
    expect(MrnGenerator::verify($record->mrn))->toBeTrue()
        ->and($record->fhir_uuid)->not->toBeEmpty()
        ->and($record->blood_type)->toBe('A+')
        ->and($record->allergies)->toBe(['Penicilina', 'Sulfas']);

    // 2. Lookup endpoint detects existing MRN for this patient
    $this->actingAs($superuser)
        ->getJson('/dashboard/superusuario/medical-records/lookup-patient?query=19888777')
        ->assertOk()
        ->assertJsonPath('found', true)
        ->assertJsonPath('existingRecord.mrn', $record->mrn);

    // 3. Open an Emergency Episode (Triage II)
    $this->actingAs($superuser)
        ->post("/dashboard/superusuario/medical-records/{$record->id}/episodes", [
            'episode_type' => ClinicalEpisodeType::Emergency->value,
            'triage_level' => 'II',
            'ambulatory_id' => $ambulatory->id,
            'medical_specialty_id' => $specialty->id,
            'attending_doctor_id' => $doctor->id,
            'chief_complaint' => 'Palpitaciones y dolor precordial agudo',
            'primary_diagnosis_code' => 'BC81',
            'primary_diagnosis_name' => 'Taquicardia supraventricular',
            'subjective' => 'Inicio súbito hace 45 minutos.',
            'vitals' => [
                'blood_pressure' => '152/94',
                'heart_rate' => 136,
                'spo2' => 96,
            ],
        ])
        ->assertRedirect();

    $emergencyEpisode = ClinicalEpisode::query()
        ->where('medical_record_id', $record->id)
        ->where('episode_type', ClinicalEpisodeType::Emergency->value)
        ->firstOrFail();

    expect($emergencyEpisode->episode_code)->toStartWith('EP-EMG-')
        ->and($emergencyEpisode->triage_level)->toBe('II')
        ->and($emergencyEpisode->activities()->count())->toBe(1);

    // 4. Create a REAL specialist AppointmentBooking directly from the Emergency Episode
    $this->actingAs($superuser)
        ->post("/dashboard/superusuario/medical-records/{$record->id}/episodes/{$emergencyEpisode->id}/specialist-referral", [
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'ambulatory_id' => $ambulatory->id,
            'appointment_date' => now()->addDays(2)->format('Y-m-d'),
            'appointment_time' => '10:00',
            'consultation_reason' => 'Evaluación cardiológica post-emergencia con Holter 24h',
            'clinical_notes' => 'Controlado en emergencia con maniobras vagales.',
            'mark_episode_referred' => true,
        ])
        ->assertRedirect();

    $emergencyEpisode->refresh();
    expect($emergencyEpisode->status)->toBe(ClinicalEpisodeStatus::Referred);

    $referralActivity = ClinicalActivity::query()
        ->where('clinical_episode_id', $emergencyEpisode->id)
        ->where('activity_type', ClinicalActivityType::SpecialistReferral->value)
        ->firstOrFail();

    expect($referralActivity->appointment_booking_id)->not->toBeNull();

    $booking = AppointmentBooking::query()->findOrFail($referralActivity->appointment_booking_id);
    expect($booking->patient_user_id)->toBe($record->patient_user_id)
        ->and($booking->medical_specialty_id)->toBe($specialty->id)
        ->and($booking->doctor_id)->toBe($doctor->id)
        ->and($booking->code)->toStartWith('CIT-');

    // 5. Open an Outpatient Consultation Episode + log Follow-up + log Critical Lab Exam
    $this->actingAs($superuser)
        ->post("/dashboard/superusuario/medical-records/{$record->id}/episodes", [
            'episode_type' => ClinicalEpisodeType::OutpatientConsultation->value,
            'medical_specialty_id' => $specialty->id,
            'chief_complaint' => 'Control metabólico trimestral',
        ])
        ->assertRedirect();

    $consultationEpisode = ClinicalEpisode::query()
        ->where('medical_record_id', $record->id)
        ->where('episode_type', ClinicalEpisodeType::OutpatientConsultation->value)
        ->firstOrFail();

    $this->actingAs($superuser)
        ->post("/dashboard/superusuario/medical-records/{$record->id}/activities", [
            'activity_type' => ClinicalActivityType::EpisodeFollowup->value,
            'clinical_episode_id' => $consultationEpisode->id,
            'title' => 'Seguimiento de adherencia farmacológica',
            'assessment' => 'Estable y asintomático.',
            'plan' => 'Continuar esquema actual.',
        ])
        ->assertRedirect();

    expect($consultationEpisode->fresh()->status)->toBe(ClinicalEpisodeStatus::InFollowup);

    $this->actingAs($superuser)
        ->post("/dashboard/superusuario/medical-records/{$record->id}/activities", [
            'activity_type' => ClinicalActivityType::LabExam->value,
            'clinical_episode_id' => $consultationEpisode->id,
            'title' => 'Hemoglobina glicosilada HbA1c',
            'lab_test_name' => 'HbA1c',
            'lab_result_summary' => 'HbA1c 8.9% (descontrol metabólico)',
            'lab_reference_range' => '< 7.0%',
            'lab_flag' => 'critical',
        ])
        ->assertRedirect();

    // 6. Close episode with epicrisis & verify Show Inertia payload
    $this->actingAs($superuser)
        ->patch("/dashboard/superusuario/medical-records/{$record->id}/episodes/{$consultationEpisode->id}/status", [
            'status' => ClinicalEpisodeStatus::Resolved->value,
            'primary_diagnosis_code' => '5A11',
            'primary_diagnosis_name' => 'Diabetes mellitus tipo 2',
            'discharge_summary' => 'Alta del episodio con ajuste de dosis.',
        ])
        ->assertRedirect();

    expect($consultationEpisode->fresh()->status)->toBe(ClinicalEpisodeStatus::Resolved)
        ->and($consultationEpisode->fresh()->closed_at)->not->toBeNull();

    $this->actingAs($superuser)
        ->get("/dashboard/superusuario/medical-records/{$record->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_records/Show')
            ->where('record.mrn', $record->mrn)
            // Emergency episode + auto-provisioned specialist referral encounter + outpatient consultation episode
            ->has('episodes', 3)
            ->has('labExams', 1)
            ->has('referrals', 1)
        );

    // 7. Update IPS summary and soft-delete record
    $this->actingAs($superuser)
        ->patch("/dashboard/superusuario/medical-records/{$record->id}", [
            'blood_type' => 'A+',
            'status' => 'archived',
            'medical_history' => 'Diabetes tipo 2 actualizada.',
        ])
        ->assertRedirect();

    expect($record->fresh()->status)->toBe('archived');

    $this->actingAs($superuser)
        ->delete("/dashboard/superusuario/medical-records/{$record->id}")
        ->assertForbidden();

    expect(MedicalRecord::query()->find($record->id))->not->toBeNull();
});
