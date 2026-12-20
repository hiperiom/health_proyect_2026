<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Contracts\AttendanceClockServiceInterface;
use App\Enums\AttendanceEventType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AppendCorrectionNoteRequest;
use App\Http\Requests\Attendance\ReviewDiscrepancyAlertRequest;
use App\Http\Requests\Attendance\SubmitClockEventRequest;
use App\Models\StaffAttendanceDiscrepancyAlert;
use App\Models\StaffAttendanceLog;
use App\Models\User;
use App\Services\Attendance\AttendanceStateMachine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceClockController extends Controller
{
    public function __construct(
        private readonly AttendanceClockServiceInterface $clockService,
        private readonly AttendanceStateMachine $stateMachine,
    ) {}

    public function status(Request $request): JsonResponse
    {
        Gate::authorize('viewStaffAttendance');

        /** @var User $user */
        $user = $request->user();
        $state = $this->stateMachine->currentStateForUser($user);

        return response()->json([
            'success' => true,
            'data' => [
                'current_state' => $state->value,
                'current_state_label' => $state->label(),
                'allowed_events' => array_map(
                    static fn (AttendanceEventType $event): array => [
                        'value' => $event->value,
                        'label' => $event->label(),
                    ],
                    $this->stateMachine->allowedEvents($state)
                ),
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    public function record(SubmitClockEventRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array{
         *     device_uuid: string,
         *     challenge_uuid: string,
         *     nonce: string,
         *     event_type: string,
         *     pin: string,
         *     signature: string,
         *     client_timestamp: string,
         *     client_reported_at?: string|null,
         *     is_coverage_shift?: bool,
         *     notes?: string|null
         * } $validated
         */
        $validated = $request->validated();

        $log = $this->clockService->recordEvent(
            user: $user,
            payload: $validated,
            serverIp: $request->ip(),
            userAgent: $request->userAgent(),
        );

        $allowedEvents = array_map(
            static fn (AttendanceEventType $event): array => [
                'value' => $event->value,
                'label' => $event->label(),
            ],
            $this->stateMachine->allowedEvents($log->new_state)
        );

        return response()->json([
            'success' => true,
            'message' => "{$log->event_type->label()} registrada. Estado actual: {$log->new_state->label()}.",
            'data' => [
                'log' => [
                    'id' => $log->id,
                    'event_uuid' => $log->event_uuid,
                    'event_type' => $log->event_type->value,
                    'event_label' => $log->event_type->label(),
                    'previous_state' => $log->previous_state->value,
                    'new_state' => $log->new_state->value,
                    'service_area' => $log->service_area,
                    'is_coverage_shift' => $log->is_coverage_shift,
                    'server_occurred_at' => $log->server_occurred_at->toIso8601String(),
                    'payload_hash_short' => substr($log->payload_hash, 0, 14),
                    'notes' => $log->notes,
                ],
                'current_state' => $log->new_state->value,
                'current_state_label' => $log->new_state->label(),
                'allowed_events' => $allowedEvents,
            ],
        ], 201);
    }

    public function appendCorrection(AppendCorrectionNoteRequest $request, StaffAttendanceLog $log): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $correction = $this->clockService->appendCorrectionNote(
            actor: $actor,
            originalLog: $log,
            note: (string) $request->validated('notes'),
            serverIp: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Nota de corrección agregada al registro inmutable.',
            'data' => [
                'id' => $correction->id,
                'event_uuid' => $correction->event_uuid,
                'event_type' => $correction->event_type->value,
                'event_label' => $correction->event_type->label(),
                'reference_log_id' => $correction->reference_log_id,
                'server_occurred_at' => $correction->server_occurred_at->toIso8601String(),
                'payload_hash_short' => substr($correction->payload_hash, 0, 14),
                'notes' => $correction->notes,
            ],
        ], 201);
    }

    public function reviewAlert(ReviewDiscrepancyAlertRequest $request, StaffAttendanceDiscrepancyAlert $alert): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $alert->update([
            'status' => (string) $request->validated('status'),
            'reviewed_by_user_id' => $actor->id,
            'reviewed_at' => now(),
            'review_notes' => $request->validated('review_notes'),
        ]);

        $fresh = $alert->fresh(['reviewedBy:id,name']) ?? $alert;

        return response()->json([
            'success' => true,
            'message' => 'Alerta de discrepancia actualizada.',
            'data' => [
                'id' => $fresh->id,
                'status' => $fresh->status->value,
                'status_label' => $fresh->status->label(),
                'reviewed_by_name' => $fresh->reviewedBy?->name,
                'reviewed_at' => $fresh->reviewed_at?->toIso8601String(),
                'review_notes' => $fresh->review_notes,
            ],
        ]);
    }
}
