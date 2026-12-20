<?php

namespace App\Contracts;

use Illuminate\Pagination\LengthAwarePaginator;

interface AuditLogQueryServiceInterface
{
    /**
     * @return list<string>
     */
    public function allowedActions(): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     items: LengthAwarePaginator,
     *     availableActions: list<string>,
     *     filters: array{search: string|null, action: string|null, per_page: int},
     * }
     */
    public function paginate(array $filters): array;
}
