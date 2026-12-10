import type {
    WaitingRoomPatientStatus,
    WaitingRoomProvider,
    WaitingRoomProviderStatus,
    WaitingRoomStatusMeta,
} from '@/types/waiting_room';

export const WAITING_ROOM_STATUS_LIST: WaitingRoomStatusMeta[] = [
    {
        key: 'available',
        label: 'Disponible',
        filterLabel: 'Disponibles',
        dotClass: 'bg-emerald-500',
        badgeClass:
            'bg-emerald-500/15 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300',
        headerClass:
            'border-l-[3px] border-l-emerald-500 bg-gradient-to-br from-emerald-500/10 to-card',
        avatarClass: 'bg-gradient-to-br from-emerald-500 to-emerald-600',
    },
    {
        key: 'with-patient',
        label: 'Con Paciente',
        filterLabel: 'Con Paciente',
        dotClass: 'bg-amber-500',
        badgeClass:
            'bg-amber-500/15 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300',
        headerClass:
            'border-l-[3px] border-l-amber-500 bg-gradient-to-br from-amber-500/10 to-card',
        avatarClass: 'bg-gradient-to-br from-amber-500 to-amber-600',
    },
    {
        key: 'in-surgery',
        label: 'En Cirugía',
        filterLabel: 'En Cirugía',
        dotClass: 'bg-rose-500',
        badgeClass:
            'bg-rose-500/15 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300',
        headerClass:
            'border-l-[3px] border-l-rose-500 bg-gradient-to-br from-rose-500/10 to-card',
        avatarClass: 'bg-gradient-to-br from-rose-500 to-rose-600',
    },
    {
        key: 'on-break',
        label: 'En Descanso',
        filterLabel: 'En Descanso',
        dotClass: 'bg-blue-500',
        badgeClass:
            'bg-blue-500/15 text-blue-700 dark:bg-blue-500/20 dark:text-blue-300',
        headerClass:
            'border-l-[3px] border-l-blue-500 bg-gradient-to-br from-blue-500/10 to-card',
        avatarClass: 'bg-gradient-to-br from-blue-500 to-blue-600',
    },
    {
        key: 'busy',
        label: 'Ocupado',
        filterLabel: 'Ocupados',
        dotClass: 'bg-slate-500',
        badgeClass:
            'bg-muted text-muted-foreground dark:bg-muted dark:text-foreground/80',
        headerClass:
            'border-l-[3px] border-l-slate-500 bg-gradient-to-br from-muted/70 to-card',
        avatarClass: 'bg-gradient-to-br from-slate-500 to-slate-600',
    },
    {
        key: 'other',
        label: 'Otro',
        filterLabel: 'Otros',
        dotClass: 'bg-violet-500',
        badgeClass:
            'bg-violet-500/15 text-violet-700 dark:bg-violet-500/20 dark:text-violet-300',
        headerClass:
            'border-l-[3px] border-l-violet-500 bg-gradient-to-br from-violet-500/10 to-card',
        avatarClass: 'bg-gradient-to-br from-violet-500 to-violet-600',
    },
];

export const WAITING_ROOM_STATUS_MAP: Record<
    WaitingRoomProviderStatus,
    WaitingRoomStatusMeta
> = WAITING_ROOM_STATUS_LIST.reduce(
    (acc, item) => {
        acc[item.key] = item;
        return acc;
    },
    {} as Record<WaitingRoomProviderStatus, WaitingRoomStatusMeta>,
);

export const WAITING_ROOM_PATIENT_STATUS_CONFIG: Record<
    WaitingRoomPatientStatus,
    {
        label: string;
        tagClass: string;
        spinning?: boolean;
        pulse?: boolean;
    }
> = {
    waiting: {
        label: 'Esperando',
        tagClass: 'border border-border bg-card text-muted-foreground',
    },
    'next-up': {
        label: 'Siguiente',
        tagClass:
            'bg-emerald-500/15 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300',
        pulse: true,
    },
    'with-provider': {
        label: 'Con Proveedor',
        tagClass:
            'bg-amber-500/15 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300',
        spinning: true,
    },
    'in-surgery': {
        label: 'En Cirugía',
        tagClass:
            'bg-rose-500/15 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300',
        spinning: true,
    },
    'see-desk': {
        label: 'Ver Recepción',
        tagClass:
            'bg-violet-500/15 text-violet-700 dark:bg-violet-500/20 dark:text-violet-300',
    },
};

export const WAITING_ROOM_PROVIDERS: WaitingRoomProvider[] = [
    {
        id: 1,
        name: 'Dr. Ahmed, MD',
        specialty: 'Medicina General',
        status: 'available',
        patients: [
            {
                id: 136,
                appt: '2:10 PM',
                arrival: '1:50 PM',
                status: 'next-up',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 2,
        name: 'Dr. Charles, MD',
        specialty: 'Medicina Interna',
        status: 'with-patient',
        patients: [
            {
                id: 111,
                appt: '1:00 PM',
                arrival: '12:45 PM',
                status: 'with-provider',
                time: '2:05 PM',
            },
            {
                id: 122,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
            {
                id: 135,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'see-desk',
                time: null,
            },
        ],
        extra: 1,
    },
    {
        id: 3,
        name: 'Dr. Holmes, MD',
        specialty: 'Pediatría',
        status: 'with-patient',
        patients: [
            {
                id: 115,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'with-provider',
                time: '2:00 PM',
            },
            {
                id: 123,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
            {
                id: 134,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 4,
        name: 'Dr. Lorentz, MD',
        specialty: 'Cardiología',
        status: 'other',
        patients: [
            {
                id: 114,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'with-provider',
                time: '2:05 PM',
            },
            {
                id: 124,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 5,
        name: "Dr. O'Neill, MD",
        specialty: 'Neurología',
        status: 'with-patient',
        patients: [
            {
                id: 116,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'with-provider',
                time: '2:00 PM',
            },
        ],
        extra: 0,
    },
    {
        id: 6,
        name: 'Dr. Carver, MD',
        specialty: 'Cirugía General',
        status: 'in-surgery',
        patients: [
            {
                id: 113,
                appt: '1:00 PM',
                arrival: '12:30 PM',
                status: 'in-surgery',
                time: '1:00 PM',
            },
        ],
        extra: 0,
    },
    {
        id: 7,
        name: 'Dr. Dos Santos, MD',
        specialty: 'Dermatología',
        status: 'other',
        patients: [
            {
                id: 118,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'with-provider',
                time: '2:00 PM',
            },
            {
                id: 126,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
            {
                id: 132,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 8,
        name: 'Dr. Jones, MD',
        specialty: 'Ortopedia',
        status: 'with-patient',
        patients: [
            {
                id: 120,
                appt: '2:10 PM',
                arrival: '1:45 PM',
                status: 'with-provider',
                time: '2:08 PM',
            },
            {
                id: 112,
                appt: '2:30 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
            {
                id: 133,
                appt: '2:50 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 9,
        name: 'Dr. Miles, MD',
        specialty: 'Endocrinología',
        status: 'busy',
        patients: [
            {
                id: 121,
                appt: '2:10 PM',
                arrival: '1:45 PM',
                status: 'next-up',
                time: null,
            },
            {
                id: 125,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'see-desk',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 10,
        name: 'Dr. Porter, MD',
        specialty: 'Oftalmología',
        status: 'with-patient',
        patients: [
            {
                id: 117,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 11,
        name: 'Dr. Barnes, MD',
        specialty: 'Ginecología',
        status: 'with-patient',
        patients: [
            {
                id: 144,
                appt: '2:10 PM',
                arrival: '1:45 PM',
                status: 'with-provider',
                time: '2:05 PM',
            },
            {
                id: 131,
                appt: '2:30 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
            {
                id: 141,
                appt: '2:50 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 12,
        name: 'Dr. Gomez, MD',
        specialty: 'Medicina Familiar',
        status: 'available',
        patients: [
            {
                id: 120,
                appt: '2:10 PM',
                arrival: '1:45 PM',
                status: 'next-up',
                time: null,
            },
            {
                id: 129,
                appt: '2:30 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
            {
                id: 140,
                appt: '2:50 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 13,
        name: 'Dr. Kramer, MD',
        specialty: 'Urología',
        status: 'with-patient',
        patients: [
            {
                id: 118,
                appt: '2:10 PM',
                arrival: '1:45 PM',
                status: 'with-provider',
                time: '2:10 PM',
            },
            {
                id: 130,
                appt: '2:30 PM',
                arrival: '2:00 PM',
                status: 'waiting',
                time: null,
            },
            {
                id: 139,
                appt: '2:50 PM',
                arrival: '1:10 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 14,
        name: 'Dr. Normandale, MD',
        specialty: 'Psiquiatría',
        status: 'available',
        patients: [
            {
                id: 119,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'next-up',
                time: null,
            },
            {
                id: 127,
                appt: '2:00 PM',
                arrival: '1:40 PM',
                status: 'waiting',
                time: null,
            },
            {
                id: 138,
                appt: '2:00 PM',
                arrival: '1:45 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 0,
    },
    {
        id: 15,
        name: 'Dr. Rodriguez, MD',
        specialty: 'Cirugía Plástica',
        status: 'in-surgery',
        patients: [
            {
                id: 112,
                appt: '1:00 PM',
                arrival: '12:30 PM',
                status: 'in-surgery',
                time: '1:05 PM',
            },
            {
                id: 128,
                appt: '2:10 PM',
                arrival: '1:55 PM',
                status: 'waiting',
                time: null,
            },
        ],
        extra: 1,
    },
];
