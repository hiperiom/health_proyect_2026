<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

interface AssistanceDirectoryServiceInterface
{
    /**
     * Resolve the active branch scope for the given user, enforcing anti-IDOR
     * isolation for non-superuser roles.
     *
     * @return array{
     *     branch: array{id: int, health_center_id: int, health_center_name: string, name: string, code: ?string}|null,
     *     canSwitchBranch: bool,
     *     availableBranches: list<array{id: int, health_center_id: int, health_center_name: string, name: string, code: ?string}>,
     *     forbiddenBranchRequested: bool,
     * }
     */
    public function resolveActorBranchContext(User $actor, ?int $requestedAmbulatoryId): array;

    /**
     * List active specialties associated with the given branch along with daily
     * doctor and occupancy summaries for the requested date.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     description: ?string,
     *     image: ?string,
     *     parent_id: ?int,
     *     parent_name: ?string,
     *     doctors_count: int,
     *     doctors_with_agenda_count: int,
     *     booked_count: int,
     *     total_capacity: int,
     *     remaining_count: int,
     *     has_agenda_on_date: bool,
     * }>
     */
    public function getSpecialtyOptions(int $healthCenterId, int $ambulatoryId, string $date, ?string $search = null): array;

    /**
     * List all active doctors assigned to the given branch and specialty with
     * their daily occupancy metrics for the requested date.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function getDoctorsForSpecialty(
        int $healthCenterId,
        int $ambulatoryId,
        int $medicalSpecialtyId,
        string $date,
        array $filters,
    ): LengthAwarePaginator;

    /**
     * Build the read-only daily turn detail payload (booked patients and empty
     * remaining slots) for a doctor in the given branch and specialty.
     *
     * @return array<string, mixed>|null
     */
    public function getDoctorDailyTurns(
        int $healthCenterId,
        int $ambulatoryId,
        int $medicalSpecialtyId,
        int $doctorId,
        string $date,
    ): ?array;
}
