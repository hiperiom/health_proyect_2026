<?php

use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\MedicalRecordServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\AppointmentNotificationEvent;
use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Enums\FamilyRelationshipType;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\ClinicalEpisode;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalRecord;
use App\Models\MedicalSpecialty;
use App\Models\PatientRelative;
use App\Models\PushSubscription;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AppointmentNotification;
use App\Notifications\Channels\WebPushChannel;
use App\Services\Notifications\WebPushDispatcher;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\SubscriptionInterface;
use Minishlink\WebPush\WebPush;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

function createRoleUser(string $slug, string $name, array $attributes = []): User
{
    $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    $user = User::factory()->create(array_merge(['active_role_id' => $role->id], $attributes));
    $user->roles()->sync([$role->id]);

    return $user;
}

function makeRescheduleFixture(User $patient, CarbonImmutable $currentDate, CarbonImmutable $targetDate): array
{
    $center = HealthCenter::query()->create([
        'name' => 'Clínica Central Test',
        'code' => 'CCT-'.Str::upper(Str::random(4)),
        'center_type' => 'hospital',
        'is_active' => true,
    ]);
    $branch = Ambulatory::query()->create([
        'health_center_id' => $center->id,
        'name' => 'Sede Principal',
        'is_active' => true,
    ]);
    $specialty = MedicalSpecialty::query()->create([
        'name' => 'Cardiología '.Str::random(4),
        'is_active' => true,
    ]);
    $doctorUser = createRoleUser('doctor', 'Médico');
    $doctor = Doctor::query()->create([
        'user_id' => $doctorUser->id,
        'license_number' => 'LIC-'.random_int(10000, 99999),
        'is_active' => true,
    ]);
    $doctor->specialties()->attach($specialty->id);
    $doctor->healthCenters()->attach($center->id);
    $doctor->ambulatories()->attach($branch->id);

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Mañana Cardiología',
        'doctor_id' => $doctor->id,
        'medical_specialty_id' => $specialty->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'period' => SchedulePeriod::Monthly->value,
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_date' => $currentDate->subDays(1)->toDateString(),
        'end_date' => $targetDate->addDays(5)->toDateString(),
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [0, 1, 2, 3, 4, 5, 6],
        'is_active' => true,
        'created_by_user_id' => $patient->id,
    ]);

    $currentSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'doctor_id' => $doctor->id,
        'medical_specialty_id' => $specialty->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'slot_date' => $currentDate->toDateString(),
        'start_time' => '09:00',
        'end_time' => '09:30',
        'queue_number' => 1,
        'capacity' => 1,
        'slot_type' => SlotType::Attention->value,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'status' => SlotStatus::Booked->value,
    ]);

    $targetSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'doctor_id' => $doctor->id,
        'medical_specialty_id' => $specialty->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'slot_date' => $targetDate->toDateString(),
        'start_time' => '10:30',
        'end_time' => '11:00',
        'queue_number' => 2,
        'capacity' => 1,
        'slot_type' => SlotType::Attention->value,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'status' => SlotStatus::Available->value,
    ]);

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => $specialty->name,
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctorUser->name,
        'appointment_slot_id' => $currentSlot->id,
        'appointment_modality' => AppointmentModality::InPerson,
        'appointment_date' => $currentDate->toDateString(),
        'appointment_time' => '09:00',
        'queue_number' => 1,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'reminder_48h_sent_at' => now()->subDay(),
        'reminder_24h_sent_at' => now()->subHours(2),
    ]);

    return [$booking, $targetSlot, $doctorUser];
}

it('notifies patient via database, mail, and webpush when an appointment is manually approved', function (): void {
    Notification::fake();

    config()->set('services.webpush.vapid_public_key', 'test-vapid-public');
    config()->set('services.webpush.vapid_private_key', 'test-vapid-private');

    $patient = createRoleUser('paciente', 'Paciente');
    $staff = createRoleUser('asistencial', 'Asistencial');

    PushSubscription::query()->create([
        'user_id' => $patient->id,
        'endpoint_hash' => PushSubscription::hashEndpoint('https://push.example.test/sub-1'),
        'endpoint' => 'https://push.example.test/sub-1',
        'public_key' => 'p256dh-key',
        'auth_token' => 'auth-key',
        'content_encoding' => 'aes128gcm',
    ]);

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    app(AppointmentLifecycleServiceInterface::class)->transitionStatus(
        booking: $booking,
        targetStatus: AppointmentBookingStatus::Confirmed,
        actor: $staff,
        notes: 'Aprobada por recepción',
    );

    Notification::assertSentTo(
        $patient,
        AppointmentNotification::class,
        function (AppointmentNotification $notification, array $channels) use ($patient): bool {
            return $notification->event === AppointmentNotificationEvent::Approved
                && in_array('database', $channels, true)
                && in_array('mail', $channels, true)
                && in_array(WebPushChannel::class, $channels, true)
                && $notification->toDatabase($patient)['action_url'] === '/patient-dashboard';
        },
    );
});

it('notifies patient when an auto-confirmed booking is recorded or created via specialist referral', function (): void {
    Notification::fake();

    $patient = createRoleUser('paciente', 'Paciente');
    $doctorUser = createRoleUser('doctor', 'Médico');

    $autoConfirmed = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    app(AppointmentLifecycleServiceInterface::class)->recordInitialCreation($autoConfirmed, $patient);

    Notification::assertSentTo(
        $patient,
        AppointmentNotification::class,
        fn (AppointmentNotification $n): bool => $n->event === AppointmentNotificationEvent::Approved
            && ($n->context['auto_confirmed'] ?? false) === true,
    );

    $specialty = MedicalSpecialty::query()->create(['name' => 'Neurología', 'is_active' => true]);
    $record = MedicalRecord::query()->create([
        'fhir_uuid' => (string) Str::uuid(),
        'patient_user_id' => $patient->id,
        'mrn' => 'HCE-'.random_int(10000, 99999),
        'status' => 'active',
        'opened_by_user_id' => $doctorUser->id,
        'opened_at' => now(),
    ]);
    $episode = ClinicalEpisode::query()->create([
        'medical_record_id' => $record->id,
        'episode_code' => 'EPI-'.random_int(1000, 9999),
        'episode_type' => ClinicalEpisodeType::OutpatientConsultation,
        'status' => ClinicalEpisodeStatus::Open,
        'chief_complaint' => 'Cefalea persistente',
        'opened_by_user_id' => $doctorUser->id,
        'started_at' => now(),
    ]);

    app(MedicalRecordServiceInterface::class)->createSpecialistReferralFromEpisode($record, $episode, $doctorUser, [
        'medical_specialty_id' => $specialty->id,
        'appointment_date' => now()->addDays(4)->toDateString(),
        'appointment_time' => '11:00',
        'consultation_reason' => 'Evaluación especializada',
    ]);

    Notification::assertSentTo(
        $patient,
        AppointmentNotification::class,
        fn (AppointmentNotification $n): bool => $n->event === AppointmentNotificationEvent::Approved
            && ($n->context['specialist_referral'] ?? false) === true,
    );
    Notification::assertNotSentTo($doctorUser, AppointmentNotification::class);
});

it('notifies patient on cancellation, completion, and rescheduling while resetting reminder timestamps', function (): void {
    Notification::fake();

    $patient = createRoleUser('paciente', 'Paciente');
    $doctorUser = createRoleUser('doctor', 'Médico');

    $toCancel = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'appointment_date' => now()->addDays(5)->toDateString(),
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    app(AppointmentLifecycleServiceInterface::class)->cancelBooking(
        booking: $toCancel,
        actor: $patient,
        reason: 'Viaje imprevisto',
        enforce24HourWindow: true,
    );

    Notification::assertSentTo(
        $patient,
        AppointmentNotification::class,
        fn (AppointmentNotification $n): bool => $n->event === AppointmentNotificationEvent::Cancelled
            && str_contains($n->toDatabase($patient)['detail'], 'Viaje imprevisto'),
    );

    $toComplete = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    app(AppointmentLifecycleServiceInterface::class)->transitionStatus(
        booking: $toComplete,
        targetStatus: AppointmentBookingStatus::Completed,
        actor: $doctorUser,
        notes: 'Consulta culminada',
        bypassSequenceCheck: true,
    );

    Notification::assertSentTo(
        $patient,
        AppointmentNotification::class,
        fn (AppointmentNotification $n): bool => $n->event === AppointmentNotificationEvent::Completed
            && $n->toDatabase($patient)['action_url'] === '/patient-dashboard?view=completed',
    );

    $currentDate = CarbonImmutable::today()->addDays(3);
    $targetDate = CarbonImmutable::today()->addDays(6);
    [$toReschedule, $targetSlot] = makeRescheduleFixture($patient, $currentDate, $targetDate);

    $rescheduled = app(AppointmentLifecycleServiceInterface::class)->rescheduleBooking(
        booking: $toReschedule,
        actor: $patient,
        targetDate: $targetDate->toDateString(),
        targetSlotId: $targetSlot->id,
        enforce24HourWindow: true,
    );

    expect($rescheduled->reminder_48h_sent_at)->toBeNull()
        ->and($rescheduled->reminder_24h_sent_at)->toBeNull();

    Notification::assertSentTo(
        $patient,
        AppointmentNotification::class,
        fn (AppointmentNotification $n): bool => $n->event === AppointmentNotificationEvent::Rescheduled
            && ($n->context['new_date'] ?? null) === $targetDate->toDateString(),
    );
});

it('notifies active guardian instead of dependent account and excludes non-patient bookers', function (): void {
    Notification::fake();

    $guardian = createRoleUser('paciente', 'Paciente');
    $staffBooker = createRoleUser('asistencial', 'Asistencial');
    $dependent = createRoleUser('paciente', 'Paciente', [
        'is_dependent_account' => true,
        'email' => null,
    ]);

    PatientRelative::query()->create([
        'user_id' => $guardian->id,
        'relative_user_id' => $dependent->id,
        'relationship_type' => FamilyRelationshipType::Child,
        'management_mode' => RelativeManagementMode::MinorDependent,
        'delegation_status' => RelativeDelegationStatus::Active,
    ]);

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $dependent->id,
        'booked_by_user_id' => $staffBooker->id,
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    app(AppointmentLifecycleServiceInterface::class)->transitionStatus(
        booking: $booking,
        targetStatus: AppointmentBookingStatus::Confirmed,
        actor: $staffBooker,
    );

    Notification::assertSentTo(
        $guardian,
        AppointmentNotification::class,
        fn (AppointmentNotification $n): bool => $n->event === AppointmentNotificationEvent::Approved
            && $n->toDatabase($guardian)['is_for_relative'] === true,
    );
    Notification::assertNotSentTo($dependent, AppointmentNotification::class);
    Notification::assertNotSentTo($staffBooker, AppointmentNotification::class);
});

it('sends idempotent 48h and 24h reminders in America/Caracas timezone and skips non-confirmed bookings', function (): void {
    Notification::fake();

    config()->set('app.clinic_timezone', 'America/Caracas');
    // 2026-12-20 12:00 America/Caracas == 2026-12-20 16:00 UTC
    $this->travelTo(CarbonImmutable::parse('2026-12-20 16:00:00', 'UTC'));

    $patient = createRoleUser('paciente', 'Paciente');

    $booking48 = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_date' => '2026-12-22',
        'appointment_time' => '11:00', // 47h away in Caracas
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $booking24 = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_date' => '2026-12-21',
        'appointment_time' => '10:00', // 22h away in Caracas
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $bookingCancelled = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_date' => '2026-12-21',
        'appointment_time' => '10:00',
        'status' => AppointmentBookingStatus::Cancelled->value,
    ]);

    $bookingPending = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_date' => '2026-12-22',
        'appointment_time' => '11:00',
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->expectsOutput('Recordatorios enviados: 1 de 48h, 1 de 24h.')
        ->assertSuccessful();

    expect($booking48->refresh()->reminder_48h_sent_at)->not->toBeNull()
        ->and($booking48->reminder_24h_sent_at)->toBeNull()
        ->and($booking24->refresh()->reminder_24h_sent_at)->not->toBeNull()
        ->and($bookingCancelled->refresh()->reminder_24h_sent_at)->toBeNull()
        ->and($bookingPending->refresh()->reminder_48h_sent_at)->toBeNull();

    // Second run is strictly idempotent
    $this->artisan('appointments:send-reminders')
        ->expectsOutput('Recordatorios enviados: 0 de 48h, 0 de 24h.')
        ->assertSuccessful();

    Notification::assertSentToTimes($patient, AppointmentNotification::class, 2);
});

it('serves notification endpoints with anti-IDOR protection and upserts/deletes push subscriptions', function (): void {
    $patient = createRoleUser('paciente', 'Paciente');
    $otherPatient = createRoleUser('paciente', 'Paciente');

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $patient->notify(new AppointmentNotification($booking, AppointmentNotificationEvent::Approved));
    $patient->notify(new AppointmentNotification($booking, AppointmentNotificationEvent::Reminder24h));
    $otherPatient->notify(new AppointmentNotification($booking, AppointmentNotificationEvent::Approved));

    $ownNotification = $patient->notifications()->firstOrFail();
    $otherNotification = $otherPatient->notifications()->firstOrFail();

    $this->actingAs($patient)
        ->getJson('/notifications')
        ->assertOk()
        ->assertJsonPath('unreadCount', 2)
        ->assertJsonCount(2, 'items');

    // Anti-IDOR: cannot mark another user's notification as read
    $this->actingAs($patient)
        ->patchJson("/notifications/{$otherNotification->id}/read")
        ->assertNotFound();

    $this->actingAs($patient)
        ->patchJson("/notifications/{$ownNotification->id}/read")
        ->assertOk()
        ->assertJsonPath('unreadCount', 1);

    $this->actingAs($patient)
        ->postJson('/notifications/read-all')
        ->assertOk()
        ->assertJsonPath('unreadCount', 0);

    // Push subscription upsert by endpoint_hash
    $longEndpoint = 'https://fcm.googleapis.com/fcm/send/'.str_repeat('a', 220);

    $this->actingAs($patient)
        ->postJson('/notifications/push-subscriptions', [
            'endpoint' => $longEndpoint,
            'keys' => ['p256dh' => 'key-v1', 'auth' => 'auth-v1'],
            'content_encoding' => 'aes128gcm',
        ])
        ->assertOk()
        ->assertJsonPath('subscribed', true);

    $this->actingAs($patient)
        ->postJson('/notifications/push-subscriptions', [
            'endpoint' => $longEndpoint,
            'keys' => ['p256dh' => 'key-v2', 'auth' => 'auth-v2'],
            'content_encoding' => 'aes128gcm',
        ])
        ->assertOk();

    expect(PushSubscription::query()->count())->toBe(1)
        ->and(PushSubscription::query()->firstOrFail()->public_key)->toBe('key-v2');

    // Anti-IDOR: another user cannot delete patient's push subscription
    $this->actingAs($otherPatient)
        ->deleteJson('/notifications/push-subscriptions', [
            'endpoint' => $longEndpoint,
        ])
        ->assertOk();

    expect(PushSubscription::query()->count())->toBe(1);

    $this->actingAs($patient)
        ->deleteJson('/notifications/push-subscriptions', [
            'endpoint' => $longEndpoint,
        ])
        ->assertOk()
        ->assertJsonPath('subscribed', false);

    expect(PushSubscription::query()->count())->toBe(0);
});

it('removes expired 410 push subscriptions inside WebPushDispatcher', function (): void {
    config()->set('services.webpush.vapid_public_key', 'test-public');
    config()->set('services.webpush.vapid_private_key', 'test-private');

    $patient = createRoleUser('paciente', 'Paciente');
    $endpoint = 'https://fcm.googleapis.com/fcm/send/expired-subscription';

    PushSubscription::query()->create([
        'user_id' => $patient->id,
        'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
        'endpoint' => $endpoint,
        'public_key' => 'p256dh-test',
        'auth_token' => 'auth-test',
        'content_encoding' => 'aes128gcm',
    ]);

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('getUri')->andReturn(new Uri($endpoint));

    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(410);
    $response->shouldReceive('getReasonPhrase')->andReturn('Gone');

    $expiredReport = new MessageSentReport($request, $response, false, '410 Gone');

    $fakeWebPush = Mockery::mock(WebPush::class);
    $fakeWebPush->shouldReceive('queueNotification')->once()->with(Mockery::type(SubscriptionInterface::class), Mockery::type('string'));
    $fakeWebPush->shouldReceive('flush')->once()->andReturn((function () use ($expiredReport) {
        yield $expiredReport;
    })());

    $dispatcher = new class($fakeWebPush) extends WebPushDispatcher
    {
        public function __construct(private readonly WebPush $fakeClient) {}

        protected function makeWebPushClient(string $subject, string $publicKey, string $privateKey): WebPush
        {
            return $this->fakeClient;
        }
    };

    $delivered = $dispatcher->sendToUser($patient, ['title' => 'Test', 'body' => 'Body']);

    expect($delivered)->toBe(0)
        ->and(PushSubscription::query()->where('user_id', $patient->id)->count())->toBe(0);
});

it('shares patientNotifications only when active role is paciente', function (): void {
    $patient = createRoleUser('paciente', 'Paciente');
    $doctor = createRoleUser('doctor', 'Médico');

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);
    $patient->notify(new AppointmentNotification($booking, AppointmentNotificationEvent::Approved));

    $this->actingAs($patient)
        ->get('/dashboard/paciente/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patientNotifications.unreadCount', 1)
            ->has('patientNotifications.items', 1)
            ->has('patientNotifications.push')
        );

    $this->actingAs($patient)
        ->get('/dashboard/paciente/patient-dashboard/documents')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patientNotifications.unreadCount', 1)
            ->has('patientNotifications.items', 1)
        );

    $this->actingAs($doctor)
        ->get('/dashboard/doctor/doctor-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patientNotifications', null)
        );
});

it('normalizes insecure http vapid_subject to mailto inside WebPushDispatcher', function (): void {
    config()->set('services.webpush.vapid_public_key', 'test-public');
    config()->set('services.webpush.vapid_private_key', 'test-private');
    config()->set('services.webpush.vapid_subject', 'http://localhost:8000');
    config()->set('app.url', 'http://localhost:8000');

    $patient = createRoleUser('paciente', 'Paciente');
    $endpoint = 'https://fcm.googleapis.com/fcm/send/valid-subscription';

    PushSubscription::query()->create([
        'user_id' => $patient->id,
        'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
        'endpoint' => $endpoint,
        'public_key' => 'p256dh-test',
        'auth_token' => 'auth-test',
        'content_encoding' => 'aes128gcm',
    ]);

    $capturedSubject = null;

    $fakeWebPush = Mockery::mock(WebPush::class);
    $fakeWebPush->shouldReceive('queueNotification')->once();
    $fakeWebPush->shouldReceive('flush')->once()->andReturn((function () {
        yield from [];
    })());

    $dispatcher = new class($fakeWebPush, $capturedSubject) extends WebPushDispatcher
    {
        public function __construct(
            private readonly WebPush $fakeClient,
            private ?string &$capturedSubject,
        ) {}

        protected function makeWebPushClient(string $subject, string $publicKey, string $privateKey): WebPush
        {
            $this->capturedSubject = $subject;

            return $this->fakeClient;
        }
    };

    $dispatcher->sendToUser($patient, ['title' => 'Test', 'body' => 'Body']);

    expect($capturedSubject)->toBe('mailto:soporte@medicaraguaney.local');
});

it('emits mailto VAPID_SUBJECT when app.url is http and keeps https app.url', function (): void {
    config()->set('app.url', 'http://localhost:8000');

    $this->artisan('notifications:generate-vapid-keys')
        ->expectsOutputToContain('VAPID_SUBJECT=mailto:soporte@medicaraguaney.local')
        ->assertSuccessful();

    config()->set('app.url', 'https://clinica.example.com');

    $this->artisan('notifications:generate-vapid-keys')
        ->expectsOutputToContain('VAPID_SUBJECT=https://clinica.example.com')
        ->assertSuccessful();
});
