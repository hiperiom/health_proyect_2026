<?php

namespace App\Http\Controllers\PatientDashboard;

use App\Contracts\PatientDashboardQueryServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientDashboardController extends Controller
{
    public function __construct(
        private readonly PatientDashboardQueryServiceInterface $dashboardQueryService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User|null $user */
        $user = $request->user();

        $dashboardData = $user !== null
            ? $this->dashboardQueryService->getPatientDashboardData($user)
            : [
                'documentsCount' => 0,
                'relativesCount' => 0,
                'relativesSummary' => [
                    'total' => 0,
                    'hasFather' => false,
                    'hasMother' => false,
                    'childrenCount' => 0,
                ],
                'appointments' => [],
            ];

        return Inertia::render('patient_dashboard/Index', [
            'documentsCount' => $dashboardData['documentsCount'],
            'relativesCount' => $dashboardData['relativesCount'],
            'relativesSummary' => $dashboardData['relativesSummary'],
            'appointments' => $dashboardData['appointments'],
        ]);
    }
}
