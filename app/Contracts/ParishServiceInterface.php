<?php

namespace App\Contracts;

use App\Models\Parish;
use Illuminate\Pagination\LengthAwarePaginator;

interface ParishServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Parish>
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
     * @return list<array{id: int, name: string}>
     */
    public function getStateOptions(): array;

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function getMunicipalityOptions(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Parish;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Parish $item, array $data): Parish;

    public function toggleActive(Parish $item): Parish;

    public function destroy(Parish $item): bool;
}
