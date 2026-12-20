<?php

namespace App\Http\Controllers\NursingCare;

use App\Contracts\NursingCareServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\NursingCare\AdministerMedicationRequest;
use App\Http\Requests\NursingCare\RequestInventoryRestockRequest;
use App\Http\Requests\NursingCare\ResolveNursingAlertRequest;
use App\Http\Requests\NursingCare\StoreEvolutionNoteRequest;
use App\Http\Requests\NursingCare\StoreNursingCareRecordRequest;
use App\Http\Requests\NursingCare\ToggleNursingTaskRequest;
use App\Http\Requests\NursingCare\UpdateVitalsRequest;
use App\Models\NursingAlert;
use App\Models\NursingCareRecord;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NursingCareController extends Controller
{
    public function __construct(
        protected NursingCareServiceInterface $careService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', NursingCareRecord::class);

        /** @var User $user */
        $user = $request->user();
        $shiftId = $request->query('shift_id') ? (int) $request->query('shift_id') : null;
        $search = $request->query('search') ? (string) $request->query('search') : null;

        return Inertia::render(
            'nursing_care/Index',
            $this->careService->getCareWorkspace($user, $shiftId, $search),
        );
    }

    public function store(StoreNursingCareRecordRequest $request): RedirectResponse
    {
        $record = $this->careService->createCareRecord($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Registro de cuidados creado',
            'message' => "{$record->patient_name} ({$record->bed_code}) añadido a la ronda de las {$record->round_time}.",
        ]);

        return to_route('nursing-care.index', ['shift_id' => $record->staff_shift_id]);
    }

    public function toggleTask(ToggleNursingTaskRequest $request, NursingCareRecord $nursingCareRecord): RedirectResponse
    {
        Gate::authorize('update', $nursingCareRecord);

        $validated = $request->validated();

        $this->careService->toggleTask($nursingCareRecord, (string) $validated['task_id']);

        return back();
    }

    public function updateVitals(UpdateVitalsRequest $request, NursingCareRecord $nursingCareRecord): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updated = $this->careService->updateVitals($nursingCareRecord, $user, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Constantes registradas',
            'message' => "Signos vitales de {$updated->patient_name} ({$updated->bed_code}) actualizados.",
        ]);

        return back();
    }

    public function administerMedication(AdministerMedicationRequest $request, NursingCareRecord $nursingCareRecord): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updated = $this->careService->administerMedication($nursingCareRecord, $user, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Medicación administrada',
            'message' => "Dosis registrada en {$updated->patient_name} ({$updated->bed_code}).",
        ]);

        return back();
    }

    public function storeEvolution(StoreEvolutionNoteRequest $request, NursingCareRecord $nursingCareRecord): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updated = $this->careService->addEvolutionNote($nursingCareRecord, $user, (string) $request->validated('note'));

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Nota de evolución guardada',
            'message' => "Hoja de evolución actualizada para {$updated->patient_name}.",
        ]);

        return back();
    }

    public function resolveAlert(ResolveNursingAlertRequest $request, NursingAlert $nursingAlert): RedirectResponse
    {
        Gate::authorize('update', NursingCareRecord::class);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $resolved = $this->careService->resolveAlert(
            $nursingAlert,
            $user,
            isset($validated['resolution_note']) ? (string) $validated['resolution_note'] : null,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Alerta gestionada',
            'message' => "{$resolved->bed_or_scope}: {$resolved->title} marcada como atendida.",
        ]);

        return back();
    }

    public function requestInventoryRestock(RequestInventoryRestockRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $item = $this->careService->requestInventoryRestock($user, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Solicitud a almacén enviada',
            'message' => "Reposición solicitada para {$item->item_name} ({$item->cart_name}).",
        ]);

        return back();
    }

    public function destroy(NursingCareRecord $nursingCareRecord): RedirectResponse
    {
        Gate::authorize('delete', $nursingCareRecord);

        $shiftId = $nursingCareRecord->staff_shift_id;
        $patient = $nursingCareRecord->patient_name;
        $this->careService->deleteCareRecord($nursingCareRecord);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Registro eliminado',
            'message' => "Ronda de {$patient} retirada del turno.",
        ]);

        return to_route('nursing-care.index', ['shift_id' => $shiftId]);
    }
}
