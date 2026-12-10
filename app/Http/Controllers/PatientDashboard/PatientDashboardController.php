<?php

namespace App\Http\Controllers\PatientDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientDashboardController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewPatientDashboard');

        return Inertia::render('patient_dashboard/Index');
    }
}
