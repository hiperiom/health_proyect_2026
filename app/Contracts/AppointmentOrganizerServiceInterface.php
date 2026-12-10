<?php

namespace App\Contracts;

use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\NonWorkingDay;
use Illuminate\Support\Collection;

interface AppointmentOrganizerServiceInterface
{
    /**
     * Resolve calendar payload for the requested date range and filters.
     *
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
    public function getCalendarData(array $filters): array;

    /**
     * @return list<array{id: int, name: string, description: string|null, imageUrl: string|null, parent_id: int|null}>
     */
    public function getSpecialtyOptions(): array;

    /**
     * @return list<array{id: int, name: string, specialtyIds: list<int>, specialtyNames: list<string>, licenseNumber: string|null, photoUrl: string|null}>
     */
    public function getDoctorOptions(): array;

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
    public function getAvailableConsultingRooms(array $criteria): array;

    /**
     * Create a schedule and automatically generate all eligible slots skipping weekends (unless enabled) and non-working days.
     *
     * @param  array<string, mixed>  $data
     * @return array{schedule: AppointmentSchedule, createdSlots: int, skippedNonWorkingDays: int}
     */
    public function createSchedule(array $data): array;

    public function deleteSchedule(AppointmentSchedule $schedule): bool;

    /**
     * Create a single manual slot or break block on the timeline.
     *
     * @param  array<string, mixed>  $data
     */
    public function createSlot(array $data): AppointmentSlot;

    /**
     * Move, resize, toggle visibility, or update details of an existing slot or break block.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSlot(AppointmentSlot $slot, array $data): AppointmentSlot;

    public function deleteSlot(AppointmentSlot $slot): bool;

    /**
     * Register a non-working day (holiday, medical vacation, or block) and optionally remove conflicting available slots.
     *
     * @param  array<string, mixed>  $data
     * @return array{nonWorkingDay: NonWorkingDay, removedSlots: int}
     */
    public function createNonWorkingDay(array $data): array;

    public function deleteNonWorkingDay(NonWorkingDay $nonWorkingDay): bool;

    /**
     * @return Collection<int, NonWorkingDay>
     */
    public function getNonWorkingDays(): Collection;
}
