<?php

namespace App\Services\Geo;

use App\Contracts\GeoCatalogCacheInterface;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\State;
use Closure;
use Illuminate\Support\Facades\Cache;

class GeoCatalogCache implements GeoCatalogCacheInterface
{
    public const KEY_STATES_ALL = 'geo:states:all';

    public const KEY_STATES_ACTIVE = 'geo:states:active';

    public const KEY_MUNICIPALITIES_ALL = 'geo:municipalities:all';

    public const KEY_MUNICIPALITIES_ACTIVE = 'geo:municipalities:active';

    public const KEY_PARISHES_ALL = 'geo:parishes:all';

    public const KEY_PARISHES_ACTIVE = 'geo:parishes:active';

    public const KEY_GEO_COUNTS = 'geo:counts';

    private const TTL_HOURS = 24;

    /**
     * @return list<array{id: int, name: string}>
     */
    public function allStates(): array
    {
        return Cache::remember(
            self::KEY_STATES_ALL,
            now()->addHours(self::TTL_HOURS),
            fn (): array => State::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (State $state): array => [
                    'id' => $state->id,
                    'name' => $state->name,
                ])
                ->values()
                ->all(),
        );
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function activeStates(): array
    {
        return Cache::remember(
            self::KEY_STATES_ACTIVE,
            now()->addHours(self::TTL_HOURS),
            fn (): array => State::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (State $state): array => [
                    'id' => $state->id,
                    'name' => $state->name,
                ])
                ->values()
                ->all(),
        );
    }

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function allMunicipalities(): array
    {
        return Cache::remember(
            self::KEY_MUNICIPALITIES_ALL,
            now()->addHours(self::TTL_HOURS),
            fn (): array => Municipality::query()
                ->orderBy('name')
                ->get(['id', 'name', 'state_id'])
                ->map(fn (Municipality $municipality): array => [
                    'id' => $municipality->id,
                    'name' => $municipality->name,
                    'state_id' => $municipality->state_id,
                ])
                ->values()
                ->all(),
        );
    }

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function activeMunicipalities(): array
    {
        return Cache::remember(
            self::KEY_MUNICIPALITIES_ACTIVE,
            now()->addHours(self::TTL_HOURS),
            fn (): array => Municipality::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'state_id'])
                ->map(fn (Municipality $municipality): array => [
                    'id' => $municipality->id,
                    'name' => $municipality->name,
                    'state_id' => $municipality->state_id,
                ])
                ->values()
                ->all(),
        );
    }

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function municipalitiesByState(int $stateId, bool $onlyActive = false): array
    {
        $key = self::municipalitiesByStateKey($stateId, $onlyActive);

        return Cache::remember(
            $key,
            now()->addHours(self::TTL_HOURS),
            function () use ($stateId, $onlyActive): array {
                $query = Municipality::query()
                    ->where('state_id', $stateId)
                    ->orderBy('name');

                if ($onlyActive) {
                    $query->where('is_active', true);
                }

                return $query
                    ->get(['id', 'name', 'state_id'])
                    ->map(fn (Municipality $municipality): array => [
                        'id' => $municipality->id,
                        'name' => $municipality->name,
                        'state_id' => $municipality->state_id,
                    ])
                    ->values()
                    ->all();
            },
        );
    }

    /**
     * @return list<array{id: int, name: string, municipality_id: int, value: string|null}>
     */
    public function parishesByMunicipality(int $municipalityId, bool $onlyActive = false): array
    {
        $key = self::parishesByMunicipalityKey($municipalityId, $onlyActive);

        return Cache::remember(
            $key,
            now()->addHours(self::TTL_HOURS),
            function () use ($municipalityId, $onlyActive): array {
                $query = Parish::query()
                    ->where('municipality_id', $municipalityId)
                    ->orderBy('name');

                if ($onlyActive) {
                    $query->where('is_active', true);
                }

                return $query
                    ->get(['id', 'name', 'municipality_id', 'value'])
                    ->map(fn (Parish $parish): array => [
                        'id' => $parish->id,
                        'name' => $parish->name,
                        'municipality_id' => $parish->municipality_id,
                        'value' => $parish->value,
                    ])
                    ->values()
                    ->all();
            },
        );
    }

    /**
     * @return list<array{id: int, name: string, municipality_id: int}>
     */
    public function allParishes(): array
    {
        return Cache::remember(
            self::KEY_PARISHES_ALL,
            now()->addHours(self::TTL_HOURS),
            fn (): array => Parish::query()
                ->orderBy('name')
                ->get(['id', 'name', 'municipality_id'])
                ->map(fn (Parish $parish): array => [
                    'id' => $parish->id,
                    'name' => $parish->name,
                    'municipality_id' => $parish->municipality_id,
                ])
                ->values()
                ->all(),
        );
    }

    /**
     * @return list<array{id: int, name: string, municipality_id: int}>
     */
    public function activeParishes(): array
    {
        return Cache::remember(
            self::KEY_PARISHES_ACTIVE,
            now()->addHours(self::TTL_HOURS),
            fn (): array => Parish::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'municipality_id'])
                ->map(fn (Parish $parish): array => [
                    'id' => $parish->id,
                    'name' => $parish->name,
                    'municipality_id' => $parish->municipality_id,
                ])
                ->values()
                ->all(),
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Closure(): array<string, mixed>  $resolver
     * @return array{
     *     items: array<string, mixed>,
     *     cacheStatus: 'HIT'|'MISS',
     *     cacheKey: string,
     * }
     */
    public function rememberTablePage(string $resource, array $filters, Closure $resolver): array
    {
        $version = (int) Cache::get(self::listVersionKey($resource), 1);
        $normalized = $this->normalizeFilters($filters);
        $hash = sha1((string) json_encode($normalized));
        $cacheKey = sprintf('geo:list:%s:v%d:%s', $resource, $version, $hash);

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return [
                'items' => $cached,
                'cacheStatus' => 'HIT',
                'cacheKey' => $cacheKey,
            ];
        }

        $resolved = $resolver();
        Cache::put($cacheKey, $resolved, now()->addHours(self::TTL_HOURS));

        return [
            'items' => $resolved,
            'cacheStatus' => 'MISS',
            'cacheKey' => $cacheKey,
        ];
    }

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
    public function geoCounts(): array
    {
        return Cache::remember(
            self::KEY_GEO_COUNTS,
            now()->addHours(self::TTL_HOURS),
            fn (): array => [
                'totalStates' => State::query()->count(),
                'activeStates' => State::query()->where('is_active', true)->count(),
                'totalMunicipalities' => Municipality::query()->count(),
                'activeMunicipalities' => Municipality::query()->where('is_active', true)->count(),
                'totalParishes' => Parish::query()->count(),
                'activeParishes' => Parish::query()->where('is_active', true)->count(),
            ],
        );
    }

    public function forgetStates(): void
    {
        Cache::forget(self::KEY_STATES_ALL);
        Cache::forget(self::KEY_STATES_ACTIVE);
        Cache::forget(self::KEY_GEO_COUNTS);
        $this->bumpListVersion('states');
        $this->bumpListVersion('municipalities');
        $this->bumpListVersion('parishes');
    }

    public function forgetMunicipalities(?int $stateId = null): void
    {
        Cache::forget(self::KEY_MUNICIPALITIES_ALL);
        Cache::forget(self::KEY_MUNICIPALITIES_ACTIVE);
        Cache::forget(self::KEY_GEO_COUNTS);
        $this->bumpListVersion('municipalities');
        $this->bumpListVersion('parishes');

        if ($stateId !== null) {
            Cache::forget(self::municipalitiesByStateKey($stateId, false));
            Cache::forget(self::municipalitiesByStateKey($stateId, true));
        }
    }

    public function forgetParishes(?int $municipalityId = null): void
    {
        Cache::forget(self::KEY_PARISHES_ALL);
        Cache::forget(self::KEY_PARISHES_ACTIVE);
        Cache::forget(self::KEY_GEO_COUNTS);
        $this->bumpListVersion('parishes');

        if ($municipalityId !== null) {
            Cache::forget(self::parishesByMunicipalityKey($municipalityId, false));
            Cache::forget(self::parishesByMunicipalityKey($municipalityId, true));
        }
    }

    public static function listVersionKey(string $resource): string
    {
        return sprintf('geo:list:version:%s', $resource);
    }

    protected function bumpListVersion(string $resource): void
    {
        $versionKey = self::listVersionKey($resource);
        $current = (int) Cache::get($versionKey, 1);
        Cache::forever($versionKey, $current + 1);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function normalizeFilters(array $filters): array
    {
        $normalized = [];

        foreach ($filters as $key => $value) {
            if ($value === null || $value === '' || $value === 'all') {
                continue;
            }

            $normalized[(string) $key] = is_string($value) ? trim($value) : $value;
        }

        $page = isset($normalized['page']) && ctype_digit((string) $normalized['page'])
            ? max(1, (int) $normalized['page'])
            : 1;
        $perPage = isset($normalized['per_page']) && in_array((int) $normalized['per_page'], [10, 25, 50, 100], true)
            ? (int) $normalized['per_page']
            : 10;

        $normalized['page'] = $page;
        $normalized['per_page'] = $perPage;
        ksort($normalized);

        return $normalized;
    }

    public static function municipalitiesByStateKey(int $stateId, bool $onlyActive): string
    {
        return sprintf('geo:municipalities:state:%d:%s', $stateId, $onlyActive ? 'active' : 'all');
    }

    public static function parishesByMunicipalityKey(int $municipalityId, bool $onlyActive): string
    {
        return sprintf('geo:parishes:municipality:%d:%s', $municipalityId, $onlyActive ? 'active' : 'all');
    }
}
