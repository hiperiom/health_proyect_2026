<?php

namespace App\Services\Permissions;

use App\Contracts\PermissionServiceInterface;
use App\Models\Module;
use App\Models\Permission;

class PermissionService implements PermissionServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function indexData(array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $module = trim((string) ($filters['module'] ?? ''));
        $perPage = (int) ($filters['per_page'] ?? 10);

        if (! in_array($perPage, [10, 50, 100], true)) {
            $perPage = 10;
        }

        $permissions = Permission::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->when($module !== '', fn ($query) => $query->where('module', $module))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Permission $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'slug' => $item->slug,
                'module' => $item->module,
                'description' => $item->description,
                'createdAt' => $item->created_at?->toISOString(),
                'updatedAt' => $item->updated_at?->toISOString(),
            ]);

        return [
            'items' => $permissions,
            'availableModules' => Module::query()->orderBy('name')->pluck('name')->all(),
            'filters' => [
                'search' => $search,
                'module' => $module,
                'per_page' => $perPage,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Permission
    {
        return Permission::create($data);
    }

    /**
     * @return array{id: int, name: string, slug: string, module: string, description: string|null}
     */
    public function editData(Permission $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'slug' => $item->slug,
            'module' => $item->module,
            'description' => $item->description,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Permission $item, array $data): Permission
    {
        $item->update($data);

        return $item;
    }

    public function destroy(Permission $item): bool
    {
        return (bool) $item->delete();
    }
}
