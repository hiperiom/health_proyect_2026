<?php

namespace App\Http\Controllers\NewAppointment;

use App\Contracts\AppointmentBookingRegistrationServiceInterface;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\PatientDocumentServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\RoleRedirectResolverInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Http\Controllers\Controller;
use App\Http\Requests\NewAppointment\StoreAppointmentBookingRequest;
use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NewAppointmentController extends Controller
{
    public function __construct(
        protected AppointmentBookingRegistrationServiceInterface $registrationService,
        protected RoleRedirectResolverInterface $roleRedirect,
        protected SystemParameterServiceInterface $systemParameters,
        protected PatientDocumentServiceInterface $patientDocuments,
        protected PatientRelativeServiceInterface $relativeService,
        protected AppointmentLifecycleServiceInterface $lifecycleService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AppointmentBooking::class);

        $selection = $request->validate([
            'health_center_id' => ['nullable', 'integer', 'min:1'],
            'ambulatory_id' => ['nullable', 'integer', 'min:1'],
            'medical_specialty_id' => ['nullable', 'integer', 'min:1'],
            'doctor_id' => ['nullable', 'integer', 'min:1'],
            'appointment_type' => ['nullable', 'string', Rule::in(AppointmentModality::values())],
            'appointment_modality' => ['nullable', 'string', Rule::in(AppointmentModality::values())],
            'beneficiary_user_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $requestedBeneficiaryId = isset($selection['beneficiary_user_id'])
            ? (int) $selection['beneficiary_user_id']
            : null;
        $beneficiary = $this->relativeService->resolveAuthorizedBeneficiary($user, $requestedBeneficiaryId);

        $initialModality = $selection['appointment_modality']
            ?? $selection['appointment_type']
            ?? AppointmentModality::InPerson->value;
        $catalog = $this->registrationService->getRegistrationCatalog($user, (string) $initialModality);

        $activeRole = $user->activeRole ?? $user->primaryRole();
        $canFreeStorageSpace = $activeRole?->slug === 'paciente';

        $eligibleBeneficiaries = $canFreeStorageSpace
            ? $this->relativeService->listEligibleBeneficiariesForBooking($user)
            : [];

        $beneficiaryOption = collect($eligibleBeneficiaries)->firstWhere('userId', $beneficiary->id);

        $activeSpecialtyBookings = [];
        $activeBookingsList = AppointmentBooking::query()
            ->where('patient_user_id', $beneficiary->id)
            ->whereNotNull('medical_specialty_id')
            ->whereIn('status', AppointmentBookingStatus::activeValues())
            ->get(['id', 'code', 'medical_specialty_id', 'appointment_date', 'status']);

        foreach ($activeBookingsList as $item) {
            if ($item->medical_specialty_id === null) {
                continue;
            }

            $activeSpecialtyBookings[(int) $item->medical_specialty_id] = [
                'bookingId' => (int) $item->id,
                'code' => (string) $item->code,
                'appointmentDate' => $item->appointment_date !== null
                    ? $item->appointment_date->translatedFormat('d M Y')
                    : null,
                'statusLabel' => $item->statusEnum()->label(),
            ];
        }

        return Inertia::render('new_appointment/Index', [
            ...$catalog,
            'availableModalities' => AppointmentModality::options(),
            'today' => now()->toDateString(),
            'canCreate' => $user->can('create', AppointmentBooking::class),
            'maxDocumentFileSizeMb' => $this->systemParameters->getAppointmentMaxFileSizeMb(),
            'existingDocuments' => $this->patientDocuments->listForPatientHistory($beneficiary),
            'storageQuota' => $this->patientDocuments->storageUsageForPatient($beneficiary),
            'canFreeStorageSpace' => $canFreeStorageSpace,
            'oldestDocuments' => $canFreeStorageSpace
                ? $this->patientDocuments->listOldestForPatient($beneficiary)
                : [],
            'freeStorageSpaceUrl' => $canFreeStorageSpace
                ? route('new-appointment.documents.free-space')
                : null,
            'beneficiary' => $beneficiaryOption ?? [
                'userId' => $beneficiary->id,
                'relativeId' => null,
                'isSelf' => (int) $beneficiary->id === (int) $user->id,
                'fullName' => $beneficiary->name,
                'initials' => mb_strtoupper(mb_substr(trim($beneficiary->name), 0, 2)),
                'relationshipType' => 'titular',
                'relationshipLabel' => 'Para mí (Titular)',
                'isMinor' => false,
                'age' => null,
                'formattedDni' => null,
                'managementMode' => 'self',
                'delegationReasonLabel' => null,
                'activeBookingsCount' => 0,
                'isPenalized' => false,
                'penaltyUntilFormatted' => null,
            ],
            'eligibleBeneficiaries' => $eligibleBeneficiaries,
            'activeSpecialtyBookings' => $activeSpecialtyBookings,
            'bookingPenalty' => $this->lifecycleService->isBeneficiaryPenalized($beneficiary),
            'autoConfirmAppointments' => $this->systemParameters->isAutoConfirmAppointmentsEnabled(),
            'initialSelection' => [
                'health_center_id' => isset($selection['health_center_id'])
                    ? (int) $selection['health_center_id']
                    : null,
                'ambulatory_id' => isset($selection['ambulatory_id'])
                    ? (int) $selection['ambulatory_id']
                    : null,
                'medical_specialty_id' => isset($selection['medical_specialty_id'])
                    ? (int) $selection['medical_specialty_id']
                    : null,
                'doctor_id' => isset($selection['doctor_id'])
                    ? (int) $selection['doctor_id']
                    : null,
                'appointment_modality' => (string) $initialModality,
            ],
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AppointmentBooking::class);

        $validated = $request->validate([
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'month' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'appointment_modality' => ['nullable', 'string', Rule::in(AppointmentModality::values())],
        ]);

        return response()->json(
            $this->registrationService->getDoctorAvailability(
                doctorId: (int) $validated['doctor_id'],
                specialtyId: isset($validated['medical_specialty_id'])
                    ? (int) $validated['medical_specialty_id']
                    : null,
                month: isset($validated['month']) ? (string) $validated['month'] : null,
                modality: isset($validated['appointment_modality'])
                    ? (string) $validated['appointment_modality']
                    : null,
            )
        );
    }

    public function store(StoreAppointmentBookingRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $examFiles = [];
        $rawExamInputs = $request->input('exams', []);
        $rawExamFiles = $request->file('exams', []);
        $indices = array_unique(array_merge(
            is_array($rawExamInputs) ? array_keys($rawExamInputs) : [],
            is_array($rawExamFiles) ? array_keys($rawExamFiles) : [],
        ));

        foreach ($indices as $index) {
            $examFiles[(int) $index] = $request->file("exams.{$index}.file");
        }

        $documentFiles = [];
        $rawDocumentInputs = $request->input('documents', []);
        $rawDocumentFiles = $request->file('documents', []);
        $documentIndices = array_unique(array_merge(
            is_array($rawDocumentInputs) ? array_keys($rawDocumentInputs) : [],
            is_array($rawDocumentFiles) ? array_keys($rawDocumentFiles) : [],
        ));

        foreach ($documentIndices as $index) {
            $documentFiles[(int) $index] = $request->file("documents.{$index}.file");
        }

        $booking = $this->registrationService->registerBooking(
            $user,
            $request->validated(),
            $examFiles,
            $documentFiles,
        );

        $turnText = $booking->queue_number !== null
            ? " · Turno #{$booking->queue_number} (orden de llegada)"
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => '¡Cita confirmada!',
            'message' => "Tu cita {$booking->code}{$turnText} fue agendada exitosamente.",
        ]);

        return $this->roleRedirect->redirectAfterProcess(
            user: $user,
            defaultRoute: 'new-appointment.index',
            roleOverrides: [
                'paciente' => 'patient-dashboard.index',
            ],
        );
    }

    public function previewDocument(Request $request, PatientDocument $document): StreamedResponse
    {
        Gate::authorize('viewAny', AppointmentBooking::class);

        /** @var User $user */
        $user = $request->user();

        abort_unless(
            $this->relativeService->canManageBeneficiary($user, (int) $document->patient_user_id),
            403,
        );

        $disk = $document->disk ?: 'local';

        abort_unless(
            $document->stored_path !== '' && Storage::disk($disk)->exists($document->stored_path),
            404,
            'El archivo PDF no se encuentra disponible.',
        );

        $safeName = $this->resolveSafePdfFilename($document->original_name);

        return Storage::disk($disk)->response($document->stored_path, $safeName, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function freeStorageSpace(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AppointmentBooking::class);

        /** @var User $user */
        $user = $request->user();
        $activeRole = $user->activeRole ?? $user->primaryRole();

        abort_unless(
            $activeRole?->slug === 'paciente',
            403,
            'Solo los pacientes pueden liberar espacio eliminando sus documentos antiguos.',
        );

        $validated = $request->validate([
            'document_ids' => ['required', 'array', 'min:1', 'max:50'],
            'document_ids.*' => ['required', 'integer', 'distinct'],
            'beneficiary_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $beneficiaryId = isset($validated['beneficiary_user_id'])
            ? (int) $validated['beneficiary_user_id']
            : null;
        $targetPatient = $this->relativeService->resolveAuthorizedBeneficiary($user, $beneficiaryId);

        $documentIds = array_values(array_map('intval', $validated['document_ids']));
        $result = $this->patientDocuments->deleteManyForPatient($targetPatient, $documentIds);

        return response()->json([
            ...$result,
            'storageQuota' => $this->patientDocuments->storageUsageForPatient($targetPatient),
            'existingDocuments' => $this->patientDocuments->listForPatientHistory($targetPatient),
            'oldestDocuments' => $this->patientDocuments->listOldestForPatient($targetPatient),
        ]);
    }

    private function resolveSafePdfFilename(string $filename): string
    {
        $sanitized = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename(trim($filename))) ?: 'informe-medico.pdf';

        if (! str_ends_with(strtolower($sanitized), '.pdf')) {
            $sanitized .= '.pdf';
        }

        return $sanitized;
    }
}
