<?php

namespace App\Contracts;

use App\Models\State;
use Illuminate\Pagination\LengthAwarePaginator;

interface StateServiceInterface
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
    public function store(array $data): State;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(State $item, array $data): State;

    public function destroy(State $item): bool;

    public function toggleActive(State $item): State;
}
