<?php

namespace App\Http\Controllers\AuditLogs;

use App\Contracts\AuditLogQueryServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function __construct(
        protected AuditLogQueryServiceInterface $auditLogQueryService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AuditLog::class);

        return Inertia::render(
            'audit-logs/Index',
            $this->auditLogQueryService->paginate($request->only(['search', 'action', 'per_page'])),
        );
    }
}
