<?php

namespace App\Http\Controllers\PatientRegistration;

use App\Contracts\PatientRegistrationServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientRegistration\CheckPatientDniRequest;
use App\Http\Requests\PatientRegistration\CheckPatientEmailRequest;
use App\Http\Requests\PatientRegistration\StorePatientRegistrationRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientRegistrationController extends Controller
{
    public function __construct(
        protected PatientRegistrationServiceInterface $registrationService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewPatientRegistration');

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('patient_registration/Index', [
            ...$this->registrationService->getFormData($actor),
            'canCreate' => Gate::forUser($actor)->allows('createPatientRegistration'),
        ]);
    }

    public function store(StorePatientRegistrationRequest $request): RedirectResponse
    {
        Gate::authorize('createPatientRegistration');

        /** @var User $actor */
        $actor = $request->user();
        $patient = $this->registrationService->registerPatient($request->validated(), $actor, requireCompleteProfile: true);
        $profile = $patient->usersProfile->first();
        $dniFormatted = $profile !== null && $profile->dni !== null && $profile->dni !== ''
            ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Paciente registrado',
            'message' => 'Se creó la ficha y se envió el enlace para establecer su contraseña a '.$patient->email.'.',
        ]);

        Inertia::flash('registeredPatient', [
            'id' => $patient->id,
            'fullName' => $patient->name,
            'email' => (string) ($patient->email ?? ''),
            'dniFormatted' => $dniFormatted,
            'phoneMobile' => (string) ($profile !== null ? $profile->phone_mobile : ''),
            'passwordResetSent' => true,
        ]);

        return to_route('patient-registration.index');
    }

    public function checkEmail(CheckPatientEmailRequest $request): JsonResponse
    {
        return response()->json([
            'exists' => $this->registrationService->emailExists((string) $request->validated('email')),
        ]);
    }

    public function checkDni(CheckPatientDniRequest $request): JsonResponse
    {
        return response()->json([
            'exists' => $this->registrationService->dniExists((string) $request->validated('dni')),
        ]);
    }
}
