<?php

namespace App\Http\Controllers;

use App\Contracts\RoleRedirectResolverInterface;
use App\Models\Ambulatory;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FacilitySelectionController extends Controller
{
    public function __construct(
        protected RoleRedirectResolverInterface $roleRedirect,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return to_route('login');
        }

        if ($this->roleRedirect->isActingAs($user, 'paciente')) {
            return $this->roleRedirect->redirectToHome($user);
        }

        if (! Schema::hasTable('health_centers')) {
            return $this->roleRedirect->redirectToHome($user);
        }

        $doctor = $this->resolveActingDoctor($user);

        if ($doctor !== null) {
            $assignedCenterIds = $doctor->healthCenters()
                ->where('health_centers.is_active', true)
                ->pluck('health_centers.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $assignedBranchIds = $doctor->ambulatories()
                ->where('ambulatories.is_active', true)
                ->pluck('ambulatories.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $centers = ($assignedCenterIds === [] || $assignedBranchIds === [])
                ? collect()
                : HealthCenter::query()
                    ->where('is_active', true)
                    ->whereIn('id', $assignedCenterIds)
                    ->whereHas('branches', fn ($q) => $q->where('is_active', true)->whereIn('id', $assignedBranchIds))
                    ->with([
                        'branches' => fn ($query) => $query
                            ->where('is_active', true)
                            ->whereIn('id', $assignedBranchIds)
                            ->orderBy('name')
                            ->select(['id', 'health_center_id', 'name', 'description']),
                    ])
                    ->orderBy('name')
                    ->get();

            $activeRole = $user->activeRole ?? $user->primaryRole();

            return Inertia::render('auth/FacilitySelect', [
                'healthCenters' => $centers->map(fn (HealthCenter $center): array => [
                    'id' => $center->id,
                    'name' => $center->name,
                    'center_type' => $center->center_type,
                    'center_type_label' => $center->center_type_label,
                    'description' => $center->description,
                    'branches' => $center->branches->map(fn (Ambulatory $branch): array => [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'description' => $branch->description,
                    ])->values()->all(),
                ])->values()->all(),
                'active_health_center_id' => $user->active_health_center_id,
                'active_ambulatory_id' => $user->active_ambulatory_id,
                'active_role_name' => $activeRole?->name,
                'can_change_role' => $user->selectableRoles()->count() > 1,
                'missing_doctor_facility_assignment' => $centers->isEmpty(),
            ]);
        }

        $centers = HealthCenter::query()
            ->where('is_active', true)
            ->with([
                'branches' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->select(['id', 'health_center_id', 'name', 'description']),
            ])
            ->orderBy('name')
            ->get();

        if ($centers->isEmpty()) {
            return $this->roleRedirect->redirectToHome($user);
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();

        return Inertia::render('auth/FacilitySelect', [
            'healthCenters' => $centers->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'center_type' => $center->center_type,
                'center_type_label' => $center->center_type_label,
                'description' => $center->description,
                'branches' => $center->branches->map(fn (Ambulatory $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'description' => $branch->description,
                ])->values()->all(),
            ])->values()->all(),
            'active_health_center_id' => $user->active_health_center_id,
            'active_ambulatory_id' => $user->active_ambulatory_id,
            'active_role_name' => $activeRole?->name,
            'can_change_role' => $user->selectableRoles()->count() > 1,
            'missing_doctor_facility_assignment' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'health_center_id' => ['required', 'integer', 'exists:health_centers,id'],
            'ambulatory_id' => ['nullable', 'integer', 'exists:ambulatories,id'],
        ], [
            'health_center_id.required' => 'Selecciona un centro de salud para continuar.',
            'health_center_id.exists' => 'El centro de salud seleccionado no es válido.',
            'ambulatory_id.exists' => 'La sucursal seleccionada no es válida.',
        ]);

        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return to_route('login');
        }

        $center = HealthCenter::query()
            ->where('is_active', true)
            ->find((int) $validated['health_center_id']);

        if ($center === null) {
            throw ValidationException::withMessages([
                'health_center_id' => 'El centro de salud seleccionado está inactivo.',
            ]);
        }

        $activeBranches = $center->branches()
            ->where('is_active', true)
            ->get(['id', 'name']);

        $selectedBranch = null;

        if ($activeBranches->isNotEmpty()) {
            $branchId = isset($validated['ambulatory_id']) ? (int) $validated['ambulatory_id'] : null;

            if ($branchId === null) {
                throw ValidationException::withMessages([
                    'ambulatory_id' => 'Selecciona una sucursal de este centro de salud para continuar.',
                ]);
            }

            $selectedBranch = $activeBranches->firstWhere('id', $branchId);

            if ($selectedBranch === null) {
                throw ValidationException::withMessages([
                    'ambulatory_id' => 'La sucursal seleccionada no pertenece al centro de salud elegido.',
                ]);
            }
        }

        $doctor = $this->resolveActingDoctor($user);

        if ($doctor !== null) {
            if (! $doctor->hasOperationalFacility()) {
                throw ValidationException::withMessages([
                    'health_center_id' => 'No tienes un centro de salud y una sucursal activos asignados. Contacta a un administrador.',
                ]);
            }

            if ($selectedBranch === null || ! $doctor->isAssignedToFacility($center->id, $selectedBranch->id)) {
                throw ValidationException::withMessages([
                    'ambulatory_id' => 'No tienes permiso para operar en el centro de salud y sucursal seleccionados.',
                ]);
            }
        }

        $user->update([
            'active_health_center_id' => $center->id,
            'active_ambulatory_id' => $selectedBranch?->id,
        ]);

        $label = $selectedBranch
            ? $center->name.' · '.$selectedBranch->name
            : $center->name;

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Ingresaste en :facility.', ['facility' => $label]),
        ]);

        return $this->roleRedirect->redirectToHome($user);
    }

    private function resolveActingDoctor(User $user): ?Doctor
    {
        if (! $this->roleRedirect->isActingAs($user, 'doctor')) {
            return null;
        }

        return $user->doctor()->where('is_active', true)->first() ?? $user->doctor()->first();
    }
}
