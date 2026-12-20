<?php

namespace App\Http\Controllers\HomeCare;

use App\Contracts\HomeCareServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HomeCareController extends Controller
{
    public function __construct(
        protected HomeCareServiceInterface $homeCareService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewHomeCare');

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('home_care/Index', [
            'activeConversations' => $this->homeCareService->activeConversationsForDoctor($user),
        ]);
    }
}
