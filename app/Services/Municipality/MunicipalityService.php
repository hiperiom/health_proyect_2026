<?php

namespace App\Services\Municipality;

use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\MunicipalityServiceInterface;
use App\Http\Resources\Municipality\MunicipalityResource;
use App\Models\Municipality;
use App\Models\Parish;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class MunicipalityService implements MunicipalityServiceInterface
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    public function getList(array $filters): LengthAwarePaginator
    {
        $query = Municipality::query()->with('state');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('value', 'like', "%{$search}%")
                    ->orWhereHas('state', function ($stateQuery) use ($search): void {
                        $stateQuery->where('name', 'like', "%{$search}%");
                    });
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
            'municipalities',
            $filters,
            function () use ($filters): array {
                $paginator = $this->getList($filters)
                    ->through(fn (Municipality $municipality): array => (new MunicipalityResource($municipality))->resolve());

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

    public function store(array $data): Municipality
    {
        return Municipality::create($data);
    }

    public function update(Municipality $item, array $data): Municipality
    {
        return DB::transaction(function () use ($item, $data): Municipality {
            $wasActive = (bool) $item->is_active;
            $item->update($data);

            if ($wasActive && ! $item->is_active) {
                $this->deactivateParishes($item);
            }

            return $item->refresh();
        });
    }

    public function destroy(Municipality $item): bool
    {
        return $item->delete();
    }

    public function toggleActive(Municipality $item): Municipality
    {
        return DB::transaction(function () use ($item): Municipality {
            $nextActive = ! $item->is_active;
            $item->update(['is_active' => $nextActive]);

            if (! $nextActive) {
                $this->deactivateParishes($item);
            }

            return $item->refresh();
        });
    }

    protected function deactivateParishes(Municipality $municipality): void
    {
        Parish::query()
            ->where('municipality_id', $municipality->id)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $this->geoCache->forgetMunicipalities($municipality->state_id);
        $this->geoCache->forgetParishes($municipality->id);
    }
}
