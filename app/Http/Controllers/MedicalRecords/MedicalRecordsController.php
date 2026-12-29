<?php

namespace App\Http\Controllers\MedicalRecords;

use App\Contracts\MedicalRecordServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\MedicalRecord\StoreClinicalActivityRequest;
use App\Http\Requests\MedicalRecord\StoreClinicalEpisodeRequest;
use App\Http\Requests\MedicalRecord\StoreEmergencySpecialistReferralRequest;
use App\Http\Requests\MedicalRecord\StoreMedicalRecordRequest;
use App\Http\Requests\MedicalRecord\UpdateClinicalEpisodeStatusRequest;
use App\Http\Requests\MedicalRecord\UpdateMedicalRecordRequest;
use App\Http\Resources\MedicalRecord\MedicalRecordResource;
use App\Models\ClinicalEpisode;
use App\Models\MedicalRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class MedicalRecordsController extends Controller
{
    public function __construct(
        protected MedicalRecordServiceInterface $medicalRecordService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', MedicalRecord::class);

        $filters = [
            'search' => $request->string('search')->toString(),
            'status' => $request->string('status', 'all')->toString(),
            'per_page' => $request->integer('per_page', 10),
        ];

        $records = $this->medicalRecordService->paginateRecords($filters);
        $metrics = $this->medicalRecordService->getRegistryMetrics();

        return Inertia::render('medical_records/Index', [
            'records' => MedicalRecordResource::collection($records),
            'metrics' => $metrics,
            'filters' => [
                'search' => $filters['search'],
                'status' => $filters['status'],
            ],
        ]);
    }

    public function lookupPatient(Request $request): JsonResponse
    {
        Gate::authorize('create', MedicalRecord::class);

        $query = $request->string('query')->toString();

        return response()->json(
            $this->medicalRecordService->lookupPatient($query)
        );
    }

    public function store(StoreMedicalRecordRequest $request): RedirectResponse
    {
        $record = $this->medicalRecordService->createRecord(
            $request->user(),
            $request->validated()
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Historia Médica creada',
            'message' => "MRN único asignado: {$record->mrn}",
        ]);

        return to_route('medical-records.show', $record);
    }

    public function show(Request $request, MedicalRecord $medicalRecord): Response
    {
        Gate::authorize('view', $medicalRecord);

        $actor = $request->user();
        Log::channel('security')->info('phi.medical_record_viewed', [
            'actor_id' => $actor?->id,
            'actor_role' => ($actor?->activeRole ?? $actor?->primaryRole())?->slug,
            'medical_record_id' => $medicalRecord->id,
            'patient_user_id' => $medicalRecord->patient_user_id,
            'ip' => $request->ip(),
        ]);

        return Inertia::render(
            'medical_records/Show',
            $this->medicalRecordService->getRecordDetailPayload($medicalRecord)
        );
    }

    public function update(UpdateMedicalRecordRequest $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $this->medicalRecordService->updateRecord($medicalRecord, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Resumen clínico actualizado',
            'message' => "Se actualizó la historia {$medicalRecord->mrn}.",
        ]);

        return back();
    }

    public function destroy(MedicalRecord $medicalRecord): RedirectResponse
    {
        Gate::authorize('delete', $medicalRecord);

        $mrn = $medicalRecord->mrn;
        $this->medicalRecordService->deleteRecord($medicalRecord);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Historia archivada',
            'message' => "La historia {$mrn} fue retirada del listado activo.",
        ]);

        return to_route('medical-records.index');
    }

    public function storeEpisode(StoreClinicalEpisodeRequest $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $episode = $this->medicalRecordService->storeEpisode(
            $medicalRecord,
            $request->user(),
            $request->validated()
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Episodio abierto',
            'message' => "Episodio {$episode->episode_code} ({$episode->episode_type->label()}) registrado.",
        ]);

        return back();
    }

    public function updateEpisodeStatus(
        UpdateClinicalEpisodeStatusRequest $request,
        MedicalRecord $medicalRecord,
        ClinicalEpisode $episode,
    ): RedirectResponse {
        abort_unless($episode->medical_record_id === $medicalRecord->id, 404);

        $updated = $this->medicalRecordService->updateEpisodeStatus($episode, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Estado de episodio actualizado',
            'message' => "{$updated->episode_code} ahora está en estado: {$updated->status->label()}.",
        ]);

        return back();
    }

    public function storeActivity(StoreClinicalActivityRequest $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $activity = $this->medicalRecordService->storeActivity(
            $medicalRecord,
            $request->user(),
            $request->validated()
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Actividad clínica registrada',
            'message' => "{$activity->activity_type->label()} ({$activity->activity_code}) añadida a la historia.",
        ]);

        return back();
    }

    public function storeSpecialistReferral(
        StoreEmergencySpecialistReferralRequest $request,
        MedicalRecord $medicalRecord,
        ClinicalEpisode $episode,
    ): RedirectResponse {
        abort_unless($episode->medical_record_id === $medicalRecord->id, 404);

        $result = $this->medicalRecordService->createSpecialistReferralFromEpisode(
            $medicalRecord,
            $episode,
            $request->user(),
            $request->validated()
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Cita a Especialista agendada',
            'message' => "Cita {$result['booking']->code} creada para {$result['booking']->specialty_name} y vinculada al episodio {$episode->episode_code}.",
        ]);

        return back();
    }
}
