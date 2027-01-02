<?php

declare(strict_types=1);

namespace App\Services\DoctorDashboard;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\AppointmentNotificationServiceInterface;
use App\Contracts\DoctorDashboardServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\AppointmentNotificationEvent;
use App\Enums\ClinicalRecordStatus;
use App\Enums\MedicalHistoryCategory;
use App\Enums\RelativeManagementMode;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\AppointmentSlot;
use App\Models\ClinicalNote;
use App\Models\DiagnosticReport;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\NonWorkingDay;
use App\Models\PatientRelative;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Models\UsersProfile;
use App\Models\VitalSign;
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
        AppointmentBookingStatus::ReadyForConsultation,
        AppointmentBookingStatus::InConsultation,
        AppointmentBookingStatus::Completed,
    ];

    public function __construct(
        protected AppointmentLifecycleServiceInterface $lifecycleService,
        protected AppointmentBookingAuditServiceInterface $bookingAudit,
        protected TelemedicineServiceInterface $telemedicineService,
        protected AppointmentNotificationServiceInterface $appointmentNotifications,
    ) {}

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
                AppointmentBookingStatus::ReadyForConsultation => 'Pasada a lista de atención por el médico desde su panel.',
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

    public function getHomeDashboardPayload(
        User $actor,
        ?string $date = null,
        ?string $month = null,
        string $historyRange = '7d',
    ): array {
        $normalizedRange = in_array($historyRange, ['today', '7d', '30d'], true)
            ? $historyRange
            : '7d';

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $clinicNow = CarbonImmutable::now($clinicTimezone);
        $clinicToday = $clinicNow->toDateString();

        $selectedDate = ($date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1)
            ? $date
            : $clinicToday;

        $selectedCarbon = CarbonImmutable::parse($selectedDate, $clinicTimezone)->locale('es');
        $weekdayRaw = $selectedCarbon->translatedFormat('D');
        $weekdayFormatted = ucfirst(rtrim($weekdayRaw, '.')).', '.$selectedCarbon->format('d/m/Y');

        $monthCarbon = ($month !== null && preg_match('/^\d{4}-\d{2}$/', $month) === 1)
            ? CarbonImmutable::createFromFormat('Y-m', $month, $clinicTimezone)->startOfMonth()->locale('es')
            : $selectedCarbon->startOfMonth()->locale('es');

        $currentHour = (int) $clinicNow->format('G');
        $greetingLabel = match (true) {
            $currentHour < 12 => '¡Buen día',
            $currentHour < 19 => '¡Buenas tardes',
            default => '¡Buenas noches',
        };

        $actor->loadMissing(['activeHealthCenter:id,name', 'activeAmbulatory:id,name']);
        $isSuperuser = $this->isActingAsSuperuser($actor);
        $doctor = $this->resolveActorDoctor($actor);

        $doctorSpecialties = [];
        if ($doctor !== null) {
            $doctor->loadMissing([
                'user:id,name',
                'user.usersProfile:id,user_id,first_name,last_name,gender',
                'specialties:id,name,is_active',
                'branchSpecialtyAssignments:id,doctor_id,ambulatory_id,medical_specialty_id',
            ]);

            $activeBranchId = $actor->active_ambulatory_id ? (int) $actor->active_ambulatory_id : null;
            $branchSpecIds = $activeBranchId !== null
                ? $doctor->branchSpecialtyAssignments
                    ->where('ambulatory_id', $activeBranchId)
                    ->pluck('medical_specialty_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all()
                : [];

            $doctorSpecialties = $doctor->specialties
                ->filter(static fn ($spec): bool => (bool) $spec->is_active)
                ->when(
                    $branchSpecIds !== [],
                    static fn (Collection $specs): Collection => $specs->filter(
                        static fn ($spec): bool => in_array((int) $spec->id, $branchSpecIds, true),
                    ),
                )
                ->pluck('name')
                ->filter()
                ->values()
                ->all();
        }

        $doctorDisplayName = $doctor !== null
            ? $this->formatDoctorLabel($doctor)
            : ($isSuperuser ? 'Vista Superusuario' : null);

        $facilityContext = [
            'healthCenterName' => $actor->activeHealthCenter?->name,
            'branchName' => $actor->activeAmbulatory?->name,
            'doctorName' => $doctorDisplayName,
            'hasDoctorProfile' => $isSuperuser || $doctor !== null,
            'specialties' => $doctorSpecialties,
            'licenseNumber' => $doctor?->license_number,
            'greetingLabel' => $greetingLabel,
        ];

        $emptyCalendarMonth = [
            'yearMonth' => $monthCarbon->format('Y-m'),
            'label' => ucfirst($monthCarbon->translatedFormat('F Y')),
            'shortLabel' => ucfirst($monthCarbon->translatedFormat('F')).' '.$monthCarbon->format('Y'),
            'consultationDaysCount' => 0,
            'daysWithActivity' => [],
        ];

        if (! $isSuperuser && $doctor === null) {
            return [
                'clinicToday' => $clinicToday,
                'selectedDate' => $selectedDate,
                'selectedDateFormatted' => $selectedCarbon->format('d/m/Y'),
                'selectedDateWeekdayFormatted' => $weekdayFormatted,
                'historyRange' => $normalizedRange,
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
                    'newPatientsCount' => 0,
                    'newPatientsTodayCount' => 0,
                    'newPatientsDeltaPct' => null,
                    'historyTotalCount' => 0,
                ],
                'consultationBookings' => [],
                'managementBookings' => [],
                'historyBookings' => [],
                'calendarMonth' => $emptyCalendarMonth,
                'upcomingActivities' => [],
            ];
        }

        $homeRelations = array_merge($this->cardRelations(), [
            'appointmentSlot:id,visibility,consulting_room,consulting_room_id,facility_space_id',
            'telemedicineSession:id,appointment_booking_id,code,status,started_at,ended_at',
            'attachedDocuments:id,patient_user_id,description,document_date,original_name,mime_type',
        ]);

        // Replace earlier telemedicineSession select to include started_at & ended_at
        $homeRelations = array_values(array_filter(
            $homeRelations,
            static fn (string $rel): bool => $rel !== 'telemedicineSession:id,appointment_booking_id,code,status',
        ));

        $dayQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', $selectedDate)
            ->with($homeRelations)
            ->orderBy('appointment_time')
            ->orderBy('id');

        $this->applyDoctorScope($dayQuery, $actor, $doctor);

        /** @var Collection<int, AppointmentBooking> $dayBookings */
        $dayBookings = $dayQuery->get();

        $futurePendingQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', '>', $selectedDate)
            ->whereIn('status', ['pending', AppointmentBookingStatus::PendingConfirmation->value])
            ->with($homeRelations)
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->limit(60);

        $this->applyDoctorScope($futurePendingQuery, $actor, $doctor);

        /** @var Collection<int, AppointmentBooking> $futurePendingBookings */
        $futurePendingBookings = $futurePendingQuery->get();

        $historyStart = match ($normalizedRange) {
            'today' => $selectedDate,
            '30d' => $selectedCarbon->subDays(29)->toDateString(),
            default => $selectedCarbon->subDays(6)->toDateString(),
        };

        $historyQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', '>=', $historyStart)
            ->whereDate('appointment_date', '<=', $selectedDate)
            ->whereIn('status', AppointmentBookingStatus::terminalValues())
            ->with($homeRelations)
            ->orderByDesc('appointment_date')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(60);

        $this->applyDoctorScope($historyQuery, $actor, $doctor);

        /** @var Collection<int, AppointmentBooking> $historyRaw */
        $historyRaw = $historyQuery->get();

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

        $allBookings = collect()
            ->concat($dayBookings)
            ->concat($futurePendingBookings)
            ->concat($historyRaw)
            ->unique('id')
            ->values();

        $representativeMap = $this->buildRepresentativeMap($allBookings);
        $clinicalContext = $this->buildClinicalBatchContext($allBookings, $historyRaw, $clinicTimezone);

        $consultationCards = $consultationRaw
            ->map(fn (AppointmentBooking $booking): array => $this->enrichHomeBookingCard(
                base: $this->mapDoctorBookingCard(
                    booking: $booking,
                    representativeMap: $representativeMap,
                    clinicNow: $clinicNow,
                    clinicToday: $clinicToday,
                    clinicTimezone: $clinicTimezone,
                ),
                booking: $booking,
                clinicalContext: $clinicalContext,
                clinicTimezone: $clinicTimezone,
                includeHistoryMeta: false,
            ))
            ->values()
            ->all();

        $managementCards = $managementRaw
            ->map(fn (AppointmentBooking $booking): array => $this->enrichHomeBookingCard(
                base: $this->mapDoctorBookingCard(
                    booking: $booking,
                    representativeMap: $representativeMap,
                    clinicNow: $clinicNow,
                    clinicToday: $clinicToday,
                    clinicTimezone: $clinicTimezone,
                ),
                booking: $booking,
                clinicalContext: $clinicalContext,
                clinicTimezone: $clinicTimezone,
                includeHistoryMeta: false,
            ))
            ->values()
            ->all();

        $historyCards = $historyRaw
            ->map(fn (AppointmentBooking $booking): array => $this->enrichHomeBookingCard(
                base: $this->mapDoctorBookingCard(
                    booking: $booking,
                    representativeMap: $representativeMap,
                    clinicNow: $clinicNow,
                    clinicToday: $clinicToday,
                    clinicTimezone: $clinicTimezone,
                    includeHistoryMeta: true,
                ),
                booking: $booking,
                clinicalContext: $clinicalContext,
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

        $newPatientStats = $this->computeNewPatientsStats($actor, $doctor, $selectedCarbon);
        $calendarMonth = $this->buildCalendarMonthSummary($actor, $doctor, $monthCarbon);
        $upcomingActivities = $this->buildUpcomingActivities($actor, $doctor, $clinicToday, $clinicTimezone);

        return [
            'clinicToday' => $clinicToday,
            'selectedDate' => $selectedDate,
            'selectedDateFormatted' => $selectedCarbon->format('d/m/Y'),
            'selectedDateWeekdayFormatted' => $weekdayFormatted,
            'historyRange' => $normalizedRange,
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
                'newPatientsCount' => $newPatientStats['weekCount'],
                'newPatientsTodayCount' => $newPatientStats['todayCount'],
                'newPatientsDeltaPct' => $newPatientStats['deltaPct'],
                'historyTotalCount' => count($historyCards),
            ],
            'consultationBookings' => $consultationCards,
            'managementBookings' => $managementCards,
            'historyBookings' => $historyCards,
            'calendarMonth' => $calendarMonth,
            'upcomingActivities' => $upcomingActivities,
        ];
    }

    /**
     * @param  Collection<int, AppointmentBooking>  $allBookings
     * @param  Collection<int, AppointmentBooking>  $historyBookings
     * @return array{
     *     recordsByPatient: array<int, MedicalRecord>,
     *     vitalsByBooking: array<int, VitalSign>,
     *     latestVitalByRecord: array<int, VitalSign>,
     *     notesByBooking: array<int, ClinicalNote>,
     *     notesByEpisode: array<int, ClinicalNote>,
     *     notesByRecord: array<int, Collection<int, ClinicalNote>>,
     *     prescriptionsByBooking: array<int, Collection<int, Prescription>>,
     *     prescriptionsByEpisode: array<int, Collection<int, Prescription>>,
     *     prescriptionsByRecord: array<int, Collection<int, Prescription>>,
     *     diagnosticsByBooking: array<int, Collection<int, DiagnosticReport>>
     * }
     */
    private function buildClinicalBatchContext(
        Collection $allBookings,
        Collection $historyBookings,
        string $clinicTimezone,
    ): array {
        $empty = [
            'recordsByPatient' => [],
            'vitalsByBooking' => [],
            'latestVitalByRecord' => [],
            'notesByBooking' => [],
            'notesByEpisode' => [],
            'notesByRecord' => [],
            'prescriptionsByBooking' => [],
            'prescriptionsByEpisode' => [],
            'prescriptionsByRecord' => [],
            'diagnosticsByBooking' => [],
        ];

        $patientIds = $allBookings->pluck('patient_user_id')->filter()->unique()->values()->all();
        if ($patientIds === [] || ! Schema::hasTable('medical_records')) {
            return $empty;
        }

        $recordQuery = MedicalRecord::query()->whereIn('patient_user_id', $patientIds);
        $eagerRelations = [];
        if (Schema::hasTable('patient_allergies')) {
            $eagerRelations['structuredAllergies'] = static fn ($q) => $q
                ->whereNotIn('clinical_status', ['resolved', 'inactive'])
                ->latest('recorded_at');
        }
        if (Schema::hasTable('patient_conditions')) {
            $eagerRelations['conditions'] = static fn ($q) => $q
                ->where('clinical_status', 'active')
                ->orderByDesc('is_pinned_alert')
                ->orderByDesc('id');
        }
        if (Schema::hasTable('medical_histories')) {
            $eagerRelations['medicalHistories'] = static fn ($q) => $q
                ->whereIn('category', [
                    MedicalHistoryCategory::Surgical->value,
                    MedicalHistoryCategory::Hospitalization->value,
                    MedicalHistoryCategory::Pharmacological->value,
                ])
                ->orderByDesc('event_date')
                ->orderByDesc('id');
        }
        if ($eagerRelations !== []) {
            $recordQuery->with($eagerRelations);
        }

        /** @var Collection<int, MedicalRecord> $records */
        $records = $recordQuery->get();
        $recordsByPatient = [];
        foreach ($records as $record) {
            $recordsByPatient[(int) $record->patient_user_id] = $record;
        }

        $recordIds = $records->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        if ($recordIds === []) {
            $empty['recordsByPatient'] = $recordsByPatient;

            return $empty;
        }

        $vitalsByBooking = [];
        $latestVitalByRecord = [];
        if (Schema::hasTable('vital_signs')) {
            $vitals = VitalSign::query()
                ->whereIn('medical_record_id', $recordIds)
                ->with('author:id,name')
                ->orderByDesc('measured_at')
                ->orderByDesc('id')
                ->limit(300)
                ->get();

            foreach ($vitals as $vital) {
                $recId = (int) $vital->medical_record_id;
                if (! isset($latestVitalByRecord[$recId])) {
                    $latestVitalByRecord[$recId] = $vital;
                }
                if ($vital->appointment_booking_id !== null) {
                    $bId = (int) $vital->appointment_booking_id;
                    if (! isset($vitalsByBooking[$bId])) {
                        $vitalsByBooking[$bId] = $vital;
                    }
                }
            }
        }

        $notesByBooking = [];
        $notesByEpisode = [];
        $notesByRecord = [];
        if (Schema::hasTable('clinical_notes')) {
            $notes = ClinicalNote::query()
                ->whereIn('medical_record_id', $recordIds)
                ->with([
                    'doctor:id,user_id,professional_prefix',
                    'doctor.user:id,name',
                    'doctor.user.usersProfile:id,user_id,first_name,last_name,gender',
                ])
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(300)
                ->get();

            foreach ($notes as $note) {
                $recId = (int) $note->medical_record_id;
                $notesByRecord[$recId] ??= collect();
                $notesByRecord[$recId]->push($note);

                if ($note->appointment_booking_id !== null) {
                    $bId = (int) $note->appointment_booking_id;
                    if (! isset($notesByBooking[$bId])) {
                        $notesByBooking[$bId] = $note;
                    }
                }
                if ($note->clinical_episode_id !== null) {
                    $epId = (int) $note->clinical_episode_id;
                    if (! isset($notesByEpisode[$epId])) {
                        $notesByEpisode[$epId] = $note;
                    }
                }
            }
        }

        $prescriptionsByBooking = [];
        $prescriptionsByEpisode = [];
        $prescriptionsByRecord = [];
        if (Schema::hasTable('prescriptions')) {
            $rxQuery = Prescription::query()
                ->whereIn('medical_record_id', $recordIds)
                ->orderByDesc('issued_at')
                ->orderByDesc('id')
                ->limit(200);

            if (Schema::hasTable('prescription_items')) {
                $rxQuery->with('items:id,prescription_id,medication_name,dosage,frequency,is_chronic');
            }

            $prescriptions = $rxQuery->get();
            foreach ($prescriptions as $rx) {
                $recId = (int) $rx->medical_record_id;
                $prescriptionsByRecord[$recId] ??= collect();
                $prescriptionsByRecord[$recId]->push($rx);

                if ($rx->appointment_booking_id !== null) {
                    $bId = (int) $rx->appointment_booking_id;
                    $prescriptionsByBooking[$bId] ??= collect();
                    $prescriptionsByBooking[$bId]->push($rx);
                }
                if ($rx->clinical_episode_id !== null) {
                    $epId = (int) $rx->clinical_episode_id;
                    $prescriptionsByEpisode[$epId] ??= collect();
                    $prescriptionsByEpisode[$epId]->push($rx);
                }
            }
        }

        $diagnosticsByBooking = [];
        $historyBookingIds = $historyBookings->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        if ($historyBookingIds !== [] && Schema::hasTable('diagnostic_reports')) {
            $reports = DiagnosticReport::query()
                ->whereIn('appointment_booking_id', $historyBookingIds)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->get();

            foreach ($reports as $report) {
                if ($report->appointment_booking_id !== null) {
                    $bId = (int) $report->appointment_booking_id;
                    $diagnosticsByBooking[$bId] ??= collect();
                    $diagnosticsByBooking[$bId]->push($report);
                }
            }
        }

        unset($clinicTimezone);

        return [
            'recordsByPatient' => $recordsByPatient,
            'vitalsByBooking' => $vitalsByBooking,
            'latestVitalByRecord' => $latestVitalByRecord,
            'notesByBooking' => $notesByBooking,
            'notesByEpisode' => $notesByEpisode,
            'notesByRecord' => $notesByRecord,
            'prescriptionsByBooking' => $prescriptionsByBooking,
            'prescriptionsByEpisode' => $prescriptionsByEpisode,
            'prescriptionsByRecord' => $prescriptionsByRecord,
            'diagnosticsByBooking' => $diagnosticsByBooking,
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $clinicalContext
     * @return array<string, mixed>
     */
    private function enrichHomeBookingCard(
        array $base,
        AppointmentBooking $booking,
        array $clinicalContext,
        string $clinicTimezone,
        bool $includeHistoryMeta,
    ): array {
        /** @var MedicalRecord|null $record */
        $record = $clinicalContext['recordsByPatient'][(int) $booking->patient_user_id] ?? null;
        $recordId = $record?->id ?? $booking->medical_record_id;
        $mrn = $record?->mrn;

        /** @var VitalSign|null $vital */
        $vital = $clinicalContext['vitalsByBooking'][(int) $booking->id]
            ?? ($record !== null ? ($clinicalContext['latestVitalByRecord'][(int) $record->id] ?? null) : null);

        $vitalsPayload = null;
        $preconsultationVitalsSummary = null;
        if ($vital !== null) {
            $bp = ($vital->systolic_bp !== null && $vital->diastolic_bp !== null)
                ? "{$vital->systolic_bp}/{$vital->diastolic_bp} mmHg"
                : null;
            $hr = $vital->heart_rate !== null ? "{$vital->heart_rate} lpm" : null;
            $temp = $vital->temperature_c !== null ? number_format((float) $vital->temperature_c, 1, '.', '').' °C' : null;
            $spo2 = $vital->spo2 !== null ? "{$vital->spo2}%" : null;
            $measuredAtFormatted = $vital->measured_at !== null
                ? CarbonImmutable::instance($vital->measured_at)->setTimezone($clinicTimezone)->locale('es')->isoFormat('D MMM YYYY, hh:mm A')
                : null;

            $vitalsPayload = [
                'bp' => $bp,
                'hr' => $hr,
                'temp' => $temp,
                'spo2' => $spo2,
                'triageLevel' => $vital->triage_level,
                'notes' => $vital->notes,
                'authorName' => $vital->author?->name,
                'measuredAtFormatted' => $measuredAtFormatted,
            ];

            $parts = array_filter([
                $bp !== null ? "TA {$bp}" : null,
                $hr !== null ? "FC {$hr}" : null,
                $temp !== null ? "Temp. {$temp}" : null,
                $spo2 !== null ? "SpO2 {$spo2}" : null,
            ]);
            if ($parts !== []) {
                $preconsultationVitalsSummary = implode(' · ', $parts);
            }
        }

        // Allergies from structured PatientAllergy + MedicalRecord.allergies JSON
        $allergies = [];
        $seenAllergies = [];
        if ($record !== null && $record->relationLoaded('structuredAllergies')) {
            foreach ($record->structuredAllergies as $item) {
                $substance = trim((string) $item->substance);
                if ($substance === '') {
                    continue;
                }
                $key = mb_strtolower($substance);
                if (! isset($seenAllergies[$key])) {
                    $seenAllergies[$key] = true;
                    $allergies[] = [
                        'substance' => $substance,
                        'criticality' => (string) ($item->criticality ?? 'medium'),
                        'isPatientReported' => $item->recorded_by_role === 'paciente',
                    ];
                }
            }
        }
        if ($record !== null && is_array($record->allergies)) {
            foreach ($record->allergies as $rawAllergy) {
                $substance = is_string($rawAllergy) ? trim($rawAllergy) : '';
                if ($substance === '') {
                    continue;
                }
                $key = mb_strtolower($substance);
                if (! isset($seenAllergies[$key])) {
                    $seenAllergies[$key] = true;
                    $allergies[] = [
                        'substance' => $substance,
                        'criticality' => 'high',
                        'isPatientReported' => false,
                    ];
                }
            }
        }

        // Pre-existing conditions, surgeries & hospitalizations from structured EHR tables
        $conditions = [];
        if ($record !== null && $record->relationLoaded('conditions')) {
            foreach ($record->conditions as $cond) {
                $name = trim((string) $cond->display_name);
                if ($name === '') {
                    continue;
                }
                $conditions[] = [
                    'name' => $name,
                    'severity' => $cond->severity,
                    'isPatientReported' => $cond->recorded_by_role === 'paciente',
                ];
            }
        }

        $surgeries = [];
        $hospitalizations = [];
        $historyMedications = [];
        if ($record !== null && $record->relationLoaded('medicalHistories')) {
            foreach ($record->medicalHistories as $hist) {
                $title = trim((string) $hist->title);
                if ($title === '') {
                    continue;
                }
                $entry = [
                    'title' => $title,
                    'year' => $hist->event_date?->format('Y'),
                    'isPatientReported' => $hist->author_role_slug === 'paciente' && $hist->signed_at === null,
                ];
                match ($hist->category) {
                    MedicalHistoryCategory::Surgical => $surgeries[] = $entry,
                    MedicalHistoryCategory::Hospitalization => $hospitalizations[] = $entry,
                    MedicalHistoryCategory::Pharmacological => $historyMedications[] = trim(
                        $hist->description ? "{$title} ({$hist->description})" : $title
                    ),
                    default => null,
                };
            }
        }

        // Current medications: MedicalRecord.chronic_medications + MedicalHistory(pharmacological) + latest Prescription items
        $medications = [];
        $seenMeds = [];
        foreach (array_merge(
            $record !== null && is_array($record->chronic_medications) ? $record->chronic_medications : [],
            $historyMedications,
        ) as $rawMed) {
            $medText = is_string($rawMed) ? trim($rawMed) : '';
            if ($medText === '') {
                continue;
            }
            $key = mb_strtolower($medText);
            if (! isset($seenMeds[$key])) {
                $seenMeds[$key] = true;
                $medications[] = $medText;
            }
        }
        if ($record !== null) {
            /** @var Collection<int, Prescription>|null $recordRx */
            $recordRx = $clinicalContext['prescriptionsByRecord'][(int) $record->id] ?? null;
            if ($recordRx !== null) {
                foreach ($recordRx->take(2) as $rx) {
                    if (! $rx->relationLoaded('items')) {
                        continue;
                    }
                    foreach ($rx->items as $rxItem) {
                        $label = trim(implode(' ', array_filter([
                            trim((string) $rxItem->medication_name),
                            trim((string) $rxItem->dosage),
                            $rxItem->frequency ? "({$rxItem->frequency})" : null,
                        ])));
                        if ($label === '') {
                            continue;
                        }
                        $key = mb_strtolower($label);
                        if (! isset($seenMeds[$key]) && count($medications) < 6) {
                            $seenMeds[$key] = true;
                            $medications[] = $label;
                        }
                    }
                }
            }
        }

        // Last control (previous ClinicalNote not belonging to this booking)
        $lastControl = null;
        if ($record !== null) {
            /** @var Collection<int, ClinicalNote>|null $recordNotes */
            $recordNotes = $clinicalContext['notesByRecord'][(int) $record->id] ?? null;
            if ($recordNotes !== null) {
                /** @var ClinicalNote|null $prevNote */
                $prevNote = $recordNotes->first(
                    static fn (ClinicalNote $n): bool => (int) ($n->appointment_booking_id ?? 0) !== (int) $booking->id,
                );
                if ($prevNote !== null) {
                    $prevDoctor = $prevNote->doctor !== null
                        ? $this->formatDoctorLabel($prevNote->doctor)
                        : null;
                    $lastControl = [
                        'doctorName' => $prevDoctor,
                        'dateFormatted' => $prevNote->occurred_at !== null
                            ? CarbonImmutable::instance($prevNote->occurred_at)->setTimezone($clinicTimezone)->locale('es')->isoFormat('D MMM YYYY')
                            : null,
                        'referenceCode' => $prevNote->note_code,
                        'diagnosisLabel' => $prevNote->diagnosis_name
                            ? trim(($prevNote->diagnosis_code ? "{$prevNote->diagnosis_code} " : '').$prevNote->diagnosis_name)
                            : null,
                    ];
                }
            }
        }

        // Encounter note (for Tab 3 History)
        /** @var ClinicalNote|null $encounterNote */
        $encounterNote = $clinicalContext['notesByBooking'][(int) $booking->id]
            ?? ($booking->clinical_episode_id !== null
                ? ($clinicalContext['notesByEpisode'][(int) $booking->clinical_episode_id] ?? null)
                : null);

        $clinicalNotePayload = null;
        if ($encounterNote !== null) {
            $rawSystem = trim((string) ($encounterNote->coding_system ?? ''));
            $codingSystem = ($rawSystem === '' || in_array(strtolower($rawSystem), ['icd-11', 'icd11', 'cie-11', 'cie11'], true))
                ? 'CIE-11'
                : strtoupper($rawSystem);

            $clinicalNotePayload = [
                'id' => (int) $encounterNote->id,
                'noteCode' => (string) $encounterNote->note_code,
                'status' => $encounterNote->status->value,
                'statusLabel' => $encounterNote->status->label(),
                'isDraft' => $encounterNote->status === ClinicalRecordStatus::Draft,
                'codingSystem' => $codingSystem,
                'diagnosisCode' => $encounterNote->diagnosis_code,
                'diagnosisName' => $encounterNote->diagnosis_name,
                'title' => (string) $encounterNote->title,
                'signedAtFormatted' => $encounterNote->signed_at !== null
                    ? CarbonImmutable::instance($encounterNote->signed_at)->setTimezone($clinicTimezone)->locale('es')->isoFormat('D MMM YYYY, hh:mm A')
                    : null,
            ];
        }

        // Encounter prescriptions
        /** @var Collection<int, Prescription> $encounterRx */
        $encounterRx = $clinicalContext['prescriptionsByBooking'][(int) $booking->id]
            ?? ($booking->clinical_episode_id !== null
                ? ($clinicalContext['prescriptionsByEpisode'][(int) $booking->clinical_episode_id] ?? collect())
                : collect());

        $prescriptionsPayload = $encounterRx->map(static fn (Prescription $rx): array => [
            'id' => (int) $rx->id,
            'code' => (string) $rx->prescription_code,
            'status' => $rx->status->value,
        ])->values()->all();

        // Encounter diagnostic orders
        /** @var Collection<int, DiagnosticReport> $encounterDiagnostics */
        $encounterDiagnostics = $clinicalContext['diagnosticsByBooking'][(int) $booking->id] ?? collect();
        $diagnosticsPayload = $encounterDiagnostics->map(static fn (DiagnosticReport $diag): array => [
            'id' => (int) $diag->id,
            'code' => (string) $diag->order_code,
            'testName' => (string) $diag->test_name,
            'orderType' => $diag->order_type->value,
        ])->values()->all();

        // Attached documents
        $attachedDocs = $booking->relationLoaded('attachedDocuments')
            ? $booking->attachedDocuments->map(static fn ($doc): array => [
                'id' => (int) $doc->id,
                'originalName' => (string) ($doc->original_name ?? 'Documento'),
                'description' => $doc->description !== null && trim((string) $doc->description) !== ''
                    ? trim((string) $doc->description)
                    : null,
                'mimeType' => $doc->mime_type ? (string) $doc->mime_type : null,
            ])->values()->all()
            : [];

        $slotVisibility = null;
        $slotVisibilityLabel = null;
        if ($booking->relationLoaded('appointmentSlot') && $booking->appointmentSlot?->visibility instanceof SlotVisibility) {
            $slotVisibility = $booking->appointmentSlot->visibility->value;
            $slotVisibilityLabel = $booking->appointmentSlot->visibility->label();
        }

        $telemedicineDurationMinutes = null;
        if (
            $booking->relationLoaded('telemedicineSession')
            && $booking->telemedicineSession?->started_at !== null
            && $booking->telemedicineSession?->ended_at !== null
        ) {
            $telemedicineDurationMinutes = max(
                1,
                (int) round($booking->telemedicineSession->started_at->diffInMinutes($booking->telemedicineSession->ended_at)),
            );
        }

        $statusEnum = $booking->statusEnum();
        $isTerminal = $statusEnum->isTerminal();

        $historyFilterCategory = null;
        if ($includeHistoryMeta) {
            if ($statusEnum === AppointmentBookingStatus::Completed) {
                $historyFilterCategory = ($clinicalNotePayload !== null && $clinicalNotePayload['isDraft'])
                    ? 'draft_pending'
                    : 'signed';
            } else {
                $historyFilterCategory = 'missed_or_cancelled';
            }
        }

        return array_merge($base, [
            'medicalRecordId' => $recordId !== null ? (int) $recordId : null,
            'mrn' => $mrn,
            'slotVisibility' => $slotVisibility,
            'slotVisibilityLabel' => $slotVisibilityLabel,
            'canPassToReady' => ! $isTerminal && $statusEnum !== AppointmentBookingStatus::ReadyForConsultation && $statusEnum !== AppointmentBookingStatus::InConsultation,
            'canReschedule' => ! $isTerminal,
            'canCancel' => ! $isTerminal,
            'attachedDocuments' => $attachedDocs,
            'preconsultationVitalsSummary' => $preconsultationVitalsSummary,
            'clinicalSnapshot' => [
                'vitals' => $vitalsPayload,
                'allergies' => $allergies,
                'conditions' => $conditions,
                'surgeries' => $surgeries,
                'hospitalizations' => $hospitalizations,
                'currentMedications' => $medications,
                'lastControl' => $lastControl,
            ],
            'clinicalNote' => $clinicalNotePayload,
            'prescriptions' => $prescriptionsPayload,
            'diagnosticOrders' => $diagnosticsPayload,
            'telemedicineDurationMinutes' => $telemedicineDurationMinutes,
            'isRescheduled' => $booking->rescheduled_at !== null,
            'historyFilterCategory' => $historyFilterCategory,
        ]);
    }

    /**
     * @return array{weekCount: int, todayCount: int, deltaPct: int|null}
     */
    private function computeNewPatientsStats(
        User $actor,
        ?Doctor $doctor,
        CarbonImmutable $selectedCarbon,
    ): array {
        $selectedDateStr = $selectedCarbon->toDateString();
        $weekStart = $selectedCarbon->subDays(6)->toDateString();
        $prevWeekStart = $selectedCarbon->subDays(13)->toDateString();
        $prevWeekEnd = $selectedCarbon->subDays(7)->toDateString();

        $query = AppointmentBooking::query()
            ->select('patient_user_id', DB::raw('MIN(appointment_date) as first_date'))
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->groupBy('patient_user_id');

        $this->applyDoctorScope($query, $actor, $doctor);

        $rows = $query->get();

        $todayCount = 0;
        $weekCount = 0;
        $prevWeekCount = 0;

        foreach ($rows as $row) {
            $firstDateRaw = $row->first_date ?? null;
            if ($firstDateRaw === null) {
                continue;
            }
            $firstDate = substr((string) $firstDateRaw, 0, 10);

            if ($firstDate === $selectedDateStr) {
                $todayCount++;
            }
            if ($firstDate >= $weekStart && $firstDate <= $selectedDateStr) {
                $weekCount++;
            } elseif ($firstDate >= $prevWeekStart && $firstDate <= $prevWeekEnd) {
                $prevWeekCount++;
            }
        }

        $deltaPct = $prevWeekCount > 0
            ? (int) round((($weekCount - $prevWeekCount) / $prevWeekCount) * 100)
            : null;

        return [
            'weekCount' => $weekCount,
            'todayCount' => $todayCount,
            'deltaPct' => $deltaPct,
        ];
    }

    /**
     * @return array{
     *     yearMonth: string,
     *     label: string,
     *     shortLabel: string,
     *     consultationDaysCount: int,
     *     daysWithActivity: array<string, array{bookingsCount: int, videoCount: int, slotsCount: int}>
     * }
     */
    private function buildCalendarMonthSummary(
        User $actor,
        ?Doctor $doctor,
        CarbonImmutable $monthCarbon,
    ): array {
        $startStr = $monthCarbon->startOfMonth()->toDateString();
        $endStr = $monthCarbon->endOfMonth()->toDateString();

        $days = [];

        $bookingQuery = AppointmentBooking::query()
            ->select([
                'appointment_date',
                'appointment_modality',
                DB::raw('COUNT(*) as total'),
            ])
            ->whereDate('appointment_date', '>=', $startStr)
            ->whereDate('appointment_date', '<=', $endStr)
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->groupBy('appointment_date', 'appointment_modality');

        $this->applyDoctorScope($bookingQuery, $actor, $doctor);

        foreach ($bookingQuery->get() as $row) {
            $dateRaw = $row->appointment_date instanceof CarbonInterface
                ? $row->appointment_date->toDateString()
                : substr((string) $row->appointment_date, 0, 10);

            if ($dateRaw === '') {
                continue;
            }

            $days[$dateRaw] ??= [
                'bookingsCount' => 0,
                'videoCount' => 0,
                'slotsCount' => 0,
            ];

            $count = (int) ($row->total ?? 0);
            $days[$dateRaw]['bookingsCount'] += $count;

            $modVal = $row->appointment_modality instanceof AppointmentModality
                ? $row->appointment_modality->value
                : (string) $row->appointment_modality;
            if ($modVal === AppointmentModality::Video->value) {
                $days[$dateRaw]['videoCount'] += $count;
            }
        }

        if (Schema::hasTable('appointment_slots')) {
            $slotQuery = AppointmentSlot::query()
                ->select([
                    'slot_date',
                    DB::raw('COUNT(*) as total'),
                ])
                ->whereDate('slot_date', '>=', $startStr)
                ->whereDate('slot_date', '<=', $endStr)
                ->where('slot_type', SlotType::Attention->value)
                ->groupBy('slot_date');

            if (! $this->isActingAsSuperuser($actor)) {
                if ($doctor !== null) {
                    $slotQuery->where('doctor_id', $doctor->id);
                } else {
                    $slotQuery->whereRaw('1 = 0');
                }
                if ($actor->active_health_center_id !== null) {
                    $slotQuery->where('health_center_id', $actor->active_health_center_id);
                }
                if ($actor->active_ambulatory_id !== null) {
                    $slotQuery->where('ambulatory_id', $actor->active_ambulatory_id);
                }
            }

            foreach ($slotQuery->get() as $row) {
                $dateRaw = $row->slot_date instanceof CarbonInterface
                    ? $row->slot_date->toDateString()
                    : substr((string) $row->slot_date, 0, 10);

                if ($dateRaw === '') {
                    continue;
                }

                $days[$dateRaw] ??= [
                    'bookingsCount' => 0,
                    'videoCount' => 0,
                    'slotsCount' => 0,
                ];
                $days[$dateRaw]['slotsCount'] += (int) ($row->total ?? 0);
            }
        }

        ksort($days);

        return [
            'yearMonth' => $monthCarbon->format('Y-m'),
            'label' => ucfirst($monthCarbon->translatedFormat('F Y')),
            'shortLabel' => ucfirst($monthCarbon->translatedFormat('F')).' de '.$monthCarbon->format('Y'),
            'consultationDaysCount' => count($days),
            'daysWithActivity' => $days,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildUpcomingActivities(
        User $actor,
        ?Doctor $doctor,
        string $clinicToday,
        string $clinicTimezone,
    ): array {
        $endStr = CarbonImmutable::parse($clinicToday, $clinicTimezone)->addDays(7)->toDateString();

        $query = AppointmentBooking::query()
            ->whereDate('appointment_date', '>=', $clinicToday)
            ->whereDate('appointment_date', '<=', $endStr)
            ->whereIn('status', AppointmentBookingStatus::activeValues())
            ->with([
                'patient:id,name',
                'patient.usersProfile:id,user_id,first_name,last_name',
                'ambulatory:id,name',
                'appointmentSlot.facilitySpace:id,name',
                'appointmentSlot.consultingRoom:id,name',
                'telemedicineSession:id,appointment_booking_id,status',
            ])
            ->orderByRaw("CASE WHEN appointment_modality = 'video' THEN 0 ELSE 1 END")
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->limit(6);

        $this->applyDoctorScope($query, $actor, $doctor);

        return $query->get()
            ->map(function (AppointmentBooking $booking) use ($clinicToday, $clinicTimezone): array {
                $modality = $this->resolveModality($booking);
                $isVideo = $modality === AppointmentModality::Video;
                $profile = $booking->patient?->usersProfile?->first();
                $shortPatient = $this->formatShortPersonName($profile, $booking->patient?->name ?? 'Paciente');
                $dateStr = $booking->appointment_date?->toDateString();
                $dateLabel = $dateStr === $clinicToday
                    ? 'Hoy'
                    : ($dateStr !== null
                        ? CarbonImmutable::parse($dateStr, $clinicTimezone)->locale('es')->isoFormat('ddd D MMM')
                        : '');
                $timeFormatted = $this->formatTime12h($booking->appointment_time);
                $roomLabel = $this->resolveRoomLabel($booking, $modality);

                $title = $isVideo
                    ? "Telemedicina: {$shortPatient}"
                    : "Consulta: {$shortPatient}";

                $subtitleParts = [];
                if ($isVideo) {
                    $subtitleParts[] = $booking->telemedicineSession?->status === 'active'
                        ? 'Sala OpenVidu activa'
                        : 'Sala OpenVidu lista';
                } else {
                    $subtitleParts[] = $roomLabel;
                }
                if ($booking->arrival_order !== null) {
                    $subtitleParts[] = "Turno #{$booking->arrival_order}";
                } else {
                    $subtitleParts[] = trim("{$dateLabel} · {$timeFormatted}", ' ·');
                }

                return [
                    'bookingId' => (int) $booking->id,
                    'type' => $isVideo ? 'video' : 'in_person',
                    'title' => $title,
                    'subtitle' => implode(' · ', $subtitleParts),
                    'date' => $dateStr,
                    'dateFormatted' => $dateLabel,
                    'timeFormatted' => $timeFormatted,
                    'turnNumber' => $booking->arrival_order,
                    'canOpenVideoRoom' => $isVideo && $booking->isVideoRoomJoinable(),
                    'statusLabel' => $booking->statusEnum()->label(),
                ];
            })
            ->values()
            ->all();
    }

    public function cancelBooking(
        AppointmentBooking $booking,
        User $actor,
        string $reason,
    ): AppointmentBooking {
        $this->assertBookingInActorScope($booking, $actor, 'cancel');

        return DB::transaction(function () use ($booking, $actor, $reason): AppointmentBooking {
            /** @var AppointmentBooking $locked */
            $locked = AppointmentBooking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            $this->assertBookingInActorScope($locked, $actor, 'cancel');

            if ($locked->statusEnum()->isTerminal()) {
                throw ValidationException::withMessages([
                    'status' => "La cita ya se encuentra en estado terminal («{$locked->statusEnum()->label()}»).",
                ]);
            }

            if ($locked->arrival_order !== null) {
                $this->bookingAudit->withoutObserverAudit(
                    $locked->id,
                    fn () => $locked->update(['arrival_order' => null]),
                );
            }

            return $this->lifecycleService->cancelBooking(
                $locked,
                $actor,
                $reason,
                enforce24HourWindow: false,
            );
        });
    }

    public function getRescheduleOptions(AppointmentBooking $booking, User $actor): array
    {
        $this->assertBookingInActorScope($booking, $actor, 'reschedule_options');

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $todayStr = CarbonImmutable::now($clinicTimezone)->toDateString();

        $booking->loadMissing([
            'patient:id,name',
            'healthCenter:id,name',
            'ambulatory:id,name',
            'specialty:id,name',
            'doctor:id,user_id,professional_prefix',
            'doctor.user:id,name',
            'doctor.user.usersProfile:id,user_id,first_name,last_name,gender',
        ]);

        $modality = $this->resolveModality($booking)->value;

        $basePayload = [
            'id' => $booking->id,
            'code' => (string) $booking->code,
            'patientName' => $booking->patient?->name ?? 'Paciente',
            'healthCenterId' => $booking->health_center_id,
            'healthCenterName' => $booking->healthCenter?->name ?? $booking->outpatient_center,
            'ambulatoryId' => $booking->ambulatory_id,
            'branchName' => $booking->ambulatory?->name ?? $booking->outpatient_location,
            'medicalSpecialtyId' => $booking->medical_specialty_id,
            'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name,
            'doctorId' => $booking->doctor_id,
            'doctorName' => $booking->doctor !== null
                ? $this->formatDoctorLabel($booking->doctor)
                : ($booking->doctor_name ?? 'Médico por asignar'),
            'appointmentDate' => $booking->appointment_date?->toDateString(),
            'appointmentTime' => $booking->appointment_time,
            'appointmentModality' => $modality,
        ];

        if ($booking->statusEnum()->isTerminal()) {
            return [
                'canReschedule' => false,
                'reason' => "No se puede reprogramar una cita en estado «{$booking->statusEnum()->label()}».",
                'today' => $todayStr,
                'booking' => $basePayload,
                'branches' => [],
            ];
        }

        if ($booking->health_center_id === null || $booking->medical_specialty_id === null) {
            return [
                'canReschedule' => false,
                'reason' => 'La cita no tiene centro de salud o especialidad vinculada para reprogramar.',
                'today' => $todayStr,
                'booking' => $basePayload,
                'branches' => [],
            ];
        }

        $isSuperuser = $this->isActingAsSuperuser($actor);
        $actorDoctor = $this->resolveActorDoctor($actor);

        $branchesQuery = Ambulatory::query()
            ->where('health_center_id', $booking->health_center_id)
            ->where('is_active', true)
            ->orderBy('name');

        if (! $isSuperuser && $actorDoctor !== null) {
            $assignedBranchIds = $actorDoctor->ambulatories()
                ->where('ambulatories.is_active', true)
                ->pluck('ambulatories.id')
                ->all();
            $branchesQuery->whereIn('id', $assignedBranchIds);
        }

        $branches = $branchesQuery->get(['id', 'name']);

        $doctorsQuery = Doctor::query()
            ->where('is_active', true)
            ->whereHas('healthCenters', fn ($q) => $q->where('health_centers.id', $booking->health_center_id)->where('health_centers.is_active', true))
            ->whereHas('specialties', fn ($q) => $q->where('medical_specialties.id', $booking->medical_specialty_id)->where('medical_specialties.is_active', true))
            ->with([
                'user:id,name',
                'user.usersProfile:id,user_id,first_name,last_name,gender',
                'ambulatories:id,health_center_id,is_active',
                'specialties:id,is_active',
                'branchSpecialtyAssignments:id,doctor_id,ambulatory_id,medical_specialty_id',
            ]);

        if (! $isSuperuser && $actorDoctor !== null) {
            $doctorsQuery->where('id', $actorDoctor->id);
        }

        $doctors = $doctorsQuery->get();

        $branchOptions = [];
        foreach ($branches as $branch) {
            $branchDoctors = [];
            foreach ($doctors as $doc) {
                if (! $doc->ambulatories->contains('id', $branch->id)) {
                    continue;
                }

                $specialtyIdsByBranch = $doc->specialtyIdsByBranch();
                $branchSpecialties = $specialtyIdsByBranch[$branch->id] ?? [];

                if (! in_array((int) $booking->medical_specialty_id, $branchSpecialties, true)) {
                    continue;
                }

                $branchDoctors[] = [
                    'id' => $doc->id,
                    'name' => $this->formatDoctorLabel($doc),
                ];
            }

            if ($branchDoctors === []) {
                continue;
            }

            usort($branchDoctors, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

            $branchOptions[] = [
                'id' => $branch->id,
                'name' => $branch->name,
                'doctors' => $branchDoctors,
            ];
        }

        return [
            'canReschedule' => $branchOptions !== [],
            'reason' => $branchOptions === []
                ? 'No hay sucursales activas habilitadas para reprogramar esta especialidad.'
                : null,
            'today' => $todayStr,
            'booking' => $basePayload,
            'branches' => $branchOptions,
        ];
    }

    public function getRescheduleAvailability(
        AppointmentBooking $booking,
        User $actor,
        int $ambulatoryId,
        int $doctorId,
        ?string $month = null,
    ): array {
        $this->assertBookingInActorScope($booking, $actor, 'reschedule_availability');

        if (! $this->isActingAsSuperuser($actor)) {
            $actorDoctor = $this->resolveActorDoctor($actor);
            if ($actorDoctor === null || $doctorId !== (int) $actorDoctor->id) {
                $reason = 'Solo puedes reprogramar citas hacia tu propia agenda médica.';
                $this->bookingAudit->recordDeniedAccess(
                    booking: $booking,
                    actor: $actor,
                    action: 'reschedule_availability',
                    reason: $reason,
                    source: 'doctor_dashboard',
                );

                throw new AuthorizationException($reason);
            }
        }

        if ($booking->health_center_id === null || $booking->medical_specialty_id === null) {
            throw ValidationException::withMessages([
                'ambulatory_id' => 'La cita no tiene centro de salud o especialidad configurada.',
            ]);
        }

        $branch = Ambulatory::query()
            ->where('id', $ambulatoryId)
            ->where('health_center_id', $booking->health_center_id)
            ->where('is_active', true)
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'ambulatory_id' => 'La sucursal seleccionada no pertenece al mismo centro de salud de la cita original.',
            ]);
        }

        $doctor = Doctor::query()
            ->where('id', $doctorId)
            ->where('is_active', true)
            ->first();

        if (
            $doctor === null
            || ! $doctor->isAssignedToFacility((int) $booking->health_center_id, $branch->id)
            || ! $doctor->offersSpecialtyAtBranch($branch->id, (int) $booking->medical_specialty_id)
        ) {
            throw ValidationException::withMessages([
                'doctor_id' => 'El médico seleccionado no atiende esta especialidad en la sucursal elegida.',
            ]);
        }

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $now = CarbonImmutable::now($clinicTimezone);
        $today = $now->startOfDay();
        $todayStr = $today->toDateString();
        $nowTime = $now->format('H:i');

        $requestedMonth = $month !== null && preg_match('/^\d{4}-\d{2}$/', $month) === 1
            ? CarbonImmutable::createFromFormat('Y-m', $month, $clinicTimezone)->startOfMonth()
            : $today->startOfMonth();

        if ($requestedMonth->lt($today->startOfMonth())) {
            $requestedMonth = $today->startOfMonth();
        }

        $scanStart = $today;
        $scanEnd = $today->addMonths(6)->endOfMonth();

        $bookingModality = $this->resolveModality($booking)->value;

        $slots = AppointmentSlot::query()
            ->where('health_center_id', $booking->health_center_id)
            ->where('ambulatory_id', $branch->id)
            ->where('medical_specialty_id', $booking->medical_specialty_id)
            ->where('doctor_id', $doctor->id)
            ->whereDate('slot_date', '>=', $scanStart->toDateString())
            ->whereDate('slot_date', '<=', $scanEnd->toDateString())
            ->where('slot_type', SlotType::Attention->value)
            ->where('visibility', SlotVisibility::Public->value)
            ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
            ->where('capacity', '>', 0)
            ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
            ->where(static function ($q): void {
                $q->whereNull('facility_space_id')
                    ->orWhereHas('facilitySpace', static fn ($sp) => $sp->effectivelyActive());
            })
            ->where(static function ($q): void {
                $q->whereNull('consulting_room_id')
                    ->orWhereHas('consultingRoom', static fn ($cr) => $cr->effectivelyActive());
            })
            ->with(['facilitySpace:id,name,code', 'consultingRoom:id,name,code'])
            ->orderBy('slot_date')
            ->orderBy('queue_number')
            ->orderBy('start_time')
            ->get();

        if ($slots->isEmpty()) {
            return [
                'month' => $requestedMonth->format('Y-m'),
                'today' => $todayStr,
                'first_available_date' => null,
                'available_months' => [],
                'days' => [],
                'day_summaries' => [],
            ];
        }

        $nonWorkingDays = NonWorkingDay::query()
            ->where(function ($q) use ($doctor, $booking): void {
                $q->where(function ($global): void {
                    $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                })
                    ->orWhere('doctor_id', $doctor->id)
                    ->orWhere(function ($spec) use ($booking): void {
                        $spec->whereNull('doctor_id')->where('medical_specialty_id', $booking->medical_specialty_id);
                    });
            })
            ->get(['date', 'is_recurring']);

        $blockedExactDates = [];
        $blockedRecurringMonthDays = [];

        foreach ($nonWorkingDays as $nwd) {
            if (! $nwd->date) {
                continue;
            }
            $blockedExactDates[$nwd->date->toDateString()] = true;
            if ($nwd->is_recurring) {
                $blockedRecurringMonthDays[$nwd->date->format('m-d')] = true;
            }
        }

        $otherBookings = AppointmentBooking::query()
            ->where('id', '!=', $booking->id)
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', '>=', $scanStart->toDateString())
            ->whereDate('appointment_date', '<=', $scanEnd->toDateString())
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->get(['appointment_slot_id', 'appointment_date', 'appointment_time', 'appointment_modality']);

        $bookingsBySlotId = [];
        $bookingsByDateTime = [];
        $bookingsByDate = [];
        $bookingsByDateModality = [];

        foreach ($otherBookings as $other) {
            if ($other->appointment_slot_id !== null) {
                $bookingsBySlotId[$other->appointment_slot_id] = ($bookingsBySlotId[$other->appointment_slot_id] ?? 0) + 1;
            }

            if ($other->appointment_date !== null) {
                $otherDateStr = $other->appointment_date->toDateString();
                $otherTime = substr((string) $other->appointment_time, 0, 5);
                $dtKey = $otherDateStr.'|'.$otherTime;
                $bookingsByDateTime[$dtKey] = ($bookingsByDateTime[$dtKey] ?? 0) + 1;
                $bookingsByDate[$otherDateStr] = ($bookingsByDate[$otherDateStr] ?? 0) + 1;

                $otherModality = $this->resolveModality($other)->value;
                $bookingsByDateModality[$otherDateStr][$otherModality] = ($bookingsByDateModality[$otherDateStr][$otherModality] ?? 0) + 1;
            }
        }

        $sameBranchAndDoctor = (int) $branch->id === (int) $booking->ambulatory_id
            && (int) $doctor->id === (int) $booking->doctor_id;
        $originalDateStr = $booking->appointment_date?->toDateString();

        $slotsByDate = [];
        foreach ($slots as $slot) {
            if ($slot->slot_date === null) {
                continue;
            }

            $dateStr = $slot->slot_date->toDateString();
            $monthDay = $slot->slot_date->format('m-d');

            if (isset($blockedExactDates[$dateStr]) || isset($blockedRecurringMonthDays[$monthDay])) {
                continue;
            }

            if ($sameBranchAndDoctor && $originalDateStr !== null && $dateStr === $originalDateStr) {
                continue;
            }

            $slotsByDate[$dateStr][] = $slot;
        }

        $allAvailableDays = [];
        $allDaySummaries = [];
        $availableMonthsSet = [];
        $firstAvailableDate = null;

        foreach ($slotsByDate as $dateStr => $daySlots) {
            $totalPlannedMax = 0;
            $totalSlotOccupied = 0;

            foreach ($daySlots as $slot) {
                $totalPlannedMax += (int) $slot->capacity;
                $startTime = substr((string) $slot->start_time, 0, 5);
                $dtKey = $dateStr.'|'.$startTime;
                $slotBookings = max(
                    $bookingsBySlotId[$slot->id] ?? 0,
                    $bookingsByDateTime[$dtKey] ?? 0,
                );

                $totalSlotOccupied += $slot->status === SlotStatus::Booked
                    ? max((int) $slot->capacity, $slotBookings)
                    : min((int) $slot->capacity, $slotBookings);
            }

            $totalDailyBooked = max($totalSlotOccupied, $bookingsByDate[$dateStr] ?? 0);
            $doctorRemainingSpots = max(0, $totalPlannedMax - $totalDailyBooked);

            $modalitySlots = array_values(array_filter(
                $daySlots,
                static fn (AppointmentSlot $slot): bool => ($slot->appointment_modality ?? AppointmentModality::InPerson)->value === $bookingModality,
            ));

            if ($modalitySlots === []) {
                continue;
            }

            $modalityMaxPatients = 0;
            $modalitySlotOccupied = 0;
            $openSlots = [];
            $seenTimes = [];
            $fallbackCounter = 0;

            foreach ($modalitySlots as $slot) {
                $modalityMaxPatients += (int) $slot->capacity;
                $startTime = substr((string) $slot->start_time, 0, 5);
                $dtKey = $dateStr.'|'.$startTime;
                $slotBookings = max(
                    $bookingsBySlotId[$slot->id] ?? 0,
                    $bookingsByDateTime[$dtKey] ?? 0,
                );

                if ($slot->status === SlotStatus::Booked) {
                    $modalitySlotOccupied += max((int) $slot->capacity, $slotBookings);

                    continue;
                }

                $modalitySlotOccupied += min((int) $slot->capacity, $slotBookings);

                if ($booking->appointment_slot_id !== null && $slot->id === $booking->appointment_slot_id) {
                    continue;
                }

                if ($dateStr === $todayStr && $startTime <= $nowTime) {
                    continue;
                }

                $remainingCapacity = (int) $slot->capacity - $slotBookings;
                if ($remainingCapacity <= 0) {
                    continue;
                }

                if (isset($seenTimes[$startTime])) {
                    continue;
                }
                $seenTimes[$startTime] = true;

                $fallbackCounter++;
                $queueNumber = $slot->queue_number ?? $fallbackCounter;
                $slotModality = $slot->appointment_modality ?? AppointmentModality::InPerson;
                $hourInt = (int) substr($startTime, 0, 2);
                $shiftLabel = $hourInt >= 12 ? 'Jornada Tarde' : 'Jornada Mañana';
                $roomLabel = $slot->facilitySpace?->name
                    ?? $slot->consultingRoom?->name
                    ?? $slot->consulting_room;

                $openSlots[] = [
                    'slot_id' => $slot->id,
                    'queue_number' => $queueNumber,
                    'value' => $startTime,
                    'label' => "Cupo #{$queueNumber}",
                    'end_time' => substr((string) $slot->end_time, 0, 5),
                    'shift_label' => $shiftLabel,
                    'shift_window' => '',
                    'appointment_modality' => $slotModality->value,
                    'appointment_modality_label' => $slotModality->shortLabel(),
                    'consulting_room' => $roomLabel,
                    'remaining_capacity' => $remainingCapacity,
                ];
            }

            $modalityDirectBooked = $bookingsByDateModality[$dateStr][$bookingModality] ?? 0;
            $modalityBookedCount = max($modalitySlotOccupied, $modalityDirectBooked);
            $modalityRemainingSpots = max(0, $modalityMaxPatients - $modalityBookedCount);
            $openSlotsCapacity = array_sum(array_column($openSlots, 'remaining_capacity'));
            $availableSpots = min($openSlotsCapacity, $modalityRemainingSpots, $doctorRemainingSpots);

            if ($availableSpots <= 0 || $openSlots === []) {
                continue;
            }

            usort(
                $openSlots,
                static fn (array $a, array $b): int => [$a['queue_number'], $a['value']] <=> [$b['queue_number'], $b['value']],
            );

            if (count($openSlots) > $availableSpots) {
                $openSlots = array_slice($openSlots, 0, $availableSpots);
            }

            $allAvailableDays[$dateStr] = $openSlots;
            $allDaySummaries[$dateStr] = [
                'date' => $dateStr,
                'max_patients' => $modalityMaxPatients,
                'booked_count' => min($modalityMaxPatients, max(0, $modalityMaxPatients - $availableSpots)),
                'available_spots' => $availableSpots,
                'next_queue_number' => $openSlots[0]['queue_number'] ?? null,
                'shift_label' => $openSlots[0]['shift_label'] ?? null,
                'consulting_room' => $openSlots[0]['consulting_room'] ?? null,
            ];

            $monthKey = substr($dateStr, 0, 7);
            $availableMonthsSet[$monthKey] = true;

            if ($firstAvailableDate === null) {
                $firstAvailableDate = $dateStr;
            }
        }

        $availableMonths = array_keys($availableMonthsSet);
        sort($availableMonths);

        $activeMonthKey = $requestedMonth->format('Y-m');
        if ($month === null && $firstAvailableDate !== null && ! isset($availableMonthsSet[$activeMonthKey])) {
            $activeMonthKey = substr($firstAvailableDate, 0, 7);
        }

        $monthDays = [];
        $monthDaySummaries = [];
        foreach ($allAvailableDays as $dateStr => $dayOpenSlots) {
            if (! str_starts_with($dateStr, $activeMonthKey.'-')) {
                continue;
            }

            $monthDays[$dateStr] = $dayOpenSlots;
            if (isset($allDaySummaries[$dateStr])) {
                $monthDaySummaries[$dateStr] = $allDaySummaries[$dateStr];
            }
        }

        ksort($monthDays);
        ksort($monthDaySummaries);

        return [
            'month' => $activeMonthKey,
            'today' => $todayStr,
            'first_available_date' => $firstAvailableDate,
            'available_months' => $availableMonths,
            'days' => $monthDays,
            'day_summaries' => $monthDaySummaries,
        ];
    }

    public function rescheduleBooking(
        AppointmentBooking $booking,
        User $actor,
        int $ambulatoryId,
        int $doctorId,
        string $targetDate,
        ?int $targetSlotId = null,
        ?string $targetTime = null,
    ): AppointmentBooking {
        $this->assertBookingInActorScope($booking, $actor, 'reschedule');

        if (! $this->isActingAsSuperuser($actor)) {
            $actorDoctor = $this->resolveActorDoctor($actor);
            if ($actorDoctor === null || $doctorId !== (int) $actorDoctor->id) {
                $reason = 'Solo puedes reprogramar citas hacia tu propia agenda médica.';
                $this->bookingAudit->recordDeniedAccess(
                    booking: $booking,
                    actor: $actor,
                    action: 'reschedule',
                    reason: $reason,
                    source: 'doctor_dashboard',
                );

                throw new AuthorizationException($reason);
            }
        }

        return DB::transaction(function () use ($booking, $actor, $ambulatoryId, $doctorId, $targetDate, $targetSlotId, $targetTime): AppointmentBooking {
            /** @var AppointmentBooking $locked */
            $locked = AppointmentBooking::query()
                ->with(['appointmentSlot.schedule', 'doctor.user', 'patient', 'healthCenter'])
                ->lockForUpdate()
                ->findOrFail($booking->id);

            $this->assertBookingInActorScope($locked, $actor, 'reschedule');

            $currentStatus = $locked->statusEnum();
            if ($currentStatus->isTerminal()) {
                throw ValidationException::withMessages([
                    'status' => "No puedes reprogramar una cita en estado «{$currentStatus->label()}».",
                ]);
            }

            if ($locked->health_center_id === null || $locked->medical_specialty_id === null) {
                throw ValidationException::withMessages([
                    'ambulatory_id' => 'La cita no tiene centro de salud o especialidad vinculada para reprogramación.',
                ]);
            }

            $branch = Ambulatory::query()
                ->where('id', $ambulatoryId)
                ->where('health_center_id', $locked->health_center_id)
                ->where('is_active', true)
                ->first();

            if ($branch === null) {
                throw ValidationException::withMessages([
                    'ambulatory_id' => 'La sucursal seleccionada debe estar activa y pertenecer al mismo centro de salud de la cita original.',
                ]);
            }

            $doctor = Doctor::query()
                ->with('user:id,name')
                ->where('id', $doctorId)
                ->where('is_active', true)
                ->first();

            if (
                $doctor === null
                || ! $doctor->isAssignedToFacility((int) $locked->health_center_id, $branch->id)
                || ! $doctor->offersSpecialtyAtBranch($branch->id, (int) $locked->medical_specialty_id)
            ) {
                throw ValidationException::withMessages([
                    'doctor_id' => 'El médico seleccionado no está habilitado para esta especialidad en la sucursal elegida.',
                ]);
            }

            $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
            $now = CarbonImmutable::now($clinicTimezone);
            $todayStr = $now->toDateString();
            $nowTimeStr = $now->format('H:i');

            $parsedTargetDate = CarbonImmutable::parse($targetDate, $clinicTimezone);
            $targetDateStr = $parsedTargetDate->toDateString();

            if ($targetDateStr < $todayStr) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'No puedes reprogramar una cita hacia una fecha pasada.',
                ]);
            }

            if (
                (int) $branch->id === (int) $locked->ambulatory_id
                && (int) $doctor->id === (int) $locked->doctor_id
                && $targetDateStr === $locked->appointment_date?->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'Debes elegir una fecha o sucursal diferente a la de la cita original.',
                ]);
            }

            $isBlockedDay = NonWorkingDay::query()
                ->where(function ($q) use ($doctor, $locked): void {
                    $q->where(function ($global): void {
                        $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                    })
                        ->orWhere('doctor_id', $doctor->id)
                        ->orWhere(function ($spec) use ($locked): void {
                            $spec->whereNull('doctor_id')->where('medical_specialty_id', $locked->medical_specialty_id);
                        });
                })
                ->get(['date', 'is_recurring'])
                ->contains(fn (NonWorkingDay $nwd): bool => $nwd->date !== null && (
                    $nwd->date->toDateString() === $targetDateStr
                    || ($nwd->is_recurring && $nwd->date->format('m-d') === $parsedTargetDate->format('m-d'))
                ));

            if ($isBlockedDay) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'La fecha seleccionada corresponde a un día no laborable.',
                ]);
            }

            $bookingModality = $this->resolveModality($locked)->value;

            $candidateSlots = AppointmentSlot::query()
                ->where('health_center_id', $locked->health_center_id)
                ->where('ambulatory_id', $branch->id)
                ->where('medical_specialty_id', $locked->medical_specialty_id)
                ->where('doctor_id', $doctor->id)
                ->whereDate('slot_date', $targetDateStr)
                ->where('slot_type', SlotType::Attention->value)
                ->where('visibility', SlotVisibility::Public->value)
                ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
                ->where('capacity', '>', 0)
                ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
                ->where(static function ($q): void {
                    $q->whereNull('facility_space_id')
                        ->orWhereHas('facilitySpace', static fn ($sp) => $sp->effectivelyActive());
                })
                ->where(static function ($q): void {
                    $q->whereNull('consulting_room_id')
                        ->orWhereHas('consultingRoom', static fn ($cr) => $cr->effectivelyActive());
                })
                ->orderBy('queue_number')
                ->orderBy('start_time')
                ->lockForUpdate()
                ->get();

            $otherBookings = AppointmentBooking::query()
                ->where('id', '!=', $locked->id)
                ->where('doctor_id', $doctor->id)
                ->whereDate('appointment_date', $targetDateStr)
                ->whereNotIn('status', [
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::Expired->value,
                ])
                ->get(['appointment_slot_id', 'appointment_time', 'appointment_modality']);

            $occupiedBySlot = [];
            $occupiedByTime = [];
            $modalityDirectBooked = 0;

            foreach ($otherBookings as $other) {
                if ($other->appointment_slot_id !== null) {
                    $occupiedBySlot[$other->appointment_slot_id] = ($occupiedBySlot[$other->appointment_slot_id] ?? 0) + 1;
                }

                $otherTime = substr((string) $other->appointment_time, 0, 5);
                $occupiedByTime[$otherTime] = ($occupiedByTime[$otherTime] ?? 0) + 1;

                if ($this->resolveModality($other)->value === $bookingModality) {
                    $modalityDirectBooked++;
                }
            }

            $dailyMaxPatients = 0;
            $dailySlotOccupied = 0;
            $modalityMaxPatients = 0;
            $modalitySlotOccupied = 0;

            foreach ($candidateSlots as $daySlot) {
                $cap = (int) $daySlot->capacity;
                $slotStart = substr((string) $daySlot->start_time, 0, 5);
                $slotOcc = max(
                    $occupiedBySlot[$daySlot->id] ?? 0,
                    $occupiedByTime[$slotStart] ?? 0,
                );
                $effectiveOcc = $daySlot->status === SlotStatus::Booked
                    ? max($cap, $slotOcc)
                    : min($cap, $slotOcc);

                $dailyMaxPatients += $cap;
                $dailySlotOccupied += $effectiveOcc;

                $daySlotModality = ($daySlot->appointment_modality ?? AppointmentModality::InPerson)->value;
                if ($daySlotModality === $bookingModality) {
                    $modalityMaxPatients += $cap;
                    $modalitySlotOccupied += $effectiveOcc;
                }
            }

            $effectiveDailyBooked = max($dailySlotOccupied, $otherBookings->count());
            $effectiveModalityBooked = max($modalitySlotOccupied, $modalityDirectBooked);

            if (
                $dailyMaxPatients <= 0
                || $effectiveDailyBooked >= $dailyMaxPatients
                || $modalityMaxPatients <= 0
                || $effectiveModalityBooked >= $modalityMaxPatients
            ) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'Este día ya alcanzó el máximo de cupos disponibles. Selecciona otra fecha.',
                ]);
            }

            $normalizedTargetTime = $targetTime !== null ? substr(trim($targetTime), 0, 5) : null;

            /** @var AppointmentSlot|null $newSlot */
            $newSlot = $candidateSlots->first(function (AppointmentSlot $candidate) use (
                $targetSlotId,
                $normalizedTargetTime,
                $occupiedBySlot,
                $occupiedByTime,
                $locked,
                $bookingModality,
                $targetDateStr,
                $todayStr,
                $nowTimeStr,
            ): bool {
                if ($candidate->status !== SlotStatus::Available) {
                    return false;
                }

                $candidateModality = ($candidate->appointment_modality ?? AppointmentModality::InPerson)->value;
                if ($candidateModality !== $bookingModality) {
                    return false;
                }

                $candidateStart = substr((string) $candidate->start_time, 0, 5);
                if ($targetSlotId === null && $normalizedTargetTime === null && $targetDateStr === $todayStr && $candidateStart <= $nowTimeStr) {
                    return false;
                }

                if ($targetSlotId !== null && $candidate->id !== $targetSlotId) {
                    return false;
                }

                if ($targetSlotId === null && $normalizedTargetTime !== null && $candidateStart !== $normalizedTargetTime) {
                    return false;
                }

                if ($locked->appointment_slot_id !== null && $candidate->id === $locked->appointment_slot_id) {
                    return false;
                }

                $occupied = max(
                    $occupiedBySlot[$candidate->id] ?? 0,
                    $occupiedByTime[$candidateStart] ?? 0,
                );

                return $occupied < (int) $candidate->capacity;
            });

            if ($newSlot === null) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'No hay cupos disponibles para la sucursal, médico y fecha seleccionados.',
                ]);
            }

            $previousAmbulatoryId = $locked->ambulatory_id;
            $previousDoctorId = $locked->doctor_id;
            $previousDate = $locked->appointment_date?->toDateString();
            $previousTime = (string) $locked->appointment_time;
            $previousSlotId = $locked->appointment_slot_id;

            if ($previousSlotId !== null) {
                $previousSlot = AppointmentSlot::query()->lockForUpdate()->find($previousSlotId);
                if ($previousSlot !== null && $previousSlot->status === SlotStatus::Booked) {
                    $previousSlot->update([
                        'status' => SlotStatus::Available,
                        'patient_name' => null,
                    ]);
                }
            }

            $newStartTime = substr((string) $newSlot->start_time, 0, 5);
            $newQueueNumber = $newSlot->queue_number ?? ($otherBookings->count() + 1);
            $newOccupiedCount = ($occupiedBySlot[$newSlot->id] ?? 0) + 1;

            if ($newOccupiedCount >= (int) $newSlot->capacity) {
                $newSlot->update([
                    'status' => SlotStatus::Booked,
                    'patient_name' => $locked->patient?->name,
                ]);
            }

            $resetCheckIn = in_array($currentStatus, [
                AppointmentBookingStatus::WaitingAttention,
                AppointmentBookingStatus::Preconsultation,
                AppointmentBookingStatus::ReadyForConsultation,
                AppointmentBookingStatus::InConsultation,
            ], true);

            $nextStatus = $resetCheckIn
                ? AppointmentBookingStatus::Confirmed->value
                : $locked->status;

            $doctorName = $doctor->user?->name ?? $locked->doctor_name;
            $updates = [
                'ambulatory_id' => $branch->id,
                'outpatient_center' => $locked->healthCenter?->name ?? $locked->outpatient_center,
                'outpatient_location' => $branch->name,
                'doctor_id' => $doctor->id,
                'doctor_name' => $doctorName,
                'appointment_date' => $targetDateStr,
                'appointment_time' => $newStartTime,
                'arrival_order_slot_hour' => AppointmentBooking::extractSlotHour($newStartTime),
                'appointment_slot_id' => $newSlot->id,
                'queue_number' => $newQueueNumber,
                'arrival_order' => null,
                'rescheduled_at' => now(),
                'rescheduled_by_user_id' => $actor->id,
                'reminder_48h_sent_at' => null,
                'reminder_24h_sent_at' => null,
                'status' => $nextStatus,
            ];

            if ($resetCheckIn || $locked->checked_in_at !== null) {
                $updates['checked_in_at'] = null;
                $updates['checked_in_by_user_id'] = null;
            }

            $previousArrivalOrder = $locked->arrival_order;
            $previousDoctorName = $locked->doctor_name;
            $previousBranchName = $locked->outpatient_location;
            $previousQueueNumber = $locked->queue_number;

            $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update($updates));

            $oldValues = [
                'ambulatory_id' => $previousAmbulatoryId,
                'outpatient_location' => $previousBranchName,
                'doctor_id' => $previousDoctorId,
                'doctor_name' => $previousDoctorName,
                'appointment_date' => $previousDate,
                'appointment_time' => substr($previousTime, 0, 5),
                'queue_number' => $previousQueueNumber,
                'arrival_order' => $previousArrivalOrder,
            ];
            $newValues = [
                'ambulatory_id' => $branch->id,
                'outpatient_location' => $branch->name,
                'doctor_id' => $doctor->id,
                'doctor_name' => $doctorName,
                'appointment_date' => $targetDateStr,
                'appointment_time' => $newStartTime,
                'queue_number' => $newQueueNumber,
                'arrival_order' => null,
            ];
            if ($nextStatus !== $currentStatus->value) {
                $oldValues['status'] = $currentStatus->value;
                $newValues['status'] = $nextStatus;
            }

            $this->bookingAudit->record(
                booking: $locked,
                eventType: 'rescheduled',
                actor: $actor,
                fromStatus: $currentStatus->value,
                toStatus: $nextStatus,
                notes: "Reprogramada por el médico a {$branch->name} ({$doctorName}) el {$targetDateStr} a las {$newStartTime}.",
                oldValues: $oldValues,
                newValues: $newValues,
                metadata: [
                    'previous_ambulatory_id' => $previousAmbulatoryId,
                    'new_ambulatory_id' => $branch->id,
                    'previous_doctor_id' => $previousDoctorId,
                    'new_doctor_id' => $doctor->id,
                    'previous_date' => $previousDate,
                    'new_date' => $targetDateStr,
                    'previous_time' => $previousTime,
                    'new_time' => $newStartTime,
                    'new_slot_id' => $newSlot->id,
                ],
                source: 'doctor_dashboard',
            );

            $refreshed = $locked->refresh();

            $this->appointmentNotifications->notifyEvent(
                $refreshed,
                AppointmentNotificationEvent::Rescheduled,
                [
                    'previous_date' => $previousDate,
                    'previous_time' => $previousTime,
                    'new_date' => $targetDateStr,
                    'new_time' => $newStartTime,
                    'new_queue_number' => $newQueueNumber,
                ],
            );

            return $refreshed;
        });
    }
}
