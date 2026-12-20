<?php

namespace App\Contracts;

use App\Models\Role;

interface RoleServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function indexData(array $filters): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Role;

    /**
     * @return array<string, mixed>
     */
    public function editData(Role $role): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data): Role;

    public function destroy(Role $role): bool;

    /**
     * @param  list<int>  $permissionIds
     */
    public function assignPermissions(Role $role, array $permissionIds): void;

    /**
     * @param  list<int>  $moduleIds
     */
    public function assignModules(Role $role, array $moduleIds): void;

    /**
     * @param  list<int>  $permissionIds
     */
    public function assignModulePermissions(Role $role, int $moduleId, array $permissionIds): void;
}
