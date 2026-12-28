<?php

declare(strict_types=1);

namespace App\Http\Controllers\AssistanceDashboard;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\AssistanceDashboardServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssistanceDashboard\AssistanceDashboardIndexRequest;
use App\Http\Requests\AssistanceDashboard\CancelAssistanceBookingRequest;
use App\Http\Requests\AssistanceDashboard\RescheduleAssistanceBookingRequest;
use App\Http\Requests\AssistanceDashboard\RescheduleAvailabilityRequest;
use App\Http\Requests\AssistanceDashboard\ToggleCheckInRequest;
use App\Http\Requests\AssistanceDashboard\UpdateArrivalOrderRequest;
use App\Models\AppointmentBooking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssistanceDashboardController extends Controller
{
    public function __construct(
        protected AssistanceDashboardServiceInterface $assistanceDashboard,
        protected AppointmentBookingAuditServiceInterface $bookingAudit,
    ) {}

    private function authorizeOrAuditDenied(Request $request, AppointmentBooking $booking, string $action): void
    {
        if (! Gate::allows('viewAssistanceDashboard')) {
            /** @var User|null $user */
            $user = $request->user();
            $this->bookingAudit->recordDeniedAccess(
                booking: $booking,
                actor: $user,
                action: $action,
                reason: 'Rol sin permiso para Dashboard Personal Asistencial.',
                source: 'assistance_dashboard',
            );

            Gate::authorize('viewAssistanceDashboard');
        }
    }

    public function index(AssistanceDashboardIndexRequest $request): Response
    {
        Gate::authorize('viewAssistanceDashboard');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $date = isset($validated['date']) && is_string($validated['date'])
            ? $validated['date']
            : CarbonImmutable::now($clinicTimezone)->toDateString();
        $stage = isset($validated['stage']) && is_string($validated['stage'])
            ? $validated['stage']
            : null;

        return Inertia::render(
            'assistance_dashboard/Index',
            $this->assistanceDashboard->getDashboardPayload($user, $date, $stage),
        );
    }

    public function arriveAndAssignTurn(
        Request $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'arrive_and_assign_turn');

        /** @var User $user */
        $user = $request->user();
        $updated = $this->assistanceDashboard->arriveAndAssignTurn($booking, $user);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Llegada y turno registrados',
            'message' => "Turno #{$updated->arrival_order} asignado correctamente.",
        ]);
    }

    public function updateArrivalOrder(
        UpdateArrivalOrderRequest $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'update_arrival_order');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $arrivalOrder = array_key_exists('arrival_order', $validated) && $validated['arrival_order'] !== null
            ? (int) $validated['arrival_order']
            : null;

        $this->assistanceDashboard->updateArrivalOrder($booking, $user, $arrivalOrder);

        $message = $arrivalOrder !== null
            ? "Turno #{$arrivalOrder} asignado correctamente."
            : 'Turno liberado y devuelto al pool.';

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Turno actualizado',
            'message' => $message,
        ]);
    }

    public function toggleCheckIn(
        ToggleCheckInRequest $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'toggle_check_in');

        /** @var User $user */
        $user = $request->user();
        $checkedIn = (bool) $request->validated('checked_in');

        $this->assistanceDashboard->toggleCheckIn($booking, $user, $checkedIn);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => $checkedIn ? 'Paciente chequeado' : 'Chequeo revertido',
            'message' => $checkedIn
                ? 'La cita quedó marcada como Chequeada y habilitada para pasar a Preconsulta.'
                : 'La cita volvió al estado Por Chequear.',
        ]);
    }

    public function confirm(
        Request $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'confirm');

        /** @var User $user */
        $user = $request->user();
        $this->assistanceDashboard->confirmBooking($booking, $user);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Cita confirmada',
            'message' => 'Se confirmó la cita y se registró el evento de notificación.',
        ]);
    }

    public function sendToPreconsultation(
        Request $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'send_to_preconsultation');

        /** @var User $user */
        $user = $request->user();
        $this->assistanceDashboard->sendToPreconsultation($booking, $user);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Enviada a preconsulta',
            'message' => 'La cita fue transferida a la cola de Enfermería.',
        ]);
    }

    public function callPatient(
        Request $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'call_patient');

        /** @var User $user */
        $user = $request->user();
        $updated = $this->assistanceDashboard->callPatient($booking, $user);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Paciente llamado',
            'message' => "Llamado #{$updated->call_count} registrado para el turno #{$updated->arrival_order}.",
        ]);
    }

    public function markDeferred(
        Request $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'mark_deferred');

        /** @var User $user */
        $user = $request->user();
        $updated = $this->assistanceDashboard->markDeferred($booking, $user);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Paciente rezagado',
            'message' => "El paciente pasó al final de la cola con el turno #{$updated->arrival_order}.",
        ]);
    }

    public function cancel(
        CancelAssistanceBookingRequest $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'cancel');

        /** @var User $user */
        $user = $request->user();
        $reason = (string) $request->validated('reason');

        $this->assistanceDashboard->cancelBooking($booking, $user, $reason);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Cita cancelada',
            'message' => 'La cancelación y su motivo fueron registrados con auditoría.',
        ]);
    }

    public function showDetails(
        Request $request,
        AppointmentBooking $booking,
    ): JsonResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'details_viewed');

        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->assistanceDashboard->getBookingDetails($booking, $user),
        );
    }

    public function rescheduleOptions(
        Request $request,
        AppointmentBooking $booking,
    ): JsonResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'reschedule_options');

        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->assistanceDashboard->getRescheduleOptions($booking, $user),
        );
    }

    public function rescheduleAvailability(
        RescheduleAvailabilityRequest $request,
        AppointmentBooking $booking,
    ): JsonResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'reschedule_availability');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        return response()->json(
            $this->assistanceDashboard->getRescheduleAvailability(
                booking: $booking,
                actor: $user,
                ambulatoryId: (int) $validated['ambulatory_id'],
                doctorId: (int) $validated['doctor_id'],
                month: isset($validated['month']) && is_string($validated['month']) ? $validated['month'] : null,
            ),
        );
    }

    public function reschedule(
        RescheduleAssistanceBookingRequest $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'reschedule');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $this->assistanceDashboard->rescheduleBooking(
            booking: $booking,
            actor: $user,
            ambulatoryId: (int) $validated['ambulatory_id'],
            doctorId: (int) $validated['doctor_id'],
            targetDate: (string) $validated['appointment_date'],
            targetSlotId: isset($validated['appointment_slot_id']) ? (int) $validated['appointment_slot_id'] : null,
            targetTime: isset($validated['appointment_time']) && is_string($validated['appointment_time']) ? $validated['appointment_time'] : null,
        );

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Cita reprogramada',
            'message' => 'La cita se reprogramó manteniendo el centro de salud y la especialidad.',
        ]);
    }
}
