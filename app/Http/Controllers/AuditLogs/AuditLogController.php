<?php

namespace App\Http\Controllers\AuditLogs;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    private const ALLOWED_ACTIONS = ['INSERT', 'UPDATE', 'DELETE', 'SELECT'];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $action = strtoupper(trim((string) $request->string('action')));
        $perPage = (int) $request->integer('per_page', 10);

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

        return Inertia::render('audit-logs/Index', [
            'items' => $items,
            'availableActions' => self::ALLOWED_ACTIONS,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'action' => $action !== '' ? $action : null,
                'per_page' => $perPage,
            ],
        ]);
    }
}
