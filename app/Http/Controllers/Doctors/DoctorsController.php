<?php

namespace App\Http\Controllers\Doctors;

use App\Contracts\DoctorServiceInterface;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\StoreDoctorRequest;
use App\Http\Requests\Doctor\UpdateDoctorRequest;
use App\Http\Resources\Doctor\DoctorResource;
use App\Models\Doctor;
use App\Models\User;
use App\Models\UsersProfile;
use App\Support\AvatarCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorsController extends Controller
{
    public function __construct(
        protected DoctorServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Doctor::class);

        $items = $this->service->getList($request->query())
            ->through(fn (Doctor $doctor): array => (new DoctorResource($doctor))->resolve());

        return Inertia::render('doctors/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'specialty_id', 'status', 'per_page']),
            ...$this->sharedOptions(),
        ]);
    }

    public function store(StoreDoctorRequest $request): RedirectResponse
    {
        $result = $this->service->store(
            $request->validated(),
            $request->file('photo'),
            $request->file('signature'),
            $request->file('stamp'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Doctor registrado exitosamente.'),
        ]);

        if ($result['temporaryPassword'] !== null) {
            Inertia::flash('temporary_password', $result['temporaryPassword']);
        }

        return to_route('doctors.index');
    }

    public function edit(Request $request, Doctor $doctor): Response
    {
        Gate::authorize('update', $doctor);

        $doctor->load([
            'user.usersProfile.state:id,name',
            'user.usersProfile.municipality:id,name',
            'user.usersProfile.parish:id,name',
            'specialties:id,name,parent_id',
            'healthCenters:id,name',
            'ambulatories' => fn ($q) => $q->select(['ambulatories.id', 'ambulatories.name', 'ambulatories.health_center_id'])->with('healthCenter:id,name'),
            'branchSpecialtyAssignments:id,doctor_id,ambulatory_id,medical_specialty_id',
            'titles',
        ]);

        $items = $this->service->getList($request->query())
            ->through(fn (Doctor $record): array => (new DoctorResource($record))->resolve());

        return Inertia::render('doctors/Index', [
            'items' => fn () => $items,
            'item' => fn () => (new DoctorResource($doctor))->resolve(),
            'filters' => $request->only(['search', 'specialty_id', 'status', 'per_page']),
            ...$this->sharedOptions(),
        ]);
    }

    public function update(UpdateDoctorRequest $request, Doctor $doctor): RedirectResponse
    {
        $this->service->update(
            $doctor,
            $request->validated(),
            $request->file('photo'),
            $request->boolean('remove_photo'),
            $request->file('signature'),
            $request->boolean('remove_signature'),
            $request->file('stamp'),
            $request->boolean('remove_stamp'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Doctor actualizado exitosamente.'),
        ]);

        return to_route('doctors.index');
    }

    public function toggleActive(Doctor $doctor): RedirectResponse
    {
        Gate::authorize('update', $doctor);

        $updated = $this->service->toggleActive($doctor);
        $message = $updated->is_active
            ? __('Doctor activado exitosamente.')
            : __('Doctor desactivado exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('doctors.index')
            : back(fallback: route('doctors.index'));
    }

    public function destroy(Doctor $doctor): RedirectResponse
    {
        Gate::authorize('delete', $doctor);

        $this->service->destroy($doctor);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Doctor eliminado exitosamente.'),
        ]);

        return to_route('doctors.index');
    }

    public function checkEmail(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Doctor::class);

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
        Gate::authorize('viewAny', Doctor::class);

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
        Gate::authorize('viewAny', Doctor::class);

        $validated = $request->validate([
            'license_number' => ['required', 'string', 'max:80'],
            'ignore_doctor_id' => ['nullable', 'integer'],
        ]);

        $exists = Doctor::query()
            ->when(isset($validated['ignore_doctor_id']), fn ($q) => $q->where('id', '!=', (int) $validated['ignore_doctor_id']))
            ->where('license_number', trim($validated['license_number']))
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    public function lookupUser(Request $request): JsonResponse
    {
        Gate::authorize('create', Doctor::class);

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
            'availableSpecialties' => fn (): array => $this->service->getSpecialtyOptions(),
            'availableHealthCenters' => fn (): array => $this->service->getHealthCenterOptions(),
            'availableStates' => fn (): array => $this->service->getStateOptions(),
            'availableMunicipalities' => fn (): array => $this->service->getMunicipalityOptions(),
            'availableParishes' => fn (): array => $this->service->getParishOptions(),
            'availableAvatars' => fn (): array => AvatarCatalog::optionsFor('doctor'),
        ];
    }
}
