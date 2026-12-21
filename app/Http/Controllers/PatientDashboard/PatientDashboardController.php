<?php

namespace App\Http\Controllers\PatientDashboard;

use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\PatientDashboardQueryServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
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

        return response()->json(
            $this->lifecycleService->getRescheduleOptions($booking),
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

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Cita reprogramada',
            'message' => "La cita {$updated->code} se movió al {$updated->appointment_date?->translatedFormat('d M Y')} (Turno #{$updated->queue_number}).",
        ]);

        return back();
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
