<?php

namespace App\Services\Infrastructure;

use App\Models\Ambulatory;
use App\Models\AuditLog;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use Illuminate\Support\Facades\Auth;

class InfrastructureAuditService
{
    public function recordBranchCreatedWithGroundFloor(
        Ambulatory $branch,
        BranchFloor $groundFloor,
    ): AuditLog {
        return AuditLog::query()->create([
            'user_id' => Auth::id(),
            'action' => 'INSERT',
            'target_resource' => 'health-centers.branches.store',
            'target_id' => $branch->id,
            'payload' => [
                'event' => 'branch_created_with_ground_floor',
                'entity_type' => 'branch',
                'entity_id' => $branch->id,
                'entity_uuid' => $branch->uuid,
                'health_center_id' => $branch->health_center_id,
                'branch_name' => $branch->name,
                'is_active' => (bool) $branch->is_active,
                'ground_floor_id' => $groundFloor->id,
                'ground_floor_uuid' => $groundFloor->uuid,
                'ground_floor_code' => $groundFloor->code,
                'ground_floor_order' => (int) $groundFloor->floor_order,
            ],
            'ip_address' => request()->ip(),
            'performed_at' => now()->utc(),
        ]);
    }

    public function recordStatusChange(
        HealthCenter|Ambulatory|BranchFloor|FacilitySpace $entity,
        bool $previousIsActive,
        bool $newIsActive,
        int $affectedDescendantsCount,
    ): AuditLog {
        [$entityType, $resource] = match (true) {
            $entity instanceof HealthCenter => ['health_center', 'health-centers.toggleActive'],
            $entity instanceof Ambulatory => ['branch', 'health-centers.branches.toggleActive'],
            $entity instanceof BranchFloor => ['floor', 'health-centers.floors.toggleActive'],
            default => ['space', 'health-centers.spaces.toggleActive'],
        };

        return AuditLog::query()->create([
            'user_id' => Auth::id(),
            'action' => 'UPDATE',
            'target_resource' => $resource,
            'target_id' => (int) $entity->getKey(),
            'payload' => [
                'event' => 'infrastructure_status_changed',
                'entity_type' => $entityType,
                'entity_id' => (int) $entity->getKey(),
                'entity_uuid' => (string) $entity->getAttribute('uuid'),
                'entity_name' => (string) $entity->getAttribute('name'),
                'previous_is_active' => $previousIsActive,
                'new_is_active' => $newIsActive,
                'affected_descendants_count' => $affectedDescendantsCount,
            ],
            'ip_address' => request()->ip(),
            'performed_at' => now()->utc(),
        ]);
    }

    public function recordOperationalStatusChange(
        FacilitySpace $space,
        string $previousStatus,
        string $newStatus,
    ): AuditLog {
        return AuditLog::query()->create([
            'user_id' => Auth::id(),
            'action' => 'UPDATE',
            'target_resource' => 'health-centers.spaces.operationalStatus',
            'target_id' => $space->id,
            'payload' => [
                'event' => 'space_operational_status_changed',
                'entity_type' => 'space',
                'entity_id' => $space->id,
                'entity_uuid' => $space->uuid,
                'entity_code' => $space->code,
                'previous_operational_status' => $previousStatus,
                'new_operational_status' => $newStatus,
            ],
            'ip_address' => request()->ip(),
            'performed_at' => now()->utc(),
        ]);
    }
}
