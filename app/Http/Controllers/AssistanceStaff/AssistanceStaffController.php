<?php

namespace App\Http\Controllers\AssistanceStaff;

use App\Contracts\AssistanceStaffServiceInterface;
use App\Enums\AssistanceArea;
use App\Enums\AssistancePosition;
use App\Enums\EmploymentType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserStatus;
use App\Enums\WorkShift;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssistanceStaff\StoreAssistanceStaffRequest;
use App\Http\Requests\AssistanceStaff\UpdateAssistanceStaffRequest;
use App\Http\Resources\AssistanceStaff\AssistanceStaffResource;
use App\Models\AssistanceStaff;
use App\Models\User;
use App\Models\UsersProfile;
use App\Support\AvatarCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssistanceStaffController extends Controller
{
    public function __construct(
        protected AssistanceStaffServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AssistanceStaff::class);

        $items = $this->service->getList($request->query())
            ->through(fn (AssistanceStaff $staff): array => (new AssistanceStaffResource($staff))->resolve());

        return Inertia::render('assistance_staff/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'position', 'service_area', 'shift', 'employment_type', 'status', 'per_page']),
            ...$this->sharedOptions(),
        ]);
    }

    public function store(StoreAssistanceStaffRequest $request): RedirectResponse
    {
        $result = $this->service->store(
            $request->validated(),
            $request->file('photo'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Personal asistencial registrado exitosamente.'),
        ]);

        if ($result['temporaryPassword'] !== null) {
            Inertia::flash('temporary_password', $result['temporaryPassword']);
        }

        return to_route('assistance-staff.index');
    }

    public function edit(Request $request, AssistanceStaff $assistanceStaff): Response
    {
        Gate::authorize('update', $assistanceStaff);

        $assistanceStaff->load([
            'user.usersProfile.state:id,name',
            'user.usersProfile.municipality:id,name',
            'user.usersProfile.parish:id,name',
        ]);

        $items = $this->service->getList($request->query())
            ->through(fn (AssistanceStaff $record): array => (new AssistanceStaffResource($record))->resolve());

        return Inertia::render('assistance_staff/Index', [
            'items' => fn () => $items,
            'item' => fn () => (new AssistanceStaffResource($assistanceStaff))->resolve(),
            'filters' => $request->only(['search', 'position', 'service_area', 'shift', 'employment_type', 'status', 'per_page']),
            ...$this->sharedOptions(),
        ]);
    }

    public function update(UpdateAssistanceStaffRequest $request, AssistanceStaff $assistanceStaff): RedirectResponse
    {
        $this->service->update(
            $assistanceStaff,
            $request->validated(),
            $request->file('photo'),
            $request->boolean('remove_photo'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Personal asistencial actualizado exitosamente.'),
        ]);

        return to_route('assistance-staff.index');
    }

    public function toggleActive(AssistanceStaff $assistanceStaff): RedirectResponse
    {
        Gate::authorize('update', $assistanceStaff);

        $updated = $this->service->toggleActive($assistanceStaff);
        $message = $updated->is_active
            ? __('Personal asistencial activado exitosamente.')
            : __('Personal asistencial desactivado exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('assistance-staff.index')
            : back(fallback: route('assistance-staff.index'));
    }

    public function destroy(AssistanceStaff $assistanceStaff): RedirectResponse
    {
        Gate::authorize('delete', $assistanceStaff);

        $this->service->destroy($assistanceStaff);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Personal asistencial eliminado exitosamente.'),
        ]);

        return to_route('assistance-staff.index');
    }

    public function checkEmail(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AssistanceStaff::class);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'ignore_user_id' => ['nullable', 'integer'],
        ]);

        $exists = User::query()
            ->when(isset($validated['ignore_user_id']), fn ($q) => $q->where('id', '!=', (int) $validated['ignore_user_id']))
            ->where('email', trim($validated['email']))
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    public function checkDni(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AssistanceStaff::class);

        $validated = $request->validate([
            'dni' => ['required', 'string', 'max:30'],
            'ignore_user_id' => ['nullable', 'integer'],
        ]);

        $exists = UsersProfile::query()
            ->when(isset($validated['ignore_user_id']), fn ($q) => $q->where('user_id', '!=', (int) $validated['ignore_user_id']))
            ->where('dni', trim($validated['dni']))
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AssistanceStaff::class);

        $validated = $request->validate([
            'employee_code' => ['required', 'string', 'max:60'],
            'ignore_staff_id' => ['nullable', 'integer'],
        ]);

        $exists = AssistanceStaff::query()
            ->when(isset($validated['ignore_staff_id']), fn ($q) => $q->where('id', '!=', (int) $validated['ignore_staff_id']))
            ->where('employee_code', trim($validated['employee_code']))
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    public function lookupUser(Request $request): JsonResponse
    {
        Gate::authorize('create', AssistanceStaff::class);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        return response()->json(
            $this->service->findLinkableUserByEmail($validated['email']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedOptions(): array
    {
        return [
            'availableStatuses' => fn (): array => collect(UserStatus::cases())
                ->map(fn (UserStatus $status): array => [
                    'value' => $status->value,
                    'label' => $status->label(),
                    'colorClass' => $status->colorClass(),
                ])
                ->all(),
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
            'availablePositions' => fn (): array => AssistancePosition::options(),
            'availableServiceAreas' => fn (): array => AssistanceArea::options(),
            'availableShifts' => fn (): array => WorkShift::options(),
            'availableEmploymentTypes' => fn (): array => EmploymentType::options(),
            'availableStates' => fn (): array => $this->service->getStateOptions(),
            'availableMunicipalities' => fn (): array => $this->service->getMunicipalityOptions(),
            'availableParishes' => fn (): array => $this->service->getParishOptions(),
            'availableAvatars' => fn (): array => AvatarCatalog::optionsFor('assistance-staff'),
        ];
    }
}
