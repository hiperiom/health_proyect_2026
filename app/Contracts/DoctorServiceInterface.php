<?php

namespace App\Contracts;

use App\Models\Doctor;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;

interface DoctorServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getSpecialtyOptions(): array;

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
     * Look up an existing user by exact email so they can be linked as a doctor.
     *
     * @return array{
     *     status: 'available'|'already_doctor'|'not_found',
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
     * @param  array<string, mixed>  $data
     * @return array{doctor: Doctor, temporaryPassword: string|null}
     */
    public function store(
        array $data,
        ?UploadedFile $photo = null,
        ?UploadedFile $signature = null,
        ?UploadedFile $stamp = null,
    ): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Doctor $doctor,
        array $data,
        ?UploadedFile $photo = null,
        bool $removePhoto = false,
        ?UploadedFile $signature = null,
        bool $removeSignature = false,
        ?UploadedFile $stamp = null,
        bool $removeStamp = false,
    ): Doctor;

    public function toggleActive(Doctor $doctor): Doctor;

    public function destroy(Doctor $doctor): bool;
}
