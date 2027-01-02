<?php

declare(strict_types=1);

use App\Actions\MedicalRecord\EnsurePatientMedicalRecordAction;
use App\Enums\AppointmentModality;
use App\Enums\ClinicalEpisodeType;
use App\Models\AppointmentBooking;
use App\Models\ClinicalAuditLog;
use App\Models\ClinicalEpisode;
use App\Models\MedicalRecord;
use App\Models\Role;
use App\Models\User;
use App\Support\MrnGenerator;
use Illuminate\Support\Facades\DB;

it('provisions unique Luhn MRN and Encounter automatically when creating in_person, video, and laboratory bookings', function (AppointmentModality $modality, ClinicalEpisodeType $expectedEpisodeType): void {
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    expect(MedicalRecord::query()->where('patient_user_id', $patient->id)->exists())->toBeFalse();

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_modality' => $modality,
        'consultation_reason' => 'Evaluación de prueba '.$modality->value,
    ]);

    $booking->refresh();

    expect($booking->medical_record_id)->not->toBeNull()
        ->and($booking->clinical_episode_id)->not->toBeNull();

    $record = MedicalRecord::query()->findOrFail($booking->medical_record_id);
    $episode = ClinicalEpisode::query()->findOrFail($booking->clinical_episode_id);

    expect(MrnGenerator::verify($record->mrn))->toBeTrue()
        ->and($record->fhir_uuid)->not->toBeEmpty()
        ->and($episode->medical_record_id)->toBe($record->id)
        ->and($episode->appointment_booking_id)->toBe($booking->id)
        ->and($episode->episode_type)->toBe($expectedEpisodeType)
        ->and($episode->modality)->toBe($modality->value);

    expect(ClinicalAuditLog::query()
        ->where('medical_record_id', $record->id)
        ->where('action', 'encounter_provisioned')
        ->exists())->toBeTrue();
})->with([
    'in_person' => [AppointmentModality::InPerson, ClinicalEpisodeType::OutpatientConsultation],
    'video' => [AppointmentModality::Video, ClinicalEpisodeType::Telemedicine],
    'laboratory' => [AppointmentModality::Laboratory, ClinicalEpisodeType::Laboratory],
]);

it('reuses the exact same MRN for subsequent bookings of the same patient without duplicates', function (): void {
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $booking1 = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_modality' => AppointmentModality::InPerson,
    ]);
    $booking2 = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_modality' => AppointmentModality::Video,
    ]);
    $booking3 = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_modality' => AppointmentModality::Laboratory,
    ]);

    expect(MedicalRecord::query()->where('patient_user_id', $patient->id)->count())->toBe(1)
        ->and($booking1->fresh()->medical_record_id)->toBe($booking2->fresh()->medical_record_id)
        ->and($booking2->fresh()->medical_record_id)->toBe($booking3->fresh()->medical_record_id)
        ->and(ClinicalEpisode::query()->where('medical_record_id', $booking1->fresh()->medical_record_id)->count())->toBe(3);
});

it('restores soft-deleted medical record instead of duplicating or violating unique constraint', function (): void {
    $patient = User::factory()->create();
    $action = app(EnsurePatientMedicalRecordAction::class);

    $first = $action->execute($patient->id);
    $mrn = $first->mrn;

    // Simulate legacy soft-delete bypass via DB query
    DB::table('medical_records')
        ->where('id', $first->id)
        ->update(['deleted_at' => now()]);

    $restored = $action->execute($patient->id);

    expect($restored->id)->toBe($first->id)
        ->and($restored->mrn)->toBe($mrn)
        ->and($restored->trashed())->toBeFalse();
});

it('generates sequential unique Luhn MRNs using atomic sequence table', function (): void {
    $mrn1 = MrnGenerator::generate(2027);
    $mrn2 = MrnGenerator::generate(2027);

    expect($mrn1)->not->toBe($mrn2)
        ->and(MrnGenerator::verify($mrn1))->toBeTrue()
        ->and(MrnGenerator::verify($mrn2))->toBeTrue();
});
