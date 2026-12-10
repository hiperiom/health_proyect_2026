<?php

namespace App\Services\AppointmentOrganizer;

use App\Contracts\AppointmentOrganizerServiceInterface;
use App\Enums\SchedulePeriod;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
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
            ->with(['medicalSpecialty:id,name', 'doctor.user:id,name'])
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
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getSpecialtyOptions(): array
    {
        return MedicalSpecialty::query()
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->map(fn (MedicalSpecialty $specialty): array => [
                'id' => $specialty->id,
                'name' => $specialty->name,
                'parent_id' => $specialty->parent_id,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, specialtyIds: list<int>, photoUrl: string|null}>
     */
    public function getDoctorOptions(): array
    {
        return Doctor::query()
            ->where('is_active', true)
            ->with(['user.usersProfile', 'specialties:id'])
            ->orderBy('id')
            ->get()
            ->map(function (Doctor $doctor): array {
                $profile = $doctor->user?->usersProfile->first();

                return [
                    'id' => $doctor->id,
                    'name' => $doctor->user?->name ?? "Doctor #{$doctor->id}",
                    'specialtyIds' => $doctor->specialties->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                    'photoUrl' => $profile?->photo_url,
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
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

        $specialtyId = (int) $data['medical_specialty_id'];
        $doctorId = ! empty($data['doctor_id']) ? (int) $data['doctor_id'] : null;
        $consultingRoom = $data['consulting_room'] ?? null;
        $visibility = (string) $data['visibility'];

        $nonWorkingDays = $this->getNonWorkingDays();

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
            $specialtyId,
            $doctorId,
            $consultingRoom,
            $visibility,
            $nonWorkingDays,
        ): array {
            $schedule = AppointmentSchedule::query()->create([
                'name' => $data['name'],
                'medical_specialty_id' => $specialtyId,
                'doctor_id' => $doctorId,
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
                        'medical_specialty_id' => $specialtyId,
                        'doctor_id' => $doctorId,
                        'consulting_room' => $consultingRoom,
                        'slot_date' => $dateStr,
                        'start_time' => $this->fromMinutes($breakStartMin),
                        'end_time' => $this->fromMinutes($breakEndMin),
                        'slot_type' => SlotType::Break->value,
                        'visibility' => 'private',
                        'capacity' => 0,
                        'status' => SlotStatus::Blocked->value,
                        'patient_name' => null,
                        'notes' => 'Descanso programado',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // Generate attention slots respecting the strict 1 or 2 patients/hour step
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

                    $rowsToInsert[] = [
                        'appointment_schedule_id' => $schedule->id,
                        'medical_specialty_id' => $specialtyId,
                        'doctor_id' => $doctorId,
                        'consulting_room' => $consultingRoom,
                        'slot_date' => $dateStr,
                        'start_time' => $this->fromMinutes($cursor),
                        'end_time' => $this->fromMinutes($slotEnd),
                        'slot_type' => SlotType::Attention->value,
                        'visibility' => $visibility,
                        'capacity' => 1,
                        'status' => SlotStatus::Available->value,
                        'patient_name' => null,
                        'notes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $cursor = $slotEnd;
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
        $specialtyId = (int) $data['medical_specialty_id'];
        $doctorId = ! empty($data['doctor_id']) ? (int) $data['doctor_id'] : null;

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
        );

        $isBreak = $data['slot_type'] === SlotType::Break->value;

        return AppointmentSlot::query()->create([
            'appointment_schedule_id' => $data['appointment_schedule_id'] ?? null,
            'medical_specialty_id' => $specialtyId,
            'doctor_id' => $doctorId,
            'consulting_room' => $data['consulting_room'] ?? null,
            'slot_date' => $date->toDateString(),
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'slot_type' => $data['slot_type'],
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

        $blockingDay = $this->findBlockingNonWorkingDay($targetDate, $slot->medical_specialty_id, $targetDoctorId, $this->getNonWorkingDays());
        if ($blockingDay !== null) {
            throw ValidationException::withMessages([
                'slot_date' => "No se puede mover o programar el {$targetDate->format('d/m/Y')}: figura como día no laborable ({$blockingDay->title}).",
            ]);
        }

        $timeChanged = $targetDate->toDateString() !== $slot->slot_date->toDateString()
            || $targetStart !== $slot->start_time
            || $targetEnd !== $slot->end_time
            || $targetDoctorId !== $slot->doctor_id;

        if ($timeChanged) {
            $this->ensureNoOverlap(
                date: $targetDate->toDateString(),
                startTime: $targetStart,
                endTime: $targetEnd,
                specialtyId: $slot->medical_specialty_id,
                doctorId: $targetDoctorId,
                scheduleId: $slot->appointment_schedule_id,
                ignoreSlotId: $slot->id,
            );
        }

        $targetType = (string) ($data['slot_type'] ?? $slot->slot_type->value);
        $isBreak = $targetType === SlotType::Break->value;

        $payload = [
            'slot_date' => $targetDate->toDateString(),
            'start_time' => $targetStart,
            'end_time' => $targetEnd,
            'slot_type' => $targetType,
            'doctor_id' => $targetDoctorId,
            'consulting_room' => array_key_exists('consulting_room', $data) ? $data['consulting_room'] : $slot->consulting_room,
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
     * @param  array<string, mixed>  $data
     * @return array{nonWorkingDay: NonWorkingDay, removedSlots: int}
     */
    public function createNonWorkingDay(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $nonWorkingDay = NonWorkingDay::query()->create([
                'date' => $data['date'],
                'title' => $data['title'],
                'type' => $data['type'],
                'medical_specialty_id' => $data['medical_specialty_id'] ?? null,
                'doctor_id' => $data['doctor_id'] ?? null,
                'is_recurring' => (bool) ($data['is_recurring'] ?? false),
                'notes' => $data['notes'] ?? null,
                'created_by_user_id' => auth()->id(),
            ]);

            $removedSlots = 0;

            if (! empty($data['clear_existing_slots'])) {
                $removedSlots = AppointmentSlot::query()
                    ->whereDate('slot_date', $nonWorkingDay->date->toDateString())
                    ->where('status', '!=', SlotStatus::Booked->value)
                    ->when($nonWorkingDay->medical_specialty_id !== null, fn ($q) => $q->where('medical_specialty_id', $nonWorkingDay->medical_specialty_id))
                    ->when($nonWorkingDay->doctor_id !== null, fn ($q) => $q->where('doctor_id', $nonWorkingDay->doctor_id))
                    ->delete();
            }

            return [
                'nonWorkingDay' => $nonWorkingDay->refresh(),
                'removedSlots' => $removedSlots,
            ];
        });
    }

    public function deleteNonWorkingDay(NonWorkingDay $nonWorkingDay): bool
    {
        return (bool) $nonWorkingDay->delete();
    }

    /**
     * @return Collection<int, NonWorkingDay>
     */
    public function getNonWorkingDays(): Collection
    {
        return NonWorkingDay::query()
            ->with(['medicalSpecialty:id,name', 'doctor.user:id,name'])
            ->orderBy('date')
            ->get();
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

    protected function ensureNoOverlap(
        string $date,
        string $startTime,
        string $endTime,
        int $specialtyId,
        ?int $doctorId,
        ?int $scheduleId,
        ?int $ignoreSlotId = null,
    ): void {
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
     * @return array<string, mixed>
     */
    protected function serializeSlot(AppointmentSlot $slot): array
    {
        return [
            'id' => $slot->id,
            'scheduleId' => $slot->appointment_schedule_id,
            'scheduleName' => $slot->schedule?->name,
            'medicalSpecialtyId' => $slot->medical_specialty_id,
            'medicalSpecialtyName' => $slot->medicalSpecialty?->name ?? '',
            'doctorId' => $slot->doctor_id,
            'doctorName' => $slot->doctor?->user?->name,
            'consultingRoom' => $slot->consulting_room,
            'slotDate' => $slot->slot_date->toDateString(),
            'startTime' => $slot->start_time,
            'endTime' => $slot->end_time,
            'slotType' => $slot->slot_type->value,
            'slotTypeLabel' => $slot->slot_type->label(),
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
        return [
            'id' => $schedule->id,
            'name' => $schedule->name,
            'medicalSpecialtyId' => $schedule->medical_specialty_id,
            'medicalSpecialtyName' => $schedule->medicalSpecialty?->name ?? '',
            'doctorId' => $schedule->doctor_id,
            'doctorName' => $schedule->doctor?->user?->name,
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
        return [
            'id' => $day->id,
            'date' => $day->date->toDateString(),
            'title' => $day->title,
            'type' => $day->type->value,
            'typeLabel' => $day->type->label(),
            'medicalSpecialtyId' => $day->medical_specialty_id,
            'medicalSpecialtyName' => $day->medicalSpecialty?->name,
            'doctorId' => $day->doctor_id,
            'doctorName' => $day->doctor?->user?->name,
            'isRecurring' => (bool) $day->is_recurring,
            'notes' => $day->notes,
        ];
    }
}
