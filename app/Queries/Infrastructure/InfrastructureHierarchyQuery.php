<?php

namespace App\Queries\Infrastructure;

use App\Contracts\InfrastructureAvailabilityServiceInterface;
use App\Enums\FacilitySpaceType;
use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class InfrastructureHierarchyQuery
{
    public function __construct(
        protected InfrastructureAvailabilityServiceInterface $availability,
    ) {}

    /**
     * Load the consolidated hierarchy workspace (HealthCenter -> Branch -> Floor -> Space)
     * with eager loading (no N+1 queries), multi-site clinical scoping, filters, and KPIs.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     centers: list<array<string, mixed>>,
     *     stats: array{
     *         totalCenters: int,
     *         activeCenters: int,
     *         totalBranches: int,
     *         activeBranches: int,
     *         totalFloors: int,
     *         totalSpaces: int,
     *         operationalSpaces: int,
     *         blockedSpaces: int,
     *         spacesByType: array<string, int>
     *     }
     * }
     */
    public function getWorkspace(array $filters, ?User $user = null): array
    {
        [$allowedCenterIds, $allowedBranchIds] = $this->resolveUserScope($user);

        $centersQuery = HealthCenter::query()
            ->with([
                'branches' => function ($branchQuery) use ($allowedBranchIds): void {
                    $branchQuery
                        ->when($allowedBranchIds !== null, fn ($q) => $q->whereIn('ambulatories.id', $allowedBranchIds))
                        ->with([
                            'floors' => fn ($floorQuery) => $floorQuery
                                ->with(['spaces' => fn ($spaceQuery) => $spaceQuery->orderBy('code')->orderBy('id')])
                                ->orderBy('floor_order')
                                ->orderBy('id'),
                        ])
                        ->orderByDesc('is_active')
                        ->orderBy('name');
                },
            ])
            ->when($allowedCenterIds !== null, fn ($q) => $q->whereIn('health_centers.id', $allowedCenterIds))
            ->orderByDesc('is_active')
            ->orderBy('name');

        $allCenters = $centersQuery->get();

        // Compute global scoped KPIs before search/status narrowing
        $stats = $this->computeStats($allCenters);

        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $centerType = (string) ($filters['center_type'] ?? 'all');
        $statusFilter = (string) ($filters['status'] ?? 'all');
        $spaceTypeFilter = (string) ($filters['space_type'] ?? 'all');

        $serializedCenters = [];

        foreach ($allCenters as $center) {
            if ($centerType !== '' && $centerType !== 'all' && $center->center_type !== $centerType) {
                continue;
            }

            $centerStatus = $this->availability->resolveCenterStatus($center);
            $centerMatchesSearch = $search === ''
                || $this->containsText($center->name, $search)
                || $this->containsText($center->tax_id, $search)
                || $this->containsText($center->email, $search);

            $centerMatchesStatus = $this->matchesStatusFilter($centerStatus, $statusFilter);

            $serializedBranches = [];
            $centerHasMatchingSpaceType = false;

            foreach ($center->branches as $branch) {
                $branchStatus = $this->availability->resolveBranchStatus($branch, $center);
                $branchMatchesSearch = $search === ''
                    || $centerMatchesSearch
                    || $this->containsText($branch->name, $search)
                    || $this->containsText($branch->code, $search);

                $serializedFloors = [];
                $branchHasMatchingSpaceType = false;

                foreach ($branch->floors as $floor) {
                    $floorStatus = $this->availability->resolveFloorStatus($floor, $branch, $center);
                    $floorMatchesSearch = $search === ''
                        || $branchMatchesSearch
                        || $this->containsText($floor->name, $search)
                        || $this->containsText($floor->code, $search);

                    $serializedSpaces = [];
                    $floorActiveSpacesCount = 0;
                    $floorBlockedSpacesCount = 0;
                    $floorSpaceCountsByType = $this->emptySpaceTypeCounts();

                    foreach ($floor->spaces as $space) {
                        $spaceStatus = $this->availability->resolveSpaceStatus($space, $floor, $branch, $center);
                        $typeVal = $space->space_type->value;
                        $floorSpaceCountsByType[$typeVal] = ($floorSpaceCountsByType[$typeVal] ?? 0) + 1;

                        if ($spaceStatus['is_effectively_active']) {
                            $floorActiveSpacesCount++;
                        }
                        if ($spaceStatus['is_blocked_by_ancestor']) {
                            $floorBlockedSpacesCount++;
                        }

                        if ($spaceTypeFilter !== '' && $spaceTypeFilter !== 'all' && $typeVal !== $spaceTypeFilter) {
                            continue;
                        }

                        if (! $this->matchesStatusFilter($spaceStatus, $statusFilter)) {
                            continue;
                        }

                        $spaceMatchesSearch = $search === ''
                            || $floorMatchesSearch
                            || $this->containsText($space->name, $search)
                            || $this->containsText($space->code, $search)
                            || $this->containsText($space->wing, $search);

                        if (! $spaceMatchesSearch) {
                            continue;
                        }

                        $floorHasTypeMatch = true;
                        $branchHasMatchingSpaceType = true;
                        $centerHasMatchingSpaceType = true;

                        $serializedSpaces[] = $this->serializeSpace($space, $floor, $branch, $center, $spaceStatus);
                    }

                    $floorVisible = match (true) {
                        $serializedSpaces !== [] => true,
                        $spaceTypeFilter !== '' && $spaceTypeFilter !== 'all' => false,
                        $statusFilter !== '' && $statusFilter !== 'all' => $this->matchesStatusFilter($floorStatus, $statusFilter) && $floorMatchesSearch,
                        $search !== '' => $floorMatchesSearch,
                        default => true,
                    };

                    if (! $floorVisible) {
                        continue;
                    }

                    $serializedFloors[] = $this->serializeFloor(
                        $floor,
                        $branch,
                        $floorStatus,
                        $serializedSpaces,
                        $floor->spaces->count(),
                        $floorActiveSpacesCount,
                        $floorBlockedSpacesCount,
                        $floorSpaceCountsByType,
                    );
                }

                $branchVisible = match (true) {
                    $serializedFloors !== [] => true,
                    $spaceTypeFilter !== '' && $spaceTypeFilter !== 'all' => $branchHasMatchingSpaceType,
                    $statusFilter !== '' && $statusFilter !== 'all' => $this->matchesStatusFilter($branchStatus, $statusFilter) && $branchMatchesSearch,
                    $search !== '' => $branchMatchesSearch,
                    default => true,
                };

                if (! $branchVisible) {
                    continue;
                }

                $serializedBranches[] = $this->serializeBranch($branch, $center, $branchStatus, $serializedFloors);
            }

            $centerVisible = match (true) {
                $serializedBranches !== [] => true,
                $spaceTypeFilter !== '' && $spaceTypeFilter !== 'all' => $centerHasMatchingSpaceType,
                $statusFilter !== '' && $statusFilter !== 'all' => $centerMatchesStatus && $centerMatchesSearch,
                $search !== '' => $centerMatchesSearch,
                default => true,
            };

            if (! $centerVisible) {
                continue;
            }

            $serializedCenters[] = $this->serializeCenter($center, $centerStatus, $serializedBranches);
        }

        return [
            'centers' => $serializedCenters,
            'stats' => $stats,
        ];
    }

    /**
     * @param  Collection<int, HealthCenter>  $centers
     * @return array{
     *     totalCenters: int,
     *     activeCenters: int,
     *     totalBranches: int,
     *     activeBranches: int,
     *     totalFloors: int,
     *     totalSpaces: int,
     *     operationalSpaces: int,
     *     blockedSpaces: int,
     *     spacesByType: array<string, int>
     * }
     */
    private function computeStats($centers): array
    {
        $spacesByType = $this->emptySpaceTypeCounts();
        $activeCenters = 0;
        $totalBranches = 0;
        $activeBranches = 0;
        $totalFloors = 0;
        $totalSpaces = 0;
        $operationalSpaces = 0;
        $blockedSpaces = 0;

        foreach ($centers as $center) {
            if ($center->is_active) {
                $activeCenters++;
            }

            foreach ($center->branches as $branch) {
                $totalBranches++;
                $branchStatus = $this->availability->resolveBranchStatus($branch, $center);
                if ($branchStatus['is_effectively_active']) {
                    $activeBranches++;
                }

                foreach ($branch->floors as $floor) {
                    $totalFloors++;

                    foreach ($floor->spaces as $space) {
                        $totalSpaces++;
                        $typeVal = $space->space_type->value;
                        $spacesByType[$typeVal] = ($spacesByType[$typeVal] ?? 0) + 1;

                        $spaceStatus = $this->availability->resolveSpaceStatus($space, $floor, $branch, $center);
                        if ($spaceStatus['is_effectively_active']) {
                            $operationalSpaces++;
                        }
                        if ($spaceStatus['is_blocked_by_ancestor']) {
                            $blockedSpaces++;
                        }
                    }
                }
            }
        }

        return [
            'totalCenters' => $centers->count(),
            'activeCenters' => $activeCenters,
            'totalBranches' => $totalBranches,
            'activeBranches' => $activeBranches,
            'totalFloors' => $totalFloors,
            'totalSpaces' => $totalSpaces,
            'operationalSpaces' => $operationalSpaces,
            'blockedSpaces' => $blockedSpaces,
            'spacesByType' => $spacesByType,
        ];
    }

    /**
     * Restrict hierarchy to assigned facilities when the active role is clinical (e.g. doctor).
     *
     * @return array{0: list<int>|null, 1: list<int>|null}
     */
    private function resolveUserScope(?User $user): array
    {
        if ($user === null) {
            return [null, null];
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();
        $roleSlug = $activeRole?->slug;

        if ($roleSlug === Role::SUPERUSER_SLUG || $roleSlug === 'administrador') {
            return [null, null];
        }

        if ($roleSlug === 'doctor') {
            $doctor = $user->doctor()->first();
            if ($doctor === null) {
                return [[], []];
            }

            $centerIds = array_values($doctor->healthCenters()
                ->pluck('health_centers.id')
                ->map(static fn ($id): int => (int) $id)
                ->all());
            $branchIds = array_values($doctor->ambulatories()
                ->pluck('ambulatories.id')
                ->map(static fn ($id): int => (int) $id)
                ->all());

            return [$centerIds, $branchIds];
        }

        return [null, null];
    }

    /**
     * @param  array<string, mixed>  $status
     * @param  list<array<string, mixed>>  $branches
     * @return array<string, mixed>
     */
    private function serializeCenter(HealthCenter $center, array $status, array $branches): array
    {
        $totalFloors = 0;
        $totalSpaces = 0;
        $operationalSpaces = 0;
        $blockedSpaces = 0;

        foreach ($branches as $branch) {
            $totalFloors += (int) $branch['floorsCount'];
            $totalSpaces += (int) $branch['spacesCount'];
            $operationalSpaces += (int) $branch['operationalSpacesCount'];
            $blockedSpaces += (int) $branch['blockedSpacesCount'];
        }

        return [
            'id' => $center->id,
            'uuid' => (string) $center->uuid,
            'name' => $center->name,
            'center_type' => $center->center_type,
            'centerTypeLabel' => $center->center_type_label,
            'tax_id' => $center->tax_id,
            'phone' => $center->phone,
            'email' => $center->email,
            'description' => $center->description,
            'google_maps_url' => $center->google_maps_url,
            'image' => $center->image,
            'imageUrl' => $center->image_url,
            'is_active' => $status['is_active'],
            'isEffectivelyActive' => $status['is_effectively_active'],
            'isBlockedByAncestor' => $status['is_blocked_by_ancestor'],
            'effectiveStatus' => $status['effective_status'],
            'blockingAncestor' => $status['blocking_ancestor'],
            'branchesCount' => $center->branches->count(),
            'floorsCount' => $totalFloors,
            'spacesCount' => $totalSpaces,
            'operationalSpacesCount' => $operationalSpaces,
            'blockedSpacesCount' => $blockedSpaces,
            'branchIds' => $center->branches->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
            'branches' => $branches,
            'createdAt' => $center->created_at?->toISOString(),
            'updatedAt' => $center->updated_at?->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $status
     * @param  list<array<string, mixed>>  $floors
     * @return array<string, mixed>
     */
    private function serializeBranch(Ambulatory $branch, HealthCenter $center, array $status, array $floors): array
    {
        $totalSpaces = 0;
        $operationalSpaces = 0;
        $blockedSpaces = 0;

        foreach ($floors as $floor) {
            $totalSpaces += (int) $floor['spacesCount'];
            $operationalSpaces += (int) $floor['operationalSpacesCount'];
            $blockedSpaces += (int) $floor['blockedSpacesCount'];
        }

        return [
            'id' => $branch->id,
            'uuid' => (string) $branch->uuid,
            'health_center_id' => $center->id,
            'healthCenterName' => $center->name,
            'name' => $branch->name,
            'code' => $branch->code,
            'description' => $branch->description,
            'google_maps_url' => $branch->google_maps_url,
            'opening_time' => $branch->opening_time,
            'closing_time' => $branch->closing_time,
            'openingTimeLabel' => $branch->formattedOpeningTime(),
            'closingTimeLabel' => $branch->formattedClosingTime(),
            'operatingHoursLabel' => $branch->operatingHoursLabel(),
            'image' => $branch->image,
            'imageUrl' => $branch->image_url,
            'is_active' => $status['is_active'],
            'isEffectivelyActive' => $status['is_effectively_active'],
            'isBlockedByAncestor' => $status['is_blocked_by_ancestor'],
            'effectiveStatus' => $status['effective_status'],
            'blockingAncestor' => $status['blocking_ancestor'],
            'floorsCount' => $branch->floors->count(),
            'spacesCount' => $totalSpaces,
            'operationalSpacesCount' => $operationalSpaces,
            'blockedSpacesCount' => $blockedSpaces,
            'floors' => $floors,
            'createdAt' => $branch->created_at?->toISOString(),
            'updatedAt' => $branch->updated_at?->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $status
     * @param  list<array<string, mixed>>  $spaces
     * @param  array<string, int>  $countsByType
     * @return array<string, mixed>
     */
    private function serializeFloor(
        BranchFloor $floor,
        Ambulatory $branch,
        array $status,
        array $spaces,
        int $totalSpaces,
        int $operationalSpaces,
        int $blockedSpaces,
        array $countsByType,
    ): array {
        return [
            'id' => $floor->id,
            'uuid' => (string) $floor->uuid,
            'ambulatory_id' => $branch->id,
            'branchName' => $branch->name,
            'code' => $floor->code,
            'name' => $floor->name,
            'floor_order' => (int) $floor->floor_order,
            'is_ground_floor' => (bool) $floor->is_ground_floor,
            'description' => $floor->description,
            'is_active' => $status['is_active'],
            'isEffectivelyActive' => $status['is_effectively_active'],
            'isBlockedByAncestor' => $status['is_blocked_by_ancestor'],
            'effectiveStatus' => $status['effective_status'],
            'blockingAncestor' => $status['blocking_ancestor'],
            'spacesCount' => $totalSpaces,
            'operationalSpacesCount' => $operationalSpaces,
            'blockedSpacesCount' => $blockedSpaces,
            'spacesByType' => $countsByType,
            'spaces' => $spaces,
            'createdAt' => $floor->created_at?->toISOString(),
            'updatedAt' => $floor->updated_at?->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private function serializeSpace(
        FacilitySpace $space,
        BranchFloor $floor,
        Ambulatory $branch,
        HealthCenter $center,
        array $status,
    ): array {
        return [
            'id' => $space->id,
            'uuid' => (string) $space->uuid,
            'branch_floor_id' => $floor->id,
            'floorCode' => $floor->code,
            'floorName' => $floor->name,
            'ambulatory_id' => $branch->id,
            'branchName' => $branch->name,
            'health_center_id' => $center->id,
            'healthCenterName' => $center->name,
            'space_type' => $space->space_type->value,
            'spaceTypeLabel' => $space->space_type->label(),
            'spaceTypeShortLabel' => $space->space_type->shortLabel(),
            'code' => $space->code,
            'name' => $space->name,
            'wing' => $space->wing,
            'operational_status' => $space->operational_status->value,
            'operationalStatusLabel' => $space->operational_status->label(),
            'capacity' => (int) $space->capacity,
            'is_bookable' => (bool) $space->is_bookable,
            'attributes' => is_array($space->attributes) ? $space->attributes : [],
            'notes' => $space->notes,
            'is_active' => $status['is_active'],
            'isEffectivelyActive' => $status['is_effectively_active'],
            'isBlockedByAncestor' => $status['is_blocked_by_ancestor'],
            'effectiveStatus' => $status['effective_status'],
            'blockingAncestor' => $status['blocking_ancestor'],
            'legacyHospitalRoomId' => $space->legacy_hospital_room_id,
            'legacyConsultingRoomId' => $space->legacy_consulting_room_id,
            'createdAt' => $space->created_at?->toISOString(),
            'updatedAt' => $space->updated_at?->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function matchesStatusFilter(array $status, string $filter): bool
    {
        return match ($filter) {
            'active' => (bool) $status['is_effectively_active'],
            'inactive' => ! (bool) $status['is_active'],
            'blocked' => (bool) $status['is_blocked_by_ancestor'],
            'inactive_or_blocked' => ! (bool) $status['is_effectively_active'],
            default => true,
        };
    }

    private function containsText(?string $haystack, string $needle): bool
    {
        if ($haystack === null || $haystack === '') {
            return false;
        }

        return str_contains(mb_strtolower($haystack), $needle);
    }

    /**
     * @return array<string, int>
     */
    private function emptySpaceTypeCounts(): array
    {
        $counts = [];
        foreach (FacilitySpaceType::cases() as $type) {
            $counts[$type->value] = 0;
        }

        return $counts;
    }
}
