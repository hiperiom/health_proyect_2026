<?php

declare(strict_types=1);

namespace App\Services\Appointments;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AppointmentBookingAuditService implements AppointmentBookingAuditServiceInterface
{
    /**
     * @var list<string>
     */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'pass',
        'pin',
        'otp',
        'token',
        'secret',
        'authorization',
        'cookie',
        'api_key',
    ];

    /**
     * @var array<string, string>
     */
    private const FIELD_LABELS = [
        'status' => 'Estado',
        'arrival_order' => 'Turno',
        'queue_number' => 'Cupo de agenda',
        'checked_in_at' => 'Check-in',
        'checked_in_by_user_id' => 'Chequeado por',
        'confirmed_at' => 'Confirmada el',
        'confirmed_by_user_id' => 'Confirmada por',
        'called_at' => 'Último llamado',
        'called_by_user_id' => 'Llamada por',
        'call_count' => 'Total de llamados',
        'deferred_at' => 'Rezagada el',
        'deferred_by_user_id' => 'Rezagada por',
        'deferred_count' => 'Veces rezagada',
        'rescheduled_at' => 'Reprogramada el',
        'rescheduled_by_user_id' => 'Reprogramada por',
        'cancelled_at' => 'Cancelada el',
        'cancelled_by_user_id' => 'Cancelada por',
        'cancellation_reason' => 'Motivo de cancelación',
        'appointment_date' => 'Fecha',
        'appointment_time' => 'Hora',
        'ambulatory_id' => 'Sucursal (ID)',
        'outpatient_location' => 'Sucursal',
        'outpatient_center' => 'Centro',
        'doctor_id' => 'Médico (ID)',
        'doctor_name' => 'Médico',
        'appointment_slot_id' => 'Cupo (ID)',
        'insurance_provider' => 'Aseguradora',
        'insurance_approval_code' => 'Clave / aval',
        'consultation_reason' => 'Motivo de consulta',
        'referral_notes' => 'Notas de referencia',
        'deleted_at' => 'Eliminación',
    ];

    /**
     * @var array<string, string>
     */
    private const SOURCE_LABELS = [
        'assistance_dashboard' => 'Dashboard Asistencial',
        'appointment_lifecycle' => 'Ciclo de Citas',
        'new_appointment' => 'Nueva Cita',
        'system_scheduler' => 'Tarea programada',
        'system_console' => 'Sistema / Consola',
        'model_observer' => 'Cambio directo en modelo',
    ];

    /**
     * @var array<string, string>
     */
    private const ROLE_LABELS = [
        'superusuario' => 'Superusuario',
        'admin' => 'Administrador',
        'asistencial' => 'Personal Asistencial',
        'enfermeria' => 'Enfermería',
        'doctor' => 'Médico',
        'paciente' => 'Paciente',
        'system' => 'Sistema',
    ];

    /**
     * @var array<int, int>
     */
    private array $suppressedBookings = [];

    private int $suppressedCreationDepth = 0;

    public function record(
        AppointmentBooking $booking,
        string $eventType,
        ?User $actor = null,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?string $notes = null,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
        ?string $source = null,
        ?string $actionCategory = null,
    ): AppointmentBookingStatusHistory {
        $context = $this->resolveRequestContext();
        $resolvedToStatus = $toStatus ?? (string) $booking->status;
        $descriptor = $this->describeEvent($eventType, $resolvedToStatus);
        $resolvedCategory = $actionCategory ?? $descriptor['category'];
        $resolvedSource = $source ?? $this->resolveDefaultSource();
        $actorRole = $this->resolveActorRoleSlug($actor);

        $cleanOldValues = $this->sanitizeData($oldValues);
        $cleanNewValues = $this->sanitizeData($newValues);
        $cleanMetadata = $this->sanitizeData($metadata);

        $history = AppointmentBookingStatusHistory::query()->create([
            'appointment_booking_id' => $booking->id,
            'from_status' => $fromStatus,
            'to_status' => $resolvedToStatus,
            'event_type' => $eventType,
            'action_category' => $resolvedCategory,
            'source' => $resolvedSource,
            'changed_by_user_id' => $actor?->id,
            'changed_by_role' => $actorRole,
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            'old_values' => $cleanOldValues !== [] ? $cleanOldValues : null,
            'new_values' => $cleanNewValues !== [] ? $cleanNewValues : null,
            'metadata' => $cleanMetadata !== [] ? $cleanMetadata : null,
            'ip_address' => $context['ip_address'],
            'user_agent' => $context['user_agent'],
            'created_at' => now(),
        ]);

        $auditAction = match ($eventType) {
            'details_viewed' => 'SELECT',
            'created' => 'INSERT',
            'soft_deleted' => 'DELETE',
            default => 'UPDATE',
        };

        AuditLog::query()->create([
            'user_id' => $actor?->id,
            'action' => $auditAction,
            'target_resource' => "appointment-booking.{$eventType}",
            'target_id' => $booking->id,
            'payload' => [
                'event_type' => $eventType,
                'action_category' => $resolvedCategory,
                'source' => $resolvedSource,
                'booking_code' => $booking->code,
                'from_status' => $fromStatus,
                'to_status' => $resolvedToStatus,
                'actor_role' => $actorRole,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'old_values' => $cleanOldValues,
                'new_values' => $cleanNewValues,
                'metadata' => $cleanMetadata,
            ],
            'ip_address' => $context['ip_address'],
            'performed_at' => now()->utc(),
        ]);

        if ($resolvedCategory === 'security') {
            Log::channel('security')->warning("appointment_booking.{$eventType}", [
                'booking_id' => $booking->id,
                'booking_code' => $booking->code,
                'user_id' => $actor?->id,
                'actor_role' => $actorRole,
                'source' => $resolvedSource,
                'notes' => $notes,
                'ip' => $context['ip_address'],
                'metadata' => $cleanMetadata,
            ]);
        }

        return $history;
    }

    public function recordDetailsViewed(
        AppointmentBooking $booking,
        User $actor,
        string $source = 'assistance_dashboard',
    ): AppointmentBookingStatusHistory {
        $status = (string) $booking->status;

        return $this->record(
            booking: $booking,
            eventType: 'details_viewed',
            actor: $actor,
            fromStatus: $status,
            toStatus: $status,
            notes: 'Consulta de datos completos de la solicitud.',
            metadata: ['code' => $booking->code],
            source: $source,
            actionCategory: 'access',
        );
    }

    public function recordDeniedAccess(
        AppointmentBooking $booking,
        ?User $actor,
        string $action,
        string $reason,
        string $source = 'assistance_dashboard',
    ): AppointmentBookingStatusHistory {
        $status = (string) $booking->status;

        return $this->record(
            booking: $booking,
            eventType: 'access_denied',
            actor: $actor,
            fromStatus: $status,
            toStatus: $status,
            notes: "Acceso denegado ({$action}): {$reason}",
            metadata: [
                'attempted_action' => $action,
                'http_status' => 403,
            ],
            source: $source,
            actionCategory: 'security',
        );
    }

    public function recordRejectedAction(
        AppointmentBooking $booking,
        ?User $actor,
        string $action,
        string $reason,
        array $metadata = [],
        string $source = 'assistance_dashboard',
    ): AppointmentBookingStatusHistory {
        $status = (string) $booking->status;

        return $this->record(
            booking: $booking,
            eventType: 'action_rejected',
            actor: $actor,
            fromStatus: $status,
            toStatus: $status,
            notes: "Acción rechazada ({$action}): {$reason}",
            metadata: array_merge($metadata, [
                'attempted_action' => $action,
                'http_status' => 422,
            ]),
            source: $source,
            actionCategory: 'security',
        );
    }

    public function recordModelEvent(
        AppointmentBooking $booking,
        string $eventType,
        array $oldValues = [],
        array $newValues = [],
        ?string $notes = null,
    ): ?AppointmentBookingStatusHistory {
        /** @var User|null $actor */
        $actor = Auth::user() instanceof User ? Auth::user() : null;
        $fromStatus = isset($oldValues['status']) && is_string($oldValues['status'])
            ? $oldValues['status']
            : ($eventType === 'created' ? null : (string) $booking->status);
        $toStatus = isset($newValues['status']) && is_string($newValues['status'])
            ? $newValues['status']
            : (string) $booking->status;

        $resolvedNotes = $notes;
        if ($resolvedNotes === null && $eventType === 'updated' && $newValues !== []) {
            $labels = array_map(
                static fn (string $field): string => self::FIELD_LABELS[$field] ?? $field,
                array_keys($newValues),
            );
            $resolvedNotes = 'Campos actualizados: '.implode(', ', $labels).'.';
        }

        return $this->record(
            booking: $booking,
            eventType: $eventType,
            actor: $actor,
            fromStatus: $fromStatus,
            toStatus: $toStatus,
            notes: $resolvedNotes,
            oldValues: $oldValues,
            newValues: $newValues,
            source: $this->resolveDefaultSource(),
        );
    }

    public function withoutObserverAudit(int $bookingId, callable $callback): mixed
    {
        $this->suppressedBookings[$bookingId] = ($this->suppressedBookings[$bookingId] ?? 0) + 1;

        try {
            return $callback();
        } finally {
            $remaining = ($this->suppressedBookings[$bookingId] ?? 1) - 1;
            if ($remaining <= 0) {
                unset($this->suppressedBookings[$bookingId]);
            } else {
                $this->suppressedBookings[$bookingId] = $remaining;
            }
        }
    }

    public function withoutCreationObserverAudit(callable $callback): mixed
    {
        $this->suppressedCreationDepth++;

        try {
            return $callback();
        } finally {
            $this->suppressedCreationDepth = max(0, $this->suppressedCreationDepth - 1);
        }
    }

    public function isObserverSuppressed(int $bookingId): bool
    {
        return ($this->suppressedBookings[$bookingId] ?? 0) > 0;
    }

    public function isCreationObserverSuppressed(): bool
    {
        return $this->suppressedCreationDepth > 0;
    }

    public function describeEvent(string $eventType, ?string $toStatus = null): array
    {
        return match ($eventType) {
            'created' => ['label' => 'Solicitud creada', 'category' => 'lifecycle', 'tone' => 'primary'],
            'confirmed' => ['label' => 'Cita confirmada', 'category' => 'lifecycle', 'tone' => 'primary'],
            'preconsultation_sent' => ['label' => 'Enviada a preconsulta', 'category' => 'lifecycle', 'tone' => 'success'],
            'rescheduled' => ['label' => 'Cita reprogramada', 'category' => 'lifecycle', 'tone' => 'warning'],
            'cancelled' => ['label' => 'Cita cancelada', 'category' => 'lifecycle', 'tone' => 'danger'],
            'expired' => ['label' => 'Cita expirada', 'category' => 'lifecycle', 'tone' => 'neutral'],
            'arrival_order_updated' => ['label' => 'Turno actualizado', 'category' => 'queue', 'tone' => 'primary'],
            'checked_in' => ['label' => 'Paciente chequeado', 'category' => 'queue', 'tone' => 'success'],
            'check_in_reverted' => ['label' => 'Chequeo revertido', 'category' => 'queue', 'tone' => 'warning'],
            'patient_called' => ['label' => 'Paciente llamado', 'category' => 'queue', 'tone' => 'primary'],
            'patient_deferred' => ['label' => 'Paciente rezagado', 'category' => 'queue', 'tone' => 'warning'],
            'details_viewed' => ['label' => 'Solicitud consultada', 'category' => 'access', 'tone' => 'neutral'],
            'access_denied' => ['label' => 'Acceso denegado', 'category' => 'security', 'tone' => 'danger'],
            'action_rejected' => ['label' => 'Acción rechazada', 'category' => 'security', 'tone' => 'warning'],
            'soft_deleted' => ['label' => 'Solicitud eliminada', 'category' => 'lifecycle', 'tone' => 'danger'],
            'restored' => ['label' => 'Solicitud restaurada', 'category' => 'lifecycle', 'tone' => 'success'],
            'updated' => ['label' => 'Datos actualizados', 'category' => 'lifecycle', 'tone' => 'neutral'],
            default => [
                'label' => $toStatus !== null
                    ? AppointmentBookingStatus::resolve($toStatus)->label()
                    : 'Cambio de estado',
                'category' => 'lifecycle',
                'tone' => 'neutral',
            ],
        };
    }

    public function formatDiffChanges(?array $oldValues, ?array $newValues): array
    {
        $old = is_array($oldValues) ? $oldValues : [];
        $new = is_array($newValues) ? $newValues : [];
        $keys = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));
        $changes = [];

        foreach ($keys as $key) {
            if (in_array($key, ['updated_at', 'created_at', 'arrival_order_slot_hour'], true)) {
                continue;
            }

            $beforeRaw = $old[$key] ?? null;
            $afterRaw = $new[$key] ?? null;

            if ($beforeRaw === $afterRaw) {
                continue;
            }

            $changes[] = [
                'field' => (string) $key,
                'label' => self::FIELD_LABELS[$key] ?? str_replace('_', ' ', (string) $key),
                'before' => $this->formatFieldValue((string) $key, $beforeRaw),
                'after' => $this->formatFieldValue((string) $key, $afterRaw),
            ];
        }

        return $changes;
    }

    public function formatSourceLabel(?string $source): string
    {
        if ($source === null || trim($source) === '') {
            return 'Sistema';
        }

        $trimmed = trim($source);

        return self::SOURCE_LABELS[$trimmed] ?? str_replace(['_', '.'], ' ', ucfirst($trimmed));
    }

    public function formatRoleLabel(?string $roleSlug): ?string
    {
        if ($roleSlug === null || trim($roleSlug) === '') {
            return null;
        }

        $normalized = strtolower(trim($roleSlug));

        return self::ROLE_LABELS[$normalized] ?? ucfirst(str_replace(['_', '-'], ' ', $normalized));
    }

    private function formatFieldValue(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }

        if ($field === 'status' && is_string($value)) {
            return AppointmentBookingStatus::resolve($value)->label();
        }

        if (in_array($field, ['arrival_order', 'queue_number'], true) && is_numeric($value)) {
            return '#'.(int) $value;
        }

        if (str_ends_with($field, '_at') && is_string($value)) {
            try {
                $tz = (string) config('app.clinic_timezone', 'America/Caracas');

                return CarbonImmutable::parse($value)->setTimezone($tz)->format('d/m/Y h:i A');
            } catch (\Throwable) {
                return $value;
            }
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE) ?: null;
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitizeData(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $sanitized[(string) $key] = '[REDACTED]';

                continue;
            }

            if ($value instanceof \DateTimeInterface) {
                $sanitized[(string) $key] = $value->format(DATE_ATOM);

                continue;
            }

            if ($value instanceof \BackedEnum) {
                $sanitized[(string) $key] = $value->value;

                continue;
            }

            if (is_array($value)) {
                $sanitized[(string) $key] = $this->sanitizeData($value);

                continue;
            }

            if (is_scalar($value) || $value === null) {
                $sanitized[(string) $key] = $value;
            }
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{ip_address: string|null, user_agent: string|null}
     */
    private function resolveRequestContext(): array
    {
        if (! app()->bound('request')) {
            return ['ip_address' => null, 'user_agent' => null];
        }

        $request = request();
        $userAgent = $request->userAgent();

        return [
            'ip_address' => $request->ip(),
            'user_agent' => is_string($userAgent) && $userAgent !== ''
                ? mb_substr($userAgent, 0, 512)
                : null,
        ];
    }

    private function resolveDefaultSource(): string
    {
        if (app()->bound('request')) {
            $routeName = request()->route()?->getName();
            if (is_string($routeName) && $routeName !== '') {
                $prefix = explode('.', $routeName)[0];
                if ($prefix !== '') {
                    return str_replace('-', '_', $prefix);
                }
            }
        }

        return app()->runningInConsole() ? 'system_console' : 'model_observer';
    }

    private function resolveActorRoleSlug(?User $actor): string
    {
        if ($actor === null) {
            return 'system';
        }

        $actor->loadMissing('activeRole');
        $activeRole = $actor->activeRole ?? $actor->primaryRole();

        return $activeRole?->slug ?? 'user';
    }
}
