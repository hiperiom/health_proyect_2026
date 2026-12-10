<?php

namespace App\Http\Controllers\GeneralSearch;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GeneralSearchController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewGeneralSearch');

        return Inertia::render('general_search/Index');
    }
}
