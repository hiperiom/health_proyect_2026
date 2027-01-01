<?php

declare(strict_types=1);

namespace App\Services\AssistanceDirectory;

use App\Contracts\AssistanceDirectoryServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\MedicalSpecialty;
use App\Models\NonWorkingDay;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AssistanceDirectoryService implements AssistanceDirectoryServiceInterface
{
    /**
     * @var list<string>
     */
    private const EXCLUDED_BOOKING_STATUSES = [
        AppointmentBookingStatus::Cancelled->value,
        AppointmentBookingStatus::Expired->value,
        'canceled',
    ];

    public function resolveActorBranchContext(User $actor, ?int $requestedAmbulatoryId): array
    {
        $actor->loadMissing(['activeRole']);
        $activeRole = $actor->activeRole ?? $actor->primaryRole();
        $isSuperuser = $activeRole?->slug === Role::SUPERUSER_SLUG;

        if ($isSuperuser) {
            $branches = Ambulatory::query()
                ->where('is_active', true)
                ->whereHas('healthCenter', static fn (Builder $centerQuery) => $centerQuery->where('health_centers.is_active', true))
                ->with('healthCenter:id,name')
                ->orderBy('name')
                ->get(['id', 'health_center_id', 'name', 'code']);

            /** @var list<array{id: int, health_center_id: int, health_center_name: string, name: string, code: ?string}> $availableBranches */
            $availableBranches = array_values(
                $branches
                    ->map(fn (Ambulatory $branch): array => $this->mapBranch($branch))
                    ->all()
            );

            $selected = null;
            if ($requestedAmbulatoryId !== null) {
                $selected = collect($availableBranches)->firstWhere('id', $requestedAmbulatoryId);
            }

            if ($selected === null && $actor->active_ambulatory_id !== null) {
                $selected = collect($availableBranches)->firstWhere('id', (int) $actor->active_ambulatory_id);
            }

            if ($selected === null && $availableBranches !== []) {
                $selected = $availableBranches[0];
            }

            return [
                'branch' => $selected,
                'canSwitchBranch' => count($availableBranches) > 1,
                'availableBranches' => $availableBranches,
                'forbiddenBranchRequested' => false,
            ];
        }

        $authorizedBranch = $this->resolveNonSuperuserBranch($actor);

        if (
            $requestedAmbulatoryId !== null
            && ($authorizedBranch === null || (int) $authorizedBranch['id'] !== $requestedAmbulatoryId)
        ) {
            return [
                'branch' => $authorizedBranch,
                'canSwitchBranch' => false,
                'availableBranches' => [],
                'forbiddenBranchRequested' => true,
            ];
        }

        return [
            'branch' => $authorizedBranch,
            'canSwitchBranch' => false,
            'availableBranches' => [],
            'forbiddenBranchRequested' => false,
        ];
    }

    public function getSpecialtyOptions(int $healthCenterId, int $ambulatoryId, string $date, ?string $search = null): array
    {
        $branchExists = Ambulatory::query()
            ->whereKey($ambulatoryId)
            ->where('health_center_id', $healthCenterId)
            ->where('is_active', true)
            ->whereHas('healthCenter', static fn (Builder $centerQuery) => $centerQuery->where('health_centers.is_active', true))
            ->exists();

        if (! $branchExists) {
            return [];
        }

        $query = MedicalSpecialty::query()
            ->where('medical_specialties.is_active', true)
            ->whereHas('ambulatories', static fn (Builder $branchQuery) => $branchQuery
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
                    ->orWhereHas('parent', static fn (Builder $parentQuery) => $parentQuery->where('name', 'like', $like));
            });
        }

        $specialties = $query
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'image', 'parent_id']);

        if ($specialties->isEmpty()) {
            return [];
        }

        /** @var list<int> $specialtyIds */
        $specialtyIds = array_values($specialties->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $doctorIdsBySpecialty = $this->resolveBranchDoctorIdsBySpecialty($ambulatoryId, $specialtyIds);

        /** @var list<int> $allDoctorIds */
        $allDoctorIds = array_values(
            collect($doctorIdsBySpecialty)
                ->flatten()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->all()
        );

        $metricsByPair = $this->computeOccupancyMetricsByDoctorSpecialty(
            $healthCenterId,
            $ambulatoryId,
            $specialtyIds,
            $allDoctorIds,
            $date,
        );

        /** @var list<array{id: int, name: string, description: ?string, image: ?string, parent_id: ?int, parent_name: ?string, doctors_count: int, doctors_with_agenda_count: int, booked_count: int, total_capacity: int, remaining_count: int, has_agenda_on_date: bool}> $result */
        $result = array_values($specialties
            ->map(function (MedicalSpecialty $specialty) use ($doctorIdsBySpecialty, $metricsByPair): array {
                $specId = (int) $specialty->id;
                $doctorIds = $doctorIdsBySpecialty[$specId] ?? [];

                $doctorsWithAgendaCount = 0;
                $bookedCount = 0;
                $totalCapacity = 0;
                $remainingCount = 0;

                foreach ($doctorIds as $docId) {
                    $pair = $metricsByPair["{$docId}:{$specId}"] ?? null;
                    if ($pair === null) {
                        continue;
                    }

                    if ($pair['hasAgenda']) {
                        $doctorsWithAgendaCount++;
                    }
                    $bookedCount += $pair['bookedCount'];
                    $totalCapacity += $pair['totalCapacity'];
                    $remainingCount += $pair['remainingCount'];
                }

                return [
                    'id' => $specId,
                    'name' => $specialty->name,
                    'description' => $specialty->description,
                    'image' => $specialty->image_url,
                    'parent_id' => $specialty->parent_id !== null ? (int) $specialty->parent_id : null,
                    'parent_name' => $specialty->relationLoaded('parent') ? $specialty->parent?->name : null,
                    'doctors_count' => count($doctorIds),
                    'doctors_with_agenda_count' => $doctorsWithAgendaCount,
                    'booked_count' => $bookedCount,
                    'total_capacity' => $totalCapacity,
                    'remaining_count' => $remainingCount,
                    'has_agenda_on_date' => $doctorsWithAgendaCount > 0 || $bookedCount > 0,
                ];
            })
            ->all());

        return $result;
    }

    public function getDoctorsForSpecialty(
        int $healthCenterId,
        int $ambulatoryId,
        int $medicalSpecialtyId,
        string $date,
        array $filters,
    ): LengthAwarePaginator {
        $specialty = MedicalSpecialty::query()
            ->whereKey($medicalSpecialtyId)
            ->where('is_active', true)
            ->whereHas('ambulatories', static fn (Builder $branchQuery) => $branchQuery
                ->whereKey($ambulatoryId)
                ->where('ambulatories.is_active', true))
            ->first(['id', 'name']);

        $perPage = (int) ($filters['per_page'] ?? 9);
        if (! in_array($perPage, [9, 12, 24, 48], true)) {
            $perPage = 9;
        }
        $page = max(1, (int) ($filters['page'] ?? 1));

        if ($specialty === null) {
            return new LengthAwarePaginator([], 0, $perPage, $page, [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => request()->query(),
            ]);
        }

        $query = Doctor::query()->where('doctors.is_active', true);
        $this->applyDoctorBranchSpecialtyScope($query, $healthCenterId, $ambulatoryId, $medicalSpecialtyId);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = "%{$search}%";
            $matchingPatientDoctorIds = $this->findDoctorIdsByBookedPatientSearch(
                $healthCenterId,
                $ambulatoryId,
                $medicalSpecialtyId,
                $date,
                $like,
            );

            $query->where(function (Builder $builder) use ($like, $matchingPatientDoctorIds): void {
                $builder
                    ->where('license_number', 'like', $like)
                    ->orWhereHas('user', static function (Builder $userQuery) use ($like): void {
                        $userQuery
                            ->where('name', 'like', $like)
                            ->orWhereHas('usersProfile', static function (Builder $profileQuery) use ($like): void {
                                $profileQuery
                                    ->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhere('dni', 'like', $like);
                            });
                    })
                    ->orWhereHas('titles', static fn (Builder $titleQuery) => $titleQuery->where('title', 'like', $like));

                if ($matchingPatientDoctorIds !== []) {
                    $builder->orWhereIn('doctors.id', $matchingPatientDoctorIds);
                }
            });
        }

        /** @var Collection<int, Doctor> $doctors */
        $doctors = $query
            ->with([
                'user.usersProfile',
                'specialties' => static function ($specialtiesQuery): void {
                    $specialtiesQuery
                        ->select('medical_specialties.id', 'name')
                        ->where('medical_specialties.is_active', true)
                        ->orderBy('name');
                },
                'titles',
            ])
            ->get();

        if ($doctors->isEmpty()) {
            return new LengthAwarePaginator([], 0, $perPage, $page, [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => request()->query(),
            ]);
        }

        /** @var list<int> $doctorIds */
        $doctorIds = array_values($doctors->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $metricsByPair = $this->computeOccupancyMetricsByDoctorSpecialty(
            $healthCenterId,
            $ambulatoryId,
            [$medicalSpecialtyId],
            $doctorIds,
            $date,
        );
        $schedulesByDoctor = $this->loadActiveDaySchedules(
            $ambulatoryId,
            $medicalSpecialtyId,
            $doctorIds,
            $date,
        );
        $nonWorkingDaysByDoctor = $this->resolveNonWorkingDaysForDate($date, $medicalSpecialtyId, $doctorIds);

        $mapped = $doctors->map(function (Doctor $doctor) use (
            $medicalSpecialtyId,
            $specialty,
            $metricsByPair,
            $schedulesByDoctor,
            $nonWorkingDaysByDoctor,
        ): array {
            $docId = (int) $doctor->id;
            $metrics = $metricsByPair["{$docId}:{$medicalSpecialtyId}"] ?? [
                'bookedCount' => 0,
                'scheduledCapacity' => 0,
                'totalCapacity' => 0,
                'remainingCount' => 0,
                'hasAgenda' => false,
            ];

            /** @var Collection<int, AppointmentSchedule> $daySchedules */
            $daySchedules = $schedulesByDoctor->get($docId, collect());
            $consultingRooms = $this->extractConsultingRoomsFromSchedules($daySchedules);
            $scheduleRanges = $this->extractScheduleRanges($daySchedules);

            $user = $doctor->relationLoaded('user') ? $doctor->user : null;
            $profile = $user !== null && $user->relationLoaded('usersProfile')
                ? $user->usersProfile->first()
                : null;
            $rawName = trim((string) ($user !== null ? $user->name : 'Médico'));
            $displayName = $this->formatDoctorDisplayName($doctor, $profile, $rawName);

            $totalCapacity = $metrics['totalCapacity'];
            $bookedCount = $metrics['bookedCount'];
            $remainingCount = $metrics['remainingCount'];
            $occupancyPercent = $totalCapacity > 0
                ? (int) min(100, round(($bookedCount / $totalCapacity) * 100))
                : 0;

            return [
                'id' => $docId,
                'name' => $rawName,
                'displayName' => $displayName,
                'initials' => $this->doctorInitials($rawName),
                'photoUrl' => $profile?->photo_url,
                'gender' => $profile?->gender?->value,
                'licenseNumber' => $doctor->license_number,
                'specialtyId' => $medicalSpecialtyId,
                'specialtyName' => $specialty->name,
                'consultingRooms' => $consultingRooms,
                'scheduleRanges' => $scheduleRanges,
                'hasAgenda' => $metrics['hasAgenda'],
                'nonWorkingDayTitle' => $nonWorkingDaysByDoctor[$docId] ?? null,
                'bookedCount' => $bookedCount,
                'remainingCount' => $remainingCount,
                'totalCapacity' => $totalCapacity,
                'occupancyPercent' => $occupancyPercent,
            ];
        });

        $agendaStatus = (string) ($filters['agenda_status'] ?? 'all');
        if ($agendaStatus === 'with_agenda') {
            $mapped = $mapped->filter(static fn (array $item): bool => $item['hasAgenda'] || $item['bookedCount'] > 0);
        } elseif ($agendaStatus === 'with_free_slots') {
            $mapped = $mapped->filter(static fn (array $item): bool => $item['remainingCount'] > 0);
        } elseif ($agendaStatus === 'full') {
            $mapped = $mapped->filter(static fn (array $item): bool => $item['hasAgenda'] && $item['totalCapacity'] > 0 && $item['remainingCount'] === 0);
        } elseif ($agendaStatus === 'no_agenda') {
            $mapped = $mapped->filter(static fn (array $item): bool => ! $item['hasAgenda'] && $item['bookedCount'] === 0);
        }

        $sorted = $mapped
            ->sort(static function (array $a, array $b): int {
                $aHas = ($a['hasAgenda'] || $a['bookedCount'] > 0) ? 1 : 0;
                $bHas = ($b['hasAgenda'] || $b['bookedCount'] > 0) ? 1 : 0;
                if ($aHas !== $bHas) {
                    return $bHas <=> $aHas;
                }
                if ($a['remainingCount'] !== $b['remainingCount']) {
                    return $b['remainingCount'] <=> $a['remainingCount'];
                }
                if ($a['bookedCount'] !== $b['bookedCount']) {
                    return $b['bookedCount'] <=> $a['bookedCount'];
                }

                return strcmp($a['displayName'], $b['displayName']);
            })
            ->values();

        $total = $sorted->count();
        /** @var array<int, array<string, mixed>> $items */
        $items = array_values($sorted->forPage($page, $perPage)->all());

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'query' => request()->query(),
        ]);
    }

    public function getDoctorDailyTurns(
        int $healthCenterId,
        int $ambulatoryId,
        int $medicalSpecialtyId,
        int $doctorId,
        string $date,
    ): ?array {
        $specialty = MedicalSpecialty::query()
            ->whereKey($medicalSpecialtyId)
            ->where('is_active', true)
            ->whereHas('ambulatories', static fn (Builder $branchQuery) => $branchQuery
                ->whereKey($ambulatoryId)
                ->where('ambulatories.is_active', true))
            ->first(['id', 'name']);

        if ($specialty === null) {
            return null;
        }

        $doctorQuery = Doctor::query()
            ->whereKey($doctorId)
            ->where('doctors.is_active', true);

        $this->applyDoctorBranchSpecialtyScope($doctorQuery, $healthCenterId, $ambulatoryId, $medicalSpecialtyId);

        $doctor = $doctorQuery
            ->with(['user.usersProfile'])
            ->first();

        if ($doctor === null) {
            return null;
        }

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $nonWorkingDays = $this->resolveNonWorkingDaysForDate($date, $medicalSpecialtyId, [$doctorId]);
        $nonWorkingDayTitle = $nonWorkingDays[$doctorId] ?? null;

        $bookingsQuery = AppointmentBooking::query()
            ->where('doctor_id', $doctorId)
            ->where('medical_specialty_id', $medicalSpecialtyId)
            ->whereDate('appointment_date', $date)
            ->whereNotIn('status', self::EXCLUDED_BOOKING_STATUSES)
            ->with([
                'patient.usersProfile',
                'appointmentSlot:id,start_time,end_time,consulting_room,appointment_modality,visibility',
            ])
            ->orderByRaw('CASE WHEN arrival_order IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('arrival_order')
            ->orderBy('appointment_time')
            ->orderByRaw('CASE WHEN queue_number IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('queue_number')
            ->orderBy('id');

        $this->applyBookingBranchScope($bookingsQuery, $healthCenterId, $ambulatoryId);

        /** @var Collection<int, AppointmentBooking> $bookings */
        $bookings = $bookingsQuery->get();

        $slots = $this->loadDoctorAttentionSlots($ambulatoryId, $medicalSpecialtyId, $doctorId, $date);
        $schedulesByDoctor = $this->loadActiveDaySchedules($ambulatoryId, $medicalSpecialtyId, [$doctorId], $date);
        /** @var Collection<int, AppointmentSchedule> $daySchedules */
        $daySchedules = $schedulesByDoctor->get($doctorId, collect());

        $scheduledCapacity = 0;
        if ($slots->isNotEmpty()) {
            $scheduledCapacity = (int) $slots->sum('capacity');
        } elseif ($nonWorkingDayTitle === null && $daySchedules->isNotEmpty()) {
            $scheduledCapacity = $this->computeScheduleDailyCapacity($daySchedules);
        }

        $bookedCount = $bookings->count();
        $totalCapacity = max($scheduledCapacity, $bookedCount);
        $remainingCount = max(0, $totalCapacity - $bookedCount);
        $hasAgenda = $scheduledCapacity > 0;

        $patients = $bookings
            ->values()
            ->map(fn (AppointmentBooking $booking, int $index): array => $this->mapBookingToPatientTurn(
                $booking,
                $index + 1,
                $clinicTimezone,
            ))
            ->all();

        $emptySlots = $this->buildEmptySlots(
            slots: $slots,
            bookings: $bookings,
            daySchedules: $daySchedules,
            remainingCount: $remainingCount,
            startingTurnNumber: $bookedCount + 1,
        );

        $user = $doctor->relationLoaded('user') ? $doctor->user : null;
        $profile = $user !== null && $user->relationLoaded('usersProfile')
            ? $user->usersProfile->first()
            : null;
        $rawName = trim((string) ($user !== null ? $user->name : 'Médico'));

        $consultingRooms = $slots->isNotEmpty()
            ? $slots->pluck('consulting_room')->filter(static fn ($room): bool => is_string($room) && trim($room) !== '')->map(static fn (string $room): string => trim($room))->unique()->values()->all()
            : $this->extractConsultingRoomsFromSchedules($daySchedules);

        return [
            'doctor' => [
                'id' => (int) $doctor->id,
                'name' => $rawName,
                'displayName' => $this->formatDoctorDisplayName($doctor, $profile, $rawName),
                'initials' => $this->doctorInitials($rawName),
                'photoUrl' => $profile?->photo_url,
                'licenseNumber' => $doctor->license_number,
                'specialtyId' => (int) $specialty->id,
                'specialtyName' => $specialty->name,
                'consultingRooms' => $consultingRooms,
                'scheduleRanges' => $this->extractScheduleRanges($daySchedules),
            ],
            'date' => $date,
            'hasAgenda' => $hasAgenda,
            'nonWorkingDayTitle' => $nonWorkingDayTitle,
            'summary' => [
                'bookedCount' => $bookedCount,
                'remainingCount' => count($emptySlots),
                'totalCapacity' => $totalCapacity,
                'occupancyPercent' => $totalCapacity > 0
                    ? (int) min(100, round(($bookedCount / $totalCapacity) * 100))
                    : 0,
            ],
            'patients' => $patients,
            'emptySlots' => $emptySlots,
        ];
    }

    /**
     * @return array{id: int, health_center_id: int, health_center_name: string, name: string, code: ?string}|null
     */
    private function resolveNonSuperuserBranch(User $actor): ?array
    {
        if ($actor->active_ambulatory_id !== null) {
            $branch = Ambulatory::query()
                ->whereKey((int) $actor->active_ambulatory_id)
                ->where('is_active', true)
                ->whereHas('healthCenter', static fn (Builder $centerQuery) => $centerQuery->where('health_centers.is_active', true))
                ->with('healthCenter:id,name')
                ->first(['id', 'health_center_id', 'name', 'code']);

            if ($branch !== null) {
                return $this->mapBranch($branch);
            }
        }

        $staff = $actor->assistanceStaff()->first();
        if ($staff !== null) {
            $staffBranches = $staff->ambulatories()
                ->where('ambulatories.is_active', true)
                ->whereHas('healthCenter', static fn (Builder $centerQuery) => $centerQuery->where('health_centers.is_active', true))
                ->with('healthCenter:id,name')
                ->get(['ambulatories.id', 'ambulatories.health_center_id', 'ambulatories.name', 'ambulatories.code']);

            if ($staffBranches->count() === 1) {
                $only = $staffBranches->first();

                return $only !== null ? $this->mapBranch($only) : null;
            }
        }

        if ($actor->active_health_center_id !== null) {
            $centerBranches = Ambulatory::query()
                ->where('health_center_id', (int) $actor->active_health_center_id)
                ->where('is_active', true)
                ->whereHas('healthCenter', static fn (Builder $centerQuery) => $centerQuery->where('health_centers.is_active', true))
                ->with('healthCenter:id,name')
                ->get(['id', 'health_center_id', 'name', 'code']);

            if ($centerBranches->count() === 1) {
                $only = $centerBranches->first();

                return $only !== null ? $this->mapBranch($only) : null;
            }
        }

        return null;
    }

    /**
     * @return array{id: int, health_center_id: int, health_center_name: string, name: string, code: ?string}
     */
    private function mapBranch(Ambulatory $branch): array
    {
        return [
            'id' => (int) $branch->id,
            'health_center_id' => (int) $branch->health_center_id,
            'health_center_name' => (string) ($branch->healthCenter !== null ? $branch->healthCenter->name : ''),
            'name' => $branch->name,
            'code' => $branch->code,
        ];
    }

    /**
     * @param  list<int>  $specialtyIds
     * @param  list<int>  $doctorIds
     * @return array<string, array{bookedCount: int, scheduledCapacity: int, totalCapacity: int, remainingCount: int, hasAgenda: bool}>
     */
    private function computeOccupancyMetricsByDoctorSpecialty(
        int $healthCenterId,
        int $ambulatoryId,
        array $specialtyIds,
        array $doctorIds,
        string $date,
    ): array {
        if ($specialtyIds === [] || $doctorIds === []) {
            return [];
        }

        $bookingCounts = [];
        foreach (DB::table('appointment_bookings')
            ->whereIn('doctor_id', $doctorIds)
            ->whereIn('medical_specialty_id', $specialtyIds)
            ->whereDate('appointment_date', $date)
            ->whereNull('deleted_at')
            ->whereNotIn('status', self::EXCLUDED_BOOKING_STATUSES)
            ->where(static function ($branchScope) use ($healthCenterId, $ambulatoryId): void {
                $branchScope
                    ->where('ambulatory_id', $ambulatoryId)
                    ->orWhere(static function ($legacy) use ($healthCenterId): void {
                        $legacy
                            ->whereNull('ambulatory_id')
                            ->where(static function ($centerScope) use ($healthCenterId): void {
                                $centerScope
                                    ->where('health_center_id', $healthCenterId)
                                    ->orWhereNull('health_center_id');
                            });
                    });
            })
            ->selectRaw('doctor_id, medical_specialty_id, COUNT(*) AS booked_count')
            ->groupBy('doctor_id', 'medical_specialty_id')
            ->get() as $row) {
            $bookingCounts[((int) $row->doctor_id).':'.((int) $row->medical_specialty_id)] = (int) $row->booked_count;
        }

        $slotRowsQuery = DB::table('appointment_slots as sl')
            ->join('appointment_schedules as sch', 'sch.id', '=', 'sl.appointment_schedule_id')
            ->whereIn('sl.doctor_id', $doctorIds)
            ->whereIn('sl.medical_specialty_id', $specialtyIds)
            ->whereDate('sl.slot_date', $date)
            ->where('sl.slot_type', SlotType::Attention->value)
            ->whereIn('sl.status', [SlotStatus::Available->value, SlotStatus::Booked->value])
            ->where('sl.capacity', '>', 0)
            ->where('sch.is_active', true)
            ->whereNull('sch.deleted_at');

        if (Schema::hasColumn('appointment_slots', 'ambulatory_id')) {
            $slotRowsQuery->where(static function ($branchScope) use ($ambulatoryId): void {
                $branchScope
                    ->where('sl.ambulatory_id', $ambulatoryId)
                    ->orWhereNull('sl.ambulatory_id');
            });
        }

        $slotTotals = [];
        foreach ($slotRowsQuery
            ->selectRaw('sl.doctor_id, sl.medical_specialty_id, SUM(sl.capacity) AS total_capacity')
            ->groupBy('sl.doctor_id', 'sl.medical_specialty_id')
            ->get() as $row) {
            $slotTotals[((int) $row->doctor_id).':'.((int) $row->medical_specialty_id)] = (int) $row->total_capacity;
        }

        $dayOfWeekIso = CarbonImmutable::parse($date)->dayOfWeekIso;
        $schedulesQuery = AppointmentSchedule::query()
            ->whereIn('doctor_id', $doctorIds)
            ->whereIn('medical_specialty_id', $specialtyIds)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date);

        if (Schema::hasColumn('appointment_schedules', 'ambulatory_id')) {
            $this->applyBranchScope($schedulesQuery, $ambulatoryId);
        }

        /** @var Collection<string, Collection<int, AppointmentSchedule>> $schedulesByPair */
        $schedulesByPair = $schedulesQuery
            ->get([
                'doctor_id',
                'medical_specialty_id',
                'patients_per_hour',
                'start_time',
                'end_time',
                'break_start_time',
                'break_end_time',
                'work_days',
            ])
            ->filter(fn (AppointmentSchedule $schedule): bool => $this->scheduleWorksOnDay($schedule, $dayOfWeekIso))
            ->groupBy(static fn (AppointmentSchedule $schedule): string => ((int) $schedule->doctor_id).':'.((int) $schedule->medical_specialty_id));

        $nonWorkingBySpecialty = [];
        foreach ($specialtyIds as $specId) {
            $nonWorkingBySpecialty[$specId] = $this->resolveNonWorkingDaysForDate($date, $specId, $doctorIds);
        }

        $metrics = [];
        foreach ($doctorIds as $docId) {
            foreach ($specialtyIds as $specId) {
                $key = "{$docId}:{$specId}";
                $bookedCount = $bookingCounts[$key] ?? 0;

                if (isset($slotTotals[$key]) && $slotTotals[$key] > 0) {
                    $scheduledCapacity = $slotTotals[$key];
                } elseif (isset($nonWorkingBySpecialty[$specId][$docId])) {
                    $scheduledCapacity = 0;
                } else {
                    $pairSchedules = $schedulesByPair->get($key, collect());
                    $scheduledCapacity = $this->computeScheduleDailyCapacity($pairSchedules);
                }

                $totalCapacity = max($scheduledCapacity, $bookedCount);
                $remainingCount = max(0, $totalCapacity - $bookedCount);

                $metrics[$key] = [
                    'bookedCount' => $bookedCount,
                    'scheduledCapacity' => $scheduledCapacity,
                    'totalCapacity' => $totalCapacity,
                    'remainingCount' => $remainingCount,
                    'hasAgenda' => $scheduledCapacity > 0,
                ];
            }
        }

        return $metrics;
    }

    /**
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
                    ->whereHas('healthCenter', static fn (Builder $centerQuery) => $centerQuery->where('health_centers.is_active', true));
            })
            ->whereHas('specialties', static function (Builder $specQuery) use ($specialtyId): void {
                $specQuery
                    ->whereKey($specialtyId)
                    ->where('medical_specialties.is_active', true);
            })
            ->where(static function (Builder $specAssign) use ($ambulatoryId, $specialtyId): void {
                $specAssign
                    ->whereDoesntHave('branchSpecialtyAssignments', static fn (Builder $q) => $q->where('ambulatory_id', $ambulatoryId))
                    ->orWhereHas('branchSpecialtyAssignments', static fn (Builder $q) => $q
                        ->where('ambulatory_id', $ambulatoryId)
                        ->where('medical_specialty_id', $specialtyId));
            });
    }

    /**
     * @param  Builder<AppointmentBooking>  $query
     */
    private function applyBookingBranchScope(Builder $query, int $healthCenterId, int $ambulatoryId): void
    {
        $query->where(static function (Builder $branchScope) use ($healthCenterId, $ambulatoryId): void {
            $branchScope
                ->where('ambulatory_id', $ambulatoryId)
                ->orWhere(static function (Builder $legacy) use ($healthCenterId): void {
                    $legacy
                        ->whereNull('ambulatory_id')
                        ->where(static function (Builder $centerScope) use ($healthCenterId): void {
                            $centerScope
                                ->where('health_center_id', $healthCenterId)
                                ->orWhereNull('health_center_id');
                        });
                });
        });
    }

    /**
     * @param  Builder<*>  $query
     */
    private function applyBranchScope(Builder $query, int $ambulatoryId): void
    {
        $query->where(static function (Builder $branchScope) use ($ambulatoryId): void {
            $branchScope
                ->where('ambulatory_id', $ambulatoryId)
                ->orWhereNull('ambulatory_id');
        });
    }

    /**
     * @return list<int>
     */
    private function findDoctorIdsByBookedPatientSearch(
        int $healthCenterId,
        int $ambulatoryId,
        int $specialtyId,
        string $date,
        string $like,
    ): array {
        $query = AppointmentBooking::query()
            ->where('medical_specialty_id', $specialtyId)
            ->whereDate('appointment_date', $date)
            ->whereNotIn('status', self::EXCLUDED_BOOKING_STATUSES)
            ->whereNotNull('doctor_id')
            ->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('code', 'like', $like)
                    ->orWhereHas('patient', static function (Builder $patientQuery) use ($like): void {
                        $patientQuery
                            ->where('name', 'like', $like)
                            ->orWhereHas('usersProfile', static function (Builder $profileQuery) use ($like): void {
                                $profileQuery
                                    ->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhere('dni', 'like', $like);
                            });
                    });
            });

        $this->applyBookingBranchScope($query, $healthCenterId, $ambulatoryId);

        /** @var list<int> $ids */
        $ids = array_values(
            $query
                ->distinct()
                ->pluck('doctor_id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
        );

        return $ids;
    }

    /**
     * @param  list<int>  $doctorIds
     * @return Collection<int|string, Collection<int, AppointmentSchedule>>
     */
    private function loadActiveDaySchedules(
        int $ambulatoryId,
        int $specialtyId,
        array $doctorIds,
        string $date,
    ): Collection {
        if ($doctorIds === []) {
            return collect();
        }

        $dayOfWeekIso = CarbonImmutable::parse($date)->dayOfWeekIso;
        $query = AppointmentSchedule::query()
            ->whereIn('doctor_id', $doctorIds)
            ->where('medical_specialty_id', $specialtyId)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date);

        if (Schema::hasColumn('appointment_schedules', 'ambulatory_id')) {
            $this->applyBranchScope($query, $ambulatoryId);
        }

        $grouped = $query
            ->orderBy('start_time')
            ->orderBy('id')
            ->get([
                'id',
                'doctor_id',
                'medical_specialty_id',
                'consulting_room',
                'appointment_modality',
                'visibility',
                'patients_per_hour',
                'start_time',
                'end_time',
                'break_start_time',
                'break_end_time',
                'work_days',
            ])
            ->filter(fn (AppointmentSchedule $schedule): bool => $this->scheduleWorksOnDay($schedule, $dayOfWeekIso))
            ->groupBy(static fn (AppointmentSchedule $schedule): int => (int) $schedule->doctor_id);

        /** @var Collection<int|string, Collection<int, AppointmentSchedule>> $result */
        $result = $grouped
            ->map(static fn (Collection $items): Collection => $items->values()->toBase())
            ->toBase();

        return $result;
    }

    /**
     * @return Collection<int, AppointmentSlot>
     */
    private function loadDoctorAttentionSlots(
        int $ambulatoryId,
        int $specialtyId,
        int $doctorId,
        string $date,
    ): Collection {
        $query = AppointmentSlot::query()
            ->where('doctor_id', $doctorId)
            ->where('medical_specialty_id', $specialtyId)
            ->whereDate('slot_date', $date)
            ->where('slot_type', SlotType::Attention->value)
            ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
            ->where('capacity', '>', 0)
            ->whereHas('schedule', static fn (Builder $q) => $q->where('is_active', true));

        if (Schema::hasColumn('appointment_slots', 'ambulatory_id')) {
            $this->applyBranchScope($query, $ambulatoryId);
        }

        return $query
            ->orderBy('start_time')
            ->orderBy('id')
            ->get([
                'id',
                'appointment_schedule_id',
                'consulting_room',
                'start_time',
                'end_time',
                'appointment_modality',
                'visibility',
                'capacity',
                'status',
            ]);
    }

    /**
     * @param  list<int>  $doctorIds
     * @return array<int, string>
     */
    private function resolveNonWorkingDaysForDate(string $date, int $specialtyId, array $doctorIds): array
    {
        if (! Schema::hasTable('non_working_days') || $doctorIds === []) {
            return [];
        }

        $parsed = CarbonImmutable::parse($date);
        $month = $parsed->month;
        $day = $parsed->day;

        $entries = NonWorkingDay::query()
            ->where(static function (Builder $dateQuery) use ($date, $month, $day): void {
                $dateQuery
                    ->whereDate('date', $date)
                    ->orWhere(static function (Builder $recurringQuery) use ($month, $day): void {
                        $recurringQuery
                            ->where('is_recurring', true)
                            ->whereMonth('date', $month)
                            ->whereDay('date', $day);
                    });
            })
            ->where(static function (Builder $scopeQuery) use ($specialtyId, $doctorIds): void {
                $scopeQuery
                    ->where(static function (Builder $global): void {
                        $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                    })
                    ->orWhere(static function (Builder $specialtyScope) use ($specialtyId): void {
                        $specialtyScope->whereNull('doctor_id')->where('medical_specialty_id', $specialtyId);
                    })
                    ->orWhereIn('doctor_id', $doctorIds);
            })
            ->get(['title', 'doctor_id', 'medical_specialty_id']);

        if ($entries->isEmpty()) {
            return [];
        }

        $result = [];
        $globalEntry = $entries->first(static fn (NonWorkingDay $nwd): bool => $nwd->doctor_id === null && $nwd->medical_specialty_id === null);
        $specialtyEntry = $entries->first(static fn (NonWorkingDay $nwd): bool => $nwd->doctor_id === null && (int) $nwd->medical_specialty_id === $specialtyId);

        foreach ($doctorIds as $docId) {
            $doctorEntry = $entries->first(static fn (NonWorkingDay $nwd): bool => $nwd->doctor_id !== null && (int) $nwd->doctor_id === $docId);
            $matched = $doctorEntry ?? $specialtyEntry ?? $globalEntry;

            if ($matched !== null) {
                $result[$docId] = (string) $matched->title;
            }
        }

        return $result;
    }

    /**
     * @param  Collection<int, AppointmentBooking>  $bookings
     * @param  Collection<int, AppointmentSlot>  $slots
     * @param  Collection<int, AppointmentSchedule>  $daySchedules
     * @return list<array<string, mixed>>
     */
    private function buildEmptySlots(
        Collection $slots,
        Collection $bookings,
        Collection $daySchedules,
        int $remainingCount,
        int $startingTurnNumber,
    ): array {
        if ($remainingCount <= 0) {
            return [];
        }

        $emptySlots = [];
        $turnNumber = $startingTurnNumber;

        if ($slots->isNotEmpty()) {
            $remainingBySlotId = [];
            foreach ($slots as $slot) {
                $remainingBySlotId[(int) $slot->id] = max(0, (int) $slot->capacity);
            }

            $unmatchedBookings = [];
            foreach ($bookings as $booking) {
                $slotId = $booking->appointment_slot_id !== null ? (int) $booking->appointment_slot_id : null;
                if ($slotId !== null && isset($remainingBySlotId[$slotId]) && $remainingBySlotId[$slotId] > 0) {
                    $remainingBySlotId[$slotId]--;
                } else {
                    $unmatchedBookings[] = $booking;
                }
            }

            // Match bookings without a direct slot link by time range first.
            $stillUnmatched = 0;
            foreach ($unmatchedBookings as $booking) {
                $bookingMinutes = $this->timeToMinutes($booking->appointment_time);
                $matched = false;

                if ($bookingMinutes !== null) {
                    foreach ($slots as $slot) {
                        $slotId = (int) $slot->id;
                        if (($remainingBySlotId[$slotId] ?? 0) <= 0) {
                            continue;
                        }

                        $startMinutes = $this->timeToMinutes($slot->start_time);
                        $endMinutes = $this->timeToMinutes($slot->end_time);

                        if ($startMinutes !== null && $endMinutes !== null && $bookingMinutes >= $startMinutes && $bookingMinutes < $endMinutes) {
                            $remainingBySlotId[$slotId]--;
                            $matched = true;
                            break;
                        }
                    }
                }

                if (! $matched) {
                    $stillUnmatched++;
                }
            }

            // Consume any remaining unmatched bookings sequentially to preserve exact total.
            if ($stillUnmatched > 0) {
                foreach ($slots as $slot) {
                    if ($stillUnmatched <= 0) {
                        break;
                    }

                    $slotId = (int) $slot->id;
                    $available = $remainingBySlotId[$slotId] ?? 0;
                    if ($available <= 0) {
                        continue;
                    }

                    $deduct = min($available, $stillUnmatched);
                    $remainingBySlotId[$slotId] -= $deduct;
                    $stillUnmatched -= $deduct;
                }
            }

            foreach ($slots as $slot) {
                $slotId = (int) $slot->id;
                $freeUnits = $remainingBySlotId[$slotId] ?? 0;
                $modality = $slot->appointment_modality instanceof AppointmentModality
                    ? $slot->appointment_modality
                    : AppointmentModality::InPerson;
                $visibility = $slot->visibility;

                $startFormatted = $this->formatTime12h($slot->start_time);
                $endFormatted = $this->formatTime12h($slot->end_time);

                for ($i = 0; $i < $freeUnits && count($emptySlots) < $remainingCount; $i++) {
                    $emptySlots[] = [
                        'key' => "slot-{$slotId}-{$i}",
                        'slotId' => $slotId,
                        'turnNumber' => $turnNumber++,
                        'startTime' => substr((string) $slot->start_time, 0, 5),
                        'endTime' => substr((string) $slot->end_time, 0, 5),
                        'timeRangeFormatted' => "{$startFormatted} – {$endFormatted}",
                        'consultingRoom' => $slot->consulting_room,
                        'modality' => $modality->value,
                        'modalityLabel' => $modality->shortLabel(),
                        'visibility' => $visibility->value,
                        'visibilityLabel' => $visibility->label(),
                    ];
                }
            }
        }

        // Fallback when capacity comes from schedule calculation (or slots were fewer than remaining).
        $fallbackSchedule = $daySchedules->first();
        $fallbackRange = $fallbackSchedule !== null
            ? $this->formatTime12h($fallbackSchedule->start_time).' – '.$this->formatTime12h($fallbackSchedule->end_time)
            : 'Horario por definir';
        $rawFallbackModality = $fallbackSchedule?->getAttribute('appointment_modality');
        $fallbackModality = $rawFallbackModality instanceof AppointmentModality
            ? $rawFallbackModality
            : (is_string($rawFallbackModality) ? (AppointmentModality::tryFrom($rawFallbackModality) ?? AppointmentModality::InPerson) : AppointmentModality::InPerson);

        $rawFallbackVisibility = $fallbackSchedule?->getAttribute('visibility');
        $fallbackVisibility = $rawFallbackVisibility instanceof SlotVisibility
            ? $rawFallbackVisibility
            : (is_string($rawFallbackVisibility) ? (SlotVisibility::tryFrom($rawFallbackVisibility) ?? SlotVisibility::Public) : SlotVisibility::Public);

        while (count($emptySlots) < $remainingCount) {
            $idx = count($emptySlots) + 1;
            $emptySlots[] = [
                'key' => "schedule-free-{$turnNumber}-{$idx}",
                'slotId' => null,
                'turnNumber' => $turnNumber++,
                'startTime' => $fallbackSchedule !== null ? substr((string) $fallbackSchedule->start_time, 0, 5) : null,
                'endTime' => $fallbackSchedule !== null ? substr((string) $fallbackSchedule->end_time, 0, 5) : null,
                'timeRangeFormatted' => $fallbackRange,
                'consultingRoom' => $fallbackSchedule?->consulting_room,
                'modality' => $fallbackModality->value,
                'modalityLabel' => $fallbackModality->shortLabel(),
                'visibility' => $fallbackVisibility->value,
                'visibilityLabel' => $fallbackVisibility->label(),
            ];
        }

        return $emptySlots;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapBookingToPatientTurn(
        AppointmentBooking $booking,
        int $fallbackTurnNumber,
        string $clinicTimezone,
    ): array {
        $patient = $booking->relationLoaded('patient') ? $booking->patient : null;
        $profile = $patient !== null && $patient->relationLoaded('usersProfile')
            ? $patient->usersProfile->first()
            : null;
        $statusEnum = $booking->statusEnum();
        $modalityEnum = $booking->appointment_modality instanceof AppointmentModality
            ? $booking->appointment_modality
            : AppointmentModality::InPerson;

        $patientName = trim((string) (
            $profile !== null && (trim((string) $profile->first_name) !== '' || trim((string) $profile->last_name) !== '')
                ? trim("{$profile->first_name} {$profile->last_name}")
                : ($patient !== null ? $patient->name : 'Paciente')
        ));

        $dni = null;
        if ($profile !== null && trim((string) $profile->dni) !== '') {
            $rawNat = $profile->nacionality;
            $nationality = $rawNat instanceof \BackedEnum
                ? (string) $rawNat->value
                : trim((string) $rawNat);
            $dni = $nationality !== '' ? "{$nationality}-{$profile->dni}" : (string) $profile->dni;
        }

        $slot = $booking->relationLoaded('appointmentSlot') ? $booking->appointmentSlot : null;

        return [
            'id' => (int) $booking->id,
            'code' => (string) $booking->code,
            'turnNumber' => $booking->arrival_order ?? $booking->queue_number ?? $fallbackTurnNumber,
            'arrivalOrder' => $booking->arrival_order,
            'queueNumber' => $booking->queue_number,
            'appointmentTime' => $booking->appointment_time !== null ? substr((string) $booking->appointment_time, 0, 5) : null,
            'appointmentTimeFormatted' => $this->formatTime12h($booking->appointment_time),
            'status' => $statusEnum->value,
            'statusLabel' => $statusEnum->label(),
            'statusTone' => $statusEnum->badgeTone(),
            'modality' => $modalityEnum->value,
            'modalityLabel' => $modalityEnum->shortLabel(),
            'patientName' => $patientName,
            'patientDni' => $dni,
            'patientAge' => $this->formatPatientAge($profile?->birth_date, $clinicTimezone),
            'patientPhone' => $profile?->phone_mobile ?: $profile?->phone_landline,
            'consultationReason' => $booking->consultation_reason,
            'consultingRoom' => $slot?->consulting_room,
        ];
    }

    /**
     * @param  Collection<int, AppointmentSchedule>  $schedules
     */
    private function computeScheduleDailyCapacity(Collection $schedules): int
    {
        $total = 0;

        foreach ($schedules as $schedule) {
            $patientsPerHour = (int) $schedule->patients_per_hour;
            if ($patientsPerHour <= 0) {
                continue;
            }

            $startMinutes = $this->timeToMinutes($schedule->start_time);
            $endMinutes = $this->timeToMinutes($schedule->end_time);

            if ($startMinutes === null || $endMinutes === null || $endMinutes <= $startMinutes) {
                continue;
            }

            $activeMinutes = $endMinutes - $startMinutes;
            $breakStart = $this->timeToMinutes($schedule->break_start_time);
            $breakEnd = $this->timeToMinutes($schedule->break_end_time);

            if ($breakStart !== null && $breakEnd !== null && $breakEnd > $breakStart) {
                $overlapStart = max($startMinutes, $breakStart);
                $overlapEnd = min($endMinutes, $breakEnd);
                if ($overlapEnd > $overlapStart) {
                    $activeMinutes -= ($overlapEnd - $overlapStart);
                }
            }

            if ($activeMinutes > 0) {
                $total += (int) floor(($activeMinutes / 60) * $patientsPerHour);
            }
        }

        return $total;
    }

    private function scheduleWorksOnDay(AppointmentSchedule $schedule, int $dayOfWeekIso): bool
    {
        $workDays = $schedule->getAttribute('work_days');

        if (! is_array($workDays) || $workDays === []) {
            return true;
        }

        return in_array($dayOfWeekIso, array_map('intval', $workDays), true);
    }

    /**
     * @param  Collection<int, AppointmentSchedule>  $schedules
     * @return list<string>
     */
    private function extractConsultingRoomsFromSchedules(Collection $schedules): array
    {
        /** @var list<string> $rooms */
        $rooms = array_values(
            $schedules
                ->pluck('consulting_room')
                ->filter(static fn ($room): bool => is_string($room) && trim($room) !== '')
                ->map(static fn (string $room): string => trim($room))
                ->unique()
                ->all()
        );

        return $rooms;
    }

    /**
     * @param  Collection<int, AppointmentSchedule>  $schedules
     * @return list<string>
     */
    private function extractScheduleRanges(Collection $schedules): array
    {
        /** @var list<string> $ranges */
        $ranges = array_values(
            $schedules
                ->map(fn (AppointmentSchedule $schedule): string => $this->formatTime12h($schedule->start_time).' – '.$this->formatTime12h($schedule->end_time))
                ->unique()
                ->all()
        );

        return $ranges;
    }

    private function formatDoctorDisplayName(Doctor $doctor, ?UsersProfile $profile, string $rawName): string
    {
        $cleaned = trim((string) preg_replace(
            '/^(?:dr\.?|dra\.?|lic\.?|licda\.?|od\.?|bioan\.?|t\.?\s*s\.?\s*u\.?|msc\.?|esp\.?)\s+/iu',
            '',
            $rawName,
        ));

        if ($profile !== null && trim((string) $profile->first_name) !== '' && trim((string) $profile->last_name) !== '') {
            $firstWord = explode(' ', trim((string) $profile->first_name))[0];
            $lastWord = explode(' ', trim((string) $profile->last_name))[0];
            $cleaned = trim("{$firstWord} {$lastWord}");
        }

        $prefix = $doctor->resolvedPrefix($profile);

        return $cleaned !== '' ? "{$prefix} {$cleaned}" : "{$prefix} Médico";
    }

    private function doctorInitials(string $name): string
    {
        $cleaned = trim((string) preg_replace('/^(?:dr\.?|dra\.?)\s+/iu', '', $name));
        $parts = preg_split('/\s+/', $cleaned) ?: [];
        $initials = '';

        foreach ($parts as $part) {
            if ($part !== '') {
                $initials .= mb_substr($part, 0, 1);
            }
            if (mb_strlen($initials) >= 2) {
                break;
            }
        }

        return mb_strtoupper($initials) ?: 'MD';
    }

    private function formatPatientAge(?CarbonInterface $birthDate, string $clinicTimezone): ?string
    {
        if ($birthDate === null) {
            return null;
        }

        $today = CarbonImmutable::now($clinicTimezone)->startOfDay();
        $birth = CarbonImmutable::instance($birthDate)->startOfDay();

        if ($birth->gt($today)) {
            return null;
        }

        $years = (int) $birth->diffInYears($today);
        if ($years >= 1) {
            return $years === 1 ? '1 año' : "{$years} años";
        }

        $months = (int) $birth->diffInMonths($today);
        if ($months >= 1) {
            return $months === 1 ? '1 mes' : "{$months} meses";
        }

        return '< 1 mes';
    }

    private function timeToMinutes(?string $time): ?int
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})/', trim($time), $matches) !== 1) {
            return null;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    private function formatTime12h(?string $rawTime): string
    {
        if ($rawTime === null || trim($rawTime) === '') {
            return '--:--';
        }

        $trimmed = substr(trim($rawTime), 0, 5);
        $parsed = CarbonImmutable::createFromFormat('H:i', $trimmed);

        if (! $parsed instanceof CarbonImmutable) {
            return $trimmed;
        }

        return $parsed->format('h:i A');
    }
}
