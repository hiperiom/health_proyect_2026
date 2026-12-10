<?php

namespace App\Http\Controllers\DentalDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DentalDashboardController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewDentalDashboard');

        return Inertia::render('dental_dashboard/Index');
    }
}
