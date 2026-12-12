<?php

namespace App\Contracts;

use App\Models\MedicalSpecialty;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;

interface MedicalSpecialtyServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, MedicalSpecialty>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getParentOptions(): array;

    /**
     * Return all descendant IDs of the given specialty to guard against cycles.
     *
     * @return list<int>
     */
    public function getDescendantIds(int $specialtyId): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?UploadedFile $image = null): MedicalSpecialty;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        MedicalSpecialty $item,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): MedicalSpecialty;

    public function toggleActive(MedicalSpecialty $item): MedicalSpecialty;

    public function destroy(MedicalSpecialty $item): bool;
}
