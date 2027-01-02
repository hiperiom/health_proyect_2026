<?php

declare(strict_types=1);

namespace App\Http\Controllers\PreconsultationTriage;

use App\Actions\MedicalRecord\ProvisionAppointmentEncounterAction;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\ClinicalEventServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalVisibility;
use App\Enums\MedicalHistoryCategory;
use App\Http\Controllers\Controller;
use App\Models\AppointmentBooking;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Policies\ClinicalEventPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PreconsultationTriageController extends Controller
{
    public function __construct(
        protected ProvisionAppointmentEncounterAction $provisionEncounter,
        protected ClinicalEventServiceInterface $clinicalEventService,
        protected AppointmentLifecycleServiceInterface $lifecycleService,
        protected ClinicalEventPolicy $eventPolicy,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewPreconsultationTriage');

        /** @var User $actor */
        $actor = $request->user();
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');

        $queueBookings = AppointmentBooking::query()
            ->with([
                'patient:id,name,email',
                'patient.usersProfile:id,user_id,nacionality,dni,birth_date,gender,phone_mobile',
                'specialty:id,name',
                'medicalRecord:id,mrn',
            ])
            ->whereIn('status', [
                AppointmentBookingStatus::Preconsultation->value,
                AppointmentBookingStatus::WaitingAttention->value,
                AppointmentBookingStatus::Confirmed->value,
            ])
            ->orderByRaw("CASE status WHEN 'preconsultation' THEN 1 WHEN 'waiting_attention' THEN 2 ELSE 3 END")
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->limit(25)
            ->get();

        $triageQueue = $queueBookings->map(function (AppointmentBooking $b) use ($clinicTimezone): array {
            $profile = $b->patient?->usersProfile?->first();
            $dni = $profile && filled($profile->dni)
                ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
                : 'Sin documento';

            return [
                'id' => $b->id,
                'code' => (string) $b->code,
                'patientName' => $b->patient?->name ?? 'Paciente',
                'documentId' => $dni,
                'specialtyName' => $b->specialty?->name ?? $b->specialty_name ?? 'Medicina General',
                'status' => $b->statusEnum()->value,
                'statusLabel' => $b->statusEnum()->label(),
                'formattedTime' => $b->appointment_time
                    ? CarbonImmutable::parse($b->appointment_time, $clinicTimezone)->format('h:i A')
                    : '--:--',
                'medicalRecordId' => $b->medical_record_id,
                'mrn' => $b->medicalRecord?->mrn,
            ];
        })->values()->all();

        $activeBookingModel = null;
        $medicalRecord = null;
        $clinicalEpisodeId = null;

        $requestedBookingId = $request->integer('booking') ?: null;
        $requestedRecordId = $request->integer('record') ?: null;

        if ($requestedBookingId !== null) {
            $activeBookingModel = AppointmentBooking::query()
                ->with(['patient.usersProfile', 'specialty:id,name'])
                ->find($requestedBookingId);

            if ($activeBookingModel !== null) {
                $context = $this->provisionEncounter->execute($activeBookingModel, $actor);
                $medicalRecord = $context['record'];
                $clinicalEpisodeId = $context['episode']->id;
            }
        } elseif ($requestedRecordId !== null) {
            $medicalRecord = MedicalRecord::query()->find($requestedRecordId);
        } elseif ($queueBookings->isNotEmpty()) {
            $activeBookingModel = $queueBookings->first();
            $context = $this->provisionEncounter->execute($activeBookingModel, $actor);
            $medicalRecord = $context['record'];
            $clinicalEpisodeId = $context['episode']->id;
        } else {
            $medicalRecord = MedicalRecord::query()->latest('opened_at')->first();
        }

        $recordPayload = null;
        if ($medicalRecord !== null) {
            $medicalRecord->load([
                'patient:id,name,email',
                'patient.usersProfile:id,user_id,first_name,last_name,nacionality,dni,birth_date,gender,phone_mobile',
                'structuredAllergies' => fn ($q) => $q->where('clinical_status', 'active')->latest('recorded_at'),
                'conditions' => fn ($q) => $q->where('clinical_status', 'active')->latest('id'),
                'medicalHistories' => fn ($q) => $q->latest('occurred_at')->limit(30),
                'vitalSigns' => fn ($q) => $q->latest('measured_at')->limit(1),
                'prescriptions' => fn ($q) => $q->with('items')->whereIn('status', ['signed', 'amended'])->latest('issued_at')->limit(5),
            ]);

            $profile = $medicalRecord->patient?->usersProfile?->first();
            $dni = $profile && filled($profile->dni)
                ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
                : 'Sin documento';

            $latestVital = $medicalRecord->vitalSigns->first();

            $recordPayload = [
                'id' => $medicalRecord->id,
                'mrn' => $medicalRecord->mrn,
                'clinicalEpisodeId' => $clinicalEpisodeId,
                'bloodType' => $medicalRecord->blood_type,
                'patient' => [
                    'fullName' => $medicalRecord->patient?->name ?? 'Paciente',
                    'documentId' => $dni,
                    'email' => (string) ($medicalRecord->patient?->email ?? ''),
                    'age' => $profile?->birth_date?->age,
                    'gender' => $profile?->gender?->label() ?? 'N/D',
                    'phone' => (string) ($profile?->phone_mobile ?? ''),
                ],
                'antecedentes' => $medicalRecord->medicalHistories
                    ->map(static fn ($h): array => [
                        'id' => $h->id,
                        'text' => $h->title.($h->description ? ' — '.$h->description : ''),
                        'date' => ($h->event_date ?? $h->occurred_at)?->format('d/m/Y') ?? '',
                    ])->values()->all(),
                'condiciones' => $medicalRecord->conditions
                    ->map(static fn ($c): array => [
                        'id' => $c->id,
                        'text' => $c->display_name,
                        'date' => $c->onset_date?->format('d/m/Y') ?? 'Activa',
                    ])->values()->all(),
                'alergias' => $medicalRecord->structuredAllergies
                    ->map(static fn ($a): array => [
                        'id' => $a->id,
                        'text' => $a->substance.($a->reaction ? ' ('.$a->reaction.')' : ''),
                        'date' => $a->recorded_at?->format('d/m/Y') ?? '',
                    ])->values()->all(),
                'medicamentos' => $medicalRecord->prescriptions
                    ->flatMap(static fn ($rx) => $rx->items->map(static fn ($item): array => [
                        'id' => $item->id,
                        'name' => $item->medication_name,
                        'dosage' => trim($item->dosage.' · '.$item->frequency),
                        'indications' => (string) ($item->instructions ?? ''),
                    ]))
                    ->values()
                    ->all(),
                'latestVitals' => $latestVital ? [
                    'weight' => $latestVital->weight_kg !== null ? (string) $latestVital->weight_kg : '',
                    'height' => $latestVital->height_cm !== null ? (string) $latestVital->height_cm : '',
                    'temperature' => $latestVital->temperature_c !== null ? (string) $latestVital->temperature_c : '',
                    'spo2' => $latestVital->spo2 !== null ? (string) $latestVital->spo2 : '',
                    'heartRate' => $latestVital->heart_rate !== null ? (string) $latestVital->heart_rate : '',
                    'respiratoryRate' => $latestVital->respiratory_rate !== null ? (string) $latestVital->respiratory_rate : '',
                    'glycemia' => $latestVital->glucose_mg_dl !== null ? (string) $latestVital->glucose_mg_dl : '',
                    'systolicBp' => $latestVital->systolic_bp !== null ? (string) $latestVital->systolic_bp : '',
                    'diastolicBp' => $latestVital->diastolic_bp !== null ? (string) $latestVital->diastolic_bp : '',
                ] : null,
            ];
        }

        $activeBookingPayload = $activeBookingModel ? [
            'id' => $activeBookingModel->id,
            'code' => (string) $activeBookingModel->code,
            'status' => $activeBookingModel->statusEnum()->value,
            'statusLabel' => $activeBookingModel->statusEnum()->label(),
            'specialtyName' => $activeBookingModel->specialty?->name ?? $activeBookingModel->specialty_name ?? 'Medicina General',
            'clinicalEpisodeId' => $clinicalEpisodeId,
        ] : null;

        return Inertia::render('preconsultation_triage/Index', [
            'triageQueue' => $triageQueue,
            'activeBooking' => $activeBookingPayload,
            'record' => $recordPayload,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('viewPreconsultationTriage');

        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'medical_record_id' => ['required', 'integer', 'exists:medical_records,id'],
            'appointment_booking_id' => ['nullable', 'integer', 'exists:appointment_bookings,id'],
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
            'triage_level' => ['nullable', 'string', 'in:I,II,III,IV,V'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'new_allergies' => ['nullable', 'array'],
            'new_allergies.*' => ['string', 'max:160'],
            'new_conditions' => ['nullable', 'array'],
            'new_conditions.*' => ['string', 'max:191'],
            'new_histories' => ['nullable', 'array'],
            'new_histories.*' => ['string', 'max:191'],
            'advance_to_ready' => ['nullable', 'boolean'],
        ]);

        $record = MedicalRecord::query()->findOrFail((int) $validated['medical_record_id']);
        abort_unless($this->eventPolicy->recordVitals($actor, $record), 403, 'No tienes permisos clínicos para registrar triaje.');

        $episodeId = isset($validated['clinical_episode_id']) ? (int) $validated['clinical_episode_id'] : null;
        $bookingId = isset($validated['appointment_booking_id']) ? (int) $validated['appointment_booking_id'] : null;

        DB::transaction(function () use ($record, $actor, $validated, $episodeId, $bookingId): void {
            $vitalFields = ['weight_kg', 'height_cm', 'systolic_bp', 'diastolic_bp', 'heart_rate', 'respiratory_rate', 'temperature_c', 'spo2', 'glucose_mg_dl'];
            $hasAnyVital = false;
            foreach ($vitalFields as $field) {
                if (isset($validated[$field]) && $validated[$field] !== '') {
                    $hasAnyVital = true;
                    break;
                }
            }

            if ($hasAnyVital) {
                $this->clinicalEventService->storeVitalSigns($record, $actor, [
                    'clinical_episode_id' => $episodeId,
                    'appointment_booking_id' => $bookingId,
                    'weight_kg' => $validated['weight_kg'] ?? null,
                    'height_cm' => $validated['height_cm'] ?? null,
                    'systolic_bp' => $validated['systolic_bp'] ?? null,
                    'diastolic_bp' => $validated['diastolic_bp'] ?? null,
                    'heart_rate' => $validated['heart_rate'] ?? null,
                    'respiratory_rate' => $validated['respiratory_rate'] ?? null,
                    'temperature_c' => $validated['temperature_c'] ?? null,
                    'spo2' => $validated['spo2'] ?? null,
                    'glucose_mg_dl' => $validated['glucose_mg_dl'] ?? null,
                    'triage_level' => $validated['triage_level'] ?? null,
                    'notes' => $validated['notes'] ?? 'Triaje preconsulta registrado.',
                ]);
            }

            foreach ($validated['new_allergies'] ?? [] as $substance) {
                $clean = trim((string) $substance);
                if ($clean !== '') {
                    $this->clinicalEventService->storeAllergy($record, $actor, [
                        'clinical_episode_id' => $episodeId,
                        'substance' => $clean,
                        'category' => 'medication',
                        'criticality' => 'high',
                    ]);
                }
            }

            foreach ($validated['new_conditions'] ?? [] as $conditionName) {
                $clean = trim((string) $conditionName);
                if ($clean !== '') {
                    $this->clinicalEventService->storeCondition($record, $actor, [
                        'clinical_episode_id' => $episodeId,
                        'display_name' => $clean,
                        'category' => 'chronic',
                    ]);
                }
            }

            $historyItems = [];
            foreach ($validated['new_histories'] ?? [] as $historyTitle) {
                $clean = trim((string) $historyTitle);
                if ($clean === '') {
                    continue;
                }
                $historyItems[] = $clean;
                if ($this->eventPolicy->manageHistory($actor, $record)) {
                    $this->clinicalEventService->storeMedicalHistory($record, $actor, [
                        'clinical_episode_id' => $episodeId,
                        'category' => MedicalHistoryCategory::Personal->value,
                        'title' => $clean,
                    ]);
                }
            }

            // Record preconsultation verification note (internal check hidden from patient)
            $summaryParts = [];
            if ($hasAnyVital) {
                $summaryParts[] = 'Signos vitales registrados y firmados.';
            }
            if (! empty($validated['new_allergies'])) {
                $summaryParts[] = 'Alergias verificadas/actualizadas: '.count($validated['new_allergies']).'.';
            }
            if (! empty($validated['new_conditions'])) {
                $summaryParts[] = 'Condiciones agregadas: '.count($validated['new_conditions']).'.';
            }
            if ($historyItems !== []) {
                $summaryParts[] = 'Antecedentes reportados: '.implode('; ', $historyItems).'.';
            }

            $this->clinicalEventService->storeClinicalNote($record, $actor, [
                'note_type' => ClinicalNoteType::PreconsultationCheck->value,
                'clinical_episode_id' => $episodeId,
                'appointment_booking_id' => $bookingId,
                'title' => 'Verificación Preconsulta / Triaje',
                'objective' => implode(' ', $summaryParts) ?: 'Triaje completado sin observaciones adicionales.',
                'visibility' => ClinicalVisibility::ClinicalInternal->value,
                'sign_now' => true,
            ]);

            if (filter_var($validated['advance_to_ready'] ?? true, FILTER_VALIDATE_BOOLEAN) && $bookingId !== null) {
                $booking = AppointmentBooking::query()->find($bookingId);
                if (
                    $booking !== null
                    && in_array($booking->statusEnum(), [
                        AppointmentBookingStatus::Confirmed,
                        AppointmentBookingStatus::WaitingAttention,
                        AppointmentBookingStatus::Preconsultation,
                    ], true)
                ) {
                    $this->lifecycleService->transitionStatus(
                        booking: $booking,
                        targetStatus: AppointmentBookingStatus::ReadyForConsultation,
                        actor: $actor,
                        notes: 'Triaje preconsulta completado.',
                        bypassSequenceCheck: true,
                    );
                }
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Triaje guardado en HCE',
            'message' => "Constantes y verificación preconsulta firmadas en {$record->mrn}.",
        ]);

        return back();
    }
}
