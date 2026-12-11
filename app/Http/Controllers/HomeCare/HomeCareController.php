<?php

namespace App\Http\Controllers\HomeCare;

use App\Http\Controllers\Controller;
use App\Http\Resources\HomeCare\HomeCareConversationSummaryResource;
use App\Models\HomeCareConversation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HomeCareController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewHomeCare');

        /** @var User $user */
        $user = $request->user();
        $doctorId = $user->doctor?->id;
        $conversations = $doctorId === null
            ? collect()
            : HomeCareConversation::query()
                ->where('doctor_id', $doctorId)
                ->where('status', HomeCareConversation::STATUS_ACTIVE)
                ->with([
                    'patient:id,name',
                    'doctor.user:id,name',
                    'latestMessage.sender:id,name',
                ])
                ->orderByDesc('activated_at')
                ->get();

        return Inertia::render('home_care/Index', [
            'activeConversations' => HomeCareConversationSummaryResource::collection($conversations)->resolve(),
        ]);
    }
}
