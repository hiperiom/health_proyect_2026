<?php

declare(strict_types=1);

namespace App\Http\Controllers\AssistanceDirectory;

use App\Contracts\AssistanceDirectoryServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssistanceDirectory\FilterAssistanceDirectoryRequest;
use App\Http\Requests\AssistanceDirectory\ShowDoctorDailyTurnsRequest;
use App\Models\Doctor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssistanceDirectoryController extends Controller
{
    public function __construct(
        protected AssistanceDirectoryServiceInterface $service,
    ) {}

    public function index(FilterAssistanceDirectoryRequest $request): Response
    {
        Gate::authorize('viewAssistanceDirectory');

        /** @var User $user */
        $user = $request->user();
        $filters = $request->validated();

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $clinicToday = CarbonImmutable::now($clinicTimezone)->toDateString();
        $selectedDate = isset($filters['date']) && is_string($filters['date']) && $filters['date'] !== ''
            ? $filters['date']
            : $clinicToday;

        $requestedAmbulatoryId = isset($filters['ambulatory_id']) ? (int) $filters['ambulatory_id'] : null;
        $medicalSpecialtyId = isset($filters['medical_specialty_id']) ? (int) $filters['medical_specialty_id'] : null;
        $doctorId = isset($filters['doctor_id']) ? (int) $filters['doctor_id'] : null;
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        $agendaStatus = (string) ($filters['agenda_status'] ?? 'all');
        $perPage = (int) ($filters['per_page'] ?? 9);

        abort_if($doctorId !== null && $medicalSpecialtyId === null, 404);

        $branchContext = $this->service->resolveActorBranchContext($user, $requestedAmbulatoryId);

        abort_if($branchContext['forbiddenBranchRequested'], 403, 'Solo puedes consultar la sucursal activa asignada.');

        $branch = $branchContext['branch'];

        if ($branch === null) {
            return Inertia::render('assistance_directory/Index', [
                'directoryLevel' => 'no_branch',
                'branch' => null,
                'canSwitchBranch' => $branchContext['canSwitchBranch'],
                'availableBranches' => $branchContext['availableBranches'],
                'branchSelectionUrl' => route('branch.selection'),
                'specialties' => [],
                'selectedSpecialty' => null,
                'items' => null,
                'clinicToday' => $clinicToday,
                'selectedDate' => $selectedDate,
                'filters' => [
                    'ambulatory_id' => null,
                    'medical_specialty_id' => null,
                    'doctor_id' => null,
                    'date' => $selectedDate,
                    'search' => $search,
                    'agenda_status' => $agendaStatus,
                    'per_page' => $perPage,
                ],
            ]);
        }

        // Resolve parent specialty without search term so searching inside doctors never yields a false 404.
        $allSpecialties = $this->service->getSpecialtyOptions(
            $branch['health_center_id'],
            $branch['id'],
            $selectedDate,
            null,
        );

        $selectedSpecialty = $medicalSpecialtyId === null
            ? null
            : collect($allSpecialties)->firstWhere('id', $medicalSpecialtyId);

        abort_if($medicalSpecialtyId !== null && $selectedSpecialty === null, 404);

        $directoryLevel = $selectedSpecialty !== null ? 'doctors' : 'specialties';

        $specialties = ($directoryLevel === 'specialties' && $search !== '')
            ? $this->service->getSpecialtyOptions(
                $branch['health_center_id'],
                $branch['id'],
                $selectedDate,
                $search,
            )
            : $allSpecialties;

        $items = $directoryLevel !== 'doctors'
            ? null
            : $this->service->getDoctorsForSpecialty(
                $branch['health_center_id'],
                $branch['id'],
                (int) $selectedSpecialty['id'],
                $selectedDate,
                [
                    'search' => $search,
                    'agenda_status' => $agendaStatus,
                    'page' => $filters['page'] ?? 1,
                    'per_page' => $perPage,
                ],
            );

        return Inertia::render('assistance_directory/Index', [
            'directoryLevel' => $directoryLevel,
            'branch' => $branch,
            'canSwitchBranch' => $branchContext['canSwitchBranch'],
            'availableBranches' => $branchContext['availableBranches'],
            'branchSelectionUrl' => route('branch.selection'),
            'specialties' => $specialties,
            'selectedSpecialty' => $selectedSpecialty,
            'items' => $items,
            'clinicToday' => $clinicToday,
            'selectedDate' => $selectedDate,
            'filters' => [
                'ambulatory_id' => $branchContext['canSwitchBranch'] ? $branch['id'] : null,
                'medical_specialty_id' => $medicalSpecialtyId,
                'doctor_id' => $doctorId,
                'date' => $selectedDate,
                'search' => $search,
                'agenda_status' => $agendaStatus,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function doctorTurns(ShowDoctorDailyTurnsRequest $request, Doctor $doctor): JsonResponse
    {
        Gate::authorize('viewAssistanceDirectory');

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $clinicToday = CarbonImmutable::now($clinicTimezone)->toDateString();
        $selectedDate = isset($validated['date']) && is_string($validated['date']) && $validated['date'] !== ''
            ? $validated['date']
            : $clinicToday;

        $requestedAmbulatoryId = isset($validated['ambulatory_id']) ? (int) $validated['ambulatory_id'] : null;
        $medicalSpecialtyId = (int) $validated['medical_specialty_id'];

        $branchContext = $this->service->resolveActorBranchContext($user, $requestedAmbulatoryId);

        abort_if($branchContext['forbiddenBranchRequested'], 403, 'Solo puedes consultar la sucursal activa asignada.');

        $branch = $branchContext['branch'];
        abort_if($branch === null, 404);

        $payload = $this->service->getDoctorDailyTurns(
            $branch['health_center_id'],
            $branch['id'],
            $medicalSpecialtyId,
            (int) $doctor->id,
            $selectedDate,
        );

        abort_if($payload === null, 404);

        return response()->json($payload);
    }
}
