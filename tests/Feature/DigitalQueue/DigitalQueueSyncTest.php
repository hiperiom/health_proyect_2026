<?php

declare(strict_types=1);

use App\Enums\AppointmentBookingStatus;
use App\Enums\FacilitySpaceType;
use App\Enums\SpaceOperationalStatus;
use App\Events\DigitalQueueUpdated;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\BranchFloor;
use App\Models\Doctor;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

function createQueueTestGraph(): array
{
    $centerA = HealthCenter::factory()->create(['name' => 'Clínica Principal', 'is_active' => true]);
    $centerB = HealthCenter::factory()->create(['name' => 'Clínica Externa', 'is_active' => true]);

    $branchA = Ambulatory::factory()->create(['health_center_id' => $centerA->id, 'name' => 'Sede Central', 'is_active' => true]);
    $branchB = Ambulatory::factory()->create(['health_center_id' => $centerB->id, 'name' => 'Sede Norte', 'is_active' => true]);

    $floorA = BranchFloor::factory()->create(['ambulatory_id' => $branchA->id, 'name' => 'Planta Baja', 'is_active' => true]);
    FacilitySpace::factory()->create([
        'branch_floor_id' => $floorA->id,
        'space_type' => FacilitySpaceType::Office,
        'name' => 'Consultorio 01',
        'code' => 'C-01',
        'is_bookable' => true,
        'is_active' => true,
        'operational_status' => SpaceOperationalStatus::Available,
    ]);

    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología', 'is_active' => true]);
    $doctorUser = User::factory()->create(['name' => 'Dr. Alejandro Vargas']);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);
    $doctor->healthCenters()->sync([$centerA->id]);
    $doctor->ambulatories()->sync([$branchA->id]);
    $doctor->specialties()->sync([$specialty->id]);

    $doctorUserB = User::factory()->create(['name' => 'Dra. Laura Externa']);
    $doctorB = Doctor::factory()->create(['user_id' => $doctorUserB->id, 'is_active' => true]);
    $doctorB->healthCenters()->sync([$centerB->id]);
    $doctorB->ambulatories()->sync([$branchB->id]);
    $doctorB->specialties()->sync([$specialty->id]);

    $role = Role::query()->where('slug', 'asistencial')->firstOrFail();
    $digitalQueueModule = Module::query()->where('name', 'digital-queue')->first();
    if ($digitalQueueModule !== null) {
        $role->modules()->syncWithoutDetaching([$digitalQueueModule->id]);
    }

    $assistant = User::factory()->create([
        'active_role_id' => $role->id,
        'active_health_center_id' => $centerA->id,
        'active_ambulatory_id' => $branchA->id,
    ]);
    $assistant->roles()->sync([$role->id]);

    $today = CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'))->toDateString();

    return compact('centerA', 'centerB', 'branchA', 'branchB', 'specialty', 'doctor', 'doctorB', 'assistant', 'today');
}

it('syncs Turnero Digital state in real time with masked patient initials when calling and deferring', function (): void {
    $graph = createQueueTestGraph();

    $patientUser = User::factory()->create(['name' => 'Ana Rita Chacón']);
    UsersProfile::factory()->create([
        'user_id' => $patientUser->id,
        'first_name' => 'Ana Rita',
        'last_name' => 'Chacón',
    ]);

    $booking1 = AppointmentBooking::factory()->checkedIn($graph['assistant']->id)->create([
        'patient_user_id' => $patientUser->id,
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:00',
        'arrival_order' => 1,
    ]);

    $booking2 = AppointmentBooking::factory()->checkedIn($graph['assistant']->id)->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:20',
        'arrival_order' => 2,
    ]);

    // Booking from another center must NOT leak into the board
    AppointmentBooking::factory()->checkedIn($graph['assistant']->id)->create([
        'health_center_id' => $graph['centerB']->id,
        'ambulatory_id' => $graph['branchB']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctorB']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:30',
        'arrival_order' => 1,
    ]);

    // Initial board renders waiting queue with no active ticket or recent history yet
    $this->actingAs($graph['assistant'])
        ->get('/digital-queue')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('digital_queue/Index')
            ->where('activeTicket', null)
            ->has('waitingQueue', 2)
            ->has('recentHistory', 0)
        );

    // Call booking1 from Assistance Dashboard
    $this->actingAs($graph['assistant'])
        ->post("/assistance-dashboard/bookings/{$booking1->id}/call")
        ->assertRedirect();

    $stateResponse = $this->actingAs($graph['assistant'])
        ->getJson('/digital-queue/state')
        ->assertOk()
        ->assertJsonPath('activeTicket.id', $booking1->id)
        ->assertJsonPath('activeTicket.turnoNumber', 1)
        ->assertJsonPath('activeTicket.code', 'Turno #1')
        ->assertJsonPath('activeTicket.initials', 'A. R. Ch.')
        ->assertJsonPath('activeTicket.recallCount', 0)
        ->assertJsonPath('waitingQueue.0.id', $booking2->id)
        ->assertJsonCount(1, 'recentHistory')
        ->assertJsonPath('recentHistory.0.id', $booking1->id);

    expect($stateResponse->json('recentHistory.0.calledAtFormatted'))->not->toBeNull();

    // Ensure full patient name is NEVER leaked in Turnero payload
    expect($stateResponse->getContent())->not->toContain('Ana Rita Chacón');

    $firstVersion = $stateResponse->json('activeTicket.callVersion');

    // Re-call directly from Turnero endpoint increments recallCount and updates callVersion
    $recallResponse = $this->actingAs($graph['assistant'])
        ->postJson("/digital-queue/bookings/{$booking1->id}/call")
        ->assertOk()
        ->assertJsonPath('activeTicket.id', $booking1->id)
        ->assertJsonPath('activeTicket.recallCount', 1);

    expect($recallResponse->json('activeTicket.callVersion'))->not->toBe($firstVersion);

    // Deferring booking1 removes it from activeTicket and moves it to the end of waitingQueue
    $this->actingAs($graph['assistant'])
        ->post("/assistance-dashboard/bookings/{$booking1->id}/defer")
        ->assertRedirect();

    $this->actingAs($graph['assistant'])
        ->getJson('/digital-queue/state')
        ->assertOk()
        ->assertJsonPath('activeTicket', null)
        ->assertJsonPath('waitingQueue.0.id', $booking2->id)
        ->assertJsonPath('waitingQueue.1.id', $booking1->id)
        ->assertJsonPath('waitingQueue.1.isDeferred', true)
        ->assertJsonPath('waitingQueue.1.turnoNumber', 3)
        ->assertJsonPath('recentHistory.0.id', $booking1->id)
        ->assertJsonPath('recentHistory.0.isDeferred', true);
});

it('orders recentHistory strictly by most recent call or deferral timestamp even when older bookings are updated', function (): void {
    $graph = createQueueTestGraph();
    $baseTime = CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'));

    $booking1 = AppointmentBooking::factory()->checkedIn($graph['assistant']->id)->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:00',
        'arrival_order' => 1,
        'called_at' => $baseTime->subMinutes(10),
        'call_count' => 1,
    ]);

    $booking2 = AppointmentBooking::factory()->checkedIn($graph['assistant']->id)->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:20',
        'arrival_order' => 2,
        'called_at' => $baseTime->subMinutes(2),
        'call_count' => 1,
    ]);

    // Unrelated update bumps booking1.updated_at without a new call
    $booking1->update(['notes' => 'Actualización administrativa posterior']);

    $this->actingAs($graph['assistant'])
        ->getJson('/digital-queue/state')
        ->assertOk()
        ->assertJsonPath('activeTicket.id', $booking2->id)
        ->assertJsonPath('recentHistory.0.id', $booking2->id)
        ->assertJsonPath('recentHistory.1.id', $booking1->id);
});

it('dispatches DigitalQueueUpdated from AppointmentBookingObserver on queue-relevant changes', function (): void {
    Event::fake([DigitalQueueUpdated::class]);

    $graph = createQueueTestGraph();

    $booking = AppointmentBooking::factory()->checkedIn($graph['assistant']->id)->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:00',
        'arrival_order' => null,
    ]);

    // Assigning turno dispatches DigitalQueueUpdated with eventType = turno_assigned
    $this->actingAs($graph['assistant'])
        ->patch("/assistance-dashboard/bookings/{$booking->id}/arrival-order", ['arrival_order' => 1])
        ->assertRedirect();

    Event::assertDispatched(
        DigitalQueueUpdated::class,
        fn (DigitalQueueUpdated $event): bool => $event->bookingId === $booking->id
            && $event->healthCenterId === $graph['centerA']->id
            && $event->eventType === 'turno_assigned',
    );

    // Calling patient dispatches DigitalQueueUpdated with eventType = patient_called
    $this->actingAs($graph['assistant'])
        ->post("/assistance-dashboard/bookings/{$booking->id}/call")
        ->assertRedirect();

    Event::assertDispatched(
        DigitalQueueUpdated::class,
        fn (DigitalQueueUpdated $event): bool => $event->bookingId === $booking->id
            && $event->eventType === 'patient_called',
    );

    // Deferring patient dispatches DigitalQueueUpdated with eventType = patient_deferred
    $this->actingAs($graph['assistant'])
        ->post("/assistance-dashboard/bookings/{$booking->id}/defer")
        ->assertRedirect();

    Event::assertDispatched(
        DigitalQueueUpdated::class,
        fn (DigitalQueueUpdated $event): bool => $event->bookingId === $booking->id
            && $event->eventType === 'patient_deferred',
    );
});

it('streams an SSE snapshot event with masked initials from /digital-queue/stream', function (): void {
    $graph = createQueueTestGraph();

    $patientUser = User::factory()->create(['name' => 'Carlos Eduardo Pérez']);
    UsersProfile::factory()->create([
        'user_id' => $patientUser->id,
        'first_name' => 'Carlos Eduardo',
        'last_name' => 'Pérez',
    ]);

    $booking = AppointmentBooking::factory()->checkedIn($graph['assistant']->id)->create([
        'patient_user_id' => $patientUser->id,
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:00',
        'arrival_order' => 1,
        'called_at' => now(),
        'call_count' => 1,
    ]);

    $response = $this->actingAs($graph['assistant'])
        ->get('/digital-queue/stream?once=1')
        ->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/event-stream')
        ->and($response->headers->get('X-Accel-Buffering'))->toBe('no');

    $streamedContent = $response->streamedContent();
    expect($streamedContent)->toContain('retry: 2000')
        ->and($streamedContent)->toContain('event: snapshot')
        ->and($streamedContent)->toContain('"code":"Turno #1"')
        ->and($streamedContent)->toContain('"initials":"C. E. Pé."')
        ->and($streamedContent)->not->toContain('Carlos Eduardo Pérez')
        ->and($streamedContent)->toContain((string) $booking->id);
});

it('counts all finalized consultations today in stats.attendedTodayCount and broadcasts completion', function (): void {
    Event::fake([DigitalQueueUpdated::class]);

    $graph = createQueueTestGraph();
    $yesterday = CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'))
        ->subDay()
        ->toDateString();

    // Completed today WITH arrival_order (counted)
    AppointmentBooking::factory()->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '08:00',
        'arrival_order' => 1,
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    // Completed today WITHOUT arrival_order (must also be counted)
    $noOrderBooking = AppointmentBooking::factory()->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '08:30',
        'arrival_order' => null,
        'status' => AppointmentBookingStatus::InConsultation->value,
    ]);

    $noOrderBooking->update(['status' => AppointmentBookingStatus::Completed->value]);

    Event::assertDispatched(
        DigitalQueueUpdated::class,
        fn (DigitalQueueUpdated $event): bool => $event->bookingId === $noOrderBooking->id
            && $event->healthCenterId === $graph['centerA']->id
            && $event->eventType === 'consultation_completed',
    );

    // Non-completed statuses today (must NOT be counted)
    AppointmentBooking::factory()->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:00',
        'arrival_order' => 2,
        'status' => AppointmentBookingStatus::InConsultation->value,
    ]);

    AppointmentBooking::factory()->checkedIn($graph['assistant']->id)->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '09:30',
        'arrival_order' => 3,
    ]);

    AppointmentBooking::factory()->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '10:00',
        'arrival_order' => null,
        'status' => AppointmentBookingStatus::Cancelled->value,
    ]);

    // Completed yesterday (must NOT be counted)
    AppointmentBooking::factory()->create([
        'health_center_id' => $graph['centerA']->id,
        'ambulatory_id' => $graph['branchA']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctor']->id,
        'appointment_date' => $yesterday,
        'appointment_time' => '11:00',
        'arrival_order' => 1,
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    // Completed today in ANOTHER health center (must NOT be counted)
    AppointmentBooking::factory()->create([
        'health_center_id' => $graph['centerB']->id,
        'ambulatory_id' => $graph['branchB']->id,
        'medical_specialty_id' => $graph['specialty']->id,
        'doctor_id' => $graph['doctorB']->id,
        'appointment_date' => $graph['today'],
        'appointment_time' => '08:00',
        'arrival_order' => 1,
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    $this->actingAs($graph['assistant'])
        ->getJson('/digital-queue/state')
        ->assertOk()
        ->assertJsonPath('stats.attendedTodayCount', 2);
});
