<?php

namespace App\Http\Controllers\WaitingRoom;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WaitingRoomController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewWaitingRoom');

        return Inertia::render('waiting_room/Index');
    }
}
