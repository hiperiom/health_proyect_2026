<?php

namespace App\Http\Controllers\DigitalQueue;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DigitalQueueController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewDigitalQueue');

        return Inertia::render('digital_queue/Index');
    }
}
