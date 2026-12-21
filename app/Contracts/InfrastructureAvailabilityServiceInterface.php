<?php

namespace App\Contracts;

use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;

/**
 * @phpstan-type BlockingAncestor array{type: 'health_center'|'branch'|'floor', id: int, uuid: string, name: string}
 * @phpstan-type ResolvedStatus array{
 *     is_active: bool,
 *     is_effectively_active: bool,
 *     is_blocked_by_ancestor: bool,
 *     effective_status: string,
 *     blocking_ancestor: BlockingAncestor|null,
 * }
 */
interface InfrastructureAvailabilityServiceInterface
{
    /**
     * @return ResolvedStatus
     */
    public function resolveCenterStatus(HealthCenter $center): array;

    /**
     * @return ResolvedStatus
     */
    public function resolveBranchStatus(Ambulatory $branch, ?HealthCenter $center = null): array;

    /**
     * @return ResolvedStatus
     */
    public function resolveFloorStatus(BranchFloor $floor, ?Ambulatory $branch = null, ?HealthCenter $center = null): array;

    /**
     * @return ResolvedStatus
     */
    public function resolveSpaceStatus(
        FacilitySpace $space,
        ?BranchFloor $floor = null,
        ?Ambulatory $branch = null,
        ?HealthCenter $center = null,
    ): array;

    public function assertCenterIsOperational(int $centerId, string $field = 'health_center_id'): HealthCenter;

    public function assertBranchIsOperational(
        int $branchId,
        ?int $expectedCenterId = null,
        string $field = 'ambulatory_id',
    ): Ambulatory;

    public function assertFloorIsOperational(int $floorId, string $field = 'branch_floor_id'): BranchFloor;

    public function assertSpaceCanBeAssigned(
        int $spaceId,
        ?int $expectedBranchId = null,
        bool $requireBookable = false,
        bool $requireAvailableStatus = false,
        string $field = 'facility_space_id',
    ): FacilitySpace;

    public function assertConsultingRoomCanBeAssigned(
        int $consultingRoomId,
        ?int $expectedBranchId = null,
        string $field = 'consulting_room_id',
    ): void;
}
