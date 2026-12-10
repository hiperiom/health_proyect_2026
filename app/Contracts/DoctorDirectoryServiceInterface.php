<?php

namespace App\Contracts;

use App\Models\Doctor;
use Illuminate\Pagination\LengthAwarePaginator;

interface DoctorDirectoryServiceInterface
{
    /**
     * Retrieve a paginated directory list of doctors matching the given filters.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getSpecialtyOptions(): array;

    /**
     * @return list<array{id: int, name: string}>
     */
    public function getStateOptions(): array;
}
