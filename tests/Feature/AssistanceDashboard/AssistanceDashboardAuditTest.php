<?php

declare(strict_types=1);

use App\Exceptions\ImmutableAppointmentAuditException;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;

it('enforces append-only immutability on appointment booking status histories', function (): void {
    $booking = AppointmentBooking::factory()->create();

    $history = AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $booking->id)
        ->firstOrFail();

    expect(fn () => $history->update(['notes' => 'Alteración indebida']))
        ->toThrow(ImmutableAppointmentAuditException::class);

    expect(fn () => $history->delete())
        ->toThrow(ImmutableAppointmentAuditException::class);
});

it('dual-writes enriched audits without duplicate observer entries across assistance dashboard actions', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $booking = AppointmentBooking::factory()->pendingConfirmation()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_slot_id' => $facility['slot1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
    ]);

    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/confirm")
        ->assertRedirect();

    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$booking->id}/arrival-order", ['arrival_order' => 1])
        ->assertRedirect();

    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$booking->id}/check-in", ['checked_in' => true])
        ->assertRedirect();

    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/call")
        ->assertRedirect();

    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/defer")
        ->assertRedirect();

    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/preconsultation")
        ->assertRedirect();

    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/cancel", ['reason' => 'Paciente reprograma después'])
        ->assertRedirect();

    $histories = AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $booking->id)
        ->orderBy('id')
        ->get();

    $eventTypes = $histories->pluck('event_type')->all();

    expect($eventTypes)->toBe([
        'created',
        'confirmed',
        'arrival_order_updated',
        'checked_in',
        'patient_called',
        'patient_deferred',
        'preconsultation_sent',
        'cancelled',
    ]);

    // Check dual-write to audit_logs for each domain event
    foreach (['confirmed', 'arrival_order_updated', 'checked_in', 'patient_called', 'patient_deferred', 'preconsultation_sent', 'cancelled'] as $event) {
        $history = $histories->firstWhere('event_type', $event);
        expect($history)->not->toBeNull()
            ->and($history->changed_by_user_id)->toBe($assistant->id)
            ->and($history->changed_by_role)->toBe('asistencial')
            ->and($history->ip_address)->not->toBeNull()
            ->and($history->new_values)->not->toBeNull();

        $auditLog = AuditLog::query()
            ->where('target_resource', "appointment-booking.{$event}")
            ->where('target_id', $booking->id)
            ->first();

        expect($auditLog)->not->toBeNull()
            ->and($auditLog->user_id)->toBe($assistant->id)
            ->and($auditLog->payload['event_type'] ?? null)->toBe($event);
    }

    // Confirm no generic duplicate 'updated' observer event leaked from service updates
    expect($eventTypes)->not->toContain('updated');

    // Verify specific diffs on deferred event
    $deferred = $histories->firstWhere('event_type', 'patient_deferred');
    expect($deferred->old_values['arrival_order'] ?? null)->toBe(1)
        ->and($deferred->new_values['arrival_order'] ?? null)->toBe(2)
        ->and($deferred->action_category)->toBe('queue');
});

it('audits detail reads and returns formatted audit entries via details JSON endpoint', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $booking = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
    ]);

    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$booking->id}/arrival-order", ['arrival_order' => 1])
        ->assertRedirect();

    $assistantResponse = $this->actingAs($assistant)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/details")
        ->assertOk()
        ->assertJsonPath('canViewAudit', false)
        ->assertJsonCount(0, 'statusHistories');

    expect($assistantResponse->json('statusHistories'))->toBe([]);

    $selectAudit = AuditLog::query()
        ->where('target_resource', 'appointment-booking.details_viewed')
        ->where('target_id', $booking->id)
        ->first();

    expect($selectAudit)->not->toBeNull()
        ->and($selectAudit->action)->toBe('SELECT')
        ->and($selectAudit->user_id)->toBe($assistant->id);

    $superuser = createAssistanceActor('superusuario', $facility['centerA']->id, $facility['branchA1']->id);

    $superResponse = $this->actingAs($superuser)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/details")
        ->assertOk()
        ->assertJsonPath('canViewAudit', true)
        ->assertJsonPath('statusHistories.0.eventType', 'details_viewed')
        ->assertJsonPath('statusHistories.0.eventLabel', 'Solicitud consultada')
        ->assertJsonPath('statusHistories.0.actionCategory', 'access')
        ->assertJsonPath('statusHistories.1.eventType', 'details_viewed')
        ->assertJsonPath('statusHistories.2.eventType', 'arrival_order_updated')
        ->assertJsonPath('statusHistories.2.changes.0.label', 'Turno')
        ->assertJsonPath('statusHistories.2.changes.0.after', '#1');

    expect($superResponse->json('statusHistories.0.sourceLabel'))->toBe('Dashboard Asistencial');
});

it('audits unauthorized 403 accesses and rejected 422 validation attempts outside rolled-back transactions', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);
    $otherCenterAssistant = createAssistanceActor('asistencial', $facility['centerB']->id, $facility['branchB1']->id);

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $booking = AppointmentBooking::factory()->pendingConfirmation()->create([
        'patient_user_id' => $patient->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
    ]);

    // 1. Patient denied 403 on details endpoint
    $this->actingAs($patient)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/details")
        ->assertForbidden();

    // 2. Out-of-scope assistant denied 403 on details endpoint (anti-IDOR)
    $this->actingAs($otherCenterAssistant)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/details")
        ->assertForbidden();

    $deniedLogs = AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $booking->id)
        ->where('event_type', 'access_denied')
        ->get();

    expect($deniedLogs)->toHaveCount(2)
        ->and($deniedLogs->every(fn ($row): bool => $row->action_category === 'security'))->toBeTrue();

    expect(AuditLog::query()
        ->where('target_resource', 'appointment-booking.access_denied')
        ->where('target_id', $booking->id)
        ->count())->toBe(2);

    // 3. Valid assistant attempts rejected 422 action (editing arrival order in pending_confirmation)
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$booking->id}/arrival-order", ['arrival_order' => 1])
        ->assertSessionHasErrors(['arrival_order']);

    $rejected = AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $booking->id)
        ->where('event_type', 'action_rejected')
        ->first();

    expect($rejected)->not->toBeNull()
        ->and($rejected->action_category)->toBe('security')
        ->and($rejected->changed_by_user_id)->toBe($assistant->id)
        ->and($rejected->metadata['attempted_action'] ?? null)->toBe('update_arrival_order');

    expect(AuditLog::query()
        ->where('target_resource', 'appointment-booking.action_rejected')
        ->where('target_id', $booking->id)
        ->exists())->toBeTrue();
});

it('automatically audits direct model updates and soft deletes via observer', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $this->actingAs($assistant);

    $booking = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'consultation_reason' => 'Evaluación inicial',
        'referral_notes' => null,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
    ]);

    $booking->update([
        'consultation_reason' => 'Control cardiológico anual',
        'referral_notes' => 'Evaluar resultados de ECG previo',
    ]);

    $updatedAudit = AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $booking->id)
        ->where('event_type', 'updated')
        ->latest('id')
        ->first();

    expect($updatedAudit)->not->toBeNull()
        ->and($updatedAudit->changed_by_user_id)->toBe($assistant->id)
        ->and($updatedAudit->old_values['consultation_reason'] ?? null)->toBe('Evaluación inicial')
        ->and($updatedAudit->new_values['consultation_reason'] ?? null)->toBe('Control cardiológico anual')
        ->and($updatedAudit->new_values['referral_notes'] ?? null)->toBe('Evaluar resultados de ECG previo');

    $booking->delete();

    $deletedAudit = AppointmentBookingStatusHistory::query()
        ->where('appointment_booking_id', $booking->id)
        ->where('event_type', 'soft_deleted')
        ->first();

    expect($deletedAudit)->not->toBeNull()
        ->and(AuditLog::query()
            ->where('target_resource', 'appointment-booking.soft_deleted')
            ->where('target_id', $booking->id)
            ->exists())->toBeTrue();
});
