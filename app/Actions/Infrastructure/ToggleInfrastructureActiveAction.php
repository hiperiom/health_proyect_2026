<?php

namespace App\Actions\Infrastructure;

use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Services\Doctor\FacilitySpecialtySyncService;
use App\Services\Infrastructure\InfrastructureAuditService;
use App\Services\Infrastructure\LegacySpaceBridgeService;
use Illuminate\Support\Facades\DB;

class ToggleInfrastructureActiveAction
{
    public function __construct(
        protected InfrastructureAuditService $auditService,
        protected FacilitySpecialtySyncService $facilitySpecialtySync,
        protected LegacySpaceBridgeService $legacyBridge,
    ) {}

    /**
     * Toggle ONLY the target node's own `is_active` flag so descendants keep
     * their individual configuration when the ancestor is later reactivated.
     *
     * @template TModel of HealthCenter|Ambulatory|BranchFloor|FacilitySpace
     *
     * @param  TModel  $entity
     * @return TModel
     */
    public function execute(HealthCenter|Ambulatory|BranchFloor|FacilitySpace $entity): HealthCenter|Ambulatory|BranchFloor|FacilitySpace
    {
        return DB::transaction(function () use ($entity) {
            $previousIsActive = (bool) $entity->is_active;
            $newIsActive = ! $previousIsActive;

            $entity->update([
                'is_active' => $newIsActive,
            ]);

            $affectedDescendants = $this->countDescendants($entity);

            if ($entity instanceof HealthCenter) {
                $this->facilitySpecialtySync->syncForFacilities(
                    $entity->branches()->pluck('id')->all(),
                    [$entity->id],
                );
            } elseif ($entity instanceof Ambulatory) {
                $this->facilitySpecialtySync->syncForFacilities(
                    [$entity->id],
                    array_filter([$entity->health_center_id]),
                );
            } elseif ($entity instanceof FacilitySpace) {
                $this->legacyBridge->syncToLegacy($entity->refresh());
            }

            $this->auditService->recordStatusChange(
                $entity,
                $previousIsActive,
                $newIsActive,
                $affectedDescendants,
            );

            return $entity->refresh();
        });
    }

    private function countDescendants(HealthCenter|Ambulatory|BranchFloor|FacilitySpace $entity): int
    {
        if ($entity instanceof HealthCenter) {
            $branchIds = $entity->branches()->pluck('id')->all();
            if ($branchIds === []) {
                return 0;
            }

            $floorIds = BranchFloor::query()->whereIn('ambulatory_id', $branchIds)->pluck('id')->all();
            $spacesCount = $floorIds === []
                ? 0
                : FacilitySpace::query()->whereIn('branch_floor_id', $floorIds)->count();

            return count($branchIds) + count($floorIds) + $spacesCount;
        }

        if ($entity instanceof Ambulatory) {
            $floorIds = $entity->floors()->pluck('id')->all();
            $spacesCount = $floorIds === []
                ? 0
                : FacilitySpace::query()->whereIn('branch_floor_id', $floorIds)->count();

            return count($floorIds) + $spacesCount;
        }

        if ($entity instanceof BranchFloor) {
            return $entity->spaces()->count();
        }

        return 0;
    }
}
