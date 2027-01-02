<?php

declare(strict_types=1);

namespace App\Http\Controllers\DoctorDashboard;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\DoctorDashboardServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\DoctorDashboard\CancelDoctorBookingRequest;
use App\Http\Requests\DoctorDashboard\DoctorRescheduleAvailabilityRequest;
use App\Http\Requests\DoctorDashboard\RescheduleDoctorBookingRequest;
use App\Http\Requests\DoctorDashboard\UpdateDoctorBookingStatusRequest;
use App\Models\AppointmentBooking;
use App\Models\Role;
use App\Models\User;
use App\Services\DoctorDashboard\DoctorClinicalIssuedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorDashboardController extends Controller
{
    public function __construct(
        protected DoctorDashboardServiceInterface $doctorDashboard,
        protected AppointmentBookingAuditServiceInterface $bookingAudit,
        protected DoctorClinicalIssuedService $issuedService,
    ) {}

    private function authorizeOrAuditDenied(Request $request, AppointmentBooking $booking, string $action): void
    {
        if (! Gate::allows('viewDoctorDashboard')) {
            /** @var User|null $user */
            $user = $request->user();
            $this->bookingAudit->recordDeniedAccess(
                booking: $booking,
                actor: $user,
                action: $action,
                reason: 'Rol sin permiso para Dashboard Doctores.',
                source: 'doctor_dashboard',
            );

            Gate::authorize('viewDoctorDashboard');
        }
    }

    public function index(Request $request): RedirectResponse
    {
        Gate::authorize('viewDoctorDashboard');

        /** @var User $user */
        $user = $request->user();
        $activeRoleSlug = strtolower(trim((string) ($user->activeRole?->slug ?? $user->primaryRole()?->slug ?? '')));
        $targetRoleSlug = in_array($activeRoleSlug, ['doctor', Role::SUPERUSER_SLUG], true)
            ? 'doctor'
            : ($activeRoleSlug !== '' ? $activeRoleSlug : 'doctor');

        $target = route('role.dashboard', ['role' => $targetRoleSlug], false);
        $queryString = $request->getQueryString();

        if ($queryString !== null && $queryString !== '') {
            $target .= '?'.$queryString;
        }

        return redirect()->to($target, 302);
    }

    public function prescriptions(Request $request): Response
    {
        Gate::authorize('viewDoctorDashboard');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'origin' => ['nullable', 'string', 'in:all,hce,telemedicine'],
            'status' => ['nullable', 'string', 'max:40'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return Inertia::render(
            'doctor_dashboard/Prescriptions',
            $this->issuedService->listPrescriptions($user, $validated),
        );
    }

    public function labOrders(Request $request): Response
    {
        Gate::authorize('viewDoctorDashboard');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'origin' => ['nullable', 'string', 'in:all,hce,telemedicine'],
            'status' => ['nullable', 'string', 'max:40'],
            'order_type' => ['nullable', 'string', 'max:40'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return Inertia::render(
            'doctor_dashboard/LabOrders',
            $this->issuedService->listLabOrders($user, $validated),
        );
    }

    public function updateStatus(
        UpdateDoctorBookingStatusRequest $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'doctor_update_status');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $targetStatus = AppointmentBookingStatus::resolve((string) $validated['status']);
        $notes = isset($validated['notes']) && is_string($validated['notes'])
            ? $validated['notes']
            : null;

        $this->doctorDashboard->updateBookingStatus($booking, $user, $targetStatus, $notes);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Estado actualizado',
            'message' => "La cita pasó a estado «{$targetStatus->label()}».",
        ]);
    }

    public function openVideoRoom(
        Request $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'open_video_room');

        /** @var User $user */
        $user = $request->user();
        $session = $this->doctorDashboard->openVideoRoom($booking, $user);

        return redirect()->to(route('telemedicine.index', [
            'session' => $session->id,
        ], false));
    }

    public function openConsultation(
        Request $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'open_consultation');

        /** @var User $user */
        $user = $request->user();
        $updated = $this->doctorDashboard->openConsultation($booking, $user);

        return redirect()->to(route('medical-consultation.index', [
            'booking' => $updated->id,
        ], false));
    }

    public function showDetails(
        Request $request,
        AppointmentBooking $booking,
    ): JsonResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'details_viewed');

        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->doctorDashboard->getBookingDetails($booking, $user),
        );
    }

    public function cancel(
        CancelDoctorBookingRequest $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'cancel');

        /** @var User $user */
        $user = $request->user();
        $reason = (string) $request->validated('reason');

        $this->doctorDashboard->cancelBooking($booking, $user, $reason);

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Cita cancelada',
            'message' => 'La cancelación y su motivo fueron registrados con auditoría.',
        ]);
    }

    public function rescheduleOptions(
        Request $request,
        AppointmentBooking $booking,
    ): JsonResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'reschedule_options');

        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->doctorDashboard->getRescheduleOptions($booking, $user),
        );
    }

    public function rescheduleAvailability(
        DoctorRescheduleAvailabilityRequest $request,
        AppointmentBooking $booking,
    ): JsonResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'reschedule_availability');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        return response()->json(
            $this->doctorDashboard->getRescheduleAvailability(
                booking: $booking,
                actor: $user,
                ambulatoryId: (int) $validated['ambulatory_id'],
                doctorId: (int) $validated['doctor_id'],
                month: isset($validated['month']) && is_string($validated['month'])
                    ? $validated['month']
                    : null,
            ),
        );
    }

    public function reschedule(
        RescheduleDoctorBookingRequest $request,
        AppointmentBooking $booking,
    ): RedirectResponse {
        $this->authorizeOrAuditDenied($request, $booking, 'reschedule');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $this->doctorDashboard->rescheduleBooking(
            booking: $booking,
            actor: $user,
            ambulatoryId: (int) $validated['ambulatory_id'],
            doctorId: (int) $validated['doctor_id'],
            targetDate: (string) $validated['appointment_date'],
            targetSlotId: isset($validated['appointment_slot_id']) ? (int) $validated['appointment_slot_id'] : null,
            targetTime: isset($validated['appointment_time']) && is_string($validated['appointment_time'])
                ? $validated['appointment_time']
                : null,
        );

        return back()->with('flashToast', [
            'type' => 'success',
            'title' => 'Cita reprogramada',
            'message' => 'La cita fue movida al nuevo turno seleccionado y notificada.',
        ]);
    }
}
