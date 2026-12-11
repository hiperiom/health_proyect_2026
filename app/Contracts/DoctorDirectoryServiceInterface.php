<?php

namespace App\Contracts;

use App\Models\Doctor;
use Illuminate\Pagination\LengthAwarePaginator;

interface DoctorDirectoryServiceInterface
{
    /**
     * Retrieve active doctors assigned to the selected health center and branch.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @return list<array{id: int, name: string, description: string|null, image: string|null, branches_count: int}>
     */
    public function getHealthCenterOptions(): array;

    /**
     * @return list<array{id: int, health_center_id: int, health_center_name: string, name: string, description: string|null, image: string|null, doctors_count: int}>
     */
    public function getBranchOptions(int $healthCenterId): array;
}
