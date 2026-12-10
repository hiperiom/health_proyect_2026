<?php

namespace App\Http\Controllers\PatientEvolution;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientEvolutionController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewPatientEvolution');

        return Inertia::render('patient_evolution/Index');
    }
}
