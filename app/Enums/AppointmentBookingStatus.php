<?php

declare(strict_types=1);

namespace App\Enums;

enum AppointmentBookingStatus: string
{
    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case WaitingAttention = 'waiting_attention';
    case Preconsultation = 'preconsultation';
    case ReadyForConsultation = 'ready_for_consultation';
    case InConsultation = 'in_consultation';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PendingConfirmation => 'Por confirmar',
            self::Confirmed => 'Confirmada',
            self::WaitingAttention => 'En espera de atención',
            self::Preconsultation => 'En preconsulta',
            self::ReadyForConsultation => 'Lista para consulta',
            self::InConsultation => 'En consulta',
            self::Completed => 'Finalizada',
            self::Cancelled => 'Cancelada',
            self::NoShow => 'No asistió',
            self::Expired => 'Expirada',
        };
    }

    public function badgeTone(): string
    {
        return match ($this) {
            self::PendingConfirmation => 'warning',
            self::Confirmed => 'primary',
            self::WaitingAttention => 'info',
            self::Preconsultation => 'info',
            self::ReadyForConsultation => 'primary',
            self::InConsultation => 'success',
            self::Completed => 'success',
            self::Cancelled => 'danger',
            self::NoShow => 'danger',
            self::Expired => 'secondary',
        };
    }

    public function isActive(): bool
    {
        return ! $this->isTerminal();
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Completed,
            self::Cancelled,
            self::NoShow,
            self::Expired,
        ], true);
    }

    public function isPatientModifiable(): bool
    {
        return in_array($this, [
            self::PendingConfirmation,
            self::Confirmed,
        ], true);
    }

    /**
     * @return list<self>
     */
    public function allowedNextForModality(AppointmentModality $modality): array
    {
        if ($modality === AppointmentModality::InPerson) {
            return match ($this) {
                self::PendingConfirmation => [self::Confirmed, self::Cancelled, self::Expired],
                self::Confirmed => [self::WaitingAttention, self::Cancelled, self::NoShow],
                self::WaitingAttention => [self::Preconsultation, self::Cancelled, self::NoShow],
                self::Preconsultation => [self::ReadyForConsultation, self::Cancelled],
                self::ReadyForConsultation => [self::InConsultation, self::Cancelled],
                self::InConsultation => [self::Completed],
                default => [],
            };
        }

        // Video & Laboratory skip Preconsultation & ReadyForConsultation.
        return match ($this) {
            self::PendingConfirmation => [self::Confirmed, self::Cancelled, self::Expired],
            self::Confirmed => [self::WaitingAttention, self::Cancelled, self::NoShow],
            self::WaitingAttention => [self::InConsultation, self::Cancelled, self::NoShow],
            self::InConsultation => [self::Completed],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return array_values(array_map(
            static fn (self $status): string => $status->value,
            array_filter(self::cases(), static fn (self $status): bool => $status->isActive()),
        ));
    }

    /**
     * @return list<string>
     */
    public static function terminalValues(): array
    {
        return array_values(array_map(
            static fn (self $status): string => $status->value,
            array_filter(self::cases(), static fn (self $status): bool => $status->isTerminal()),
        ));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function resolve(?string $raw): self
    {
        $normalized = strtolower(trim((string) $raw));

        return match ($normalized) {
            'pending', 'pending_confirmation' => self::PendingConfirmation,
            'confirmed', 'scheduled' => self::Confirmed,
            'waiting', 'waiting_attention' => self::WaitingAttention,
            'preconsultation' => self::Preconsultation,
            'ready_for_consultation' => self::ReadyForConsultation,
            'in_consultation' => self::InConsultation,
            'completed', 'attended', 'finished' => self::Completed,
            'cancelled', 'canceled' => self::Cancelled,
            'no_show' => self::NoShow,
            'expired' => self::Expired,
            default => self::Confirmed,
        };
    }
}
