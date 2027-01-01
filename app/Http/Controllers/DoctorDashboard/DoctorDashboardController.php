<?php

declare(strict_types=1);

namespace App\Http\Controllers\DoctorDashboard;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\DoctorDashboardServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\DoctorDashboard\DoctorDashboardIndexRequest;
use App\Http\Requests\DoctorDashboard\UpdateDoctorBookingStatusRequest;
use App\Models\AppointmentBooking;
use App\Models\User;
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

    public function index(DoctorDashboardIndexRequest $request): Response
    {
        Gate::authorize('viewDoctorDashboard');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $date = isset($validated['date']) && is_string($validated['date'])
            ? $validated['date']
            : null;

        return Inertia::render(
            'doctor_dashboard/Index',
            $this->doctorDashboard->getDashboardPayload($user, $date),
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
}
