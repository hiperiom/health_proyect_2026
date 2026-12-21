<?php

namespace App\Http\Controllers\HealthCenters;

use App\Contracts\HealthCenterServiceInterface;
use App\Enums\FacilitySpaceType;
use App\Enums\HospitalRoomType;
use App\Enums\RoomGenderPolicy;
use App\Enums\RoomIsolationType;
use App\Enums\SpaceOperationalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\HealthCenter\StoreHealthCenterRequest;
use App\Http\Requests\HealthCenter\UpdateHealthCenterRequest;
use App\Models\HealthCenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HealthCentersController extends Controller
{
    public function __construct(
        protected HealthCenterServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', HealthCenter::class);

        /** @var User|null $user */
        $user = $request->user();

        $filters = $request->only([
            'search',
            'status',
            'center_type',
            'space_type',
            'tab',
            'center',
            'branch',
            'floor',
            'health_center_id',
        ]);

        $workspace = $this->service->getHierarchyWorkspace($filters, $user);

        return Inertia::render('health_centers/Index', [
            'workspace' => fn (): array => $workspace,
            'filters' => $filters,
            'centerTypes' => HealthCenter::CENTER_TYPES,
            'spaceTypes' => FacilitySpaceType::options(),
            'operationalStatuses' => SpaceOperationalStatus::options(),
            'roomTypes' => HospitalRoomType::options(),
            'genderPolicies' => RoomGenderPolicy::options(),
            'isolationTypes' => RoomIsolationType::options(),
            'can' => [
                'create' => $user?->can('create', HealthCenter::class) ?? false,
                'update' => in_array('health-centers.update', $user?->permissionSlugs() ?? [], true),
                'delete' => in_array('health-centers.delete', $user?->permissionSlugs() ?? [], true),
            ],
        ]);
    }

    public function store(StoreHealthCenterRequest $request): RedirectResponse
    {
        $center = $this->service->store(
            $request->validated(),
            $request->file('image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Centro de salud creado exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $center->uuid,
        ]);
    }

    public function edit(Request $request, HealthCenter $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        return to_route('health-centers.index', [
            'center' => $item->uuid,
            'edit' => 'center',
        ]);
    }

    public function update(UpdateHealthCenterRequest $request, HealthCenter $item): RedirectResponse
    {
        $this->service->update(
            $item,
            $request->validated(),
            $request->file('image'),
            $request->boolean('remove_image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Centro de salud actualizado exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $item->uuid,
        ]);
    }

    public function toggleActive(HealthCenter $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Centro de salud activado exitosamente. Los descendientes conservan su configuración previa.')
            : __('Centro de salud desactivado. Sus sucursales, pisos y espacios quedan bloqueados operativamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return back(fallback: route('health-centers.index', ['center' => $updated->uuid]));
    }

    public function destroy(HealthCenter $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Centro de salud eliminado exitosamente.'),
        ]);

        return to_route('health-centers.index');
    }
}
