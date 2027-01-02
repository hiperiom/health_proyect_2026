<?php

namespace App\Services\Telemedicine;

use App\Contracts\OpenViduServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Support\RichTextSanitizer;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TelemedicineService implements TelemedicineServiceInterface
{
    public function __construct(
        protected OpenViduServiceInterface $openVidu,
    ) {}

    public function listAccessibleSessions(User $user): Collection
    {
        $query = TelemedicineSession::query()
            ->with(['doctor:id,name,email', 'patient:id,name,email'])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 WHEN status = 'scheduled' THEN 1 ELSE 2 END")
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id');

        if ($user->activeRole?->slug !== Role::SUPERUSER_SLUG) {
            $query->where(function ($builder) use ($user): void {
                $builder
                    ->where('doctor_user_id', $user->id)
                    ->orWhere('patient_user_id', $user->id);
            });
        }

        return $query->get();
    }

    public function saveClinicalNotes(TelemedicineSession $session, string $notes): TelemedicineSession
    {
        $session->clinical_notes = RichTextSanitizer::sanitize($notes) ?? '';

        if ($session->status === 'scheduled') {
            $session->status = 'active';
            $session->started_at = $session->started_at ?? now();
        }

        $session->save();

        return $session->refresh();
    }

    public function addPrescription(TelemedicineSession $session, User $doctor, array $payload): array
    {
        $existing = is_array($session->prescriptions) ? $session->prescriptions : [];
        $sequence = str_pad((string) (count($existing) + 1), 3, '0', STR_PAD_LEFT);

        $record = [
            'id' => 'rx-'.Str::uuid()->toString(),
            'code' => 'RX-'.$session->code.'-'.$sequence,
            'issued_at' => now()->format('d/m/Y h:i A'),
            'doctor_name' => $doctor->name,
            'notes' => trim((string) ($payload['notes'] ?? '')),
            'items' => array_values(array_map(
                static fn (array $item): array => [
                    'drug' => trim($item['drug']),
                    'presentation' => trim($item['presentation']),
                    'dosage' => trim($item['dosage']),
                    'frequency' => trim($item['frequency']),
                    'duration' => trim($item['duration']),
                    'instructions' => trim((string) ($item['instructions'] ?? '')),
                ],
                $payload['items'],
            )),
        ];

        array_unshift($existing, $record);
        $session->prescriptions = $existing;
        $session->save();

        return $record;
    }

    public function removePrescription(TelemedicineSession $session, string $prescriptionId): TelemedicineSession
    {
        $existing = is_array($session->prescriptions) ? $session->prescriptions : [];
        $session->prescriptions = array_values(array_filter(
            $existing,
            static fn (array $item): bool => (string) ($item['id'] ?? '') !== $prescriptionId,
        ));
        $session->save();

        return $session->refresh();
    }

    public function addLabOrder(TelemedicineSession $session, User $doctor, array $payload): array
    {
        $existing = is_array($session->lab_orders) ? $session->lab_orders : [];
        $sequence = str_pad((string) (count($existing) + 1), 3, '0', STR_PAD_LEFT);

        $record = [
            'id' => 'lab-'.Str::uuid()->toString(),
            'code' => 'LAB-'.$session->code.'-'.$sequence,
            'issued_at' => now()->format('d/m/Y h:i A'),
            'doctor_name' => $doctor->name,
            'priority' => $payload['priority'],
            'studies' => array_values(array_unique(array_map('trim', $payload['studies']))),
            'observations' => RichTextSanitizer::sanitize((string) ($payload['observations'] ?? '')) ?? '',
        ];

        array_unshift($existing, $record);
        $session->lab_orders = $existing;
        $session->save();

        return $record;
    }

    public function removeLabOrder(TelemedicineSession $session, string $orderId): TelemedicineSession
    {
        $existing = is_array($session->lab_orders) ? $session->lab_orders : [];
        $session->lab_orders = array_values(array_filter(
            $existing,
            static fn (array $item): bool => (string) ($item['id'] ?? '') !== $orderId,
        ));
        $session->save();

        return $session->refresh();
    }

    public function addCertificate(TelemedicineSession $session, User $doctor, array $payload): array
    {
        $existing = is_array($session->certificates) ? $session->certificates : [];
        $sequence = str_pad((string) (count($existing) + 1), 3, '0', STR_PAD_LEFT);

        $type = $payload['type'];
        $restDays = $type === 'rest' ? max(1, (int) $payload['rest_days']) : 0;
        $startDate = CarbonImmutable::parse($payload['start_date']);
        $endDate = $restDays > 0 ? $startDate->addDays($restDays - 1) : $startDate;

        $record = [
            'id' => 'cert-'.Str::uuid()->toString(),
            'code' => 'CON-'.$session->code.'-'.$sequence,
            'issued_at' => now()->format('d/m/Y h:i A'),
            'doctor_name' => $doctor->name,
            'type' => $type,
            'type_label' => $type === 'rest' ? 'Reposo Médico' : 'Constancia de Asistencia',
            'rest_days' => $restDays,
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
            'cie10_code' => strtoupper(trim((string) ($payload['cie10_code'] ?? ''))),
            'diagnosis' => trim((string) ($payload['diagnosis'] ?? '')),
            'observations' => RichTextSanitizer::sanitize((string) ($payload['observations'] ?? '')) ?? '',
        ];

        array_unshift($existing, $record);
        $session->certificates = $existing;
        $session->save();

        return $record;
    }

    public function removeCertificate(TelemedicineSession $session, string $certificateId): TelemedicineSession
    {
        $existing = is_array($session->certificates) ? $session->certificates : [];
        $session->certificates = array_values(array_filter(
            $existing,
            static fn (array $item): bool => (string) ($item['id'] ?? '') !== $certificateId,
        ));
        $session->save();

        return $session->refresh();
    }

    public function endConsultation(TelemedicineSession $session): TelemedicineSession
    {
        $this->openVidu->closeSession($session);

        $session->status = 'completed';
        $session->ended_at = now();
        $session->save();

        return $session->refresh();
    }

    public function reopenConsultation(TelemedicineSession $session): TelemedicineSession
    {
        $session->status = 'active';
        $session->started_at = $session->started_at ?? now();
        $session->ended_at = null;
        $session->refreshInviteTokenExpiry();
        $session->save();

        return $session->refresh();
    }

    public function syncForBooking(AppointmentBooking $booking): ?TelemedicineSession
    {
        if (
            ! Schema::hasTable('telemedicine_sessions')
            || ! Schema::hasColumn('telemedicine_sessions', 'appointment_booking_id')
        ) {
            return null;
        }

        $existing = TelemedicineSession::withTrashed()
            ->where('appointment_booking_id', $booking->id)
            ->first();

        if ($booking->appointment_modality !== AppointmentModality::Video) {
            if ($existing !== null && ! in_array($existing->status, ['completed', 'cancelled'], true)) {
                $existing->status = 'cancelled';
                $existing->save();
            }

            return null;
        }

        $booking->loadMissing(['doctor:id,user_id', 'patient:id,name']);

        $doctorUserId = $booking->doctor?->user_id;

        if ($doctorUserId === null || $booking->patient_user_id === null) {
            return null;
        }

        $scheduledAt = $this->resolveBookingScheduledAt($booking);
        $targetStatus = $this->resolveSessionStatusForBooking($booking, $existing);
        $expiresAt = $this->resolveInviteExpiry($scheduledAt);

        $specialtyName = Str::limit(trim((string) ($booking->specialty_name ?: 'Medicina General')), 120, '');
        $reason = Str::limit(trim((string) ($booking->consultation_reason ?: 'Videoconsulta médica')), 255, '');

        if ($existing === null) {
            if (in_array($targetStatus, ['cancelled', 'completed'], true)) {
                return null;
            }

            $baseCode = 'TLM-'.trim((string) ($booking->code ?: $booking->id));
            $candidateCode = Str::limit($baseCode, 40, '');

            if (TelemedicineSession::withTrashed()->where('code', $candidateCode)->exists()) {
                $suffix = '-'.$booking->id;
                $candidateCode = Str::limit($baseCode, 40 - strlen($suffix), '').$suffix;
            }

            $openViduSessionId = Str::limit(
                'med-tlm-'.Str::slug((string) ($booking->code ?: 'cita')).'-'.$booking->id,
                120,
                '',
            );

            return TelemedicineSession::query()->create([
                'appointment_booking_id' => $booking->id,
                'code' => $candidateCode,
                'openvidu_session_id' => $openViduSessionId,
                'doctor_user_id' => (int) $doctorUserId,
                'patient_user_id' => (int) $booking->patient_user_id,
                'specialty_name' => $specialtyName,
                'reason' => $reason,
                'status' => $targetStatus,
                'scheduled_at' => $scheduledAt,
                'invite_token_expires_at' => $expiresAt,
            ]);
        }

        if ($existing->trashed() && $targetStatus !== 'cancelled') {
            $existing->restore();
        }

        $scheduleChanged = $existing->scheduled_at?->toIso8601String() !== $scheduledAt->toIso8601String();

        $existing->fill([
            'doctor_user_id' => (int) $doctorUserId,
            'patient_user_id' => (int) $booking->patient_user_id,
            'specialty_name' => $specialtyName,
            'reason' => $reason,
            'scheduled_at' => $scheduledAt,
            'status' => $targetStatus,
        ]);

        if ($targetStatus === 'completed' && $existing->ended_at === null) {
            $existing->ended_at = now();
        } elseif (in_array($targetStatus, ['scheduled', 'active'], true)) {
            $existing->ended_at = null;
        }

        if ($scheduleChanged || $existing->invite_token_expires_at === null) {
            $existing->invite_token_expires_at = $expiresAt;
        }

        if ($existing->isDirty()) {
            $existing->save();
        }

        return $existing;
    }

    public function ensureJoinableSessionForBooking(AppointmentBooking $booking): TelemedicineSession
    {
        $session = $this->syncForBooking($booking);

        if ($session === null) {
            throw ValidationException::withMessages([
                'booking' => 'No se pudo preparar la sala de videoconsulta para esta cita.',
            ]);
        }

        if (in_array($session->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'booking' => 'Esta videoconsulta ya no se encuentra activa.',
            ]);
        }

        $session->ensureInviteToken();

        if ($session->invite_token_expires_at === null || $session->invite_token_expires_at->lt(now()->addHours(2))) {
            $fromScheduled = $session->scheduled_at?->copy()->addHours(12);
            $fromNow = now()->addHours(12);
            $session->invite_token_expires_at = ($fromScheduled !== null && $fromScheduled->gt($fromNow))
                ? $fromScheduled
                : $fromNow;
            $session->save();
        }

        return $session;
    }

    private function resolveBookingScheduledAt(AppointmentBooking $booking): Carbon
    {
        $dateStr = $booking->appointment_date?->toDateString();

        if ($dateStr === null) {
            return now();
        }

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $rawTime = trim((string) ($booking->appointment_time ?? ''));
        $timeStr = preg_match('/^\d{1,2}:\d{2}/', $rawTime, $matches) === 1
            ? $matches[0]
            : '08:00';

        return Carbon::parse("{$dateStr} {$timeStr}", $clinicTimezone)
            ->setTimezone((string) config('app.timezone', 'UTC'));
    }

    private function resolveSessionStatusForBooking(
        AppointmentBooking $booking,
        ?TelemedicineSession $existing,
    ): string {
        if ($booking->trashed()) {
            return 'cancelled';
        }

        return match ($booking->statusEnum()) {
            AppointmentBookingStatus::Cancelled,
            AppointmentBookingStatus::NoShow,
            AppointmentBookingStatus::Expired => 'cancelled',
            AppointmentBookingStatus::Completed => 'completed',
            AppointmentBookingStatus::InConsultation => 'active',
            default => $existing?->status === 'active' ? 'active' : 'scheduled',
        };
    }

    private function resolveInviteExpiry(CarbonInterface $scheduledAt): CarbonInterface
    {
        $minExpiry = now()->addHours(12);

        if ($scheduledAt->isFuture()) {
            $fromScheduled = $scheduledAt->copy()->addHours(12);

            return $fromScheduled->gt($minExpiry) ? $fromScheduled : $minExpiry;
        }

        return $minExpiry;
    }
}
