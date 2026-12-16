<?php

namespace App\Services\PatientDashboard;

use App\Contracts\PatientDashboardQueryServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class PatientDashboardQueryService implements PatientDashboardQueryServiceInterface
{
    public function __construct(
        private readonly PatientRelativeServiceInterface $relativeService,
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

        $bookings = AppointmentBooking::query()
            ->where('patient_user_id', $user->id)
            ->whereNotIn('status', ['cancelled', 'canceled', 'no_show'])
            ->with([
                'healthCenter:id,name,description,google_maps_url',
                'ambulatory:id,name,description,google_maps_url',
                'appointmentSlot:id,consulting_room,start_time,end_time,queue_number',
                'doctor:id,user_id',
                'doctor.user:id,name',
                'doctor.user.usersProfile:id,user_id,photo_path',
            ])
            ->withCount('documents')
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

        $appointments = $scheduled
            ->concat($completed)
            ->map(fn (AppointmentBooking $booking): array => $this->mapBookingToCard($booking))
            ->values()
            ->all();

        return [
            'documentsCount' => $documentsCount,
            'relativesCount' => $relativesSummary['total'],
            'relativesSummary' => $relativesSummary,
            'appointments' => $appointments,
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

        if (in_array($rawStatus, ['completed', 'attended', 'finished'], true)) {
            return 'completed';
        }

        return 'scheduled';
    }

    /**
     * Transform a real AppointmentBooking model into the patient card payload.
     *
     * @return array{
     *     id: string,
     *     bookingId: int,
     *     code: string,
     *     modality: 'video'|'presencial'|'laboratorio',
     *     status: 'scheduled'|'completed',
     *     rawStatus: string,
     *     badgeLabel: string,
     *     title: string,
     *     provider: string,
     *     providerRole: string|null,
     *     providerPhoto: string|null,
     *     dateTime: string,
     *     appointmentDate: string|null,
     *     appointmentTime: string|null,
     *     queueNumber: int|null,
     *     location: string|null,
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
    private function mapBookingToCard(AppointmentBooking $booking): array
    {
        $modalityEnum = $booking->appointment_modality instanceof AppointmentModality
            ? $booking->appointment_modality
            : (AppointmentModality::tryFrom((string) $booking->appointment_modality) ?? AppointmentModality::InPerson);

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

        $doctorName = $this->cleanText($booking->doctor_name)
            ?? $this->cleanText($booking->doctor?->user?->name);

        $doctorPhoto = $booking->doctor?->user?->usersProfile?->first()?->photo_url;

        if ($uiModality === 'laboratorio') {
            $provider = $centerName ?? $doctorName ?? 'Laboratorio Clínico';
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
        $queueNumber = $booking->queue_number !== null ? (int) $booking->queue_number : null;

        $preparationNotice = null;
        if ($uiModality === 'laboratorio') {
            $preparationNotice = $labExamsCount > 0
                ? "Presenta tu código {$booking->code} y verifica requisitos de ayuno para tus {$labExamsCount} estudio(s)."
                : "Verifica si tus estudios requieren ayuno previo y presenta tu código {$booking->code}.";
        }

        return [
            'id' => (string) $booking->id,
            'bookingId' => (int) $booking->id,
            'code' => (string) $booking->code,
            'modality' => $uiModality,
            'status' => $this->resolveViewStatus($booking),
            'rawStatus' => (string) ($booking->status ?: 'confirmed'),
            'badgeLabel' => $badgeLabel,
            'title' => $title,
            'provider' => $provider,
            'providerRole' => $providerRole,
            'providerPhoto' => $providerPhoto,
            'dateTime' => $this->formatDateTime($booking),
            'appointmentDate' => $booking->appointment_date?->toDateString(),
            'appointmentTime' => $this->cleanText($booking->appointment_time),
            'queueNumber' => $queueNumber,
            'location' => $location,
            'address' => $address,
            'googleMapsUrl' => $googleMapsUrl,
            'consultationReason' => $consultationReason,
            'labExamsCount' => $labExamsCount,
            'documentsCount' => (int) ($booking->documents_count ?? 0),
            'preparationNotice' => $preparationNotice,
            'instructions' => $this->buildInstructions($uiModality, (string) $booking->code, $queueNumber, $location),
            'rating' => null,
            'ratingComment' => '',
        ];
    }

    /**
     * Format date, time and arrival queue turn cleanly in Spanish.
     */
    private function formatDateTime(AppointmentBooking $booking): string
    {
        $date = $booking->appointment_date;
        $dateLabel = 'Fecha por confirmar';

        if ($date instanceof CarbonInterface) {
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

        $formatted = $timeLabel !== null ? "{$dateLabel}, {$timeLabel}" : $dateLabel;

        if ($booking->queue_number !== null) {
            $formatted .= " · Turno #{$booking->queue_number}";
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
        ?int $queueNumber,
        ?string $location,
    ): array {
        $turnDetail = $queueNumber !== null
            ? " · Turno #{$queueNumber} por orden de llegada."
            : '.';
        $codeLine = "Código de cita: {$code}{$turnDetail}";

        return match ($uiModality) {
            'video' => [
                $codeLine,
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

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function ucFirst(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($value, 0, 1)).mb_substr($value, 1);
    }
}
