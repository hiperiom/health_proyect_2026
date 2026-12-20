<?php

namespace App\Services\AuditLogs;

use App\Contracts\AuditLogQueryServiceInterface;
use App\Models\AuditLog;
use Illuminate\Pagination\LengthAwarePaginator;

class AuditLogQueryService implements AuditLogQueryServiceInterface
{
    /**
     * @var list<string>
     */
    private const ALLOWED_ACTIONS = ['INSERT', 'UPDATE', 'DELETE', 'SELECT'];

    /**
     * @return list<string>
     */
    public function allowedActions(): array
    {
        return self::ALLOWED_ACTIONS;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     items: LengthAwarePaginator,
     *     availableActions: list<string>,
     *     filters: array{search: string|null, action: string|null, per_page: int},
     * }
     */
    public function paginate(array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $action = strtoupper(trim((string) ($filters['action'] ?? '')));
        $perPage = (int) ($filters['per_page'] ?? 10);

        if (! in_array($perPage, [10, 50, 100], true)) {
            $perPage = 10;
        }

        if (! in_array($action, self::ALLOWED_ACTIONS, true)) {
            $action = '';
        }

        $query = AuditLog::query()
            ->with(['user:id,name,email'])
            ->orderByDesc('performed_at')
            ->orderByDesc('id');

        if ($action !== '') {
            $query->where('action', $action);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('target_resource', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search): void {
                        $userQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });

                if (ctype_digit($search)) {
                    $builder->orWhere('target_id', (int) $search);
                }
            });
        }

        $items = $query
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (AuditLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'target_resource' => $log->target_resource,
                'target_id' => $log->target_id,
                'payload' => $log->payload,
                'ip_address' => $log->ip_address,
                'performed_at' => $log->performed_at?->timezone(config('app.timezone'))->format('d/m/Y H:i:s'),
                'performed_at_human' => $log->performed_at?->diffForHumans(),
                'user' => $log->user ? [
                    'id' => $log->user->id,
                    'name' => $log->user->name,
                    'email' => $log->user->email,
                ] : null,
            ]);

        return [
            'items' => $items,
            'availableActions' => self::ALLOWED_ACTIONS,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'action' => $action !== '' ? $action : null,
                'per_page' => $perPage,
            ],
        ];
    }
}
