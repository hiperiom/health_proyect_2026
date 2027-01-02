<?php

namespace App\Http\Controllers\Telemedicine;

use App\Contracts\OpenViduServiceInterface;
use App\Contracts\PatientDocumentServiceInterface;
use App\Contracts\PatientMedicalHistoryServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Enums\RelativeDelegationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientDashboard\StorePatientAntecedentRequest;
use App\Http\Requests\Telemedicine\GenerateGuestTokenRequest;
use App\Http\Requests\Telemedicine\SaveClinicalNotesRequest;
use App\Http\Requests\Telemedicine\StoreCertificateRequest;
use App\Http\Requests\Telemedicine\StoreLabOrderRequest;
use App\Http\Requests\Telemedicine\StorePrescriptionRequest;
use App\Models\MedicalRecord;
use App\Models\PatientDocument;
use App\Models\PatientRelative;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Policies\ClinicalEventPolicy;
use App\Services\MedicalConsultation\ConsultationEncounterService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TelemedicineController extends Controller
{
    public function __construct(
        protected TelemedicineServiceInterface $telemedicineService,
        protected OpenViduServiceInterface $openViduService,
        protected PatientRelativeServiceInterface $relativeService,
        protected PatientDocumentServiceInterface $documentsService,
        protected PatientMedicalHistoryServiceInterface $medicalHistoryService,
        protected ConsultationEncounterService $encounterService,
        protected ClinicalEventPolicy $eventPolicy,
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

        $canReturnToDoctorHome = in_array('doctor-dashboard.read', $user->permissionSlugs(), true)
            && (
                in_array($user->activeRole?->slug, ['doctor', Role::SUPERUSER_SLUG], true)
                || $request->attributes->get('route_role_slug') === 'doctor'
            );

        $returnUrl = $canReturnToDoctorHome
            ? route('role.dashboard', ['role' => 'doctor'], false)
            : route('dashboard', [], false);

        return Inertia::render('telemedicine/Index', [
            'sessions' => $sessions->map(fn (TelemedicineSession $session): array => $this->serializeSession($session, $user))->values(),
            'initialSessionId' => $initialSessionId,
            'openviduConfigured' => (string) config('services.openvidu.url', '') !== ''
                && (string) config('services.openvidu.secret', '') !== '',
            'returnUrl' => $returnUrl,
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
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $soap = is_array($validated['soap'] ?? null) ? $validated['soap'] : [];
        $vitals = is_array($validated['vitals'] ?? null) ? $validated['vitals'] : [];
        $diagnoses = is_array($validated['diagnoses'] ?? null) ? $validated['diagnoses'] : [];

        $notesText = (string) ($validated['clinical_notes'] ?? '');
        if (trim($notesText) === '' && $soap !== []) {
            $notesText = trim(implode("\n\n", array_filter([
                isset($soap['motivo']) && trim((string) $soap['motivo']) !== '' ? 'Motivo: '.$soap['motivo'] : null,
                isset($soap['enfermedad']) && trim((string) $soap['enfermedad']) !== '' ? 'Enfermedad actual: '.$soap['enfermedad'] : null,
                isset($soap['examen']) && trim((string) $soap['examen']) !== '' ? 'Examen físico: '.$soap['examen'] : null,
                isset($soap['plan']) && trim((string) $soap['plan']) !== '' ? 'Plan: '.$soap['plan'] : null,
            ])));
        }

        $updated = $this->telemedicineService->saveClinicalNotes($telemedicineSession, $notesText);

        if ($vitals !== []) {
            $snapshot = is_array($updated->vitals_snapshot) ? $updated->vitals_snapshot : [];
            $bpSis = trim((string) ($vitals['taSis'] ?? ''));
            $bpDia = trim((string) ($vitals['taDia'] ?? ''));
            if ($bpSis !== '' || $bpDia !== '') {
                $snapshot['bp'] = trim("{$bpSis}/{$bpDia}", '/');
            }
            if (isset($vitals['fc']) && trim((string) $vitals['fc']) !== '') {
                $snapshot['hr'] = (string) $vitals['fc'];
            }
            if (isset($vitals['fr']) && trim((string) $vitals['fr']) !== '') {
                $snapshot['rr'] = (string) $vitals['fr'];
            }
            if (isset($vitals['spo2']) && trim((string) $vitals['spo2']) !== '') {
                $snapshot['spo2'] = (string) $vitals['spo2'];
            }
            if (isset($vitals['temp']) && trim((string) $vitals['temp']) !== '') {
                $snapshot['temp'] = (string) $vitals['temp'];
            }
            if (isset($vitals['peso']) && trim((string) $vitals['peso']) !== '') {
                $snapshot['weight'] = (string) $vitals['peso'];
            }
            $snapshot['recorded_at'] = now()->format('d/m/Y h:i A');
            $updated->vitals_snapshot = $snapshot;
            $updated->save();
        }

        $draftNoteId = null;
        if ($soap !== [] || $vitals !== [] || $diagnoses !== []) {
            try {
                $ctx = $this->encounterService->resolveRecordAndEpisodeForTelemedicine($updated, $actor);
                if ($ctx !== null && $this->eventPolicy->createMedicalNote($actor, $ctx['record'])) {
                    $draft = $this->encounterService->saveDraft($ctx['record'], $actor, [
                        'appointment_booking_id' => $updated->appointment_booking_id,
                        'clinical_episode_id' => $ctx['episode']?->id,
                        'medical_specialty_id' => $updated->appointmentBooking?->medical_specialty_id,
                        'telemedicine_session_id' => $updated->id,
                        'mode' => 'virtual',
                        'vitals' => $vitals,
                        'motivo' => (string) ($soap['motivo'] ?? ''),
                        'enfermedad' => (string) ($soap['enfermedad'] ?? ''),
                        'examen' => (string) ($soap['examen'] ?? ''),
                        'plan' => (string) ($soap['plan'] ?? ''),
                        'diagnoses' => $diagnoses,
                        'structured_prescriptions' => $updated->prescriptions ?? [],
                        'structured_lab_orders' => $updated->lab_orders ?? [],
                        'structured_certificates' => $updated->certificates ?? [],
                    ]);
                    $draftNoteId = $draft->id;
                }
            } catch (\Throwable) {
                // Keep real-time telemedicine autosave resilient even if HCE context is unavailable.
            }
        }

        return response()->json([
            'clinical_notes' => $updated->clinical_notes ?? '',
            'draft_note_id' => $draftNoteId,
            'saved_at' => now()->format('h:i A'),
            'status' => $updated->status,
        ]);
    }

    public function commitToHce(
        Request $request,
        TelemedicineSession $telemedicineSession,
    ): JsonResponse {
        Gate::authorize('manageClinicalData', $telemedicineSession);

        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'vitals' => ['nullable', 'array'],
            'motivo' => ['nullable', 'string', 'max:4000'],
            'enfermedad' => ['nullable', 'string', 'max:8000'],
            'examen' => ['nullable', 'string', 'max:8000'],
            'plan' => ['nullable', 'string', 'max:8000'],
            'diagnoses' => ['nullable', 'array', 'max:25'],
            'diagnoses.*.id' => ['nullable', 'string', 'max:80'],
            'diagnoses.*.name' => ['required', 'string', 'max:191'],
            'diagnoses.*.code' => ['nullable', 'string', 'max:30'],
            'diagnoses.*.desc' => ['nullable', 'string', 'max:1000'],
            'finalize_booking' => ['nullable', 'boolean'],
        ]);

        $ctx = $this->encounterService->resolveRecordAndEpisodeForTelemedicine($telemedicineSession, $actor);
        abort_if($ctx === null, 422, 'No se pudo vincular la historia clínica del paciente.');
        abort_unless($this->eventPolicy->createMedicalNote($actor, $ctx['record']), 403, 'Solo el Médico puede firmar consultas en la historia clínica.');

        $result = $this->encounterService->commitAndSign($ctx['record'], $actor, [
            'appointment_booking_id' => $telemedicineSession->appointment_booking_id,
            'clinical_episode_id' => $ctx['episode']?->id,
            'medical_specialty_id' => $telemedicineSession->appointmentBooking?->medical_specialty_id,
            'telemedicine_session_id' => $telemedicineSession->id,
            'mode' => 'virtual',
            'vitals' => $validated['vitals'] ?? [],
            'motivo' => (string) ($validated['motivo'] ?? $telemedicineSession->reason ?? ''),
            'enfermedad' => (string) ($validated['enfermedad'] ?? ''),
            'examen' => (string) ($validated['examen'] ?? ''),
            'plan' => (string) ($validated['plan'] ?? ''),
            'diagnoses' => $validated['diagnoses'] ?? [],
            'structured_prescriptions' => $telemedicineSession->prescriptions ?? [],
            'structured_lab_orders' => $telemedicineSession->lab_orders ?? [],
            'structured_certificates' => $telemedicineSession->certificates ?? [],
            'sign_now' => true,
            'finalize_booking' => filter_var($validated['finalize_booking'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ]);

        return response()->json($result)->withHeaders([
            'Cache-Control' => 'private, no-store',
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

        /** @var User $actor */
        $actor = $request->user();

        try {
            $hasClinicalData = trim((string) $telemedicineSession->clinical_notes) !== ''
                || ! empty($telemedicineSession->prescriptions)
                || ! empty($telemedicineSession->lab_orders)
                || ! empty($telemedicineSession->certificates)
                || ! empty($telemedicineSession->vitals_snapshot);

            if ($hasClinicalData) {
                $ctx = $this->encounterService->resolveRecordAndEpisodeForTelemedicine($telemedicineSession, $actor);
                if ($ctx !== null && $this->eventPolicy->createMedicalNote($actor, $ctx['record'])) {
                    $draft = $this->encounterService->findActiveDraft(
                        $ctx['record'],
                        $telemedicineSession->appointment_booking_id,
                        $ctx['episode']?->id,
                        $telemedicineSession->id,
                    );
                    $draftData = $draft !== null ? $this->encounterService->serializeDraft($draft) : null;

                    $this->encounterService->commitAndSign($ctx['record'], $actor, [
                        'appointment_booking_id' => $telemedicineSession->appointment_booking_id,
                        'clinical_episode_id' => $ctx['episode']?->id,
                        'medical_specialty_id' => $telemedicineSession->appointmentBooking?->medical_specialty_id,
                        'telemedicine_session_id' => $telemedicineSession->id,
                        'mode' => 'virtual',
                        'vitals' => $draftData['vitals'] ?? [],
                        'motivo' => (string) ($draftData['motivo'] ?? $telemedicineSession->reason ?? ''),
                        'enfermedad' => (string) ($draftData['enfermedad'] ?? $telemedicineSession->clinical_notes ?? ''),
                        'examen' => (string) ($draftData['examen'] ?? ''),
                        'plan' => (string) ($draftData['plan'] ?? ''),
                        'diagnoses' => $draftData['diagnoses'] ?? [],
                        'structured_prescriptions' => $telemedicineSession->prescriptions ?? [],
                        'structured_lab_orders' => $telemedicineSession->lab_orders ?? [],
                        'structured_certificates' => $telemedicineSession->certificates ?? [],
                        'sign_now' => true,
                        'finalize_booking' => true,
                    ]);
                }
            }
        } catch (\Throwable) {
            // Do not block closing the video room if HCE auto-commit is unavailable for this session.
        }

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

    public function attachments(
        Request $request,
        TelemedicineSession $telemedicineSession,
    ): JsonResponse {
        Gate::authorize('join', $telemedicineSession);

        return response()->json([
            'attachments' => $this->serializeAttachments($telemedicineSession),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function validateAntecedent(
        Request $request,
        TelemedicineSession $telemedicineSession,
        string $type,
        int $id,
    ): JsonResponse {
        Gate::authorize('manageClinicalData', $telemedicineSession);
        abort_unless(in_array($type, StorePatientAntecedentRequest::VALID_TYPES, true), 404);
        abort_if($telemedicineSession->patient_user_id <= 0, 404, 'La sesión no tiene un paciente vinculado.');

        /** @var User $doctor */
        $doctor = $request->user();
        $record = MedicalRecord::query()
            ->where('patient_user_id', $telemedicineSession->patient_user_id)
            ->firstOrFail();

        $this->medicalHistoryService->validatePatientReportedItem($doctor, $record, $type, $id);

        return response()->json([
            'medical_history_snapshot' => $this->medicalHistoryService->buildClinicalSnapshotForPatient((int) $telemedicineSession->patient_user_id),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function previewDocument(
        Request $request,
        TelemedicineSession $telemedicineSession,
        PatientDocument $document,
    ): StreamedResponse {
        Gate::authorize('viewAttachment', [$telemedicineSession, $document]);

        $disk = $document->disk ?: 'local';

        abort_unless(
            $document->stored_path !== '' && Storage::disk($disk)->exists($document->stored_path),
            404,
            'El archivo solicitado no se encuentra disponible.',
        );

        $mimeType = $this->resolveResponseMimeType($document);
        $safeName = $this->resolveSafeFilename($document->original_name, $mimeType);

        return Storage::disk($disk)->response($document->stored_path, $safeName, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function downloadDocument(
        Request $request,
        TelemedicineSession $telemedicineSession,
        PatientDocument $document,
    ): StreamedResponse {
        Gate::authorize('viewAttachment', [$telemedicineSession, $document]);

        $disk = $document->disk ?: 'local';

        abort_unless(
            $document->stored_path !== '' && Storage::disk($disk)->exists($document->stored_path),
            404,
            'El archivo solicitado no se encuentra disponible.',
        );

        $mimeType = $this->resolveResponseMimeType($document);
        $safeName = $this->resolveSafeFilename($document->original_name, $mimeType);

        return Storage::disk($disk)->download($document->stored_path, $safeName, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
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
        $session->loadMissing([
            'appointmentBooking:id,code,booked_by_user_id,consultation_reason,clinical_episode_id,medical_specialty_id',
            'appointmentBooking.bookedBy:id,name',
            'appointmentBooking.bookedBy.usersProfile:id,user_id,first_name,last_name',
            'patient.usersProfile:id,user_id,first_name,last_name,gender,birth_date,photo_path',
        ]);
        $inviteToken = $session->ensureInviteToken();
        $patient = $session->patient;
        $profile = $patient?->usersProfile?->first();
        $patientPhotoUrl = $profile?->photo_url;

        $historySnapshot = $session->patient_user_id > 0
            ? $this->medicalHistoryService->buildClinicalSnapshotForPatient((int) $session->patient_user_id)
            : ($session->medical_history_snapshot ?? []);

        $firstName = $this->firstWord($profile?->first_name);
        $lastName = $this->firstWord($profile?->last_name);
        $fullName = trim((string) ($patient?->name ?? 'Paciente asignado'));

        $shortName = $this->resolveShortName($firstName, $lastName, $fullName);
        $initials = $this->resolveInitials($shortName);

        $birthDate = $profile?->birth_date;
        $age = null;
        $ageLabel = null;
        if ($birthDate !== null) {
            $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
            $birth = CarbonImmutable::instance($birthDate)->setTimezone($clinicTimezone)->startOfDay();
            $today = CarbonImmutable::now($clinicTimezone)->startOfDay();
            $years = (int) $birth->diffInYears($today);
            $age = $years;
            if ($years >= 1) {
                $ageLabel = $years === 1 ? '1 año' : "{$years} años";
            } else {
                $months = max(0, (int) $birth->diffInMonths($today));
                $ageLabel = $months === 1 ? '1 mes' : "{$months} meses";
            }
        }

        $isPediatric = $age !== null && $age < 18;
        $representativeName = $isPediatric
            ? $this->resolveRepresentativeName($session)
            : null;

        $medicalRecordId = isset($historySnapshot['medical_record_id']) && is_numeric($historySnapshot['medical_record_id'])
            ? (int) $historySnapshot['medical_record_id']
            : null;
        $medicalRecordNumber = isset($historySnapshot['mrn']) && is_string($historySnapshot['mrn']) && trim($historySnapshot['mrn']) !== ''
            ? trim($historySnapshot['mrn'])
            : null;

        $allergyNames = [];
        if (isset($historySnapshot['allergy_names']) && is_array($historySnapshot['allergy_names'])) {
            foreach ($historySnapshot['allergy_names'] as $name) {
                if (is_string($name) && trim($name) !== '') {
                    $allergyNames[] = trim($name);
                }
            }
        }

        $hceUrl = route(
            'clinical-timeline.index',
            $medicalRecordId !== null ? ['record' => $medicalRecordId] : [],
            false,
        );

        $reason = trim((string) $session->reason);
        if ($reason === '') {
            $reason = trim((string) ($session->appointmentBooking?->consultation_reason ?? ''));
        }

        $historicalConsultations = [];
        $latestVitals = null;
        $soapDraft = null;
        $hceCommitted = false;
        $medicalRecordPayload = null;

        if ($medicalRecordId !== null) {
            $record = MedicalRecord::query()->find($medicalRecordId);
            if ($record !== null) {
                $historicalConsultations = $this->encounterService->buildHistoricalConsultations($record);
                $latestVitals = $this->encounterService->buildLatestVitals($record);
                $activeDraft = $this->encounterService->findActiveDraft(
                    $record,
                    $session->appointment_booking_id,
                    $session->appointmentBooking?->clinical_episode_id,
                    $session->id,
                );
                if ($activeDraft !== null) {
                    $soapDraft = $this->encounterService->serializeDraft($activeDraft);
                }
                $hceCommitted = $this->encounterService->findSignedNoteForTelemedicineSession($record, $session->id) !== null;
                $antecedents = $session->patient_user_id > 0
                    ? $this->medicalHistoryService->getStructuredAntecedentsForPatient((int) $session->patient_user_id)
                    : null;

                $medicalRecordPayload = [
                    'id' => $record->id,
                    'mrn' => $record->mrn,
                    'clinicalEpisodeId' => $session->appointmentBooking?->clinical_episode_id,
                    'bloodType' => $record->blood_type,
                    'allergies' => $allergyNames,
                    'antecedents' => $antecedents,
                ];
            }
        }

        return [
            'id' => $session->id,
            'code' => $session->code,
            'booking_code' => $session->appointmentBooking?->code ?? $session->code,
            'openvidu_session_id' => $session->openvidu_session_id,
            'invite_token' => $inviteToken,
            'invite_url' => route('telemedicine.guest.join', ['inviteToken' => $inviteToken]),
            'specialty_name' => $session->specialty_name,
            'reason' => $reason,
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
                'id' => $patient?->id,
                'name' => $fullName,
                'email' => $patient?->email ?? '',
                'photo_url' => $patientPhotoUrl,
                'first_name' => $profile?->first_name,
                'last_name' => $profile?->last_name,
                'short_name' => $shortName,
                'initials' => $initials,
                'gender' => $profile?->gender?->value,
                'birth_date' => $birthDate?->format('Y-m-d'),
                'age' => $age,
                'age_label' => $ageLabel,
                'is_pediatric' => $isPediatric,
                'representative_name' => $representativeName,
                'medical_record_id' => $medicalRecordId,
                'medical_record_number' => $medicalRecordNumber,
                'hce_url' => $hceUrl,
                'allergies_summary' => $allergyNames !== [] ? implode(' / ', $allergyNames) : null,
            ],
            'can_manage_clinical_data' => $user->can('manageClinicalData', $session),
            'clinical_notes' => $session->clinical_notes ?? '',
            'vitals_snapshot' => $session->vitals_snapshot ?? [],
            'medical_history_snapshot' => $historySnapshot,
            'prescriptions' => $session->prescriptions ?? [],
            'lab_orders' => $session->lab_orders ?? [],
            'certificates' => $session->certificates ?? [],
            'attachments' => $this->serializeAttachments($session),
            'historical_consultations' => $historicalConsultations,
            'latest_vitals' => $latestVitals,
            'soap_draft' => $soapDraft,
            'medical_record' => $medicalRecordPayload,
            'hce_committed' => $hceCommitted,
        ];
    }

    protected function resolveRepresentativeName(TelemedicineSession $session): ?string
    {
        if ($session->patient_user_id > 0) {
            $relation = PatientRelative::query()
                ->with([
                    'user:id,name',
                    'user.usersProfile:id,user_id,first_name,last_name',
                ])
                ->where('relative_user_id', $session->patient_user_id)
                ->where('delegation_status', RelativeDelegationStatus::Active->value)
                ->latest('id')
                ->first();

            if ($relation !== null && $relation->user !== null) {
                $repProfile = $relation->user->usersProfile?->first();
                $repFirst = $this->firstWord($repProfile?->first_name);
                $repLast = $this->firstWord($repProfile?->last_name);
                $repFull = trim((string) $relation->user->name);

                return $this->resolveShortName($repFirst, $repLast, $repFull);
            }
        }

        $booking = $session->appointmentBooking;
        if (
            $booking !== null
            && $booking->booked_by_user_id !== null
            && (int) $booking->booked_by_user_id !== (int) $session->patient_user_id
            && $booking->bookedBy !== null
        ) {
            $bookedByProfile = $booking->bookedBy->usersProfile?->first();
            $repFirst = $this->firstWord($bookedByProfile?->first_name);
            $repLast = $this->firstWord($bookedByProfile?->last_name);
            $repFull = trim((string) $booking->bookedBy->name);

            return $this->resolveShortName($repFirst, $repLast, $repFull);
        }

        return null;
    }

    protected function firstWord(?string $value): string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return '';
        }

        $parts = preg_split('/\s+/u', $trimmed) ?: [];

        return $parts[0] ?? '';
    }

    protected function resolveShortName(string $firstName, string $lastName, string $fullName): string
    {
        $combined = trim("{$firstName} {$lastName}");
        if ($combined !== '') {
            return $combined;
        }

        $parts = preg_split('/\s+/u', trim($fullName)) ?: [];
        $short = trim(implode(' ', array_slice($parts, 0, 2)));

        return $short !== '' ? $short : 'Paciente';
    }

    protected function resolveInitials(string $name): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: []));
        if ($parts === []) {
            return 'P';
        }

        $first = mb_strtoupper(mb_substr($parts[0], 0, 1));
        $second = isset($parts[1]) ? mb_strtoupper(mb_substr($parts[1], 0, 1)) : '';

        return $first.$second;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function serializeAttachments(TelemedicineSession $session): array
    {
        $session->loadMissing('appointmentBooking');
        $booking = $session->appointmentBooking;

        if ($booking === null) {
            return [];
        }

        return array_values(
            $this->documentsService
                ->listForBooking($booking)
                ->map(function (PatientDocument $document) use ($session): array {
                    $mimeType = $this->resolveResponseMimeType($document);

                    return [
                        'id' => (int) $document->id,
                        'description' => (string) $document->description,
                        'original_name' => (string) $document->original_name,
                        'mime_type' => $mimeType,
                        'file_kind' => str_starts_with($mimeType, 'image/') ? 'image' : 'pdf',
                        'size_bytes' => (int) $document->size_bytes,
                        'size_formatted' => $this->documentsService->formatBytes((int) $document->size_bytes),
                        'document_date' => $document->document_date?->format('Y-m-d'),
                        'uploaded_at' => $document->created_at?->format('h:i A'),
                        'preview_url' => route('telemedicine.documents.preview', [
                            'telemedicineSession' => $session->id,
                            'document' => $document->id,
                        ], false),
                        'download_url' => route('telemedicine.documents.download', [
                            'telemedicineSession' => $session->id,
                            'document' => $document->id,
                        ], false),
                    ];
                })
                ->all(),
        );
    }

    protected function resolveResponseMimeType(PatientDocument $document): string
    {
        $mime = strtolower(trim((string) $document->mime_type));

        return match ($mime) {
            'image/jpeg', 'image/jpg' => 'image/jpeg',
            'image/png' => 'image/png',
            default => 'application/pdf',
        };
    }

    protected function resolveSafeFilename(string $filename, string $mimeType): string
    {
        $defaultExt = match ($mimeType) {
            'image/jpeg' => '.jpg',
            'image/png' => '.png',
            default => '.pdf',
        };

        $sanitized = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename(trim($filename))) ?: 'estudio'.$defaultExt;
        $lower = strtolower($sanitized);
        $validExtensions = match ($mimeType) {
            'image/jpeg' => ['.jpg', '.jpeg'],
            'image/png' => ['.png'],
            default => ['.pdf'],
        };

        $hasValidExtension = false;
        foreach ($validExtensions as $ext) {
            if (str_ends_with($lower, $ext)) {
                $hasValidExtension = true;
                break;
            }
        }

        return $hasValidExtension ? $sanitized : $sanitized.$defaultExt;
    }
}
