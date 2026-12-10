<?php

namespace App\Http\Controllers\PatientTracking;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientTrackingController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewPatientTracking');

        return Inertia::render('patient_tracking/Index');
    }
}
