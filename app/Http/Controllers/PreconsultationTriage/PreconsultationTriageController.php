<?php

namespace App\Http\Controllers\PreconsultationTriage;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PreconsultationTriageController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewPreconsultationTriage');

        return Inertia::render('preconsultation_triage/Index');
    }
}
