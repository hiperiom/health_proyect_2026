<?php

namespace App\Contracts;

use App\Models\User;

interface AdminDashboardQueryServiceInterface
{
    /**
     * Build the real-time operational payload for a non-superuser Administrator.
     *
     * Strictly excludes superuser accounts and system-governance modules
     * (roles, permissions, modules, audit-logs).
     *
     * @param  array{health_center_id?: int|null, range?: string}  $filters
     * @return array<string, mixed>
     */
    public function getDashboardData(User $user, array $filters = []): array;
}
