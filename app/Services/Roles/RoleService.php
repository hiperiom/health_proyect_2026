<?php

namespace App\Services\Roles;

use App\Contracts\RoleServiceInterface;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Support\SvgSanitizer;
use Illuminate\Support\Facades\DB;

class RoleService implements RoleServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function indexData(array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $perPage = (int) ($filters['per_page'] ?? 10);

        if (! in_array($perPage, [10, 50, 100], true)) {
            $perPage = 10;
        }

        $roles = Role::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (Role $item): array {
                $permissionIds = $this->permissionIdsForRole($item->id);
                $modules = $item->modules()->orderBy('name')->get();

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'slug' => $item->slug,
                    'color_class' => $item->color_class,
                    'text_class' => $item->text_class,
                    'icon_svg' => $item->icon_svg,
                    'permission_ids' => $permissionIds,
                    'module_ids' => $modules->pluck('id')->all(),
                    'modules' => $modules
                        ->map(fn ($m): array => [
                            'id' => $m->id,
                            'name' => $m->name,
                            'display_name' => $m->display_name,
                            'color_class' => $m->color_class,
                            'text_class' => $m->text_class,
                        ])
                        ->values()
                        ->all(),
                    'createdAt' => $item->created_at?->toISOString(),
                    'updatedAt' => $item->updated_at?->toISOString(),
                ];
            });

        return [
            'items' => $roles,
            'allPermissions' => $this->allPermissions(),
            'allModules' => $this->allModulesWithPermissions(),
            'filters' => [
                'search' => $search,
                'per_page' => $perPage,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Role
    {
        if (array_key_exists('icon_svg', $data)) {
            $data['icon_svg'] = SvgSanitizer::sanitize(is_string($data['icon_svg']) ? $data['icon_svg'] : null);
        }

        return Role::create($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function editData(Role $role): array
    {
        return [
            'item' => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'color_class' => $role->color_class,
                'text_class' => $role->text_class,
                'icon_svg' => $role->icon_svg,
                'permission_ids' => $this->permissionIdsForRole($role->id),
                'module_ids' => $role->modules()->pluck('modules.id')->all(),
            ],
            'allPermissions' => $this->allPermissions(),
            'allModules' => $this->allModulesWithPermissions(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data): Role
    {
        if (array_key_exists('icon_svg', $data)) {
            $data['icon_svg'] = SvgSanitizer::sanitize(is_string($data['icon_svg']) ? $data['icon_svg'] : null);
        }

        $role->update($data);

        return $role;
    }

    public function destroy(Role $role): bool
    {
        return (bool) $role->delete();
    }

    /**
     * @param  list<int>  $permissionIds
     */
    public function assignPermissions(Role $role, array $permissionIds): void
    {
        $uniqueIds = array_values(array_unique($permissionIds));

        $userIds = DB::table('users_roles')
            ->where('role_id', $role->id)
            ->pluck('user_id');

        if ($userIds->isEmpty()) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($userIds as $userId) {
            foreach ($uniqueIds as $permissionId) {
                $rows[] = [
                    'user_id' => $userId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('users_permissions')
            ->whereIn('user_id', $userIds)
            ->delete();

        if ($rows !== []) {
            DB::table('users_permissions')->insert($rows);
        }
    }

    /**
     * @param  list<int>  $moduleIds
     */
    public function assignModules(Role $role, array $moduleIds): void
    {
        $uniqueIds = array_values(array_unique($moduleIds));

        DB::transaction(function () use ($role, $uniqueIds): void {
            $role->modules()->sync($uniqueIds);

            DB::table('roles_modules_permissions')
                ->where('role_id', $role->id)
                ->whereNotIn('module_id', $uniqueIds)
                ->delete();
        });
    }

    /**
     * @param  list<int>  $permissionIds
     */
    public function assignModulePermissions(Role $role, int $moduleId, array $permissionIds): void
    {
        $uniqueIds = array_values(array_unique($permissionIds));

        DB::transaction(function () use ($role, $moduleId, $uniqueIds): void {
            $role->modules()->syncWithoutDetaching([$moduleId]);

            DB::table('roles_modules_permissions')
                ->where('role_id', $role->id)
                ->where('module_id', $moduleId)
                ->delete();

            $now = now();
            $rows = [];
            foreach ($uniqueIds as $permissionId) {
                $rows[] = [
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'permission_id' => (int) $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('roles_modules_permissions')->insert($rows);
            }
        });
    }

    /**
     * @return array<int, array{id: int, name: string, slug: string, module: string, description: string|null}>
     */
    private function allPermissions(): array
    {
        return Permission::query()
            ->orderBy('module')
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'module', 'description'])
            ->map(fn (Permission $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'module' => $p->module,
                'description' => $p->description,
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string, display_name: string|null, description: string|null, permissions: list<int>}>
     */
    private function allModulesWithPermissions(): array
    {
        return Module::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Module $module): array => [
                'id' => $module->id,
                'name' => $module->name,
                'display_name' => $module->display_name,
                'description' => $module->description,
                'permissions' => $module->permissions()
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->all(),
            ])
            ->all();
    }

    /**
     * @return list<int>
     */
    private function permissionIdsForRole(int $roleId): array
    {
        $userIds = DB::table('users_roles')
            ->where('role_id', $roleId)
            ->pluck('user_id');

        if ($userIds->isEmpty()) {
            return [];
        }

        return DB::table('users_permissions')
            ->whereIn('user_id', $userIds)
            ->pluck('permission_id')
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
