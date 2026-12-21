<?php

namespace App\Contracts;

use App\Models\HealthCenter;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;

interface HealthCenterServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, HealthCenter>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * Retrieve the full consolidated hierarchy workspace (centers -> branches -> floors -> spaces),
     * KPI summary counters, and multi-site scoping for the acting user.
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
    public function getHierarchyWorkspace(array $filters, ?User $user = null): array;

    /**
     * Retrieve all branches (Sucursales) available to optionally link to a Health Center.
     *
     * @return list<array{id: int, name: string, health_center_id: int|null, health_center_name: string|null, is_active: bool}>
     */
    public function getBranchOptions(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?UploadedFile $image = null): HealthCenter;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        HealthCenter $item,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): HealthCenter;

    public function toggleActive(HealthCenter $item): HealthCenter;

    public function destroy(HealthCenter $item): bool;
}
