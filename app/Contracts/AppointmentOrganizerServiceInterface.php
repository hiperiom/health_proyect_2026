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
     * @return list<array{id: int, name: string, centerTypeLabel: string, description: string|null, imageUrl: string|null, branchesCount: int, specialtyIds: list<int>}>
     */
    public function getHealthCenterOptions(): array;

    /**
     * @return list<array{id: int, healthCenterId: int, healthCenterName: string, name: string, description: string|null, imageUrl: string|null, specialtyIds: list<int>, doctorIds: list<int>}>
     */
    public function getBranchOptions(): array;

    /**
     * @return list<array{id: int, name: string, description: string|null, imageUrl: string|null, parent_id: int|null, healthCenterIds: list<int>, ambulatoryIds: list<int>}>
     */
    public function getSpecialtyOptions(): array;

    /**
     * @return list<array{id: int, name: string, specialtyIds: list<int>, specialtyNames: list<string>, healthCenterIds: list<int>, ambulatoryIds: list<int>, licenseNumber: string|null, photoUrl: string|null}>
     */
    public function getDoctorOptions(): array;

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
    public function getFocusedDoctor(int $doctorId): ?array;

    /**
     * Return active, bookable spaces (Consultorios, Cubículos, Laboratorios) scoped to the
     * selected branch (when supplied), separated into free (`rooms`) and occupied (`occupiedRooms`).
     *
     * @param  array<string, mixed>  $criteria
     * @return array{
     *     rooms: list<array<string, mixed>>,
     *     occupiedRooms: list<array<string, mixed>>,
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

    /**
     * Return renewable schedules with calculated next period, slot estimates, and conflict diagnostics.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     healthCenterId: int|null,
     *     healthCenterName: string|null,
     *     ambulatoryId: int|null,
     *     ambulatoryName: string|null,
     *     medicalSpecialtyId: int,
     *     medicalSpecialtyName: string,
     *     doctorId: int|null,
     *     doctorName: string|null,
     *     consultingRoomId: int|null,
     *     facilitySpaceId: int|null,
     *     consultingRoom: string|null,
     *     periodType: string,
     *     periodTypeLabel: string,
     *     currentStartDate: string,
     *     currentEndDate: string,
     *     nextStartDate: string,
     *     nextEndDate: string,
     *     isExpired: bool,
     *     daysUntilExpiry: int,
     *     shiftPreset: string,
     *     shiftPresetLabel: string,
     *     startTime: string,
     *     endTime: string,
     *     breakStartTime: string|null,
     *     breakEndTime: string|null,
     *     patientsPerHour: int,
     *     visibility: string,
     *     visibilityLabel: string,
     *     appointmentModality: string,
     *     appointmentModalityLabel: string,
     *     workDays: list<int>,
     *     isActive: bool,
     *     requiresPhysicalSpace: bool,
     *     eligibleDaysCount: int,
     *     estimatedAttentionSlots: int,
     *     estimatedBreakBlocks: int,
     *     skippedNonWorkingDays: int,
     *     canRenew: bool,
     *     blockingReason: string|null,
     *     doctorConflict: string|null,
     *     roomConflict: array{doctorName: string, specialtyName: string, scheduleName: string|null, sampleDate: string, startTime: string, endTime: string, conflictDaysCount: int}|null,
     *     roomMissingOrInactive: bool,
     *     availableAlternativeRooms: list<array<string, mixed>>,
     * }>
     */
    public function getRenewableSchedules(?int $doctorId = null, ?int $specialtyId = null): array;

    /**
     * Extend an existing schedule to the next period and generate slots without removing historical data.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{schedule: AppointmentSchedule, createdSlots: int, skippedNonWorkingDays: int, nextStartDate: string, nextEndDate: string}
     */
    public function renewSchedule(AppointmentSchedule $schedule, array $overrides = []): array;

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
     * @return Collection<int, NonWorkingDay>
     */
    public function getNonWorkingDays(): Collection;
}
