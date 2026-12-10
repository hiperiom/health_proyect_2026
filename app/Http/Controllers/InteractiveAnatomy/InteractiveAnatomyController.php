<?php

namespace App\Http\Controllers\InteractiveAnatomy;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InteractiveAnatomyController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewInteractiveAnatomy');

        return Inertia::render('interactive_anatomy/Index');
    }
}
