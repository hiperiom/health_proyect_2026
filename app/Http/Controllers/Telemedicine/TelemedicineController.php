<?php

namespace App\Http\Controllers\Telemedicine;

use App\Contracts\OpenViduServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Telemedicine\GenerateGuestTokenRequest;
use App\Http\Requests\Telemedicine\SaveClinicalNotesRequest;
use App\Http\Requests\Telemedicine\StoreCertificateRequest;
use App\Http\Requests\Telemedicine\StoreLabOrderRequest;
use App\Http\Requests\Telemedicine\StorePrescriptionRequest;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class TelemedicineController extends Controller
{
    public function __construct(
        protected TelemedicineServiceInterface $telemedicineService,
        protected OpenViduServiceInterface $openViduService,
        protected PatientRelativeServiceInterface $relativeService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', TelemedicineSession::class);

        /** @var User $user */
        $user = $request->user();
        $sessions = $this->telemedicineService->listAccessibleSessions($user);

        $requestedSessionId = $request->integer('session') ?: null;
        $initialSessionId = (
            $requestedSessionId !== null
            && $sessions->contains('id', $requestedSessionId)
        )
            ? $requestedSessionId
            : null;

        return Inertia::render('telemedicine/Index', [
            'sessions' => $sessions->map(fn (TelemedicineSession $session): array => $this->serializeSession($session, $user))->values(),
            'initialSessionId' => $initialSessionId,
            'openviduConfigured' => (string) config('services.openvidu.url', '') !== ''
                && (string) config('services.openvidu.secret', '') !== '',
        ]);
    }

    public function generateToken(Request $request, TelemedicineSession $telemedicineSession): JsonResponse
    {
        Gate::authorize('join', $telemedicineSession);

        /** @var User $user */
        $user = $request->user();
        $participantRole = $telemedicineSession->isAssignedDoctor($user)
            || $user->activeRole?->slug === Role::SUPERUSER_SLUG
            ? 'doctor'
            : 'patient';

        $connection = $this->openViduService->createConnectionToken(
            $telemedicineSession,
            $user,
            $participantRole,
        );

        if ($telemedicineSession->status === 'scheduled') {
            $telemedicineSession->status = 'active';
            $telemedicineSession->started_at = $telemedicineSession->started_at ?? now();
            $telemedicineSession->save();
        }

        return response()->json([
            'connection' => $connection,
            'participant_role' => $participantRole,
            'session_status' => $telemedicineSession->status,
        ]);
    }

    public function saveClinicalNotes(
        SaveClinicalNotesRequest $request,
        TelemedicineSession $telemedicineSession,
    ): JsonResponse {
        $updated = $this->telemedicineService->saveClinicalNotes(
            $telemedicineSession,
            (string) ($request->validated('clinical_notes') ?? ''),
        );

        return response()->json([
            'clinical_notes' => $updated->clinical_notes ?? '',
            'saved_at' => now()->format('h:i A'),
            'status' => $updated->status,
        ]);
    }

    public function storePrescription(
        StorePrescriptionRequest $request,
        TelemedicineSession $telemedicineSession,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $prescription = $this->telemedicineService->addPrescription(
            $telemedicineSession,
            $user,
            $request->validated(),
        );

        return response()->json([
            'prescription' => $prescription,
            'prescriptions' => $telemedicineSession->refresh()->prescriptions ?? [],
        ], 201);
    }

    public function destroyPrescription(
        Request $request,
        TelemedicineSession $telemedicineSession,
        string $prescriptionId,
    ): JsonResponse {
        Gate::authorize('manageClinicalData', $telemedicineSession);

        $updated = $this->telemedicineService->removePrescription($telemedicineSession, $prescriptionId);

        return response()->json([
            'prescriptions' => $updated->prescriptions ?? [],
        ]);
    }

    public function storeLabOrder(
        StoreLabOrderRequest $request,
        TelemedicineSession $telemedicineSession,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $order = $this->telemedicineService->addLabOrder(
            $telemedicineSession,
            $user,
            $request->validated(),
        );

        return response()->json([
            'lab_order' => $order,
            'lab_orders' => $telemedicineSession->refresh()->lab_orders ?? [],
        ], 201);
    }

    public function destroyLabOrder(
        Request $request,
        TelemedicineSession $telemedicineSession,
        string $orderId,
    ): JsonResponse {
        Gate::authorize('manageClinicalData', $telemedicineSession);

        $updated = $this->telemedicineService->removeLabOrder($telemedicineSession, $orderId);

        return response()->json([
            'lab_orders' => $updated->lab_orders ?? [],
        ]);
    }

    public function storeCertificate(
        StoreCertificateRequest $request,
        TelemedicineSession $telemedicineSession,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $certificate = $this->telemedicineService->addCertificate(
            $telemedicineSession,
            $user,
            $request->validated(),
        );

        return response()->json([
            'certificate' => $certificate,
            'certificates' => $telemedicineSession->refresh()->certificates ?? [],
        ], 201);
    }

    public function destroyCertificate(
        Request $request,
        TelemedicineSession $telemedicineSession,
        string $certificateId,
    ): JsonResponse {
        Gate::authorize('manageClinicalData', $telemedicineSession);

        $updated = $this->telemedicineService->removeCertificate($telemedicineSession, $certificateId);

        return response()->json([
            'certificates' => $updated->certificates ?? [],
        ]);
    }

    public function endConsultation(
        Request $request,
        TelemedicineSession $telemedicineSession,
    ): JsonResponse {
        Gate::authorize('manageClinicalData', $telemedicineSession);

        $updated = $this->telemedicineService->endConsultation($telemedicineSession);

        return response()->json([
            'status' => $updated->status,
            'ended_at' => $updated->ended_at?->format('d/m/Y h:i A'),
        ]);
    }

    public function reopenConsultation(
        Request $request,
        TelemedicineSession $telemedicineSession,
    ): JsonResponse {
        Gate::authorize('manageClinicalData', $telemedicineSession);

        $updated = $this->telemedicineService->reopenConsultation($telemedicineSession);

        return response()->json([
            'status' => $updated->status,
            'started_at' => $updated->started_at?->format('d/m/Y h:i A'),
            'ended_at' => $updated->ended_at?->format('d/m/Y h:i A'),
        ]);
    }

    public function showGuestRoom(Request $request, string $inviteToken): HttpResponse
    {
        $session = TelemedicineSession::query()
            ->with(['doctor:id,name', 'patient:id,name'])
            ->where('invite_token', $inviteToken)
            ->firstOrFail();

        if (in_array($session->status, ['completed', 'cancelled'], true) || $session->isInviteTokenExpired()) {
            abort(410, 'El enlace de invitación a esta teleconsulta ha expirado o la consulta ya finalizó.');
        }

        $authUser = $request->user();
        $defaultGuestName = 'Paciente Invitado';
        $returnUrl = null;

        if ($authUser instanceof User) {
            $returnUrl = route('dashboard', [], false);
            $isSuperuser = $authUser->activeRole?->slug === Role::SUPERUSER_SLUG;
            $canIdentifyPatient = $isSuperuser
                || $session->isParticipant($authUser)
                || ($session->patient_user_id !== null && $this->relativeService->canManageBeneficiary($authUser, (int) $session->patient_user_id));

            if ($canIdentifyPatient) {
                $defaultGuestName = $session->patient?->name ?? $authUser->name ?? 'Paciente Invitado';
            }
        }

        $response = Inertia::render('telemedicine/GuestJoin', [
            'session' => [
                'id' => $session->id,
                'code' => $session->code,
                'openvidu_session_id' => $session->openvidu_session_id,
                'invite_token' => $session->invite_token,
                'invite_token_expires_at' => $session->invite_token_expires_at?->toIso8601String(),
                'specialty_name' => $session->specialty_name,
                'status' => $session->status,
                'scheduled_at' => $session->scheduled_at?->format('d/m/Y h:i A'),
                'doctor_name' => $session->doctor?->name ?? 'Médico asignado',
                'default_guest_name' => $defaultGuestName,
            ],
            'openviduConfigured' => (string) config('services.openvidu.url', '') !== ''
                && (string) config('services.openvidu.secret', '') !== '',
            'returnUrl' => $returnUrl,
        ])->toResponse($request);

        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function generateGuestToken(GenerateGuestTokenRequest $request, string $inviteToken): JsonResponse
    {
        $session = TelemedicineSession::query()
            ->where('invite_token', $inviteToken)
            ->firstOrFail();

        if (in_array($session->status, ['completed', 'cancelled'], true)) {
            return response()->json([
                'message' => 'Esta teleconsulta ya ha finalizado. Espera a que el médico la reactive para volver a ingresar.',
                'session_status' => $session->status,
            ], 409)->withHeaders([
                'Referrer-Policy' => 'no-referrer',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        if ($session->isInviteTokenExpired()) {
            return response()->json([
                'message' => 'El enlace de invitación ha expirado. Solicita al médico un nuevo enlace.',
                'session_status' => $session->status,
            ], 410)->withHeaders([
                'Referrer-Policy' => 'no-referrer',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        $validated = $request->validated();

        $guestName = trim((string) ($validated['guest_name'] ?? '')) !== ''
            ? trim((string) $validated['guest_name'])
            : 'Paciente Invitado';

        $connection = $this->openViduService->createGuestConnectionToken($session, $guestName);

        return response()->json([
            'connection' => $connection,
            'participant_role' => 'guest',
            'guest_name' => $guestName,
            'session_status' => $session->status,
        ])->withHeaders([
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeSession(TelemedicineSession $session, User $user): array
    {
        $inviteToken = $session->ensureInviteToken();

        return [
            'id' => $session->id,
            'code' => $session->code,
            'openvidu_session_id' => $session->openvidu_session_id,
            'invite_token' => $inviteToken,
            'invite_url' => route('telemedicine.guest.join', ['inviteToken' => $inviteToken]),
            'specialty_name' => $session->specialty_name,
            'reason' => $session->reason,
            'status' => $session->status,
            'scheduled_at' => $session->scheduled_at?->format('d/m/Y h:i A'),
            'started_at' => $session->started_at?->format('d/m/Y h:i A'),
            'ended_at' => $session->ended_at?->format('d/m/Y h:i A'),
            'doctor' => [
                'id' => $session->doctor?->id,
                'name' => $session->doctor?->name ?? 'Médico asignado',
                'email' => $session->doctor?->email ?? '',
            ],
            'patient' => [
                'id' => $session->patient?->id,
                'name' => $session->patient?->name ?? 'Paciente asignado',
                'email' => $session->patient?->email ?? '',
            ],
            'can_manage_clinical_data' => $user->can('manageClinicalData', $session),
            'clinical_notes' => $session->clinical_notes ?? '',
            'vitals_snapshot' => $session->vitals_snapshot ?? [],
            'medical_history_snapshot' => $session->medical_history_snapshot ?? [],
            'prescriptions' => $session->prescriptions ?? [],
            'lab_orders' => $session->lab_orders ?? [],
            'certificates' => $session->certificates ?? [],
        ];
    }
}
