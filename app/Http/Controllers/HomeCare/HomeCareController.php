<?php

namespace App\Http\Controllers\HomeCare;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HomeCareController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewHomeCare');

        return Inertia::render('home_care/Index');
    }
}
