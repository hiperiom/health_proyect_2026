<?php

namespace App\Http\Controllers\DoctorDirectory;

use App\Contracts\DoctorDirectoryServiceInterface;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Http\Controllers\Controller;
use App\Http\Resources\Doctor\DoctorResource;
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

        $items = $this->service->getList($request->query())
            ->through(fn (Doctor $doctor): array => (new DoctorResource($doctor))->resolve());

        return Inertia::render('doctor_directory/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'specialty_id', 'availability', 'state_id', 'per_page']),
            'availableSpecialties' => fn (): array => $this->service->getSpecialtyOptions(),
            'availableStates' => fn (): array => $this->service->getStateOptions(),
            'availableNacionalities' => fn (): array => collect(Nacionality::cases())
                ->map(fn (Nacionality $nacionality): array => [
                    'value' => $nacionality->value,
                    'label' => $nacionality->label(),
                ])
                ->all(),
            'availableGenders' => fn (): array => collect(Gender::cases())
                ->map(fn (Gender $gender): array => [
                    'value' => $gender->value,
                    'label' => $gender->label(),
                ])
                ->all(),
        ]);
    }
}
