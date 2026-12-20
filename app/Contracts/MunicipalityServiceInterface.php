<?php

namespace App\Contracts;

use App\Models\Municipality;
use Illuminate\Pagination\LengthAwarePaginator;

interface MunicipalityServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     items: array<string, mixed>,
     *     cacheStatus: 'HIT'|'MISS',
     *     cacheKey: string,
     * }
     */
    public function getCachedList(array $filters): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Municipality;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Municipality $item, array $data): Municipality;

    public function destroy(Municipality $item): bool;

    public function toggleActive(Municipality $item): Municipality;
}
