<?php

namespace App\Services\HealthCenter;

use App\Actions\Infrastructure\ToggleInfrastructureActiveAction;
use App\Contracts\HealthCenterServiceInterface;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use App\Models\User;
use App\Queries\Infrastructure\InfrastructureHierarchyQuery;
use App\Services\Doctor\FacilitySpecialtySyncService;
use App\Support\RichTextSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class HealthCenterService implements HealthCenterServiceInterface
{
    private const IMAGE_DIRECTORY = 'health-centers';

    public function __construct(
        protected FacilitySpecialtySyncService $facilitySpecialtySync,
        protected InfrastructureHierarchyQuery $hierarchyQuery,
        protected ToggleInfrastructureActiveAction $toggleActiveAction,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, HealthCenter>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = HealthCenter::query()
            ->with(['branches:id,uuid,health_center_id,name,is_active,google_maps_url'])
            ->withCount('branches');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('tax_id', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $centerType = (string) ($filters['center_type'] ?? 'all');
        if ($centerType !== '' && $centerType !== 'all' && array_key_exists($centerType, HealthCenter::CENTER_TYPES)) {
            $query->where('center_type', $centerType);
        }

        $branchesFilter = (string) ($filters['branches_filter'] ?? 'all');
        if ($branchesFilter === 'with_branches') {
            $query->has('branches');
        } elseif ($branchesFilter === 'without_branches') {
            $query->doesntHave('branches');
        }

        $perPage = (int) ($filters['per_page'] ?? 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        return $query
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     centers: list<array<string, mixed>>,
     *     stats: array{
     *         totalCenters: int,
     *         activeCenters: int,
     *         totalBranches: int,
     *         activeBranches: int,
     *         totalFloors: int,
     *         totalSpaces: int,
     *         operationalSpaces: int,
     *         blockedSpaces: int,
     *         spacesByType: array<string, int>
     *     }
     * }
     */
    public function getHierarchyWorkspace(array $filters, ?User $user = null): array
    {
        return $this->hierarchyQuery->getWorkspace($filters, $user);
    }

    /**
     * @return list<array{id: int, name: string, health_center_id: int|null, health_center_name: string|null, is_active: bool}>
     */
    public function getBranchOptions(): array
    {
        return Ambulatory::query()
            ->with('healthCenter:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'health_center_id', 'is_active'])
            ->map(static fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'health_center_id' => $branch->health_center_id,
                'health_center_name' => $branch->healthCenter?->name,
                'is_active' => (bool) $branch->is_active,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?UploadedFile $image = null): HealthCenter
    {
        return DB::transaction(function () use ($data, $image): HealthCenter {
            $center = HealthCenter::query()->create([
                'name' => $data['name'],
                'center_type' => $data['center_type'] ?? 'clinica',
                'tax_id' => $data['tax_id'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'description' => RichTextSanitizer::sanitize(is_string($data['description'] ?? null) ? $data['description'] : null),
                'google_maps_url' => $data['google_maps_url'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'image' => $image !== null
                    ? $image->store(self::IMAGE_DIRECTORY, 'public')
                    : null,
            ]);

            if (array_key_exists('branch_ids', $data) && is_array($data['branch_ids'])) {
                $this->syncBranches($center, $data['branch_ids']);
            }

            return $center->load('branches')->loadCount('branches');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        HealthCenter $item,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): HealthCenter {
        return DB::transaction(function () use ($item, $data, $image, $removeImage): HealthCenter {
            $previousImage = $item->image;
            $nextImage = $previousImage;

            if ($image !== null) {
                $nextImage = $image->store(self::IMAGE_DIRECTORY, 'public');
            } elseif ($removeImage) {
                $nextImage = null;
            }

            $item->update([
                'name' => $data['name'],
                'center_type' => $data['center_type'] ?? $item->center_type,
                'tax_id' => $data['tax_id'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'description' => RichTextSanitizer::sanitize(is_string($data['description'] ?? null) ? $data['description'] : null),
                'google_maps_url' => $data['google_maps_url'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? $item->is_active),
                'image' => $nextImage,
            ]);

            $previousBranchIds = $item->branches()->pluck('id')->all();

            if (array_key_exists('branch_ids', $data) && is_array($data['branch_ids'])) {
                $this->syncBranches($item, $data['branch_ids']);
            }

            $currentBranchIds = $item->branches()->pluck('id')->all();

            $this->facilitySpecialtySync->syncForFacilities(
                array_values(array_unique(array_merge($previousBranchIds, $currentBranchIds))),
                [$item->id],
            );

            if ($previousImage !== null && $previousImage !== $nextImage && ! str_starts_with($previousImage, 'http')) {
                Storage::disk('public')->delete($previousImage);
            }

            return $item->refresh()->load('branches')->loadCount('branches');
        });
    }

    public function toggleActive(HealthCenter $item): HealthCenter
    {
        /** @var HealthCenter */
        return $this->toggleActiveAction->execute($item);
    }

    public function destroy(HealthCenter $item): bool
    {
        return DB::transaction(function () use ($item): bool {
            $branchIds = $item->branches()->pluck('id')->all();

            // Detach any child branches cleanly so they become standalone branches
            Ambulatory::query()
                ->where('health_center_id', $item->id)
                ->update(['health_center_id' => null]);

            $deleted = (bool) $item->delete();

            $this->facilitySpecialtySync->syncForFacilities($branchIds, [$item->id]);

            return $deleted;
        });
    }

    /**
     * @param  array<int, mixed>  $branchIds
     */
    protected function syncBranches(HealthCenter $center, array $branchIds): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $branchIds),
            static fn (int $id): bool => $id > 0
        )));

        // Unassign branches that were previously linked to this center but are no longer selected
        Ambulatory::query()
            ->where('health_center_id', $center->id)
            ->when($ids !== [], fn ($q) => $q->whereNotIn('id', $ids))
            ->update(['health_center_id' => null]);

        if ($ids !== []) {
            Ambulatory::query()
                ->whereIn('id', $ids)
                ->update(['health_center_id' => $center->id]);
        }
    }
}
