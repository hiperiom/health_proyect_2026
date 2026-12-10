<?php

namespace App\Http\Controllers\MedicalConsultation;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MedicalConsultationController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewMedicalConsultation');

        return Inertia::render('medical_consultation/Index');
    }
}
