<?php

namespace App\Contracts;

use App\Models\Doctor;
use Illuminate\Pagination\LengthAwarePaginator;

interface DoctorDirectoryServiceInterface
{
    /**
     * Retrieve active doctors assigned to the selected health center, branch, and specialty.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     center_type: string,
     *     center_type_label: string,
     *     phone: string|null,
     *     description: string|null,
     *     google_maps_url: string|null,
     *     image: string|null,
     *     branches_count: int,
     *     specialties_count: int,
     *     has_available_agenda: bool,
     * }>
     */
    public function getHealthCenterOptions(?string $search = null): array;

    /**
     * @return list<array{
     *     id: int,
     *     health_center_id: int,
     *     health_center_name: string,
     *     name: string,
     *     code: string|null,
     *     description: string|null,
     *     google_maps_url: string|null,
     *     image: string|null,
     *     specialties_count: int,
     *     doctors_count: int,
     *     has_available_agenda: bool,
     * }>
     */
    public function getBranchOptions(int $healthCenterId, ?string $search = null): array;

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     description: string|null,
     *     image: string|null,
     *     parent_id: int|null,
     *     parent_name: string|null,
     *     doctors_count: int,
     *     has_available_agenda: bool,
     *     modalities: list<string>,
     * }>
     */
    public function getSpecialtyOptions(int $healthCenterId, int $ambulatoryId, ?string $search = null): array;
}
