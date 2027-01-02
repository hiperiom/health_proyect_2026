<?php

declare(strict_types=1);

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\ClinicalNoteType;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\ClinicalNote;
use App\Models\DiagnosticReport;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalRecord;
use App\Models\PatientAllergy;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\StaffShift;
use App\Models\User;
use App\Models\VitalSign;
use App\Services\NursingCare\NursingCareService;
use Inertia\Testing\AssertableInertia as Assert;

it('executes the complete end-to-end clinical workflow: booking -> triage -> nursing round -> consultation -> patient timeline', function (): void {
    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $nurseRole = Role::query()->where('slug', 'enfermeria')->firstOrFail();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    $patient = User::factory()->create(['active_role_id' => $patientRole->id, 'requires_profile_completion' => false]);
    $patient->roles()->sync([$patientRole->id]);

    $nurse = User::factory()->create(['active_role_id' => $nurseRole->id]);
    $nurse->roles()->sync([$nurseRole->id]);

    $doctorUser = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $center = HealthCenter::query()->firstOrCreate(
        ['name' => 'Sede Central E2E'],
        ['is_active' => true, 'center_type' => 'clinic']
    );
    $branch = Ambulatory::query()->firstOrCreate(
        ['name' => 'Sucursal E2E'],
        ['health_center_id' => $center->id, 'is_active' => true]
    );
    $doctor = Doctor::query()->create([
        'user_id' => $doctorUser->id,
        'license_number' => 'MPPS-77701',
        'is_active' => true,
    ]);
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$branch->id]);
    $doctorUser->forceFill([
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ])->save();

    // 1. Booking automatically provisions unique MRN + Encounter
    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'consultation_reason' => 'Cefalea persistente y control tensional',
    ]);

    $booking->refresh();
    $record = MedicalRecord::query()->findOrFail($booking->medical_record_id);

    // 2. Nursing performs Preconsultation Triage and advances appointment to ready_for_consultation
    $this->actingAs($nurse)
        ->get("/dashboard/enfermeria/preconsultation-triage?booking={$booking->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('preconsultation_triage/Index')
            ->where('record.mrn', $record->mrn)
        );

    $this->actingAs($nurse)
        ->post('/dashboard/enfermeria/preconsultation-triage', [
            'medical_record_id' => $record->id,
            'appointment_booking_id' => $booking->id,
            'clinical_episode_id' => $booking->clinical_episode_id,
            'weight_kg' => 75,
            'height_cm' => 175,
            'systolic_bp' => 138,
            'diastolic_bp' => 86,
            'heart_rate' => 82,
            'spo2' => 98,
            'new_allergies' => ['Ibuprofeno'],
            'advance_to_ready' => true,
        ])
        ->assertRedirect();

    expect($booking->fresh()->status)->toBe(AppointmentBookingStatus::ReadyForConsultation->value)
        ->and(PatientAllergy::query()->where('medical_record_id', $record->id)->where('substance', 'Ibuprofeno')->exists())->toBeTrue()
        ->and(VitalSign::query()->where('medical_record_id', $record->id)->exists())->toBeTrue()
        ->and(ClinicalNote::query()->where('medical_record_id', $record->id)->where('note_type', ClinicalNoteType::PreconsultationCheck->value)->exists())->toBeTrue();

    // 3. Nursing Care Round linked to MedicalRecord syncs vitals, MAR, and nursing note into EHR
    $shift = StaffShift::query()->create([
        'code' => 'GRD-E2E-001',
        'shift_date' => now()->toDateString(),
        'shift_type' => 'morning',
        'start_time' => '07:00',
        'end_time' => '15:00',
        'service_area' => 'Hospitalización',
        'staff_category' => 'nurse',
        'staff_name' => $nurse->name,
        'status' => 'active',
    ]);

    $nursingService = app(NursingCareService::class);
    $careRecord = $nursingService->createCareRecord([
        'staff_shift_id' => $shift->id,
        'medical_record_id' => $record->id,
        'clinical_episode_id' => $booking->clinical_episode_id,
        'round_time' => '09:00',
        'patient_name' => $patient->name,
        'bed_code' => 'Cama 101',
        'acuity_level' => 'observation',
        'care_tasks' => ['Control de PA'],
    ]);

    $nursingService->updateVitals($careRecord, $nurse, [
        'bp' => '132/84',
        'hr' => 78,
        'temp' => 36.7,
        'spo2' => 99,
    ]);
    $nursingService->administerMedication($careRecord, $nurse, [
        'drug' => 'Acetaminofén',
        'dose' => '500 mg',
        'route' => 'Oral',
    ]);
    $nursingService->addEvolutionNote($careRecord, $nurse, 'Paciente tranquila, refiere mejoría de cefalea.');

    expect(VitalSign::query()->where('medical_record_id', $record->id)->count())->toBe(2)
        ->and(ClinicalNote::query()->where('medical_record_id', $record->id)->where('note_type', ClinicalNoteType::MedicationAdministration->value)->exists())->toBeTrue()
        ->and(ClinicalNote::query()->where('medical_record_id', $record->id)->where('note_type', ClinicalNoteType::NursingNote->value)->exists())->toBeTrue();

    // 4. Doctor opens Medical Consultation with real EHR data & completes consultation
    $this->actingAs($doctorUser)
        ->get("/dashboard/doctor/medical-consultation?booking={$booking->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_consultation/Index')
            ->where('medicalRecord.mrn', $record->mrn)
            ->where('latestVitals.taSis', '132')
            ->has('medicalRecord.allergies', 1)
        );

    $this->actingAs($doctorUser)
        ->post('/dashboard/doctor/medical-consultation', [
            'medical_record_id' => $record->id,
            'appointment_booking_id' => $booking->id,
            'clinical_episode_id' => $booking->clinical_episode_id,
            'motivo' => 'Control tensional',
            'enfermedad' => 'Cefalea occipital leve',
            'examen' => 'PA 130/82 mmHg, examen neurológico normal.',
            'plan' => 'Iniciar Losartán 50 mg VO diario.',
            'diagnoses' => [['name' => 'Hipertensión esencial', 'code' => 'BA00', 'desc' => 'Control ambulatorio']],
            'prescriptions' => [['title' => 'Losartán 50 mg', 'notes' => '1 tableta cada 24h']],
            'diagnostic_orders' => [['title' => 'Perfil lipídico y creatinina', 'notes' => 'Ayuno 12h']],
            'sign_now' => true,
            'finalize_booking' => true,
        ])
        ->assertRedirect();

    expect($booking->fresh()->status)->toBe(AppointmentBookingStatus::Completed->value)
        ->and(ClinicalNote::query()->where('medical_record_id', $record->id)->where('note_type', ClinicalNoteType::SoapEvolution->value)->exists())->toBeTrue()
        ->and(Prescription::query()->where('medical_record_id', $record->id)->count())->toBe(1)
        ->and(DiagnosticReport::query()->where('medical_record_id', $record->id)->where('test_name', 'Perfil lipídico y creatinina')->exists())->toBeTrue();

    // 5. Patient views unified longitudinal timeline (sees SOAP + signed Rx + nursing note, hides internal preconsultation_check)
    $this->actingAs($patient)
        ->get('/dashboard/paciente/clinical-timeline')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clinical_timeline/Index')
            ->where('roleView', 'patient')
            ->where('selectedRecord.mrn', $record->mrn)
            ->where('events', function ($evs): bool {
                $titles = collect($evs)->pluck('title')->all();

                return in_array('Control tensional', $titles, true)
                    && in_array('Nota de Enfermería · Cama 101', $titles, true)
                    && ! in_array('Verificación Preconsulta / Triaje', $titles, true);
            })
        );
});
