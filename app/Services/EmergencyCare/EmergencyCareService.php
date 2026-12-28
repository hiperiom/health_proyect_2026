<?php

namespace App\Services\EmergencyCare;

use App\Contracts\EmergencyCareServiceInterface;
use App\Contracts\MedicalRecordServiceInterface;
use App\Contracts\PatientRegistrationServiceInterface;
use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Enums\EmergencyCareStatus;
use App\Enums\EmergencyEventType;
use App\Enums\EmergencyPatientMode;
use App\Enums\EmergencyTriageLevel;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Http\Resources\EmergencyCare\EmergencyCareResource;
use App\Models\Ambulatory;
use App\Models\Doctor;
use App\Models\EmergencyCare;
use App\Models\MedicalRecord;
use App\Models\Nurse;
use App\Models\User;
use App\Support\MrnGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmergencyCareService implements EmergencyCareServiceInterface
{
    public function __construct(
        protected MedicalRecordServiceInterface $medicalRecordService,
        protected PatientRegistrationServiceInterface $patientRegistrationService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getIndexPayload(array $filters, User $actor): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? 'all'));
        $triageLevel = trim((string) ($filters['triage_level'] ?? 'all'));
        $eventType = trim((string) ($filters['event_type'] ?? 'all'));
        $onlyUnidentified = filter_var($filters['only_unidentified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $perPage = (int) ($filters['per_page'] ?? 15);
        $perPage = max(10, min(50, $perPage));

        $query = EmergencyCare::query()
            ->with([
                'patient.usersProfile',
                'medicalRecord:id,mrn',
                'clinicalEpisode:id,episode_code,status',
                'healthCenter:id,name',
                'ambulatory:id,name',
                'registeredBy:id,name',
                'doctors.user:id,name',
                'doctors.specialties:id,name',
                'nurses.user:id,name',
            ]);

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(event_code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(chief_complaint) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(incident_location, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(unidentified_alias, \'\')) LIKE ?', [$like])
                    ->orWhereHas('patient', function ($patientQ) use ($like): void {
                        $patientQ->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$like])
                            ->orWhereHas('usersProfile', function ($profileQ) use ($like): void {
                                $profileQ->whereRaw('LOWER(dni) LIKE ?', [$like]);
                            });
                    });
            });
        }

        if ($status !== '' && $status !== 'all' && in_array($status, EmergencyCareStatus::values(), true)) {
            $query->where('status', $status);
        }

        if ($triageLevel !== '' && $triageLevel !== 'all' && in_array($triageLevel, EmergencyTriageLevel::values(), true)) {
            $query->where('triage_level', $triageLevel);
        }

        if ($eventType !== '' && $eventType !== 'all' && in_array($eventType, EmergencyEventType::values(), true)) {
            $query->where('event_type', $eventType);
        }

        if ($onlyUnidentified) {
            $query->where('is_unidentified', true);
        }

        $paginator = $query
            ->orderByDesc('arrived_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $paginator->through(
            static fn (EmergencyCare $item): array => (new EmergencyCareResource($item))->resolve()
        );

        $activeStatuses = [
            EmergencyCareStatus::InAttention->value,
            EmergencyCareStatus::Observation->value,
            EmergencyCareStatus::Stabilized->value,
            EmergencyCareStatus::Hospitalized->value,
        ];

        $kpis = [
            'total' => EmergencyCare::query()->count(),
            'inAttention' => EmergencyCare::query()->where('status', EmergencyCareStatus::InAttention->value)->count(),
            'criticalTriage' => EmergencyCare::query()
                ->whereIn('triage_level', [EmergencyTriageLevel::Level1->value, EmergencyTriageLevel::Level2->value])
                ->whereIn('status', $activeStatuses)
                ->count(),
            'unidentifiedPending' => EmergencyCare::query()->where('is_unidentified', true)->count(),
            'todayCount' => EmergencyCare::query()->whereDate('arrived_at', today())->count(),
        ];

        $ambulatories = Ambulatory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'health_center_id'])
            ->map(static fn (Ambulatory $amb): array => [
                'id' => $amb->id,
                'name' => $amb->name,
                'healthCenterId' => $amb->health_center_id,
            ])
            ->values()
            ->all();

        $doctors = Doctor::query()
            ->with(['user:id,name', 'specialties:id,name'])
            ->where('is_active', true)
            ->get()
            ->map(static function (Doctor $doctor): array {
                $prefix = $doctor->professional_prefix?->value;
                $userName = $doctor->user->name;

                return [
                    'id' => $doctor->id,
                    'name' => trim(($prefix ? $prefix.' ' : '').$userName),
                    'specialties' => $doctor->specialties->pluck('name')->values()->all(),
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();

        $nurses = Nurse::query()
            ->with(['user:id,name'])
            ->where('is_active', true)
            ->get()
            ->map(static fn (Nurse $nurse): array => [
                'id' => $nurse->id,
                'name' => $nurse->user->name,
                'serviceArea' => $nurse->service_area?->label(),
                'nursingLevel' => $nurse->nursing_level?->label(),
            ])
            ->sortBy('name')
            ->values()
            ->all();

        return [
            'items' => $paginator,
            'filters' => [
                'search' => $search,
                'status' => $status ?: 'all',
                'triage_level' => $triageLevel ?: 'all',
                'event_type' => $eventType ?: 'all',
                'only_unidentified' => $onlyUnidentified,
                'per_page' => $perPage,
            ],
            'kpis' => $kpis,
            'catalogs' => [
                'eventTypes' => array_map(
                    static fn (EmergencyEventType $case): array => ['value' => $case->value, 'label' => $case->label()],
                    EmergencyEventType::cases(),
                ),
                'triageLevels' => array_map(
                    static fn (EmergencyTriageLevel $case): array => [
                        'value' => $case->value,
                        'label' => $case->label(),
                        'shortLabel' => $case->shortLabel(),
                        'color' => $case->colorToken(),
                    ],
                    EmergencyTriageLevel::cases(),
                ),
                'statuses' => array_map(
                    static fn (EmergencyCareStatus $case): array => [
                        'value' => $case->value,
                        'label' => $case->label(),
                        'isTerminal' => $case->isTerminal(),
                    ],
                    EmergencyCareStatus::cases(),
                ),
                'patientModes' => array_map(
                    static fn (EmergencyPatientMode $case): array => ['value' => $case->value, 'label' => $case->label()],
                    EmergencyPatientMode::cases(),
                ),
                'ambulatories' => $ambulatories,
                'doctors' => $doctors,
                'nurses' => $nurses,
                'availableNacionalities' => array_map(
                    static fn (Nacionality $case): array => ['value' => $case->value, 'label' => $case->label()],
                    Nacionality::cases(),
                ),
                'availableGenders' => array_map(
                    static fn (Gender $case): array => ['value' => $case->value, 'label' => $case->label()],
                    Gender::cases(),
                ),
                'defaultAmbulatoryId' => $actor->active_ambulatory_id,
            ],
        ];
    }

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     dniFormatted: string|null,
     *     phoneMobile: string|null,
     *     mrn: string|null
     * }>
     */
    public function lookupPatients(string $query): array
    {
        $term = trim($query);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%'.mb_strtolower($term).'%';

        $users = User::query()
            ->with(['usersProfile'])
            ->whereHas('roles', static fn ($q) => $q->where('slug', 'paciente'))
            ->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$like])
                    ->orWhereHas('usersProfile', static fn ($pq) => $pq->whereRaw('LOWER(dni) LIKE ?', [$like]));
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'email']);

        $mrnsByUserId = MedicalRecord::query()
            ->whereIn('patient_user_id', $users->pluck('id')->all())
            ->pluck('mrn', 'patient_user_id')
            ->all();

        return array_values($users->map(static function (User $user) use ($mrnsByUserId): array {
            $profile = $user->usersProfile->first();
            $dniFormatted = $profile !== null && filled($profile->dni)
                ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
                : null;
            $mrn = $mrnsByUserId[$user->id] ?? null;

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => (string) ($user->email ?? ''),
                'dniFormatted' => $dniFormatted,
                'phoneMobile' => $profile?->phone_mobile,
                'mrn' => is_string($mrn) ? $mrn : null,
            ];
        })->all());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function store(array $payload, User $actor): EmergencyCare
    {
        return DB::transaction(function () use ($payload, $actor): EmergencyCare {
            $mode = EmergencyPatientMode::from((string) $payload['patient_mode']);
            $patientUserId = null;
            $isUnidentified = false;
            $unidentifiedAlias = null;
            $unidentifiedNotes = null;

            if ($mode === EmergencyPatientMode::Existing) {
                $patientUserId = (int) $payload['patient_user_id'];
            } elseif ($mode === EmergencyPatientMode::QuickRegister) {
                $patientUser = $this->patientRegistrationService->registerPatient([
                    'first_name' => $payload['quick_first_name'],
                    'last_name' => $payload['quick_last_name'],
                    'nacionality' => $payload['quick_nacionality'] ?? 'V',
                    'dni' => $payload['quick_dni'],
                    'email' => $payload['quick_email'],
                    'birth_date' => $payload['quick_birth_date'],
                    'gender' => $payload['quick_gender'],
                    'phone_mobile' => $payload['quick_phone_mobile'],
                ], $actor, requireCompleteProfile: true);

                $patientUserId = $patientUser->id;
            } else {
                $isUnidentified = true;
                $unidentifiedAlias = trim((string) ($payload['unidentified_alias'] ?? '')) ?: 'Paciente NN sin identificar';
                $unidentifiedNotes = $this->nullableTrim($payload['unidentified_notes'] ?? null);
            }

            $ambulatoryId = isset($payload['ambulatory_id']) && $payload['ambulatory_id'] !== ''
                ? (int) $payload['ambulatory_id']
                : $actor->active_ambulatory_id;

            $healthCenterId = $actor->active_health_center_id;
            if ($ambulatoryId !== null) {
                $resolvedCenterId = Ambulatory::query()->whereKey($ambulatoryId)->value('health_center_id');
                if ($resolvedCenterId !== null) {
                    $healthCenterId = (int) $resolvedCenterId;
                }
            }

            $status = EmergencyCareStatus::from((string) ($payload['status'] ?? EmergencyCareStatus::InAttention->value));
            $arrivedAt = ! empty($payload['arrived_at'])
                ? Carbon::parse((string) $payload['arrived_at'])
                : now();

            $doctorIds = $this->normalizeIds($payload['doctor_ids'] ?? []);
            $nurseIds = $this->normalizeIds($payload['nurse_ids'] ?? []);

            $emergencyCare = EmergencyCare::query()->create([
                'event_code' => $this->generateEventCode(),
                'patient_user_id' => $patientUserId,
                'is_unidentified' => $isUnidentified,
                'unidentified_alias' => $unidentifiedAlias,
                'unidentified_notes' => $unidentifiedNotes,
                'health_center_id' => $healthCenterId,
                'ambulatory_id' => $ambulatoryId,
                'event_type' => EmergencyEventType::from((string) $payload['event_type']),
                'triage_level' => EmergencyTriageLevel::from((string) $payload['triage_level']),
                'status' => $status,
                'arrived_at' => $arrivedAt,
                'discharged_at' => $status->isTerminal() ? now() : null,
                'incident_location' => $this->nullableTrim($payload['incident_location'] ?? null),
                'chief_complaint' => trim((string) $payload['chief_complaint']),
                'initial_vitals' => $this->sanitizeVitals($payload['initial_vitals'] ?? null),
                'procedures_applied' => $this->nullableTrim($payload['procedures_applied'] ?? null),
                'clinical_notes' => $this->nullableTrim($payload['clinical_notes'] ?? null),
                'outcome_notes' => $this->nullableTrim($payload['outcome_notes'] ?? null),
                'registered_by_user_id' => $actor->id,
            ]);

            $emergencyCare->doctors()->sync($doctorIds);
            $emergencyCare->nurses()->sync($nurseIds);

            if ($patientUserId !== null) {
                $this->attachEmergencyClinicalEpisode(
                    emergencyCare: $emergencyCare,
                    patientUserId: $patientUserId,
                    actor: $actor,
                    primaryDoctorId: $doctorIds[0] ?? null,
                );
            }

            return $emergencyCare->load([
                'patient.usersProfile',
                'medicalRecord',
                'clinicalEpisode',
                'ambulatory',
                'healthCenter',
                'doctors.user',
                'doctors.specialties',
                'nurses.user',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(EmergencyCare $emergencyCare, array $payload, User $actor): EmergencyCare
    {
        return DB::transaction(function () use ($emergencyCare, $payload): EmergencyCare {
            $newStatus = EmergencyCareStatus::from((string) $payload['status']);
            $dischargedAt = $emergencyCare->discharged_at;

            if ($newStatus->isTerminal() && $dischargedAt === null) {
                $dischargedAt = now();
            } elseif (! $newStatus->isTerminal()) {
                $dischargedAt = null;
            }

            $ambulatoryId = array_key_exists('ambulatory_id', $payload)
                ? ($payload['ambulatory_id'] !== null && $payload['ambulatory_id'] !== '' ? (int) $payload['ambulatory_id'] : null)
                : $emergencyCare->ambulatory_id;

            $healthCenterId = $emergencyCare->health_center_id;
            if ($ambulatoryId !== null && $ambulatoryId !== $emergencyCare->ambulatory_id) {
                $resolvedCenterId = Ambulatory::query()->whereKey($ambulatoryId)->value('health_center_id');
                if ($resolvedCenterId !== null) {
                    $healthCenterId = (int) $resolvedCenterId;
                }
            }

            $doctorIds = $this->normalizeIds($payload['doctor_ids'] ?? []);
            $nurseIds = $this->normalizeIds($payload['nurse_ids'] ?? []);

            $emergencyCare->fill([
                'health_center_id' => $healthCenterId,
                'ambulatory_id' => $ambulatoryId,
                'event_type' => EmergencyEventType::from((string) $payload['event_type']),
                'triage_level' => EmergencyTriageLevel::from((string) $payload['triage_level']),
                'status' => $newStatus,
                'arrived_at' => ! empty($payload['arrived_at'])
                    ? Carbon::parse((string) $payload['arrived_at'])
                    : $emergencyCare->arrived_at,
                'discharged_at' => $dischargedAt,
                'incident_location' => array_key_exists('incident_location', $payload)
                    ? $this->nullableTrim($payload['incident_location'])
                    : $emergencyCare->incident_location,
                'chief_complaint' => trim((string) $payload['chief_complaint']),
                'initial_vitals' => array_key_exists('initial_vitals', $payload)
                    ? $this->sanitizeVitals($payload['initial_vitals'])
                    : $emergencyCare->initial_vitals,
                'procedures_applied' => array_key_exists('procedures_applied', $payload)
                    ? $this->nullableTrim($payload['procedures_applied'])
                    : $emergencyCare->procedures_applied,
                'clinical_notes' => array_key_exists('clinical_notes', $payload)
                    ? $this->nullableTrim($payload['clinical_notes'])
                    : $emergencyCare->clinical_notes,
                'outcome_notes' => array_key_exists('outcome_notes', $payload)
                    ? $this->nullableTrim($payload['outcome_notes'])
                    : $emergencyCare->outcome_notes,
                'unidentified_alias' => $emergencyCare->is_unidentified && array_key_exists('unidentified_alias', $payload)
                    ? ($this->nullableTrim($payload['unidentified_alias']) ?? $emergencyCare->unidentified_alias)
                    : $emergencyCare->unidentified_alias,
                'unidentified_notes' => $emergencyCare->is_unidentified && array_key_exists('unidentified_notes', $payload)
                    ? $this->nullableTrim($payload['unidentified_notes'])
                    : $emergencyCare->unidentified_notes,
            ]);

            $emergencyCare->save();
            $emergencyCare->doctors()->sync($doctorIds);
            $emergencyCare->nurses()->sync($nurseIds);

            $episode = $emergencyCare->clinicalEpisode()->first();

            if ($episode !== null) {
                $targetEpisodeStatus = $newStatus->toClinicalEpisodeStatus();
                $this->medicalRecordService->updateEpisodeStatus($episode, [
                    'status' => $targetEpisodeStatus->value,
                    'discharge_summary' => $emergencyCare->outcome_notes ?? $episode->discharge_summary,
                ]);
            }

            return $emergencyCare->load([
                'patient.usersProfile',
                'medicalRecord',
                'clinicalEpisode',
                'ambulatory',
                'healthCenter',
                'doctors.user',
                'doctors.specialties',
                'nurses.user',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function linkPatient(EmergencyCare $emergencyCare, array $payload, User $actor): EmergencyCare
    {
        if (! $emergencyCare->is_unidentified && $emergencyCare->patient_user_id !== null) {
            throw ValidationException::withMessages([
                'patient_mode' => 'Esta atención de emergencia ya tiene un paciente identificado vinculado.',
            ]);
        }

        return DB::transaction(function () use ($emergencyCare, $payload, $actor): EmergencyCare {
            $mode = EmergencyPatientMode::from((string) $payload['patient_mode']);

            if ($mode === EmergencyPatientMode::Existing) {
                $patientUserId = (int) $payload['patient_user_id'];
            } elseif ($mode === EmergencyPatientMode::QuickRegister) {
                $patientUser = $this->patientRegistrationService->registerPatient([
                    'first_name' => $payload['quick_first_name'],
                    'last_name' => $payload['quick_last_name'],
                    'nacionality' => $payload['quick_nacionality'] ?? 'V',
                    'dni' => $payload['quick_dni'],
                    'email' => $payload['quick_email'],
                    'birth_date' => $payload['quick_birth_date'],
                    'gender' => $payload['quick_gender'],
                    'phone_mobile' => $payload['quick_phone_mobile'],
                ], $actor, requireCompleteProfile: true);

                $patientUserId = $patientUser->id;
            } else {
                throw ValidationException::withMessages([
                    'patient_mode' => 'Selecciona un paciente registrado o utiliza el registro rápido.',
                ]);
            }

            $emergencyCare->forceFill([
                'patient_user_id' => $patientUserId,
                'is_unidentified' => false,
            ])->save();

            if ($emergencyCare->clinical_episode_id === null) {
                $primaryDoctorId = $emergencyCare->doctors()->value('doctors.id');

                $this->attachEmergencyClinicalEpisode(
                    emergencyCare: $emergencyCare,
                    patientUserId: $patientUserId,
                    actor: $actor,
                    primaryDoctorId: $primaryDoctorId !== null ? (int) $primaryDoctorId : null,
                );
            }

            return $emergencyCare->load([
                'patient.usersProfile',
                'medicalRecord',
                'clinicalEpisode',
                'ambulatory',
                'healthCenter',
                'doctors.user',
                'doctors.specialties',
                'nurses.user',
            ]);
        });
    }

    public function destroy(EmergencyCare $emergencyCare): void
    {
        $emergencyCare->delete();
    }

    private function attachEmergencyClinicalEpisode(
        EmergencyCare $emergencyCare,
        int $patientUserId,
        User $actor,
        ?int $primaryDoctorId,
    ): void {
        $medicalRecord = MedicalRecord::query()
            ->where('patient_user_id', $patientUserId)
            ->first();

        if ($medicalRecord === null) {
            $medicalRecord = MedicalRecord::query()->create([
                'mrn' => MrnGenerator::generate(),
                'fhir_uuid' => MrnGenerator::generateFhirUuid(),
                'patient_user_id' => $patientUserId,
                'status' => 'active',
                'opened_by_user_id' => $actor->id,
                'opened_at' => now(),
            ]);
        }

        $episode = $this->medicalRecordService->storeEpisode($medicalRecord, $actor, [
            'episode_type' => ClinicalEpisodeType::Emergency->value,
            'triage_level' => $emergencyCare->triage_level->value,
            'ambulatory_id' => $emergencyCare->ambulatory_id,
            'attending_doctor_id' => $primaryDoctorId,
            'chief_complaint' => Str::limit($emergencyCare->chief_complaint, 255, ''),
            'subjective' => $emergencyCare->incident_location !== null
                ? 'Evento: '.$emergencyCare->event_type->label().' — Ubicación: '.$emergencyCare->incident_location
                : 'Evento: '.$emergencyCare->event_type->label(),
            'objective' => $emergencyCare->clinical_notes,
            'plan' => $emergencyCare->procedures_applied,
            'vitals' => $emergencyCare->initial_vitals,
        ]);

        if ($emergencyCare->status !== EmergencyCareStatus::InAttention) {
            $mappedStatus = $emergencyCare->status->toClinicalEpisodeStatus();

            if ($mappedStatus !== ClinicalEpisodeStatus::Open) {
                $this->medicalRecordService->updateEpisodeStatus($episode, [
                    'status' => $mappedStatus->value,
                    'discharge_summary' => $emergencyCare->outcome_notes,
                ]);
            }
        }

        $emergencyCare->forceFill([
            'medical_record_id' => $medicalRecord->id,
            'clinical_episode_id' => $episode->id,
        ])->save();
    }

    private function generateEventCode(): string
    {
        $prefix = 'EMG-'.now()->format('Ymd').'-';

        do {
            $code = $prefix.strtoupper(Str::random(4));
        } while (EmergencyCare::query()->where('event_code', $code)->exists());

        return $code;
    }

    /**
     * @return list<int>
     */
    private function normalizeIds(mixed $ids): array
    {
        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $ids),
            static fn (int $id): bool => $id > 0,
        )));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function sanitizeVitals(mixed $vitals): ?array
    {
        if (! is_array($vitals)) {
            return null;
        }

        $allowed = ['blood_pressure', 'heart_rate', 'respiratory_rate', 'temperature', 'spo2', 'glucose'];
        $clean = [];

        foreach ($allowed as $key) {
            if (! array_key_exists($key, $vitals)) {
                continue;
            }

            $value = $vitals[$key];

            if ($value === null || $value === '') {
                continue;
            }

            $clean[$key] = is_string($value) ? trim($value) : $value;
        }

        return $clean === [] ? null : $clean;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
