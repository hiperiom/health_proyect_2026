<?php

namespace App\Http\Controllers\PatientDashboard;

use App\Http\Controllers\Controller;
use App\Models\PatientDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User|null $user */
        $user = $request->user();

        $documentsCount = $user !== null
            ? PatientDocument::query()->where('patient_user_id', $user->id)->count()
            : 0;

        return Inertia::render('patient_dashboard/Index', [
            'documentsCount' => $documentsCount,
        ]);
    }
}
