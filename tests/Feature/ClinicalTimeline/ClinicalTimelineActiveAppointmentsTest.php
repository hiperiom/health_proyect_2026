<?php

declare(strict_types=1);

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use App\Models\ClinicalEpisode;
use App\Models\MedicalRecord;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shows active appointments in patient clinical timeline and excludes terminal statuses', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create([
        'active_role_id' => $patientRole->id,
        'requires_profile_completion' => false,
    ]);
    $patient->roles()->sync([$patientRole->id]);

    $confirmedVideo = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'code' => 'CIT-TEST-ACT-01',
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'specialty_name' => 'Traumatología',
        'appointment_date' => now()->addDays(4)->toDateString(),
        'appointment_time' => '15:00',
    ]);

    $inConsultation = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'code' => 'CIT-TEST-ACT-02',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::InConsultation->value,
        'specialty_name' => 'Neurología',
        'appointment_date' => now()->addDays(1)->toDateString(),
        'appointment_time' => '10:30',
    ]);

    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'code' => 'CIT-TEST-TERM-01',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Expired->value,
        'appointment_date' => now()->subDays(5)->toDateString(),
    ]);

    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'code' => 'CIT-TEST-TERM-02',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Cancelled->value,
        'appointment_date' => now()->subDays(2)->toDateString(),
    ]);

    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'code' => 'CIT-TEST-TERM-03',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Completed->value,
        'appointment_date' => now()->subDay()->toDateString(),
    ]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/clinical-timeline')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clinical_timeline/Index')
            ->where('roleView', 'patient')
            ->where('stats.activeAppointments', 2)
            ->has('activeAppointments', 2)
            ->where('activeAppointments', function ($items) use ($confirmedVideo, $inConsultation): bool {
                $codes = collect($items)->pluck('code')->all();
                $videoItem = collect($items)->firstWhere('code', $confirmedVideo->code);
                $inPersonItem = collect($items)->firstWhere('code', $inConsultation->code);

                return in_array($confirmedVideo->code, $codes, true)
                    && in_array($inConsultation->code, $codes, true)
                    && $videoItem !== null
                    && $videoItem['can_join_video_room'] === true
                    && is_string($videoItem['video_room_url'])
                    && is_string($videoItem['dashboard_url'])
                    && $inPersonItem !== null
                    && $inPersonItem['can_join_video_room'] === false
                    && $inPersonItem['video_room_url'] === null;
            })
            ->where('events', function ($events) use ($confirmedVideo, $inConsultation): bool {
                $appointmentEvents = collect($events)->where('category', 'appointment');
                $codes = $appointmentEvents->pluck('code')->all();

                return $appointmentEvents->count() === 2
                    && in_array($confirmedVideo->code, $codes, true)
                    && in_array($inConsultation->code, $codes, true)
                    && $appointmentEvents->every(fn (array $ev): bool => $ev['entity_type'] === 'appointment_booking');
            })
        );
});

it('shows active appointments to doctor and nursing without patient-only action urls', function (): void {
    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $nurseRole = Role::query()->where('slug', 'enfermeria')->firstOrFail();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $nurse = User::factory()->create(['active_role_id' => $nurseRole->id]);
    $nurse->roles()->sync([$nurseRole->id]);

    $patient = User::factory()->create([
        'active_role_id' => $patientRole->id,
        'requires_profile_completion' => false,
    ]);
    $patient->roles()->sync([$patientRole->id]);

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'code' => 'CIT-TEST-STAFF-01',
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'specialty_name' => 'Cardiología',
        'appointment_date' => now()->addDays(2)->toDateString(),
        'appointment_time' => '11:00',
    ]);

    $recordId = $booking->fresh()->medical_record_id;
    expect($recordId)->not->toBeNull();

    foreach ([[$doctor, 'doctor'], [$nurse, 'enfermeria']] as [$staff, $roleSlug]) {
        $this->actingAs($staff)
            ->get("/dashboard/{$roleSlug}/clinical-timeline?record={$recordId}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clinical_timeline/Index')
                ->where('selectedRecord.id', $recordId)
                ->where('stats.activeAppointments', 1)
                ->has('activeAppointments', 1)
                ->where('activeAppointments.0.code', $booking->code)
                ->where('activeAppointments.0.can_join_video_room', false)
                ->where('activeAppointments.0.video_room_url', null)
                ->where('activeAppointments.0.dashboard_url', null)
            );
    }
});

it('prevents patients from seeing active appointments of other patients', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    $patientA = User::factory()->create([
        'active_role_id' => $patientRole->id,
        'requires_profile_completion' => false,
    ]);
    $patientA->roles()->sync([$patientRole->id]);

    $patientB = User::factory()->create([
        'active_role_id' => $patientRole->id,
        'requires_profile_completion' => false,
    ]);
    $patientB->roles()->sync([$patientRole->id]);

    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientA->id,
        'code' => 'CIT-IDOR-A-01',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $bookingB = AppointmentBooking::factory()->create([
        'patient_user_id' => $patientB->id,
        'code' => 'CIT-IDOR-B-01',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $this->actingAs($patientA)
        ->get('/dashboard/paciente/clinical-timeline')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.activeAppointments', 1)
            ->where('activeAppointments.0.code', 'CIT-IDOR-A-01')
        );

    $this->actingAs($patientA)
        ->get("/dashboard/paciente/clinical-timeline?record={$bookingB->fresh()->medical_record_id}")
        ->assertForbidden();
});

it('backfills medical records and clinical episodes idempotently for legacy bookings', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create([
        'active_role_id' => $patientRole->id,
        'requires_profile_completion' => false,
    ]);
    $patient->roles()->sync([$patientRole->id]);

    // Insert a legacy booking without firing AppointmentBookingObserver
    /** @var AppointmentBooking $legacyBooking */
    $legacyBooking = AppointmentBooking::withoutEvents(
        static fn (): AppointmentBooking => AppointmentBooking::factory()->create([
            'code' => 'CIT-LEG-BACKFILL-01',
            'patient_user_id' => $patient->id,
            'medical_record_id' => null,
            'clinical_episode_id' => null,
            'appointment_modality' => AppointmentModality::Video,
            'specialty_name' => 'Medicina Interna',
            'doctor_name' => 'Dra. Legacy',
            'appointment_date' => now()->addDays(3)->toDateString(),
            'appointment_time' => '14:00',
            'status' => AppointmentBookingStatus::Confirmed->value,
        ])
    );
    $bookingId = $legacyBooking->id;

    expect(MedicalRecord::query()->where('patient_user_id', $patient->id)->exists())->toBeFalse()
        ->and(ClinicalEpisode::query()->where('appointment_booking_id', $bookingId)->exists())->toBeFalse();

    $migration = require database_path('migrations/2027_01_02_000500_backfill_appointment_booking_medical_records_and_episodes.php');
    $migration->up();

    $record = MedicalRecord::query()->where('patient_user_id', $patient->id)->first();
    $episode = ClinicalEpisode::query()->where('appointment_booking_id', $bookingId)->first();
    $booking = AppointmentBooking::query()->findOrFail($bookingId);

    expect($record)->not->toBeNull()
        ->and($episode)->not->toBeNull()
        ->and($booking->medical_record_id)->toBe($record->id)
        ->and($booking->clinical_episode_id)->toBe($episode->id);

    // Running migration a second time must be idempotent
    $migration->up();

    expect(MedicalRecord::query()->where('patient_user_id', $patient->id)->count())->toBe(1)
        ->and(ClinicalEpisode::query()->where('appointment_booking_id', $bookingId)->count())->toBe(1);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/clinical-timeline')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedRecord.id', $record->id)
            ->where('stats.activeAppointments', 1)
            ->where('activeAppointments.0.code', 'CIT-LEG-BACKFILL-01')
        );
});
