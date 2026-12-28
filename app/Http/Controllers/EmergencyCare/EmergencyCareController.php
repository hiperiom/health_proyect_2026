<?php

namespace App\Http\Controllers\EmergencyCare;

use App\Contracts\EmergencyCareServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmergencyCare\LinkEmergencyPatientRequest;
use App\Http\Requests\EmergencyCare\LookupEmergencyPatientRequest;
use App\Http\Requests\EmergencyCare\StoreEmergencyCareRequest;
use App\Http\Requests\EmergencyCare\UpdateEmergencyCareRequest;
use App\Models\EmergencyCare;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EmergencyCareController extends Controller
{
    public function __construct(
        protected EmergencyCareServiceInterface $emergencyCareService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', EmergencyCare::class);

        /** @var User $actor */
        $actor = $request->user();

        $payload = $this->emergencyCareService->getIndexPayload(
            $request->only(['search', 'status', 'triage_level', 'event_type', 'only_unidentified', 'per_page']),
            $actor,
        );

        return Inertia::render('emergency_care/Index', [
            ...$payload,
            'permissions' => [
                'create' => $actor->can('create', EmergencyCare::class),
                'update' => in_array('emergency-care.update', $actor->permissionSlugs(), true),
                'delete' => in_array('emergency-care.delete', $actor->permissionSlugs(), true),
            ],
        ]);
    }

    public function lookupPatients(LookupEmergencyPatientRequest $request): JsonResponse
    {
        return response()->json([
            'patients' => $this->emergencyCareService->lookupPatients((string) $request->validated('q')),
        ]);
    }

    public function store(StoreEmergencyCareRequest $request): RedirectResponse
    {
        Gate::authorize('create', EmergencyCare::class);

        /** @var User $actor */
        $actor = $request->user();
        $emergencyCare = $this->emergencyCareService->store($request->validated(), $actor);

        $episodeSuffix = $emergencyCare->clinicalEpisode !== null
            ? ' Se vinculó el episodio '.$emergencyCare->clinicalEpisode->episode_code.'.'
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Emergencia registrada',
            'message' => 'Evento '.$emergencyCare->event_code.' registrado correctamente.'.$episodeSuffix,
        ]);

        return to_route('emergency-care.index');
    }

    public function update(UpdateEmergencyCareRequest $request, EmergencyCare $emergencyCare): RedirectResponse
    {
        Gate::authorize('update', $emergencyCare);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->emergencyCareService->update($emergencyCare, $request->validated(), $actor);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Emergencia actualizada',
            'message' => 'Se actualizó el evento '.$updated->event_code.'.',
        ]);

        return to_route('emergency-care.index');
    }

    public function linkPatient(LinkEmergencyPatientRequest $request, EmergencyCare $emergencyCare): RedirectResponse
    {
        Gate::authorize('update', $emergencyCare);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->emergencyCareService->linkPatient($emergencyCare, $request->validated(), $actor);

        $episodeSuffix = $updated->clinicalEpisode !== null
            ? ' Episodio '.$updated->clinicalEpisode->episode_code.' creado en historia clínica.'
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Paciente vinculado',
            'message' => 'El evento '.$updated->event_code.' quedó identificado correctamente.'.$episodeSuffix,
        ]);

        return to_route('emergency-care.index');
    }

    public function destroy(EmergencyCare $emergencyCare): RedirectResponse
    {
        Gate::authorize('delete', $emergencyCare);

        $code = $emergencyCare->event_code;
        $this->emergencyCareService->destroy($emergencyCare);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Registro eliminado',
            'message' => 'El evento '.$code.' fue archivado correctamente.',
        ]);

        return to_route('emergency-care.index');
    }
}
