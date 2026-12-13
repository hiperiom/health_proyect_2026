<?php

namespace App\Services\AppointmentOrganizer;

use App\Contracts\AppointmentOrganizerServiceInterface;
use App\Contracts\NonWorkingDayServiceInterface;
use App\Enums\AppointmentModality;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Models\Ambulatory;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\ConsultingRoom;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\NonWorkingDay;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentOrganizerService implements AppointmentOrganizerServiceInterface
{
    public function __construct(
        protected NonWorkingDayServiceInterface $nonWorkingDays,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rangeStart: string,
     *     rangeEnd: string,
     *     slots: list<array<string, mixed>>,
     *     dailySummary: array<string, array{publicCount: int, privateCount: int, breakCount: int, bookedCount: int}>,
     *     schedules: list<array<string, mixed>>,
     *     nonWorkingDays: list<array<string, mixed>>,
     *     stats: array{totalAttention: int, publicSlots: int, privateSlots: int, breakBlocks: int, nonWorkingInRange: int},
     * }
     */
    public function getCalendarData(array $filters): array
    {
        $view = (string) ($filters['view'] ?? 'week');
        $anchor = $this->parseDateOrToday($filters['date'] ?? null);

        [$rangeStart, $rangeEnd] = $this->resolveVisibleRange($view, $anchor);

        $specialtyId = ! empty($filters['medical_specialty_id']) && is_numeric($filters['medical_specialty_id'])
            ? (int) $filters['medical_specialty_id']
            : null;
        $doctorId = ! empty($filters['doctor_id']) && is_numeric($filters['doctor_id'])
            ? (int) $filters['doctor_id']
            : null;
        $visibility = in_array(($filters['visibility'] ?? ''), ['public', 'private'], true)
            ? (string) $filters['visibility']
            : null;

        $slotQuery = AppointmentSlot::query()
            ->whereBetween('slot_date', [$rangeStart->toDateString(), $rangeEnd->toDateString()])
            ->when($specialtyId !== null, fn ($q) => $q->where('medical_specialty_id', $specialtyId))
            ->when($doctorId !== null, fn ($q) => $q->where('doctor_id', $doctorId))
            ->when($visibility !== null, function ($q) use ($visibility): void {
                $q->where(function ($inner) use ($visibility): void {
                    $inner->where('visibility', $visibility)
                        ->orWhere('slot_type', SlotType::Break->value);
                });
            });

        // For multi-month views (bimonthly, quarterly, semiannual, annual), return compact daily summaries
        // so rendering 60–365 days remains instant without flooding the Inertia payload with thousands of nodes.
        $isMultiMonth = in_array($view, ['bimonthly', 'quarterly', 'semiannual', 'annual'], true);

        $slots = [];
        $dailySummary = [];
        $publicSlots = 0;
        $privateSlots = 0;
        $breakBlocks = 0;

        if ($isMultiMonth) {
            $rows = (clone $slotQuery)
                ->selectRaw("
                    slot_date,
                    SUM(CASE WHEN slot_type = 'attention' AND visibility = 'public' THEN 1 ELSE 0 END) AS public_count,
                    SUM(CASE WHEN slot_type = 'attention' AND visibility = 'private' THEN 1 ELSE 0 END) AS private_count,
                    SUM(CASE WHEN slot_type = 'break' THEN 1 ELSE 0 END) AS break_count,
                    SUM(CASE WHEN slot_type = 'attention' AND status = 'booked' THEN 1 ELSE 0 END) AS booked_count
                ")
                ->groupBy('slot_date')
                ->orderBy('slot_date')
                ->get();

            foreach ($rows as $row) {
                $dateKey = CarbonImmutable::parse($row->slot_date)->toDateString();
                $pub = (int) $row->public_count;
                $priv = (int) $row->private_count;
                $brk = (int) $row->break_count;
                $booked = (int) $row->booked_count;

                $dailySummary[$dateKey] = [
                    'publicCount' => $pub,
                    'privateCount' => $priv,
                    'breakCount' => $brk,
                    'bookedCount' => $booked,
                ];

                $publicSlots += $pub;
                $privateSlots += $priv;
                $breakBlocks += $brk;
            }
        } else {
            $slotModels = (clone $slotQuery)
                ->with([
                    'healthCenter:id,name',
                    'ambulatory:id,name',
                    'medicalSpecialty:id,name',
                    'doctor.user:id,name',
                    'schedule:id,name,patients_per_hour',
                ])
                ->orderBy('slot_date')
                ->orderBy('start_time')
                ->orderBy('id')
                ->get();

            foreach ($slotModels as $slot) {
                $dateKey = $slot->slot_date->toDateString();
                if (! isset($dailySummary[$dateKey])) {
                    $dailySummary[$dateKey] = [
                        'publicCount' => 0,
                        'privateCount' => 0,
                        'breakCount' => 0,
                        'bookedCount' => 0,
                    ];
                }

                if ($slot->slot_type === SlotType::Break) {
                    $dailySummary[$dateKey]['breakCount'] += 1;
                    $breakBlocks += 1;
                } else {
                    if ($slot->visibility->value === 'public') {
                        $dailySummary[$dateKey]['publicCount'] += 1;
                        $publicSlots += 1;
                    } else {
                        $dailySummary[$dateKey]['privateCount'] += 1;
                        $privateSlots += 1;
                    }

                    if ($slot->status === SlotStatus::Booked) {
                        $dailySummary[$dateKey]['bookedCount'] += 1;
                    }
                }

                $slots[] = $this->serializeSlot($slot);
            }
        }

        $schedules = AppointmentSchedule::query()
            ->with(['healthCenter:id,name', 'ambulatory:id,name', 'medicalSpecialty:id,name', 'doctor.user:id,name'])
            ->withCount([
                'slots as attention_slots_count' => fn ($q) => $q->where('slot_type', SlotType::Attention->value),
                'slots as break_slots_count' => fn ($q) => $q->where('slot_type', SlotType::Break->value),
            ])
            ->when($specialtyId !== null, fn ($q) => $q->where('medical_specialty_id', $specialtyId))
            ->when($doctorId !== null, fn ($q) => $q->where('doctor_id', $doctorId))
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (AppointmentSchedule $schedule): array => $this->serializeSchedule($schedule))
            ->all();

        $allNonWorking = $this->getNonWorkingDays();
        $nonWorkingSerialized = $allNonWorking
            ->map(fn (NonWorkingDay $day): array => $this->serializeNonWorkingDay($day))
            ->all();

        $nonWorkingInRange = 0;
        foreach (CarbonPeriod::create($rangeStart, $rangeEnd) as $date) {
            if ($this->findBlockingNonWorkingDay($date, $specialtyId, $doctorId, $allNonWorking) !== null) {
                $nonWorkingInRange += 1;
            }
        }

        return [
            'rangeStart' => $rangeStart->toDateString(),
            'rangeEnd' => $rangeEnd->toDateString(),
            'slots' => $slots,
            'dailySummary' => $dailySummary,
            'schedules' => $schedules,
            'nonWorkingDays' => $nonWorkingSerialized,
            'stats' => [
                'totalAttention' => $publicSlots + $privateSlots,
                'publicSlots' => $publicSlots,
                'privateSlots' => $privateSlots,
                'breakBlocks' => $breakBlocks,
                'nonWorkingInRange' => $nonWorkingInRange,
            ],
        ];
    }

    /**
     * @return list<array{id: int, name: string, centerTypeLabel: string, description: string|null, imageUrl: string|null, branchesCount: int, specialtyIds: list<int>}>
     */
    public function getHealthCenterOptions(): array
    {
        return HealthCenter::query()
            ->where('is_active', true)
            ->withCount(['branches' => fn ($q) => $q->where('is_active', true)])
            ->with(['medicalSpecialties' => fn ($q) => $q->where('medical_specialties.is_active', true)->select('medical_specialties.id')])
            ->orderBy('name')
            ->get()
            ->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'centerTypeLabel' => $center->center_type_label,
                'description' => $center->description,
                'imageUrl' => $center->image_url,
                'branchesCount' => (int) ($center->branches_count ?? 0),
                'specialtyIds' => $center->medicalSpecialties
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, healthCenterId: int, healthCenterName: string, name: string, description: string|null, imageUrl: string|null, specialtyIds: list<int>, doctorIds: list<int>}>
     */
    public function getBranchOptions(): array
    {
        return Ambulatory::query()
            ->where('is_active', true)
            ->whereNotNull('health_center_id')
            ->whereHas('healthCenter', fn ($q) => $q->where('is_active', true))
            ->with([
                'healthCenter:id,name',
                'medicalSpecialties' => fn ($q) => $q->where('medical_specialties.is_active', true)->select('medical_specialties.id'),
                'doctors' => fn ($q) => $q->where('doctors.is_active', true)->select('doctors.id'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'healthCenterId' => (int) $branch->health_center_id,
                'healthCenterName' => $branch->healthCenter?->name ?? '',
                'name' => $branch->name,
                'description' => $branch->description,
                'imageUrl' => $branch->image_url,
                'specialtyIds' => $branch->medicalSpecialties
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
                'doctorIds' => $branch->doctors
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, description: string|null, imageUrl: string|null, parent_id: int|null, healthCenterIds: list<int>, ambulatoryIds: list<int>}>
     */
    public function getSpecialtyOptions(): array
    {
        return MedicalSpecialty::query()
            ->where('is_active', true)
            ->with([
                'healthCenters' => fn ($q) => $q->where('health_centers.is_active', true)->select('health_centers.id'),
                'ambulatories' => fn ($q) => $q->where('ambulatories.is_active', true)->select('ambulatories.id'),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'image', 'parent_id'])
            ->map(fn (MedicalSpecialty $specialty): array => [
                'id' => $specialty->id,
                'name' => $specialty->name,
                'description' => $specialty->description,
                'imageUrl' => $specialty->image_url,
                'parent_id' => $specialty->parent_id,
                'healthCenterIds' => $specialty->healthCenters
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
                'ambulatoryIds' => $specialty->ambulatories
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, specialtyIds: list<int>, specialtyNames: list<string>, specialtiesByBranch: array<int, list<int>>, healthCenterIds: list<int>, ambulatoryIds: list<int>, licenseNumber: string|null, photoUrl: string|null}>
     */
    public function getDoctorOptions(): array
    {
        return Doctor::query()
            ->where('is_active', true)
            ->with([
                'user.usersProfile',
                'specialties:id,name',
                'healthCenters' => fn ($q) => $q->where('health_centers.is_active', true)->select('health_centers.id'),
                'ambulatories' => fn ($q) => $q->where('ambulatories.is_active', true)->select(['ambulatories.id', 'ambulatories.health_center_id']),
                'branchSpecialtyAssignments:id,doctor_id,ambulatory_id,medical_specialty_id',
            ])
            ->orderBy('id')
            ->get()
            ->filter(function (Doctor $doctor): bool {
                $activeCenterIds = $doctor->healthCenters->pluck('id')->map(fn ($id): int => (int) $id)->all();

                if ($activeCenterIds === []) {
                    return false;
                }

                return $doctor->ambulatories->contains(
                    fn (Ambulatory $branch): bool => $branch->health_center_id !== null
                        && in_array((int) $branch->health_center_id, $activeCenterIds, true),
                );
            })
            ->map(function (Doctor $doctor): array {
                $profile = $doctor->user?->usersProfile->first();
                $activeCenterIds = $doctor->healthCenters
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all();
                $centerLookup = array_fill_keys($activeCenterIds, true);

                $ambulatoryIds = $doctor->ambulatories
                    ->filter(fn (Ambulatory $branch): bool => $branch->health_center_id !== null && isset($centerLookup[(int) $branch->health_center_id]))
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                $specialtiesByBranch = array_intersect_key(
                    $doctor->specialtyIdsByBranch(),
                    array_fill_keys($ambulatoryIds, true),
                );

                return [
                    'id' => $doctor->id,
                    'name' => $doctor->user?->name ?? "Doctor #{$doctor->id}",
                    'specialtyIds' => $doctor->specialties->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                    'specialtyNames' => $doctor->specialties->pluck('name')->map(fn ($name): string => (string) $name)->values()->all(),
                    'specialtiesByBranch' => $specialtiesByBranch,
                    'healthCenterIds' => $activeCenterIds,
                    'ambulatoryIds' => $ambulatoryIds,
                    'licenseNumber' => $doctor->license_number,
                    'photoUrl' => $profile?->photo_url,
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * Resolve a focused doctor profile for personal organizer mode.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     email: string|null,
     *     licenseNumber: string|null,
     *     photoUrl: string|null,
     *     isActive: bool,
     *     hasOperationalFacility: bool,
     *     specialtyIds: list<int>,
     *     specialtyNames: list<string>,
     *     healthCenterIds: list<int>,
     *     healthCenters: list<array{id: int, name: string}>,
     *     ambulatoryIds: list<int>,
     *     branches: list<array{id: int, name: string, healthCenterId: int|null}>,
     *     specialtiesByBranch: array<int, list<int>>,
     * }|null
     */
    public function getFocusedDoctor(int $doctorId): ?array
    {
        $doctor = Doctor::query()
            ->with([
                'user:id,name,email',
                'user.usersProfile',
                'specialties:id,name',
                'healthCenters' => fn ($q) => $q
                    ->where('health_centers.is_active', true)
                    ->select('health_centers.id', 'health_centers.name'),
                'ambulatories' => fn ($q) => $q
                    ->where('ambulatories.is_active', true)
                    ->select(['ambulatories.id', 'ambulatories.name', 'ambulatories.health_center_id']),
                'branchSpecialtyAssignments:id,doctor_id,ambulatory_id,medical_specialty_id',
            ])
            ->find($doctorId);

        if (! $doctor instanceof Doctor) {
            return null;
        }

        $profile = $doctor->user?->usersProfile->first();
        $healthCenters = $doctor->healthCenters
            ->map(fn (HealthCenter $center): array => [
                'id' => (int) $center->id,
                'name' => (string) $center->name,
            ])
            ->values()
            ->all();
        $healthCenterIds = array_column($healthCenters, 'id');
        $centerLookup = array_fill_keys($healthCenterIds, true);

        $branches = $doctor->ambulatories
            ->filter(fn (Ambulatory $branch): bool => $branch->health_center_id !== null && isset($centerLookup[(int) $branch->health_center_id]))
            ->map(fn (Ambulatory $branch): array => [
                'id' => (int) $branch->id,
                'name' => (string) $branch->name,
                'healthCenterId' => $branch->health_center_id !== null ? (int) $branch->health_center_id : null,
            ])
            ->values()
            ->all();
        $ambulatoryIds = array_column($branches, 'id');

        $specialtiesByBranch = array_intersect_key(
            $doctor->specialtyIdsByBranch(),
            array_fill_keys($ambulatoryIds, true),
        );

        return [
            'id' => $doctor->id,
            'name' => $doctor->user?->name ?? "Doctor #{$doctor->id}",
            'email' => $doctor->user?->email,
            'licenseNumber' => $doctor->license_number,
            'photoUrl' => $profile?->photo_url,
            'isActive' => (bool) $doctor->is_active,
            'hasOperationalFacility' => $doctor->hasOperationalFacility(),
            'specialtyIds' => $doctor->specialties->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
            'specialtyNames' => $doctor->specialties->pluck('name')->map(fn ($name): string => (string) $name)->values()->all(),
            'healthCenterIds' => $healthCenterIds,
            'healthCenters' => $healthCenters,
            'ambulatoryIds' => $ambulatoryIds,
            'branches' => $branches,
            'specialtiesByBranch' => $specialtiesByBranch,
        ];
    }

    /**
     * Return ONLY active consulting rooms that are NOT committed to any other schedule/slot
     * for the requested date(s) and time range.
     *
     * @param  array<string, mixed>  $criteria
     * @return array{
     *     rooms: list<array{id: int, code: string, name: string, floor: string|null, wing: string|null}>,
     *     occupiedCount: int,
     *     totalActive: int,
     * }
     */
    public function getAvailableConsultingRooms(array $criteria): array
    {
        $activeRooms = ConsultingRoom::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'floor', 'wing']);

        $totalActive = $activeRooms->count();
        $occupiedIds = [];

        $startTime = is_string($criteria['start_time'] ?? null) ? trim($criteria['start_time']) : '';
        $endTime = is_string($criteria['end_time'] ?? null) ? trim($criteria['end_time']) : '';
        $hasValidTimes = $this->isValidHalfHourTime($startTime)
            && $this->isValidHalfHourTime($endTime)
            && $this->toMinutes($endTime) > $this->toMinutes($startTime);

        if ($hasValidTimes) {
            $ignoreSlotId = ! empty($criteria['ignore_slot_id']) && is_numeric($criteria['ignore_slot_id'])
                ? (int) $criteria['ignore_slot_id']
                : null;

            if (! empty($criteria['slot_date']) && is_string($criteria['slot_date'])) {
                try {
                    $dateStr = CarbonImmutable::parse($criteria['slot_date'])->toDateString();
                    $occupiedIds = $this->findOccupiedConsultingRoomIds(
                        eligibleDates: [$dateStr],
                        startTime: $startTime,
                        endTime: $endTime,
                        ignoreSlotId: $ignoreSlotId,
                    );
                } catch (\Throwable) {
                    $occupiedIds = [];
                }
            } elseif (! empty($criteria['start_date']) && is_string($criteria['start_date']) && ! empty($criteria['period_type'])) {
                try {
                    $periodType = SchedulePeriod::from((string) $criteria['period_type']);
                    $startDate = CarbonImmutable::parse($criteria['start_date'])->startOfDay();
                    $endDate = $periodType->calculateEndDate($startDate);

                    $rawWorkDays = $criteria['work_days'] ?? [1, 2, 3, 4, 5];
                    $workDays = is_array($rawWorkDays) && $rawWorkDays !== []
                        ? array_values(array_unique(array_map('intval', $rawWorkDays)))
                        : [1, 2, 3, 4, 5];

                    $specialtyId = ! empty($criteria['medical_specialty_id']) && is_numeric($criteria['medical_specialty_id'])
                        ? (int) $criteria['medical_specialty_id']
                        : null;
                    $doctorId = ! empty($criteria['doctor_id']) && is_numeric($criteria['doctor_id'])
                        ? (int) $criteria['doctor_id']
                        : null;

                    $eligibleDates = $this->resolveEligibleScheduleDates(
                        startDate: $startDate,
                        endDate: $endDate,
                        workDays: $workDays,
                        specialtyId: $specialtyId,
                        doctorId: $doctorId,
                        nonWorkingDays: $this->getNonWorkingDays(),
                    );

                    $occupiedIds = $this->findOccupiedConsultingRoomIds(
                        eligibleDates: $eligibleDates,
                        startTime: $startTime,
                        endTime: $endTime,
                        ignoreSlotId: $ignoreSlotId,
                    );
                } catch (\Throwable) {
                    $occupiedIds = [];
                }
            }
        }

        $occupiedLookup = array_flip($occupiedIds);

        $available = $activeRooms
            ->reject(fn (ConsultingRoom $room): bool => isset($occupiedLookup[$room->id]))
            ->map(fn (ConsultingRoom $room): array => [
                'id' => $room->id,
                'code' => $room->code,
                'name' => $room->name,
                'floor' => $room->floor,
                'wing' => $room->wing,
            ])
            ->values()
            ->all();

        $occupiedActiveCount = $totalActive - count($available);

        return [
            'rooms' => $available,
            'occupiedCount' => max(0, $occupiedActiveCount),
            'totalActive' => $totalActive,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{schedule: AppointmentSchedule, createdSlots: int, skippedNonWorkingDays: int}
     */
    public function createSchedule(array $data): array
    {
        $periodType = SchedulePeriod::from((string) $data['period_type']);
        $startDate = CarbonImmutable::parse((string) $data['start_date'])->startOfDay();
        $endDate = $periodType->calculateEndDate($startDate);

        $workDays = array_values(array_unique(array_map('intval', $data['work_days'] ?? [1, 2, 3, 4, 5])));
        $patientsPerHour = (int) $data['patients_per_hour'];
        $stepMinutes = $patientsPerHour === 2 ? 30 : 60;

        $startMin = $this->toMinutes((string) $data['start_time']);
        $endMin = $this->toMinutes((string) $data['end_time']);
        $breakStartMin = ! empty($data['break_start_time']) ? $this->toMinutes((string) $data['break_start_time']) : null;
        $breakEndMin = ! empty($data['break_end_time']) ? $this->toMinutes((string) $data['break_end_time']) : null;

        $healthCenterId = (int) $data['health_center_id'];
        $ambulatoryId = (int) $data['ambulatory_id'];
        $specialtyId = (int) $data['medical_specialty_id'];
        $doctorId = (int) $data['doctor_id'];
        $consultingRoomId = ! empty($data['consulting_room_id']) ? (int) $data['consulting_room_id'] : null;
        $consultingRoom = $data['consulting_room'] ?? null;
        $visibility = (string) $data['visibility'];
        $baseModality = (string) ($data['appointment_modality'] ?? AppointmentModality::InPerson->value);
        $modalityPreset = (string) ($data['modality_preset'] ?? '100_percent');
        $secondaryModality = ! empty($data['secondary_modality'])
            ? (string) $data['secondary_modality']
            : ($baseModality === AppointmentModality::Video->value
                ? AppointmentModality::InPerson->value
                : AppointmentModality::Video->value);
        /** @var array<int|string, string> $slotModalities */
        $slotModalities = is_array($data['slot_modalities'] ?? null) ? $data['slot_modalities'] : [];

        $scheduleName = isset($data['name']) && trim((string) $data['name']) !== ''
            ? trim((string) $data['name'])
            : sprintf(
                '%s · %s',
                MedicalSpecialty::query()->whereKey($specialtyId)->value('name') ?? 'Agenda Clínica',
                ScheduleShiftPreset::from((string) $data['shift_preset'])->label(),
            );

        $nonWorkingDays = $this->getNonWorkingDays();
        $eligibleDates = $this->resolveEligibleScheduleDates(
            startDate: $startDate,
            endDate: $endDate,
            workDays: $workDays,
            specialtyId: $specialtyId,
            doctorId: $doctorId,
            nonWorkingDays: $nonWorkingDays,
        );

        if ($eligibleDates !== []) {
            $this->ensureDoctorScheduleHasNoOverlap(
                doctorId: $doctorId,
                eligibleDates: $eligibleDates,
                startMin: $startMin,
                endMin: $endMin,
                breakStartMin: $breakStartMin,
                breakEndMin: $breakEndMin,
            );
        }

        if ($consultingRoomId !== null) {
            $room = ConsultingRoom::query()
                ->where('id', $consultingRoomId)
                ->where('is_active', true)
                ->first();

            if ($room === null) {
                throw ValidationException::withMessages([
                    'consulting_room_id' => 'El consultorio seleccionado no está disponible o fue desactivado.',
                ]);
            }

            $occupiedIds = $this->findOccupiedConsultingRoomIds(
                eligibleDates: $eligibleDates,
                startTime: (string) $data['start_time'],
                endTime: (string) $data['end_time'],
            );

            if (in_array($consultingRoomId, $occupiedIds, true)) {
                throw ValidationException::withMessages([
                    'consulting_room_id' => "El {$room->name} ({$room->code}) ya está comprometido con otra agenda en los días y horarios seleccionados.",
                ]);
            }

            $consultingRoom = $room->name;
        }

        return DB::transaction(function () use (
            $data,
            $periodType,
            $startDate,
            $endDate,
            $workDays,
            $patientsPerHour,
            $stepMinutes,
            $startMin,
            $endMin,
            $breakStartMin,
            $breakEndMin,
            $healthCenterId,
            $ambulatoryId,
            $specialtyId,
            $doctorId,
            $consultingRoomId,
            $consultingRoom,
            $scheduleName,
            $visibility,
            $baseModality,
            $modalityPreset,
            $secondaryModality,
            $slotModalities,
            $nonWorkingDays,
        ): array {
            $schedule = AppointmentSchedule::query()->create([
                'name' => $scheduleName,
                'health_center_id' => $healthCenterId,
                'ambulatory_id' => $ambulatoryId,
                'medical_specialty_id' => $specialtyId,
                'doctor_id' => $doctorId,
                'consulting_room_id' => $consultingRoomId,
                'consulting_room' => $consultingRoom,
                'period_type' => $periodType->value,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'shift_preset' => $data['shift_preset'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'break_start_time' => $data['break_start_time'] ?? null,
                'break_end_time' => $data['break_end_time'] ?? null,
                'patients_per_hour' => $patientsPerHour,
                'visibility' => $visibility,
                'appointment_modality' => $baseModality,
                'modality_distribution' => [
                    'preset' => $modalityPreset,
                    'base_modality' => $baseModality,
                    'secondary_modality' => $secondaryModality,
                    'slot_modalities' => $slotModalities,
                ],
                'work_days' => $workDays,
                'is_active' => true,
                'notes' => $data['notes'] ?? null,
                'created_by_user_id' => auth()->id(),
            ]);

            $now = now();
            $rowsToInsert = [];
            $skippedNonWorkingDays = 0;

            foreach (CarbonPeriod::create($startDate, $endDate) as $day) {
                $isoDay = (int) $day->dayOfWeekIso;
                if (! in_array($isoDay, $workDays, true)) {
                    continue;
                }

                if ($this->findBlockingNonWorkingDay($day, $specialtyId, $doctorId, $nonWorkingDays) !== null) {
                    $skippedNonWorkingDays += 1;

                    continue;
                }

                $dateStr = $day->toDateString();

                // Generate break block first if configured inside working range
                if ($breakStartMin !== null && $breakEndMin !== null && $breakEndMin > $breakStartMin) {
                    $rowsToInsert[] = [
                        'appointment_schedule_id' => $schedule->id,
                        'health_center_id' => $healthCenterId,
                        'ambulatory_id' => $ambulatoryId,
                        'medical_specialty_id' => $specialtyId,
                        'doctor_id' => $doctorId,
                        'consulting_room_id' => $consultingRoomId,
                        'consulting_room' => $consultingRoom,
                        'slot_date' => $dateStr,
                        'start_time' => $this->fromMinutes($breakStartMin),
                        'end_time' => $this->fromMinutes($breakEndMin),
                        'slot_type' => SlotType::Break->value,
                        'appointment_modality' => $baseModality,
                        'queue_number' => null,
                        'visibility' => 'private',
                        'capacity' => 0,
                        'status' => SlotStatus::Blocked->value,
                        'patient_name' => null,
                        'notes' => 'Descanso programado',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // Collect day's attention slots first so we can number them (#1..#N) and resolve modality distribution
                $dayAttentionWindows = [];
                $cursor = $startMin;
                while ($cursor + $stepMinutes <= $endMin) {
                    $slotEnd = $cursor + $stepMinutes;

                    // If this slot overlaps the break block, advance cursor to break end
                    if (
                        $breakStartMin !== null &&
                        $breakEndMin !== null &&
                        $cursor < $breakEndMin &&
                        $slotEnd > $breakStartMin
                    ) {
                        $cursor = $breakEndMin;

                        continue;
                    }

                    $dayAttentionWindows[] = [
                        'start_min' => $cursor,
                        'end_min' => $slotEnd,
                    ];

                    $cursor = $slotEnd;
                }

                $totalDailyTurns = count($dayAttentionWindows);

                foreach ($dayAttentionWindows as $idx => $window) {
                    $queueNumber = $idx + 1;
                    $resolvedModality = $this->resolveSlotModality(
                        queueNumber: $queueNumber,
                        totalDailyTurns: $totalDailyTurns,
                        startMin: $window['start_min'],
                        baseModality: $baseModality,
                        modalityPreset: $modalityPreset,
                        secondaryModality: $secondaryModality,
                        slotModalities: $slotModalities,
                    );

                    $rowsToInsert[] = [
                        'appointment_schedule_id' => $schedule->id,
                        'health_center_id' => $healthCenterId,
                        'ambulatory_id' => $ambulatoryId,
                        'medical_specialty_id' => $specialtyId,
                        'doctor_id' => $doctorId,
                        'consulting_room_id' => $consultingRoomId,
                        'consulting_room' => $consultingRoom,
                        'slot_date' => $dateStr,
                        'start_time' => $this->fromMinutes($window['start_min']),
                        'end_time' => $this->fromMinutes($window['end_min']),
                        'slot_type' => SlotType::Attention->value,
                        'appointment_modality' => $resolvedModality,
                        'queue_number' => $queueNumber,
                        'visibility' => $visibility,
                        'capacity' => 1,
                        'status' => SlotStatus::Available->value,
                        'patient_name' => null,
                        'notes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                DB::table('appointment_slots')->insert($chunk);
            }

            return [
                'schedule' => $schedule->refresh(),
                'createdSlots' => count($rowsToInsert),
                'skippedNonWorkingDays' => $skippedNonWorkingDays,
            ];
        });
    }

    public function deleteSchedule(AppointmentSchedule $schedule): bool
    {
        return DB::transaction(function () use ($schedule): bool {
            $schedule->slots()->delete();

            return (bool) $schedule->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSlot(array $data): AppointmentSlot
    {
        $date = CarbonImmutable::parse((string) $data['slot_date'])->startOfDay();
        $healthCenterId = ! empty($data['health_center_id']) ? (int) $data['health_center_id'] : null;
        $ambulatoryId = ! empty($data['ambulatory_id']) ? (int) $data['ambulatory_id'] : null;
        $specialtyId = (int) $data['medical_specialty_id'];
        $doctorId = ! empty($data['doctor_id']) ? (int) $data['doctor_id'] : null;
        $consultingRoomId = ! empty($data['consulting_room_id']) ? (int) $data['consulting_room_id'] : null;
        $consultingRoom = $data['consulting_room'] ?? null;

        if ($consultingRoomId !== null) {
            $room = ConsultingRoom::query()
                ->where('id', $consultingRoomId)
                ->where('is_active', true)
                ->first();

            if ($room === null) {
                throw ValidationException::withMessages([
                    'consulting_room_id' => 'El consultorio seleccionado no está disponible o fue desactivado.',
                ]);
            }

            $consultingRoom = $room->name;
        }

        $blockingDay = $this->findBlockingNonWorkingDay($date, $specialtyId, $doctorId, $this->getNonWorkingDays());
        if ($blockingDay !== null) {
            throw ValidationException::withMessages([
                'slot_date' => "No se pueden crear bloques el {$date->format('d/m/Y')}: está marcado como no laborable ({$blockingDay->title}).",
            ]);
        }

        $this->ensureNoOverlap(
            date: $date->toDateString(),
            startTime: (string) $data['start_time'],
            endTime: (string) $data['end_time'],
            specialtyId: $specialtyId,
            doctorId: $doctorId,
            scheduleId: ! empty($data['appointment_schedule_id']) ? (int) $data['appointment_schedule_id'] : null,
            consultingRoomId: $consultingRoomId,
        );

        $isBreak = $data['slot_type'] === SlotType::Break->value;
        $nextQueueNumber = null;

        if (! $isBreak) {
            $maxQueue = (int) AppointmentSlot::query()
                ->whereDate('slot_date', $date->toDateString())
                ->where('slot_type', SlotType::Attention->value)
                ->when($doctorId !== null, fn ($q) => $q->where('doctor_id', $doctorId))
                ->when($doctorId === null, fn ($q) => $q->where('medical_specialty_id', $specialtyId))
                ->max('queue_number');

            $nextQueueNumber = $maxQueue + 1;
        }

        return AppointmentSlot::query()->create([
            'appointment_schedule_id' => $data['appointment_schedule_id'] ?? null,
            'health_center_id' => $healthCenterId,
            'ambulatory_id' => $ambulatoryId,
            'medical_specialty_id' => $specialtyId,
            'doctor_id' => $doctorId,
            'consulting_room_id' => $consultingRoomId,
            'consulting_room' => $consultingRoom,
            'slot_date' => $date->toDateString(),
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'slot_type' => $data['slot_type'],
            'appointment_modality' => $data['appointment_modality'] ?? AppointmentModality::InPerson->value,
            'queue_number' => $nextQueueNumber,
            'visibility' => $isBreak ? 'private' : $data['visibility'],
            'capacity' => $isBreak ? 0 : 1,
            'status' => $isBreak ? SlotStatus::Blocked->value : ($data['status'] ?? SlotStatus::Available->value),
            'patient_name' => $isBreak ? null : ($data['patient_name'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSlot(AppointmentSlot $slot, array $data): AppointmentSlot
    {
        $targetDate = CarbonImmutable::parse((string) ($data['slot_date'] ?? $slot->slot_date->toDateString()))->startOfDay();
        $targetStart = (string) ($data['start_time'] ?? $slot->start_time);
        $targetEnd = (string) ($data['end_time'] ?? $slot->end_time);
        $targetDoctorId = array_key_exists('doctor_id', $data)
            ? ($data['doctor_id'] !== null ? (int) $data['doctor_id'] : null)
            : $slot->doctor_id;

        $targetConsultingRoomId = array_key_exists('consulting_room_id', $data)
            ? ($data['consulting_room_id'] !== null ? (int) $data['consulting_room_id'] : null)
            : $slot->consulting_room_id;

        $targetConsultingRoomName = array_key_exists('consulting_room', $data)
            ? $data['consulting_room']
            : $slot->consulting_room;

        if (array_key_exists('consulting_room_id', $data)) {
            if ($targetConsultingRoomId !== null) {
                $room = ConsultingRoom::query()
                    ->where('id', $targetConsultingRoomId)
                    ->where('is_active', true)
                    ->first();

                if ($room === null) {
                    throw ValidationException::withMessages([
                        'consulting_room_id' => 'El consultorio seleccionado no está disponible o fue desactivado.',
                    ]);
                }

                $targetConsultingRoomName = $room->name;
            } else {
                $targetConsultingRoomName = null;
            }
        }

        $blockingDay = $this->findBlockingNonWorkingDay($targetDate, $slot->medical_specialty_id, $targetDoctorId, $this->getNonWorkingDays());
        if ($blockingDay !== null) {
            throw ValidationException::withMessages([
                'slot_date' => "No se puede mover o programar el {$targetDate->format('d/m/Y')}: figura como día no laborable ({$blockingDay->title}).",
            ]);
        }

        $timeOrResourceChanged = $targetDate->toDateString() !== $slot->slot_date->toDateString()
            || $targetStart !== $slot->start_time
            || $targetEnd !== $slot->end_time
            || $targetDoctorId !== $slot->doctor_id
            || $targetConsultingRoomId !== $slot->consulting_room_id;

        if ($timeOrResourceChanged) {
            $this->ensureNoOverlap(
                date: $targetDate->toDateString(),
                startTime: $targetStart,
                endTime: $targetEnd,
                specialtyId: $slot->medical_specialty_id,
                doctorId: $targetDoctorId,
                scheduleId: $slot->appointment_schedule_id,
                ignoreSlotId: $slot->id,
                consultingRoomId: $targetConsultingRoomId,
            );
        }

        $targetType = (string) ($data['slot_type'] ?? $slot->slot_type->value);
        $isBreak = $targetType === SlotType::Break->value;

        $payload = [
            'slot_date' => $targetDate->toDateString(),
            'start_time' => $targetStart,
            'end_time' => $targetEnd,
            'slot_type' => $targetType,
            'appointment_modality' => $data['appointment_modality'] ?? ($slot->appointment_modality?->value ?? AppointmentModality::InPerson->value),
            'doctor_id' => $targetDoctorId,
            'consulting_room_id' => $targetConsultingRoomId,
            'consulting_room' => $targetConsultingRoomName,
            'visibility' => $isBreak ? 'private' : ($data['visibility'] ?? $slot->visibility->value),
            'capacity' => $isBreak ? 0 : 1,
            'status' => $isBreak ? SlotStatus::Blocked->value : ($data['status'] ?? $slot->status->value),
            'patient_name' => $isBreak ? null : (array_key_exists('patient_name', $data) ? $data['patient_name'] : $slot->patient_name),
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $slot->notes,
        ];

        $slot->update($payload);

        return $slot->refresh();
    }

    public function deleteSlot(AppointmentSlot $slot): bool
    {
        return (bool) $slot->delete();
    }

    /**
     * @return Collection<int, NonWorkingDay>
     */
    public function getNonWorkingDays(): Collection
    {
        return $this->nonWorkingDays->getAllOrdered();
    }

    /**
     * @param  Collection<int, NonWorkingDay>  $nonWorkingDays
     */
    protected function findBlockingNonWorkingDay(
        CarbonImmutable|Carbon $date,
        ?int $specialtyId,
        ?int $doctorId,
        Collection $nonWorkingDays,
    ): ?NonWorkingDay {
        $dateString = $date->toDateString();
        $monthDay = $date->format('m-d');

        foreach ($nonWorkingDays as $day) {
            $matchesDate = $day->date->toDateString() === $dateString
                || ($day->is_recurring && $day->date->format('m-d') === $monthDay);

            if (! $matchesDate) {
                continue;
            }

            $matchesSpecialty = $day->medical_specialty_id === null
                || ($specialtyId !== null && $day->medical_specialty_id === $specialtyId);

            $matchesDoctor = $day->doctor_id === null
                || ($doctorId !== null && $day->doctor_id === $doctorId);

            if ($matchesSpecialty && $matchesDoctor) {
                return $day;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $workDays
     * @param  Collection<int, NonWorkingDay>  $nonWorkingDays
     * @return list<string>
     */
    protected function resolveEligibleScheduleDates(
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        array $workDays,
        ?int $specialtyId,
        ?int $doctorId,
        Collection $nonWorkingDays,
    ): array {
        $dates = [];

        foreach (CarbonPeriod::create($startDate, $endDate) as $day) {
            if (! in_array((int) $day->dayOfWeekIso, $workDays, true)) {
                continue;
            }

            if ($this->findBlockingNonWorkingDay($day, $specialtyId, $doctorId, $nonWorkingDays) !== null) {
                continue;
            }

            $dates[] = $day->toDateString();
        }

        return $dates;
    }

    /**
     * Find all consulting_room_id values that have at least one overlapping slot
     * on any of the given eligible dates and [startTime, endTime) window.
     *
     * @param  list<string>  $eligibleDates
     * @return list<int>
     */
    protected function findOccupiedConsultingRoomIds(
        array $eligibleDates,
        string $startTime,
        string $endTime,
        ?int $ignoreSlotId = null,
    ): array {
        if ($eligibleDates === []) {
            return [];
        }

        $minDate = $eligibleDates[0];
        $maxDate = $eligibleDates[count($eligibleDates) - 1];
        $eligibleLookup = array_flip($eligibleDates);

        $rows = AppointmentSlot::query()
            ->whereNotNull('consulting_room_id')
            ->whereDate('slot_date', '>=', $minDate)
            ->whereDate('slot_date', '<=', $maxDate)
            ->when($ignoreSlotId !== null, fn ($q) => $q->where('id', '!=', $ignoreSlotId))
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->get(['consulting_room_id', 'slot_date']);

        $occupied = [];

        foreach ($rows as $row) {
            $dateStr = $row->slot_date->toDateString();
            if (isset($eligibleLookup[$dateStr]) && $row->consulting_room_id !== null) {
                $occupied[(int) $row->consulting_room_id] = true;
            }
        }

        return array_keys($occupied);
    }

    protected function isValidHalfHourTime(string $time): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):(00|30)$/', $time);
    }

    protected function ensureNoOverlap(
        string $date,
        string $startTime,
        string $endTime,
        int $specialtyId,
        ?int $doctorId,
        ?int $scheduleId,
        ?int $ignoreSlotId = null,
        ?int $consultingRoomId = null,
    ): void {
        if ($consultingRoomId !== null) {
            $roomConflict = AppointmentSlot::query()
                ->whereDate('slot_date', $date)
                ->where('consulting_room_id', $consultingRoomId)
                ->when($ignoreSlotId !== null, fn ($q) => $q->where('id', '!=', $ignoreSlotId))
                ->where('start_time', '<', $endTime)
                ->where('end_time', '>', $startTime)
                ->first();

            if ($roomConflict !== null) {
                throw ValidationException::withMessages([
                    'consulting_room_id' => "Conflicto de consultorio: este consultorio ya está ocupado de {$roomConflict->start_time} a {$roomConflict->end_time} en esa fecha.",
                ]);
            }
        }

        $query = AppointmentSlot::query()
            ->whereDate('slot_date', $date)
            ->when($ignoreSlotId !== null, fn ($q) => $q->where('id', '!=', $ignoreSlotId))
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime);

        if ($doctorId !== null) {
            $query->where('doctor_id', $doctorId);
        } elseif ($scheduleId !== null) {
            $query->where('appointment_schedule_id', $scheduleId);
        } else {
            $query->where('medical_specialty_id', $specialtyId)->whereNull('doctor_id');
        }

        $conflict = $query->first();

        if ($conflict !== null) {
            throw ValidationException::withMessages([
                'start_time' => "Conflicto de horario: ya existe un bloque de {$conflict->start_time} a {$conflict->end_time} en esa fecha.",
            ]);
        }
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function resolveVisibleRange(string $view, CarbonImmutable $anchor): array
    {
        return match ($view) {
            'daily' => [$anchor->startOfDay(), $anchor->endOfDay()],
            'weekly' => [$anchor->startOfWeek(), $anchor->endOfWeek()],
            'biweekly' => [$anchor->startOfWeek(), $anchor->startOfWeek()->addDays(13)->endOfDay()],
            'monthly' => [
                $anchor->startOfMonth()->startOfWeek(),
                $anchor->endOfMonth()->endOfWeek(),
            ],
            'bimonthly' => [
                $anchor->startOfMonth(),
                $anchor->startOfMonth()->addMonthsNoOverflow(2)->subDay()->endOfDay(),
            ],
            'quarterly' => [
                $anchor->startOfMonth(),
                $anchor->startOfMonth()->addMonthsNoOverflow(3)->subDay()->endOfDay(),
            ],
            'semiannual' => [
                $anchor->startOfMonth(),
                $anchor->startOfMonth()->addMonthsNoOverflow(6)->subDay()->endOfDay(),
            ],
            'annual' => [
                $anchor->startOfYear(),
                $anchor->endOfYear(),
            ],
            default => [$anchor->startOfWeek(), $anchor->endOfWeek()],
        };
    }

    protected function parseDateOrToday(mixed $value): CarbonImmutable
    {
        if (is_string($value) && trim($value) !== '') {
            try {
                return CarbonImmutable::parse($value)->startOfDay();
            } catch (\Throwable) {
                return CarbonImmutable::today();
            }
        }

        return CarbonImmutable::today();
    }

    protected function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }

    protected function fromMinutes(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return sprintf('%02d:%02d', $h, $m);
    }

    /**
     * Prevent scheduling overlapping active slots for the same doctor on any eligible date,
     * regardless of modality (presencial, videollamada, laboratorio).
     *
     * @param  list<string>  $eligibleDates
     */
    protected function ensureDoctorScheduleHasNoOverlap(
        int $doctorId,
        array $eligibleDates,
        int $startMin,
        int $endMin,
        ?int $breakStartMin,
        ?int $breakEndMin,
    ): void {
        $windows = [];

        if ($breakStartMin !== null && $breakEndMin !== null && $breakEndMin > $breakStartMin) {
            if ($breakStartMin > $startMin) {
                $windows[] = [$this->fromMinutes($startMin), $this->fromMinutes($breakStartMin)];
            }
            if ($endMin > $breakEndMin) {
                $windows[] = [$this->fromMinutes($breakEndMin), $this->fromMinutes($endMin)];
            }
        } else {
            $windows[] = [$this->fromMinutes($startMin), $this->fromMinutes($endMin)];
        }

        if ($windows === []) {
            return;
        }

        $conflict = AppointmentSlot::query()
            ->where('doctor_id', $doctorId)
            ->where('slot_type', SlotType::Attention->value)
            ->whereIn('slot_date', $eligibleDates)
            ->where(function ($query) use ($windows): void {
                foreach ($windows as [$winStart, $winEnd]) {
                    $query->orWhere(function ($q) use ($winStart, $winEnd): void {
                        $q->where('start_time', '<', $winEnd)
                            ->where('end_time', '>', $winStart);
                    });
                }
            })
            ->orderBy('slot_date')
            ->orderBy('start_time')
            ->first(['slot_date', 'start_time', 'end_time', 'appointment_modality']);

        if ($conflict !== null) {
            $dateFormatted = $conflict->slot_date->format('d/m/Y');
            $modalityLabel = ($conflict->appointment_modality ?? AppointmentModality::InPerson)->shortLabel();

            throw ValidationException::withMessages([
                'doctor_id' => "El médico ya tiene cupos de {$modalityLabel} el {$dateFormatted} ({$conflict->start_time} – {$conflict->end_time}). Las agendas presenciales, videollamadas o de laboratorio no pueden chocar entre sí.",
            ]);
        }
    }

    /**
     * Resolve the appointment modality for a specific turn number inside a schedule day.
     *
     * @param  array<int|string, string>  $slotModalities
     */
    protected function resolveSlotModality(
        int $queueNumber,
        int $totalDailyTurns,
        int $startMin,
        string $baseModality,
        string $modalityPreset,
        string $secondaryModality,
        array $slotModalities,
    ): string {
        $explicit = $slotModalities[(string) $queueNumber] ?? $slotModalities[$queueNumber] ?? null;
        if (is_string($explicit) && in_array($explicit, AppointmentModality::values(), true)) {
            return $explicit;
        }

        if ($modalityPreset === 'split_50') {
            $halfPoint = (int) ceil($totalDailyTurns / 2);

            return $queueNumber <= $halfPoint ? $baseModality : $secondaryModality;
        }

        if ($modalityPreset === 'morning_video' || $modalityPreset === 'morning_only') {
            return $startMin < 720 ? AppointmentModality::Video->value : $baseModality;
        }

        if ($modalityPreset === 'afternoon_video' || $modalityPreset === 'afternoon_only') {
            return $startMin >= 720 ? AppointmentModality::Video->value : $baseModality;
        }

        return $baseModality;
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeSlot(AppointmentSlot $slot): array
    {
        $modality = $slot->appointment_modality ?? AppointmentModality::InPerson;

        return [
            'id' => $slot->id,
            'scheduleId' => $slot->appointment_schedule_id,
            'scheduleName' => $slot->schedule?->name,
            'healthCenterId' => $slot->health_center_id,
            'healthCenterName' => $slot->healthCenter?->name,
            'ambulatoryId' => $slot->ambulatory_id,
            'ambulatoryName' => $slot->ambulatory?->name,
            'medicalSpecialtyId' => $slot->medical_specialty_id,
            'medicalSpecialtyName' => $slot->medicalSpecialty?->name ?? '',
            'doctorId' => $slot->doctor_id,
            'doctorName' => $slot->doctor?->user?->name,
            'consultingRoomId' => $slot->consulting_room_id,
            'consultingRoom' => $slot->consulting_room,
            'slotDate' => $slot->slot_date->toDateString(),
            'startTime' => $slot->start_time,
            'endTime' => $slot->end_time,
            'slotType' => $slot->slot_type->value,
            'slotTypeLabel' => $slot->slot_type->label(),
            'appointmentModality' => $modality->value,
            'appointmentModalityLabel' => $modality->label(),
            'appointmentModalityShortLabel' => $modality->shortLabel(),
            'queueNumber' => $slot->queue_number,
            'visibility' => $slot->visibility->value,
            'visibilityLabel' => $slot->visibility->label(),
            'capacity' => $slot->capacity,
            'status' => $slot->status->value,
            'statusLabel' => $slot->status->label(),
            'patientName' => $slot->patient_name,
            'notes' => $slot->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeSchedule(AppointmentSchedule $schedule): array
    {
        $modality = $schedule->appointment_modality ?? AppointmentModality::InPerson;

        return [
            'id' => $schedule->id,
            'name' => $schedule->name,
            'healthCenterId' => $schedule->health_center_id,
            'healthCenterName' => $schedule->healthCenter?->name,
            'ambulatoryId' => $schedule->ambulatory_id,
            'ambulatoryName' => $schedule->ambulatory?->name,
            'medicalSpecialtyId' => $schedule->medical_specialty_id,
            'medicalSpecialtyName' => $schedule->medicalSpecialty?->name ?? '',
            'doctorId' => $schedule->doctor_id,
            'doctorName' => $schedule->doctor?->user?->name,
            'consultingRoomId' => $schedule->consulting_room_id,
            'consultingRoom' => $schedule->consulting_room,
            'periodType' => $schedule->period_type->value,
            'periodTypeLabel' => $schedule->period_type->label(),
            'startDate' => $schedule->start_date->toDateString(),
            'endDate' => $schedule->end_date->toDateString(),
            'shiftPreset' => $schedule->shift_preset->value,
            'shiftPresetLabel' => $schedule->shift_preset->label(),
            'startTime' => $schedule->start_time,
            'endTime' => $schedule->end_time,
            'breakStartTime' => $schedule->break_start_time,
            'breakEndTime' => $schedule->break_end_time,
            'patientsPerHour' => $schedule->patients_per_hour,
            'visibility' => $schedule->visibility->value,
            'visibilityLabel' => $schedule->visibility->label(),
            'appointmentModality' => $modality->value,
            'appointmentModalityLabel' => $modality->label(),
            'modalityDistribution' => $schedule->modality_distribution,
            'workDays' => $schedule->work_days ?? [1, 2, 3, 4, 5],
            'isActive' => (bool) $schedule->is_active,
            'attentionSlotsCount' => (int) ($schedule->attention_slots_count ?? 0),
            'breakSlotsCount' => (int) ($schedule->break_slots_count ?? 0),
            'notes' => $schedule->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeNonWorkingDay(NonWorkingDay $day): array
    {
        return $this->nonWorkingDays->serialize($day);
    }
}
