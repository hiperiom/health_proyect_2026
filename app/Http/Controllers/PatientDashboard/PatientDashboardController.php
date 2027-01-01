<?php

namespace App\Http\Controllers\PatientDashboard;

use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\PatientDashboardQueryServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientDashboard\CancelAppointmentRequest;
use App\Http\Requests\PatientDashboard\RescheduleAppointmentRequest;
use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientDashboardController extends Controller
{
    public function __construct(
        private readonly PatientDashboardQueryServiceInterface $dashboardQueryService,
        private readonly PatientRelativeServiceInterface $relativeService,
        private readonly AppointmentLifecycleServiceInterface $lifecycleService,
        private readonly TelemedicineServiceInterface $telemedicineService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User|null $user */
        $user = $request->user();

        $dashboardData = $user !== null
            ? $this->dashboardQueryService->getPatientDashboardData($user)
            : [
                'documentsCount' => 0,
                'relativesCount' => 0,
                'relativesSummary' => [
                    'total' => 0,
                    'hasFather' => false,
                    'hasMother' => false,
                    'childrenCount' => 0,
                ],
                'eligibleBeneficiaries' => [],
                'bookingPenalty' => [
                    'isPenalized' => false,
                    'penaltyUntil' => null,
                    'penaltyUntilFormatted' => null,
                ],
                'appointments' => [],
                'promotions' => [],
            ];

        return Inertia::render('patient_dashboard/Index', [
            'initialView' => $request->query('view') === 'completed' ? 'completed' : 'active',
            'documentsCount' => $dashboardData['documentsCount'],
            'relativesCount' => $dashboardData['relativesCount'],
            'relativesSummary' => $dashboardData['relativesSummary'],
            'eligibleBeneficiaries' => $dashboardData['eligibleBeneficiaries'],
            'bookingPenalty' => $dashboardData['bookingPenalty'],
            'appointments' => $dashboardData['appointments'],
            'promotions' => $dashboardData['promotions'],
        ]);
    }

    public function rescheduleOptions(Request $request, AppointmentBooking $booking): JsonResponse
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User $user */
        $user = $request->user();

        abort_unless(
            $this->relativeService->canManageBeneficiary($user, (int) $booking->patient_user_id),
            403,
        );

        $rawMonth = $request->query('month');
        $normalizedMonth = (is_string($rawMonth) && preg_match('/^\d{4}-\d{2}$/', $rawMonth) === 1)
            ? $rawMonth
            : null;

        return response()->json(
            $this->lifecycleService->getRescheduleOptions($booking, $normalizedMonth),
        );
    }

    public function reschedule(RescheduleAppointmentRequest $request, AppointmentBooking $booking): RedirectResponse
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User $user */
        $user = $request->user();

        abort_unless(
            $this->relativeService->canManageBeneficiary($user, (int) $booking->patient_user_id),
            403,
        );

        $validated = $request->validated();

        $updated = $this->lifecycleService->rescheduleBooking(
            booking: $booking,
            actor: $user,
            targetDate: (string) $validated['appointment_date'],
            targetSlotId: isset($validated['appointment_slot_id']) ? (int) $validated['appointment_slot_id'] : null,
            enforce24HourWindow: true,
        );

        $dateLabel = $updated->appointment_date?->translatedFormat('d M Y');
        $message = $updated->appointment_modality === AppointmentModality::Video
            ? "La cita {$updated->code} se movió al {$dateLabel}. Tu sala de videoconsulta fue actualizada al nuevo horario."
            : "La cita {$updated->code} se movió al {$dateLabel}. La atención es por orden de llegada el día de la cita.";

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Cita reprogramada',
            'message' => $message,
        ]);

        return back();
    }

    public function joinVideoRoom(Request $request, AppointmentBooking $booking): RedirectResponse
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User $user */
        $user = $request->user();

        abort_unless(
            $this->relativeService->canManageBeneficiary($user, (int) $booking->patient_user_id),
            403,
        );

        abort_unless($booking->appointment_modality === AppointmentModality::Video, 404);

        if (! $booking->isVideoRoomJoinable()) {
            $statusEnum = $booking->statusEnum();
            $message = $statusEnum === AppointmentBookingStatus::PendingConfirmation
                ? 'Tu videoconsulta aún está pendiente de confirmación. Podrás entrar a la sala en cuanto sea confirmada.'
                : 'Esta videoconsulta no se encuentra disponible para ingresar a la sala.';

            Inertia::flash('toast', [
                'type' => 'warning',
                'title' => 'Sala aún no disponible',
                'message' => $message,
            ]);

            return to_route('patient-dashboard.index');
        }

        $session = $this->telemedicineService->ensureJoinableSessionForBooking($booking);

        return redirect()->to(route('telemedicine.guest.join', [
            'inviteToken' => $session->ensureInviteToken(),
        ], false));
    }

    public function cancel(CancelAppointmentRequest $request, AppointmentBooking $booking): RedirectResponse
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User $user */
        $user = $request->user();

        abort_unless(
            $this->relativeService->canManageBeneficiary($user, (int) $booking->patient_user_id),
            403,
        );

        $validated = $request->validated();

        $cancelled = $this->lifecycleService->cancelBooking(
            booking: $booking,
            actor: $user,
            reason: (string) ($validated['cancellation_reason'] ?? 'Cancelada por el paciente o representante.'),
            enforce24HourWindow: true,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Cita cancelada',
            'message' => "La cita {$cancelled->code} fue cancelada correctamente y el cupo fue liberado.",
        ]);

        return back();
    }
}
