<?php

declare(strict_types=1);

namespace App\Http\Controllers\PatientDashboard;

use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Enums\FamilyRelationshipType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientDashboard\StorePatientRelativeRequest;
use App\Models\PatientRelative;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientRelativesController extends Controller
{
    public function __construct(
        protected PatientRelativeServiceInterface $relativeService,
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', PatientRelative::class);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('patient_relatives/Index', [
            'relatives' => $this->relativeService->listForPatient($user),
            'summary' => $this->relativeService->summaryForPatient($user),
            ...$this->sharedFormCatalogs(),
        ]);
    }

    public function store(StorePatientRelativeRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->relativeService->registerRelative($user, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Familiar registrado',
            'message' => 'El familiar fue creado y vinculado correctamente a tu grupo familiar.',
        ]);
        Inertia::flash('temporary_password', $result['temporaryPassword']);

        return back();
    }

    public function destroy(Request $request, PatientRelative $relative): RedirectResponse
    {
        Gate::authorize('delete', $relative);

        /** @var User $user */
        $user = $request->user();

        $this->relativeService->unlinkRelative($user, $relative);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Familiar desvinculado',
            'message' => 'Se eliminó el vínculo familiar de tu lista manteniendo el historial del usuario.',
        ]);

        return to_route('patient-dashboard.relatives.index');
    }

    public function familyTree(Request $request): Response
    {
        Gate::authorize('viewAny', PatientRelative::class);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('patient_relatives/FamilyTree', [
            'tree' => $this->relativeService->buildFamilyTree($user),
            ...$this->sharedFormCatalogs(),
        ]);
    }

    /**
     * @return array{
     *     availableRelationships: list<array{value: string, label: string, uniquePerPatient: bool}>,
     *     availableNacionalities: list<array{value: string, label: string}>,
     *     availableGenders: list<array{value: string, label: string}>,
     *     availableStates: array<int, array{id: int, name: string}>,
     *     availableMunicipalities: array<int, array{id: int, name: string, state_id: int|null}>,
     *     today: string
     * }
     */
    private function sharedFormCatalogs(): array
    {
        return [
            'availableRelationships' => array_map(
                static fn (FamilyRelationshipType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'uniquePerPatient' => $type->isUniquePerPatient(),
                ],
                FamilyRelationshipType::cases()
            ),
            'availableNacionalities' => array_map(
                static fn (Nacionality $nacionality): array => [
                    'value' => $nacionality->value,
                    'label' => $nacionality->label(),
                ],
                Nacionality::cases()
            ),
            'availableGenders' => array_map(
                static fn (Gender $gender): array => [
                    'value' => $gender->value,
                    'label' => $gender->label(),
                ],
                Gender::cases()
            ),
            'availableStates' => $this->geoCache->allStates(),
            'availableMunicipalities' => $this->geoCache->allMunicipalities(),
            'today' => now()->toDateString(),
        ];
    }
}
