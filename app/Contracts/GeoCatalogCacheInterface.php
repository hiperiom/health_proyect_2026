<?php

namespace App\Contracts;

use Closure;

interface GeoCatalogCacheInterface
{
    /**
     * @return list<array{id: int, name: string}>
     */
    public function allStates(): array;

    /**
     * @return list<array{id: int, name: string}>
     */
    public function activeStates(): array;

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function allMunicipalities(): array;

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function activeMunicipalities(): array;

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function municipalitiesByState(int $stateId, bool $onlyActive = false): array;

    /**
     * @return list<array{id: int, name: string, municipality_id: int, value: string|null}>
     */
    public function parishesByMunicipality(int $municipalityId, bool $onlyActive = false): array;

    /**
     * @return list<array{id: int, name: string, municipality_id: int}>
     */
    public function allParishes(): array;

    /**
     * @return list<array{id: int, name: string, municipality_id: int}>
     */
    public function activeParishes(): array;

    /**
     * @param  array<string, mixed>  $filters
     * @param  Closure(): array<string, mixed>  $resolver
     * @return array{
     *     items: array<string, mixed>,
     *     cacheStatus: 'HIT'|'MISS',
     *     cacheKey: string,
     * }
     */
    public function rememberTablePage(string $resource, array $filters, Closure $resolver): array;

    /**
     * @return array{
     *     totalStates: int,
     *     activeStates: int,
     *     totalMunicipalities: int,
     *     activeMunicipalities: int,
     *     totalParishes: int,
     *     activeParishes: int,
     * }
     */
    public function geoCounts(): array;

    public function forgetStates(): void;

    public function forgetMunicipalities(?int $stateId = null): void;

    public function forgetParishes(?int $municipalityId = null): void;
}
