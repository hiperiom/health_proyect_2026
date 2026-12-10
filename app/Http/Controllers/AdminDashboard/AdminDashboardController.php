<?php

namespace App\Http\Controllers\AdminDashboard;

use App\Contracts\AdminDashboardQueryServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly AdminDashboardQueryServiceInterface $dashboardService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAdminDashboard');

        /** @var User $user */
        $user = $request->user();

        $healthCenterId = $request->filled('health_center_id')
            ? $request->integer('health_center_id')
            : null;

        $range = (string) $request->string('range', '7d');

        return Inertia::render(
            'admin_dashboard/Index',
            $this->dashboardService->getDashboardData($user, [
                'health_center_id' => $healthCenterId,
                'range' => $range,
            ])
        );
    }
}
