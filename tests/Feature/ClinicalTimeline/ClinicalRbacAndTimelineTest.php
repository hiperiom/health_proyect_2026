<?php

declare(strict_types=1);

use App\Contracts\ClinicalEventServiceInterface;
use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalVisibility;
use App\Enums\DiagnosticOrderStatus;
use App\Enums\DiagnosticOrderType;
use App\Models\ClinicalAuditLog;
use App\Models\DiagnosticReport;
use App\Models\MedicalRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('enforces strict role permissions between Doctor, Nursing, and Patient on timeline mutations', function (): void {
    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $nurseRole = Role::query()->where('slug', 'enfermeria')->firstOrFail();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $nurse = User::factory()->create(['active_role_id' => $nurseRole->id]);
    $nurse->roles()->sync([$nurseRole->id]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id, 'requires_profile_completion' => false]);
    $patient->roles()->sync([$patientRole->id]);

    $otherPatient = User::factory()->create(['active_role_id' => $patientRole->id, 'requires_profile_completion' => false]);
    $otherPatient->roles()->sync([$patientRole->id]);

    $record = MedicalRecord::factory()->create(['patient_user_id' => $patient->id]);
    $otherRecord = MedicalRecord::factory()->create(['patient_user_id' => $otherPatient->id]);

    // Nursing CAN record vitals and nursing notes
    $this->actingAs($nurse)
        ->post("/dashboard/enfermeria/clinical-timeline/{$record->id}/vitals", [
            'weight_kg' => 70,
            'height_cm' => 175,
            'systolic_bp' => 120,
            'diastolic_bp' => 80,
            'heart_rate' => 72,
            'spo2' => 98,
        ])
        ->assertRedirect();

    $this->actingAs($nurse)
        ->post("/dashboard/enfermeria/clinical-timeline/{$record->id}/notes", [
            'note_type' => ClinicalNoteType::NursingNote->value,
            'title' => 'Nota de enfermería turno mañana',
            'objective' => 'Paciente estable',
            'sign_now' => true,
        ])
        ->assertRedirect();

    // Nursing CANNOT create medical SOAP notes, prescriptions, or admissions/procedures
    $this->actingAs($nurse)
        ->post("/dashboard/enfermeria/clinical-timeline/{$record->id}/notes", [
            'note_type' => ClinicalNoteType::SoapEvolution->value,
            'title' => 'Intento médico por enfermería',
        ])
        ->assertForbidden();

    $this->actingAs($nurse)
        ->post("/dashboard/enfermeria/clinical-timeline/{$record->id}/prescriptions", [
            'items' => [['medication_name' => 'Amoxicilina', 'dosage' => '500mg', 'frequency' => 'c/8h']],
        ])
        ->assertForbidden();

    $this->actingAs($nurse)
        ->post("/dashboard/enfermeria/clinical-timeline/{$record->id}/admissions", [
            'admission_diagnosis_name' => 'Neumonía',
        ])
        ->assertForbidden();

    // Doctor CAN create SOAP notes and prescriptions
    $this->actingAs($doctor)
        ->post("/dashboard/doctor/clinical-timeline/{$record->id}/notes", [
            'note_type' => ClinicalNoteType::SoapEvolution->value,
            'title' => 'Evolución SOAP médica',
            'assessment' => 'Hipertensión controlada',
            'plan' => 'Continuar tratamiento',
            'sign_now' => true,
        ])
        ->assertRedirect();

    $this->actingAs($doctor)
        ->post("/dashboard/doctor/clinical-timeline/{$record->id}/prescriptions", [
            'diagnosis_name' => 'Hipertensión esencial',
            'items' => [['medication_name' => 'Losartán', 'dosage' => '50 mg', 'frequency' => 'c/24h', 'duration_days' => 30]],
            'sign_now' => true,
        ])
        ->assertRedirect();

    // Patient anti-IDOR: CANNOT view another patient's record
    $this->actingAs($patient)
        ->get("/dashboard/paciente/clinical-timeline?record={$otherRecord->id}")
        ->assertForbidden();
});

it('hides drafts, internal notes, and unreleased critical lab reports from Patient view and supports patient-contributed study validation', function (): void {
    Storage::fake('local');

    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id, 'requires_profile_completion' => false]);
    $patient->roles()->sync([$patientRole->id]);

    $record = MedicalRecord::factory()->create(['patient_user_id' => $patient->id]);
    $events = app(ClinicalEventServiceInterface::class);

    // 1. Draft note (must be hidden from patient)
    $events->storeClinicalNote($record, $doctor, [
        'note_type' => ClinicalNoteType::SoapEvolution->value,
        'title' => 'Borrador confidencial',
        'sign_now' => false,
    ]);

    // 2. Signed internal note (must be hidden from patient)
    $events->storeClinicalNote($record, $doctor, [
        'note_type' => ClinicalNoteType::SoapEvolution->value,
        'title' => 'Nota interna equipo médico',
        'visibility' => ClinicalVisibility::ClinicalInternal->value,
        'sign_now' => true,
    ]);

    // 3. Signed patient-visible note (MUST be visible)
    $events->storeClinicalNote($record, $doctor, [
        'note_type' => ClinicalNoteType::SoapEvolution->value,
        'title' => 'Consulta visible paciente',
        'visibility' => ClinicalVisibility::PatientVisible->value,
        'sign_now' => true,
    ]);

    // 4. Critical lab report NOT released (must be hidden from patient)
    $criticalLab = $events->storeDiagnosticReport($record, $doctor, [
        'order_type' => DiagnosticOrderType::Laboratory->value,
        'test_name' => 'Troponina crítica',
        'order_status' => DiagnosticOrderStatus::Final->value,
        'result_summary' => 'Elevada',
        'abnormal_flag' => 'critical',
        'sign_now' => true,
    ]);
    expect($criticalLab->released_to_patient_at)->toBeNull();

    // 5. Patient uploads external study
    $this->actingAs($patient)
        ->post("/dashboard/paciente/clinical-timeline/{$record->id}/patient-studies", [
            'test_name' => 'Hematología externa',
            'order_type' => 'laboratory',
            'file' => UploadedFile::fake()->create('hematologia.pdf', 120, 'application/pdf'),
        ])
        ->assertRedirect();

    $patientStudy = DiagnosticReport::query()
        ->where('medical_record_id', $record->id)
        ->where('source', 'patient_contributed')
        ->firstOrFail();

    expect($patientStudy->validation_status->value)->toBe('pending_validation');

    // Patient timeline view check
    $this->actingAs($patient)
        ->get('/dashboard/paciente/clinical-timeline')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clinical_timeline/Index')
            ->where('roleView', 'patient')
            ->where('events', function ($evs): bool {
                $titles = collect($evs)->pluck('title')->all();

                return in_array('Consulta visible paciente', $titles, true)
                    && in_array('Hematología externa', $titles, true)
                    && ! in_array('Borrador confidencial', $titles, true)
                    && ! in_array('Nota interna equipo médico', $titles, true)
                    && ! in_array('Troponina crítica', $titles, true);
            })
        );

    // Doctor validates patient study and releases critical lab
    $this->actingAs($doctor)
        ->post("/dashboard/doctor/clinical-timeline/{$record->id}/diagnostics/{$patientStudy->id}/validate", [
            'decision' => 'validated',
            'validation_notes' => 'Valores concordantes con evolución clínica.',
        ])
        ->assertRedirect();

    $this->actingAs($doctor)
        ->post("/dashboard/doctor/clinical-timeline/{$record->id}/diagnostics/{$criticalLab->id}/release")
        ->assertRedirect();

    expect($patientStudy->fresh()->validation_status->value)->toBe('validated')
        ->and($criticalLab->fresh()->released_to_patient_at)->not->toBeNull();

    // Verify audit log recorded patient view
    expect(ClinicalAuditLog::query()
        ->where('medical_record_id', $record->id)
        ->where('user_id', $patient->id)
        ->where('action', 'viewed_timeline')
        ->exists())->toBeTrue();
});
