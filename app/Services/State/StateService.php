<?php

namespace App\Services\State;

use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\StateServiceInterface;
use App\Http\Resources\State\StateResource;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\State;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class StateService implements StateServiceInterface
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    public function getList(array $filters): LengthAwarePaginator
    {
        $query = State::query();

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('value', 'like', "%{$search}%");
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
            'states',
            $filters,
            function () use ($filters): array {
                $paginator = $this->getList($filters)
                    ->through(fn (State $state): array => (new StateResource($state))->resolve());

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

    public function store(array $data): State
    {
        return State::create($data);
    }

    public function update(State $item, array $data): State
    {
        return DB::transaction(function () use ($item, $data): State {
            $wasActive = (bool) $item->is_active;
            $item->update($data);

            if ($wasActive && ! $item->is_active) {
                $this->deactivateChildren($item);
            }

            return $item->refresh();
        });
    }

    public function destroy(State $item): bool
    {
        return $item->delete();
    }

    public function toggleActive(State $item): State
    {
        return DB::transaction(function () use ($item): State {
            $nextActive = ! $item->is_active;
            $item->update(['is_active' => $nextActive]);

            if (! $nextActive) {
                $this->deactivateChildren($item);
            }

            return $item->refresh();
        });
    }

    protected function deactivateChildren(State $state): void
    {
        $municipalityIds = Municipality::query()
            ->where('state_id', $state->id)
            ->pluck('id')
            ->all();

        if ($municipalityIds !== []) {
            Municipality::query()
                ->whereIn('id', $municipalityIds)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            Parish::query()
                ->whereIn('municipality_id', $municipalityIds)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        }

        $this->geoCache->forgetStates();
        $this->geoCache->forgetMunicipalities($state->id);

        foreach ($municipalityIds as $municipalityId) {
            $this->geoCache->forgetParishes((int) $municipalityId);
        }
    }
}
