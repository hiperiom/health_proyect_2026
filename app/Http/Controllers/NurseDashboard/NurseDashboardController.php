<?php

namespace App\Http\Controllers\NurseDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NurseDashboardController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewNurseDashboard');

        return Inertia::render('nurse_dashboard/Index');
    }
}
