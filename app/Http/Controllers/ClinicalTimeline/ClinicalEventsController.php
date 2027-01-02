<?php

declare(strict_types=1);

namespace App\Http\Controllers\ClinicalTimeline;

use App\Contracts\ClinicalAddendumServiceInterface;
use App\Contracts\ClinicalAuditServiceInterface;
use App\Contracts\ClinicalEventServiceInterface;
use App\Contracts\ClinicalTimelineQueryServiceInterface;
use App\Enums\AddendumReasonType;
use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalVisibility;
use App\Enums\DiagnosticOrderStatus;
use App\Enums\DiagnosticOrderType;
use App\Enums\MedicalHistoryCategory;
use App\Http\Controllers\Controller;
use App\Models\ClinicalNote;
use App\Models\ClinicalProcedure;
use App\Models\DiagnosticReport;
use App\Models\HospitalAdmission;
use App\Models\MedicalHistory;
use App\Models\MedicalRecord;
use App\Models\Prescription;
use App\Models\VitalSign;
use App\Policies\ClinicalEventPolicy;
use App\Policies\MedicalRecordPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClinicalEventsController extends Controller
{
    public function __construct(
        protected ClinicalEventServiceInterface $eventService,
        protected ClinicalAddendumServiceInterface $addendumService,
        protected ClinicalAuditServiceInterface $auditService,
        protected ClinicalTimelineQueryServiceInterface $timelineQueryService,
        protected ClinicalEventPolicy $eventPolicy,
        protected MedicalRecordPolicy $recordPolicy,
    ) {}

    public function searchPatients(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 401);

        $results = $this->timelineQueryService->searchPatients(
            $actor,
            $request->string('q')->toString(),
        );

        return response()->json(['data' => $results]);
    }

    public function storeNote(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 401);
        abort_unless($this->recordPolicy->view($actor, $medicalRecord), 403);

        $noteType = $request->string('note_type')->toString();
        $isNursingNote = in_array($noteType, ClinicalNoteType::nursingValues(), true);

        if ($isNursingNote) {
            abort_unless($this->eventPolicy->createNursingNote($actor, $medicalRecord), 403, 'Solo Enfermería puede registrar notas de enfermería, MAR o preconsulta.');
        } else {
            abort_unless($this->eventPolicy->createMedicalNote($actor, $medicalRecord, $noteType), 403, 'Solo el Médico puede emitir evoluciones SOAP y diagnósticos.');
        }

        $validated = $request->validate([
            'note_type' => ['required', 'string', Rule::in(ClinicalNoteType::values())],
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'title' => ['required', 'string', 'max:191'],
            'subjective' => ['nullable', 'string', 'max:8000'],
            'objective' => ['nullable', 'string', 'max:8000'],
            'assessment' => ['nullable', 'string', 'max:8000'],
            'plan' => ['nullable', 'string', 'max:8000'],
            'coding_system' => ['nullable', 'string', Rule::in(['ICD-10', 'ICD-11'])],
            'diagnosis_code' => ['nullable', 'string', 'max:30'],
            'diagnosis_name' => ['nullable', 'string', 'max:191'],
            'structured_payload' => ['nullable', 'array'],
            'visibility' => ['nullable', 'string', Rule::in(ClinicalVisibility::values())],
            'sign_now' => ['nullable', 'boolean'],
        ]);

        $note = $this->eventService->storeClinicalNote($medicalRecord, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => $note->signed_at !== null ? 'Nota clínica firmada' : 'Borrador guardado',
            'message' => "Registro {$note->note_code} añadido a la línea de tiempo.",
        ]);

        return back();
    }

    public function updateDraftNote(Request $request, MedicalRecord $medicalRecord, ClinicalNote $clinicalNote): RedirectResponse
    {
        abort_unless((int) $clinicalNote->medical_record_id === (int) $medicalRecord->id, 404);
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->updateDraftNote($actor, $clinicalNote), 403);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:191'],
            'subjective' => ['nullable', 'string', 'max:8000'],
            'objective' => ['nullable', 'string', 'max:8000'],
            'assessment' => ['nullable', 'string', 'max:8000'],
            'plan' => ['nullable', 'string', 'max:8000'],
            'coding_system' => ['nullable', 'string', Rule::in(['ICD-10', 'ICD-11'])],
            'diagnosis_code' => ['nullable', 'string', 'max:30'],
            'diagnosis_name' => ['nullable', 'string', 'max:191'],
            'visibility' => ['nullable', 'string', Rule::in(ClinicalVisibility::values())],
        ]);

        $this->eventService->updateDraftClinicalNote($clinicalNote, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Borrador actualizado',
            'message' => "Se actualizó {$clinicalNote->note_code}.",
        ]);

        return back();
    }

    public function signNote(Request $request, MedicalRecord $medicalRecord, ClinicalNote $clinicalNote): RedirectResponse
    {
        abort_unless((int) $clinicalNote->medical_record_id === (int) $medicalRecord->id, 404);
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->signNote($actor, $clinicalNote), 403);

        $this->eventService->signClinicalNote($clinicalNote, $actor);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Nota firmada e inmutable',
            'message' => "{$clinicalNote->note_code} fue cerrada con sello de integridad.",
        ]);

        return back();
    }

    public function storeVitals(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->recordVitals($actor, $medicalRecord), 403);

        $validated = $request->validate([
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'weight_kg' => ['nullable', 'numeric', 'min:0.3', 'max:450'],
            'height_cm' => ['nullable', 'numeric', 'min:20', 'max:260'],
            'systolic_bp' => ['nullable', 'integer', 'min:40', 'max:320'],
            'diastolic_bp' => ['nullable', 'integer', 'min:20', 'max:200'],
            'heart_rate' => ['nullable', 'integer', 'min:20', 'max:260'],
            'respiratory_rate' => ['nullable', 'integer', 'min:4', 'max:90'],
            'temperature_c' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'spo2' => ['nullable', 'integer', 'min:40', 'max:100'],
            'glucose_mg_dl' => ['nullable', 'numeric', 'min:10', 'max:900'],
            'pain_scale' => ['nullable', 'integer', 'min:0', 'max:10'],
            'triage_level' => ['nullable', 'string', Rule::in(['I', 'II', 'III', 'IV', 'V'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'measured_at' => ['nullable', 'date'],
        ]);

        $vitals = $this->eventService->storeVitalSigns($medicalRecord, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Signos vitales registrados',
            'message' => "Triaje {$vitals->record_code} firmado en la historia clínica.",
        ]);

        return back();
    }

    public function storePrescription(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->createPrescription($actor, $medicalRecord), 403, 'Solo el Médico puede emitir récipes médicos.');

        $validated = $request->validate([
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'coding_system' => ['nullable', 'string', Rule::in(['ICD-10', 'ICD-11'])],
            'diagnosis_code' => ['nullable', 'string', 'max:30'],
            'diagnosis_name' => ['nullable', 'string', 'max:191'],
            'general_instructions' => ['nullable', 'string', 'max:3000'],
            'valid_until' => ['nullable', 'date'],
            'sign_now' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medication_name' => ['required', 'string', 'max:191'],
            'items.*.active_ingredient' => ['nullable', 'string', 'max:191'],
            'items.*.dosage' => ['required', 'string', 'max:100'],
            'items.*.route' => ['nullable', 'string', 'max:60'],
            'items.*.frequency' => ['required', 'string', 'max:120'],
            'items.*.duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'items.*.quantity' => ['nullable', 'string', 'max:60'],
            'items.*.instructions' => ['nullable', 'string', 'max:500'],
            'items.*.is_chronic' => ['nullable', 'boolean'],
        ]);

        $rx = $this->eventService->storePrescription($medicalRecord, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => $rx->signed_at !== null ? 'Récipe emitido y firmado' : 'Borrador de récipe guardado',
            'message' => "Código {$rx->prescription_code} registrado.",
        ]);

        return back();
    }

    public function signPrescription(Request $request, MedicalRecord $medicalRecord, Prescription $prescription): RedirectResponse
    {
        abort_unless((int) $prescription->medical_record_id === (int) $medicalRecord->id, 404);
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->createPrescription($actor, $medicalRecord), 403);

        $this->eventService->signPrescription($prescription, $actor);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Récipe firmado',
            'message' => "{$prescription->prescription_code} listo para impresión/descarga.",
        ]);

        return back();
    }

    public function printPrescription(Request $request, MedicalRecord $medicalRecord, Prescription $prescription): View
    {
        abort_unless((int) $prescription->medical_record_id === (int) $medicalRecord->id, 404);
        $actor = $request->user();
        abort_unless($actor !== null && $this->recordPolicy->view($actor, $medicalRecord), 403);

        $actor->loadMissing('activeRole');
        $slug = ($actor->activeRole ?? $actor->primaryRole())?->slug;
        if ($slug === 'paciente' && $prescription->signed_at === null) {
            abort(403, 'Este récipe aún no está firmado.');
        }

        $prescription->load(['items', 'doctor.user:id,name', 'specialty:id,name', 'signedBy:id,name']);
        $medicalRecord->load(['patient.usersProfile']);

        $this->auditService->record(
            action: 'downloaded_pdf',
            record: $medicalRecord,
            encounterId: $prescription->clinical_episode_id,
            auditable: $prescription,
            actor: $actor,
            context: ['prescription_code' => $prescription->prescription_code],
        );

        return view('clinical.prescription-print', [
            'record' => $medicalRecord,
            'prescription' => $prescription,
            'profile' => $medicalRecord->patient?->usersProfile?->first(),
        ]);
    }

    public function storeDiagnostic(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->orderDiagnostic($actor, $medicalRecord), 403, 'Solo el Médico puede emitir órdenes e informes diagnósticos.');

        $validated = $request->validate([
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'order_type' => ['required', 'string', Rule::in(DiagnosticOrderType::values())],
            'test_name' => ['required', 'string', 'max:191'],
            'loinc_code' => ['nullable', 'string', 'max:32'],
            'order_status' => ['nullable', 'string', Rule::in(DiagnosticOrderStatus::values())],
            'result_summary' => ['nullable', 'string', 'max:8000'],
            'reference_range' => ['nullable', 'string', 'max:160'],
            'abnormal_flag' => ['nullable', 'string', Rule::in(['normal', 'abnormal', 'critical'])],
            'clinical_interpretation' => ['nullable', 'string', 'max:4000'],
            'release_to_patient' => ['nullable', 'boolean'],
            'sign_now' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $report = $this->eventService->storeDiagnosticReport(
            $medicalRecord,
            $actor,
            $validated,
            $request->file('attachment'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Estudio registrado',
            'message' => "Orden {$report->order_code} ({$report->order_status->label()}) añadida.",
        ]);

        return back();
    }

    public function updateDiagnostic(Request $request, MedicalRecord $medicalRecord, DiagnosticReport $diagnosticReport): RedirectResponse
    {
        abort_unless((int) $diagnosticReport->medical_record_id === (int) $medicalRecord->id, 404);
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->updateDiagnostic($actor, $medicalRecord), 403);

        $validated = $request->validate([
            'order_status' => ['required', 'string', Rule::in(DiagnosticOrderStatus::values())],
            'result_summary' => ['nullable', 'string', 'max:8000'],
            'reference_range' => ['nullable', 'string', 'max:160'],
            'abnormal_flag' => ['nullable', 'string', Rule::in(['normal', 'abnormal', 'critical'])],
            'clinical_interpretation' => ['nullable', 'string', 'max:4000'],
            'sign_now' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $this->eventService->updateDiagnosticReport(
            $diagnosticReport,
            $actor,
            $validated,
            $request->file('attachment'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Estudio actualizado',
            'message' => "Se actualizó {$diagnosticReport->order_code}.",
        ]);

        return back();
    }

    public function uploadPatientStudy(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->uploadPatientStudy($actor, $medicalRecord), 403, 'Solo el paciente propietario puede aportar estudios externos.');

        $validated = $request->validate([
            'test_name' => ['required', 'string', 'max:191'],
            'order_type' => ['nullable', 'string', Rule::in(DiagnosticOrderType::values())],
            'study_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $report = $this->eventService->storePatientContributedStudy(
            $medicalRecord,
            $actor,
            $validated,
            $request->file('file'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Estudio aportado',
            'message' => "{$report->order_code} fue cargado y quedó pendiente de validación médica.",
        ]);

        return back();
    }

    public function validatePatientStudy(Request $request, MedicalRecord $medicalRecord, DiagnosticReport $diagnosticReport): RedirectResponse
    {
        abort_unless((int) $diagnosticReport->medical_record_id === (int) $medicalRecord->id, 404);
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->validatePatientStudy($actor, $medicalRecord), 403, 'Solo el Médico puede validar estudios aportados.');

        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['validated', 'rejected'])],
            'validation_notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $this->eventService->validatePatientStudy(
            $diagnosticReport,
            $actor,
            $validated['decision'],
            $validated['validation_notes'] ?? null,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => $validated['decision'] === 'validated' ? 'Estudio validado' : 'Estudio observado',
            'message' => "Se actualizó la validación de {$diagnosticReport->order_code}.",
        ]);

        return back();
    }

    public function releaseToPatient(Request $request, MedicalRecord $medicalRecord, DiagnosticReport $diagnosticReport): RedirectResponse
    {
        abort_unless((int) $diagnosticReport->medical_record_id === (int) $medicalRecord->id, 404);
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->releaseDiagnostic($actor, $medicalRecord), 403);

        $this->eventService->releaseDiagnosticReportToPatient($diagnosticReport, $actor);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Resultado liberado',
            'message' => "El estudio {$diagnosticReport->order_code} ahora es visible para el paciente.",
        ]);

        return back();
    }

    public function downloadAttachment(Request $request, MedicalRecord $medicalRecord, DiagnosticReport $diagnosticReport): StreamedResponse
    {
        abort_unless((int) $diagnosticReport->medical_record_id === (int) $medicalRecord->id, 404);
        $actor = $request->user();
        abort_unless($actor !== null && $this->recordPolicy->view($actor, $medicalRecord), 403);

        $actor->loadMissing('activeRole');
        $slug = ($actor->activeRole ?? $actor->primaryRole())?->slug;
        if (
            $slug === 'paciente'
            && $diagnosticReport->source !== 'patient_contributed'
            && $diagnosticReport->released_to_patient_at === null
        ) {
            abort(403, 'Este resultado aún no ha sido liberado por el médico.');
        }

        $doc = $diagnosticReport->patientDocument;
        abort_unless($doc !== null && Storage::disk($doc->disk)->exists($doc->stored_path), 404);

        $this->auditService->record(
            action: 'downloaded_study',
            record: $medicalRecord,
            auditable: $diagnosticReport,
            actor: $actor,
            context: ['order_code' => $diagnosticReport->order_code],
        );

        return Storage::disk($doc->disk)->download($doc->stored_path, $doc->original_name);
    }

    public function storeHistory(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->manageHistory($actor, $medicalRecord), 403);

        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(MedicalHistoryCategory::values())],
            'title' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:4000'],
            'coding_system' => ['nullable', 'string', Rule::in(['ICD-10', 'ICD-11'])],
            'code' => ['nullable', 'string', 'max:30'],
            'event_date' => ['nullable', 'date'],
            'relative_relationship' => ['nullable', 'string', 'max:60'],
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
        ]);

        $history = $this->eventService->storeMedicalHistory($medicalRecord, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Antecedente registrado',
            'message' => "{$history->history_code} incorporado a la historia.",
        ]);

        return back();
    }

    public function storeAllergy(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->manageAlerts($actor, $medicalRecord), 403);

        $validated = $request->validate([
            'substance' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', Rule::in(['medication', 'food', 'environment', 'biologic', 'other'])],
            'criticality' => ['nullable', 'string', Rule::in(['low', 'high', 'unable_to_assess'])],
            'reaction' => ['nullable', 'string', 'max:255'],
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
        ]);

        $this->eventService->storeAllergy($medicalRecord, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Alergia registrada',
            'message' => 'La alerta fue añadida a la cabecera fija del paciente.',
        ]);

        return back();
    }

    public function storeCondition(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->manageAlerts($actor, $medicalRecord), 403);

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:191'],
            'category' => ['nullable', 'string', Rule::in(['chronic', 'alert', 'problem'])],
            'coding_system' => ['nullable', 'string', Rule::in(['ICD-10', 'ICD-11'])],
            'code' => ['nullable', 'string', 'max:30'],
            'severity' => ['nullable', 'string', Rule::in(['mild', 'moderate', 'severe'])],
            'is_pinned_alert' => ['nullable', 'boolean'],
            'onset_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
        ]);

        $this->eventService->storeCondition($medicalRecord, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Condición / Alerta registrada',
            'message' => 'Se actualizó el resumen de cabecera del paciente.',
        ]);

        return back();
    }

    public function storeAdmission(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->createAdmissionOrProcedure($actor, $medicalRecord), 403, 'Solo el Médico puede registrar ingresos hospitalarios.');

        $validated = $request->validate([
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'ward_or_room' => ['nullable', 'string', 'max:120'],
            'admission_type' => ['nullable', 'string', Rule::in(['inpatient', 'observation', 'icu', 'day_hospital'])],
            'coding_system' => ['nullable', 'string', Rule::in(['ICD-10', 'ICD-11'])],
            'admission_diagnosis_code' => ['nullable', 'string', 'max:30'],
            'admission_diagnosis_name' => ['required', 'string', 'max:191'],
            'discharge_diagnosis_code' => ['nullable', 'string', 'max:30'],
            'discharge_diagnosis_name' => ['nullable', 'string', 'max:191'],
            'epicrisis' => ['nullable', 'string', 'max:8000'],
            'discharge_instructions' => ['nullable', 'string', 'max:4000'],
            'admitted_at' => ['nullable', 'date'],
            'discharged_at' => ['nullable', 'date'],
            'sign_now' => ['nullable', 'boolean'],
        ]);

        $admission = $this->eventService->storeHospitalAdmission($medicalRecord, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Ingreso registrado',
            'message' => "{$admission->admission_code} añadido a la línea de tiempo.",
        ]);

        return back();
    }

    public function storeProcedure(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->eventPolicy->createAdmissionOrProcedure($actor, $medicalRecord), 403, 'Solo el Médico puede registrar cirugías o procedimientos.');

        $validated = $request->validate([
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'hospital_admission_id' => ['nullable', 'integer', 'exists:hospital_admissions,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'procedure_name' => ['required', 'string', 'max:191'],
            'procedure_code_std' => ['nullable', 'string', 'max:40'],
            'anesthesia_type' => ['nullable', 'string', 'max:80'],
            'operative_note' => ['nullable', 'string', 'max:8000'],
            'findings' => ['nullable', 'string', 'max:4000'],
            'complications' => ['nullable', 'string', 'max:2000'],
            'post_op_instructions' => ['nullable', 'string', 'max:4000'],
            'performed_at' => ['nullable', 'date'],
            'sign_now' => ['nullable', 'boolean'],
        ]);

        $procedure = $this->eventService->storeClinicalProcedure($medicalRecord, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Cirugía / procedimiento registrado',
            'message' => "{$procedure->procedure_code} añadido a la línea de tiempo.",
        ]);

        return back();
    }

    public function storeAddendum(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->recordPolicy->view($actor, $medicalRecord), 403);

        $validated = $request->validate([
            'entity_type' => ['required', 'string', Rule::in([
                'clinical_note',
                'vital_sign',
                'prescription',
                'diagnostic_report',
                'hospital_admission',
                'clinical_procedure',
                'medical_history',
            ])],
            'entity_id' => ['required', 'integer'],
            'reason_type' => ['required', 'string', Rule::in(AddendumReasonType::values())],
            'content' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        $amendable = $this->resolveAmendable($validated['entity_type'], (int) $validated['entity_id']);
        abort_unless($amendable !== null, 404);
        abort_unless($this->eventPolicy->createAddendum($actor, $medicalRecord, $amendable), 403, 'No tienes autorización para enmendar este registro.');

        $addendum = $this->addendumService->createAddendum($medicalRecord, $amendable, $actor, [
            'reason_type' => $validated['reason_type'],
            'content' => $validated['content'],
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Adenda firmada',
            'message' => "Adenda {$addendum->addendum_code} vinculada sin alterar el registro original.",
        ]);

        return back();
    }

    public function printSummary(Request $request, MedicalRecord $medicalRecord): View
    {
        $actor = $request->user();
        abort_unless($actor !== null && $this->recordPolicy->view($actor, $medicalRecord), 403);

        $payload = $this->timelineQueryService->getTimelinePayload($actor, $medicalRecord->id);

        $this->auditService->record(
            action: 'downloaded_pdf',
            record: $medicalRecord,
            auditable: $medicalRecord,
            actor: $actor,
            context: ['document' => 'clinical_summary'],
        );

        return view('clinical.record-summary-print', $payload);
    }

    private function resolveAmendable(string $entityType, int $entityId): ?Model
    {
        return match ($entityType) {
            'clinical_note' => ClinicalNote::query()->find($entityId),
            'vital_sign' => VitalSign::query()->find($entityId),
            'prescription' => Prescription::query()->find($entityId),
            'diagnostic_report' => DiagnosticReport::query()->find($entityId),
            'hospital_admission' => HospitalAdmission::query()->find($entityId),
            'clinical_procedure' => ClinicalProcedure::query()->find($entityId),
            'medical_history' => MedicalHistory::query()->find($entityId),
            default => null,
        };
    }
}
