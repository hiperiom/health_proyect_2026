<?php

use App\Enums\AppointmentBookingStatus;
use App\Enums\FamilyRelationshipType;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\Module;
use App\Models\PatientRelative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function createExpiredTestPatient(): User
{
    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'patient-dashboard.read'],
        ['name' => 'View', 'module' => 'patient-dashboard'],
    );
    $role = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente'],
    );
    $module = Module::query()->where('name', 'patient-dashboard')->first();
    if ($module !== null) {
        $role->modules()->syncWithoutDetaching([$module->id]);
    }

    $patient = User::factory()->create(['active_role_id' => $role->id]);
    $patient->roles()->syncWithoutDetaching([$role->id]);
    $patient->permissions()->syncWithoutDetaching([$permission->id]);

    return $patient;
}

it('expires all past active non-finalized bookings automatically on patient dashboard and moves them to history', function (): void {
    $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
    $clinicToday = CarbonImmutable::now($clinicTimezone)->startOfDay();
    $yesterday = $clinicToday->subDay()->toDateString();
    $twoDaysAgo = $clinicToday->subDays(2)->toDateString();
    $todayStr = $clinicToday->toDateString();

    $patient = createExpiredTestPatient();

    $minor = User::factory()->create([
        'name' => 'Mateo Hijo',
        'email' => null,
        'is_dependent_account' => true,
    ]);
    UsersProfile::query()->create([
        'user_id' => $minor->id,
        'created_by_user_id' => $patient->id,
        'first_name' => 'Mateo',
        'last_name' => 'Hijo',
        'nacionality' => 'V',
        'birth_date' => now()->subYears(7)->toDateString(),
        'gender' => 'M',
        'phone_mobile' => '+58 412 1112233',
    ]);
    PatientRelative::query()->create([
        'user_id' => $patient->id,
        'relative_user_id' => $minor->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
        'management_mode' => RelativeManagementMode::MinorDependent->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
    ]);

    $pendingPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-EXP-001',
        'patient_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '09:00',
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    $confirmedPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-EXP-002',
        'patient_user_id' => $patient->id,
        'appointment_date' => $twoDaysAgo,
        'appointment_time' => '10:30',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $waitingPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-EXP-003',
        'patient_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '08:15',
        'status' => AppointmentBookingStatus::WaitingAttention->value,
    ]);

    $preconsultationPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-EXP-004',
        'patient_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '08:30',
        'status' => AppointmentBookingStatus::Preconsultation->value,
    ]);

    $readyPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-EXP-005',
        'patient_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '08:45',
        'status' => AppointmentBookingStatus::ReadyForConsultation->value,
    ]);

    $inConsultationPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-EXP-006',
        'patient_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '08:00',
        'status' => AppointmentBookingStatus::InConsultation->value,
    ]);

    $relativeConfirmedPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-EXP-007',
        'patient_user_id' => $minor->id,
        'booked_by_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '11:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $todayConfirmed = AppointmentBooking::factory()->create([
        'code' => 'CIT-ACT-001',
        'patient_user_id' => $patient->id,
        'appointment_date' => $todayStr,
        'appointment_time' => '15:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $completedPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-FIN-001',
        'patient_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '07:30',
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    $cancelledPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-CAN-001',
        'patient_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '07:00',
        'status' => AppointmentBookingStatus::Cancelled->value,
    ]);

    $noShowPast = AppointmentBooking::factory()->create([
        'code' => 'CIT-NS-001',
        'patient_user_id' => $patient->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '07:15',
        'status' => AppointmentBookingStatus::NoShow->value,
    ]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/patient-dashboard')
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $page->component('patient_dashboard/Index')
                ->has('appointments', 9);

            $appointments = collect($page->toArray()['props']['appointments']);

            foreach ([
                'CIT-EXP-001',
                'CIT-EXP-002',
                'CIT-EXP-003',
                'CIT-EXP-004',
                'CIT-EXP-005',
                'CIT-EXP-006',
                'CIT-EXP-007',
            ] as $expiredCode) {
                $card = $appointments->firstWhere('code', $expiredCode);

                expect($card)->not->toBeNull()
                    ->and($card['status'])->toBe('completed')
                    ->and($card['rawStatus'])->toBe('expired')
                    ->and($card['statusLabel'])->toBe('Expirada')
                    ->and($card['canCancelOrReschedule'])->toBeFalse();
            }

            $todayCard = $appointments->firstWhere('code', 'CIT-ACT-001');
            $completedCard = $appointments->firstWhere('code', 'CIT-FIN-001');

            expect($todayCard['status'])->toBe('scheduled')
                ->and($todayCard['rawStatus'])->toBe('confirmed')
                ->and($completedCard['status'])->toBe('completed')
                ->and($completedCard['rawStatus'])->toBe('completed');
        });

    foreach ([
        $pendingPast,
        $confirmedPast,
        $waitingPast,
        $preconsultationPast,
        $readyPast,
        $inConsultationPast,
        $relativeConfirmedPast,
    ] as $expiredBooking) {
        expect($expiredBooking->refresh()->status)->toBe(AppointmentBookingStatus::Expired->value)
            ->and($expiredBooking->expired_at)->not->toBeNull();
    }

    expect($todayConfirmed->refresh()->status)->toBe(AppointmentBookingStatus::Confirmed->value)
        ->and($completedPast->refresh()->status)->toBe(AppointmentBookingStatus::Completed->value)
        ->and($cancelledPast->refresh()->status)->toBe(AppointmentBookingStatus::Cancelled->value)
        ->and($noShowPast->refresh()->status)->toBe(AppointmentBookingStatus::NoShow->value)
        ->and($patient->refresh()->booking_penalty_until)->toBeNull();

    expect(AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $pendingPast->id)
        ->where('event_type', 'expired')
        ->where('from_status', AppointmentBookingStatus::PendingConfirmation->value)
        ->where('to_status', AppointmentBookingStatus::Expired->value)
        ->where('source', 'patient_dashboard')
        ->exists())->toBeTrue();

    expect(AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $confirmedPast->id)
        ->where('event_type', 'expired')
        ->where('from_status', AppointmentBookingStatus::Confirmed->value)
        ->where('to_status', AppointmentBookingStatus::Expired->value)
        ->where('source', 'patient_dashboard')
        ->exists())->toBeTrue();

    $preconsultHistory = AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $preconsultationPast->id)
        ->where('event_type', 'expired')
        ->where('from_status', AppointmentBookingStatus::Preconsultation->value)
        ->where('to_status', AppointmentBookingStatus::Expired->value)
        ->where('source', 'patient_dashboard')
        ->first();

    expect($preconsultHistory)->not->toBeNull()
        ->and((string) $preconsultHistory->notes)->toContain('En preconsulta');
});

it('expires all past active non-finalized statuses and legacy aliases via scheduler command', function (): void {
    $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
    $yesterday = CarbonImmutable::now($clinicTimezone)->subDay()->toDateString();
    $today = CarbonImmutable::now($clinicTimezone)->toDateString();

    $patient = User::factory()->create();

    $pastBookings = [];
    foreach ([
        AppointmentBookingStatus::PendingConfirmation->value,
        'pending',
        AppointmentBookingStatus::Confirmed->value,
        'scheduled',
        AppointmentBookingStatus::WaitingAttention->value,
        'waiting',
        AppointmentBookingStatus::Preconsultation->value,
        AppointmentBookingStatus::ReadyForConsultation->value,
        AppointmentBookingStatus::InConsultation->value,
    ] as $status) {
        $pastBookings[] = AppointmentBooking::factory()->create([
            'patient_user_id' => $patient->id,
            'appointment_date' => $yesterday,
            'status' => $status,
        ]);
    }

    $terminalBookings = [];
    foreach ([
        AppointmentBookingStatus::Completed->value,
        AppointmentBookingStatus::Cancelled->value,
        AppointmentBookingStatus::NoShow->value,
    ] as $status) {
        $terminalBookings[$status] = AppointmentBooking::factory()->create([
            'patient_user_id' => $patient->id,
            'appointment_date' => $yesterday,
            'status' => $status,
        ]);
    }

    $todayBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_date' => $today,
        'status' => AppointmentBookingStatus::InConsultation->value,
    ]);

    $this->artisan('appointments:expire-unconfirmed')->assertSuccessful();

    foreach ($pastBookings as $booking) {
        expect($booking->refresh()->status)->toBe(AppointmentBookingStatus::Expired->value)
            ->and($booking->expired_at)->not->toBeNull()
            ->and(AppointmentBookingStatusHistory::query()
                ->where('appointment_booking_id', $booking->id)
                ->where('event_type', 'expired')
                ->where('to_status', AppointmentBookingStatus::Expired->value)
                ->where('source', 'system_scheduler')
                ->exists())->toBeTrue();
    }

    foreach ($terminalBookings as $originalStatus => $booking) {
        expect($booking->refresh()->status)->toBe($originalStatus);
    }

    expect($todayBooking->refresh()->status)->toBe(AppointmentBookingStatus::InConsultation->value);
});
