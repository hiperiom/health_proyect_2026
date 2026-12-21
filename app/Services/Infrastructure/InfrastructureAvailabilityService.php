<?php

namespace App\Services\Infrastructure;

use App\Contracts\InfrastructureAvailabilityServiceInterface;
use App\Enums\EffectiveInfrastructureStatus;
use App\Enums\FacilitySpaceType;
use App\Enums\SpaceOperationalStatus;
use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\ConsultingRoom;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use Illuminate\Validation\ValidationException;

class InfrastructureAvailabilityService implements InfrastructureAvailabilityServiceInterface
{
    /**
     * @return array{
     *     is_active: bool,
     *     is_effectively_active: bool,
     *     is_blocked_by_ancestor: bool,
     *     effective_status: string,
     *     blocking_ancestor: array{type: 'health_center'|'branch'|'floor', id: int, uuid: string, name: string}|null,
     * }
     */
    public function resolveCenterStatus(HealthCenter $center): array
    {
        $isActive = (bool) $center->is_active && ! $center->trashed();

        return [
            'is_active' => $isActive,
            'is_effectively_active' => $isActive,
            'is_blocked_by_ancestor' => false,
            'effective_status' => $isActive
                ? EffectiveInfrastructureStatus::Active->value
                : EffectiveInfrastructureStatus::InactiveSelf->value,
            'blocking_ancestor' => null,
        ];
    }

    /**
     * @return array{
     *     is_active: bool,
     *     is_effectively_active: bool,
     *     is_blocked_by_ancestor: bool,
     *     effective_status: string,
     *     blocking_ancestor: array{type: 'health_center'|'branch'|'floor', id: int, uuid: string, name: string}|null,
     * }
     */
    public function resolveBranchStatus(Ambulatory $branch, ?HealthCenter $center = null): array
    {
        $ownActive = (bool) $branch->is_active && ! $branch->trashed();
        $blocking = null;

        if ($branch->health_center_id !== null) {
            $parentCenter = $center ?? ($branch->relationLoaded('healthCenter')
                ? $branch->healthCenter
                : HealthCenter::withTrashed()->find($branch->health_center_id));

            if ($parentCenter === null || $parentCenter->trashed() || ! $parentCenter->is_active) {
                $blocking = [
                    'type' => 'health_center',
                    'id' => $parentCenter instanceof HealthCenter ? $parentCenter->id : (int) $branch->health_center_id,
                    'uuid' => $parentCenter instanceof HealthCenter ? (string) $parentCenter->uuid : '',
                    'name' => $parentCenter instanceof HealthCenter ? $parentCenter->name : 'Centro de salud',
                ];
            }
        }

        return $this->formatResolvedStatus($ownActive, $blocking);
    }

    /**
     * @return array{
     *     is_active: bool,
     *     is_effectively_active: bool,
     *     is_blocked_by_ancestor: bool,
     *     effective_status: string,
     *     blocking_ancestor: array{type: 'health_center'|'branch'|'floor', id: int, uuid: string, name: string}|null,
     * }
     */
    public function resolveFloorStatus(
        BranchFloor $floor,
        ?Ambulatory $branch = null,
        ?HealthCenter $center = null,
    ): array {
        $ownActive = (bool) $floor->is_active && ! $floor->trashed();

        $parentBranch = $branch ?? ($floor->relationLoaded('branch')
            ? $floor->branch
            : Ambulatory::withTrashed()->with('healthCenter')->find($floor->ambulatory_id));

        if ($parentBranch === null) {
            return $this->formatResolvedStatus($ownActive, [
                'type' => 'branch',
                'id' => (int) $floor->ambulatory_id,
                'uuid' => '',
                'name' => 'Sucursal',
            ]);
        }

        $branchStatus = $this->resolveBranchStatus($parentBranch, $center);

        $blocking = $branchStatus['blocking_ancestor'];
        if ($blocking === null && (! $parentBranch->is_active || $parentBranch->trashed())) {
            $blocking = [
                'type' => 'branch',
                'id' => $parentBranch->id,
                'uuid' => (string) $parentBranch->uuid,
                'name' => $parentBranch->name,
            ];
        }

        return $this->formatResolvedStatus($ownActive, $blocking);
    }

    /**
     * @return array{
     *     is_active: bool,
     *     is_effectively_active: bool,
     *     is_blocked_by_ancestor: bool,
     *     effective_status: string,
     *     blocking_ancestor: array{type: 'health_center'|'branch'|'floor', id: int, uuid: string, name: string}|null,
     * }
     */
    public function resolveSpaceStatus(
        FacilitySpace $space,
        ?BranchFloor $floor = null,
        ?Ambulatory $branch = null,
        ?HealthCenter $center = null,
    ): array {
        $ownActive = (bool) $space->is_active && ! $space->trashed();

        $parentFloor = $floor ?? ($space->relationLoaded('floor')
            ? $space->floor
            : BranchFloor::withTrashed()->with('branch.healthCenter')->find($space->branch_floor_id));

        if ($parentFloor === null) {
            return $this->formatResolvedStatus($ownActive, [
                'type' => 'floor',
                'id' => (int) $space->branch_floor_id,
                'uuid' => '',
                'name' => 'Piso',
            ]);
        }

        $floorStatus = $this->resolveFloorStatus($parentFloor, $branch, $center);

        $blocking = $floorStatus['blocking_ancestor'];
        if ($blocking === null && (! $parentFloor->is_active || $parentFloor->trashed())) {
            $blocking = [
                'type' => 'floor',
                'id' => $parentFloor->id,
                'uuid' => (string) $parentFloor->uuid,
                'name' => $parentFloor->name,
            ];
        }

        return $this->formatResolvedStatus($ownActive, $blocking);
    }

    public function assertCenterIsOperational(int $centerId, string $field = 'health_center_id'): HealthCenter
    {
        $center = HealthCenter::query()->find($centerId);

        if ($center === null) {
            throw ValidationException::withMessages([
                $field => 'El centro de salud seleccionado no existe o fue eliminado.',
            ]);
        }

        if (! $center->is_active) {
            throw ValidationException::withMessages([
                $field => "El centro de salud «{$center->name}» está desactivado y no puede utilizarse operativamente.",
            ]);
        }

        return $center;
    }

    public function assertBranchIsOperational(
        int $branchId,
        ?int $expectedCenterId = null,
        string $field = 'ambulatory_id',
    ): Ambulatory {
        $branch = Ambulatory::query()->with('healthCenter')->find($branchId);

        if ($branch === null) {
            throw ValidationException::withMessages([
                $field => 'La sucursal seleccionada no existe o fue eliminada.',
            ]);
        }

        if ($expectedCenterId !== null && (int) $branch->health_center_id !== $expectedCenterId) {
            throw ValidationException::withMessages([
                $field => 'La sucursal seleccionada no pertenece al centro de salud indicado.',
            ]);
        }

        $status = $this->resolveBranchStatus($branch);

        if (! $status['is_effectively_active']) {
            throw ValidationException::withMessages([
                $field => $this->buildBlockedMessage("La sucursal «{$branch->name}»", $status),
            ]);
        }

        return $branch;
    }

    public function assertFloorIsOperational(int $floorId, string $field = 'branch_floor_id'): BranchFloor
    {
        $floor = BranchFloor::query()->with('branch.healthCenter')->find($floorId);

        if ($floor === null) {
            throw ValidationException::withMessages([
                $field => 'El piso seleccionado no existe o fue eliminado.',
            ]);
        }

        $status = $this->resolveFloorStatus($floor);

        if (! $status['is_effectively_active']) {
            throw ValidationException::withMessages([
                $field => $this->buildBlockedMessage("El piso «{$floor->name}»", $status),
            ]);
        }

        return $floor;
    }

    public function assertSpaceCanBeAssigned(
        int $spaceId,
        ?int $expectedBranchId = null,
        bool $requireBookable = false,
        bool $requireAvailableStatus = false,
        string $field = 'facility_space_id',
    ): FacilitySpace {
        $space = FacilitySpace::query()->with('floor.branch.healthCenter')->find($spaceId);

        if ($space === null) {
            throw ValidationException::withMessages([
                $field => 'El espacio operativo seleccionado no existe o fue eliminado.',
            ]);
        }

        if ($expectedBranchId !== null && $space->floor->ambulatory_id !== $expectedBranchId) {
            throw ValidationException::withMessages([
                $field => "El espacio «{$space->name} ({$space->code})» no pertenece a la sucursal seleccionada.",
            ]);
        }

        $status = $this->resolveSpaceStatus($space);

        if (! $status['is_effectively_active']) {
            throw ValidationException::withMessages([
                $field => $this->buildBlockedMessage("El espacio «{$space->name} ({$space->code})»", $status),
            ]);
        }

        if ($requireBookable && (! $space->is_bookable || ! in_array($space->space_type->value, FacilitySpaceType::schedulableValues(), true))) {
            throw ValidationException::withMessages([
                $field => "El espacio «{$space->name} ({$space->code})» no está habilitado para agendamiento médico.",
            ]);
        }

        if ($requireAvailableStatus && $space->operational_status !== SpaceOperationalStatus::Available) {
            throw ValidationException::withMessages([
                $field => "El espacio «{$space->name} ({$space->code})» se encuentra en estado «{$space->operational_status->label()}» y no puede asignarse.",
            ]);
        }

        return $space;
    }

    public function assertConsultingRoomCanBeAssigned(
        int $consultingRoomId,
        ?int $expectedBranchId = null,
        string $field = 'consulting_room_id',
    ): void {
        $room = ConsultingRoom::query()
            ->with(['floorRecord.branch.healthCenter', 'facilitySpace.floor.branch.healthCenter'])
            ->find($consultingRoomId);

        if ($room === null) {
            throw ValidationException::withMessages([
                $field => 'El consultorio seleccionado no existe o fue eliminado.',
            ]);
        }

        if (! $room->is_active) {
            throw ValidationException::withMessages([
                $field => "El consultorio «{$room->name} ({$room->code})» está desactivado y no puede utilizarse.",
            ]);
        }

        if ($room->facilitySpace !== null) {
            $this->assertSpaceCanBeAssigned(
                spaceId: $room->facilitySpace->id,
                expectedBranchId: $expectedBranchId,
                requireBookable: true,
                field: $field,
            );

            return;
        }

        if ($room->branch_floor_id !== null) {
            if ($expectedBranchId !== null && (int) $room->floorRecord?->ambulatory_id !== $expectedBranchId) {
                throw ValidationException::withMessages([
                    $field => "El consultorio «{$room->name} ({$room->code})» no pertenece a la sucursal seleccionada.",
                ]);
            }

            $this->assertFloorIsOperational($room->branch_floor_id, $field);
        }
    }

    /**
     * @param  array{type: 'health_center'|'branch'|'floor', id: int, uuid: string, name: string}|null  $blocking
     * @return array{
     *     is_active: bool,
     *     is_effectively_active: bool,
     *     is_blocked_by_ancestor: bool,
     *     effective_status: string,
     *     blocking_ancestor: array{type: 'health_center'|'branch'|'floor', id: int, uuid: string, name: string}|null,
     * }
     */
    private function formatResolvedStatus(bool $ownActive, ?array $blocking): array
    {
        $isBlocked = $blocking !== null;

        $effectiveStatus = match (true) {
            $ownActive && ! $isBlocked => EffectiveInfrastructureStatus::Active->value,
            $ownActive => EffectiveInfrastructureStatus::BlockedByParent->value,
            $isBlocked => EffectiveInfrastructureStatus::InactiveAndBlocked->value,
            default => EffectiveInfrastructureStatus::InactiveSelf->value,
        };

        return [
            'is_active' => $ownActive,
            'is_effectively_active' => $ownActive && ! $isBlocked,
            'is_blocked_by_ancestor' => $isBlocked,
            'effective_status' => $effectiveStatus,
            'blocking_ancestor' => $blocking,
        ];
    }

    /**
     * @param  array{
     *     is_active: bool,
     *     is_effectively_active: bool,
     *     is_blocked_by_ancestor: bool,
     *     effective_status: string,
     *     blocking_ancestor: array{type: 'health_center'|'branch'|'floor', id: int, uuid: string, name: string}|null,
     * }  $status
     */
    private function buildBlockedMessage(string $subject, array $status): string
    {
        $ancestor = $status['blocking_ancestor'];

        if ($ancestor !== null) {
            $ancestorLabel = match ($ancestor['type']) {
                'health_center' => 'el centro de salud',
                'branch' => 'la sucursal',
                'floor' => 'el piso',
            };

            return "{$subject} no puede utilizarse porque {$ancestorLabel} «{$ancestor['name']}» está desactivado.";
        }

        return "{$subject} está desactivado y no puede utilizarse operativamente.";
    }
}
