<?php

use App\Contracts\TelemedicineServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{patient: User, otherPatient: User, doctorUser: User, doctor: Doctor}
 */
function createVideoConsultationActors(): array
{
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();

    $patient = User::factory()->create([
        'name' => 'Elena Morales',
        'active_role_id' => $patientRole->id,
    ]);
    $patient->roles()->sync([$patientRole->id]);

    $otherPatient = User::factory()->create([
        'name' => 'Carlos Ruiz',
        'active_role_id' => $patientRole->id,
    ]);
    $otherPatient->roles()->sync([$patientRole->id]);

    $doctorUser = User::factory()->create([
        'name' => 'Dr. Mateo Herrera',
        'active_role_id' => $doctorRole->id,
    ]);
    $doctorUser->roles()->sync([$doctorRole->id]);

    $doctor = Doctor::factory()->create([
        'user_id' => $doctorUser->id,
        'created_by_user_id' => $doctorUser->id,
    ]);

    return compact('patient', 'otherPatient', 'doctorUser', 'doctor');
}

it('automatically creates, updates, and cancels the linked telemedicine session for video bookings', function (): void {
    $actors = createVideoConsultationActors();

    $initialDate = now()->addDays(5)->toDateString();

    $booking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-9001',
        'patient_user_id' => $actors['patient']->id,
        'doctor_id' => $actors['doctor']->id,
        'appointment_modality' => AppointmentModality::Video->value,
        'specialty_name' => 'Traumatología y Ortopedia',
        'consultation_reason' => 'Dolor lumbar persistente',
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
        'appointment_date' => $initialDate,
        'appointment_time' => '15:00',
    ]);

    $session = TelemedicineSession::query()
        ->where('appointment_booking_id', $booking->id)
        ->first();

    expect($session)->not->toBeNull()
        ->and($session->doctor_user_id)->toBe($actors['doctorUser']->id)
        ->and($session->patient_user_id)->toBe($actors['patient']->id)
        ->and($session->status)->toBe('scheduled')
        ->and($session->invite_token)->not->toBeEmpty()
        ->and($session->invite_token_expires_at)->not->toBeNull();

    // Doctor sees the synced session in TelemedicineService
    $accessibleIds = app(TelemedicineServiceInterface::class)
        ->listAccessibleSessions($actors['doctorUser'])
        ->pluck('id')
        ->all();

    expect($accessibleIds)->toContain($session->id);

    // Rescheduling updates scheduled_at and invite_token_expires_at
    $newDate = now()->addDays(10)->toDateString();
    $oldExpiry = $session->invite_token_expires_at?->toIso8601String();

    $booking->update([
        'appointment_date' => $newDate,
        'appointment_time' => '17:30',
    ]);

    $session->refresh();
    $expectedUtc = Carbon::parse("{$newDate} 17:30", (string) config('app.clinic_timezone', 'America/Caracas'))
        ->setTimezone((string) config('app.timezone', 'UTC'));

    expect($session->scheduled_at?->toIso8601String())->toBe($expectedUtc->toIso8601String())
        ->and($session->invite_token_expires_at?->toIso8601String())->not->toBe($oldExpiry);

    // Cancelling the booking marks the telemedicine session as cancelled
    $booking->update([
        'status' => AppointmentBookingStatus::Cancelled->value,
        'cancelled_at' => now(),
    ]);

    expect($session->fresh()->status)->toBe('cancelled');
});

it('blocks entry to the video room while booking is pending confirmation and omits physical address copy', function (): void {
    $actors = createVideoConsultationActors();

    $booking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-9002',
        'patient_user_id' => $actors['patient']->id,
        'doctor_id' => $actors['doctor']->id,
        'appointment_modality' => AppointmentModality::Video->value,
        'specialty_name' => 'Medicina General',
        'outpatient_center' => 'Ambulatorio Sede Central',
        'outpatient_location' => 'Av. Principal',
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
        'appointment_date' => now()->addDays(7)->toDateString(),
        'appointment_time' => '15:00',
    ]);

    $this->actingAs($actors['patient'])
        ->get('/dashboard/paciente/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
            ->has('appointments', 1)
            ->where('appointments.0.code', 'CIT-2027-9002')
            ->where('appointments.0.modality', 'video')
            ->where('appointments.0.canJoinVideoRoom', false)
            ->where('appointments.0.location', null)
            ->where('appointments.0.address', null)
            ->where('appointments.0.googleMapsUrl', null)
            ->where('appointments.0.videoJoinBlockedReason', fn (string $reason): bool => str_contains($reason, 'pendiente de confirmación'))
            ->where('appointments.0.instructions.0', fn (string $line): bool => ! str_contains($line, 'orden de llegada') && str_contains($line, 'CIT-2027-9002'))
        );

    $this->actingAs($actors['patient'])
        ->get("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room")
        ->assertRedirect('/dashboard/paciente/patient-dashboard');
});

it('allows confirmed video booking entry without time restriction and lazily creates missing sessions', function (): void {
    $actors = createVideoConsultationActors();

    $booking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-9003',
        'patient_user_id' => $actors['patient']->id,
        'doctor_id' => $actors['doctor']->id,
        'appointment_modality' => AppointmentModality::Video->value,
        'specialty_name' => 'Cardiología',
        'status' => AppointmentBookingStatus::Confirmed->value,
        'appointment_date' => now()->addDays(14)->toDateString(),
        'appointment_time' => '16:00',
    ]);

    // Simulate a legacy booking that predates the automatic telemedicine session link
    TelemedicineSession::query()
        ->where('appointment_booking_id', $booking->id)
        ->forceDelete();

    expect(TelemedicineSession::query()->where('appointment_booking_id', $booking->id)->exists())->toBeFalse();

    $this->actingAs($actors['patient'])
        ->get('/dashboard/paciente/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointments.0.code', 'CIT-2027-9003')
            ->where('appointments.0.canJoinVideoRoom', true)
            ->where('appointments.0.videoJoinBlockedReason', null)
            ->where('appointments.0.videoRoomUrl', fn (string $url): bool => str_contains($url, "/appointments/{$booking->id}/video-room"))
        );

    $redirectResponse = $this->actingAs($actors['patient'])
        ->get("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room");

    $session = TelemedicineSession::query()
        ->where('appointment_booking_id', $booking->id)
        ->firstOrFail();

    $expectedGuestUrl = route('telemedicine.guest.join', ['inviteToken' => $session->invite_token]);
    $redirectResponse->assertRedirect($expectedGuestUrl);

    // Authenticated patient enters GuestJoin with their name and returnUrl
    $this->actingAs($actors['patient'])
        ->get($expectedGuestUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/GuestJoin')
            ->where('session.code', $session->code)
            ->where('session.default_guest_name', 'Elena Morales')
            ->where('returnUrl', fn (?string $url): bool => is_string($url) && $url !== '')
        );
});

it('enforces anti-IDOR, modality 404, and prevents PII leaks for unauthenticated guests', function (): void {
    $actors = createVideoConsultationActors();

    $videoBooking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-9004',
        'patient_user_id' => $actors['patient']->id,
        'doctor_id' => $actors['doctor']->id,
        'appointment_modality' => AppointmentModality::Video->value,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'appointment_date' => now()->addDays(3)->toDateString(),
        'appointment_time' => '11:00',
    ]);

    $inPersonBooking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-9005',
        'patient_user_id' => $actors['patient']->id,
        'doctor_id' => $actors['doctor']->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'appointment_date' => now()->addDays(3)->toDateString(),
        'appointment_time' => '12:00',
    ]);

    // Unrelated patient cannot enter someone else's video room
    $this->actingAs($actors['otherPatient'])
        ->get("/dashboard/paciente/patient-dashboard/appointments/{$videoBooking->id}/video-room")
        ->assertForbidden();

    // In-person booking returns 404
    $this->actingAs($actors['patient'])
        ->get("/dashboard/paciente/patient-dashboard/appointments/{$inPersonBooking->id}/video-room")
        ->assertNotFound();

    // Unauthenticated guest sees generic default name and no returnUrl (no PII leak)
    $session = TelemedicineSession::query()
        ->where('appointment_booking_id', $videoBooking->id)
        ->firstOrFail();

    auth()->logout();

    $this->get(route('telemedicine.guest.join', ['inviteToken' => $session->invite_token]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/GuestJoin')
            ->where('session.default_guest_name', 'Paciente Invitado')
            ->where('returnUrl', null)
        );
});
