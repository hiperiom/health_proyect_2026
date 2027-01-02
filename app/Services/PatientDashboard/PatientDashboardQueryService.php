<?php

namespace App\Services\PatientDashboard;

use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\PatientDashboardQueryServiceInterface;
use App\Contracts\PatientPromotionServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\User;
use App\Support\RichTextSanitizer;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class PatientDashboardQueryService implements PatientDashboardQueryServiceInterface
{
    public function __construct(
        private readonly PatientRelativeServiceInterface $relativeService,
        private readonly PatientPromotionServiceInterface $promotionService,
        private readonly AppointmentLifecycleServiceInterface $lifecycleService,
        private readonly SystemParameterServiceInterface $systemParameters,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getPatientDashboardData(User $user): array
    {
        $documentsCount = PatientDocument::query()
            ->where('patient_user_id', $user->id)
            ->count();

        $relativesSummary = $this->relativeService->summaryForPatient($user);
        $eligibleBeneficiaries = $this->relativeService->listEligibleBeneficiariesForBooking($user);
        $beneficiariesById = [];
        foreach ($eligibleBeneficiaries as $beneficiaryOption) {
            $beneficiariesById[$beneficiaryOption['userId']] = $beneficiaryOption;
        }
        $managedUserIds = array_keys($beneficiariesById);
        $targetUserIds = array_map('intval', $managedUserIds !== [] ? $managedUserIds : [$user->id]);

        $this->lifecycleService->expireUnprogressedPastBookings($targetUserIds, 'patient_dashboard');

        $bookings = AppointmentBooking::query()
            ->whereIn('patient_user_id', $targetUserIds)
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::NoShow->value,
            ])
            ->with([
                'healthCenter:id,name,description,google_maps_url',
                'ambulatory:id,name,description,google_maps_url,opening_time,closing_time',
                'appointmentSlot:id,consulting_room,start_time,end_time,queue_number',
                'doctor:id,user_id',
                'doctor.user:id,name',
                'doctor.user.usersProfile:id,user_id,photo_path',
            ])
            ->withCount([
                'documents',
                'attachedDocuments as reused_documents_count' => fn ($query) => $query->where(function ($sub): void {
                    $sub->whereNull('patient_documents.appointment_booking_id')
                        ->orWhereColumn(
                            'patient_documents.appointment_booking_id',
                            '!=',
                            'appointment_booking_patient_document.appointment_booking_id'
                        );
                }),
            ])
            ->get();

        $scheduled = $bookings
            ->filter(fn (AppointmentBooking $booking): bool => $this->resolveViewStatus($booking) === 'scheduled')
            ->sortBy([
                ['appointment_date', 'asc'],
                ['appointment_time', 'asc'],
                ['queue_number', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $completed = $bookings
            ->filter(fn (AppointmentBooking $booking): bool => $this->resolveViewStatus($booking) === 'completed')
            ->sort(function (AppointmentBooking $left, AppointmentBooking $right): int {
                $leftKey = sprintf(
                    '%s %s %010d',
                    $left->appointment_date?->format('Y-m-d') ?? '0000-00-00',
                    (string) ($left->appointment_time ?? '00:00:00'),
                    $left->id
                );
                $rightKey = sprintf(
                    '%s %s %010d',
                    $right->appointment_date?->format('Y-m-d') ?? '0000-00-00',
                    (string) ($right->appointment_time ?? '00:00:00'),
                    $right->id
                );

                return $rightKey <=> $leftKey;
            })
            ->values();

        $appointments = array_values(
            $scheduled
                ->concat($completed)
                ->map(fn (AppointmentBooking $booking): array => $this->mapBookingToCard($booking, $user, $beneficiariesById))
                ->all()
        );

        return [
            'documentsCount' => $documentsCount,
            'relativesCount' => $relativesSummary['total'],
            'relativesSummary' => $relativesSummary,
            'eligibleBeneficiaries' => $eligibleBeneficiaries,
            'bookingPenalty' => $this->lifecycleService->isBeneficiaryPenalized($user),
            'appointments' => $appointments,
            'promotions' => $this->systemParameters->isPatientPromotionsEnabled()
                ? $this->promotionService->getActiveForPatientDashboard()
                : [],
        ];
    }

    /**
     * Map an appointment booking status into the two patient dashboard views.
     *
     * @return 'scheduled'|'completed'
     */
    private function resolveViewStatus(AppointmentBooking $booking): string
    {
        $rawStatus = strtolower(trim((string) $booking->status));

        if (in_array($rawStatus, ['completed', 'attended', 'finished', AppointmentBookingStatus::Expired->value], true)) {
            return 'completed';
        }

        return 'scheduled';
    }

    /**
     * Transform a real AppointmentBooking model into the patient card payload.
     *
     * @param  array<int, array<string, mixed>>  $beneficiariesById
     * @return array{
     *     id: string,
     *     bookingId: int,
     *     code: string,
     *     modality: 'video'|'presencial'|'laboratorio',
     *     status: 'scheduled'|'completed',
     *     rawStatus: string,
     *     statusLabel: string,
     *     statusTone: string,
     *     isForRelative: bool,
     *     beneficiaryUserId: int,
     *     beneficiaryName: string|null,
     *     beneficiaryRelationship: string|null,
     *     sequenceNumber: int,
     *     parentBookingId: int|null,
     *     canCancelOrReschedule: bool,
     *     modifyBlockedReason: string|null,
     *     canJoinVideoRoom: bool,
     *     videoJoinBlockedReason: string|null,
     *     videoRoomUrl: string|null,
     *     cancelUrl: string,
     *     rescheduleOptionsUrl: string,
     *     rescheduleUrl: string,
     *     badgeLabel: string,
     *     title: string,
     *     provider: string,
     *     providerRole: string|null,
     *     providerPhoto: string|null,
     *     dateTime: string,
     *     dateLabel: string,
     *     appointmentDate: string|null,
     *     appointmentTime: string|null,
     *     queueNumber: int|null,
     *     location: string|null,
     *     branchOpeningTimeLabel: string|null,
     *     branchClosingTimeLabel: string|null,
     *     address: string|null,
     *     googleMapsUrl: string|null,
     *     consultationReason: string|null,
     *     labExamsCount: int,
     *     documentsCount: int,
     *     preparationNotice: string|null,
     *     instructions: list<string>,
     *     rating: int|null,
     *     ratingComment: string
     * }
     */
    private function mapBookingToCard(AppointmentBooking $booking, User $viewer, array $beneficiariesById): array
    {
        $modalityEnum = $booking->appointment_modality ?? AppointmentModality::InPerson;

        $uiModality = match ($modalityEnum) {
            AppointmentModality::Video => 'video',
            AppointmentModality::InPerson => 'presencial',
            AppointmentModality::Laboratory => 'laboratorio',
        };

        $badgeLabel = $modalityEnum->shortLabel();
        $specialtyName = $this->cleanText($booking->specialty_name) ?? 'Consulta General';

        $title = match ($uiModality) {
            'video' => "Videoconsulta - {$specialtyName}",
            'presencial' => "Consulta Médica - {$specialtyName}",
            'laboratorio' => str_starts_with(mb_strtolower($specialtyName), 'laboratorio')
                ? $specialtyName
                : "Laboratorio - {$specialtyName}",
        };

        if ($uiModality === 'video') {
            $location = null;
            $address = null;
            $googleMapsUrl = null;
        } else {
            $centerName = $this->cleanText($booking->outpatient_center)
                ?? $this->cleanText($booking->ambulatory?->name)
                ?? $this->cleanText($booking->healthCenter?->name);

            $consultingRoom = $this->cleanText($booking->appointmentSlot?->consulting_room);

            $location = match (true) {
                $centerName !== null && $consultingRoom !== null => "{$centerName} · {$consultingRoom}",
                $centerName !== null => $centerName,
                $consultingRoom !== null => $consultingRoom,
                default => null,
            };

            $address = $this->cleanText($booking->outpatient_location)
                ?? $this->cleanText($booking->ambulatory?->description)
                ?? $this->cleanText($booking->healthCenter?->description);

            $googleMapsUrl = $this->cleanText($booking->ambulatory?->google_maps_url)
                ?? $this->cleanText($booking->healthCenter?->google_maps_url);
        }

        $doctorName = $this->cleanText($booking->doctor_name)
            ?? $this->cleanText($booking->doctor?->user?->name);

        $doctorPhoto = $booking->doctor?->user?->usersProfile?->first()?->photo_url;

        if ($uiModality === 'laboratorio') {
            $labCenterName = $this->cleanText($booking->outpatient_center)
                ?? $this->cleanText($booking->ambulatory?->name)
                ?? $this->cleanText($booking->healthCenter?->name);
            $provider = $labCenterName ?? $doctorName ?? 'Laboratorio Clínico';
            $providerRole = ($doctorName !== null && $doctorName !== $provider)
                ? "{$specialtyName} · {$doctorName}"
                : $specialtyName;
            $providerPhoto = null;
        } else {
            $provider = $doctorName ?? 'Especialista asignado';
            $providerRole = $this->cleanText($booking->doctor_specialty_label) ?? $specialtyName;
            $providerPhoto = $doctorPhoto;
        }

        $labExamsCount = is_array($booking->lab_exams) ? count($booking->lab_exams) : 0;
        $consultationReason = $this->cleanText($booking->consultation_reason);
        $checkedInTurnNumber = $this->resolveCheckedInTurnNumber($booking);

        $preparationNotice = null;
        if ($uiModality === 'laboratorio') {
            $preparationNotice = $labExamsCount > 0
                ? "Presenta tu código {$booking->code} y verifica requisitos de ayuno para tus {$labExamsCount} estudio(s)."
                : "Verifica si tus estudios requieren ayuno previo y presenta tu código {$booking->code}.";
        }

        $statusEnum = $booking->statusEnum();
        $modCheck = $this->lifecycleService->canPatientModifyBooking($booking);
        $canJoinVideoRoom = $booking->isVideoRoomJoinable();
        $videoJoinBlockedReason = null;

        if ($uiModality === 'video' && ! $canJoinVideoRoom) {
            $videoJoinBlockedReason = $statusEnum === AppointmentBookingStatus::PendingConfirmation
                ? 'Tu videoconsulta aún está pendiente de confirmación. Podrás entrar a la sala en cuanto sea confirmada.'
                : 'La sala de videoconsulta ya no se encuentra disponible.';
        }

        $beneficiaryMeta = $beneficiariesById[(int) $booking->patient_user_id] ?? null;
        $isForRelative = (int) $booking->patient_user_id !== (int) $viewer->id;

        return [
            'id' => (string) $booking->id,
            'bookingId' => (int) $booking->id,
            'code' => (string) $booking->code,
            'modality' => $uiModality,
            'status' => $this->resolveViewStatus($booking),
            'rawStatus' => $statusEnum->value,
            'statusLabel' => $statusEnum->label(),
            'statusTone' => $statusEnum->badgeTone(),
            'isForRelative' => $isForRelative,
            'beneficiaryUserId' => (int) $booking->patient_user_id,
            'beneficiaryName' => $isForRelative ? ($beneficiaryMeta['fullName'] ?? null) : null,
            'beneficiaryRelationship' => $isForRelative ? ($beneficiaryMeta['relationshipLabel'] ?? null) : null,
            'sequenceNumber' => (int) ($booking->sequence_number ?? 1),
            'parentBookingId' => $booking->parent_booking_id !== null ? (int) $booking->parent_booking_id : null,
            'canCancelOrReschedule' => $modCheck['allowed'],
            'modifyBlockedReason' => $modCheck['reason'],
            'canJoinVideoRoom' => $canJoinVideoRoom,
            'videoJoinBlockedReason' => $videoJoinBlockedReason,
            'videoRoomUrl' => $uiModality === 'video' ? route('patient-dashboard.appointments.video-room', $booking, false) : null,
            'cancelUrl' => route('patient-dashboard.appointments.cancel', $booking),
            'rescheduleOptionsUrl' => route('patient-dashboard.appointments.reschedule-options', $booking),
            'rescheduleUrl' => route('patient-dashboard.appointments.reschedule', $booking),
            'badgeLabel' => $badgeLabel,
            'title' => $title,
            'provider' => $provider,
            'providerRole' => $providerRole,
            'providerPhoto' => $providerPhoto,
            'dateTime' => $this->formatDateTime($booking),
            'dateLabel' => $this->formatDateLabel($booking),
            'appointmentDate' => $booking->appointment_date?->toDateString(),
            'appointmentTime' => $this->cleanText($booking->appointment_time),
            'queueNumber' => $checkedInTurnNumber,
            'location' => $location,
            'branchOpeningTimeLabel' => $booking->ambulatory?->formattedOpeningTime(),
            'branchClosingTimeLabel' => $booking->ambulatory?->formattedClosingTime(),
            'address' => $address,
            'googleMapsUrl' => $googleMapsUrl,
            'consultationReason' => $consultationReason,
            'labExamsCount' => $labExamsCount,
            'documentsCount' => (int) ($booking->documents_count ?? 0) + (int) ($booking->reused_documents_count ?? 0),
            'preparationNotice' => $preparationNotice,
            'instructions' => $this->buildInstructions($uiModality, (string) $booking->code, $checkedInTurnNumber, $location),
            'rating' => null,
            'ratingComment' => '',
        ];
    }

    private function resolveCheckedInTurnNumber(AppointmentBooking $booking): ?int
    {
        if ($booking->checked_in_at === null || $booking->arrival_order === null) {
            return null;
        }

        return (int) $booking->arrival_order;
    }

    /**
     * Format the appointment date cleanly in Spanish without time or turn number.
     */
    private function formatDateLabel(AppointmentBooking $booking): string
    {
        $date = $booking->appointment_date;
        $dateLabel = 'Fecha por confirmar';

        if ($date instanceof CarbonInterface) {
            /** @var Carbon $localized */
            $localized = $date->copy()->locale('es');

            if ($localized->isToday()) {
                $dateLabel = 'Hoy';
            } elseif ($localized->isTomorrow()) {
                $dateLabel = 'Mañana';
            } elseif ($localized->isYesterday()) {
                $dateLabel = 'Ayer';
            } else {
                $dayShort = $this->ucFirst(str_replace('.', '', $localized->isoFormat('ddd')));
                $monthShort = $this->ucFirst(str_replace('.', '', $localized->isoFormat('MMM')));
                $yearSuffix = $localized->year !== now()->year ? " {$localized->year}" : '';
                $dateLabel = "{$dayShort} {$localized->day} {$monthShort}{$yearSuffix}";
            }
        }

        return $dateLabel;
    }

    /**
     * Format date, optional video time, and real checked-in turn cleanly in Spanish.
     */
    private function formatDateTime(AppointmentBooking $booking): string
    {
        $dateLabel = $this->formatDateLabel($booking);
        $modalityEnum = $booking->appointment_modality ?? AppointmentModality::InPerson;
        $formatted = $dateLabel;

        if ($modalityEnum === AppointmentModality::Video) {
            $timeLabel = null;
            $rawTime = $this->cleanText($booking->appointment_time);

            if ($rawTime !== null) {
                try {
                    $parsedTime = Carbon::parse($rawTime);
                    $timeLabel = $parsedTime->format('h:i A');
                } catch (\Throwable) {
                    $timeLabel = $rawTime;
                }
            }

            if ($timeLabel !== null) {
                $formatted = "{$dateLabel}, {$timeLabel}";
            }
        }

        $checkedInTurnNumber = $this->resolveCheckedInTurnNumber($booking);

        if ($checkedInTurnNumber !== null) {
            $formatted .= " · Turno #{$checkedInTurnNumber}";
        }

        return $formatted;
    }

    /**
     * Build contextual preparation steps for the detail sheet based on appointment modality.
     *
     * @param  'video'|'presencial'|'laboratorio'  $uiModality
     * @return list<string>
     */
    private function buildInstructions(
        string $uiModality,
        string $code,
        ?int $checkedInTurnNumber,
        ?string $location,
    ): array {
        $turnDetail = $checkedInTurnNumber !== null
            ? " · Turno #{$checkedInTurnNumber} (en sala)."
            : ' · La atención es por orden de llegada el día de la cita.';
        $codeLine = "Código de cita: {$code}{$turnDetail}";

        return match ($uiModality) {
            'video' => [
                "Código de cita: {$code} · Atención virtual programada según horario confirmado.",
                'Conéctate al menos 10 minutos antes para validar cámara y micrófono.',
                'Ten a mano tus informes médicos previos o estudios adjuntos en PDF.',
            ],
            'presencial' => [
                $codeLine,
                'Llega con al menos 15 minutos de anticipación y presenta tu documento de identidad vigente en recepción.',
                $location !== null
                    ? "Sede asignada: {$location}."
                    : 'Confirma tu consultorio al llegar a recepción.',
                'Asiste con máximo un (1) acompañante si lo requieres, mantén tu teléfono en silencio y usa mascarilla si presentas síntomas respiratorios.',
                'Si no puedes asistir, reprograma o cancela con anticipación para liberar el cupo; los turnos son personales e intransferibles.',
            ],
            'laboratorio' => [
                $codeLine,
                'Verifica si tus exámenes requieren ayuno previo de 8 a 12 horas según indicación médica.',
                'Presenta tu documento de identidad y las órdenes o resultados adjuntos en tu cita.',
            ],
        };
    }

    private function cleanText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $plain = RichTextSanitizer::toPlainText($value);

        return $plain !== '' ? $plain : null;
    }

    private function ucFirst(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($value, 0, 1)).mb_substr($value, 1);
    }
}
