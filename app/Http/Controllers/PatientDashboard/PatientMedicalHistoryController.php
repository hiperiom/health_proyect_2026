<?php

declare(strict_types=1);

namespace App\Http\Controllers\PatientDashboard;

use App\Contracts\PatientMedicalHistoryServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientDashboard\StorePatientAntecedentRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientMedicalHistoryController extends Controller
{
    public function __construct(
        protected PatientMedicalHistoryServiceInterface $historyService,
        protected PatientRelativeServiceInterface $relativeService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewPatientDashboard');

        /** @var User $actor */
        $actor = $request->user();
        $eligibleBeneficiaries = $this->relativeService->listEligibleBeneficiariesForBooking($actor);

        $requestedBeneficiaryId = $request->integer('beneficiary_user_id') ?: null;
        if ($requestedBeneficiaryId !== null && ! $this->relativeService->canManageBeneficiary($actor, $requestedBeneficiaryId)) {
            abort(403, 'No tienes autorización para consultar los antecedentes de este beneficiario.');
        }

        $targetPatient = $this->relativeService->resolveAuthorizedBeneficiary($actor, $requestedBeneficiaryId);
        $antecedents = $this->historyService->getStructuredAntecedentsForPatient((int) $targetPatient->id);

        return Inertia::render('patient_medical_history/Index', [
            'antecedents' => $antecedents,
            'selectedBeneficiaryId' => (int) $targetPatient->id,
            'selectedBeneficiaryName' => (string) $targetPatient->name,
            'isViewingSelf' => (int) $targetPatient->id === (int) $actor->id,
            'eligibleBeneficiaries' => $eligibleBeneficiaries,
            'today' => now()->toDateString(),
        ]);
    }

    public function store(StorePatientAntecedentRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $beneficiaryId = isset($validated['beneficiary_user_id']) ? (int) $validated['beneficiary_user_id'] : null;

        if ($beneficiaryId !== null && ! $this->relativeService->canManageBeneficiary($actor, $beneficiaryId)) {
            abort(403, 'No tienes autorización para registrar antecedentes para este beneficiario.');
        }

        $targetPatient = $this->relativeService->resolveAuthorizedBeneficiary($actor, $beneficiaryId);
        $type = (string) $validated['type'];

        match ($type) {
            'allergy' => $this->historyService->storePatientAllergy($targetPatient, $actor, $validated),
            'condition' => $this->historyService->storePatientCondition($targetPatient, $actor, $validated),
            'surgery', 'hospitalization', 'medication' => $this->historyService->storePatientHistoryEntry($targetPatient, $actor, $type, $validated),
            default => abort(404),
        };

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Antecedente registrado',
            'message' => 'Tu información quedó visible para tus médicos en consulta y videoconsulta.',
        ]);

        return $this->redirectBackToHistory($targetPatient, $actor);
    }

    public function update(StorePatientAntecedentRequest $request, string $type, int $id): RedirectResponse
    {
        abort_unless(in_array($type, StorePatientAntecedentRequest::VALID_TYPES, true), 404);

        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $beneficiaryId = isset($validated['beneficiary_user_id']) ? (int) $validated['beneficiary_user_id'] : null;

        if ($beneficiaryId !== null && ! $this->relativeService->canManageBeneficiary($actor, $beneficiaryId)) {
            abort(403, 'No tienes autorización para modificar antecedentes de este beneficiario.');
        }

        $targetPatient = $this->relativeService->resolveAuthorizedBeneficiary($actor, $beneficiaryId);

        match ($type) {
            'allergy' => $this->historyService->updatePatientAllergy($targetPatient, $actor, $id, $validated),
            'condition' => $this->historyService->updatePatientCondition($targetPatient, $actor, $id, $validated),
            default => $this->historyService->updatePatientHistoryEntry($targetPatient, $actor, $type, $id, $validated),
        };

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Antecedente actualizado',
            'message' => 'Los cambios se sincronizaron con tu historia clínica.',
        ]);

        return $this->redirectBackToHistory($targetPatient, $actor);
    }

    public function destroy(Request $request, string $type, int $id): RedirectResponse
    {
        Gate::authorize('viewPatientDashboard');
        abort_unless(in_array($type, StorePatientAntecedentRequest::VALID_TYPES, true), 404);

        /** @var User $actor */
        $actor = $request->user();
        $beneficiaryId = $request->integer('beneficiary_user_id') ?: null;

        if ($beneficiaryId !== null && ! $this->relativeService->canManageBeneficiary($actor, $beneficiaryId)) {
            abort(403, 'No tienes autorización para eliminar antecedentes de este beneficiario.');
        }

        $targetPatient = $this->relativeService->resolveAuthorizedBeneficiary($actor, $beneficiaryId);

        match ($type) {
            'allergy' => $this->historyService->deactivatePatientAllergy($targetPatient, $actor, $id),
            'condition' => $this->historyService->deactivatePatientCondition($targetPatient, $actor, $id),
            default => $this->historyService->deletePatientHistoryEntry($targetPatient, $actor, $type, $id),
        };

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Antecedente retirado',
            'message' => 'El registro fue retirado de tus antecedentes activos.',
        ]);

        return $this->redirectBackToHistory($targetPatient, $actor);
    }

    private function redirectBackToHistory(User $targetPatient, User $actor): RedirectResponse
    {
        if ((int) $targetPatient->id !== (int) $actor->id) {
            return redirect()->route('patient-dashboard.medical-history.index', [
                'beneficiary_user_id' => $targetPatient->id,
            ]);
        }

        return redirect()->route('patient-dashboard.medical-history.index');
    }
}
