<?php

namespace App\Http\Controllers\DoctorDirectory;

use App\Contracts\DoctorDirectoryServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\ScheduleShiftPreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\DoctorDirectory\FilterDoctorDirectoryRequest;
use App\Http\Resources\Doctor\DoctorResource;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorDirectoryController extends Controller
{
    public function __construct(
        protected DoctorDirectoryServiceInterface $service,
        protected SystemParameterServiceInterface $systemParameters,
    ) {}

    public function index(FilterDoctorDirectoryRequest $request): Response
    {
        Gate::authorize('viewDoctorDirectory');

        $filters = $request->validated();

        $healthCenterId = isset($filters['health_center_id'])
            ? (int) $filters['health_center_id']
            : null;
        $ambulatoryId = isset($filters['ambulatory_id'])
            ? (int) $filters['ambulatory_id']
            : null;
        $medicalSpecialtyId = isset($filters['medical_specialty_id'])
            ? (int) $filters['medical_specialty_id']
            : null;
        $doctorId = isset($filters['doctor_id'])
            ? (int) $filters['doctor_id']
            : null;
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        $availability = (string) ($filters['availability'] ?? 'all');
        $shift = (string) ($filters['shift'] ?? 'all');
        $enabledModalities = $this->systemParameters->getEnabledAppointmentModalities();
        $modality = (string) ($filters['modality'] ?? 'all');
        if ($modality !== 'all' && ! in_array($modality, $enabledModalities, true)) {
            $modality = 'all';
        }
        $minRating = isset($filters['min_rating']) ? (float) $filters['min_rating'] : 0;

        abort_if($ambulatoryId !== null && $healthCenterId === null, 404);
        abort_if($medicalSpecialtyId !== null && $ambulatoryId === null, 404);
        abort_if($doctorId !== null && $medicalSpecialtyId === null, 404);

        $user = $request->user();
        $user?->loadMissing('roles');
        $activeRole = $user !== null ? ($user->activeRole ?? $user->primaryRole()) : null;
        $routeRoleSlug = strtolower(trim((string) $request->attributes->get('route_role_slug', '')));
        $isPatientRole = $activeRole?->slug === 'paciente' || $routeRoleSlug === 'paciente';

        // Always resolve parent breadcrumbs without the active search term so
        // searching inside sublevels never triggers a false 404 on parent nodes.
        $allHealthCenters = $this->service->getHealthCenterOptions(null);
        $autoSkippedCenters = $isPatientRole && count($allHealthCenters) === 1;

        if ($isPatientRole && $healthCenterId === null && $search === '' && count($allHealthCenters) === 1) {
            $healthCenterId = (int) $allHealthCenters[0]['id'];
        }

        $selectedHealthCenter = $healthCenterId === null
            ? null
            : collect($allHealthCenters)->firstWhere('id', $healthCenterId);

        abort_if($healthCenterId !== null && $selectedHealthCenter === null, 404);

        $allBranches = $healthCenterId === null
            ? []
            : $this->service->getBranchOptions($healthCenterId, null);
        $autoSkippedBranches = $isPatientRole && $healthCenterId !== null && count($allBranches) === 1;

        if ($isPatientRole && $healthCenterId !== null && $ambulatoryId === null && $search === '' && count($allBranches) === 1) {
            $ambulatoryId = (int) $allBranches[0]['id'];
        }

        $selectedBranch = $ambulatoryId === null
            ? null
            : collect($allBranches)->firstWhere('id', $ambulatoryId);

        abort_if($ambulatoryId !== null && $selectedBranch === null, 404);

        $allSpecialties = ($healthCenterId === null || $ambulatoryId === null)
            ? []
            : $this->service->getSpecialtyOptions($healthCenterId, $ambulatoryId, null);
        $autoSkippedSpecialties = $isPatientRole && $ambulatoryId !== null && count($allSpecialties) === 1;

        if ($isPatientRole && $healthCenterId !== null && $ambulatoryId !== null && $medicalSpecialtyId === null && $search === '' && count($allSpecialties) === 1) {
            $medicalSpecialtyId = (int) $allSpecialties[0]['id'];
        }

        $selectedSpecialty = $medicalSpecialtyId === null
            ? null
            : collect($allSpecialties)->firstWhere('id', $medicalSpecialtyId);

        abort_if($medicalSpecialtyId !== null && $selectedSpecialty === null, 404);

        $directoryLevel = $medicalSpecialtyId !== null
            ? 'doctors'
            : ($ambulatoryId !== null ? 'specialties' : ($healthCenterId !== null ? 'branches' : 'centers'));

        $healthCenters = ($directoryLevel === 'centers' && $search !== '')
            ? $this->service->getHealthCenterOptions($search)
            : $allHealthCenters;

        $branches = ($directoryLevel === 'branches' && $search !== '')
            ? $this->service->getBranchOptions((int) $healthCenterId, $search)
            : $allBranches;

        $specialties = ($directoryLevel === 'specialties' && $search !== '')
            ? $this->service->getSpecialtyOptions((int) $healthCenterId, (int) $ambulatoryId, $search)
            : $allSpecialties;

        $items = $directoryLevel !== 'doctors'
            ? null
            : $this->service->getList([
                ...$filters,
                'health_center_id' => $healthCenterId,
                'ambulatory_id' => $ambulatoryId,
                'medical_specialty_id' => $medicalSpecialtyId,
                'search' => $search,
                'availability' => $isPatientRole ? 'available' : $availability,
                'shift' => $shift,
                'modality' => $modality,
                'min_rating' => $minRating,
            ])->through(fn (Doctor $doctor): array => (new DoctorResource($doctor))->resolve());

        return Inertia::render('doctor_directory/Index', [
            'directoryLevel' => $directoryLevel,
            'isPatientView' => $isPatientRole,
            'items' => $items,
            'healthCenters' => $healthCenters,
            'branches' => $branches,
            'specialties' => $specialties,
            'selectedHealthCenter' => $selectedHealthCenter,
            'selectedBranch' => $selectedBranch,
            'selectedSpecialty' => $selectedSpecialty,
            'autoSkippedLevels' => [
                'centers' => $autoSkippedCenters,
                'branches' => $autoSkippedBranches,
                'specialties' => $autoSkippedSpecialties,
            ],
            'filters' => [
                'health_center_id' => $healthCenterId,
                'ambulatory_id' => $ambulatoryId,
                'medical_specialty_id' => $medicalSpecialtyId,
                'doctor_id' => $doctorId,
                'search' => $search,
                'availability' => $isPatientRole ? 'all' : $availability,
                'shift' => $shift,
                'modality' => $modality,
                'min_rating' => $minRating,
                'per_page' => (int) ($filters['per_page'] ?? 9),
            ],
            'filterOptions' => [
                'shifts' => ScheduleShiftPreset::options(),
                'modalities' => $this->systemParameters->getEnabledAppointmentModalityOptions(),
            ],
            'canCreateAppointment' => Gate::allows('create', AppointmentBooking::class),
        ]);
    }
}
