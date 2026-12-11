<?php

namespace App\Http\Controllers\DoctorDirectory;

use App\Contracts\DoctorDirectoryServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Resources\Doctor\DoctorResource;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorDirectoryController extends Controller
{
    public function __construct(
        protected DoctorDirectoryServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewDoctorDirectory');

        $filters = $request->validate([
            'health_center_id' => ['nullable', 'integer', 'min:1'],
            'ambulatory_id' => ['nullable', 'integer', 'min:1'],
            'doctor_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:9,12,24,48'],
        ]);

        $healthCenterId = isset($filters['health_center_id'])
            ? (int) $filters['health_center_id']
            : null;
        $ambulatoryId = isset($filters['ambulatory_id'])
            ? (int) $filters['ambulatory_id']
            : null;
        $doctorId = isset($filters['doctor_id'])
            ? (int) $filters['doctor_id']
            : null;
        $healthCenters = $this->service->getHealthCenterOptions();
        $selectedHealthCenter = $healthCenterId === null
            ? null
            : collect($healthCenters)->firstWhere('id', $healthCenterId);

        abort_if($healthCenterId !== null && $selectedHealthCenter === null, 404);
        abort_if($ambulatoryId !== null && $healthCenterId === null, 404);
        abort_if($doctorId !== null && $ambulatoryId === null, 404);

        $branches = $healthCenterId === null
            ? []
            : $this->service->getBranchOptions($healthCenterId);
        $selectedBranch = $ambulatoryId === null
            ? null
            : collect($branches)->firstWhere('id', $ambulatoryId);

        abort_if($ambulatoryId !== null && $selectedBranch === null, 404);

        $items = $ambulatoryId === null
            ? null
            : $this->service->getList([
                ...$filters,
                'health_center_id' => $healthCenterId,
                'ambulatory_id' => $ambulatoryId,
            ])->through(fn (Doctor $doctor): array => (new DoctorResource($doctor))->resolve());

        return Inertia::render('doctor_directory/Index', [
            'directoryLevel' => $doctorId !== null
                ? 'doctor'
                : ($ambulatoryId !== null ? 'doctors' : ($healthCenterId !== null ? 'branches' : 'centers')),
            'items' => $items,
            'healthCenters' => $healthCenters,
            'branches' => $branches,
            'selectedHealthCenter' => $selectedHealthCenter,
            'selectedBranch' => $selectedBranch,
            'filters' => [
                'health_center_id' => $healthCenterId,
                'ambulatory_id' => $ambulatoryId,
                'doctor_id' => $doctorId,
                'search' => $filters['search'] ?? '',
                'per_page' => (int) ($filters['per_page'] ?? 9),
            ],
            'canCreateAppointment' => Gate::allows('create', AppointmentBooking::class),
        ]);
    }
}
