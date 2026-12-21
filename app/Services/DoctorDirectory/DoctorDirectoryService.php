<?php

namespace App\Services\DoctorDirectory;

use App\Contracts\DoctorDirectoryServiceInterface;
use App\Enums\AppointmentModality;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentSchedule;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DoctorDirectoryService implements DoctorDirectoryServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $healthCenterId = ! empty($filters['health_center_id']) && is_numeric($filters['health_center_id'])
            ? (int) $filters['health_center_id']
            : null;
        $ambulatoryId = ! empty($filters['ambulatory_id']) && is_numeric($filters['ambulatory_id'])
            ? (int) $filters['ambulatory_id']
            : null;
        $specialtyId = ! empty($filters['medical_specialty_id']) && is_numeric($filters['medical_specialty_id'])
            ? (int) $filters['medical_specialty_id']
            : null;
        $doctorId = ! empty($filters['doctor_id']) && is_numeric($filters['doctor_id'])
            ? (int) $filters['doctor_id']
            : null;

        [$today, $currentTime, $lastBookableDate] = $this->bookableDateBounds();

        $availableSlotFilter = $this->availableSlotFilter($today, $currentTime, $lastBookableDate);
        $hasScheduleAmbulatoryCol = Schema::hasColumn('appointment_schedules', 'ambulatory_id');
        $hasScheduleModalityCol = Schema::hasColumn('appointment_schedules', 'appointment_modality');

        $locationFilter = static function (Builder $query) use ($healthCenterId, $ambulatoryId): void {
            $query
                ->where('ambulatories.is_active', true)
                ->whereHas('healthCenter', fn (Builder $centerQuery) => $centerQuery->where('health_centers.is_active', true));

            if ($healthCenterId === null || $ambulatoryId === null) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query
                ->where('ambulatories.health_center_id', $healthCenterId)
                ->whereKey($ambulatoryId);
        };

        $scheduleFilter = function (Builder $query) use (
            $availableSlotFilter,
            $ambulatoryId,
            $specialtyId,
            $today,
            $lastBookableDate,
            $hasScheduleAmbulatoryCol,
        ): void {
            $query
                ->where('is_active', true)
                ->whereDate('end_date', '>=', $today)
                ->whereDate('start_date', '<=', $lastBookableDate)
                ->whereHas('slots', $availableSlotFilter);

            if ($specialtyId !== null) {
                $query->where('medical_specialty_id', $specialtyId);
            }

            if ($ambulatoryId !== null) {
                if ($hasScheduleAmbulatoryCol) {
                    $this->applyBranchScheduleScope($query, $ambulatoryId);
                }

                $query->whereHas(
                    'medicalSpecialty.ambulatories',
                    fn (Builder $branchQuery) => $branchQuery
                        ->whereKey($ambulatoryId)
                        ->where('ambulatories.is_active', true)
                );
            }
        };

        $attentionScheduleColumns = [
            'id',
            'doctor_id',
            'medical_specialty_id',
            'shift_preset',
            'start_time',
            'end_time',
            'break_start_time',
            'break_end_time',
            'work_days',
            'consulting_room',
        ];
        if ($hasScheduleAmbulatoryCol) {
            $attentionScheduleColumns[] = 'ambulatory_id';
        }
        if ($hasScheduleModalityCol) {
            $attentionScheduleColumns[] = 'appointment_modality';
        }

        $attentionScheduleFilter = function (HasMany $query) use (
            $today,
            $lastBookableDate,
            $ambulatoryId,
            $specialtyId,
            $hasScheduleAmbulatoryCol,
            $attentionScheduleColumns,
        ): void {
            $query
                ->select($attentionScheduleColumns)
                ->where('is_active', true)
                ->whereDate('end_date', '>=', $today)
                ->whereDate('start_date', '<=', $lastBookableDate);

            if ($specialtyId !== null) {
                $query->where('medical_specialty_id', $specialtyId);
            }

            if ($ambulatoryId !== null && $hasScheduleAmbulatoryCol) {
                $this->applyBranchScheduleScope($query->getQuery(), $ambulatoryId);
            }

            $query->orderBy('start_time')->orderBy('id');
        };

        $doctorTable = (new Doctor)->getTable();
        $scheduleTable = (new AppointmentSchedule)->getTable();
        $bookableSpecialtyQuery = AppointmentSchedule::query()
            ->select('medical_specialty_id')
            ->whereColumn("{$scheduleTable}.doctor_id", "{$doctorTable}.id")
            ->where($scheduleFilter)
            ->orderBy('start_date')
            ->orderBy('id')
            ->limit(1);

        $query = Doctor::query()
            ->addSelect(['bookable_specialty_id' => $bookableSpecialtyQuery])
            ->where('doctors.is_active', true);

        if ($healthCenterId === null || $ambulatoryId === null || $specialtyId === null) {
            $query->whereRaw('1 = 0');
        } else {
            $this->applyDoctorBranchSpecialtyScope($query, $healthCenterId, $ambulatoryId, $specialtyId);
        }

        $query
            ->withExists(['appointmentSchedules as has_bookable_agenda' => $scheduleFilter])
            ->with([
                'user.usersProfile.state:id,name',
                'user.usersProfile.municipality:id,name',
                'user.usersProfile.parish:id,name',
                'specialties' => function (BelongsToMany $specialtiesQuery): void {
                    $specialtiesQuery
                        ->select('medical_specialties.id', 'name', 'parent_id')
                        ->where('medical_specialties.is_active', true)
                        ->orderBy('name');
                },
                'titles',
                'branchSpecialtyAssignments',
                'ambulatories' => function (BelongsToMany $branchQuery) use ($locationFilter): void {
                    $branchQuery
                        ->select('ambulatories.id', 'ambulatories.name', 'ambulatories.health_center_id')
                        ->where($locationFilter)
                        ->with('healthCenter:id,name')
                        ->orderBy('ambulatories.name');
                },
                'appointmentSchedules' => $attentionScheduleFilter,
            ]);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $like = "%{$search}%";

            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('license_number', 'like', $like)
                    ->orWhere('bio', 'like', $like)
                    ->orWhereHas('user', function (Builder $userQuery) use ($like): void {
                        $userQuery
                            ->where('name', 'like', $like)
                            ->orWhereHas('usersProfile', function (Builder $profileQuery) use ($like): void {
                                $profileQuery
                                    ->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like);
                            });
                    })
                    ->orWhereHas('titles', fn (Builder $titleQuery) => $titleQuery->where('title', 'like', $like))
                    ->orWhereHas('specialties', fn (Builder $specQuery) => $specQuery->where('name', 'like', $like));
            });
        }

        $availability = (string) ($filters['availability'] ?? 'all');
        if ($availability === 'available') {
            $query->whereHas('appointmentSchedules', $scheduleFilter);
        } elseif ($availability === 'unavailable') {
            $query->whereDoesntHave('appointmentSchedules', $scheduleFilter);
        }

        $shift = (string) ($filters['shift'] ?? 'all');
        if (in_array($shift, ['morning', 'afternoon', 'full_day'], true)) {
            $query->whereHas('appointmentSchedules', function (Builder $sq) use (
                $shift,
                $today,
                $lastBookableDate,
                $ambulatoryId,
                $specialtyId,
                $hasScheduleAmbulatoryCol,
            ): void {
                $sq->where('is_active', true)
                    ->whereDate('end_date', '>=', $today)
                    ->whereDate('start_date', '<=', $lastBookableDate)
                    ->where('shift_preset', $shift);

                if ($specialtyId !== null) {
                    $sq->where('medical_specialty_id', $specialtyId);
                }

                if ($ambulatoryId !== null && $hasScheduleAmbulatoryCol) {
                    $this->applyBranchScheduleScope($sq, $ambulatoryId);
                }
            });
        }

        $modality = (string) ($filters['modality'] ?? 'all');
        if ($hasScheduleModalityCol && in_array($modality, AppointmentModality::values(), true)) {
            $query->whereHas('appointmentSchedules', function (Builder $mq) use (
                $modality,
                $today,
                $lastBookableDate,
                $ambulatoryId,
                $specialtyId,
                $hasScheduleAmbulatoryCol,
            ): void {
                $mq->where('is_active', true)
                    ->whereDate('end_date', '>=', $today)
                    ->whereDate('start_date', '<=', $lastBookableDate);

                if ($modality === AppointmentModality::InPerson->value) {
                    $mq->where(function (Builder $inner) use ($modality): void {
                        $inner->where('appointment_modality', $modality)
                            ->orWhereNull('appointment_modality');
                    });
                } else {
                    $mq->where('appointment_modality', $modality);
                }

                if ($specialtyId !== null) {
                    $mq->where('medical_specialty_id', $specialtyId);
                }

                if ($ambulatoryId !== null && $hasScheduleAmbulatoryCol) {
                    $this->applyBranchScheduleScope($mq, $ambulatoryId);
                }
            });
        }

        $minRating = isset($filters['min_rating']) ? (float) $filters['min_rating'] : 0.0;
        if ($minRating > 0) {
            $query
                ->where('rating_count', '>', 0)
                ->where('rating_average', '>=', $minRating);
        }

        if ($doctorId !== null) {
            $query->whereKey($doctorId);
        }

        $perPage = (int) ($filters['per_page'] ?? 9);
        if (! in_array($perPage, [9, 12, 24, 48], true)) {
            $perPage = 9;
        }

        return $query
            ->orderByDesc('has_bookable_agenda')
            ->orderByDesc('rating_average')
            ->orderByDesc('rating_count')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     center_type: string,
     *     center_type_label: string,
     *     phone: string|null,
     *     description: string|null,
     *     google_maps_url: string|null,
     *     image: string|null,
     *     branches_count: int,
     *     specialties_count: int,
     *     has_available_agenda: bool,
     * }>
     */
    public function getHealthCenterOptions(?string $search = null): array
    {
        $query = HealthCenter::query()
            ->where('is_active', true)
            ->withCount(['branches as branches_count' => fn (Builder $branchQuery) => $branchQuery->where('is_active', true)]);

        $trimmed = $search !== null ? trim($search) : '';
        if ($trimmed !== '') {
            $like = "%{$trimmed}%";
            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('center_type', 'like', $like);
            });
        }

        $centers = $query
            ->orderBy('name')
            ->get(['id', 'name', 'center_type', 'phone', 'description', 'google_maps_url', 'image']);

        if ($centers->isEmpty()) {
            return [];
        }

        $centerIds = $centers->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $specialtiesByCenter = DB::table('ambulatories as a')
            ->join('ambulatory_medical_specialty as ams', 'ams.ambulatory_id', '=', 'a.id')
            ->join('medical_specialties as ms', 'ms.id', '=', 'ams.medical_specialty_id')
            ->whereIn('a.health_center_id', $centerIds)
            ->where('a.is_active', true)
            ->whereNull('a.deleted_at')
            ->where('ms.is_active', true)
            ->whereNull('ms.deleted_at')
            ->selectRaw('a.health_center_id as center_id, COUNT(DISTINCT ms.id) as specialties_count')
            ->groupBy('a.health_center_id')
            ->pluck('specialties_count', 'center_id');

        $centersWithAgenda = $this->resolveHealthCenterIdsWithAvailableAgenda($centerIds);

        return $centers
            ->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'center_type' => (string) $center->center_type,
                'center_type_label' => $center->center_type_label,
                'phone' => $center->phone,
                'description' => $center->description,
                'google_maps_url' => $center->google_maps_url,
                'image' => $center->image_url,
                'branches_count' => (int) $center->branches_count,
                'specialties_count' => (int) ($specialtiesByCenter[$center->id] ?? 0),
                'has_available_agenda' => isset($centersWithAgenda[$center->id]),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *     id: int,
     *     health_center_id: int,
     *     health_center_name: string,
     *     name: string,
     *     code: string|null,
     *     description: string|null,
     *     google_maps_url: string|null,
     *     image: string|null,
     *     specialties_count: int,
     *     doctors_count: int,
     *     has_available_agenda: bool,
     * }>
     */
    public function getBranchOptions(int $healthCenterId, ?string $search = null): array
    {
        $query = Ambulatory::query()
            ->where('health_center_id', $healthCenterId)
            ->where('is_active', true)
            ->whereHas('healthCenter', fn (Builder $centerQuery) => $centerQuery->where('is_active', true))
            ->withCount([
                'medicalSpecialties as specialties_count' => fn (Builder $specQuery) => $specQuery->where('medical_specialties.is_active', true),
                'doctors as doctors_count' => fn (Builder $doctorQuery) => $doctorQuery->where('doctors.is_active', true),
            ])
            ->with(['healthCenter:id,name']);

        $trimmed = $search !== null ? trim($search) : '';
        if ($trimmed !== '') {
            $like = "%{$trimmed}%";
            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('description', 'like', $like);
            });
        }

        $branches = $query
            ->orderBy('name')
            ->get(['id', 'health_center_id', 'name', 'code', 'description', 'google_maps_url', 'image']);

        if ($branches->isEmpty()) {
            return [];
        }

        $branchIds = $branches->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $branchesWithAgenda = $this->resolveBranchIdsWithAvailableAgenda($branchIds);

        return $branches
            ->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'health_center_id' => (int) $branch->health_center_id,
                'health_center_name' => (string) $branch->healthCenter?->name,
                'name' => $branch->name,
                'code' => $branch->code,
                'description' => $branch->description,
                'google_maps_url' => $branch->google_maps_url,
                'image' => $branch->image_url,
                'specialties_count' => (int) $branch->specialties_count,
                'doctors_count' => (int) $branch->doctors_count,
                'has_available_agenda' => isset($branchesWithAgenda[$branch->id]),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     description: string|null,
     *     image: string|null,
     *     parent_id: int|null,
     *     parent_name: string|null,
     *     doctors_count: int,
     *     has_available_agenda: bool,
     *     modalities: list<string>,
     * }>
     */
    public function getSpecialtyOptions(int $healthCenterId, int $ambulatoryId, ?string $search = null): array
    {
        $branchExists = Ambulatory::query()
            ->whereKey($ambulatoryId)
            ->where('health_center_id', $healthCenterId)
            ->where('is_active', true)
            ->whereHas('healthCenter', fn (Builder $centerQuery) => $centerQuery->where('is_active', true))
            ->exists();

        if (! $branchExists) {
            return [];
        }

        $query = MedicalSpecialty::query()
            ->where('medical_specialties.is_active', true)
            ->whereHas('ambulatories', fn (Builder $branchQuery) => $branchQuery
                ->whereKey($ambulatoryId)
                ->where('ambulatories.is_active', true))
            ->with(['parent:id,name']);

        $trimmed = $search !== null ? trim($search) : '';
        if ($trimmed !== '') {
            $like = "%{$trimmed}%";
            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('parent', fn (Builder $parentQuery) => $parentQuery->where('name', 'like', $like));
            });
        }

        $specialties = $query
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'image', 'parent_id']);

        if ($specialties->isEmpty()) {
            return [];
        }

        $specialtyIds = $specialties->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        [$today, $currentTime, $lastBookableDate] = $this->bookableDateBounds();

        $doctorIdsBySpecialty = $this->resolveBranchDoctorIdsBySpecialty($ambulatoryId, $specialtyIds);
        $specialtiesWithAgenda = $this->resolveSpecialtyIdsWithAvailableAgenda(
            $ambulatoryId,
            $specialtyIds,
            $doctorIdsBySpecialty,
            $today,
            $currentTime,
            $lastBookableDate,
        );
        $modalitiesBySpecialty = $this->resolveSpecialtyModalities(
            $ambulatoryId,
            $specialtyIds,
            $doctorIdsBySpecialty,
            $today,
            $lastBookableDate,
        );

        return $specialties
            ->map(function (MedicalSpecialty $specialty) use (
                $doctorIdsBySpecialty,
                $specialtiesWithAgenda,
                $modalitiesBySpecialty,
            ): array {
                $specId = (int) $specialty->id;

                return [
                    'id' => $specId,
                    'name' => $specialty->name,
                    'description' => $specialty->description,
                    'image' => $specialty->image_url,
                    'parent_id' => $specialty->parent_id !== null ? (int) $specialty->parent_id : null,
                    'parent_name' => $specialty->relationLoaded('parent') ? $specialty->parent?->name : null,
                    'doctors_count' => count($doctorIdsBySpecialty[$specId] ?? []),
                    'has_available_agenda' => isset($specialtiesWithAgenda[$specId]),
                    'modalities' => $modalitiesBySpecialty[$specId] ?? [],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function bookableDateBounds(): array
    {
        return [
            now()->toDateString(),
            now()->format('H:i'),
            now()->addMonths(6)->endOfMonth()->toDateString(),
        ];
    }

    private function availableSlotFilter(string $today, string $currentTime, string $lastBookableDate): Closure
    {
        return static function (Builder $query) use ($today, $currentTime, $lastBookableDate): void {
            $query
                ->where('slot_type', SlotType::Attention->value)
                ->where('visibility', SlotVisibility::Public->value)
                ->where('status', SlotStatus::Available->value)
                ->where('capacity', '>', 0)
                ->whereDate('slot_date', '<=', $lastBookableDate)
                ->where(function (Builder $dateQuery) use ($today, $currentTime): void {
                    $dateQuery
                        ->whereDate('slot_date', '>', $today)
                        ->orWhere(function (Builder $todayQuery) use ($today, $currentTime): void {
                            $todayQuery
                                ->whereDate('slot_date', $today)
                                ->where('start_time', '>', $currentTime);
                        });
                });
        };
    }

    /**
     * Restrict an appointment_schedules query to the given branch, keeping
     * legacy schedules without ambulatory_id compatible.
     *
     * @param  Builder<*>|\Illuminate\Database\Query\Builder  $query
     */
    private function applyBranchScheduleScope(
        Builder|\Illuminate\Database\Query\Builder $query,
        int $ambulatoryId,
        string $column = 'ambulatory_id',
    ): void {
        $query->where(static function ($branchScope) use ($ambulatoryId, $column): void {
            $branchScope
                ->where($column, $ambulatoryId)
                ->orWhereNull($column);
        });
    }

    /**
     * @param  Builder<Doctor>  $query
     */
    private function applyDoctorBranchSpecialtyScope(
        Builder $query,
        int $healthCenterId,
        int $ambulatoryId,
        int $specialtyId,
    ): void {
        $query
            ->whereHas('ambulatories', static function (Builder $branchQuery) use ($healthCenterId, $ambulatoryId): void {
                $branchQuery
                    ->whereKey($ambulatoryId)
                    ->where('ambulatories.is_active', true)
                    ->where('ambulatories.health_center_id', $healthCenterId)
                    ->whereHas('healthCenter', fn (Builder $centerQuery) => $centerQuery->where('health_centers.is_active', true));
            })
            ->whereHas('specialties', static function (Builder $specQuery) use ($specialtyId): void {
                $specQuery
                    ->whereKey($specialtyId)
                    ->where('medical_specialties.is_active', true);
            })
            ->where(static function (Builder $specAssign) use ($ambulatoryId, $specialtyId): void {
                $specAssign
                    ->whereDoesntHave('branchSpecialtyAssignments', fn (Builder $q) => $q->where('ambulatory_id', $ambulatoryId))
                    ->orWhereHas('branchSpecialtyAssignments', fn (Builder $q) => $q
                        ->where('ambulatory_id', $ambulatoryId)
                        ->where('medical_specialty_id', $specialtyId));
            });
    }

    /**
     * @param  list<int>  $centerIds
     * @return array<int, true>
     */
    private function resolveHealthCenterIdsWithAvailableAgenda(array $centerIds): array
    {
        if ($centerIds === []) {
            return [];
        }

        [$today, $currentTime, $lastBookableDate] = $this->bookableDateBounds();
        $hasScheduleAmbulatoryCol = Schema::hasColumn('appointment_schedules', 'ambulatory_id');

        $query = DB::table('appointment_schedules as sch')
            ->join('appointment_slots as sl', 'sl.appointment_schedule_id', '=', 'sch.id')
            ->join('doctors as d', 'd.id', '=', 'sch.doctor_id')
            ->join('ambulatory_doctor as ad', 'ad.doctor_id', '=', 'd.id')
            ->join('ambulatories as a', 'a.id', '=', 'ad.ambulatory_id')
            ->join('ambulatory_medical_specialty as ams', function ($join): void {
                $join->on('ams.ambulatory_id', '=', 'a.id')
                    ->on('ams.medical_specialty_id', '=', 'sch.medical_specialty_id');
            })
            ->whereIn('a.health_center_id', $centerIds)
            ->where('a.is_active', true)
            ->whereNull('a.deleted_at')
            ->where('d.is_active', true)
            ->whereNull('d.deleted_at')
            ->where('sch.is_active', true)
            ->whereNull('sch.deleted_at')
            ->whereDate('sch.end_date', '>=', $today)
            ->whereDate('sch.start_date', '<=', $lastBookableDate)
            ->where('sl.slot_type', SlotType::Attention->value)
            ->where('sl.visibility', SlotVisibility::Public->value)
            ->where('sl.status', SlotStatus::Available->value)
            ->where('sl.capacity', '>', 0)
            ->whereDate('sl.slot_date', '<=', $lastBookableDate)
            ->where(function ($dateQuery) use ($today, $currentTime): void {
                $dateQuery
                    ->whereDate('sl.slot_date', '>', $today)
                    ->orWhere(function ($todayQuery) use ($today, $currentTime): void {
                        $todayQuery
                            ->whereDate('sl.slot_date', $today)
                            ->where('sl.start_time', '>', $currentTime);
                    });
            });

        if ($hasScheduleAmbulatoryCol) {
            $query->where(function ($scope): void {
                $scope->whereColumn('sch.ambulatory_id', 'a.id')
                    ->orWhereNull('sch.ambulatory_id');
            });
        }

        $ids = $query
            ->distinct()
            ->pluck('a.health_center_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_fill_keys($ids, true);
    }

    /**
     * @param  list<int>  $branchIds
     * @return array<int, true>
     */
    private function resolveBranchIdsWithAvailableAgenda(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        [$today, $currentTime, $lastBookableDate] = $this->bookableDateBounds();
        $hasScheduleAmbulatoryCol = Schema::hasColumn('appointment_schedules', 'ambulatory_id');

        $query = DB::table('appointment_schedules as sch')
            ->join('appointment_slots as sl', 'sl.appointment_schedule_id', '=', 'sch.id')
            ->join('doctors as d', 'd.id', '=', 'sch.doctor_id')
            ->join('ambulatory_doctor as ad', 'ad.doctor_id', '=', 'd.id')
            ->join('ambulatory_medical_specialty as ams', function ($join): void {
                $join->on('ams.ambulatory_id', '=', 'ad.ambulatory_id')
                    ->on('ams.medical_specialty_id', '=', 'sch.medical_specialty_id');
            })
            ->whereIn('ad.ambulatory_id', $branchIds)
            ->where('d.is_active', true)
            ->whereNull('d.deleted_at')
            ->where('sch.is_active', true)
            ->whereNull('sch.deleted_at')
            ->whereDate('sch.end_date', '>=', $today)
            ->whereDate('sch.start_date', '<=', $lastBookableDate)
            ->where('sl.slot_type', SlotType::Attention->value)
            ->where('sl.visibility', SlotVisibility::Public->value)
            ->where('sl.status', SlotStatus::Available->value)
            ->where('sl.capacity', '>', 0)
            ->whereDate('sl.slot_date', '<=', $lastBookableDate)
            ->where(function ($dateQuery) use ($today, $currentTime): void {
                $dateQuery
                    ->whereDate('sl.slot_date', '>', $today)
                    ->orWhere(function ($todayQuery) use ($today, $currentTime): void {
                        $todayQuery
                            ->whereDate('sl.slot_date', $today)
                            ->where('sl.start_time', '>', $currentTime);
                    });
            });

        if ($hasScheduleAmbulatoryCol) {
            $query->where(function ($scope): void {
                $scope->whereColumn('sch.ambulatory_id', 'ad.ambulatory_id')
                    ->orWhereNull('sch.ambulatory_id');
            });
        }

        $ids = $query
            ->distinct()
            ->pluck('ad.ambulatory_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_fill_keys($ids, true);
    }

    /**
     * Resolve active doctors offering each specialty at the given branch,
     * respecting doctor_ambulatory_specialty overrides in a single pass.
     *
     * @param  list<int>  $specialtyIds
     * @return array<int, list<int>>
     */
    private function resolveBranchDoctorIdsBySpecialty(int $ambulatoryId, array $specialtyIds): array
    {
        if ($specialtyIds === []) {
            return [];
        }

        $branchDoctorIds = DB::table('ambulatory_doctor as ad')
            ->join('doctors as d', 'd.id', '=', 'ad.doctor_id')
            ->where('ad.ambulatory_id', $ambulatoryId)
            ->where('d.is_active', true)
            ->whereNull('d.deleted_at')
            ->pluck('d.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($branchDoctorIds === []) {
            return [];
        }

        $masterRows = DB::table('doctor_medical_specialty')
            ->whereIn('doctor_id', $branchDoctorIds)
            ->whereIn('medical_specialty_id', $specialtyIds)
            ->get(['doctor_id', 'medical_specialty_id']);

        $overrideRows = DB::table('doctor_ambulatory_specialty')
            ->where('ambulatory_id', $ambulatoryId)
            ->whereIn('doctor_id', $branchDoctorIds)
            ->get(['doctor_id', 'medical_specialty_id']);

        $hasOverride = [];
        $overridePairs = [];
        foreach ($overrideRows as $row) {
            $docId = (int) $row->doctor_id;
            $specId = (int) $row->medical_specialty_id;
            $hasOverride[$docId] = true;
            $overridePairs[$docId][$specId] = true;
        }

        $result = [];
        foreach ($masterRows as $row) {
            $docId = (int) $row->doctor_id;
            $specId = (int) $row->medical_specialty_id;

            if (isset($hasOverride[$docId]) && ! isset($overridePairs[$docId][$specId])) {
                continue;
            }

            $result[$specId][] = $docId;
        }

        foreach ($result as $specId => $docIds) {
            $result[$specId] = array_values(array_unique($docIds));
        }

        return $result;
    }

    /**
     * @param  list<int>  $specialtyIds
     * @param  array<int, list<int>>  $doctorIdsBySpecialty
     * @return array<int, true>
     */
    private function resolveSpecialtyIdsWithAvailableAgenda(
        int $ambulatoryId,
        array $specialtyIds,
        array $doctorIdsBySpecialty,
        string $today,
        string $currentTime,
        string $lastBookableDate,
    ): array {
        if ($specialtyIds === [] || $doctorIdsBySpecialty === []) {
            return [];
        }

        $allDoctorIds = [];
        foreach ($doctorIdsBySpecialty as $docIds) {
            foreach ($docIds as $docId) {
                $allDoctorIds[$docId] = true;
            }
        }

        if ($allDoctorIds === []) {
            return [];
        }

        $hasScheduleAmbulatoryCol = Schema::hasColumn('appointment_schedules', 'ambulatory_id');

        $query = DB::table('appointment_schedules as sch')
            ->join('appointment_slots as sl', 'sl.appointment_schedule_id', '=', 'sch.id')
            ->whereIn('sch.medical_specialty_id', $specialtyIds)
            ->whereIn('sch.doctor_id', array_keys($allDoctorIds))
            ->where('sch.is_active', true)
            ->whereNull('sch.deleted_at')
            ->whereDate('sch.end_date', '>=', $today)
            ->whereDate('sch.start_date', '<=', $lastBookableDate)
            ->where('sl.slot_type', SlotType::Attention->value)
            ->where('sl.visibility', SlotVisibility::Public->value)
            ->where('sl.status', SlotStatus::Available->value)
            ->where('sl.capacity', '>', 0)
            ->whereDate('sl.slot_date', '<=', $lastBookableDate)
            ->where(function ($dateQuery) use ($today, $currentTime): void {
                $dateQuery
                    ->whereDate('sl.slot_date', '>', $today)
                    ->orWhere(function ($todayQuery) use ($today, $currentTime): void {
                        $todayQuery
                            ->whereDate('sl.slot_date', $today)
                            ->where('sl.start_time', '>', $currentTime);
                    });
            });

        if ($hasScheduleAmbulatoryCol) {
            $this->applyBranchScheduleScope($query, $ambulatoryId, 'sch.ambulatory_id');
        }

        $rows = $query
            ->select(['sch.medical_specialty_id', 'sch.doctor_id'])
            ->distinct()
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $specId = (int) $row->medical_specialty_id;
            $docId = (int) $row->doctor_id;

            if (in_array($docId, $doctorIdsBySpecialty[$specId] ?? [], true)) {
                $result[$specId] = true;
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $specialtyIds
     * @param  array<int, list<int>>  $doctorIdsBySpecialty
     * @return array<int, list<string>>
     */
    private function resolveSpecialtyModalities(
        int $ambulatoryId,
        array $specialtyIds,
        array $doctorIdsBySpecialty,
        string $today,
        string $lastBookableDate,
    ): array {
        if ($specialtyIds === [] || $doctorIdsBySpecialty === []) {
            return [];
        }

        $allDoctorIds = [];
        foreach ($doctorIdsBySpecialty as $docIds) {
            foreach ($docIds as $docId) {
                $allDoctorIds[$docId] = true;
            }
        }

        if ($allDoctorIds === []) {
            return [];
        }

        $hasScheduleAmbulatoryCol = Schema::hasColumn('appointment_schedules', 'ambulatory_id');
        $hasScheduleModalityCol = Schema::hasColumn('appointment_schedules', 'appointment_modality');

        $selectColumns = ['medical_specialty_id', 'doctor_id'];
        if ($hasScheduleModalityCol) {
            $selectColumns[] = 'appointment_modality';
        }

        $query = DB::table('appointment_schedules')
            ->whereIn('medical_specialty_id', $specialtyIds)
            ->whereIn('doctor_id', array_keys($allDoctorIds))
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereDate('end_date', '>=', $today)
            ->whereDate('start_date', '<=', $lastBookableDate);

        if ($hasScheduleAmbulatoryCol) {
            $this->applyBranchScheduleScope($query, $ambulatoryId);
        }

        $rows = $query->select($selectColumns)->distinct()->get();

        $grouped = [];
        foreach ($rows as $row) {
            $specId = (int) $row->medical_specialty_id;
            $docId = (int) $row->doctor_id;

            if (! in_array($docId, $doctorIdsBySpecialty[$specId] ?? [], true)) {
                continue;
            }

            $rawModality = $hasScheduleModalityCol && ! empty($row->appointment_modality)
                ? (string) $row->appointment_modality
                : AppointmentModality::InPerson->value;
            $modalityEnum = AppointmentModality::tryFrom($rawModality) ?? AppointmentModality::InPerson;
            $grouped[$specId][$modalityEnum->value] = $modalityEnum->shortLabel();
        }

        $result = [];
        $order = AppointmentModality::values();
        foreach ($grouped as $specId => $labelsMap) {
            $ordered = [];
            foreach ($order as $value) {
                if (isset($labelsMap[$value])) {
                    $ordered[] = $labelsMap[$value];
                }
            }
            $result[$specId] = $ordered;
        }

        return $result;
    }
}
