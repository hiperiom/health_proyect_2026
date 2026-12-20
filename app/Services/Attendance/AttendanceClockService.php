<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\AttendanceClockServiceInterface;
use App\Enums\AttendanceEventType;
use App\Exceptions\AttendanceDomainException;
use App\Jobs\EvaluateAttendanceDiscrepanciesJob;
use App\Models\StaffAttendanceChallenge;
use App\Models\StaffAttendanceDevice;
use App\Models\StaffAttendanceLog;
use App\Models\StaffShift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final readonly class AttendanceClockService implements AttendanceClockServiceInterface
{
    private const MAX_PIN_ATTEMPTS = 5;

    private const PIN_LOCK_MINUTES = 15;

    public function __construct(
        private AttendanceCryptoService $cryptoService,
        private AttendanceStateMachine $stateMachine,
    ) {}

    /**
     * @param  array{
     *     device_uuid: string,
     *     challenge_uuid: string,
     *     nonce: string,
     *     event_type: string,
     *     pin: string,
     *     signature: string,
     *     client_timestamp: string,
     *     client_reported_at?: string|null,
     *     is_coverage_shift?: bool,
     *     notes?: string|null
     * }  $payload
     */
    public function recordEvent(
        User $user,
        array $payload,
        ?string $serverIp,
        ?string $userAgent,
    ): StaffAttendanceLog {
        $device = StaffAttendanceDevice::query()
            ->where('device_uuid', $payload['device_uuid'])
            ->where('user_id', $user->id)
            ->first();

        if ($device === null || $device->status !== 'active') {
            throw new AttendanceDomainException(
                'El dispositivo no está enrolado o fue revocado para este colaborador.',
                403,
                'DEVICE_NOT_ACTIVE'
            );
        }

        if ($device->pin_locked_until !== null && $device->pin_locked_until->isFuture()) {
            $retryAfter = max(1, (int) now()->diffInSeconds($device->pin_locked_until, false));

            throw new AttendanceDomainException(
                "PIN bloqueado temporalmente por intentos fallidos. Intenta de nuevo en {$retryAfter} segundos.",
                423,
                'PIN_LOCKED',
                [
                    'locked_until' => $device->pin_locked_until->toIso8601String(),
                    'retry_after_seconds' => $retryAfter,
                ]
            );
        }

        // Verify PIN outside the challenge transaction so failed attempt counters are always persisted.
        if (! Hash::check($payload['pin'], $device->pin_hash)) {
            $attempts = $device->pin_failed_attempts + 1;

            if ($attempts >= self::MAX_PIN_ATTEMPTS) {
                $lockedUntil = now()->addMinutes(self::PIN_LOCK_MINUTES);
                $device->update([
                    'pin_failed_attempts' => 0,
                    'pin_locked_until' => $lockedUntil,
                ]);

                throw new AttendanceDomainException(
                    'PIN incorrecto. Dispositivo bloqueado por '.self::PIN_LOCK_MINUTES.' minutos por seguridad.',
                    423,
                    'PIN_LOCKED',
                    [
                        'locked_until' => $lockedUntil->toIso8601String(),
                        'retry_after_seconds' => self::PIN_LOCK_MINUTES * 60,
                    ]
                );
            }

            $device->update(['pin_failed_attempts' => $attempts]);
            $remaining = self::MAX_PIN_ATTEMPTS - $attempts;

            throw new AttendanceDomainException(
                "PIN de fichaje incorrecto. Te quedan {$remaining} intentos.",
                422,
                'PIN_INVALID',
                ['remaining_attempts' => $remaining]
            );
        }

        $device->update([
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ]);

        $eventType = AttendanceEventType::from($payload['event_type']);

        if (! $eventType->isOperational()) {
            throw new AttendanceDomainException(
                'Tipo de evento no válido para fichaje operativo.',
                422,
                'INVALID_EVENT_TYPE'
            );
        }

        $log = DB::transaction(function () use ($user, $device, $eventType, $payload, $serverIp, $userAgent): StaffAttendanceLog {
            /** @var StaffAttendanceChallenge|null $challenge */
            $challenge = StaffAttendanceChallenge::query()
                ->where('challenge_uuid', $payload['challenge_uuid'])
                ->lockForUpdate()
                ->first();

            if ($challenge === null || ! hash_equals($challenge->nonce, $payload['nonce'])) {
                throw new AttendanceDomainException(
                    'El reto QR escaneado no es válido.',
                    422,
                    'CHALLENGE_INVALID'
                );
            }

            if ($challenge->consumed_at !== null) {
                throw new AttendanceDomainException(
                    'Este código QR ya fue utilizado. Escanea el siguiente código generado por el tótem.',
                    422,
                    'CHALLENGE_CONSUMED'
                );
            }

            if ($challenge->expires_at->isPast()) {
                throw new AttendanceDomainException(
                    'El código QR del tótem expiró. Espera la rotación automática o solicita un nuevo QR.',
                    422,
                    'CHALLENGE_EXPIRED'
                );
            }

            $canonicalPayload = $this->cryptoService->canonicalChallengePayload(
                $challenge->challenge_uuid,
                $challenge->nonce,
                $device->device_uuid,
                $eventType->value,
                $payload['client_timestamp'],
            );

            if (! $this->cryptoService->verifyEcdsaSignature($device->public_key_pem, $canonicalPayload, $payload['signature'])) {
                throw new AttendanceDomainException(
                    'Firma criptográfica del dispositivo inválida. Verifica que estés usando el navegador/PWA donde enrolaste tu clave.',
                    403,
                    'INVALID_SIGNATURE'
                );
            }

            $currentState = $this->stateMachine->currentStateForUser($user);
            $nextState = $this->stateMachine->transition($currentState, $eventType);
            $serverNow = now();

            $challenge->update([
                'consumed_at' => $serverNow,
                'consumed_by_device_id' => $device->id,
            ]);

            $device->update([
                'last_used_at' => $serverNow,
                'last_seen_ip' => $serverIp,
            ]);

            $matchedShift = $this->findRelevantShift($user, $serverNow);
            $previousLog = StaffAttendanceLog::query()->orderByDesc('id')->first(['id', 'payload_hash']);
            $eventUuid = (string) Str::uuid();
            $clientReportedAt = CarbonImmutable::parse($payload['client_reported_at'] ?? $payload['client_timestamp']);
            $isCoverageShift = (bool) ($payload['is_coverage_shift'] ?? false);
            $cleanNotes = isset($payload['notes']) && trim((string) $payload['notes']) !== ''
                ? trim((string) $payload['notes'])
                : null;

            $hashPayload = [
                'event_uuid' => $eventUuid,
                'user_id' => $user->id,
                'device_id' => $device->id,
                'challenge_id' => $challenge->id,
                'event_type' => $eventType->value,
                'previous_state' => $currentState->value,
                'new_state' => $nextState->value,
                'server_occurred_at' => $serverNow->toIso8601String(),
                'totem_code' => $challenge->totem_code,
                'service_area' => $challenge->service_area,
                'is_coverage_shift' => $isCoverageShift,
            ];

            $payloadHash = $this->cryptoService->computeLogHash($previousLog?->payload_hash, $hashPayload);

            return StaffAttendanceLog::query()->create([
                'event_uuid' => $eventUuid,
                'user_id' => $user->id,
                'device_id' => $device->id,
                'challenge_id' => $challenge->id,
                'staff_shift_id' => $matchedShift?->id,
                'staff_role_slug' => $device->staff_role_slug,
                'service_area' => $challenge->service_area,
                'event_type' => $eventType->value,
                'previous_state' => $currentState->value,
                'new_state' => $nextState->value,
                'signature_verified' => true,
                'pin_verified' => true,
                'is_coverage_shift' => $isCoverageShift,
                'server_occurred_at' => $serverNow,
                'client_reported_at' => $clientReportedAt,
                'server_ip' => $serverIp,
                'user_agent' => $userAgent !== null ? substr($userAgent, 0, 255) : null,
                'totem_code' => $challenge->totem_code,
                'payload_hash' => $payloadHash,
                'previous_hash' => $previousLog?->payload_hash,
                'notes' => $cleanNotes,
                'metadata' => [
                    'device_label' => $device->device_label,
                    'public_key_fingerprint' => $device->public_key_fingerprint,
                    'totem_issued_at' => $challenge->issued_at->toIso8601String(),
                ],
            ]);
        });

        EvaluateAttendanceDiscrepanciesJob::dispatch($log->id)->afterCommit();

        return $log;
    }

    public function appendCorrectionNote(
        User $actor,
        StaffAttendanceLog $originalLog,
        string $note,
        ?string $serverIp,
        ?string $userAgent,
    ): StaffAttendanceLog {
        return DB::transaction(function () use ($actor, $originalLog, $note, $serverIp, $userAgent): StaffAttendanceLog {
            $serverNow = now();
            $currentState = $this->stateMachine->currentStateForUser($originalLog->user);
            $previousLog = StaffAttendanceLog::query()->orderByDesc('id')->first(['id', 'payload_hash']);
            $eventUuid = (string) Str::uuid();
            $cleanNote = trim($note);

            $hashPayload = [
                'event_uuid' => $eventUuid,
                'user_id' => $originalLog->user_id,
                'event_type' => AttendanceEventType::CorrectionNote->value,
                'reference_log_id' => $originalLog->id,
                'server_occurred_at' => $serverNow->toIso8601String(),
                'actor_user_id' => $actor->id,
                'note' => $cleanNote,
            ];

            $payloadHash = $this->cryptoService->computeLogHash($previousLog?->payload_hash, $hashPayload);

            return StaffAttendanceLog::query()->create([
                'event_uuid' => $eventUuid,
                'user_id' => $originalLog->user_id,
                'device_id' => null,
                'challenge_id' => null,
                'staff_shift_id' => $originalLog->staff_shift_id,
                'staff_role_slug' => $originalLog->staff_role_slug,
                'service_area' => $originalLog->service_area,
                'event_type' => AttendanceEventType::CorrectionNote->value,
                'previous_state' => $currentState->value,
                'new_state' => $currentState->value,
                'signature_verified' => false,
                'pin_verified' => false,
                'is_coverage_shift' => $originalLog->is_coverage_shift,
                'server_occurred_at' => $serverNow,
                'server_ip' => $serverIp,
                'user_agent' => $userAgent !== null ? substr($userAgent, 0, 255) : null,
                'reference_log_id' => $originalLog->id,
                'payload_hash' => $payloadHash,
                'previous_hash' => $previousLog?->payload_hash,
                'notes' => $cleanNote,
                'metadata' => [
                    'corrected_by_user_id' => $actor->id,
                    'corrected_by_name' => $actor->name,
                    'reference_event_uuid' => $originalLog->event_uuid,
                ],
            ]);
        });
    }

    private function findRelevantShift(User $user, CarbonImmutable $serverNow): ?StaffShift
    {
        return StaffShift::query()
            ->where('staff_user_id', $user->id)
            ->whereIn('shift_date', [
                $serverNow->subDay()->toDateString(),
                $serverNow->toDateString(),
                $serverNow->addDay()->toDateString(),
            ])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('shift_date')
            ->first();
    }
}
