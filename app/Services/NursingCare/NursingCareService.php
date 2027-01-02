<?php

namespace App\Services\NursingCare;

use App\Actions\MedicalRecord\EnsurePatientMedicalRecordAction;
use App\Contracts\ClinicalEventServiceInterface;
use App\Contracts\NursingCareServiceInterface;
use App\Enums\ClinicalNoteType;
use App\Models\MedicalRecord;
use App\Models\NursingAlert;
use App\Models\NursingCareRecord;
use App\Models\NursingInventoryItem;
use App\Models\StaffShift;
use App\Models\User;
use App\Support\RichTextSanitizer;
use Illuminate\Support\Str;

class NursingCareService implements NursingCareServiceInterface
{
    public function __construct(
        protected EnsurePatientMedicalRecordAction $ensurePatientMedicalRecord,
        protected ClinicalEventServiceInterface $clinicalEventService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getCareWorkspace(User $user, ?int $shiftId = null, ?string $search = null): array
    {
        $nursingShifts = StaffShift::query()
            ->where('staff_category', 'nurse')
            ->with('nextShift:id,code,staff_name,shift_type,start_time,end_time')
            ->orderByRaw("CASE status WHEN 'active' THEN 1 WHEN 'handover' THEN 2 WHEN 'scheduled' THEN 3 ELSE 4 END")
            ->orderByDesc('shift_date')
            ->orderBy('id')
            ->get();

        $activeShift = null;
        if ($shiftId !== null) {
            $activeShift = StaffShift::query()
                ->with('nextShift:id,code,staff_name,shift_type,start_time,end_time')
                ->find($shiftId);
        }

        if (! $activeShift) {
            $activeShift = $nursingShifts->first()
                ?? StaffShift::query()->orderByRaw("CASE status WHEN 'active' THEN 1 ELSE 2 END")->first();
        }

        $recordsQuery = NursingCareRecord::query()
            ->with('medicalRecord:id,mrn')
            ->when($activeShift, fn ($q) => $q->where('staff_shift_id', $activeShift->id))
            ->orderBy('round_time')
            ->orderBy('bed_code');

        $searchTerm = trim((string) ($search ?? ''));
        if ($searchTerm !== '') {
            $like = '%'.mb_strtolower($searchTerm).'%';
            $recordsQuery->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(patient_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(bed_code) LIKE ?', [$like]);
            });
        }

        $careRecords = $recordsQuery->get();

        $alerts = NursingAlert::query()
            ->when($activeShift, fn ($q) => $q->where('staff_shift_id', $activeShift->id))
            ->orderByRaw("CASE status WHEN 'open' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE severity WHEN 'alert' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->get();

        $inventoryItems = NursingInventoryItem::query()
            ->orderBy('cart_name')
            ->orderBy('item_name')
            ->get();

        // Find concatenated multidisciplinary team on duty (Doctor + Assistance staff) for the same service area & date
        $teamOnDuty = [];
        if ($activeShift) {
            $teamOnDuty = StaffShift::query()
                ->where('id', '!=', $activeShift->id)
                ->where('service_area', $activeShift->service_area)
                ->whereIn('status', ['active', 'scheduled', 'handover'])
                ->orderByRaw("CASE staff_category WHEN 'doctor' THEN 1 WHEN 'assistance' THEN 2 ELSE 3 END")
                ->limit(6)
                ->get()
                ->map(static fn (StaffShift $member): array => [
                    'id' => $member->id,
                    'code' => $member->code,
                    'staff_name' => $member->staff_name,
                    'staff_category' => $member->staff_category,
                    'staff_category_label' => match ($member->staff_category) {
                        'doctor' => 'Médico de Guardia',
                        'assistance' => 'Apoyo Asistencial',
                        default => 'Enfermería',
                    },
                    'role_label' => $member->role_label ?? '',
                    'shift_type' => $member->shift_type,
                    'schedule' => "{$member->start_time} - {$member->end_time}",
                    'status' => $member->status,
                    'is_on_call' => $member->is_on_call,
                ])
                ->values()
                ->all();
        }

        $serializedRecords = $careRecords->map(fn (NursingCareRecord $record): array => $this->serializeCareRecord($record))->values()->all();

        $criticalBeds = array_values(array_filter(
            $serializedRecords,
            static fn (array $record): bool => (bool) $record['is_critical'],
        ));

        return [
            'activeShift' => $activeShift ? $this->serializeShiftHeader($activeShift) : null,
            'nursingShifts' => $nursingShifts->map(fn (StaffShift $s): array => $this->serializeShiftHeader($s))->values()->all(),
            'teamOnDuty' => $teamOnDuty,
            'careRecords' => $serializedRecords,
            'criticalBeds' => $criticalBeds,
            'alerts' => $alerts->map(static fn (NursingAlert $alert): array => [
                'id' => $alert->id,
                'staff_shift_id' => $alert->staff_shift_id,
                'nursing_care_record_id' => $alert->nursing_care_record_id,
                'bed_or_scope' => $alert->bed_or_scope,
                'title' => $alert->title,
                'severity' => $alert->severity,
                'action_label' => $alert->action_label,
                'action_type' => $alert->action_type,
                'status' => $alert->status,
                'resolution_note' => $alert->resolution_note,
                'resolved_at' => $alert->resolved_at?->format('h:i A'),
            ])->values()->all(),
            'inventoryItems' => $inventoryItems->map(static fn (NursingInventoryItem $item): array => [
                'id' => $item->id,
                'cart_name' => $item->cart_name,
                'item_name' => $item->item_name,
                'unit' => $item->unit,
                'quantity' => $item->quantity,
                'min_threshold' => $item->min_threshold,
                'restock_status' => $item->restock_status,
                'requested_by' => $item->requested_by,
                'requested_at' => $item->requested_at?->format('h:i A'),
            ])->values()->all(),
            'search' => $searchTerm,
            'can' => [
                'create' => in_array('nursing-care.create', $user->permissionSlugs(), true),
                'update' => in_array('nursing-care.update', $user->permissionSlugs(), true),
                'delete' => in_array('nursing-care.delete', $user->permissionSlugs(), true),
                'accessStaffShifts' => in_array('staff-shifts.read', $user->permissionSlugs(), true),
                'manageHandover' => in_array('staff-shifts.update', $user->permissionSlugs(), true),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createCareRecord(array $payload): NursingCareRecord
    {
        $patientName = trim((string) $payload['patient_name']);
        $rawTasks = is_array($payload['care_tasks'] ?? null) ? $payload['care_tasks'] : [];

        $tasks = [];
        foreach ($rawTasks as $label) {
            $clean = trim((string) $label);
            if ($clean === '') {
                continue;
            }
            $tasks[] = [
                'id' => 't-'.Str::uuid()->toString(),
                'label' => $clean,
                'completed' => false,
                'completed_at' => null,
            ];
        }

        if ($tasks === []) {
            $tasks = [
                ['id' => 't-'.Str::uuid()->toString(), 'label' => 'Constantes vitales', 'completed' => false, 'completed_at' => null],
            ];
        }

        $acuity = (string) ($payload['acuity_level'] ?? 'stable');

        $medicalRecordId = isset($payload['medical_record_id']) && $payload['medical_record_id'] !== ''
            ? (int) $payload['medical_record_id']
            : null;
        if ($medicalRecordId === null && ! empty($payload['patient_user_id'])) {
            $medicalRecordId = $this->ensurePatientMedicalRecord
                ->execute((int) $payload['patient_user_id'])
                ->id;
        }
        $clinicalEpisodeId = isset($payload['clinical_episode_id']) && $payload['clinical_episode_id'] !== ''
            ? (int) $payload['clinical_episode_id']
            : null;

        return NursingCareRecord::query()->create([
            'staff_shift_id' => (int) $payload['staff_shift_id'],
            'medical_record_id' => $medicalRecordId,
            'clinical_episode_id' => $clinicalEpisodeId,
            'round_time' => (string) $payload['round_time'],
            'patient_name' => $patientName,
            'bed_code' => trim((string) $payload['bed_code']),
            'patient_initials' => $this->extractInitials($patientName),
            'acuity_level' => $acuity,
            'care_tasks' => $tasks,
            'vitals' => [
                'bp' => (string) ($payload['bp'] ?? '120/80'),
                'hr' => (int) ($payload['hr'] ?? 76),
                'temp' => (float) ($payload['temp'] ?? 36.6),
                'spo2' => (int) ($payload['spo2'] ?? 98),
                'glucose' => isset($payload['glucose']) && $payload['glucose'] !== null ? (int) $payload['glucose'] : 100,
                'ketones' => (string) ($payload['ketones'] ?? 'Neg'),
                'insulin' => (string) ($payload['insulin'] ?? 'No aplica'),
                'updated_at' => now()->format('h:i A'),
            ],
            'medication_log' => [],
            'evolution_notes' => [],
            'is_critical' => $acuity === 'critical' || (bool) ($payload['is_critical'] ?? false),
            'status' => 'in_progress',
        ]);
    }

    public function toggleTask(NursingCareRecord $record, string $taskId): NursingCareRecord
    {
        $tasks = is_array($record->care_tasks) ? $record->care_tasks : [];
        $completedCount = 0;

        foreach ($tasks as &$task) {
            if ((string) ($task['id'] ?? '') === $taskId) {
                $nextState = empty($task['completed']);
                $task['completed'] = $nextState;
                $task['completed_at'] = $nextState ? now()->format('h:i A') : null;
            }
            if (! empty($task['completed'])) {
                $completedCount++;
            }
        }
        unset($task);

        $record->care_tasks = $tasks;
        $record->status = count($tasks) > 0 && $completedCount === count($tasks)
            ? 'completed'
            : ($completedCount > 0 ? 'in_progress' : 'pending');
        $record->save();

        return $record->refresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateVitals(NursingCareRecord $record, User $actor, array $payload): NursingCareRecord
    {
        $bp = trim((string) $payload['bp']);
        $hr = (int) $payload['hr'];
        $temp = round((float) $payload['temp'], 1);
        $spo2 = isset($payload['spo2']) ? (int) $payload['spo2'] : 98;
        $glucose = isset($payload['glucose']) && $payload['glucose'] !== null && $payload['glucose'] !== ''
            ? (int) $payload['glucose']
            : null;
        $ketones = trim((string) ($payload['ketones'] ?? 'Neg'));
        $insulin = trim((string) ($payload['insulin'] ?? 'No aplica'));

        $record->vitals = [
            'bp' => $bp,
            'hr' => $hr,
            'temp' => $temp,
            'spo2' => $spo2,
            'glucose' => $glucose,
            'ketones' => $ketones,
            'insulin' => $insulin,
            'updated_at' => now()->format('h:i A'),
            'recorded_by' => $actor->name,
        ];

        $systolic = 0;
        $diastolic = 0;
        if (preg_match('/^(\d{2,3})\s*\/\s*(\d{2,3})?/', $bp, $matches)) {
            $systolic = (int) $matches[1];
            $diastolic = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : 0;
        }

        $isCritical = $systolic >= 140 || $hr >= 100 || $temp >= 37.8 || $spo2 <= 93 || ($glucose !== null && $glucose >= 180);
        $record->is_critical = $isCritical;
        $record->acuity_level = $isCritical ? 'critical' : 'stable';
        $record->save();

        // Sync signed vital signs into the longitudinal EHR when linked to a MedicalRecord
        if ($record->medical_record_id !== null) {
            $medicalRecord = $record->medicalRecord()->first();
            if ($medicalRecord instanceof MedicalRecord) {
                $this->clinicalEventService->storeVitalSigns($medicalRecord, $actor, [
                    'clinical_episode_id' => $record->clinical_episode_id,
                    'systolic_bp' => $systolic > 0 ? $systolic : null,
                    'diastolic_bp' => $diastolic > 0 ? $diastolic : null,
                    'heart_rate' => $hr > 0 ? $hr : null,
                    'temperature_c' => $temp > 0 ? $temp : null,
                    'spo2' => $spo2 > 0 ? $spo2 : null,
                    'glucose_mg_dl' => $glucose,
                    'notes' => "Ronda de enfermería · {$record->bed_code}",
                ]);
            }
        }

        // Automatically raise a clinical alert if abnormal threshold is crossed and no identical open alert exists
        if ($glucose !== null && $glucose >= 180) {
            $this->ensureOpenAlert(
                $record,
                "Glucemia Alta ({$glucose} mg/dL)",
                'alert',
                'Informar Médico',
                'notify_doctor',
            );
        } elseif ($systolic >= 140 || $hr >= 100 || $temp >= 37.8) {
            $this->ensureOpenAlert(
                $record,
                "Constantes alteradas (PA {$bp} · FC {$hr} · {$temp} °C)",
                'alert',
                'Revisar ahora',
                'review',
            );
        }

        return $record->refresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function administerMedication(NursingCareRecord $record, User $actor, array $payload): NursingCareRecord
    {
        $log = is_array($record->medication_log) ? $record->medication_log : [];
        $drug = trim((string) $payload['drug']);

        array_unshift($log, [
            'id' => 'med-'.Str::uuid()->toString(),
            'drug' => $drug,
            'dose' => trim((string) $payload['dose']),
            'route' => trim((string) $payload['route']),
            'notes' => trim((string) ($payload['notes'] ?? '')),
            'administered_at' => now()->format('h:i A'),
            'by' => $actor->name,
        ]);

        $record->medication_log = $log;
        $record->save();

        // Sync MAR administration entry into the longitudinal EHR when linked
        if ($record->medical_record_id !== null) {
            $medicalRecord = $record->medicalRecord()->first();
            if ($medicalRecord instanceof MedicalRecord) {
                $dose = trim((string) $payload['dose']);
                $route = trim((string) $payload['route']);
                $notes = trim((string) ($payload['notes'] ?? ''));

                $this->clinicalEventService->storeClinicalNote($medicalRecord, $actor, [
                    'note_type' => ClinicalNoteType::MedicationAdministration->value,
                    'clinical_episode_id' => $record->clinical_episode_id,
                    'title' => Str::limit("MAR · {$drug} ({$dose})", 191, ''),
                    'objective' => trim("Administración de {$drug}, dosis {$dose}, vía {$route} ({$record->bed_code}).".($notes !== '' ? " Observaciones: {$notes}" : '')),
                    'structured_payload' => [
                        'drug' => $drug,
                        'dose' => $dose,
                        'route' => $route,
                        'bed_code' => $record->bed_code,
                        'notes' => $notes !== '' ? $notes : null,
                    ],
                    'sign_now' => true,
                ]);
            }
        }

        // Decrement matching inventory item if inventory_item_id was provided
        if (! empty($payload['inventory_item_id'])) {
            $item = NursingInventoryItem::query()->find((int) $payload['inventory_item_id']);
            if ($item && $item->quantity > 0) {
                $item->quantity -= 1;
                if ($item->quantity <= $item->min_threshold && $item->restock_status === 'ok') {
                    $item->restock_status = 'waiting';
                }
                $item->save();
            }
        }

        return $record->refresh();
    }

    public function addEvolutionNote(NursingCareRecord $record, User $actor, string $note): NursingCareRecord
    {
        $sanitized = RichTextSanitizer::sanitize($note) ?? '';
        $notes = is_array($record->evolution_notes) ? $record->evolution_notes : [];
        array_unshift($notes, [
            'id' => 'ev-'.Str::uuid()->toString(),
            'note' => $sanitized,
            'created_at' => now()->format('d/m h:i A'),
            'author' => $actor->name,
        ]);

        $record->evolution_notes = $notes;
        $record->save();

        // Sync nursing evolution note into the longitudinal EHR when linked
        if ($record->medical_record_id !== null && trim($sanitized) !== '') {
            $medicalRecord = $record->medicalRecord()->first();
            if ($medicalRecord instanceof MedicalRecord) {
                $this->clinicalEventService->storeClinicalNote($medicalRecord, $actor, [
                    'note_type' => ClinicalNoteType::NursingNote->value,
                    'clinical_episode_id' => $record->clinical_episode_id,
                    'title' => "Nota de Enfermería · {$record->bed_code}",
                    'objective' => $sanitized,
                    'sign_now' => true,
                ]);
            }
        }

        return $record->refresh();
    }

    public function resolveAlert(NursingAlert $alert, User $actor, ?string $resolutionNote = null): NursingAlert
    {
        $alert->status = 'resolved';
        $alert->resolution_note = trim((string) ($resolutionNote ?: "Atendido por {$actor->name}"));
        $alert->resolved_at = now();
        $alert->save();

        return $alert->refresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function requestInventoryRestock(User $actor, array $payload): NursingInventoryItem
    {
        if (! empty($payload['inventory_item_id'])) {
            $item = NursingInventoryItem::query()->findOrFail((int) $payload['inventory_item_id']);
            $item->restock_status = 'requested';
            $item->requested_by = $actor->name;
            $item->requested_at = now();
            $item->save();

            return $item->refresh();
        }

        return NursingInventoryItem::query()->create([
            'cart_name' => trim((string) ($payload['cart_name'] ?? 'Carro A')),
            'item_name' => trim((string) $payload['item_name']),
            'unit' => trim((string) ($payload['unit'] ?? 'unidades')),
            'quantity' => (int) ($payload['quantity'] ?? 0),
            'min_threshold' => (int) ($payload['min_threshold'] ?? 5),
            'restock_status' => 'requested',
            'requested_by' => $actor->name,
            'requested_at' => now(),
        ]);
    }

    public function deleteCareRecord(NursingCareRecord $record): void
    {
        $record->delete();
    }

    protected function ensureOpenAlert(
        NursingCareRecord $record,
        string $title,
        string $severity,
        string $actionLabel,
        string $actionType,
    ): void {
        $exists = NursingAlert::query()
            ->where('staff_shift_id', $record->staff_shift_id)
            ->where('nursing_care_record_id', $record->id)
            ->where('action_type', $actionType)
            ->where('status', 'open')
            ->exists();

        if ($exists) {
            return;
        }

        NursingAlert::query()->create([
            'staff_shift_id' => $record->staff_shift_id,
            'nursing_care_record_id' => $record->id,
            'bed_or_scope' => $record->bed_code,
            'title' => $title,
            'severity' => $severity,
            'action_label' => $actionLabel,
            'action_type' => $actionType,
            'status' => 'open',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeShiftHeader(StaffShift $shift): array
    {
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
            'role_label' => $shift->role_label ?? '',
            'assigned_beds' => is_array($shift->assigned_beds) ? $shift->assigned_beds : [],
            'status' => $shift->status,
            'handover_notes' => $shift->handover_notes ?? '',
            'next_shift' => $shift->nextShift ? [
                'id' => $shift->nextShift->id,
                'code' => $shift->nextShift->code,
                'staff_name' => $shift->nextShift->staff_name,
                'shift_type' => $shift->nextShift->shift_type,
                'schedule' => "{$shift->nextShift->start_time} - {$shift->nextShift->end_time}",
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeCareRecord(NursingCareRecord $record): array
    {
        $tasks = is_array($record->care_tasks) ? $record->care_tasks : [];
        $completedCount = count(array_filter($tasks, static fn (array $t): bool => ! empty($t['completed'])));

        return [
            'id' => $record->id,
            'staff_shift_id' => $record->staff_shift_id,
            'medical_record_id' => $record->medical_record_id,
            'clinical_episode_id' => $record->clinical_episode_id,
            'mrn' => $record->relationLoaded('medicalRecord') ? $record->medicalRecord?->mrn : null,
            'round_time' => $record->round_time,
            'patient_name' => $record->patient_name,
            'bed_code' => $record->bed_code,
            'patient_initials' => $record->patient_initials,
            'acuity_level' => $record->acuity_level,
            'care_tasks' => $tasks,
            'completed_tasks' => $completedCount,
            'total_tasks' => count($tasks),
            'vitals' => is_array($record->vitals) ? $record->vitals : [],
            'medication_log' => is_array($record->medication_log) ? $record->medication_log : [],
            'evolution_notes' => is_array($record->evolution_notes) ? $record->evolution_notes : [],
            'is_critical' => $record->is_critical,
            'status' => $record->status,
        ];
    }

    protected function extractInitials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials !== '' ? $initials : 'PX';
    }
}
