<?php

namespace App\Contracts;

use App\Models\Module;

interface ModuleServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function indexData(array $filters): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array{module: Module, generated: array{success: bool, error: string|null}}
     */
    public function storeAndScaffold(array $data): array;

    /**
     * @return array<string, mixed>
     */
    public function editData(Module $item): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Module $item, array $data): Module;

    public function destroy(Module $item): bool;
}
