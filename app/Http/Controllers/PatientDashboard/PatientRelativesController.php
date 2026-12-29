<?php

declare(strict_types=1);

namespace App\Http\Controllers\PatientDashboard;

use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Enums\FamilyRelationshipType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\RelativeDelegationReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientDashboard\StorePatientRelativeRequest;
use App\Http\Requests\PatientDashboard\UpdatePatientRelativeDelegationRequest;
use App\Models\PatientRelative;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $user->loadMissing('usersProfile:id,user_id,phone_mobile');

        return Inertia::render('patient_relatives/Index', [
            'relatives' => $this->relativeService->listForPatient($user),
            'summary' => $this->relativeService->summaryForPatient($user),
            'titularPhone' => $user->usersProfile->first()?->phone_mobile,
            ...$this->sharedFormCatalogs(),
        ]);
    }

    public function store(StorePatientRelativeRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->relativeService->registerRelative(
            patient: $user,
            data: $request->validated(),
            supportDocument: $request->file('support_document'),
            ipAddress: $request->ip(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Familiar registrado',
            'message' => $result['passwordSetupSent']
                ? 'El familiar fue creado y vinculado correctamente. Se envió un enlace de activación a su correo electrónico.'
                : 'El familiar fue creado y vinculado correctamente a tu grupo familiar.',
        ]);

        return back();
    }

    public function updateDelegation(UpdatePatientRelativeDelegationRequest $request, PatientRelative $relative): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updated = $this->relativeService->updateDelegation(
            patient: $user,
            relative: $relative,
            data: $request->validated(),
            supportDocument: $request->file('support_document'),
            ipAddress: $request->ip(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => $updated->canManageAppointments() ? 'Gestión delegada activada' : 'Gestión delegada revocada',
            'message' => $updated->canManageAppointments()
                ? 'Ya puedes solicitar y administrar citas en nombre de este familiar.'
                : 'Se deshabilitó la gestión delegada de citas para este familiar.',
        ]);

        return back();
    }

    public function showSupportDocument(Request $request, PatientRelative $relative): StreamedResponse
    {
        Gate::authorize('viewAny', PatientRelative::class);

        /** @var User $user */
        $user = $request->user();

        abort_unless((int) $relative->user_id === (int) $user->id, 403);

        $disk = $relative->support_document_disk ?: 'local';
        $path = (string) ($relative->support_document_path ?? '');

        abort_unless(
            $path !== '' && Storage::disk($disk)->exists($path),
            404,
            'El documento de respaldo no se encuentra disponible.',
        );

        $safeName = preg_replace(
            '/[^A-Za-z0-9._\- ]+/',
            '_',
            basename(trim((string) ($relative->support_document_original_name ?: 'respaldo-delegacion.pdf')))
        ) ?: 'respaldo-delegacion.pdf';

        return Storage::disk($disk)->response($path, $safeName, [
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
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
     *     availableDelegationReasons: list<array{value: string, label: string}>,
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
            'availableDelegationReasons' => RelativeDelegationReason::options(),
            'availableStates' => $this->geoCache->allStates(),
            'availableMunicipalities' => $this->geoCache->allMunicipalities(),
            'today' => now()->toDateString(),
        ];
    }
}
