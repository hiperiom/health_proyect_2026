<?php

namespace App\Services\Modules;

use App\Contracts\ModuleServiceInterface;
use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ModuleService implements ModuleServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function indexData(array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $type = trim((string) ($filters['type'] ?? ''));
        $perPage = (int) ($filters['per_page'] ?? 10);

        if (! in_array($perPage, [10, 50, 100], true)) {
            $perPage = 10;
        }

        $validType = ModuleType::tryFrom($type);

        $modules = Module::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhere('display_name', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->when($validType !== null, fn ($query) => $query->where('type', $validType->value))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Module $item): array => $this->serializeModule($item));

        return [
            'items' => $modules,
            'availableTypes' => ModuleType::options(),
            'filters' => [
                'search' => $search,
                'type' => $validType?->value ?? '',
                'per_page' => $perPage,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{module: Module, generated: array{success: bool, error: string|null}}
     */
    public function storeAndScaffold(array $data): array
    {
        $data['type'] ??= ModuleType::Crud->value;
        $moduleName = (string) $data['name'];
        $tableName = Str::of($moduleName)->plural()->lower()->toString();

        if (empty($data['display_name'] ?? null)) {
            $data['display_name'] = Str::headline($moduleName);
        }

        if (empty($data['description'] ?? null)) {
            $data['description'] = $data['display_name'];
        }

        $module = Module::create($data);
        $generated = $this->runMakeCrud($moduleName);

        if ($generated['success']) {
            $this->grantSuperuserPermissionsFor($tableName);
        }

        return [
            'module' => $module,
            'generated' => $generated,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function editData(Module $item): array
    {
        return [
            'item' => $this->serializeModule($item),
            'availableTypes' => ModuleType::options(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Module $item, array $data): Module
    {
        $item->update($data);

        return $item;
    }

    public function destroy(Module $item): bool
    {
        return (bool) $item->delete();
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     display_name: string|null,
     *     type: string,
     *     typeLabel: string,
     *     typeBadgeClass: string,
     *     description: string|null,
     *     createdAt: string|null,
     *     updatedAt: string|null,
     * }
     */
    private function serializeModule(Module $item): array
    {
        $type = $item->type ?? ModuleType::Crud;

        return [
            'id' => $item->id,
            'name' => $item->name,
            'display_name' => $item->display_name,
            'type' => $type->value,
            'typeLabel' => $type->label(),
            'typeBadgeClass' => $type->badgeClass(),
            'description' => $item->description,
            'createdAt' => $item->created_at?->toISOString(),
            'updatedAt' => $item->updated_at?->toISOString(),
        ];
    }

    /**
     * @return array{success: bool, error: string|null}
     */
    private function runMakeCrud(string $name): array
    {
        try {
            $exit = Artisan::call('make:crud', ['name' => $name]);
            if ($exit !== 0) {
                $output = Artisan::output();

                return [
                    'success' => false,
                    'error' => trim($output) !== '' ? $output : "make:crud exited with code {$exit}",
                ];
            }

            try {
                Artisan::call('wayfinder:generate', ['--with-form' => true]);
            } catch (\Throwable) {
                // Wayfinder regeneration is optional after CRUD scaffolding.
            }

            return ['success' => true, 'error' => null];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    private function grantSuperuserPermissionsFor(string $module): void
    {
        $permissionIds = Permission::query()
            ->where('module', $module)
            ->pluck('id')
            ->all();

        if ($permissionIds === []) {
            return;
        }

        $now = now();

        $superuserUserIds = DB::table('users_roles')
            ->join('roles', 'roles.id', '=', 'users_roles.role_id')
            ->where('roles.slug', Role::SUPERUSER_SLUG)
            ->pluck('users_roles.user_id');

        foreach ($superuserUserIds as $userId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('users_permissions')->insertOrIgnore([
                    'user_id' => $userId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
