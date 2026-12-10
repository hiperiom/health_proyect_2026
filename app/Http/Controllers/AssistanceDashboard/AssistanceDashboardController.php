<?php

namespace App\Http\Controllers\AssistanceDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssistanceDashboardController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAssistanceDashboard');

        return Inertia::render('assistance_dashboard/Index');
    }
}
