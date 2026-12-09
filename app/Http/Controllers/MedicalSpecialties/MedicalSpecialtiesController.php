<?php

namespace App\Http\Controllers\MedicalSpecialties;

use App\Contracts\MedicalSpecialtyServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\MedicalSpecialty\StoreMedicalSpecialtyRequest;
use App\Http\Requests\MedicalSpecialty\UpdateMedicalSpecialtyRequest;
use App\Http\Resources\MedicalSpecialty\MedicalSpecialtyResource;
use App\Models\MedicalSpecialty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MedicalSpecialtiesController extends Controller
{
    public function __construct(
        protected MedicalSpecialtyServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', MedicalSpecialty::class);

        $items = $this->service->getList($request->query())
            ->through(fn (MedicalSpecialty $item): array => (new MedicalSpecialtyResource($item))->resolve());

        return Inertia::render('medical_specialties/Index', [
            'items' => fn () => $items,
            'availableParents' => fn () => $this->service->getParentOptions(),
            'filters' => $request->only(['search', 'parent_id', 'per_page']),
        ]);
    }

    public function store(StoreMedicalSpecialtyRequest $request): RedirectResponse
    {
        $this->service->store(
            $request->validated(),
            $request->file('image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Especialidad Médica creada exitosamente.'),
        ]);

        return to_route('medical-specialties.index');
    }

    public function edit(Request $request, MedicalSpecialty $item): Response
    {
        Gate::authorize('update', $item);

        $item->load(['parent:id,name'])->loadCount('children');

        $items = $this->service->getList($request->query())
            ->through(fn (MedicalSpecialty $record): array => (new MedicalSpecialtyResource($record))->resolve());

        return Inertia::render('medical_specialties/Index', [
            'items' => fn () => $items,
            'availableParents' => fn () => $this->service->getParentOptions(),
            'filters' => $request->only(['search', 'parent_id', 'per_page']),
            'item' => fn () => (new MedicalSpecialtyResource($item))->resolve(),
        ]);
    }

    public function update(UpdateMedicalSpecialtyRequest $request, MedicalSpecialty $item): RedirectResponse
    {
        $this->service->update(
            $item,
            $request->validated(),
            $request->file('image'),
            $request->boolean('remove_image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Especialidad Médica actualizada exitosamente.'),
        ]);

        return to_route('medical-specialties.index');
    }

    public function destroy(MedicalSpecialty $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Especialidad Médica eliminada exitosamente.'),
        ]);

        return to_route('medical-specialties.index');
    }
}
