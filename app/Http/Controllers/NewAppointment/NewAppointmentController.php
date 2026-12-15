<?php

namespace App\Http\Controllers\NewAppointment;

use App\Contracts\AppointmentBookingRegistrationServiceInterface;
use App\Contracts\RoleRedirectResolverInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentModality;
use App\Http\Controllers\Controller;
use App\Http\Requests\NewAppointment\StoreAppointmentBookingRequest;
use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NewAppointmentController extends Controller
{
    public function __construct(
        protected AppointmentBookingRegistrationServiceInterface $registrationService,
        protected RoleRedirectResolverInterface $roleRedirect,
        protected SystemParameterServiceInterface $systemParameters,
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
        ]);

        /** @var User $user */
        $user = $request->user();
        $initialModality = $selection['appointment_modality']
            ?? $selection['appointment_type']
            ?? AppointmentModality::InPerson->value;
        $catalog = $this->registrationService->getRegistrationCatalog($user, (string) $initialModality);

        return Inertia::render('new_appointment/Index', [
            ...$catalog,
            'availableModalities' => AppointmentModality::options(),
            'today' => now()->toDateString(),
            'canCreate' => $user->can('create', AppointmentBooking::class),
            'maxDocumentFileSizeMb' => $this->systemParameters->getAppointmentMaxFileSizeMb(),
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
}
