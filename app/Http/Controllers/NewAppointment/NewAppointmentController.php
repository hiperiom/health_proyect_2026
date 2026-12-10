<?php

namespace App\Http\Controllers\NewAppointment;

use App\Contracts\AppointmentBookingRegistrationServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\NewAppointment\StoreAppointmentBookingRequest;
use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NewAppointmentController extends Controller
{
    public function __construct(
        protected AppointmentBookingRegistrationServiceInterface $registrationService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AppointmentBooking::class);

        /** @var User $user */
        $user = $request->user();
        $catalog = $this->registrationService->getRegistrationCatalog($user);

        return Inertia::render('new_appointment/Index', [
            ...$catalog,
            'today' => now()->toDateString(),
            'canCreate' => $user->can('create', AppointmentBooking::class),
        ]);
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

        $booking = $this->registrationService->registerBooking(
            $user,
            $request->validated(),
            $examFiles,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => '¡Cita confirmada!',
            'message' => "Tu cita {$booking->code} fue agendada exitosamente.",
        ]);

        return to_route('new-appointment.index');
    }
}
