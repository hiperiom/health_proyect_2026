<?php

namespace App\Contracts;

use App\Models\Permission;

interface PermissionServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function indexData(array $filters): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Permission;

    /**
     * @return array{id: int, name: string, slug: string, module: string, description: string|null}
     */
    public function editData(Permission $item): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Permission $item, array $data): Permission;

    public function destroy(Permission $item): bool;
}
