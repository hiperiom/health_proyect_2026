<?php

namespace App\Http\Controllers\Nurses;

use App\Contracts\NurseServiceInterface;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\NursingArea;
use App\Enums\NursingLevel;
use App\Enums\UserStatus;
use App\Enums\WorkShift;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nurse\StoreNurseRequest;
use App\Http\Requests\Nurse\UpdateNurseRequest;
use App\Http\Resources\Nurse\NurseResource;
use App\Models\Nurse;
use App\Models\User;
use App\Models\UsersProfile;
use App\Support\AvatarCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NursesController extends Controller
{
    public function __construct(
        protected NurseServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Nurse::class);

        $items = $this->service->getList($request->query())
            ->through(fn (Nurse $nurse): array => (new NurseResource($nurse))->resolve());

        return Inertia::render('nurses/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'nursing_level', 'service_area', 'shift', 'status', 'per_page']),
            ...$this->sharedOptions(),
        ]);
    }

    public function store(StoreNurseRequest $request): RedirectResponse
    {
        $result = $this->service->store(
            $request->validated(),
            $request->file('photo'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Enfermero/a registrado exitosamente.'),
        ]);

        if ($result['temporaryPassword'] !== null) {
            Inertia::flash('temporary_password', $result['temporaryPassword']);
        }

        return to_route('nurses.index');
    }

    public function edit(Request $request, Nurse $nurse): Response
    {
        Gate::authorize('update', $nurse);

        $nurse->load([
            'user.usersProfile.state:id,name',
            'user.usersProfile.municipality:id,name',
            'user.usersProfile.parish:id,name',
        ]);

        $items = $this->service->getList($request->query())
            ->through(fn (Nurse $record): array => (new NurseResource($record))->resolve());

        return Inertia::render('nurses/Index', [
            'items' => fn () => $items,
            'item' => fn () => (new NurseResource($nurse))->resolve(),
            'filters' => $request->only(['search', 'nursing_level', 'service_area', 'shift', 'status', 'per_page']),
            ...$this->sharedOptions(),
        ]);
    }

    public function update(UpdateNurseRequest $request, Nurse $nurse): RedirectResponse
    {
        $this->service->update(
            $nurse,
            $request->validated(),
            $request->file('photo'),
            $request->boolean('remove_photo'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Enfermero/a actualizado exitosamente.'),
        ]);

        return to_route('nurses.index');
    }

    public function toggleActive(Nurse $nurse): RedirectResponse
    {
        Gate::authorize('update', $nurse);

        $updated = $this->service->toggleActive($nurse);
        $message = $updated->is_active
            ? __('Enfermero/a activado exitosamente.')
            : __('Enfermero/a desactivado exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('nurses.index')
            : back(fallback: route('nurses.index'));
    }

    public function destroy(Nurse $nurse): RedirectResponse
    {
        Gate::authorize('delete', $nurse);

        $this->service->destroy($nurse);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Enfermero/a eliminado exitosamente.'),
        ]);

        return to_route('nurses.index');
    }

    public function checkEmail(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Nurse::class);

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
        Gate::authorize('viewAny', Nurse::class);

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

    public function checkLicense(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Nurse::class);

        $validated = $request->validate([
            'license_number' => ['required', 'string', 'max:80'],
            'ignore_nurse_id' => ['nullable', 'integer'],
        ]);

        $exists = Nurse::query()
            ->when(isset($validated['ignore_nurse_id']), fn ($q) => $q->where('id', '!=', (int) $validated['ignore_nurse_id']))
            ->where('license_number', trim($validated['license_number']))
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    public function lookupUser(Request $request): JsonResponse
    {
        Gate::authorize('create', Nurse::class);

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
            'availableNursingLevels' => fn (): array => NursingLevel::options(),
            'availableServiceAreas' => fn (): array => NursingArea::options(),
            'availableShifts' => fn (): array => WorkShift::options(),
            'availableStates' => fn (): array => $this->service->getStateOptions(),
            'availableMunicipalities' => fn (): array => $this->service->getMunicipalityOptions(),
            'availableParishes' => fn (): array => $this->service->getParishOptions(),
            'availableAvatars' => fn (): array => AvatarCatalog::optionsFor('nurse'),
        ];
    }
}
