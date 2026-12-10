<?php

namespace App\Contracts;

use App\Models\HealthCenter;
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
