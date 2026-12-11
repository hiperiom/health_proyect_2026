<?php

namespace App\Http\Controllers\HomeCare;

use App\Http\Controllers\Controller;
use App\Http\Requests\HomeCare\StoreHomeCareMessageRequest;
use App\Http\Resources\HomeCare\HomeCareConversationSummaryResource;
use App\Models\HomeCareConversation;
use App\Models\HomeCareMessage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HomeCareConversationController extends Controller
{
    public function patientIndex(): Response
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User $user */
        $user = request()->user();
        $conversations = HomeCareConversation::query()
            ->where('patient_user_id', $user->id)
            ->where('status', HomeCareConversation::STATUS_ACTIVE)
            ->with([
                'patient:id,name',
                'doctor.user:id,name',
                'latestMessage.sender:id,name',
            ])
            ->orderByDesc('activated_at')
            ->get();

        return Inertia::render('patient_home_care/Index', [
            'conversations' => HomeCareConversationSummaryResource::collection($conversations)->resolve(),
        ]);
    }

    public function showForPatient(HomeCareConversation $conversation): Response
    {
        Gate::authorize('viewPatientDashboard');
        Gate::authorize('view', $conversation);

        /** @var User $user */
        $user = request()->user();

        abort_unless($conversation->patient_user_id === $user->id, 403);

        return $this->renderConversation($conversation, 'patient');
    }

    public function showForDoctor(HomeCareConversation $conversation): Response
    {
        Gate::authorize('viewHomeCare');
        Gate::authorize('view', $conversation);

        return $this->renderConversation($conversation, 'doctor');
    }

    public function storePatientMessage(
        StoreHomeCareMessageRequest $request,
        HomeCareConversation $conversation,
    ): RedirectResponse {
        Gate::authorize('viewPatientDashboard');

        /** @var User $user */
        $user = $request->user();

        abort_unless($conversation->patient_user_id === $user->id, 403);

        return $this->storeMessage($request, $conversation, $user);
    }

    public function storeDoctorMessage(
        StoreHomeCareMessageRequest $request,
        HomeCareConversation $conversation,
    ): RedirectResponse {
        Gate::authorize('viewHomeCare');

        /** @var User $user */
        $user = $request->user();

        return $this->storeMessage($request, $conversation, $user);
    }

    private function renderConversation(
        HomeCareConversation $conversation,
        string $viewerRole,
    ): Response {
        $conversation->load([
            'patient:id,name',
            'doctor.user:id,name',
        ]);
        $doctorUser = $conversation->doctor?->user;
        $messages = $conversation->messages()
            ->with('sender:id,name')
            ->get()
            ->map(fn (HomeCareMessage $message): array => [
                'id' => $message->id,
                'senderUserId' => $message->sender_user_id,
                'senderName' => $message->sender->name,
                'body' => $message->body,
                'createdAt' => $message->created_at?->toISOString(),
            ])
            ->all();

        return Inertia::render('home_care/Conversation', [
            'viewerRole' => $viewerRole,
            'conversation' => [
                'id' => $conversation->id,
                'status' => $conversation->status,
                'activatedAt' => $conversation->activated_at?->toISOString(),
                'patientName' => $conversation->patient->name,
                'doctorName' => $doctorUser?->name ?? 'Médico',
                'messages' => $messages,
            ],
        ]);
    }

    private function storeMessage(
        StoreHomeCareMessageRequest $request,
        HomeCareConversation $conversation,
        User $sender,
    ): RedirectResponse {
        $conversation->messages()->create([
            'sender_user_id' => $sender->id,
            'body' => $request->validated('body'),
        ]);

        return back();
    }
}
