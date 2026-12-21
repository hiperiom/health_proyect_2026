<?php

namespace App\Services\StaffShifts;

use App\Contracts\InfrastructureAvailabilityServiceInterface;
use App\Contracts\StaffShiftServiceInterface;
use App\Models\NursingAlert;
use App\Models\NursingCareRecord;
use App\Models\StaffShift;
use App\Models\User;
use App\Support\RichTextSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StaffShiftService implements StaffShiftServiceInterface
{
    public function __construct(
        protected InfrastructureAvailabilityServiceInterface $availability,
    ) {}

    /**
     * @param  array{date?: string|null, shift_type?: string|null, category?: string|null, service?: string|null, search?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function getShiftWorkspace(User $user, array $filters = []): array
    {
        $selectedDate = isset($filters['date']) && trim((string) $filters['date']) !== ''
            ? trim((string) $filters['date'])
            : null;
        $shiftType = isset($filters['shift_type']) && $filters['shift_type'] !== 'all'
            ? (string) $filters['shift_type']
            : null;
        $category = isset($filters['category']) && $filters['category'] !== 'all'
            ? (string) $filters['category']
            : null;
        $service = isset($filters['service']) && $filters['service'] !== 'all'
            ? (string) $filters['service']
            : null;
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';

        $query = StaffShift::query()
            ->with([
                'nextShift:id,code,staff_name,shift_type,start_time,end_time',
                'careRecords' => fn ($q) => $q->select(['id', 'staff_shift_id', 'patient_name', 'bed_code', 'is_critical', 'care_tasks', 'status']),
                'alerts' => fn ($q) => $q->where('status', 'open')->select(['id', 'staff_shift_id', 'bed_or_scope', 'title', 'severity']),
            ])
            ->orderByDesc('shift_date')
            ->orderByRaw("CASE shift_type WHEN 'morning' THEN 1 WHEN 'afternoon' THEN 2 WHEN 'night' THEN 3 ELSE 4 END")
            ->orderBy('id');

        if ($selectedDate !== null) {
            $query->whereDate('shift_date', $selectedDate);
        }

        if ($shiftType !== null) {
            $query->where('shift_type', $shiftType);
        }

        if ($category !== null) {
            $query->where('staff_category', $category);
        }

        if ($service !== null) {
            $query->where('service_area', $service);
        }

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(staff_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(service_area) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(role_label, \'\')) LIKE ?', [$like]);
            });
        }

        $shifts = $query->get();

        $allShifts = StaffShift::query()->get(['id', 'code', 'shift_date', 'shift_type', 'staff_category', 'staff_name', 'service_area', 'status', 'start_time', 'end_time']);

        $metrics = [
            'active_count' => $allShifts->where('status', 'active')->count(),
            'scheduled_count' => $allShifts->where('status', 'scheduled')->count(),
            'handover_count' => $allShifts->where('status', 'handover')->count(),
            'doctors_on_duty' => $allShifts->where('staff_category', 'doctor')->whereIn('status', ['active', 'handover'])->count(),
            'nurses_on_duty' => $allShifts->where('staff_category', 'nurse')->whereIn('status', ['active', 'handover'])->count(),
            'assistance_on_duty' => $allShifts->where('staff_category', 'assistance')->whereIn('status', ['active', 'handover'])->count(),
            'open_nursing_alerts' => NursingAlert::query()->where('status', 'open')->count(),
        ];

        $serviceAreas = $allShifts->pluck('service_area')->filter()->unique()->sort()->values()->all();
        $defaultAreas = ['Hospitalización Piso 2', 'UCI Adultos', 'Emergencia', 'Cirugía', 'Pediatría'];
        $serviceAreas = array_values(array_unique(array_merge($defaultAreas, $serviceAreas)));

        return [
            'shifts' => $shifts->map(fn (StaffShift $shift): array => $this->serializeShift($shift))->values()->all(),
            'handoverTargets' => $allShifts
                ->whereIn('status', ['scheduled', 'active'])
                ->map(static fn (StaffShift $s): array => [
                    'id' => $s->id,
                    'code' => $s->code,
                    'staff_name' => $s->staff_name,
                    'staff_category' => $s->staff_category,
                    'shift_type' => $s->shift_type,
                    'service_area' => $s->service_area,
                    'schedule' => "{$s->start_time} - {$s->end_time}",
                ])
                ->values()
                ->all(),
            'metrics' => $metrics,
            'serviceAreas' => $serviceAreas,
            'filters' => [
                'date' => $selectedDate ?? '',
                'shift_type' => $shiftType ?? 'all',
                'category' => $category ?? 'all',
                'service' => $service ?? 'all',
                'search' => $search,
            ],
            'today' => now()->toDateString(),
            'can' => [
                'create' => $user->can('create', StaffShift::class),
                'update' => in_array('staff-shifts.update', $user->permissionSlugs(), true),
                'delete' => in_array('staff-shifts.delete', $user->permissionSlugs(), true),
                'accessNursingCare' => in_array('nursing-care.read', $user->permissionSlugs(), true),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createShift(array $payload): StaffShift
    {
        $sequence = str_pad((string) (StaffShift::withTrashed()->count() + 1), 3, '0', STR_PAD_LEFT);
        $code = 'GRD-'.now()->format('Y').'-'.$sequence;

        while (StaffShift::withTrashed()->where('code', $code)->exists()) {
            $code = 'GRD-'.now()->format('Y').'-'.strtoupper(Str::random(4));
        }

        [$defaultStart, $defaultEnd] = $this->defaultTimesForShiftType((string) $payload['shift_type']);

        $facilitySpaceId = ! empty($payload['facility_space_id']) ? (int) $payload['facility_space_id'] : null;
        if ($facilitySpaceId !== null) {
            $this->availability->assertSpaceCanBeAssigned($facilitySpaceId, field: 'facility_space_id');
        }

        return StaffShift::query()->create([
            'code' => $code,
            'shift_date' => (string) $payload['shift_date'],
            'shift_type' => (string) $payload['shift_type'],
            'start_time' => (string) ($payload['start_time'] ?? $defaultStart),
            'end_time' => (string) ($payload['end_time'] ?? $defaultEnd),
            'service_area' => trim((string) $payload['service_area']),
            'facility_space_id' => $facilitySpaceId,
            'staff_user_id' => $payload['staff_user_id'] ?? null,
            'staff_name' => trim((string) $payload['staff_name']),
            'staff_category' => (string) $payload['staff_category'],
            'role_label' => isset($payload['role_label']) ? trim((string) $payload['role_label']) : null,
            'assigned_beds' => $this->normalizeBeds($payload['assigned_beds'] ?? []),
            'status' => (string) ($payload['status'] ?? 'scheduled'),
            'is_on_call' => (bool) ($payload['is_on_call'] ?? false),
            'handover_notes' => isset($payload['handover_notes'])
                ? RichTextSanitizer::sanitize((string) $payload['handover_notes'])
                : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateShift(StaffShift $shift, array $payload): StaffShift
    {
        $shift->fill([
            'shift_date' => (string) ($payload['shift_date'] ?? $shift->shift_date?->toDateString()),
            'shift_type' => (string) ($payload['shift_type'] ?? $shift->shift_type),
            'start_time' => (string) ($payload['start_time'] ?? $shift->start_time),
            'end_time' => (string) ($payload['end_time'] ?? $shift->end_time),
            'service_area' => isset($payload['service_area']) ? trim((string) $payload['service_area']) : $shift->service_area,
            'staff_name' => isset($payload['staff_name']) ? trim((string) $payload['staff_name']) : $shift->staff_name,
            'staff_category' => (string) ($payload['staff_category'] ?? $shift->staff_category),
            'role_label' => array_key_exists('role_label', $payload) ? trim((string) $payload['role_label']) : $shift->role_label,
            'assigned_beds' => array_key_exists('assigned_beds', $payload) ? $this->normalizeBeds($payload['assigned_beds']) : $shift->assigned_beds,
            'status' => (string) ($payload['status'] ?? $shift->status),
            'is_on_call' => array_key_exists('is_on_call', $payload) ? (bool) $payload['is_on_call'] : $shift->is_on_call,
            'handover_notes' => array_key_exists('handover_notes', $payload)
                ? RichTextSanitizer::sanitize((string) ($payload['handover_notes'] ?? ''))
                : $shift->handover_notes,
        ]);

        if (array_key_exists('facility_space_id', $payload)) {
            $facilitySpaceId = ! empty($payload['facility_space_id']) ? (int) $payload['facility_space_id'] : null;
            if ($facilitySpaceId !== null) {
                $this->availability->assertSpaceCanBeAssigned($facilitySpaceId, field: 'facility_space_id');
            }
            $shift->facility_space_id = $facilitySpaceId;
        }

        $shift->save();

        return $shift->refresh();
    }

    public function updateStatus(StaffShift $shift, string $status): StaffShift
    {
        $shift->status = $status;
        $shift->save();

        return $shift->refresh();
    }

    /**
     * @param  array{handed_over_to_shift_id?: int|null, handover_notes: string, transfer_open_rounds?: bool}  $payload
     */
    public function completeHandover(StaffShift $shift, array $payload): StaffShift
    {
        return DB::transaction(function () use ($shift, $payload): StaffShift {
            $targetShiftId = isset($payload['handed_over_to_shift_id']) && $payload['handed_over_to_shift_id']
                ? (int) $payload['handed_over_to_shift_id']
                : null;
            $transferOpenRounds = (bool) ($payload['transfer_open_rounds'] ?? false);

            $shift->handover_notes = RichTextSanitizer::sanitize((string) $payload['handover_notes']) ?? '';
            $shift->handed_over_to_shift_id = $targetShiftId;
            $shift->handover_at = now();
            $shift->status = $targetShiftId ? 'completed' : 'handover';
            $shift->save();

            // Resolve any open "Preparar Transferencia" alert on this shift
            NursingAlert::query()
                ->where('staff_shift_id', $shift->id)
                ->where('action_type', 'handover')
                ->where('status', 'open')
                ->update([
                    'status' => 'resolved',
                    'resolution_note' => 'Relevo SBAR completado en Guardias Asistenciales.',
                    'resolved_at' => now(),
                ]);

            if ($targetShiftId) {
                $targetShift = StaffShift::query()->find($targetShiftId);
                if ($targetShift && $targetShift->status === 'scheduled') {
                    $targetShift->status = 'active';
                    $targetShift->save();
                }

                if ($transferOpenRounds && $targetShift) {
                    NursingCareRecord::query()
                        ->where('staff_shift_id', $shift->id)
                        ->where('status', '!=', 'completed')
                        ->update(['staff_shift_id' => $targetShift->id]);

                    NursingAlert::query()
                        ->where('staff_shift_id', $shift->id)
                        ->where('status', 'open')
                        ->update(['staff_shift_id' => $targetShift->id]);
                }
            }

            return $shift->refresh();
        });
    }

    public function deleteShift(StaffShift $shift): void
    {
        $shift->delete();
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeShift(StaffShift $shift): array
    {
        $careRecords = $shift->careRecords;
        $openAlerts = $shift->alerts;

        $pendingTasks = 0;
        $totalTasks = 0;

        foreach ($careRecords as $record) {
            $tasks = is_array($record->care_tasks) ? $record->care_tasks : [];
            $totalTasks += count($tasks);
            foreach ($tasks as $task) {
                if (empty($task['completed'])) {
                    $pendingTasks++;
                }
            }
        }

        return [
            'id' => $shift->id,
            'code' => $shift->code,
            'shift_date' => $shift->shift_date?->format('Y-m-d'),
            'shift_type' => $shift->shift_type,
            'shift_type_label' => match ($shift->shift_type) {
                'morning' => 'Turno Mañana',
                'afternoon' => 'Turno Tarde',
                'night' => 'Turno Noche',
                '24h' => 'Guardia 24h',
                default => ucfirst($shift->shift_type),
            },
            'start_time' => $shift->start_time,
            'end_time' => $shift->end_time,
            'service_area' => $shift->service_area,
            'staff_name' => $shift->staff_name,
            'staff_category' => $shift->staff_category,
            'staff_category_label' => match ($shift->staff_category) {
                'doctor' => 'Médico',
                'nurse' => 'Enfermería',
                'assistance' => 'Personal Asistencial',
                default => ucfirst($shift->staff_category),
            },
            'role_label' => $shift->role_label ?? '',
            'assigned_beds' => is_array($shift->assigned_beds) ? $shift->assigned_beds : [],
            'status' => $shift->status,
            'status_label' => match ($shift->status) {
                'scheduled' => 'Programada',
                'active' => 'En guardia',
                'handover' => 'En relevo',
                'completed' => 'Finalizada',
                'absent' => 'Ausencia',
                default => ucfirst($shift->status),
            },
            'is_on_call' => $shift->is_on_call,
            'handover_notes' => $shift->handover_notes ?? '',
            'handed_over_to_shift_id' => $shift->handed_over_to_shift_id,
            'next_shift' => $shift->nextShift ? [
                'id' => $shift->nextShift->id,
                'code' => $shift->nextShift->code,
                'staff_name' => $shift->nextShift->staff_name,
                'shift_type' => $shift->nextShift->shift_type,
                'schedule' => "{$shift->nextShift->start_time} - {$shift->nextShift->end_time}",
            ] : null,
            'handover_at' => $shift->handover_at?->format('d/m/Y h:i A'),
            'nursing_summary' => [
                'rounds_count' => $careRecords->count(),
                'critical_beds_count' => $careRecords->where('is_critical', true)->count(),
                'open_alerts_count' => $openAlerts->count(),
                'pending_tasks_count' => $pendingTasks,
                'total_tasks_count' => $totalTasks,
                'open_alerts_preview' => $openAlerts->take(3)->map(static fn (NursingAlert $a): array => [
                    'id' => $a->id,
                    'bed_or_scope' => $a->bed_or_scope,
                    'title' => $a->title,
                    'severity' => $a->severity,
                ])->values()->all(),
            ],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function defaultTimesForShiftType(string $type): array
    {
        return match ($type) {
            'afternoon' => ['15:00', '23:00'],
            'night' => ['23:00', '07:00'],
            '24h' => ['08:00', '08:00'],
            default => ['07:00', '15:00'],
        };
    }

    /**
     * @return list<string>
     */
    protected function normalizeBeds(mixed $rawBeds): array
    {
        if (is_string($rawBeds)) {
            $rawBeds = array_map('trim', explode(',', $rawBeds));
        }

        if (! is_array($rawBeds)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $item): string => trim((string) $item), $rawBeds),
            static fn (string $bed): bool => $bed !== '',
        ));
    }
}
