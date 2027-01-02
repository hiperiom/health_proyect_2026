<?php

declare(strict_types=1);

namespace App\Http\Controllers\MedicalConsultation;

use App\Actions\MedicalRecord\ProvisionAppointmentEncounterAction;
use App\Contracts\PatientMedicalHistoryServiceInterface;
use App\Enums\AppointmentModality;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientDashboard\StorePatientAntecedentRequest;
use App\Models\AppointmentBooking;
use App\Models\MedicalRecord;
use App\Models\Role;
use App\Models\User;
use App\Policies\ClinicalEventPolicy;
use App\Services\MedicalConsultation\ConsultationEncounterService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MedicalConsultationController extends Controller
{
    public function __construct(
        protected ProvisionAppointmentEncounterAction $provisionEncounter,
        protected ConsultationEncounterService $encounterService,
        protected ClinicalEventPolicy $eventPolicy,
        protected PatientMedicalHistoryServiceInterface $medicalHistoryService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewMedicalConsultation');

        /** @var User $user */
        $user = $request->user();
        $activeBooking = null;
        $medicalRecord = null;
        $clinicalEpisodeId = null;

        $bookingId = $request->integer('booking') ?: null;
        $recordId = $request->integer('record') ?: null;

        if ($bookingId !== null) {
            $booking = AppointmentBooking::query()
                ->with([
                    'patient:id,name,email',
                    'patient.usersProfile:id,user_id,first_name,last_name,nacionality,dni,gender,birth_date,photo_path',
                    'specialty:id,name',
                    'doctor:id,user_id',
                    'healthCenter:id,name',
                    'ambulatory:id,name',
                    'appointmentSlot.facilitySpace:id,name,code',
                    'appointmentSlot.consultingRoom:id,name,code',
                ])
                ->findOrFail($bookingId);

            $isSuperuser = $user->activeRole?->slug === Role::SUPERUSER_SLUG;
            if (! $isSuperuser && ($booking->doctor === null || (int) $booking->doctor->user_id !== (int) $user->id)) {
                abort(403, 'No tienes permiso para acceder a esta consulta.');
            }

            $context = $this->provisionEncounter->execute($booking, $user);
            $medicalRecord = $context['record'];
            $clinicalEpisodeId = $context['episode']->id;

            $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
            $profile = $booking->patient?->usersProfile?->first();
            $documentId = 'Sin documento';
            if ($profile !== null && $profile->dni !== null && trim($profile->dni) !== '') {
                $prefix = $profile->nacionality?->value ?? 'V';
                $documentId = "{$prefix}-".trim($profile->dni);
            }

            $ageLabel = null;
            $isPediatric = false;
            if ($profile?->birth_date !== null) {
                $birth = CarbonImmutable::instance($profile->birth_date)->setTimezone($clinicTimezone)->startOfDay();
                $now = CarbonImmutable::now($clinicTimezone)->startOfDay();
                $years = (int) $birth->diffInYears($now);
                $isPediatric = $years < 18;
                $ageLabel = $years >= 1
                    ? ($years === 1 ? '1 año' : "{$years} años")
                    : ((int) $birth->diffInMonths($now)).' meses';
            }

            $modalityEnum = $booking->appointment_modality instanceof AppointmentModality
                ? $booking->appointment_modality
                : (AppointmentModality::tryFrom((string) $booking->appointment_modality) ?? AppointmentModality::InPerson);

            $roomLabel = $modalityEnum === AppointmentModality::Video
                ? 'Sala Telemedicina'
                : ($booking->appointmentSlot?->facilitySpace?->name
                    ?? $booking->appointmentSlot?->consultingRoom?->name
                    ?? $booking->appointmentSlot?->consulting_room
                    ?? $booking->outpatient_location
                    ?? 'Por asignar');

            $timeFormatted = '--:--';
            $rawTime = trim((string) ($booking->appointment_time ?? ''));
            if (preg_match('/^(\d{1,2}):(\d{2})/', $rawTime, $matches) === 1) {
                $hour = (int) $matches[1];
                $period = $hour >= 12 ? 'PM' : 'AM';
                $hour12 = $hour % 12 ?: 12;
                $timeFormatted = str_pad((string) $hour12, 2, '0', STR_PAD_LEFT).":{$matches[2]} {$period}";
            }

            $activeBooking = [
                'id' => $booking->id,
                'code' => (string) $booking->code,
                'patientName' => $booking->patient?->name ?? 'Paciente',
                'patientEmail' => $booking->patient?->email ?? '',
                'patientPhotoUrl' => $profile?->photo_url,
                'isPediatric' => $isPediatric,
                'documentId' => $documentId,
                'ageLabel' => $ageLabel,
                'genderLabel' => $profile?->gender?->label(),
                'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name ?? 'Medicina General',
                'medicalSpecialtyId' => $booking->medical_specialty_id,
                'modality' => $modalityEnum->value,
                'modalityLabel' => $modalityEnum->shortLabel(),
                'status' => $booking->statusEnum()->value,
                'statusLabel' => $booking->statusEnum()->label(),
                'consultationReason' => $booking->consultation_reason,
                'formattedDate' => $booking->appointment_date !== null
                    ? CarbonImmutable::parse($booking->appointment_date->toDateString(), $clinicTimezone)->format('d/m/Y')
                    : null,
                'formattedTime' => $timeFormatted,
                'roomLabel' => $roomLabel,
            ];
        } elseif ($recordId !== null) {
            $medicalRecord = MedicalRecord::query()->find($recordId);
        }

        $recordPayload = null;
        $latestVitalsPayload = null;
        $historicalConsultations = [];
        $draftConsultation = null;
        $existingResources = [
            'recipes' => [],
            'estudios' => [],
        ];
        $existingStructuredPrescriptions = [];
        $existingStructuredLabOrders = [];
        $existingStructuredCertificates = [];

        if ($medicalRecord !== null) {
            $medicalRecord->load([
                'patient:id,name,email',
                'patient.usersProfile:id,user_id,nacionality,dni,gender,birth_date',
                'structuredAllergies' => fn ($q) => $q->where('clinical_status', 'active'),
                'prescriptions' => fn ($q) => $q->with(['items', 'doctor.user:id,name', 'author:id,name'])->latest('issued_at')->limit(20),
                'diagnosticReports' => fn ($q) => $q->latest('occurred_at')->limit(20),
            ]);

            $latestVitalsPayload = $this->encounterService->buildLatestVitals($medicalRecord);
            $historicalConsultations = $this->encounterService->buildHistoricalConsultations($medicalRecord);
            $antecedents = $this->medicalHistoryService->getStructuredAntecedentsForPatient((int) $medicalRecord->patient_user_id);

            $activeDraft = $this->encounterService->findActiveDraft($medicalRecord, $bookingId, $clinicalEpisodeId);
            if ($activeDraft !== null) {
                $draftConsultation = $this->encounterService->serializeDraft($activeDraft);
                $existingStructuredPrescriptions = $draftConsultation['prescriptions'];
                $existingStructuredLabOrders = $draftConsultation['labOrders'];
                $existingStructuredCertificates = $draftConsultation['certificates'];
            }

            $recordPayload = [
                'id' => $medicalRecord->id,
                'mrn' => $medicalRecord->mrn,
                'clinicalEpisodeId' => $clinicalEpisodeId,
                'bloodType' => $medicalRecord->blood_type,
                'allergies' => $medicalRecord->structuredAllergies->pluck('substance')->values()->all()
                    ?: ($medicalRecord->allergies ?? []),
                'antecedents' => $antecedents,
            ];

            $existingResources = [
                'recipes' => $medicalRecord->prescriptions->map(static fn ($rx): array => [
                    'id' => 'rx-'.$rx->id,
                    'title' => $rx->prescription_code.' — '.($rx->diagnosis_name ?: 'Récipe médico'),
                    'notes' => $rx->items->map(static fn ($i): string => "{$i->medication_name} {$i->dosage} ({$i->frequency})")->implode(' · '),
                    'createdAt' => $rx->issued_at?->format('d/m/Y H:i') ?? '',
                ])->values()->all(),
                'estudios' => $medicalRecord->diagnosticReports->map(static fn ($dr): array => [
                    'id' => 'dr-'.$dr->id,
                    'title' => $dr->order_code.' — '.$dr->test_name,
                    'notes' => $dr->order_status->label().($dr->result_summary ? ': '.$dr->result_summary : ''),
                    'createdAt' => $dr->occurred_at?->format('d/m/Y H:i') ?? '',
                ])->values()->all(),
            ];
        }

        return Inertia::render('medical_consultation/Index', [
            'activeBooking' => $activeBooking,
            'medicalRecord' => $recordPayload,
            'latestVitals' => $latestVitalsPayload,
            'historicalConsultations' => $historicalConsultations,
            'existingResources' => $existingResources,
            'draftConsultation' => $draftConsultation,
            'existingStructuredPrescriptions' => $existingStructuredPrescriptions,
            'existingStructuredLabOrders' => $existingStructuredLabOrders,
            'existingStructuredCertificates' => $existingStructuredCertificates,
        ]);
    }

    public function validateAntecedent(
        Request $request,
        MedicalRecord $medicalRecord,
        string $type,
        int $id,
    ): JsonResponse {
        Gate::authorize('viewMedicalConsultation');
        abort_unless(in_array($type, StorePatientAntecedentRequest::VALID_TYPES, true), 404);

        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $this->eventPolicy->manageHistory($actor, $medicalRecord),
            403,
            'Solo el Médico puede validar antecedentes clínicos.',
        );

        $this->medicalHistoryService->validatePatientReportedItem($actor, $medicalRecord, $type, $id);

        return response()->json([
            'antecedents' => $this->medicalHistoryService->getStructuredAntecedentsForPatient((int) $medicalRecord->patient_user_id),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function saveDraft(Request $request): JsonResponse
    {
        Gate::authorize('viewMedicalConsultation');

        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateConsultationPayload($request);

        $record = MedicalRecord::query()->findOrFail((int) $validated['medical_record_id']);
        abort_unless($this->eventPolicy->createMedicalNote($actor, $record), 403, 'Solo el Médico puede guardar borradores de consulta médica.');

        $validated['mode'] = 'in_person';
        $draft = $this->encounterService->saveDraft($record, $actor, $validated);

        return response()->json([
            'draft_note_id' => $draft->id,
            'saved_at' => now()->format('h:i A'),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function commit(Request $request): JsonResponse
    {
        Gate::authorize('viewMedicalConsultation');

        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateConsultationPayload($request);

        $record = MedicalRecord::query()->findOrFail((int) $validated['medical_record_id']);
        abort_unless($this->eventPolicy->createMedicalNote($actor, $record), 403, 'Solo el Médico puede registrar y firmar consultas médicas.');

        $validated['mode'] = 'in_person';
        $result = $this->encounterService->commitAndSign($record, $actor, $validated);

        return response()->json($result)->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('viewMedicalConsultation');

        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateConsultationPayload($request);

        $record = MedicalRecord::query()->findOrFail((int) $validated['medical_record_id']);
        abort_unless($this->eventPolicy->createMedicalNote($actor, $record), 403, 'Solo el Médico puede registrar y firmar consultas médicas.');

        $signNow = filter_var($validated['sign_now'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $validated['mode'] = 'in_person';
        $this->encounterService->commitAndSign($record, $actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => $signNow ? 'Consulta guardada y firmada' : 'Borrador de consulta guardado',
            'message' => "Registro incorporado en la historia {$record->mrn}.",
        ]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateConsultationPayload(Request $request): array
    {
        return $request->validate([
            'medical_record_id' => ['required', 'integer', 'exists:medical_records,id'],
            'appointment_booking_id' => ['nullable', 'integer', 'exists:appointment_bookings,id'],
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'vitals' => ['nullable', 'array'],
            'motivo' => ['nullable', 'string', 'max:4000'],
            'enfermedad' => ['nullable', 'string', 'max:8000'],
            'examen' => ['nullable', 'string', 'max:8000'],
            'plan' => ['nullable', 'string', 'max:8000'],
            'diagnoses' => ['nullable', 'array', 'max:25'],
            'diagnoses.*.id' => ['nullable', 'string', 'max:80'],
            'diagnoses.*.name' => ['required', 'string', 'max:191'],
            'diagnoses.*.code' => ['nullable', 'string', 'max:30'],
            'diagnoses.*.desc' => ['nullable', 'string', 'max:1000'],
            'prescriptions' => ['nullable', 'array'],
            'prescriptions.*.title' => ['required', 'string', 'max:191'],
            'prescriptions.*.notes' => ['nullable', 'string', 'max:1000'],
            'diagnostic_orders' => ['nullable', 'array'],
            'diagnostic_orders.*.title' => ['required', 'string', 'max:191'],
            'diagnostic_orders.*.notes' => ['nullable', 'string', 'max:1000'],
            'structured_prescriptions' => ['nullable', 'array', 'max:25'],
            'structured_lab_orders' => ['nullable', 'array', 'max:25'],
            'structured_certificates' => ['nullable', 'array', 'max:25'],
            'sign_now' => ['nullable', 'boolean'],
            'finalize_booking' => ['nullable', 'boolean'],
        ]);
    }
}
