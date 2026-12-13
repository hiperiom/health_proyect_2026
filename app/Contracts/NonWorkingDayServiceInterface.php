<?php

namespace App\Contracts;

use App\Models\NonWorkingDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface NonWorkingDayServiceInterface
{
    /**
     * Paginate non-working days matching the provided filters.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, NonWorkingDay>
     */
    public function paginate(array $filters, int $perPage = 10): LengthAwarePaginator;

    /**
     * Return all non-working days ordered chronologically.
     *
     * @return Collection<int, NonWorkingDay>
     */
    public function getAllOrdered(): Collection;

    /**
     * Compute aggregate KPI counts for non-working days.
     *
     * @return array{
     *     total: int,
     *     holidays: int,
     *     medicalVacations: int,
     *     administrativeBlocks: int,
     *     recurringCount: int,
     *     upcomingCount: int,
     * }
     */
    public function getSummaryStats(): array;

    /**
     * Return active medical specialties for scope selection.
     *
     * @return list<array{id: int, name: string}>
     */
    public function getSpecialtyOptions(): array;

    /**
     * Return active doctors with their specialties for scope selection.
     *
     * @return list<array{id: int, name: string, specialtyIds: list<int>, licenseNumber: ?string}>
     */
    public function getDoctorOptions(): array;

    /**
     * Register a non-working day and optionally remove conflicting available slots.
     *
     * @param  array<string, mixed>  $data
     * @return array{nonWorkingDay: NonWorkingDay, removedSlots: int}
     */
    public function create(array $data): array;

    /**
     * Update an existing non-working day and optionally clear conflicting available slots.
     *
     * @param  array<string, mixed>  $data
     * @return array{nonWorkingDay: NonWorkingDay, removedSlots: int}
     */
    public function update(NonWorkingDay $nonWorkingDay, array $data): array;

    public function delete(NonWorkingDay $nonWorkingDay): bool;

    /**
     * Serialize a non-working day model for Inertia/JSON responses.
     *
     * @return array<string, mixed>
     */
    public function serialize(NonWorkingDay $day): array;
}
