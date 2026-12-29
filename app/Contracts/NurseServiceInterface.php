<?php

namespace App\Contracts;

use App\Models\Nurse;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;

interface NurseServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Nurse>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * Look up an existing user by exact email so they can be linked as a nurse.
     *
     * @return array{
     *     status: 'available'|'already_nurse'|'not_found',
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
     * @return array{nurse: Nurse, passwordSetupSent: bool}
     */
    public function store(array $data, ?UploadedFile $photo = null): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Nurse $nurse,
        array $data,
        ?UploadedFile $photo = null,
        bool $removePhoto = false,
    ): Nurse;

    public function toggleActive(Nurse $nurse): Nurse;

    public function destroy(Nurse $nurse): bool;
}
