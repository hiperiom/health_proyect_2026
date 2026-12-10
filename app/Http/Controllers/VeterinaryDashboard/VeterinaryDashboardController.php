<?php

namespace App\Http\Controllers\VeterinaryDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VeterinaryDashboardController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewVeterinaryDashboard');

        return Inertia::render('veterinary_dashboard/Index');
    }
}
