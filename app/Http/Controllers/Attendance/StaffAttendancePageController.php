<?php

declare(strict_types=1);

namespace App\Http\Controllers\Attendance;

use App\Enums\AttendanceEventType;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\StaffAttendanceDevice;
use App\Models\StaffAttendanceDiscrepancyAlert;
use App\Models\StaffAttendanceEnrollmentToken;
use App\Models\StaffAttendanceLog;
use App\Models\User;
use App\Services\Attendance\AttendanceStateMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffAttendancePageController extends Controller
{
    /**
     * @var list<string>
     */
    private const SERVICE_AREAS = [
        'Emergencias',
        'UCI / Cuidados Intensivos',
        'Hospitalización Piso 2',
        'Consultorios Externos',
        'Quirófano',
        'Laboratorio Clínico',
        'Farmacia Central',
        'Dirección Médica / Gerencia',
    ];

    public function __construct(
        private readonly AttendanceStateMachine $stateMachine,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewStaffAttendance');

        /** @var User $user */
        $user = $request->user();
        $canManage = Gate::allows('manageStaffAttendance');

        $staffUsers = $canManage
            ? User::query()
                ->with('activeRole:id,name,slug')
                ->whereHas('roles', fn ($query) => $query->whereIn('slug', [
                    Role::SUPERUSER_SLUG,
                    'administrador',
                    'doctor',
                    'enfermeria',
                    'asistencial',
                ]))
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'email', 'active_role_id'])
                ->map(function (User $member): array {
                    $memberRole = $member->activeRole ?? $member->primaryRole();

                    return [
                        'id' => $member->id,
                        'name' => $member->name,
                        'email' => $member->email,
                        'role_slug' => $memberRole !== null ? $memberRole->slug : 'asistencial',
                        'role_name' => $memberRole !== null ? $memberRole->name : 'Asistencial',
                    ];
                })
                ->values()
                ->all()
            : [];

        $devicesQuery = StaffAttendanceDevice::query()
            ->with(['user:id,name,email', 'revokedBy:id,name'])
            ->orderByDesc('enrolled_at');

        if (! $canManage) {
            $devicesQuery->where('user_id', $user->id);
        }

        $devices = $devicesQuery->limit(100)->get()->map(fn (StaffAttendanceDevice $device): array => [
            'id' => $device->id,
            'device_uuid' => $device->device_uuid,
            'user_id' => $device->user_id,
            'user_name' => $device->user->name,
            'device_label' => $device->device_label,
            'fingerprint_short' => substr($device->public_key_fingerprint, 0, 16),
            'key_algorithm' => $device->key_algorithm,
            'staff_role_slug' => $device->staff_role_slug,
            'service_area' => $device->service_area,
            'status' => $device->status,
            'enrolled_at' => $device->enrolled_at->toIso8601String(),
            'last_used_at' => $device->last_used_at?->toIso8601String(),
            'last_seen_ip' => $device->last_seen_ip,
            'revoked_at' => $device->revoked_at?->toIso8601String(),
            'revocation_reason' => $device->revocation_reason,
        ])->values()->all();

        $pendingTokens = $canManage
            ? StaffAttendanceEnrollmentToken::query()
                ->with(['user:id,name,email', 'issuedBy:id,name'])
                ->whereNull('consumed_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(fn (StaffAttendanceEnrollmentToken $token): array => [
                    'id' => $token->id,
                    'user_name' => $token->user->name,
                    'user_email' => $token->user->email,
                    'staff_role_slug' => $token->staff_role_slug,
                    'service_area' => $token->service_area,
                    'attempts' => $token->attempts,
                    'max_attempts' => $token->max_attempts,
                    'expires_at' => $token->expires_at->toIso8601String(),
                    'issued_by_name' => $token->issuedBy->name,
                ])
                ->values()
                ->all()
            : [];

        $logsQuery = StaffAttendanceLog::query()
            ->with(['user:id,name', 'device:id,device_label'])
            ->orderByDesc('id');

        if (! $canManage) {
            $logsQuery->where('user_id', $user->id);
        }

        $logs = $logsQuery->limit(80)->get()->map(fn (StaffAttendanceLog $log): array => [
            'id' => $log->id,
            'event_uuid' => $log->event_uuid,
            'user_id' => $log->user_id,
            'user_name' => $log->user->name,
            'device_label' => $log->device?->device_label,
            'staff_role_slug' => $log->staff_role_slug,
            'service_area' => $log->service_area,
            'event_type' => $log->event_type->value,
            'event_label' => $log->event_type->label(),
            'previous_state' => $log->previous_state->value,
            'new_state' => $log->new_state->value,
            'signature_verified' => $log->signature_verified,
            'pin_verified' => $log->pin_verified,
            'is_coverage_shift' => $log->is_coverage_shift,
            'server_occurred_at' => $log->server_occurred_at->toIso8601String(),
            'server_ip' => $log->server_ip,
            'totem_code' => $log->totem_code,
            'reference_log_id' => $log->reference_log_id,
            'payload_hash_short' => substr($log->payload_hash, 0, 14),
            'previous_hash_short' => $log->previous_hash !== null ? substr($log->previous_hash, 0, 14) : null,
            'notes' => $log->notes,
        ])->values()->all();

        $alertsQuery = StaffAttendanceDiscrepancyAlert::query()
            ->with(['user:id,name', 'reviewedBy:id,name'])
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 WHEN status = 'acknowledged' THEN 1 ELSE 2 END")
            ->orderByDesc('id');

        if (! $canManage) {
            $alertsQuery->where('user_id', $user->id);
        }

        $alerts = $alertsQuery->limit(60)->get()->map(fn (StaffAttendanceDiscrepancyAlert $alert): array => [
            'id' => $alert->id,
            'attendance_log_id' => $alert->attendance_log_id,
            'user_name' => $alert->user->name,
            'staff_role_slug' => $alert->staff_role_slug,
            'service_area' => $alert->service_area,
            'alert_type' => $alert->alert_type,
            'severity' => $alert->severity->value,
            'severity_label' => $alert->severity->label(),
            'status' => $alert->status->value,
            'status_label' => $alert->status->label(),
            'summary' => $alert->summary,
            'details' => $alert->details,
            'reviewed_by_name' => $alert->reviewedBy?->name,
            'reviewed_at' => $alert->reviewed_at?->toIso8601String(),
            'review_notes' => $alert->review_notes,
            'created_at' => $alert->created_at?->toIso8601String(),
        ])->values()->all();

        return Inertia::render('staff_attendance/Index', [
            'canManage' => $canManage,
            'staffUsers' => $staffUsers,
            'devices' => $devices,
            'pendingTokens' => $pendingTokens,
            'logs' => $logs,
            'alerts' => $alerts,
            'serviceAreas' => self::SERVICE_AREAS,
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    public function totem(Request $request): Response
    {
        Gate::authorize('viewStaffAttendance');

        /** @var User $user */
        $user = $request->user();
        $user->loadMissing(['activeHealthCenter:id,name', 'activeAmbulatory:id,name']);

        return Inertia::render('staff_attendance/Totem', [
            'serviceAreas' => self::SERVICE_AREAS,
            'activeFacility' => [
                'health_center_id' => $user->active_health_center_id,
                'health_center_name' => $user->activeHealthCenter?->name,
                'ambulatory_id' => $user->active_ambulatory_id,
                'ambulatory_name' => $user->activeAmbulatory?->name,
            ],
            'defaultTotemCode' => 'TOTEM-HIS-01',
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    public function clock(Request $request): Response
    {
        Gate::authorize('viewStaffAttendance');

        /** @var User $user */
        $user = $request->user();
        $currentState = $this->stateMachine->currentStateForUser($user);
        $allowedEvents = array_map(
            static fn (AttendanceEventType $event): array => [
                'value' => $event->value,
                'label' => $event->label(),
            ],
            $this->stateMachine->allowedEvents($currentState)
        );

        $activeDevices = StaffAttendanceDevice::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->orderByDesc('enrolled_at')
            ->get(['id', 'device_uuid', 'device_label', 'staff_role_slug', 'service_area', 'enrolled_at', 'last_used_at'])
            ->map(fn (StaffAttendanceDevice $device): array => [
                'id' => $device->id,
                'device_uuid' => $device->device_uuid,
                'device_label' => $device->device_label,
                'staff_role_slug' => $device->staff_role_slug,
                'service_area' => $device->service_area,
                'enrolled_at' => $device->enrolled_at->toIso8601String(),
                'last_used_at' => $device->last_used_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $recentLogs = StaffAttendanceLog::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (StaffAttendanceLog $log): array => [
                'id' => $log->id,
                'event_type' => $log->event_type->value,
                'event_label' => $log->event_type->label(),
                'previous_state' => $log->previous_state->value,
                'new_state' => $log->new_state->value,
                'service_area' => $log->service_area,
                'is_coverage_shift' => $log->is_coverage_shift,
                'server_occurred_at' => $log->server_occurred_at->toIso8601String(),
                'notes' => $log->notes,
            ])
            ->values()
            ->all();

        $activeRole = $user->activeRole ?? $user->primaryRole();

        return Inertia::render('staff_attendance/Clock', [
            'currentState' => $currentState->value,
            'currentStateLabel' => $currentState->label(),
            'allowedEvents' => $allowedEvents,
            'activeDevices' => $activeDevices,
            'recentLogs' => $recentLogs,
            'activeRole' => [
                'slug' => $activeRole !== null ? $activeRole->slug : 'asistencial',
                'name' => $activeRole !== null ? $activeRole->name : 'Asistencial',
            ],
            'serverTime' => now()->toIso8601String(),
        ]);
    }
}
