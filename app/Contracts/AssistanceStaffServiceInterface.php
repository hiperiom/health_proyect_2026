<?php

namespace App\Contracts;

use App\Models\AssistanceStaff;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;

interface AssistanceStaffServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, AssistanceStaff>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * Look up an existing user by exact email so they can be linked as assistance staff.
     *
     * @return array{
     *     status: 'available'|'already_staff'|'not_found',
     *     user: array<string, mixed>|null,
     * }
     */
    public function findLinkableUserByEmail(string $email): array;

    /**
     * @return list<array{id: int, name: string}>
     */
    public function getStateOptions(): array;

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function getMunicipalityOptions(): array;

    /**
     * @return list<array{id: int, name: string, municipality_id: int}>
     */
    public function getParishOptions(): array;

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     centerTypeLabel: string,
     *     branches: list<array{id: int, name: string, health_center_id: int}>
     * }>
     */
    public function getHealthCenterOptions(): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array{staff: AssistanceStaff, passwordSetupSent: bool}
     */
    public function store(array $data, ?UploadedFile $photo = null): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        AssistanceStaff $staff,
        array $data,
        ?UploadedFile $photo = null,
        bool $removePhoto = false,
    ): AssistanceStaff;

    public function toggleActive(AssistanceStaff $staff): AssistanceStaff;

    public function destroy(AssistanceStaff $staff): bool;
}
