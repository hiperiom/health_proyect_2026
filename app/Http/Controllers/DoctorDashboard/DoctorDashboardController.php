<?php

namespace App\Http\Controllers\DoctorDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorDashboardController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewDoctorDashboard');

        return Inertia::render('doctor_dashboard/Index');
    }
}
