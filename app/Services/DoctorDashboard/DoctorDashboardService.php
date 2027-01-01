<?php

declare(strict_types=1);

namespace App\Services\DoctorDashboard;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\DoctorDashboardServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\RelativeManagementMode;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\Doctor;
use App\Models\PatientRelative;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class DoctorDashboardService implements DoctorDashboardServiceInterface
{
    /**
     * Statuses the doctor may directly assign from the dashboard.
     *
     * @var list<AppointmentBookingStatus>
     */
    private const ASSIGNABLE_STATUSES = [
        AppointmentBookingStatus::Confirmed,
        AppointmentBookingStatus::Preconsultation,
        AppointmentBookingStatus::InConsultation,
        AppointmentBookingStatus::Completed,
    ];

    public function __construct(
        protected AppointmentLifecycleServiceInterface $lifecycleService,
        protected AppointmentBookingAuditServiceInterface $bookingAudit,
        protected TelemedicineServiceInterface $telemedicineService,
    ) {}

    public function getDashboardPayload(User $actor, ?string $date = null): array
    {
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $clinicNow = CarbonImmutable::now($clinicTimezone);
        $clinicToday = $clinicNow->toDateString();
        $selectedDate = ($date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1)
            ? $date
            : $clinicToday;

        $selectedCarbon = CarbonImmutable::parse($selectedDate, $clinicTimezone)->locale('es');
        $weekdayRaw = $selectedCarbon->translatedFormat('D');
        $weekdayFormatted = ucfirst(rtrim($weekdayRaw, '.')).'. '.$selectedCarbon->format('d/m/Y');

        $actor->loadMissing(['activeHealthCenter:id,name', 'activeAmbulatory:id,name']);
        $isSuperuser = $this->isActingAsSuperuser($actor);
        $doctor = $this->resolveActorDoctor($actor);

        if ($doctor !== null) {
            $doctor->loadMissing([
                'user:id,name',
                'user.usersProfile:id,user_id,first_name,last_name,gender',
            ]);
        }

        $doctorDisplayName = $doctor !== null
            ? $this->formatDoctorLabel($doctor)
            : ($isSuperuser ? 'Vista Superusuario' : null);

        $facilityContext = [
            'healthCenterName' => $actor->activeHealthCenter?->name,
            'branchName' => $actor->activeAmbulatory?->name,
            'doctorName' => $doctorDisplayName,
            'hasDoctorProfile' => $isSuperuser || $doctor !== null,
        ];

        if (! $isSuperuser && $doctor === null) {
            return [
                'clinicToday' => $clinicToday,
                'selectedDate' => $selectedDate,
                'selectedDateFormatted' => $selectedCarbon->format('d/m/Y'),
                'selectedDateWeekdayFormatted' => $weekdayFormatted,
                'facilityContext' => $facilityContext,
                'kpis' => [
                    'todayTotal' => 0,
                    'inPersonToday' => 0,
                    'videoToday' => 0,
                    'inConsultationCount' => 0,
                    'readyForConsultationCount' => 0,
                    'consultationTabCount' => 0,
                    'pendingManagementCount' => 0,
                    'pendingConfirmationCount' => 0,
                    'preconsultationCount' => 0,
                    'completedToday' => 0,
                ],
                'consultationBookings' => [],
                'managementBookings' => [],
                'historyBookings' => [],
            ];
        }

        $dayQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', $selectedDate)
            ->with($this->cardRelations())
            ->orderBy('appointment_time')
            ->orderBy('id');

        $this->applyDoctorScope($dayQuery, $actor, $doctor);

        /** @var Collection<int, AppointmentBooking> $dayBookings */
        $dayBookings = $dayQuery->get();

        $futurePendingQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', '>', $selectedDate)
            ->whereIn('status', ['pending', AppointmentBookingStatus::PendingConfirmation->value])
            ->with($this->cardRelations())
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->limit(60);

        $this->applyDoctorScope($futurePendingQuery, $actor, $doctor);

        /** @var Collection<int, AppointmentBooking> $futurePendingBookings */
        $futurePendingBookings = $futurePendingQuery->get();

        $allBookings = collect()
            ->concat($dayBookings)
            ->concat($futurePendingBookings)
            ->unique('id')
            ->values();

        $representativeMap = $this->buildRepresentativeMap($allBookings);

        $consultationRaw = $dayBookings
            ->filter(fn (AppointmentBooking $booking): bool => $this->belongsInConsultationTab($booking))
            ->sortBy(function (AppointmentBooking $booking): array {
                $status = $booking->statusEnum();
                $priority = match (true) {
                    $status === AppointmentBookingStatus::InConsultation => 0,
                    $status === AppointmentBookingStatus::ReadyForConsultation => 1,
                    default => 2,
                };
                $hasTurn = $booking->arrival_order !== null;

                return [
                    $priority,
                    $hasTurn ? 0 : 1,
                    $hasTurn ? (int) $booking->arrival_order : PHP_INT_MAX,
                    (string) ($booking->appointment_time ?? '99:99'),
                    $booking->id,
                ];
            })
            ->values();

        $managementDayRaw = $dayBookings
            ->filter(function (AppointmentBooking $booking): bool {
                $status = $booking->statusEnum();

                return ! $status->isTerminal() && ! $this->belongsInConsultationTab($booking);
            })
            ->values();

        $managementRaw = collect()
            ->concat($managementDayRaw)
            ->concat($futurePendingBookings)
            ->unique('id')
            ->sortBy(function (AppointmentBooking $booking): array {
                $statusPriority = match ($booking->statusEnum()) {
                    AppointmentBookingStatus::PendingConfirmation => 0,
                    AppointmentBookingStatus::Preconsultation => 1,
                    AppointmentBookingStatus::WaitingAttention => 2,
                    default => 3,
                };

                return [
                    $booking->appointment_date?->toDateString() ?? '9999-12-31',
                    $statusPriority,
                    (string) ($booking->appointment_time ?? '99:99'),
                    $booking->id,
                ];
            })
            ->values();

        $historyRaw = $dayBookings
            ->filter(fn (AppointmentBooking $booking): bool => $booking->statusEnum()->isTerminal())
            ->sortByDesc(function (AppointmentBooking $booking): int {
                $timestamp = $booking->cancelled_at ?? $booking->updated_at ?? $booking->appointment_date;

                return $timestamp instanceof CarbonInterface ? $timestamp->getTimestamp() : 0;
            })
            ->values();

        $consultationCards = $consultationRaw
            ->map(fn (AppointmentBooking $booking): array => $this->mapDoctorBookingCard(
                booking: $booking,
                representativeMap: $representativeMap,
                clinicNow: $clinicNow,
                clinicToday: $clinicToday,
                clinicTimezone: $clinicTimezone,
            ))
            ->values()
            ->all();

        $managementCards = $managementRaw
            ->map(fn (AppointmentBooking $booking): array => $this->mapDoctorBookingCard(
                booking: $booking,
                representativeMap: $representativeMap,
                clinicNow: $clinicNow,
                clinicToday: $clinicToday,
                clinicTimezone: $clinicTimezone,
            ))
            ->values()
            ->all();

        $historyCards = $historyRaw
            ->map(fn (AppointmentBooking $booking): array => $this->mapDoctorBookingCard(
                booking: $booking,
                representativeMap: $representativeMap,
                clinicNow: $clinicNow,
                clinicToday: $clinicToday,
                clinicTimezone: $clinicTimezone,
                includeHistoryMeta: true,
            ))
            ->values()
            ->all();

        $todayTotal = 0;
        $inPersonToday = 0;
        $videoToday = 0;
        $inConsultationCount = 0;
        $readyForConsultationCount = 0;
        $completedToday = 0;

        foreach ($dayBookings as $booking) {
            $status = $booking->statusEnum();
            $modality = $this->resolveModality($booking);

            if (! in_array($status, [
                AppointmentBookingStatus::Cancelled,
                AppointmentBookingStatus::Expired,
                AppointmentBookingStatus::NoShow,
            ], true)) {
                $todayTotal++;

                if ($modality === AppointmentModality::Video) {
                    $videoToday++;
                } else {
                    $inPersonToday++;
                }
            }

            if ($status === AppointmentBookingStatus::InConsultation) {
                $inConsultationCount++;
            } elseif (
                $status === AppointmentBookingStatus::ReadyForConsultation
                || (
                    $modality === AppointmentModality::Video
                    && in_array($status, [AppointmentBookingStatus::Confirmed, AppointmentBookingStatus::WaitingAttention], true)
                )
            ) {
                $readyForConsultationCount++;
            } elseif ($status === AppointmentBookingStatus::Completed) {
                $completedToday++;
            }
        }

        $pendingConfirmationCount = $managementRaw
            ->filter(fn (AppointmentBooking $booking): bool => $booking->statusEnum() === AppointmentBookingStatus::PendingConfirmation)
            ->count();

        $preconsultationCount = $managementRaw
            ->filter(fn (AppointmentBooking $booking): bool => $booking->statusEnum() === AppointmentBookingStatus::Preconsultation)
            ->count();

        return [
            'clinicToday' => $clinicToday,
            'selectedDate' => $selectedDate,
            'selectedDateFormatted' => $selectedCarbon->format('d/m/Y'),
            'selectedDateWeekdayFormatted' => $weekdayFormatted,
            'facilityContext' => $facilityContext,
            'kpis' => [
                'todayTotal' => $todayTotal,
                'inPersonToday' => $inPersonToday,
                'videoToday' => $videoToday,
                'inConsultationCount' => $inConsultationCount,
                'readyForConsultationCount' => $readyForConsultationCount,
                'consultationTabCount' => count($consultationCards),
                'pendingManagementCount' => count($managementCards),
                'pendingConfirmationCount' => $pendingConfirmationCount,
                'preconsultationCount' => $preconsultationCount,
                'completedToday' => $completedToday,
            ],
            'consultationBookings' => $consultationCards,
            'managementBookings' => $managementCards,
            'historyBookings' => $historyCards,
        ];
    }

    public function updateBookingStatus(
        AppointmentBooking $booking,
        User $actor,
        AppointmentBookingStatus $targetStatus,
        ?string $notes = null,
    ): AppointmentBooking {
        $this->assertBookingInActorScope($booking, $actor, 'doctor_update_status');

        if (! in_array($targetStatus, self::ASSIGNABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => 'El estado seleccionado no está permitido desde el panel médico.',
            ]);
        }

        return DB::transaction(function () use ($booking, $actor, $targetStatus, $notes): AppointmentBooking {
            /** @var AppointmentBooking $locked */
            $locked = AppointmentBooking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            $this->assertBookingInActorScope($locked, $actor, 'doctor_update_status');

            $currentStatus = $locked->statusEnum();
            if ($currentStatus->isTerminal()) {
                throw ValidationException::withMessages([
                    'status' => "No se puede modificar una cita en estado terminal («{$currentStatus->label()}»).",
                ]);
            }

            if ($currentStatus === $targetStatus) {
                return $locked;
            }

            $defaultNote = match ($targetStatus) {
                AppointmentBookingStatus::Confirmed => 'Confirmada directamente por el médico desde su panel.',
                AppointmentBookingStatus::Preconsultation => 'Enviada a preconsulta directamente por el médico desde su panel.',
                AppointmentBookingStatus::InConsultation => 'Pasada a consulta por el médico desde su panel.',
                AppointmentBookingStatus::Completed => 'Consulta finalizada por el médico desde su panel.',
            };

            $resolvedNote = ($notes !== null && trim($notes) !== '') ? trim($notes) : $defaultNote;

            return $this->lifecycleService->transitionStatus(
                booking: $locked,
                targetStatus: $targetStatus,
                actor: $actor,
                notes: $resolvedNote,
                bypassSequenceCheck: true,
            );
        });
    }

    public function openVideoRoom(AppointmentBooking $booking, User $actor): TelemedicineSession
    {
        $this->assertBookingInActorScope($booking, $actor, 'open_video_room');

        if ($booking->appointment_modality !== AppointmentModality::Video) {
            throw ValidationException::withMessages([
                'booking' => 'Esta cita no corresponde a una videollamada.',
            ]);
        }

        if (! $booking->isVideoRoomJoinable()) {
            $statusEnum = $booking->statusEnum();
            $message = $statusEnum === AppointmentBookingStatus::PendingConfirmation
                ? 'Confirma la videoconsulta antes de ingresar a la sala.'
                : "No es posible abrir la videollamada en estado «{$statusEnum->label()}».";

            throw ValidationException::withMessages([
                'booking' => $message,
            ]);
        }

        if ($booking->statusEnum() !== AppointmentBookingStatus::InConsultation) {
            $booking = $this->lifecycleService->transitionStatus(
                booking: $booking,
                targetStatus: AppointmentBookingStatus::InConsultation,
                actor: $actor,
                notes: 'Videoconsulta iniciada por el médico desde el panel.',
                bypassSequenceCheck: true,
            );
        }

        return $this->telemedicineService->ensureJoinableSessionForBooking($booking->refresh());
    }

    public function openConsultation(AppointmentBooking $booking, User $actor): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'open_consultation');

        $currentStatus = $booking->statusEnum();
        if ($currentStatus->isTerminal()) {
            throw ValidationException::withMessages([
                'status' => "No se puede iniciar una consulta para una cita en estado «{$currentStatus->label()}».",
            ]);
        }

        if ($currentStatus !== AppointmentBookingStatus::InConsultation) {
            $booking = $this->lifecycleService->transitionStatus(
                booking: $booking,
                targetStatus: AppointmentBookingStatus::InConsultation,
                actor: $actor,
                notes: 'Consulta médica iniciada por el médico desde el panel.',
                bypassSequenceCheck: true,
            );
        }

        return $booking->refresh();
    }

    public function getBookingDetails(AppointmentBooking $booking, User $actor): array
    {
        $this->assertBookingInActorScope($booking, $actor, 'details_viewed');

        $this->bookingAudit->recordDetailsViewed($booking, $actor, 'doctor_dashboard');

        $canViewAudit = $this->isActingAsSuperuser($actor);

        $relations = [
            'patient.usersProfile:id,user_id,first_name,last_name,nacionality,dni,phone_mobile,phone_landline,gender,birth_date,photo_path',
            'bookedBy:id,name',
            'confirmedBy:id,name',
            'checkedInBy:id,name',
            'calledBy:id,name',
            'deferredBy:id,name',
            'rescheduledBy:id,name',
            'cancelledBy:id,name',
            'healthCenter:id,name',
            'ambulatory:id,name',
            'specialty:id,name',
            'doctor.user:id,name',
            'doctor.user.usersProfile:id,user_id,photo_path',
            'appointmentSlot.facilitySpace:id,name,code',
            'appointmentSlot.consultingRoom:id,name,code',
            'attachedDocuments:id,patient_user_id,description,document_date,original_name,mime_type,size_bytes',
        ];

        if ($canViewAudit) {
            $relations[] = 'statusHistories.changedBy:id,name';
        }

        $booking->unsetRelation('statusHistories');
        $booking->loadMissing($relations);

        $statusEnum = $booking->statusEnum();
        $modalityEnum = $this->resolveModality($booking);
        $badge = $this->resolveStatusBadge($statusEnum);

        $profile = $booking->patient?->usersProfile?->first();
        $documentId = 'Sin documento';
        if ($profile !== null && $profile->dni !== null && trim($profile->dni) !== '') {
            $prefix = $profile->nacionality?->value ?? 'V';
            $documentId = "{$prefix}-".trim($profile->dni);
        }

        $doctorProfile = $booking->doctor?->user?->usersProfile?->first();
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $formatDateTime = static fn ($value): ?string => $value !== null
            ? CarbonImmutable::parse($value)->setTimezone($clinicTimezone)->locale('es')->isoFormat('D MMM YYYY, hh:mm A')
            : null;

        $roomLabel = $this->resolveRoomLabel($booking, $modalityEnum);

        $labExams = [];
        if (is_array($booking->lab_exams)) {
            foreach ($booking->lab_exams as $exam) {
                if (is_string($exam) && trim($exam) !== '') {
                    $labExams[] = trim($exam);
                } elseif (is_array($exam)) {
                    $label = $exam['name'] ?? $exam['label'] ?? $exam['title'] ?? null;
                    if (is_string($label) && trim($label) !== '') {
                        $labExams[] = trim($label);
                    }
                }
            }
        }

        $attachedDocuments = $booking->attachedDocuments
            ->map(static fn ($doc): array => [
                'id' => (int) $doc->id,
                'originalName' => (string) ($doc->original_name ?? 'Documento'),
                'description' => $doc->description !== null && trim((string) $doc->description) !== ''
                    ? trim((string) $doc->description)
                    : null,
                'mimeType' => $doc->mime_type ? (string) $doc->mime_type : null,
                'documentDate' => $doc->document_date?->toDateString(),
            ])
            ->values()
            ->all();

        $statusHistories = $canViewAudit
            ? $booking->statusHistories
                ->sortByDesc(static fn (AppointmentBookingStatusHistory $h): string => sprintf(
                    '%012d-%012d',
                    $h->created_at?->getTimestamp() ?? 0,
                    (int) $h->id,
                ))
                ->map(function (AppointmentBookingStatusHistory $history) use ($formatDateTime): array {
                    $descriptor = $this->bookingAudit->describeEvent(
                        (string) $history->event_type,
                        (string) $history->to_status,
                    );

                    return [
                        'id' => (int) $history->id,
                        'eventType' => (string) $history->event_type,
                        'eventLabel' => $descriptor['label'],
                        'eventTone' => $descriptor['tone'],
                        'actionCategory' => (string) ($history->action_category ?: $descriptor['category']),
                        'source' => $history->source,
                        'sourceLabel' => $this->bookingAudit->formatSourceLabel($history->source),
                        'fromStatusLabel' => $history->from_status !== null
                            ? AppointmentBookingStatus::resolve((string) $history->from_status)->label()
                            : null,
                        'toStatusLabel' => AppointmentBookingStatus::resolve((string) $history->to_status)->label(),
                        'changedByName' => $history->changedBy?->name ?? 'Sistema',
                        'changedByRole' => $history->changed_by_role,
                        'changedByRoleLabel' => $this->bookingAudit->formatRoleLabel($history->changed_by_role),
                        'notes' => $history->notes,
                        'changes' => $this->bookingAudit->formatDiffChanges(
                            $history->old_values,
                            $history->new_values,
                        ),
                        'ipAddress' => $history->ip_address,
                        'createdAtFormatted' => $formatDateTime($history->created_at),
                    ];
                })
                ->values()
                ->all()
            : [];

        return [
            'id' => $booking->id,
            'code' => (string) $booking->code,
            'status' => $statusEnum->value,
            'statusLabel' => $statusEnum->label(),
            'statusBadge' => $badge,
            'appointmentDate' => $booking->appointment_date?->toDateString(),
            'appointmentDateFormatted' => $booking->appointment_date !== null
                ? CarbonImmutable::parse($booking->appointment_date->toDateString())->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')
                : null,
            'appointmentTime' => substr((string) $booking->appointment_time, 0, 5),
            'formattedTime' => $this->formatTime12h($booking->appointment_time),
            'modalityLabel' => $modalityEnum->label(),
            'queueNumber' => $booking->queue_number,
            'arrivalOrder' => $booking->arrival_order,
            'sequenceNumber' => $booking->sequence_number,
            'createdAtFormatted' => $formatDateTime($booking->created_at),
            'patientName' => $booking->patient?->name ?? 'Paciente',
            'patientPhotoUrl' => $profile?->photo_url,
            'documentId' => $documentId,
            'patientEmail' => $booking->patient?->email,
            'patientPhone' => $profile?->phone_mobile ?? $profile?->phone_landline,
            'patientGender' => $profile?->gender?->label(),
            'patientBirthDate' => $profile?->birth_date?->toDateString(),
            'bookedByName' => $booking->bookedBy?->name,
            'healthCenterName' => $booking->healthCenter?->name ?? $booking->outpatient_center,
            'branchName' => $booking->ambulatory?->name ?? $booking->outpatient_location,
            'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name ?? 'Especialidad',
            'doctorName' => $booking->doctor !== null
                ? $this->formatDoctorLabel($booking->doctor)
                : ($booking->doctor_name ?? 'Médico por asignar'),
            'doctorPhotoUrl' => $doctorProfile?->photo_url,
            'roomLabel' => $roomLabel,
            'consultationReason' => $booking->consultation_reason,
            'referralNotes' => $booking->referral_notes,
            'labExams' => $labExams,
            'attachedDocuments' => $attachedDocuments,
            'confirmedAtFormatted' => $formatDateTime($booking->confirmed_at),
            'confirmedByName' => $booking->confirmedBy?->name,
            'checkedInAtFormatted' => $formatDateTime($booking->checked_in_at),
            'checkedInByName' => $booking->checkedInBy?->name,
            'calledAtFormatted' => $formatDateTime($booking->called_at),
            'calledByName' => $booking->calledBy?->name,
            'callCount' => (int) ($booking->call_count ?? 0),
            'deferredAtFormatted' => $formatDateTime($booking->deferred_at),
            'deferredByName' => $booking->deferredBy?->name,
            'deferredCount' => (int) ($booking->deferred_count ?? 0),
            'rescheduledAtFormatted' => $formatDateTime($booking->rescheduled_at),
            'rescheduledByName' => $booking->rescheduledBy?->name,
            'cancelledAtFormatted' => $formatDateTime($booking->cancelled_at),
            'cancelledByName' => $booking->cancelledBy?->name,
            'cancellationReason' => $booking->cancellation_reason,
            'canViewAudit' => $canViewAudit,
            'statusHistories' => $statusHistories,
        ];
    }

    private function isActingAsSuperuser(User $actor): bool
    {
        return $actor->activeRole?->slug === Role::SUPERUSER_SLUG;
    }

    private function resolveActorDoctor(User $actor): ?Doctor
    {
        return $actor->doctor()->where('is_active', true)->first()
            ?? $actor->doctor()->first();
    }

    /**
     * @param  Builder<AppointmentBooking>  $query
     */
    private function applyDoctorScope(Builder $query, User $actor, ?Doctor $doctor): void
    {
        if ($this->isActingAsSuperuser($actor)) {
            return;
        }

        if ($doctor === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('doctor_id', $doctor->id);

        if ($actor->active_health_center_id !== null) {
            $query->where('health_center_id', $actor->active_health_center_id);
        }

        if ($actor->active_ambulatory_id !== null) {
            $query->where('ambulatory_id', $actor->active_ambulatory_id);
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function assertBookingInActorScope(AppointmentBooking $booking, User $actor, string $action): void
    {
        if ($this->isActingAsSuperuser($actor)) {
            return;
        }

        $doctor = $this->resolveActorDoctor($actor);

        if ($doctor === null || (int) $booking->doctor_id !== (int) $doctor->id) {
            $reason = 'No tienes permiso para acceder a citas asignadas a otro médico.';
            $this->bookingAudit->recordDeniedAccess(
                booking: $booking,
                actor: $actor,
                action: $action,
                reason: $reason,
                source: 'doctor_dashboard',
            );

            throw new AuthorizationException($reason);
        }

        if (
            $actor->active_health_center_id !== null
            && $booking->health_center_id !== null
            && (int) $booking->health_center_id !== (int) $actor->active_health_center_id
        ) {
            $reason = 'No tienes permiso para gestionar citas de otro centro de salud.';
            $this->bookingAudit->recordDeniedAccess(
                booking: $booking,
                actor: $actor,
                action: $action,
                reason: $reason,
                source: 'doctor_dashboard',
            );

            throw new AuthorizationException($reason);
        }

        if (
            $actor->active_ambulatory_id !== null
            && $booking->ambulatory_id !== null
            && (int) $booking->ambulatory_id !== (int) $actor->active_ambulatory_id
        ) {
            $reason = 'No tienes permiso para gestionar citas de otra sucursal.';
            $this->bookingAudit->recordDeniedAccess(
                booking: $booking,
                actor: $actor,
                action: $action,
                reason: $reason,
                source: 'doctor_dashboard',
            );

            throw new AuthorizationException($reason);
        }
    }

    private function belongsInConsultationTab(AppointmentBooking $booking): bool
    {
        $status = $booking->statusEnum();
        if (in_array($status, [
            AppointmentBookingStatus::InConsultation,
            AppointmentBookingStatus::ReadyForConsultation,
        ], true)) {
            return true;
        }

        $modality = $this->resolveModality($booking);

        return $modality === AppointmentModality::Video
            && in_array($status, [
                AppointmentBookingStatus::Confirmed,
                AppointmentBookingStatus::WaitingAttention,
            ], true);
    }

    private function resolveModality(AppointmentBooking $booking): AppointmentModality
    {
        if ($booking->appointment_modality instanceof AppointmentModality) {
            return $booking->appointment_modality;
        }

        $raw = (string) $booking->appointment_modality;

        return AppointmentModality::tryFrom($raw) ?? AppointmentModality::InPerson;
    }

    /**
     * @return list<string>
     */
    private function cardRelations(): array
    {
        return [
            'patient:id,name,email',
            'patient.usersProfile:id,user_id,first_name,last_name,nacionality,dni,gender,birth_date,photo_path',
            'bookedBy:id,name',
            'bookedBy.usersProfile:id,user_id,first_name,last_name,nacionality,dni',
            'doctor:id,user_id,professional_prefix',
            'doctor.user:id,name',
            'doctor.user.usersProfile:id,user_id,first_name,last_name,gender,photo_path',
            'specialty:id,name',
            'healthCenter:id,name',
            'ambulatory:id,name',
            'appointmentSlot.facilitySpace:id,name,code',
            'appointmentSlot.consultingRoom:id,name,code',
            'telemedicineSession:id,appointment_booking_id,code,status',
        ];
    }

    /**
     * @param  Collection<int, AppointmentBooking>  $bookings
     * @return array<int, array{name: string, document: string|null, isMinorDependent: bool}>
     */
    private function buildRepresentativeMap(Collection $bookings): array
    {
        if (! Schema::hasTable('patient_relatives')) {
            return [];
        }

        $patientIds = $bookings
            ->pluck('patient_user_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($patientIds === []) {
            return [];
        }

        /** @var Collection<int, PatientRelative> $relations */
        $relations = PatientRelative::query()
            ->whereIn('relative_user_id', $patientIds)
            ->whereNull('revoked_at')
            ->with([
                'user:id,name',
                'user.usersProfile:id,user_id,first_name,last_name,nacionality,dni',
            ])
            ->get();

        $map = [];
        foreach ($relations as $relation) {
            if ($relation->user === null) {
                continue;
            }

            $repProfile = $relation->user->usersProfile?->first();
            $repName = $this->formatShortPersonName($repProfile, $relation->user->name);
            $repDoc = null;
            if ($repProfile !== null && $repProfile->dni !== null && trim($repProfile->dni) !== '') {
                $prefix = $repProfile->nacionality?->value ?? 'V';
                $repDoc = "{$prefix}-".trim($repProfile->dni);
            }

            $map[(int) $relation->relative_user_id] = [
                'name' => $repName !== '' ? $repName : $relation->user->name,
                'document' => $repDoc,
                'isMinorDependent' => $relation->management_mode === RelativeManagementMode::MinorDependent,
            ];
        }

        return $map;
    }

    /**
     * @param  array<int, array{name: string, document: string|null, isMinorDependent: bool}>  $representativeMap
     * @return array<string, mixed>
     */
    private function mapDoctorBookingCard(
        AppointmentBooking $booking,
        array $representativeMap,
        CarbonImmutable $clinicNow,
        string $clinicToday,
        string $clinicTimezone,
        bool $includeHistoryMeta = false,
    ): array {
        $statusEnum = $booking->statusEnum();
        $modalityEnum = $this->resolveModality($booking);
        $isVideo = $modalityEnum === AppointmentModality::Video;
        $isTerminal = $statusEnum->isTerminal();

        $patient = $booking->patient;
        $profile = $patient?->usersProfile?->first();

        $patientShortName = $this->formatShortPersonName($profile, $patient?->name ?? 'Paciente');
        $documentId = 'Sin documento';
        if ($profile !== null && $profile->dni !== null && trim($profile->dni) !== '') {
            $prefix = $profile->nacionality?->value ?? 'V';
            $documentId = "{$prefix}-".trim($profile->dni);
        }

        $ageYears = $profile?->birth_date !== null
            ? (int) CarbonImmutable::instance($profile->birth_date)->setTimezone($clinicTimezone)->startOfDay()->diffInYears($clinicNow->startOfDay())
            : null;
        $repEntry = $representativeMap[(int) $booking->patient_user_id] ?? null;
        $isMinor = ($ageYears !== null && $ageYears < 18) || ($repEntry['isMinorDependent'] ?? false);

        $representativeName = null;
        $representativeDocument = null;

        if ($isMinor || $documentId === 'Sin documento') {
            if ($repEntry !== null) {
                $representativeName = $repEntry['name'];
                $representativeDocument = $repEntry['document'];
            } elseif (
                $booking->bookedBy !== null
                && (int) $booking->booked_by_user_id !== (int) $booking->patient_user_id
            ) {
                $bookedByProfile = $booking->bookedBy->usersProfile?->first();
                $shortBookedBy = $this->formatShortPersonName($bookedByProfile, $booking->bookedBy->name);
                $representativeName = $shortBookedBy !== '' ? $shortBookedBy : $booking->bookedBy->name;

                if ($bookedByProfile !== null && $bookedByProfile->dni !== null && trim($bookedByProfile->dni) !== '') {
                    $prefix = $bookedByProfile->nacionality?->value ?? 'V';
                    $representativeDocument = "{$prefix}-".trim($bookedByProfile->dni);
                }
            }
        }

        $dateStr = $booking->appointment_date?->toDateString();
        $dateFormatted = $dateStr !== null
            ? CarbonImmutable::parse($dateStr, $clinicTimezone)->format('d/m/Y')
            : null;

        $timeRaw = substr((string) ($booking->appointment_time ?? ''), 0, 5);
        $hour = $timeRaw !== '' ? (int) explode(':', $timeRaw)[0] : 8;
        $shiftLabel = $hour < 12 ? 'Mañana' : 'Tarde';

        $historyCategory = null;
        $historyEventLabel = null;
        $historyEventDateFormatted = null;

        if ($includeHistoryMeta) {
            $historyCategory = match ($statusEnum) {
                AppointmentBookingStatus::Cancelled => 'cancelled',
                AppointmentBookingStatus::NoShow => 'no_show',
                AppointmentBookingStatus::Expired => 'expired',
                default => 'completed',
            };
            $historyEventLabel = $statusEnum->label();
            $eventTimestamp = $booking->cancelled_at ?? $booking->expired_at ?? $booking->updated_at;
            if ($eventTimestamp instanceof CarbonInterface) {
                $historyEventDateFormatted = CarbonImmutable::instance($eventTimestamp)
                    ->setTimezone($clinicTimezone)
                    ->format('d/m/Y h:i A');
            }
        }

        return [
            'id' => $booking->id,
            'code' => (string) $booking->code,
            'appointmentDate' => $dateStr,
            'appointmentDateFormatted' => $dateFormatted,
            'isToday' => $dateStr === $clinicToday,
            'isFuture' => $dateStr !== null && $dateStr > $clinicToday,
            'appointmentTime' => $timeRaw,
            'formattedTime' => $this->formatTime12h($booking->appointment_time),
            'shiftLabel' => $shiftLabel,
            'status' => $statusEnum->value,
            'statusLabel' => $statusEnum->label(),
            'statusBadge' => $this->resolveStatusBadge($statusEnum),
            'modality' => $modalityEnum->value,
            'modalityLabel' => $modalityEnum->shortLabel(),
            'isVideo' => $isVideo,
            'patientUserId' => $booking->patient_user_id,
            'patientName' => $patientShortName !== '' ? $patientShortName : ($patient?->name ?? 'Paciente'),
            'patientFullName' => $patient?->name ?? 'Paciente',
            'patientPhotoUrl' => $profile?->photo_url,
            'patientGender' => $profile?->gender?->value,
            'patientGenderLabel' => $profile?->gender?->label(),
            'patientAgeLabel' => $this->formatPatientAge($profile?->birth_date, $clinicTimezone),
            'documentId' => $documentId,
            'isMinor' => $isMinor,
            'representativeName' => $representativeName,
            'representativeDocument' => $representativeDocument,
            'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name ?? 'Medicina General',
            'doctorId' => $booking->doctor_id,
            'doctorName' => $booking->doctor !== null
                ? $this->formatDoctorLabel($booking->doctor)
                : ($booking->doctor_name ?? 'Médico asignado'),
            'roomLabel' => $this->resolveRoomLabel($booking, $modalityEnum),
            'healthCenterName' => $booking->healthCenter?->name ?? $booking->outpatient_center,
            'branchName' => $booking->ambulatory?->name ?? $booking->outpatient_location,
            'consultationReason' => $booking->consultation_reason,
            'arrivalOrder' => $booking->arrival_order,
            'queueNumber' => $booking->queue_number,
            'isCheckedIn' => $booking->checked_in_at !== null,
            'telemedicineSessionId' => $booking->telemedicineSession?->id,
            'telemedicineStatus' => $booking->telemedicineSession?->status,
            'canOpenVideoRoom' => $isVideo && $booking->isVideoRoomJoinable(),
            'canOpenConsultation' => ! $isVideo && ! $isTerminal,
            'canAssignConfirmed' => ! $isTerminal && $statusEnum !== AppointmentBookingStatus::Confirmed,
            'canAssignPreconsultation' => ! $isTerminal && $statusEnum !== AppointmentBookingStatus::Preconsultation,
            'canAssignInConsultation' => ! $isTerminal && $statusEnum !== AppointmentBookingStatus::InConsultation,
            'canComplete' => ! $isTerminal && $statusEnum === AppointmentBookingStatus::InConsultation,
            'historyCategory' => $historyCategory,
            'historyEventLabel' => $historyEventLabel,
            'historyEventDateFormatted' => $historyEventDateFormatted,
        ];
    }

    /**
     * @return array{label: string, tone: 'neutral'|'warning'|'primary'|'success'|'danger', category: string}
     */
    private function resolveStatusBadge(AppointmentBookingStatus $status): array
    {
        return match ($status) {
            AppointmentBookingStatus::PendingConfirmation => [
                'label' => 'Por confirmar',
                'tone' => 'warning',
                'category' => 'pending',
            ],
            AppointmentBookingStatus::Confirmed => [
                'label' => 'Confirmada',
                'tone' => 'neutral',
                'category' => 'confirmed',
            ],
            AppointmentBookingStatus::WaitingAttention => [
                'label' => 'En espera',
                'tone' => 'primary',
                'category' => 'waiting',
            ],
            AppointmentBookingStatus::Preconsultation => [
                'label' => 'En preconsulta',
                'tone' => 'warning',
                'category' => 'preconsultation',
            ],
            AppointmentBookingStatus::ReadyForConsultation => [
                'label' => 'Lista para consulta',
                'tone' => 'primary',
                'category' => 'ready',
            ],
            AppointmentBookingStatus::InConsultation => [
                'label' => 'En consulta',
                'tone' => 'success',
                'category' => 'in_consultation',
            ],
            AppointmentBookingStatus::Completed => [
                'label' => 'Finalizada',
                'tone' => 'success',
                'category' => 'completed',
            ],
            AppointmentBookingStatus::Cancelled => [
                'label' => 'Cancelada',
                'tone' => 'danger',
                'category' => 'cancelled',
            ],
            AppointmentBookingStatus::NoShow => [
                'label' => 'No asistió',
                'tone' => 'danger',
                'category' => 'no_show',
            ],
            AppointmentBookingStatus::Expired => [
                'label' => 'Expirada',
                'tone' => 'neutral',
                'category' => 'expired',
            ],
        };
    }

    private function resolveRoomLabel(AppointmentBooking $booking, AppointmentModality $modality): string
    {
        if ($modality === AppointmentModality::Video) {
            return 'Sala Telemedicina';
        }

        return $booking->appointmentSlot?->facilitySpace?->name
            ?? $booking->appointmentSlot?->consultingRoom?->name
            ?? $booking->appointmentSlot?->consulting_room
            ?? $booking->outpatient_location
            ?? 'Por asignar';
    }

    private function formatDoctorLabel(Doctor $doctor): string
    {
        $profile = $doctor->user?->relationLoaded('usersProfile')
            ? $doctor->user->usersProfile->first()
            : null;
        $rawName = $this->formatShortPersonName($profile, $doctor->user?->name ?? 'Médico');
        $cleanName = preg_replace('/^(?:dr\.?|dra\.?|lic\.?|bioan\.?)\s+/i', '', trim($rawName)) ?? $rawName;
        $prefix = $doctor->resolvedPrefix($profile);

        return trim("{$prefix} {$cleanName}");
    }

    private function formatShortPersonName(?UsersProfile $profile, string $fallback): string
    {
        if ($profile !== null) {
            $first = trim(explode(' ', trim((string) $profile->first_name))[0] ?? '');
            $last = trim(explode(' ', trim((string) $profile->last_name))[0] ?? '');
            $combined = trim("{$first} {$last}");
            if ($combined !== '') {
                return $combined;
            }
        }

        return trim($fallback);
    }

    private function formatPatientAge(?CarbonInterface $birthDate, string $clinicTimezone): ?string
    {
        if ($birthDate === null) {
            return null;
        }

        $birth = CarbonImmutable::instance($birthDate)->setTimezone($clinicTimezone)->startOfDay();
        $now = CarbonImmutable::now($clinicTimezone)->startOfDay();
        $years = (int) $birth->diffInYears($now);

        if ($years >= 1) {
            return $years === 1 ? '1 año' : "{$years} años";
        }

        $months = (int) $birth->diffInMonths($now);

        return $months === 1 ? '1 mes' : "{$months} meses";
    }

    private function formatTime12h(?string $time): string
    {
        $trimmed = trim((string) $time);
        if ($trimmed === '') {
            return '--:--';
        }

        if (preg_match('/^(\d{1,2}):(\d{2})/', $trimmed, $matches) === 1) {
            $hour = (int) $matches[1];
            $minute = $matches[2];
            $period = $hour >= 12 ? 'PM' : 'AM';
            $hour12 = $hour % 12;
            if ($hour12 === 0) {
                $hour12 = 12;
            }

            return str_pad((string) $hour12, 2, '0', STR_PAD_LEFT).":{$minute} {$period}";
        }

        return $trimmed;
    }
}
