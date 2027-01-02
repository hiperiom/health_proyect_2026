<?php

namespace App\Services\MedicalRecord;

use App\Actions\MedicalRecord\EnsurePatientMedicalRecordAction;
use App\Actions\MedicalRecord\ProvisionAppointmentEncounterAction;
use App\Contracts\AppointmentNotificationServiceInterface;
use App\Contracts\MedicalRecordServiceInterface;
use App\Enums\AppointmentNotificationEvent;
use App\Enums\ClinicalActivityType;
use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Enums\UserStatus;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\ClinicalActivity;
use App\Models\ClinicalEpisode;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\MedicalSpecialty;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Support\MrnGenerator;
use App\Support\RichTextSanitizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MedicalRecordService implements MedicalRecordServiceInterface
{
    public function __construct(
        protected AppointmentNotificationServiceInterface $appointmentNotifications,
        protected EnsurePatientMedicalRecordAction $ensurePatientMedicalRecord,
        protected ProvisionAppointmentEncounterAction $provisionAppointmentEncounter,
    ) {}

    /**
     * @param  array{search?: string|null, status?: string|null, per_page?: int}  $filters
     * @return LengthAwarePaginator<int, MedicalRecord>
     */
    public function paginateRecords(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $perPage = max(5, min(50, (int) ($filters['per_page'] ?? 10)));

        return MedicalRecord::query()
            ->with(['patient.usersProfile', 'openedBy:id,name'])
            ->withCount([
                'episodes',
                'episodes as open_episodes_count' => fn (Builder $q): Builder => $q->whereIn('status', [
                    ClinicalEpisodeStatus::Open->value,
                    ClinicalEpisodeStatus::InFollowup->value,
                    ClinicalEpisodeStatus::Referred->value,
                ]),
                'episodes as emergency_episodes_count' => fn (Builder $q): Builder => $q->where('episode_type', ClinicalEpisodeType::Emergency->value),
                'activities',
            ])
            ->when($status !== '' && $status !== 'all', fn (Builder $q): Builder => $q->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $query->where(function (Builder $sub) use ($like): void {
                    $sub->whereRaw('LOWER(mrn) LIKE ?', [$like])
                        ->orWhereHas('patient', function (Builder $patientQuery) use ($like): void {
                            $patientQuery->whereRaw('LOWER(name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                                ->orWhereHas('usersProfile', function (Builder $profileQuery) use ($like): void {
                                    $profileQuery->whereRaw('LOWER(dni) LIKE ?', [$like])
                                        ->orWhereRaw('LOWER(first_name) LIKE ?', [$like])
                                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$like]);
                                });
                        });
                });
            })
            ->latest('opened_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array{totalRecords: int, activeRecords: int, openEpisodes: int, activeEmergencies: int, specialistReferrals: int}
     */
    public function getRegistryMetrics(): array
    {
        return [
            'totalRecords' => MedicalRecord::query()->count(),
            'activeRecords' => MedicalRecord::query()->where('status', 'active')->count(),
            'openEpisodes' => ClinicalEpisode::query()
                ->whereIn('status', [
                    ClinicalEpisodeStatus::Open->value,
                    ClinicalEpisodeStatus::InFollowup->value,
                    ClinicalEpisodeStatus::Referred->value,
                ])
                ->count(),
            'activeEmergencies' => ClinicalEpisode::query()
                ->where('episode_type', ClinicalEpisodeType::Emergency->value)
                ->where('status', '!=', ClinicalEpisodeStatus::Resolved->value)
                ->count(),
            'specialistReferrals' => ClinicalActivity::query()
                ->where('activity_type', ClinicalActivityType::SpecialistReferral->value)
                ->count(),
        ];
    }

    /**
     * @return array{found: bool, patient: array<string, mixed>|null, existingRecord: array{id: int, mrn: string}|null}
     */
    public function lookupPatient(string $query): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return ['found' => false, 'patient' => null, 'existingRecord' => null];
        }

        $lower = mb_strtolower($trimmed);
        $cleanDni = preg_replace('/[^0-9A-Za-z]/', '', $trimmed) ?? $trimmed;

        $user = User::query()
            ->with('usersProfile')
            ->where(function (Builder $q) use ($lower, $trimmed, $cleanDni): void {
                $q->whereRaw('LOWER(email) = ?', [$lower])
                    ->orWhereHas('usersProfile', function (Builder $pq) use ($trimmed, $cleanDni): void {
                        $pq->where('dni', $trimmed)->orWhere('dni', $cleanDni);
                    });
            })
            ->first();

        if ($user === null) {
            return ['found' => false, 'patient' => null, 'existingRecord' => null];
        }

        $profile = $user->usersProfile->first();
        $existingRecord = MedicalRecord::query()
            ->where('patient_user_id', $user->id)
            ->first(['id', 'mrn']);

        return [
            'found' => true,
            'patient' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'dni' => $profile ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni) : null,
                'birthDate' => $profile?->birth_date?->format('Y-m-d'),
                'age' => $profile?->birth_date?->age,
                'gender' => $profile?->gender?->label(),
                'phone' => $profile?->phone_mobile,
            ],
            'existingRecord' => $existingRecord
                ? ['id' => $existingRecord->id, 'mrn' => $existingRecord->mrn]
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createRecord(User $actor, array $payload): MedicalRecord
    {
        return DB::transaction(function () use ($actor, $payload): MedicalRecord {
            $patientUserId = null;

            if (($payload['patient_mode'] ?? 'existing') === 'new') {
                $firstName = trim((string) $payload['first_name']);
                $lastName = trim((string) $payload['last_name']);
                $fullName = trim($firstName.' '.$lastName);

                $patientRole = Role::query()->firstOrCreate(
                    ['slug' => 'paciente'],
                    ['name' => 'Paciente']
                );

                $patientUser = User::query()->create([
                    'name' => $fullName,
                    'email' => mb_strtolower(trim((string) $payload['email'])),
                    'password' => Hash::make(Str::random(24)),
                    'status' => UserStatus::Active,
                    'active_role_id' => $patientRole->id,
                ]);

                $patientUser->roles()->syncWithoutDetaching([$patientRole->id]);

                UsersProfile::query()->create([
                    'user_id' => $patientUser->id,
                    'created_by_user_id' => $actor->id,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'nacionality' => $payload['nacionality'] ?? 'V',
                    'dni' => trim((string) $payload['dni']),
                    'birth_date' => $payload['birth_date'] ?? null,
                    'gender' => $payload['gender'] ?? null,
                    'phone_mobile' => isset($payload['phone_mobile']) ? trim((string) $payload['phone_mobile']) : null,
                ]);

                $patientUserId = $patientUser->id;

                return MedicalRecord::query()->create([
                    'mrn' => MrnGenerator::generate(),
                    'fhir_uuid' => MrnGenerator::generateFhirUuid(),
                    'patient_user_id' => $patientUserId,
                    'blood_type' => $payload['blood_type'] ?? null,
                    'allergies' => $this->sanitizeStringList($payload['allergies'] ?? []),
                    'chronic_medications' => $this->sanitizeStringList($payload['chronic_medications'] ?? []),
                    'medical_history' => $this->nullableRichText($payload['medical_history'] ?? null),
                    'surgical_history' => $this->nullableRichText($payload['surgical_history'] ?? null),
                    'family_history' => $this->nullableRichText($payload['family_history'] ?? null),
                    'emergency_contact_name' => $this->nullableTrim($payload['emergency_contact_name'] ?? null),
                    'emergency_contact_phone' => $this->nullableTrim($payload['emergency_contact_phone'] ?? null),
                    'emergency_contact_relationship' => $this->nullableTrim($payload['emergency_contact_relationship'] ?? null),
                    'status' => 'active',
                    'opened_by_user_id' => $actor->id,
                    'opened_at' => now(),
                ]);
            }

            $patientUserId = (int) $payload['patient_user_id'];
            $record = $this->ensurePatientMedicalRecord->execute($patientUserId, $actor);

            $record->fill([
                'blood_type' => $payload['blood_type'] ?? $record->blood_type,
                'allergies' => array_key_exists('allergies', $payload)
                    ? $this->sanitizeStringList($payload['allergies'] ?? [])
                    : $record->allergies,
                'chronic_medications' => array_key_exists('chronic_medications', $payload)
                    ? $this->sanitizeStringList($payload['chronic_medications'] ?? [])
                    : $record->chronic_medications,
                'medical_history' => array_key_exists('medical_history', $payload)
                    ? $this->nullableRichText($payload['medical_history'] ?? null)
                    : $record->medical_history,
                'surgical_history' => array_key_exists('surgical_history', $payload)
                    ? $this->nullableRichText($payload['surgical_history'] ?? null)
                    : $record->surgical_history,
                'family_history' => array_key_exists('family_history', $payload)
                    ? $this->nullableRichText($payload['family_history'] ?? null)
                    : $record->family_history,
                'emergency_contact_name' => array_key_exists('emergency_contact_name', $payload)
                    ? $this->nullableTrim($payload['emergency_contact_name'] ?? null)
                    : $record->emergency_contact_name,
                'emergency_contact_phone' => array_key_exists('emergency_contact_phone', $payload)
                    ? $this->nullableTrim($payload['emergency_contact_phone'] ?? null)
                    : $record->emergency_contact_phone,
                'emergency_contact_relationship' => array_key_exists('emergency_contact_relationship', $payload)
                    ? $this->nullableTrim($payload['emergency_contact_relationship'] ?? null)
                    : $record->emergency_contact_relationship,
            ]);
            $record->save();

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateRecord(MedicalRecord $record, array $payload): MedicalRecord
    {
        $record->fill([
            'blood_type' => $payload['blood_type'] ?? $record->blood_type,
            'allergies' => array_key_exists('allergies', $payload)
                ? $this->sanitizeStringList($payload['allergies'] ?? [])
                : $record->allergies,
            'chronic_medications' => array_key_exists('chronic_medications', $payload)
                ? $this->sanitizeStringList($payload['chronic_medications'] ?? [])
                : $record->chronic_medications,
            'medical_history' => array_key_exists('medical_history', $payload)
                ? $this->nullableRichText($payload['medical_history'])
                : $record->medical_history,
            'surgical_history' => array_key_exists('surgical_history', $payload)
                ? $this->nullableRichText($payload['surgical_history'])
                : $record->surgical_history,
            'family_history' => array_key_exists('family_history', $payload)
                ? $this->nullableRichText($payload['family_history'])
                : $record->family_history,
            'emergency_contact_name' => array_key_exists('emergency_contact_name', $payload)
                ? $this->nullableTrim($payload['emergency_contact_name'])
                : $record->emergency_contact_name,
            'emergency_contact_phone' => array_key_exists('emergency_contact_phone', $payload)
                ? $this->nullableTrim($payload['emergency_contact_phone'])
                : $record->emergency_contact_phone,
            'emergency_contact_relationship' => array_key_exists('emergency_contact_relationship', $payload)
                ? $this->nullableTrim($payload['emergency_contact_relationship'])
                : $record->emergency_contact_relationship,
            'status' => $payload['status'] ?? $record->status,
        ]);

        $record->save();

        return $record;
    }

    public function deleteRecord(MedicalRecord $record): void
    {
        $record->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function getRecordDetailPayload(MedicalRecord $record): array
    {
        $record->load([
            'patient.usersProfile',
            'openedBy:id,name',
            'episodes' => fn ($q) => $q->with([
                'specialty:id,name',
                'attendingDoctor.user:id,name',
                'ambulatory:id,name',
                'activities' => fn ($aq) => $aq->with([
                    'specialty:id,name',
                    'doctor.user:id,name',
                    'ambulatory:id,name',
                    'appointmentBooking',
                    'performedBy:id,name',
                ])->latest('occurred_at'),
            ])->latest('opened_at'),
            'activities' => fn ($q) => $q->with([
                'episode:id,episode_code,episode_type,status',
                'specialty:id,name',
                'doctor.user:id,name',
                'ambulatory:id,name',
                'appointmentBooking',
                'performedBy:id,name',
            ])->latest('occurred_at'),
        ]);

        $profile = $record->patient->usersProfile->first();
        $dniFormatted = $profile
            ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
            : null;

        $episodesData = $record->episodes->map(function (ClinicalEpisode $ep): array {
            return [
                'id' => $ep->id,
                'episode_code' => $ep->episode_code,
                'episode_type' => $ep->episode_type->value,
                'episode_type_label' => $ep->episode_type->label(),
                'status' => $ep->status->value,
                'status_label' => $ep->status->label(),
                'triage_level' => $ep->triage_level,
                'chief_complaint' => $ep->chief_complaint,
                'primary_diagnosis_code' => $ep->primary_diagnosis_code,
                'primary_diagnosis_name' => $ep->primary_diagnosis_name,
                'discharge_summary' => $ep->discharge_summary,
                'ambulatory_id' => $ep->ambulatory_id,
                'ambulatory_name' => $ep->ambulatory?->name,
                'medical_specialty_id' => $ep->medical_specialty_id,
                'specialty_name' => $ep->specialty?->name,
                'attending_doctor_id' => $ep->attending_doctor_id,
                'doctor_name' => $ep->attendingDoctor?->user?->name,
                'opened_at' => $ep->opened_at?->toIso8601String(),
                'closed_at' => $ep->closed_at?->toIso8601String(),
                'activities_count' => $ep->activities->count(),
                'activities' => $ep->activities->map(fn (ClinicalActivity $act): array => $this->formatActivity($act))->values()->all(),
            ];
        })->values()->all();

        $activitiesData = $record->activities
            ->map(fn (ClinicalActivity $act): array => $this->formatActivity($act))
            ->values()
            ->all();

        $labExams = array_values(array_filter(
            $activitiesData,
            static fn (array $act): bool => $act['activity_type'] === ClinicalActivityType::LabExam->value
        ));

        $referrals = array_values(array_filter(
            $activitiesData,
            static fn (array $act): bool => $act['activity_type'] === ClinicalActivityType::SpecialistReferral->value
        ));

        $latestVitalsActivity = $record->activities->first(fn (ClinicalActivity $a): bool => ! empty($a->vitals));

        return [
            'record' => [
                'id' => $record->id,
                'mrn' => $record->mrn,
                'mrn_verified' => MrnGenerator::verify($record->mrn),
                'fhir_uuid' => $record->fhir_uuid,
                'status' => $record->status,
                'blood_type' => $record->blood_type,
                'allergies' => $record->allergies ?? [],
                'chronic_medications' => $record->chronic_medications ?? [],
                'medical_history' => $record->medical_history,
                'surgical_history' => $record->surgical_history,
                'family_history' => $record->family_history,
                'emergency_contact_name' => $record->emergency_contact_name,
                'emergency_contact_phone' => $record->emergency_contact_phone,
                'emergency_contact_relationship' => $record->emergency_contact_relationship,
                'opened_at' => $record->opened_at?->toIso8601String(),
                'opened_by_name' => $record->openedBy?->name,
                'patient' => [
                    'id' => $record->patient->id,
                    'name' => $record->patient->name,
                    'email' => $record->patient->email,
                    'dni' => $dniFormatted,
                    'birth_date' => $profile?->birth_date?->format('Y-m-d'),
                    'age' => $profile?->birth_date?->age,
                    'gender' => $profile?->gender?->label(),
                    'phone' => $profile?->phone_mobile,
                    'address' => $profile?->address,
                ],
                'latest_vitals' => $latestVitalsActivity?->vitals,
                'latest_vitals_at' => $latestVitalsActivity?->occurred_at?->toIso8601String(),
            ],
            'episodes' => $episodesData,
            'activities' => $activitiesData,
            'labExams' => $labExams,
            'referrals' => $referrals,
            'catalogs' => [
                'specialties' => MedicalSpecialty::query()
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(static fn (MedicalSpecialty $s): array => ['id' => $s->id, 'name' => $s->name])
                    ->values()
                    ->all(),
                'doctors' => Doctor::query()
                    ->where('is_active', true)
                    ->with(['user:id,name', 'specialties:id,name'])
                    ->orderBy('id')
                    ->get()
                    ->filter(static fn (Doctor $d): bool => $d->user !== null)
                    ->map(static fn (Doctor $d): array => [
                        'id' => $d->id,
                        'name' => (string) $d->user->name,
                        'specialty_ids' => $d->specialties->pluck('id')->values()->all(),
                        'specialty_names' => $d->specialties->pluck('name')->values()->all(),
                    ])
                    ->values()
                    ->all(),
                'ambulatories' => Ambulatory::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(static fn (Ambulatory $a): array => ['id' => $a->id, 'name' => $a->name])
                    ->values()
                    ->all(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function storeEpisode(MedicalRecord $record, User $actor, array $payload): ClinicalEpisode
    {
        return DB::transaction(function () use ($record, $actor, $payload): ClinicalEpisode {
            $type = ClinicalEpisodeType::from((string) $payload['episode_type']);
            $episodeCode = $this->generateEpisodeCode($type);

            $episode = ClinicalEpisode::query()->create([
                'medical_record_id' => $record->id,
                'episode_code' => $episodeCode,
                'episode_type' => $type,
                'status' => ClinicalEpisodeStatus::Open,
                'triage_level' => $type === ClinicalEpisodeType::Emergency
                    ? ($payload['triage_level'] ?? 'III')
                    : null,
                'ambulatory_id' => $payload['ambulatory_id'] ?? null,
                'medical_specialty_id' => $payload['medical_specialty_id'] ?? null,
                'attending_doctor_id' => $payload['attending_doctor_id'] ?? null,
                'chief_complaint' => trim((string) $payload['chief_complaint']),
                'primary_diagnosis_code' => $this->nullableTrim($payload['primary_diagnosis_code'] ?? null),
                'primary_diagnosis_name' => $this->nullableTrim($payload['primary_diagnosis_name'] ?? null),
                'opened_by_user_id' => $actor->id,
                'opened_at' => now(),
            ]);

            $openingActivityType = $type === ClinicalEpisodeType::Emergency
                ? ClinicalActivityType::EmergencyAttention
                : ClinicalActivityType::PlannedConsultation;

            $openingTitle = $type === ClinicalEpisodeType::Emergency
                ? 'Apertura de Emergencia (Triaje '.($episode->triage_level ?? 'III').') — '.$episode->chief_complaint
                : 'Apertura de Episodio de Consulta — '.$episode->chief_complaint;

            ClinicalActivity::query()->create([
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $episode->id,
                'activity_code' => $this->generateActivityCode(),
                'activity_type' => $openingActivityType,
                'title' => Str::limit($openingTitle, 191, ''),
                'medical_specialty_id' => $episode->medical_specialty_id,
                'doctor_id' => $episode->attending_doctor_id,
                'ambulatory_id' => $episode->ambulatory_id,
                'subjective' => $this->nullableRichText($payload['subjective'] ?? null),
                'objective' => $this->nullableRichText($payload['objective'] ?? null),
                'assessment' => $this->nullableRichText($payload['assessment'] ?? null),
                'plan' => $this->nullableRichText($payload['plan'] ?? null),
                'vitals' => $this->sanitizeVitals($payload['vitals'] ?? null),
                'diagnosis_code' => $episode->primary_diagnosis_code,
                'diagnosis_name' => $episode->primary_diagnosis_name,
                'performed_by_user_id' => $actor->id,
                'occurred_at' => now(),
            ]);

            return $episode;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateEpisodeStatus(ClinicalEpisode $episode, array $payload): ClinicalEpisode
    {
        $newStatus = ClinicalEpisodeStatus::from((string) $payload['status']);

        $episode->status = $newStatus;

        if (array_key_exists('primary_diagnosis_code', $payload)) {
            $episode->primary_diagnosis_code = $this->nullableTrim($payload['primary_diagnosis_code']);
        }

        if (array_key_exists('primary_diagnosis_name', $payload)) {
            $episode->primary_diagnosis_name = $this->nullableTrim($payload['primary_diagnosis_name']);
        }

        if (array_key_exists('discharge_summary', $payload)) {
            $episode->discharge_summary = $this->nullableRichText($payload['discharge_summary']);
        }

        $episode->closed_at = $newStatus === ClinicalEpisodeStatus::Resolved ? now() : null;
        $episode->save();

        return $episode;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function storeActivity(MedicalRecord $record, User $actor, array $payload): ClinicalActivity
    {
        return DB::transaction(function () use ($record, $actor, $payload): ClinicalActivity {
            $type = ClinicalActivityType::from((string) $payload['activity_type']);
            $episode = null;

            if (! empty($payload['clinical_episode_id'])) {
                $episode = ClinicalEpisode::query()
                    ->where('id', (int) $payload['clinical_episode_id'])
                    ->where('medical_record_id', $record->id)
                    ->first();
            }

            $activity = ClinicalActivity::query()->create([
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $episode?->id,
                'activity_code' => $this->generateActivityCode(),
                'activity_type' => $type,
                'title' => trim((string) $payload['title']),
                'medical_specialty_id' => $payload['medical_specialty_id'] ?? $episode?->medical_specialty_id,
                'doctor_id' => $payload['doctor_id'] ?? $episode?->attending_doctor_id,
                'ambulatory_id' => $payload['ambulatory_id'] ?? $episode?->ambulatory_id,
                'subjective' => $this->nullableRichText($payload['subjective'] ?? null),
                'objective' => $this->nullableRichText($payload['objective'] ?? null),
                'assessment' => $this->nullableRichText($payload['assessment'] ?? null),
                'plan' => $this->nullableRichText($payload['plan'] ?? null),
                'vitals' => $this->sanitizeVitals($payload['vitals'] ?? null),
                'diagnosis_code' => $this->nullableTrim($payload['diagnosis_code'] ?? null),
                'diagnosis_name' => $this->nullableTrim($payload['diagnosis_name'] ?? null),
                'lab_test_name' => $this->nullableTrim($payload['lab_test_name'] ?? null),
                'lab_result_summary' => $this->nullableRichText($payload['lab_result_summary'] ?? null),
                'lab_reference_range' => $this->nullableTrim($payload['lab_reference_range'] ?? null),
                'lab_flag' => $payload['lab_flag'] ?? ($type === ClinicalActivityType::LabExam ? 'normal' : null),
                'performed_by_user_id' => $actor->id,
                'occurred_at' => ! empty($payload['occurred_at']) ? $payload['occurred_at'] : now(),
            ]);

            // When a follow-up activity is added to an open episode, advance it to in_followup automatically
            if (
                $episode !== null
                && $type === ClinicalActivityType::EpisodeFollowup
                && $episode->status === ClinicalEpisodeStatus::Open
            ) {
                $episode->update(['status' => ClinicalEpisodeStatus::InFollowup]);
            }

            return $activity;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{booking: AppointmentBooking, activity: ClinicalActivity}
     */
    public function createSpecialistReferralFromEpisode(
        MedicalRecord $record,
        ClinicalEpisode $episode,
        User $actor,
        array $payload,
    ): array {
        return DB::transaction(function () use ($record, $episode, $actor, $payload): array {
            $specialty = MedicalSpecialty::query()->findOrFail((int) $payload['medical_specialty_id']);
            $doctor = ! empty($payload['doctor_id'])
                ? Doctor::query()->with('user:id,name')->find((int) $payload['doctor_id'])
                : null;
            $ambulatory = ! empty($payload['ambulatory_id'])
                ? Ambulatory::query()->find((int) $payload['ambulatory_id'])
                : ($episode->ambulatory_id ? Ambulatory::query()->find($episode->ambulatory_id) : null);

            $sequence = str_pad((string) (AppointmentBooking::withTrashed()->count() + 1), 4, '0', STR_PAD_LEFT);
            $bookingCode = 'CIT-'.now()->format('Y').'-'.$sequence;
            while (AppointmentBooking::withTrashed()->where('code', $bookingCode)->exists()) {
                $bookingCode = 'CIT-'.now()->format('Y').'-'.strtoupper(Str::random(4));
            }

            $doctorName = $doctor?->user?->name ?? 'Especialista de guardia — '.$specialty->name;
            $centerName = $ambulatory?->name ?? 'Ambulatorio Sede Central';

            $booking = AppointmentBooking::query()->create([
                'code' => $bookingCode,
                'patient_user_id' => $record->patient_user_id,
                'medical_record_id' => $record->id,
                'outpatient_center' => $centerName,
                'outpatient_location' => $ambulatory?->description ? Str::limit($ambulatory->description, 120) : 'Referencia clínica HCE',
                'medical_specialty_id' => $specialty->id,
                'specialty_name' => $specialty->name,
                'doctor_id' => $doctor?->id,
                'doctor_name' => $doctorName,
                'doctor_specialty_label' => $specialty->name,
                'appointment_date' => (string) $payload['appointment_date'],
                'appointment_time' => (string) $payload['appointment_time'],
                'consultation_reason' => sprintf(
                    'Referencia desde %s (%s): %s',
                    $episode->episode_type->label(),
                    $episode->episode_code,
                    trim((string) $payload['consultation_reason'])
                ),
                'lab_exams' => [],
                'status' => 'confirmed',
            ]);

            $this->provisionAppointmentEncounter->execute($booking, $actor);

            $activity = ClinicalActivity::query()->create([
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $episode->id,
                'activity_code' => $this->generateActivityCode(),
                'activity_type' => ClinicalActivityType::SpecialistReferral,
                'title' => sprintf(
                    'Cita a Especialista (%s) desde %s',
                    $specialty->name,
                    $episode->episode_type->label()
                ),
                'medical_specialty_id' => $specialty->id,
                'doctor_id' => $doctor?->id,
                'ambulatory_id' => $ambulatory?->id,
                'appointment_booking_id' => $booking->id,
                'assessment' => $this->nullableRichText($payload['clinical_notes'] ?? null)
                    ?? trim((string) $payload['consultation_reason']),
                'plan' => sprintf(
                    'Cita confirmada %s · %s con %s (%s) el %s a las %s en %s.',
                    $booking->code,
                    $specialty->name,
                    $doctorName,
                    $episode->episode_code,
                    $booking->appointment_date?->format('d/m/Y') ?? (string) $payload['appointment_date'],
                    $booking->appointment_time,
                    $centerName
                ),
                'performed_by_user_id' => $actor->id,
                'occurred_at' => now(),
            ]);

            if (($payload['mark_episode_referred'] ?? true) === true) {
                $episode->update(['status' => ClinicalEpisodeStatus::Referred]);
            }

            $this->appointmentNotifications->notifyEvent(
                $booking,
                AppointmentNotificationEvent::Approved,
                ['specialist_referral' => true],
            );

            return [
                'booking' => $booking,
                'activity' => $activity,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatActivity(ClinicalActivity $act): array
    {
        return [
            'id' => $act->id,
            'activity_code' => $act->activity_code,
            'activity_type' => $act->activity_type->value,
            'activity_type_label' => $act->activity_type->label(),
            'title' => $act->title,
            'clinical_episode_id' => $act->clinical_episode_id,
            'episode_code' => $act->episode?->episode_code,
            'episode_type' => $act->episode?->episode_type?->value,
            'specialty_name' => $act->specialty?->name,
            'doctor_name' => $act->doctor?->user?->name,
            'ambulatory_name' => $act->ambulatory?->name,
            'performed_by_name' => $act->performedBy?->name,
            'subjective' => $act->subjective,
            'objective' => $act->objective,
            'assessment' => $act->assessment,
            'plan' => $act->plan,
            'vitals' => $act->vitals,
            'diagnosis_code' => $act->diagnosis_code,
            'diagnosis_name' => $act->diagnosis_name,
            'lab_test_name' => $act->lab_test_name,
            'lab_result_summary' => $act->lab_result_summary,
            'lab_reference_range' => $act->lab_reference_range,
            'lab_flag' => $act->lab_flag,
            'occurred_at' => $act->occurred_at?->toIso8601String(),
            'appointment_booking' => $act->appointmentBooking ? [
                'id' => $act->appointmentBooking->id,
                'code' => $act->appointmentBooking->code,
                'specialty_name' => $act->appointmentBooking->specialty_name,
                'doctor_name' => $act->appointmentBooking->doctor_name,
                'outpatient_center' => $act->appointmentBooking->outpatient_center,
                'appointment_date' => $act->appointmentBooking->appointment_date?->format('Y-m-d'),
                'appointment_time' => $act->appointmentBooking->appointment_time,
                'consultation_reason' => $act->appointmentBooking->consultation_reason,
                'status' => $act->appointmentBooking->status,
            ] : null,
        ];
    }

    protected function generateEpisodeCode(ClinicalEpisodeType $type): string
    {
        $year = now()->format('Y');
        $prefix = $type->codePrefix().'-'.$year.'-';
        $count = ClinicalEpisode::withTrashed()->count() + 1;

        do {
            $code = $prefix.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $exists = ClinicalEpisode::withTrashed()->where('episode_code', $code)->exists();
            $count++;
        } while ($exists);

        return $code;
    }

    protected function generateActivityCode(): string
    {
        $year = now()->format('Y');
        $prefix = 'ACT-'.$year.'-';
        $count = ClinicalActivity::withTrashed()->count() + 1;

        do {
            $code = $prefix.str_pad((string) $count, 5, '0', STR_PAD_LEFT);
            $exists = ClinicalActivity::withTrashed()->where('activity_code', $code)->exists();
            $count++;
        } while ($exists);

        return $code;
    }

    /**
     * @return list<string>
     */
    protected function sanitizeStringList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            $trimmed = trim((string) $item);
            if ($trimmed !== '') {
                $clean[] = $trimmed;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function sanitizeVitals(mixed $vitals): ?array
    {
        if (! is_array($vitals)) {
            return null;
        }

        $clean = array_filter(
            $vitals,
            static fn (mixed $v): bool => $v !== null && $v !== ''
        );

        return $clean !== [] ? $clean : null;
    }

    protected function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function nullableRichText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return RichTextSanitizer::sanitize($value);
    }
}
