import {
    AlertTriangle,
    BadgeCheck,
    CalendarCheck2,
    CalendarSync,
    CheckCircle2,
    CircleDashed,
    ClipboardCheck,
    Clock,
    DoorOpen,
    Hourglass,
    Megaphone,
    SkipForward,
    Stethoscope,
    TimerOff,
    UserCheck,
    UserX,
    XCircle,
} from '@lucide/vue';
import type { Component } from 'vue';

export type AppointmentStatusBadgeTone =
    | 'primary'
    | 'success'
    | 'warning'
    | 'danger'
    | 'info'
    | 'neutral';

function normalizeStatusToken(value?: string | null): string {
    if (!value) {
        return '';
    }

    return value
        .trim()
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
}

export function resolveAppointmentStatusTone(
    tone?: string | null,
    status?: string | null,
): AppointmentStatusBadgeTone {
    const normalizedTone = normalizeStatusToken(tone);

    if (
        normalizedTone === 'primary' ||
        normalizedTone === 'success' ||
        normalizedTone === 'warning' ||
        normalizedTone === 'danger' ||
        normalizedTone === 'info'
    ) {
        return normalizedTone;
    }

    if (normalizedTone === 'secondary' || normalizedTone === 'neutral') {
        return 'neutral';
    }

    switch (normalizeStatusToken(status)) {
        case 'pending_confirmation':
        case 'pending':
            return 'warning';
        case 'confirmed':
        case 'scheduled':
        case 'ready_for_consultation':
        case 'ready':
            return 'primary';
        case 'waiting_attention':
        case 'waiting':
        case 'preconsultation':
        case 'in_triage':
            return 'info';
        case 'in_consultation':
        case 'active':
        case 'completed':
        case 'attended':
        case 'finished':
            return 'success';
        case 'cancelled':
        case 'canceled':
        case 'no_show':
            return 'danger';
        case 'expired':
        default:
            return 'neutral';
    }
}

export function resolveAppointmentStatusIcon(
    status?: string | null,
    label?: string | null,
): Component {
    const normalizedLabel = normalizeStatusToken(label);
    const normalizedStatus = normalizeStatusToken(status);

    // Priority 1: Contextual labels override base status icons (e.g. "Admitido", "Conflicto agenda")
    if (normalizedLabel) {
        if (normalizedLabel.startsWith('conflicto')) {
            return AlertTriangle;
        }

        if (normalizedLabel === 'admitido') {
            return UserCheck;
        }

        if (normalizedLabel === 'en sala') {
            return DoorOpen;
        }

        if (normalizedLabel === 'en triaje') {
            return ClipboardCheck;
        }

        if (normalizedLabel.startsWith('rezagado')) {
            return SkipForward;
        }

        if (
            normalizedLabel === 'reprogramada' ||
            normalizedLabel === 'reprogramado'
        ) {
            return CalendarSync;
        }

        if (
            normalizedLabel === 'llamado' ||
            normalizedLabel === 'en llamado'
        ) {
            return Megaphone;
        }

        if (normalizedLabel === 'pendiente') {
            return Clock;
        }
    }

    // Priority 2: Official status enum / key
    switch (normalizedStatus) {
        case 'pending_confirmation':
        case 'pending':
            return Clock;
        case 'confirmed':
        case 'scheduled':
            return CalendarCheck2;
        case 'waiting_attention':
        case 'waiting':
            return Hourglass;
        case 'preconsultation':
        case 'in_triage':
            return ClipboardCheck;
        case 'ready_for_consultation':
        case 'ready':
            return BadgeCheck;
        case 'in_consultation':
        case 'active':
            return Stethoscope;
        case 'completed':
        case 'attended':
        case 'finished':
            return CheckCircle2;
        case 'cancelled':
        case 'canceled':
            return XCircle;
        case 'no_show':
            return UserX;
        case 'expired':
            return TimerOff;
        case 'rescheduled':
            return CalendarSync;
        case 'deferred':
            return SkipForward;
        case 'called':
            return Megaphone;
        case 'conflict':
            return AlertTriangle;
        case 'en_sala':
            return DoorOpen;
        case 'checked_in':
        case 'admitido':
            return UserCheck;
    }

    // Priority 3: Official Spanish label fallback (e.g. audit transitions without raw enum)
    switch (normalizedLabel) {
        case 'por confirmar':
            return Clock;
        case 'confirmada':
        case 'programada':
            return CalendarCheck2;
        case 'en espera':
        case 'en espera de atencion':
            return Hourglass;
        case 'en preconsulta':
            return ClipboardCheck;
        case 'lista para consulta':
            return BadgeCheck;
        case 'en consulta':
        case 'consulta en curso':
            return Stethoscope;
        case 'finalizada':
        case 'consulta finalizada':
            return CheckCircle2;
        case 'cancelada':
            return XCircle;
        case 'no asistio':
            return UserX;
        case 'expirada':
            return TimerOff;
        default:
            return CircleDashed;
    }
}
