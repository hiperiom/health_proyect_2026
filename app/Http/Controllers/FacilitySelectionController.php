<?php

namespace App\Http\Controllers;

use App\Contracts\RoleRedirectResolverInterface;
use App\Models\Ambulatory;
use App\Models\AssistanceStaff;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\Nurse;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FacilitySelectionController extends Controller
{
    private const SESSION_CENTER_KEY = 'facility_selection.health_center_id';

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
        $scopedStaff = $doctor === null ? $this->resolveScopedSupportStaff($user) : null;
        $centers = $this->loadAvailableCenters($doctor, $scopedStaff);

        if ($doctor === null && $centers->isEmpty()) {
            return $this->roleRedirect->redirectToHome($user);
        }

        if ($centers->count() === 1) {
            $onlyCenter = $centers->first();

            if ($onlyCenter !== null) {
                if ($onlyCenter->branches->isEmpty()) {
                    return $this->finalizeFacilitySelection($request, $user, $onlyCenter, null);
                }

                if ($onlyCenter->branches->count() === 1) {
                    return $this->finalizeFacilitySelection(
                        $request,
                        $user,
                        $onlyCenter,
                        $onlyCenter->branches->first(),
                    );
                }

                $request->session()->put(self::SESSION_CENTER_KEY, $onlyCenter->id);

                return to_route('branch.selection');
            }
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();
        $preselectedCenterId = $request->session()->get(self::SESSION_CENTER_KEY) ?? $user->active_health_center_id;

        return Inertia::render('auth/FacilitySelect', [
            'healthCenters' => $centers->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'center_type' => $center->center_type,
                'center_type_label' => $center->center_type_label,
                'description' => $center->description,
                'branches_count' => $center->branches->count(),
                'branches' => $center->branches->map(fn (Ambulatory $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'description' => $branch->description,
                ])->values()->all(),
            ])->values()->all(),
            'active_health_center_id' => $preselectedCenterId !== null ? (int) $preselectedCenterId : null,
            'active_ambulatory_id' => $user->active_ambulatory_id,
            'active_role_name' => $activeRole?->name,
            'can_change_role' => $user->selectableRoles()->count() > 1,
            'missing_doctor_facility_assignment' => $doctor !== null && $centers->isEmpty(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return to_route('login');
        }

        if ($this->roleRedirect->isActingAs($user, 'paciente')) {
            abort(403, 'Los pacientes no pueden seleccionar centros o sucursales operativas.');
        }

        $validated = $request->validate([
            'health_center_id' => ['required', 'integer', 'exists:health_centers,id'],
            'ambulatory_id' => ['nullable', 'integer', 'exists:ambulatories,id'],
            'stay_on_page' => ['nullable', 'boolean'],
        ], [
            'health_center_id.required' => 'Selecciona un centro de salud para continuar.',
            'health_center_id.exists' => 'El centro de salud seleccionado no es válido.',
            'ambulatory_id.exists' => 'La sucursal seleccionada no es válida.',
        ]);

        $center = HealthCenter::query()
            ->where('is_active', true)
            ->find((int) $validated['health_center_id']);

        if ($center === null) {
            throw ValidationException::withMessages([
                'health_center_id' => 'El centro de salud seleccionado está inactivo.',
            ]);
        }

        $doctor = $this->resolveActingDoctor($user);
        $scopedStaff = $doctor === null ? $this->resolveScopedSupportStaff($user) : null;

        if ($doctor !== null && ! $doctor->hasOperationalFacility()) {
            throw ValidationException::withMessages([
                'health_center_id' => 'No tienes un centro de salud y una sucursal activos asignados. Contacta a un administrador.',
            ]);
        }

        if ($doctor !== null && ! $doctor->healthCenters()->where('health_centers.id', $center->id)->exists()) {
            throw ValidationException::withMessages([
                'health_center_id' => 'No tienes permiso para operar en el centro de salud seleccionado.',
            ]);
        }

        if ($scopedStaff !== null && ! $scopedStaff->healthCenters()->where('health_centers.id', $center->id)->exists()) {
            throw ValidationException::withMessages([
                'health_center_id' => 'No tienes permiso para operar en el centro de salud seleccionado.',
            ]);
        }

        $activeBranches = $this->resolveCenterBranches($center, $doctor, $scopedStaff);

        // If branches exist and no branch was supplied yet, advance automatically or go to branch selection
        if ($activeBranches->isNotEmpty() && ! array_key_exists('ambulatory_id', $validated)) {
            if ($activeBranches->count() === 1) {
                return $this->finalizeFacilitySelection($request, $user, $center, $activeBranches->first());
            }

            $request->session()->put(self::SESSION_CENTER_KEY, $center->id);

            return to_route('branch.selection');
        }

        $selectedBranch = null;

        if ($activeBranches->isNotEmpty()) {
            $branchId = isset($validated['ambulatory_id']) ? (int) $validated['ambulatory_id'] : null;

            if ($branchId === null) {
                throw ValidationException::withMessages([
                    'ambulatory_id' => 'Selecciona una sucursal de este centro de salud para continuar.',
                ]);
            }

            $selectedBranch = $this->validateCenterBranch($center, $branchId, $doctor, $scopedStaff);
        } elseif ($doctor !== null) {
            throw ValidationException::withMessages([
                'health_center_id' => 'No tienes permiso para operar en el centro de salud y sucursal seleccionados.',
            ]);
        }

        return $this->finalizeFacilitySelection($request, $user, $center, $selectedBranch);
    }

    public function branchIndex(Request $request): Response|RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return to_route('login');
        }

        if ($this->roleRedirect->isActingAs($user, 'paciente')) {
            return $this->roleRedirect->redirectToHome($user);
        }

        if (! Schema::hasTable('health_centers') || ! Schema::hasTable('ambulatories')) {
            return $this->roleRedirect->redirectToHome($user);
        }

        $doctor = $this->resolveActingDoctor($user);
        $scopedStaff = $doctor === null ? $this->resolveScopedSupportStaff($user) : null;

        if ($doctor !== null && ! $doctor->hasOperationalFacility()) {
            return to_route('facility.selection');
        }

        $centerId = $request->integer('health_center_id')
            ?: (int) $request->session()->get(self::SESSION_CENTER_KEY, 0)
            ?: (int) ($user->active_health_center_id ?? 0);

        if ($centerId <= 0) {
            return to_route('facility.selection');
        }

        $centers = $this->loadAvailableCenters($doctor, $scopedStaff);
        $center = $centers->firstWhere('id', $centerId);

        if ($center === null || $center->branches->isEmpty()) {
            $request->session()->forget(self::SESSION_CENTER_KEY);

            return to_route('facility.selection');
        }

        if ($center->branches->count() === 1) {
            return $this->finalizeFacilitySelection(
                $request,
                $user,
                $center,
                $center->branches->first(),
            );
        }

        $request->session()->put(self::SESSION_CENTER_KEY, $center->id);
        $activeRole = $user->activeRole ?? $user->primaryRole();

        return Inertia::render('auth/BranchSelect', [
            'healthCenter' => [
                'id' => $center->id,
                'name' => $center->name,
                'center_type' => $center->center_type,
                'center_type_label' => $center->center_type_label,
                'description' => $center->description,
            ],
            'branches' => $center->branches->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'description' => $branch->description,
            ])->values()->all(),
            'active_ambulatory_id' => $user->active_ambulatory_id,
            'active_role_name' => $activeRole?->name,
            'can_change_center' => $centers->count() > 1,
            'can_change_role' => $user->selectableRoles()->count() > 1,
        ]);
    }

    public function branchStore(Request $request): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return to_route('login');
        }

        if ($this->roleRedirect->isActingAs($user, 'paciente')) {
            abort(403, 'Los pacientes no pueden seleccionar centros o sucursales operativas.');
        }

        $validated = $request->validate([
            'health_center_id' => ['required', 'integer', 'exists:health_centers,id'],
            'ambulatory_id' => ['required', 'integer', 'exists:ambulatories,id'],
            'stay_on_page' => ['nullable', 'boolean'],
        ], [
            'health_center_id.required' => 'Selecciona un centro de salud para continuar.',
            'health_center_id.exists' => 'El centro de salud seleccionado no es válido.',
            'ambulatory_id.required' => 'Selecciona una sucursal para continuar.',
            'ambulatory_id.exists' => 'La sucursal seleccionada no es válida.',
        ]);

        $center = HealthCenter::query()
            ->where('is_active', true)
            ->find((int) $validated['health_center_id']);

        if ($center === null) {
            throw ValidationException::withMessages([
                'health_center_id' => 'El centro de salud seleccionado está inactivo.',
            ]);
        }

        $doctor = $this->resolveActingDoctor($user);
        $scopedStaff = $doctor === null ? $this->resolveScopedSupportStaff($user) : null;

        if ($doctor !== null && ! $doctor->hasOperationalFacility()) {
            throw ValidationException::withMessages([
                'health_center_id' => 'No tienes un centro de salud y una sucursal activos asignados. Contacta a un administrador.',
            ]);
        }

        $selectedBranch = $this->validateCenterBranch($center, (int) $validated['ambulatory_id'], $doctor, $scopedStaff);

        return $this->finalizeFacilitySelection($request, $user, $center, $selectedBranch);
    }

    /**
     * Load active health centers and branches (restricted to assigned facilities for doctors
     * and for nurses/assistance staff that have facility assignments configured).
     *
     * @return Collection<int, HealthCenter>
     */
    private function loadAvailableCenters(?Doctor $doctor, Nurse|AssistanceStaff|null $scopedStaff = null): Collection
    {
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

            if ($assignedCenterIds === [] || $assignedBranchIds === []) {
                return new Collection;
            }

            return HealthCenter::query()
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
        }

        if ($scopedStaff !== null) {
            $assignedCenterIds = $scopedStaff->healthCenters()
                ->where('health_centers.is_active', true)
                ->pluck('health_centers.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $hasAnyBranchAssignment = $scopedStaff->ambulatories()->exists();
            $assignedBranchIds = $hasAnyBranchAssignment
                ? $scopedStaff->ambulatories()
                    ->where('ambulatories.is_active', true)
                    ->pluck('ambulatories.id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all()
                : [];

            if ($assignedCenterIds === []) {
                return new Collection;
            }

            return HealthCenter::query()
                ->where('is_active', true)
                ->whereIn('id', $assignedCenterIds)
                ->when(
                    $hasAnyBranchAssignment,
                    static fn ($query) => $query->where(static function ($sub) use ($assignedBranchIds): void {
                        $sub->doesntHave('branches');
                        if ($assignedBranchIds !== []) {
                            $sub->orWhereHas('branches', fn ($b) => $b->where('is_active', true)->whereIn('id', $assignedBranchIds));
                        }
                    }),
                )
                ->with([
                    'branches' => fn ($query) => $query
                        ->where('is_active', true)
                        ->when(
                            $hasAnyBranchAssignment,
                            static fn ($b) => $b->whereIn('id', $assignedBranchIds === [] ? [-1] : $assignedBranchIds),
                        )
                        ->orderBy('name')
                        ->select(['id', 'health_center_id', 'name', 'description']),
                ])
                ->orderBy('name')
                ->get();
        }

        return HealthCenter::query()
            ->where('is_active', true)
            ->with([
                'branches' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->select(['id', 'health_center_id', 'name', 'description']),
            ])
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Ambulatory>
     */
    private function resolveCenterBranches(
        HealthCenter $center,
        ?Doctor $doctor,
        Nurse|AssistanceStaff|null $scopedStaff = null,
    ): Collection {
        $query = $center->branches()
            ->where('is_active', true)
            ->orderBy('name');

        if ($doctor !== null) {
            $assignedBranchIds = $doctor->ambulatories()
                ->where('ambulatories.is_active', true)
                ->pluck('ambulatories.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($assignedBranchIds === []) {
                return new Collection;
            }

            $query->whereIn('id', $assignedBranchIds);
        } elseif ($scopedStaff !== null && $scopedStaff->ambulatories()->exists()) {
            $assignedBranchIds = $scopedStaff->ambulatories()
                ->where('ambulatories.is_active', true)
                ->pluck('ambulatories.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($assignedBranchIds === []) {
                return new Collection;
            }

            $query->whereIn('id', $assignedBranchIds);
        }

        return $query->get(['id', 'name']);
    }

    private function validateCenterBranch(
        HealthCenter $center,
        int $branchId,
        ?Doctor $doctor,
        Nurse|AssistanceStaff|null $scopedStaff = null,
    ): Ambulatory {
        $selectedBranch = $center->branches()
            ->where('is_active', true)
            ->where('id', $branchId)
            ->first(['id', 'name']);

        if ($selectedBranch === null) {
            throw ValidationException::withMessages([
                'ambulatory_id' => 'La sucursal seleccionada no pertenece al centro de salud elegido.',
            ]);
        }

        if ($doctor !== null && ! $doctor->isAssignedToFacility($center->id, $selectedBranch->id)) {
            throw ValidationException::withMessages([
                'ambulatory_id' => 'No tienes permiso para operar en el centro de salud y sucursal seleccionados.',
            ]);
        }

        if ($scopedStaff !== null && ! $scopedStaff->isAssignedToFacility($center->id, $selectedBranch->id)) {
            throw ValidationException::withMessages([
                'ambulatory_id' => 'No tienes permiso para operar en el centro de salud y sucursal seleccionados.',
            ]);
        }

        return $selectedBranch;
    }

    private function finalizeFacilitySelection(
        Request $request,
        User $user,
        HealthCenter $center,
        ?Ambulatory $selectedBranch,
    ): RedirectResponse {
        $user->update([
            'active_health_center_id' => $center->id,
            'active_ambulatory_id' => $selectedBranch?->id,
        ]);

        $request->session()->forget(self::SESSION_CENTER_KEY);

        $label = $selectedBranch
            ? $center->name.' · '.$selectedBranch->name
            : $center->name;

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Ingresaste en :facility.', ['facility' => $label]),
        ]);

        if ($request->boolean('stay_on_page')) {
            return redirect()->back();
        }

        return $this->roleRedirect->redirectToHome($user);
    }

    private function resolveActingDoctor(User $user): ?Doctor
    {
        if (! $this->roleRedirect->isActingAs($user, 'doctor')) {
            return null;
        }

        return $user->doctor()->where('is_active', true)->first() ?? $user->doctor()->first();
    }

    /**
     * Return the active nurse or assistance staff record ONLY when it has facility
     * assignments configured, so unassigned accounts remain able to select any active facility.
     */
    private function resolveScopedSupportStaff(User $user): Nurse|AssistanceStaff|null
    {
        if ($this->roleRedirect->isActingAs($user, 'enfermeria')) {
            $nurse = $user->nurse()->where('is_active', true)->first() ?? $user->nurse()->first();

            return ($nurse !== null && $nurse->hasAnyAssignedFacilities()) ? $nurse : null;
        }

        if ($this->roleRedirect->isActingAs($user, 'asistencial')) {
            $staff = $user->assistanceStaff()->where('is_active', true)->first() ?? $user->assistanceStaff()->first();

            return ($staff !== null && $staff->hasAnyAssignedFacilities()) ? $staff : null;
        }

        return null;
    }
}
