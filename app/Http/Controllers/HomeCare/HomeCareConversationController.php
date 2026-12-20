<?php

namespace App\Http\Controllers\HomeCare;

use App\Contracts\HomeCareServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\HomeCare\StoreHomeCareMessageRequest;
use App\Models\HomeCareConversation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HomeCareConversationController extends Controller
{
    public function __construct(
        protected HomeCareServiceInterface $homeCareService,
    ) {}

    public function patientIndex(Request $request): Response
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('patient_home_care/Index', [
            'conversations' => $this->homeCareService->activeConversationsForPatient($user),
        ]);
    }

    public function showForPatient(Request $request, HomeCareConversation $conversation): Response
    {
        Gate::authorize('viewPatientDashboard');
        Gate::authorize('view', $conversation);

        /** @var User $user */
        $user = $request->user();

        abort_unless($conversation->patient_user_id === $user->id, 403);

        return Inertia::render('home_care/Conversation', [
            'viewerRole' => 'patient',
            'conversation' => $this->homeCareService->conversationPayload($conversation),
        ]);
    }

    public function showForDoctor(HomeCareConversation $conversation): Response
    {
        Gate::authorize('viewHomeCare');
        Gate::authorize('view', $conversation);

        return Inertia::render('home_care/Conversation', [
            'viewerRole' => 'doctor',
            'conversation' => $this->homeCareService->conversationPayload($conversation),
        ]);
    }

    public function storePatientMessage(
        StoreHomeCareMessageRequest $request,
        HomeCareConversation $conversation,
    ): RedirectResponse {
        Gate::authorize('viewPatientDashboard');

        /** @var User $user */
        $user = $request->user();

        abort_unless($conversation->patient_user_id === $user->id, 403);

        $this->homeCareService->storeMessage($conversation, $user, (string) $request->validated('body'));

        return back();
    }

    public function storeDoctorMessage(
        StoreHomeCareMessageRequest $request,
        HomeCareConversation $conversation,
    ): RedirectResponse {
        Gate::authorize('viewHomeCare');

        /** @var User $user */
        $user = $request->user();

        $this->homeCareService->storeMessage($conversation, $user, (string) $request->validated('body'));

        return back();
    }
}
