<?php

namespace App\Services\Parish;

use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\ParishServiceInterface;
use App\Http\Resources\Parish\ParishResource;
use App\Models\Parish;
use App\Support\RichTextSanitizer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ParishService implements ParishServiceInterface
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Parish>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = Parish::query()
            ->with(['municipality:id,name,state_id', 'municipality.state:id,name']);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('value', 'like', "%{$search}%")
                    ->orWhereHas('municipality', function ($municipalityQuery) use ($search): void {
                        $municipalityQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhereHas('state', function ($stateQuery) use ($search): void {
                                $stateQuery->where('name', 'like', "%{$search}%");
                            });
                    });
            });
        }

        if (! empty($filters['municipality_id']) && ctype_digit((string) $filters['municipality_id'])) {
            $query->where('municipality_id', (int) $filters['municipality_id']);
        } elseif (! empty($filters['state_id']) && ctype_digit((string) $filters['state_id'])) {
            $stateId = (int) $filters['state_id'];
            $query->whereHas('municipality', function ($municipalityQuery) use ($stateId): void {
                $municipalityQuery->where('state_id', $stateId);
            });
        }

        if (($filters['status'] ?? null) === 'active') {
            $query->where('is_active', true);
        } elseif (($filters['status'] ?? null) === 'inactive') {
            $query->where('is_active', false);
        }

        $perPage = (int) ($filters['per_page'] ?? 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        return $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     items: array<string, mixed>,
     *     cacheStatus: 'HIT'|'MISS',
     *     cacheKey: string,
     * }
     */
    public function getCachedList(array $filters): array
    {
        return $this->geoCache->rememberTablePage(
            'parishes',
            $filters,
            function () use ($filters): array {
                $paginator = $this->getList($filters)
                    ->through(fn (Parish $parish): array => (new ParishResource($parish))->resolve());

                return [
                    'data' => $paginator->items(),
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ];
            },
        );
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function getStateOptions(): array
    {
        return $this->geoCache->allStates();
    }

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function getMunicipalityOptions(): array
    {
        return $this->geoCache->allMunicipalities();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Parish
    {
        return DB::transaction(fn (): Parish => Parish::query()->create([
            'name' => $data['name'],
            'description' => RichTextSanitizer::sanitize(is_string($data['description'] ?? null) ? $data['description'] : null),
            'value' => $data['value'] ?? null,
            'municipality_id' => (int) $data['municipality_id'],
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Parish $item, array $data): Parish
    {
        return DB::transaction(function () use ($item, $data): Parish {
            $payload = [
                'name' => $data['name'],
                'description' => RichTextSanitizer::sanitize(is_string($data['description'] ?? null) ? $data['description'] : null),
                'value' => $data['value'] ?? null,
                'municipality_id' => (int) $data['municipality_id'],
            ];

            if (array_key_exists('is_active', $data)) {
                $payload['is_active'] = (bool) $data['is_active'];
            }

            $item->update($payload);

            return $item->refresh();
        });
    }

    public function toggleActive(Parish $item): Parish
    {
        $item->update(['is_active' => ! $item->is_active]);

        return $item->refresh();
    }

    public function destroy(Parish $item): bool
    {
        return (bool) $item->delete();
    }
}
