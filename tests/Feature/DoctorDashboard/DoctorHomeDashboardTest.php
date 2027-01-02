<?php

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalRecordStatus;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\ClinicalNote;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalRecord;
use App\Models\MedicalSpecialty;
use App\Models\PatientAllergy;
use App\Models\PatientDocument;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Role;
use App\Models\User;
use App\Models\VitalSign;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{
 *     center: HealthCenter,
 *     branch: Ambulatory,
 *     specialty: MedicalSpecialty,
 *     doctorRole: Role,
 *     doctorUser: User,
 *     doctor: Doctor,
 *     otherDoctorUser: User,
 *     otherDoctor: Doctor,
 *     patient: User,
 *     today: string
 * }
 */
function setupDoctorHomeFixture(): array
{
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Neurología', 'is_active' => true]);

    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);

    $doctorUser = User::factory()->create([
        'name' => 'Dr. Alejandro Herrera',
        'active_role_id' => $doctorRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create([
        'user_id' => $doctorUser->id,
        'is_active' => true,
        'license_number' => '493760',
    ]);
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$branch->id]);
    $doctor->specialties()->sync([$specialty->id]);

    $otherDoctorUser = User::factory()->create([
        'name' => 'Dr. Marco Peña',
        'active_role_id' => $doctorRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $otherDoctorUser->roles()->sync([$doctorRole->id]);
    $otherDoctor = Doctor::factory()->create([
        'user_id' => $otherDoctorUser->id,
        'is_active' => true,
    ]);
    $otherDoctor->healthCenters()->sync([$center->id]);
    $otherDoctor->ambulatories()->sync([$branch->id]);
    $otherDoctor->specialties()->sync([$specialty->id]);

    $patient = User::factory()->create(['name' => 'Roberto Torres', 'active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
    $today = CarbonImmutable::now($clinicTimezone)->toDateString();

    return compact(
        'center',
        'branch',
        'specialty',
        'doctorRole',
        'doctorUser',
        'doctor',
        'otherDoctorUser',
        'otherDoctor',
        'patient',
        'today',
    );
}

it('returns enriched real clinical data, CIE-11 notes, calendar month, and upcoming activities on /dashboard/doctor', function (): void {
    $fx = setupDoctorHomeFixture();
    $threeDaysAgo = CarbonImmutable::parse($fx['today'])->subDays(3)->toDateString();
    $tenDaysAgo = CarbonImmutable::parse($fx['today'])->subDays(10)->toDateString();

    $record = MedicalRecord::query()->create([
        'mrn' => '00482',
        'fhir_uuid' => (string) Str::uuid(),
        'patient_user_id' => $fx['patient']->id,
        'chronic_medications' => ['Losartán Potásico 50 mg'],
        'status' => 'active',
        'opened_by_user_id' => $fx['doctorUser']->id,
        'opened_at' => now()->subMonths(2),
    ]);

    PatientAllergy::query()->create([
        'medical_record_id' => $record->id,
        'substance' => 'Penicilina',
        'category' => 'medication',
        'criticality' => 'high',
        'clinical_status' => 'active',
        'recorded_by_user_id' => $fx['doctorUser']->id,
        'recorded_at' => now()->subMonth(),
    ]);

    $activeBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'medical_record_id' => $record->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '08:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'consultation_reason' => 'Cefalea tensional recurrente',
        'status' => AppointmentBookingStatus::InConsultation->value,
        'arrival_order' => 1,
    ]);

    VitalSign::query()->create([
        'record_code' => 'VS-'.Str::upper(Str::random(6)),
        'medical_record_id' => $record->id,
        'appointment_booking_id' => $activeBooking->id,
        'systolic_bp' => 120,
        'diastolic_bp' => 80,
        'heart_rate' => 74,
        'temperature_c' => 36.8,
        'status' => ClinicalRecordStatus::Signed,
        'author_user_id' => $fx['doctorUser']->id,
        'measured_at' => now()->subMinutes(15),
    ]);

    $pendingBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '10:00',
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    $doc = PatientDocument::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'original_name' => 'RM_Cerebral.pdf',
    ]);
    $pendingBooking->attachedDocuments()->sync([$doc->id]);

    $completedRecent = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'medical_record_id' => $record->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $threeDaysAgo,
        'appointment_time' => '09:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    ClinicalNote::query()->create([
        'note_code' => 'CN-'.Str::upper(Str::random(6)),
        'medical_record_id' => $record->id,
        'appointment_booking_id' => $completedRecent->id,
        'note_type' => ClinicalNoteType::SoapEvolution,
        'title' => 'Control de migraña',
        'doctor_id' => $fx['doctor']->id,
        'coding_system' => 'ICD-11',
        'diagnosis_code' => '8A80.0',
        'diagnosis_name' => 'Migraña sin aura',
        'status' => ClinicalRecordStatus::Signed,
        'author_user_id' => $fx['doctorUser']->id,
        'occurred_at' => CarbonImmutable::parse($threeDaysAgo),
        'signed_at' => CarbonImmutable::parse($threeDaysAgo),
    ]);

    $rx = Prescription::query()->create([
        'prescription_code' => 'RX-891',
        'medical_record_id' => $record->id,
        'appointment_booking_id' => $completedRecent->id,
        'doctor_id' => $fx['doctor']->id,
        'status' => ClinicalRecordStatus::Signed,
        'author_user_id' => $fx['doctorUser']->id,
        'issued_at' => CarbonImmutable::parse($threeDaysAgo),
    ]);

    PrescriptionItem::query()->create([
        'prescription_id' => $rx->id,
        'medication_name' => 'Magnesio',
        'dosage' => '400 mg',
        'frequency' => 'Cada noche',
        'is_chronic' => true,
    ]);

    $completedOlder = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $tenDaysAgo,
        'appointment_time' => '11:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    $this->actingAs($fx['doctorUser'])
        ->get('/dashboard/doctor?history_range=7d')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor/Dashboard')
            ->where('facilityContext.licenseNumber', '493760')
            ->where('facilityContext.specialties.0', 'Neurología')
            ->where('historyRange', '7d')
            ->where('consultationBookings.0.mrn', '00482')
            ->where('consultationBookings.0.clinicalSnapshot.vitals.bp', '120/80 mmHg')
            ->where('consultationBookings.0.clinicalSnapshot.allergies.0.substance', 'Penicilina')
            ->where('consultationBookings.0.clinicalSnapshot.currentMedications.0', 'Losartán Potásico 50 mg')
            ->where('consultationBookings.0.clinicalSnapshot.lastControl.diagnosisLabel', '8A80.0 Migraña sin aura')
            ->where('managementBookings.0.attachedDocuments.0.originalName', 'RM_Cerebral.pdf')
            ->where('managementBookings.0.canReschedule', true)
            ->where('managementBookings.0.canCancel', true)
            ->has('historyBookings', 1)
            ->where('historyBookings.0.id', $completedRecent->id)
            ->where('historyBookings.0.clinicalNote.codingSystem', 'CIE-11')
            ->where('historyBookings.0.clinicalNote.diagnosisCode', '8A80.0')
            ->where('historyBookings.0.prescriptions.0.code', 'RX-891')
            ->has('calendarMonth.daysWithActivity')
            ->has('upcomingActivities')
        );

    // 30d includes the 10-day-old encounter
    $this->actingAs($fx['doctorUser'])
        ->get('/dashboard/doctor?history_range=30d')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('historyRange', '30d')
            ->has('historyBookings', 2)
            ->where('historyBookings.1.id', $completedOlder->id)
        );
});

it('allows doctor to pass booking to ready_for_consultation, cancel with reason, and reschedule within own agenda', function (): void {
    $fx = setupDoctorHomeFixture();
    $futureDate = CarbonImmutable::parse($fx['today'])->addDays(2)->toDateString();

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '09:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Preconsultation->value,
    ]);

    // Ready for consultation transition
    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$booking->id}/status", [
            'status' => AppointmentBookingStatus::ReadyForConsultation->value,
        ])
        ->assertRedirect();

    expect($booking->refresh()->status)->toBe(AppointmentBookingStatus::ReadyForConsultation->value);

    // Reschedule options & availability
    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Neurología',
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'doctor_id' => $fx['doctor']->id,
        'period_type' => SchedulePeriod::Monthly,
        'start_date' => $fx['today'],
        'end_date' => CarbonImmutable::parse($fx['today'])->addDays(15)->toDateString(),
        'shift_preset' => ScheduleShiftPreset::Morning,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
        'created_by_user_id' => $fx['doctorUser']->id,
    ]);

    $slot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'doctor_id' => $fx['doctor']->id,
        'slot_date' => $futureDate,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $this->actingAs($fx['doctorUser'])
        ->getJson("/dashboard/doctor/doctor-dashboard/bookings/{$booking->id}/reschedule-options")
        ->assertOk()
        ->assertJsonPath('canReschedule', true)
        ->assertJsonPath('branches.0.id', $fx['branch']->id);

    $this->actingAs($fx['doctorUser'])
        ->getJson("/dashboard/doctor/doctor-dashboard/bookings/{$booking->id}/reschedule-availability?ambulatory_id={$fx['branch']->id}&doctor_id={$fx['doctor']->id}")
        ->assertOk()
        ->assertJsonPath("days.{$futureDate}.0.slot_id", $slot->id);

    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$booking->id}/reschedule", [
            'ambulatory_id' => $fx['branch']->id,
            'doctor_id' => $fx['doctor']->id,
            'appointment_date' => $futureDate,
            'appointment_slot_id' => $slot->id,
        ])
        ->assertRedirect();

    expect($booking->refresh()->appointment_date?->toDateString())->toBe($futureDate)
        ->and($booking->appointment_slot_id)->toBe($slot->id);

    // Cancel validation rejects short reason
    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$booking->id}/cancel", [
            'reason' => 'No',
        ])
        ->assertSessionHasErrors('reason');

    // Cancel with valid reason succeeds
    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$booking->id}/cancel", [
            'reason' => 'Reprogramación acordada con el paciente',
        ])
        ->assertRedirect();

    expect($booking->refresh()->status)->toBe(AppointmentBookingStatus::Cancelled->value)
        ->and($booking->cancellation_reason)->toBe('Reprogramación acordada con el paciente');
});

it('blocks doctor from cancelling or rescheduling another doctor booking (anti-IDOR)', function (): void {
    $fx = setupDoctorHomeFixture();

    $otherBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['otherDoctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '11:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $this->actingAs($fx['doctorUser'])
        ->getJson("/dashboard/doctor/doctor-dashboard/bookings/{$otherBooking->id}/reschedule-options")
        ->assertForbidden();

    $this->actingAs($fx['doctorUser'])
        ->getJson("/dashboard/doctor/doctor-dashboard/bookings/{$otherBooking->id}/reschedule-availability?ambulatory_id={$fx['branch']->id}&doctor_id={$fx['otherDoctor']->id}")
        ->assertForbidden();

    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$otherBooking->id}/cancel", [
            'reason' => 'Intento no autorizado',
        ])
        ->assertForbidden();

    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$otherBooking->id}/reschedule", [
            'ambulatory_id' => $fx['branch']->id,
            'doctor_id' => $fx['otherDoctor']->id,
            'appointment_date' => CarbonImmutable::parse($fx['today'])->addDay()->toDateString(),
        ])
        ->assertForbidden();
});
