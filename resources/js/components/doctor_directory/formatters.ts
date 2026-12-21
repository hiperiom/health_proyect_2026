import type { DoctorModel } from '@/types/doctors';

const DAY_LABELS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

export function doctorInitials(name: string): string {
    const cleaned = name
        .trim()
        .replace(/^(?:dr\.?|dra\.?)\s+/i, '');

    return (
        cleaned
            .split(/\s+/)
            .filter(Boolean)
            .map((part) => part[0])
            .join('')
            .slice(0, 2)
            .toUpperCase() || 'MD'
    );
}

export function formatDoctorDisplayName(
    doctor: Pick<DoctorModel, 'name' | 'gender'>,
): string {
    const raw = doctor.name.trim();
    const cleaned = raw.replace(/^(?:dr\.?|dra\.?)\s+/i, '').trim();
    const prefix = doctor.gender === 'F' ? 'Dra.' : 'Dr.';

    return cleaned !== '' ? `${prefix} ${cleaned}` : `${prefix} Médico`;
}

export function formatCompactWorkDays(days: number[]): string {
    const normalized = Array.from(
        new Set(days.filter((day) => day >= 1 && day <= 7)),
    ).sort((a, b) => a - b);

    if (normalized.length === 0) {
        return 'Sin horario publicado';
    }

    const ranges: Array<[number, number]> = [];
    for (const day of normalized) {
        const last = ranges[ranges.length - 1];
        if (last && day === last[1] + 1) {
            last[1] = day;
        } else {
            ranges.push([day, day]);
        }
    }

    return ranges
        .map(([start, end]) => {
            const startLabel = DAY_LABELS[start - 1] ?? '';
            const endLabel = DAY_LABELS[end - 1] ?? '';

            if (end - start >= 2) {
                return `${startLabel} a ${endLabel}`;
            }

            if (end === start + 1) {
                return `${startLabel}, ${endLabel}`;
            }

            return startLabel;
        })
        .join(', ');
}

export function safeExternalMapUrl(url: string | null | undefined): string | null {
    if (!url) {
        return null;
    }

    const trimmed = url.trim();
    if (/^https?:\/\//i.test(trimmed)) {
        return trimmed;
    }

    return null;
}

export function formatYearsSince(isoDate: string | null | undefined): string | null {
    if (!isoDate) {
        return null;
    }

    const parsed = new Date(`${isoDate}T00:00:00`);
    if (Number.isNaN(parsed.getTime())) {
        return null;
    }

    const now = new Date();
    let years = now.getFullYear() - parsed.getFullYear();
    const monthDiff = now.getMonth() - parsed.getMonth();
    if (monthDiff < 0 || (monthDiff === 0 && now.getDate() < parsed.getDate())) {
        years -= 1;
    }

    if (years <= 0) {
        return 'Menos de 1 año en la red';
    }

    return years === 1 ? '1 año en la red' : `${years} años en la red`;
}
