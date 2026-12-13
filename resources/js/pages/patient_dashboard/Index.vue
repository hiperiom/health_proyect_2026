<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Building2,
    Calendar,
    CalendarCheck2,
    CalendarDays,
    Check,
    CheckCircle2,
    ChevronDown,
    Copy,
    FileText,
    FlaskConical,
    FolderOpen,
    HeartHandshake,
    HeartPulse,
    History,
    Info,
    ListFilter,
    Map as MapIcon,
    MapPin,
    MessageSquare,
    Mic,
    Search,
    Shield,
    Star,
    User,
    Video,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { usePatientDashboardState } from '@/composables/usePatientDashboard';
import { dashboard } from '@/routes';
import { index as newAppointmentIndex } from '@/routes/new-appointment';
import { index as patientDashboardIndex } from '@/routes/patient-dashboard';
import { index as patientDocumentsIndex } from '@/routes/patient-dashboard/documents';
import { index as patientHomeCareIndex } from '@/routes/patient-dashboard/home-care';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Pacientes',
                href: patientDashboardIndex().url,
            },
        ],
    }),
});

type PatientPageProps = {
    auth?: {
        user?: {
            name?: string | null;
            email?: string | null;
        } | null;
        accessibleModules?: string[];
    };
};

type AppointmentModality = 'video' | 'presencial' | 'laboratorio';
type AppointmentStatus = 'scheduled' | 'completed';

type ActiveAppointment = {
    id: string;
    modality: AppointmentModality;
    status: AppointmentStatus;
    badgeLabel: string;
    title: string;
    provider: string;
    providerRole?: string;
    providerPhoto?: string;
    dateTime: string;
    location?: string;
    address?: string;
    preparationNotice?: string;
    instructions?: string[];
    rating?: number | null;
    ratingComment?: string;
};

const props = withDefaults(
    defineProps<{
        initialView?: 'active' | 'completed';
        documentsCount?: number;
    }>(),
    {
        initialView: 'active',
        documentsCount: 0,
    },
);

const RATING_LABELS: Record<number, string> = {
    1: 'Por mejorar',
    2: 'Regular',
    3: 'Buena',
    4: 'Muy buena',
    5: 'Excelente',
};

function canRateAppointment(appt: ActiveAppointment): boolean {
    return appt.status === 'completed';
}

const page = usePage<PatientPageProps>();
const { patientSearchQuery, healthSummaryOpen, clearSearch } =
    usePatientDashboardState();

const userName = computed(
    () => page.props.auth?.user?.name?.trim() || 'Paciente',
);
const firstName = computed(
    () => page.props.auth?.user?.name?.trim().split(/\s+/)[0] || 'Paciente',
);
const userEmail = computed(() => page.props.auth?.user?.email || '');
const canBookAppointment = computed(() =>
    (page.props.auth?.accessibleModules ?? []).includes('new-appointment'),
);

const MODALITY_FILTER_OPTIONS: ReadonlyArray<{
    id: 'all' | AppointmentModality;
    label: string;
}> = [
    { id: 'all', label: 'Todas' },
    { id: 'video', label: 'Videollamada' },
    { id: 'presencial', label: 'Presencial' },
    { id: 'laboratorio', label: 'Laboratorio' },
];

const modalityFilter = ref<'all' | AppointmentModality>('all');
const appointmentsView = ref<'active' | 'completed'>(props.initialView);

function toggleCompletedView(): void {
    appointmentsView.value =
        appointmentsView.value === 'completed' ? 'active' : 'completed';
}

const appointments = ref<ActiveAppointment[]>([
    {
        id: 'appt-video-1',
        modality: 'video',
        status: 'scheduled',
        badgeLabel: 'Videollamada',
        title: 'Videoconsulta - Medicina General',
        provider: 'Dra. Elena Rostova',
        providerRole: 'Medicina General',
        providerPhoto: '/avatars/doctors/doctor-01.svg',
        dateTime: 'Hoy, 10:30 AM',
        rating: null,
        ratingComment: '',
        instructions: [
            'Conéctate 5 minutos antes desde un lugar tranquilo e iluminado.',
            'Ten a mano tus últimos resultados y lista de medicamentos.',
        ],
    },
    {
        id: 'appt-presencial-1',
        modality: 'presencial',
        status: 'scheduled',
        badgeLabel: 'Presencial',
        title: 'Consulta Médica - Cardiología',
        provider: 'Dr. Lucas Mendoza',
        providerRole: 'Cardiología',
        providerPhoto: '/avatars/doctors/doctor-02.svg',
        dateTime: 'Mañana, 09:15 AM',
        location: 'Consultorio 304 - Sede Central',
        address: 'Av. Principal 120',
        rating: null,
        ratingComment: '',
        instructions: [
            'Presenta tu documento de identidad en recepción.',
            'Llega 15 minutos antes para control de signos vitales.',
        ],
    },
    {
        id: 'appt-lab-1',
        modality: 'laboratorio',
        status: 'scheduled',
        badgeLabel: 'Laboratorio',
        title: 'Exámenes de Sangre Completos',
        provider: 'Laboratorio Central - Sede Norte',
        providerRole: 'Servicio de Análisis Clínicos',
        dateTime: 'Jueves 17 de Dic, 07:30 AM',
        location: 'Laboratorio Central - Sede Norte',
        address: 'Torre Diagnóstica · Piso 1, Módulo B',
        preparationNotice: 'Requiere 8 horas de ayuno',
        rating: null,
        ratingComment: '',
        instructions: [
            'Mantener ayuno estricto de 8 horas (solo agua natural permitida).',
            'Evitar ejercicio intenso y bebidas con cafeína 12 horas antes.',
            'Traer tu orden de laboratorio y documento de identidad.',
        ],
    },
    {
        id: 'appt-completed-video-1',
        modality: 'video',
        status: 'completed',
        badgeLabel: 'Videollamada',
        title: 'Videoconsulta - Dermatología',
        provider: 'Dra. Sofía Morales',
        providerRole: 'Dermatología',
        providerPhoto: '/avatars/doctors/doctor-03.svg',
        dateTime: '08 de Dic, 03:00 PM',
        rating: null,
        ratingComment: '',
    },
    {
        id: 'appt-completed-presencial-1',
        modality: 'presencial',
        status: 'completed',
        badgeLabel: 'Presencial',
        title: 'Consulta Médica - Medicina Interna',
        provider: 'Dr. Mateo Herrera',
        providerRole: 'Medicina Interna',
        providerPhoto: '/avatars/doctors/doctor-04.svg',
        dateTime: '02 de Dic, 11:00 AM',
        location: 'Consultorio 208 - Sede Central',
        address: 'Av. Principal 120',
        rating: 5,
        ratingComment: 'Excelente atención y explicaciones muy claras.',
    },
    {
        id: 'appt-completed-lab-1',
        modality: 'laboratorio',
        status: 'completed',
        badgeLabel: 'Laboratorio',
        title: 'Perfil Lipídico y Glucemia',
        provider: 'Laboratorio Central - Sede Norte',
        providerRole: 'Servicio de Análisis Clínicos',
        dateTime: '28 de Nov, 07:45 AM',
        location: 'Laboratorio Central - Sede Norte',
        address: 'Torre Diagnóstica · Piso 1, Módulo B',
        rating: null,
        ratingComment: '',
    },
]);

const activeAppointments = computed(() =>
    appointments.value.filter((item) => item.status === 'scheduled'),
);

const completedAppointments = computed(() =>
    appointments.value.filter((item) => item.status === 'completed'),
);

const currentViewAppointments = computed(() =>
    appointmentsView.value === 'completed'
        ? completedAppointments.value
        : activeAppointments.value,
);

const activeModalityFilterLabel = computed(
    () =>
        MODALITY_FILTER_OPTIONS.find(
            (opt) => opt.id === modalityFilter.value,
        )?.label ?? 'Todas',
);

function modalityCount(id: 'all' | AppointmentModality): number {
    if (id === 'all') {
        return currentViewAppointments.value.length;
    }

    return currentViewAppointments.value.filter(
        (item) => item.modality === id,
    ).length;
}

const filteredAppointments = computed(() => {
    const query = patientSearchQuery.value.trim().toLowerCase();

    return currentViewAppointments.value.filter((item) => {
        if (
            modalityFilter.value !== 'all' &&
            item.modality !== modalityFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        const searchable = [
            item.title,
            item.provider,
            item.badgeLabel,
            item.dateTime,
            item.location ?? '',
            item.address ?? '',
            item.preparationNotice ?? '',
        ]
            .join(' ')
            .toLowerCase();

        return searchable.includes(query);
    });
});

/* ---- Interactive Sheet: New Booking ---- */
const bookingSheetOpen = ref(false);
const bookingModality = ref<AppointmentModality>('video');
const bookingSubmitted = ref(false);
const bookingForm = reactive({
    service: '',
    slot: 'Hoy, 04:00 PM',
    confirmedChecklist: false,
});

const BOOKING_PRESETS: Record<
    AppointmentModality,
    {
        heading: string;
        subtitle: string;
        options: Array<{
            label: string;
            provider: string;
            providerRole: string;
            providerPhoto?: string;
        }>;
        slots: string[];
        checklistLabel: string;
    }
> = {
    presencial: {
        heading: 'Agendar Consulta Presencial',
        subtitle: 'Elige especialidad y horario disponible en consultorio.',
        options: [
            {
                label: 'Consulta Médica - Medicina Interna',
                provider: 'Dr. Andrés Salazar',
                providerRole: 'Medicina Interna',
                providerPhoto: '/avatars/doctors/doctor-02.svg',
            },
            {
                label: 'Consulta Médica - Dermatología',
                provider: 'Dra. Sofía Morales',
                providerRole: 'Dermatología',
                providerPhoto: '/avatars/doctors/doctor-03.svg',
            },
        ],
        slots: ['Mañana, 10:00 AM', 'Mañana, 02:30 PM', 'Viernes, 09:00 AM'],
        checklistLabel: 'Confirmo llevar mi documento de identidad a la sede',
    },
    video: {
        heading: 'Reservar Videoconsulta',
        subtitle: 'Atención médica virtual segura desde tu casa.',
        options: [
            {
                label: 'Videoconsulta - Medicina General',
                provider: 'Dra. Elena Rostova',
                providerRole: 'Medicina General',
                providerPhoto: '/avatars/doctors/doctor-01.svg',
            },
            {
                label: 'Videoconsulta - Seguimiento Clínico',
                provider: 'Dr. Mateo Herrera',
                providerRole: 'Seguimiento Clínico',
                providerPhoto: '/avatars/doctors/doctor-04.svg',
            },
        ],
        slots: ['Hoy, 04:00 PM', 'Mañana, 11:00 AM', 'Mañana, 05:30 PM'],
        checklistLabel: 'Dispongo de cámara, micrófono y conexión estable',
    },
    laboratorio: {
        heading: 'Solicitar Orden de Laboratorio',
        subtitle: 'Programa tus exámenes y análisis clínicos en sede.',
        options: [
            {
                label: 'Perfil Lipídico y Glucemia',
                provider: 'Laboratorio Central - Sede Norte',
                providerRole: 'Servicio de Análisis Clínicos',
            },
            {
                label: 'Hematología Completa y Perfil Tiroideo',
                provider: 'Laboratorio Central - Sede Central',
                providerRole: 'Servicio de Análisis Clínicos',
            },
        ],
        slots: [
            'Mañana, 07:00 AM',
            'Viernes, 07:30 AM',
            'Lunes 21 de Dic, 08:00 AM',
        ],
        checklistLabel: 'Entiendo las indicaciones de ayuno previo al examen',
    },
};

const activeBookingPreset = computed(
    () => BOOKING_PRESETS[bookingModality.value],
);

function openBookingSheet(modality: AppointmentModality): void {
    bookingModality.value = modality;
    const preset = BOOKING_PRESETS[modality];
    bookingForm.service = preset.options[0].label;
    bookingForm.slot = preset.slots[0];
    bookingForm.confirmedChecklist = false;
    bookingSubmitted.value = false;
    bookingSheetOpen.value = true;
}

function submitBooking(): void {
    if (!bookingForm.confirmedChecklist) {
        return;
    }

    const preset = activeBookingPreset.value;
    const selected =
        preset.options.find((opt) => opt.label === bookingForm.service) ??
        preset.options[0];

    const newItem: ActiveAppointment = {
        id: `appt-${bookingModality.value}-${Date.now()}`,
        modality: bookingModality.value,
        status: 'scheduled',
        badgeLabel:
            bookingModality.value === 'video'
                ? 'Videollamada'
                : bookingModality.value === 'presencial'
                  ? 'Presencial'
                  : 'Laboratorio',
        title: selected.label,
        provider: selected.provider,
        providerRole: selected.providerRole,
        providerPhoto: selected.providerPhoto,
        dateTime: bookingForm.slot,
        rating: null,
        ratingComment: '',
        ...(bookingModality.value === 'presencial'
            ? {
                  location: 'Consultorio 208 - Sede Central',
                  address: 'Av. Principal 120',
              }
            : {}),
        ...(bookingModality.value === 'laboratorio'
            ? {
                  location: selected.provider,
                  address: 'Torre Diagnóstica · Piso 1',
                  preparationNotice: 'Requiere 8 horas de ayuno',
                  instructions: [
                      'Mantener ayuno de 8 horas antes de la toma de muestra.',
                      'Presentar documento de identidad al llegar.',
                  ],
              }
            : {}),
    };

    appointments.value.unshift(newItem);
    bookingSubmitted.value = true;
    showToast(`Cita registrada: ${newItem.title}`);
}

/* ---- Interactive Sheet: Reschedule (solo selección de día con cupos disponibles) ---- */
type RescheduleDayOption = {
    dateIso: string;
    dayShort: string;
    dayNumber: number;
    monthShort: string;
    fullLabel: string;
    availableTurns: number;
    nextQueueNumber: number | null;
    shiftLabel: string;
};

const rescheduleSheetOpen = ref(false);
const selectedForReschedule = ref<ActiveAppointment | null>(null);
const selectedRescheduleDate = ref<string>('');

const RESCHEDULE_WEEKDAYS = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sá'];
const RESCHEDULE_MONTHS = [
    'Ene',
    'Feb',
    'Mar',
    'Abr',
    'May',
    'Jun',
    'Jul',
    'Ago',
    'Sep',
    'Oct',
    'Nov',
    'Dic',
];

const rescheduleDays = computed<RescheduleDayOption[]>(() => {
    const appt = selectedForReschedule.value;

    if (!appt) {
        return [];
    }

    // Disponibilidad por modalidad (0 = día copado o sin agenda para este tipo)
    const modalityCapacityPattern: Record<AppointmentModality, number[]> = {
        video: [3, 0, 5, 2, 0, 4, 6, 0, 1, 4],
        presencial: [4, 2, 0, 6, 3, 0, 5, 2, 0, 3],
        laboratorio: [6, 0, 4, 0, 5, 2, 0, 7, 3, 0],
    };
    const pattern = modalityCapacityPattern[appt.modality];
    const baseDate = new Date();
    const days: RescheduleDayOption[] = [];

    for (let offset = 1; offset <= 10; offset += 1) {
        const candidate = new Date(
            baseDate.getFullYear(),
            baseDate.getMonth(),
            baseDate.getDate() + offset,
        );
        const dayOfWeek = candidate.getDay();
        const isSunday = dayOfWeek === 0;
        const availableTurns = isSunday ? 0 : pattern[(offset - 1) % pattern.length];
        const totalDailyTurns = appt.modality === 'laboratorio' ? 8 : 6;
        const nextQueueNumber =
            availableTurns > 0
                ? Math.max(1, totalDailyTurns - availableTurns + 1)
                : null;

        const yyyy = candidate.getFullYear();
        const mm = String(candidate.getMonth() + 1).padStart(2, '0');
        const dd = String(candidate.getDate()).padStart(2, '0');
        const rawFull = candidate.toLocaleDateString('es-ES', {
            weekday: 'long',
            day: 'numeric',
            month: 'short',
        });

        days.push({
            dateIso: `${yyyy}-${mm}-${dd}`,
            dayShort: RESCHEDULE_WEEKDAYS[dayOfWeek],
            dayNumber: candidate.getDate(),
            monthShort: RESCHEDULE_MONTHS[candidate.getMonth()],
            fullLabel: rawFull.charAt(0).toUpperCase() + rawFull.slice(1),
            availableTurns,
            nextQueueNumber,
            shiftLabel:
                appt.modality === 'laboratorio'
                    ? 'Turno Mañana'
                    : offset % 3 === 0
                      ? 'Turno Tarde'
                      : 'Turno Mañana',
        });
    }

    return days;
});

const selectedRescheduleDay = computed<RescheduleDayOption | null>(
    () =>
        rescheduleDays.value.find(
            (day) =>
                day.dateIso === selectedRescheduleDate.value &&
                day.availableTurns > 0,
        ) ?? null,
);

function openRescheduleSheet(appt: ActiveAppointment): void {
    selectedForReschedule.value = appt;
    const firstAvailable = rescheduleDays.value.find(
        (day) => day.availableTurns > 0,
    );
    selectedRescheduleDate.value = firstAvailable?.dateIso ?? '';
    rescheduleSheetOpen.value = true;
}

function confirmReschedule(): void {
    const day = selectedRescheduleDay.value;

    if (!selectedForReschedule.value || !day || day.availableTurns <= 0) {
        return;
    }

    const target = appointments.value.find(
        (a) => a.id === selectedForReschedule.value?.id,
    );

    if (target) {
        const turnSuffix = day.nextQueueNumber
            ? ` · Turno #${day.nextQueueNumber} (Orden de llegada)`
            : '';
        target.dateTime = `${day.fullLabel}${turnSuffix}`;
        showToast(
            `Cita reprogramada para el ${day.fullLabel}${turnSuffix}`,
        );
    }

    rescheduleSheetOpen.value = false;
}

/* ---- Interactive Sheet: Details / Join Video ---- */
const detailSheetOpen = ref(false);
const detailMode = ref<'video' | 'location' | 'instructions'>('video');
const selectedForDetail = ref<ActiveAppointment | null>(null);

function openDetailSheet(
    appt: ActiveAppointment,
    mode: 'video' | 'location' | 'instructions',
): void {
    selectedForDetail.value = appt;
    detailMode.value = mode;
    detailSheetOpen.value = true;
}

async function copyAddress(text: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        showToast('Dirección copiada al portapapeles');
    } catch {
        showToast(text);
    }
}

/* ---- Destructive Dialog: Cancel Appointment (clinic-ui rule) ---- */
const cancelDialogOpen = ref(false);
const selectedForCancel = ref<ActiveAppointment | null>(null);

function openCancelDialog(appt: ActiveAppointment): void {
    selectedForCancel.value = appt;
    cancelDialogOpen.value = true;
}

function confirmCancelAppointment(): void {
    if (!selectedForCancel.value) {
        return;
    }

    const removedTitle = selectedForCancel.value.title;
    appointments.value = appointments.value.filter(
        (a) => a.id !== selectedForCancel.value?.id,
    );
    cancelDialogOpen.value = false;
    selectedForCancel.value = null;
    showToast(`Cita cancelada: ${removedTitle}`);
}

/* ---- Interactive 5-Star Rating (per appointment) ---- */
const hoveredStars = reactive<Record<string, number>>({});
const ratingSheetOpen = ref(false);
const selectedForRating = ref<ActiveAppointment | null>(null);
const ratingDraftStars = ref<number>(5);
const ratingDraftComment = ref('');

function setQuickRating(appt: ActiveAppointment, stars: number): void {
    if (!canRateAppointment(appt)) {
        return;
    }

    appt.rating = stars;
    const label = RATING_LABELS[stars] ?? '';
    showToast(
        `Calificación guardada (${stars}/5 · ${label}) para ${appt.provider}`,
    );
}

function activeStarCount(appt: ActiveAppointment): number {
    return hoveredStars[appt.id] || appt.rating || 0;
}

function openRatingSheet(appt: ActiveAppointment): void {
    if (!canRateAppointment(appt)) {
        return;
    }

    selectedForRating.value = appt;
    ratingDraftStars.value = appt.rating || 5;
    ratingDraftComment.value = appt.ratingComment ?? '';
    ratingSheetOpen.value = true;
}

function saveDetailedRating(): void {
    if (!selectedForRating.value) {
        return;
    }

    const target = appointments.value.find(
        (a) => a.id === selectedForRating.value?.id,
    );

    if (target) {
        target.rating = ratingDraftStars.value;
        target.ratingComment = ratingDraftComment.value.trim();
        showToast(
            `Evaluación guardada (${target.rating}/5) para ${target.provider}`,
        );
    }

    ratingSheetOpen.value = false;
}

/* ---- Toast Feedback ---- */
const toastText = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function showToast(message: string): void {
    toastText.value = message;
    toastVisible.value = true;

    if (toastTimer) {
        clearTimeout(toastTimer);
    }

    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3000);
}
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4">
        <Head title="Dashboard Pacientes" />

        <div class="d-flex flex-column gap-4">
            <!-- Búsqueda rápida en móvil (en escritorio vive en la Topbar) -->
            <div class="d-md-none position-relative">
                <Search
                    :size="16"
                    class="patient-mobile-search-icon"
                    aria-hidden="true"
                />
                <input
                    id="patient-mobile-search"
                    v-model="patientSearchQuery"
                    name="patient_mobile_search"
                    type="search"
                    class="form-control patient-mobile-search-input"
                    placeholder="Buscar médicos, citas..."
                    aria-label="Buscar médicos, citas o laboratorios"
                />
                <button
                    v-if="patientSearchQuery"
                    type="button"
                    class="patient-mobile-search-clear"
                    aria-label="Limpiar búsqueda"
                    @click="clearSearch"
                >
                    <X :size="15" aria-hidden="true" />
                </button>
            </div>

            <!-- SECCIÓN 1: AGENDAR NUEVA CITA (Protagonismo principal) -->
            <section
                aria-labelledby="booking-section-title"
                class="d-flex flex-column gap-3"
            >
                <h2
                    id="booking-section-title"
                    class="clinic-text-section fw-semibold text-body mb-0"
                >
                    Agendar Nueva Cita
                </h2>

                <div class="patient-booking-banner rounded-4 p-4 p-lg-5">
                    <div class="d-flex flex-column gap-1 mb-4">
                        <h1 class="clinic-text-page fw-semibold text-white mb-0">
                            ¡Hola, {{ firstName }}! ¿Qué tipo de cita necesitas
                            hoy?
                        </h1>
                        <p class="clinic-text-sm patient-banner-subtitle mb-0">
                            Reserva en pocos pasos con tu especialista o
                            laboratorio preferido.
                        </p>
                    </div>

                    <div class="row g-3">
                        <!-- Acción 1: Consulta Presencial -->
                        <div class="col-12 col-md-4">
                            <article
                                class="patient-booking-tile h-100 d-flex flex-column justify-content-between gap-3 p-3 p-lg-4 rounded-3"
                            >
                                <div class="d-flex align-items-center gap-3">
                                    <span
                                        class="patient-booking-tile-icon"
                                        aria-hidden="true"
                                    >
                                        <CalendarDays :size="20" />
                                    </span>
                                    <div class="min-w-0">
                                        <h3
                                            class="clinic-text-base fw-semibold text-white mb-0"
                                        >
                                            Consulta Presencial
                                        </h3>
                                        <p
                                            class="clinic-text-xs patient-tile-desc mb-0"
                                        >
                                            Agendar en consultorio
                                        </p>
                                    </div>
                                </div>

                                <Link
                                    v-if="canBookAppointment"
                                    :href="
                                        newAppointmentIndex({
                                            query: {
                                                appointment_type: 'in_person',
                                            },
                                        })
                                    "
                                    class="btn patient-tile-cta w-100 fw-semibold"
                                >
                                    Agendar ahora
                                </Link>
                                <button
                                    v-else
                                    type="button"
                                    class="btn patient-tile-cta w-100 fw-semibold"
                                    @click="openBookingSheet('presencial')"
                                >
                                    Agendar ahora
                                </button>
                            </article>
                        </div>

                        <!-- Acción 2: Videoconsulta -->
                        <div class="col-12 col-md-4">
                            <article
                                class="patient-booking-tile h-100 d-flex flex-column justify-content-between gap-3 p-3 p-lg-4 rounded-3"
                            >
                                <div class="d-flex align-items-center gap-3">
                                    <span
                                        class="patient-booking-tile-icon"
                                        aria-hidden="true"
                                    >
                                        <Video :size="20" />
                                    </span>
                                    <div class="min-w-0">
                                        <h3
                                            class="clinic-text-base fw-semibold text-white mb-0"
                                        >
                                            Videoconsulta
                                        </h3>
                                        <p
                                            class="clinic-text-xs patient-tile-desc mb-0"
                                        >
                                            Consulta virtual desde casa
                                        </p>
                                    </div>
                                </div>

                                <Link
                                    v-if="canBookAppointment"
                                    :href="
                                        newAppointmentIndex({
                                            query: {
                                                appointment_type: 'video',
                                            },
                                        })
                                    "
                                    class="btn patient-tile-cta w-100 fw-semibold"
                                >
                                    Reservar videollamada
                                </Link>
                                <button
                                    v-else
                                    type="button"
                                    class="btn patient-tile-cta w-100 fw-semibold"
                                    @click="openBookingSheet('video')"
                                >
                                    Reservar videollamada
                                </button>
                            </article>
                        </div>

                        <!-- Acción 3: Solicitud de Laboratorio -->
                        <div class="col-12 col-md-4">
                            <article
                                class="patient-booking-tile h-100 d-flex flex-column justify-content-between gap-3 p-3 p-lg-4 rounded-3"
                            >
                                <div class="d-flex align-items-center gap-3">
                                    <span
                                        class="patient-booking-tile-icon"
                                        aria-hidden="true"
                                    >
                                        <FlaskConical :size="20" />
                                    </span>
                                    <div class="min-w-0">
                                        <h3
                                            class="clinic-text-base fw-semibold text-white mb-0"
                                        >
                                            Solicitud de Laboratorio
                                        </h3>
                                        <p
                                            class="clinic-text-xs patient-tile-desc mb-0"
                                        >
                                            Exámenes y análisis médicos
                                        </p>
                                    </div>
                                </div>

                                <Link
                                    v-if="canBookAppointment"
                                    :href="
                                        newAppointmentIndex({
                                            query: {
                                                appointment_type: 'laboratory',
                                            },
                                        })
                                    "
                                    class="btn patient-tile-cta w-100 fw-semibold"
                                >
                                    Solicitar orden
                                </Link>
                                <button
                                    v-else
                                    type="button"
                                    class="btn patient-tile-cta w-100 fw-semibold"
                                    @click="openBookingSheet('laboratorio')"
                                >
                                    Solicitar orden
                                </button>
                            </article>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECCIÓN 2: TUS CITAS ACTIVAS / CONSULTAS FINALIZADAS -->
            <section
                aria-labelledby="active-appointments-title"
                class="d-flex flex-column gap-3 pb-4"
            >
                <div
                    class="d-flex flex-column flex-md-row align-items-md-end justify-content-md-between gap-3"
                >
                    <div>
                        <h2
                            id="active-appointments-title"
                            class="clinic-text-section fw-semibold text-body mb-1"
                        >
                            {{
                                appointmentsView === 'completed'
                                    ? 'Consultas Finalizadas'
                                    : 'Tus Citas Activas'
                            }}
                        </h2>
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            {{
                                appointmentsView === 'completed'
                                    ? 'Revisa tus consultas completadas y califica la atención recibida'
                                    : 'Gestiona y asiste a tus próximas citas programadas'
                            }}
                        </p>
                        <button
                            v-if="appointmentsView === 'completed'"
                            type="button"
                            class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex align-items-center gap-1 clinic-text-sm fw-semibold text-primary mt-1"
                            @click="appointmentsView = 'active'"
                        >
                            <ArrowLeft :size="14" aria-hidden="true" />
                            <span>Volver a citas activas</span>
                        </button>
                    </div>

                    <!-- Barra compacta: Dropdown "Filtrar por" + Botón Consultas finalizadas -->
                    <div
                        class="d-flex flex-wrap align-items-center gap-2"
                        role="group"
                        aria-label="Controles de citas"
                    >
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <button
                                    id="patient-filter-dropdown-btn"
                                    type="button"
                                    class="btn btn-sm rounded-pill patient-toolbar-btn d-inline-flex align-items-center gap-2 clinic-text-sm"
                                    :class="{
                                        'is-active': modalityFilter !== 'all',
                                    }"
                                    aria-label="Filtrar por tipo de cita"
                                >
                                    <ListFilter
                                        :size="15"
                                        aria-hidden="true"
                                    />
                                    <span>Filtrar por</span>
                                    <span
                                        v-if="modalityFilter !== 'all'"
                                        class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs"
                                    >
                                        {{ activeModalityFilterLabel }}
                                    </span>
                                    <ChevronDown
                                        :size="15"
                                        class="opacity-75"
                                        aria-hidden="true"
                                    />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                class="patient-filter-dropdown-menu"
                            >
                                <DropdownMenuLabel>
                                    Tipo de cita
                                </DropdownMenuLabel>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    v-for="option in MODALITY_FILTER_OPTIONS"
                                    :key="option.id"
                                    class="d-flex align-items-center justify-content-between gap-3"
                                    @select="modalityFilter = option.id"
                                >
                                    <span
                                        class="d-inline-flex align-items-center gap-2"
                                    >
                                        <CalendarDays
                                            v-if="option.id === 'all'"
                                            :size="14"
                                            class="text-body-secondary flex-shrink-0"
                                            aria-hidden="true"
                                        />
                                        <Video
                                            v-else-if="option.id === 'video'"
                                            :size="14"
                                            class="text-primary flex-shrink-0"
                                            aria-hidden="true"
                                        />
                                        <Calendar
                                            v-else-if="
                                                option.id === 'presencial'
                                            "
                                            :size="14"
                                            class="text-info-emphasis flex-shrink-0"
                                            aria-hidden="true"
                                        />
                                        <FlaskConical
                                            v-else
                                            :size="14"
                                            class="text-warning-emphasis flex-shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{{ option.label }}</span>
                                    </span>
                                    <span
                                        class="d-inline-flex align-items-center gap-2"
                                    >
                                        <span
                                            class="clinic-text-xs text-body-secondary clinic-tabular"
                                        >
                                            {{ modalityCount(option.id) }}
                                        </span>
                                        <Check
                                            v-if="modalityFilter === option.id"
                                            :size="14"
                                            class="text-primary flex-shrink-0"
                                            aria-hidden="true"
                                        />
                                    </span>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>

                        <button
                            id="patient-completed-consultations-btn"
                            type="button"
                            class="btn btn-sm rounded-pill patient-toolbar-btn d-inline-flex align-items-center gap-2 clinic-text-sm"
                            :class="{
                                'is-active-solid':
                                    appointmentsView === 'completed',
                            }"
                            :aria-pressed="appointmentsView === 'completed'"
                            :aria-label="
                                appointmentsView === 'completed'
                                    ? 'Volver a tus citas activas'
                                    : 'Ver mis consultas finalizadas'
                            "
                            @click="toggleCompletedView"
                        >
                            <History :size="15" aria-hidden="true" />
                            <span>Consultas finalizadas</span>
                            <span
                                class="badge rounded-pill clinic-tabular patient-toolbar-count"
                                :class="
                                    appointmentsView === 'completed'
                                        ? 'is-on-primary'
                                        : 'bg-secondary-subtle text-body-emphasis'
                                "
                            >
                                {{ completedAppointments.length }}
                            </span>
                        </button>

                        <Link
                            id="patient-documents-link-btn"
                            :href="patientDocumentsIndex()"
                            class="btn btn-sm rounded-pill patient-toolbar-btn d-inline-flex align-items-center gap-2 clinic-text-sm"
                            aria-label="Gestionar mis documentos PDF"
                        >
                            <FolderOpen :size="15" aria-hidden="true" />
                            <span>Mis documentos</span>
                            <span
                                class="badge rounded-pill clinic-tabular patient-toolbar-count bg-secondary-subtle text-body-emphasis"
                            >
                                {{ props.documentsCount }}
                            </span>
                        </Link>
                    </div>
                </div>

                <!-- Cuadrícula de tarjetas de citas -->
                <div v-if="filteredAppointments.length > 0" class="row g-4">
                    <div
                        v-for="appt in filteredAppointments"
                        :key="appt.id"
                        class="col-12 col-md-6 col-xl-4"
                    >
                        <article
                            class="card patient-appt-card h-100 d-flex flex-column p-4"
                        >
                            <!-- Badge de modalidad y estado finalizada -->
                            <div
                                class="d-flex align-items-center justify-content-between gap-2 mb-3"
                            >
                                <span
                                    class="patient-modality-badge"
                                    :class="`is-${appt.modality}`"
                                >
                                    <Video
                                        v-if="appt.modality === 'video'"
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <Calendar
                                        v-else-if="
                                            appt.modality === 'presencial'
                                        "
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <FlaskConical
                                        v-else
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <span>{{ appt.badgeLabel }}</span>
                                </span>

                                <span
                                    v-if="appt.status === 'completed'"
                                    class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle d-inline-flex align-items-center gap-1"
                                >
                                    <CheckCircle2
                                        :size="12"
                                        aria-hidden="true"
                                    />
                                    <span>Finalizada</span>
                                </span>
                            </div>

                            <!-- Título y metadatos -->
                            <h3
                                class="clinic-text-title fw-semibold text-body mb-3"
                            >
                                {{ appt.title }}
                            </h3>

                            <ul
                                class="list-unstyled d-flex flex-column gap-2 mb-3 flex-grow-1"
                            >
                                <li class="d-flex align-items-center gap-2 pb-1">
                                    <img
                                        v-if="appt.providerPhoto"
                                        :src="appt.providerPhoto"
                                        :alt="`Foto de ${appt.provider}`"
                                        class="patient-provider-avatar"
                                    />
                                    <span
                                        v-else
                                        class="patient-provider-avatar patient-provider-avatar--lab"
                                        aria-hidden="true"
                                    >
                                        <Building2 :size="18" />
                                    </span>
                                    <div class="min-w-0">
                                        <div
                                            class="clinic-text-sm fw-semibold text-body text-truncate"
                                        >
                                            {{ appt.provider }}
                                        </div>
                                        <div
                                            v-if="appt.providerRole"
                                            class="clinic-text-xs text-body-secondary text-truncate"
                                        >
                                            {{ appt.providerRole }}
                                        </div>
                                    </div>
                                </li>

                                <li
                                    class="d-flex align-items-start gap-2 clinic-text-sm text-body-secondary clinic-tabular"
                                >
                                    <Calendar
                                        :size="16"
                                        class="flex-shrink-0 mt-1"
                                        aria-hidden="true"
                                    />
                                    <span>{{ appt.dateTime }}</span>
                                </li>

                                <li
                                    v-if="
                                        appt.modality === 'presencial' &&
                                        appt.location
                                    "
                                    class="d-flex align-items-start gap-2 clinic-text-sm text-body-secondary"
                                >
                                    <MapPin
                                        :size="16"
                                        class="flex-shrink-0 mt-1"
                                        aria-hidden="true"
                                    />
                                    <div>
                                        <div class="text-body">
                                            {{ appt.location }}
                                        </div>
                                        <div
                                            v-if="appt.address"
                                            class="clinic-text-xs text-body-secondary"
                                        >
                                            {{ appt.address }}
                                        </div>
                                    </div>
                                </li>

                                <li
                                    v-if="appt.preparationNotice"
                                    class="d-flex align-items-center gap-2 clinic-text-sm fw-medium patient-prep-warning"
                                >
                                    <AlertTriangle
                                        :size="16"
                                        class="flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{ appt.preparationNotice }}</span>
                                </li>
                            </ul>

                            <!-- Calificación de 5 estrellas (solo disponible cuando la cita está finalizada) -->
                            <div
                                v-if="canRateAppointment(appt)"
                                class="patient-rating-box rounded-3 px-3 py-2 mb-3"
                            >
                                <div
                                    class="d-flex align-items-center justify-content-between gap-2 mb-1"
                                >
                                    <span
                                        class="clinic-text-xs fw-medium text-body-secondary"
                                    >
                                        {{
                                            appt.modality === 'laboratorio'
                                                ? 'Calificar servicio de laboratorio'
                                                : 'Calificar atención médica'
                                        }}
                                    </span>
                                    <span
                                        v-if="appt.rating"
                                        class="clinic-text-xs fw-semibold text-primary clinic-tabular"
                                    >
                                        {{ appt.rating }}/5 ·
                                        {{ RATING_LABELS[appt.rating] }}
                                    </span>
                                </div>

                                <div
                                    class="d-flex align-items-center justify-content-between gap-2"
                                >
                                    <div
                                        class="d-inline-flex align-items-center gap-1"
                                        role="radiogroup"
                                        :aria-label="`Calificar ${appt.title} de 1 a 5 estrellas`"
                                        @mouseleave="hoveredStars[appt.id] = 0"
                                    >
                                        <button
                                            v-for="star in 5"
                                            :key="star"
                                            type="button"
                                            role="radio"
                                            :aria-checked="appt.rating === star"
                                            :aria-label="`${star} de 5 estrellas`"
                                            class="patient-star-btn"
                                            :class="{
                                                'is-filled':
                                                    star <=
                                                    activeStarCount(appt),
                                            }"
                                            @mouseenter="
                                                hoveredStars[appt.id] = star
                                            "
                                            @focus="
                                                hoveredStars[appt.id] = star
                                            "
                                            @blur="hoveredStars[appt.id] = 0"
                                            @click="setQuickRating(appt, star)"
                                        >
                                            <Star
                                                :size="17"
                                                :fill="
                                                    star <=
                                                    activeStarCount(appt)
                                                        ? 'currentColor'
                                                        : 'none'
                                                "
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>

                                    <button
                                        v-if="appt.rating"
                                        type="button"
                                        class="btn btn-link btn-sm text-decoration-none p-0 d-inline-flex align-items-center gap-1 clinic-text-xs fw-medium text-primary"
                                        @click="openRatingSheet(appt)"
                                    >
                                        <MessageSquare
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            appt.ratingComment
                                                ? 'Editar opinión'
                                                : 'Comentar'
                                        }}</span>
                                    </button>
                                </div>

                                <p
                                    v-if="appt.ratingComment"
                                    class="clinic-text-xs text-body-secondary fst-italic mb-0 mt-2 text-truncate"
                                >
                                    «{{ appt.ratingComment }}»
                                </p>
                            </div>

                            <!-- Acciones: Tarjeta Finalizada -->
                            <div
                                v-if="appt.status === 'completed'"
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top border-secondary-subtle mt-auto"
                            >
                                <span
                                    class="clinic-text-xs text-body-secondary"
                                >
                                    {{
                                        appt.rating
                                            ? 'Evaluación registrada'
                                            : 'Pendiente de calificar'
                                    }}
                                </span>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                    @click="openRatingSheet(appt)"
                                >
                                    <MessageSquare
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        appt.rating
                                            ? 'Editar evaluación'
                                            : 'Evaluar atención'
                                    }}</span>
                                </button>
                            </div>

                            <!-- Acciones: Tarjeta Videoconsulta -->
                            <div
                                v-else-if="appt.modality === 'video'"
                                class="d-flex flex-column gap-2 mt-auto"
                            >
                                <button
                                    type="button"
                                    class="btn patient-video-join-btn w-100 d-inline-flex align-items-center justify-content-center gap-2 fw-semibold py-2"
                                    @click="openDetailSheet(appt, 'video')"
                                >
                                    <Video :size="16" aria-hidden="true" />
                                    <span>Unirse a videollamada</span>
                                </button>

                                <div
                                    class="d-flex align-items-center justify-content-around pt-1"
                                >
                                    <button
                                        type="button"
                                        class="btn btn-link btn-sm text-decoration-none fw-semibold text-primary px-2"
                                        @click="openRescheduleSheet(appt)"
                                    >
                                        Reprogramar
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-link btn-sm text-decoration-none fw-semibold text-danger px-2"
                                        @click="openCancelDialog(appt)"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                            </div>

                            <!-- Acciones: Tarjeta Presencial o Laboratorio -->
                            <div
                                v-else
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top border-secondary-subtle mt-auto"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        @click="openRescheduleSheet(appt)"
                                    >
                                        Reprogramar
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        @click="openCancelDialog(appt)"
                                    >
                                        Cancelar
                                    </button>
                                </div>

                                <button
                                    v-if="appt.modality === 'presencial'"
                                    type="button"
                                    class="btn btn-link btn-sm text-decoration-none d-inline-flex align-items-center gap-1 fw-semibold text-primary p-0"
                                    @click="openDetailSheet(appt, 'location')"
                                >
                                    <MapIcon :size="15" aria-hidden="true" />
                                    <span>Ver dirección</span>
                                </button>

                                <button
                                    v-else
                                    type="button"
                                    class="btn btn-link btn-sm text-decoration-none d-inline-flex align-items-center gap-1 fw-semibold text-primary p-0"
                                    @click="
                                        openDetailSheet(appt, 'instructions')
                                    "
                                >
                                    <Info :size="15" aria-hidden="true" />
                                    <span>Ver indicaciones</span>
                                </button>
                            </div>
                        </article>
                    </div>
                </div>

                <!-- Estado vacío (clinic-ui regla 3.1) -->
                <div
                    v-else
                    class="clinic-glass-surface clinic-border-dashed rounded-4 text-center py-5 px-4"
                >
                    <CalendarCheck2
                        :size="32"
                        class="text-body-secondary mb-2 opacity-75"
                        aria-hidden="true"
                    />
                    <h3 class="clinic-text-base fw-semibold text-body mb-1">
                        {{
                            appointmentsView === 'completed'
                                ? 'No se encontraron consultas finalizadas'
                                : 'No se encontraron citas activas'
                        }}
                    </h3>
                    <p class="clinic-text-sm text-body-secondary mb-3">
                        {{
                            appointmentsView === 'completed'
                                ? 'Ajusta tu búsqueda o vuelve a tus citas activas programadas.'
                                : 'Ajusta tu búsqueda o agenda una nueva atención desde el panel superior.'
                        }}
                    </p>
                    <div
                        class="d-flex flex-wrap justify-content-center gap-2"
                    >
                        <Button
                            v-if="
                                patientSearchQuery || modalityFilter !== 'all'
                            "
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="
                                clearSearch();
                                modalityFilter = 'all';
                            "
                        >
                            {{
                                appointmentsView === 'completed'
                                    ? 'Mostrar todas las consultas'
                                    : 'Mostrar todas las citas'
                            }}
                        </Button>
                        <Button
                            v-if="appointmentsView === 'completed'"
                            type="button"
                            size="sm"
                            @click="appointmentsView = 'active'"
                        >
                            Ver citas activas
                        </Button>
                        <Button
                            v-else
                            type="button"
                            size="sm"
                            @click="openBookingSheet('video')"
                        >
                            Reservar videollamada
                        </Button>
                    </div>
                </div>
            </section>
        </div>

        <!-- PANEL LATERAL (Sheet): Nueva Reserva (clinic-ui regla 4.2 + pre-checklist 2.3) -->
        <Sheet v-model:open="bookingSheetOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{ activeBookingPreset.heading }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ activeBookingPreset.subtitle }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        v-if="!bookingSubmitted"
                        class="p-4 d-flex flex-column gap-4 flex-grow-1 overflow-y-auto"
                    >
                        <div>
                            <label
                                for="booking-service-select"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Servicio / Especialidad
                            </label>
                            <select
                                id="booking-service-select"
                                v-model="bookingForm.service"
                                name="booking_service"
                                class="form-select"
                            >
                                <option
                                    v-for="opt in activeBookingPreset.options"
                                    :key="opt.label"
                                    :value="opt.label"
                                >
                                    {{ opt.label }} — {{ opt.provider }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <span
                                class="form-label d-block clinic-text-sm fw-semibold mb-2"
                            >
                                Horarios disponibles
                            </span>
                            <div class="d-flex flex-wrap gap-2">
                                <button
                                    v-for="slot in activeBookingPreset.slots"
                                    :key="slot"
                                    type="button"
                                    class="btn btn-sm rounded-pill clinic-tabular"
                                    :class="
                                        bookingForm.slot === slot
                                            ? 'btn-primary'
                                            : 'btn-outline-secondary'
                                    "
                                    @click="bookingForm.slot = slot"
                                >
                                    {{ slot }}
                                </button>
                            </div>
                        </div>

                        <!-- Pre-checklist obligatorio antes del CTA -->
                        <div
                            class="rounded-3 border border-secondary-subtle clinic-glass-subtle p-3"
                        >
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary text-uppercase mb-2"
                            >
                                Requisitos previos
                            </div>
                            <ul
                                class="list-group list-group-flush clinic-text-sm"
                            >
                                <li
                                    class="list-group-item bg-transparent px-0 py-2 d-flex align-items-center justify-content-between"
                                >
                                    <span>Paciente verificado ({{ userName }})</span>
                                    <CheckCircle2
                                        :size="16"
                                        class="text-success flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                </li>
                                <li
                                    class="list-group-item bg-transparent px-0 py-2"
                                >
                                    <label
                                        class="d-flex align-items-start gap-2 mb-0"
                                        style="cursor: pointer"
                                    >
                                        <Checkbox
                                            v-model="
                                                bookingForm.confirmedChecklist
                                            "
                                            class="mt-1"
                                        />
                                        <span>{{
                                            activeBookingPreset.checklistLabel
                                        }}</span>
                                    </label>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Confirmación dentro del mismo Sheet (clinic-ui regla 4.2) -->
                    <div
                        v-else
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 justify-content-center text-center"
                    >
                        <div class="mx-auto patient-confirm-icon">
                            <Check :size="24" aria-hidden="true" />
                        </div>
                        <h3 class="clinic-text-section fw-semibold mb-0">
                            ¡Cita agendada!
                        </h3>
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            Se agregó
                            <strong class="text-body">{{
                                bookingForm.service
                            }}</strong>
                            para
                            <strong class="text-body clinic-tabular">{{
                                bookingForm.slot
                            }}</strong>
                            en tus citas activas.
                        </p>
                    </div>

                    <div class="crud-sheet-footer">
                        <template v-if="!bookingSubmitted">
                            <Button
                                type="button"
                                variant="outline"
                                @click="bookingSheetOpen = false"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="button"
                                :disabled="!bookingForm.confirmedChecklist"
                                @click="submitBooking"
                            >
                                Confirmar reserva
                            </Button>
                        </template>
                        <template v-else>
                            <Button
                                type="button"
                                variant="outline"
                                @click="bookingSheetOpen = false"
                            >
                                Cerrar
                            </Button>
                            <Button
                                type="button"
                                @click="bookingSubmitted = false"
                            >
                                Agendar otra cita
                            </Button>
                        </template>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Reprogramar Cita (solo día con cupos disponibles por orden de llegada) -->
        <Sheet v-model:open="rescheduleSheetOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            Reprogramar día de la cita
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ selectedForReschedule?.title }} ·
                            {{ selectedForReschedule?.provider }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            class="rounded-3 clinic-glass-subtle p-3 clinic-text-sm"
                        >
                            <div class="clinic-text-xs text-body-secondary">
                                Fecha actual
                            </div>
                            <div class="fw-semibold text-body clinic-tabular">
                                {{ selectedForReschedule?.dateTime }}
                            </div>
                        </div>

                        <div>
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                            >
                                <span class="clinic-text-sm fw-semibold">
                                    Elige un nuevo día con cupos disponibles
                                </span>
                                <span
                                    class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"
                                >
                                    Orden de llegada
                                </span>
                            </div>

                            <p class="clinic-text-xs text-body-secondary mb-3">
                                Solo están habilitados los días con números
                                disponibles para
                                <strong class="text-body">{{
                                    selectedForReschedule?.badgeLabel
                                }}</strong
                                >. El turno se asigna automáticamente por orden
                                de llegada.
                            </p>

                            <div class="row g-2">
                                <div
                                    v-for="day in rescheduleDays"
                                    :key="day.dateIso"
                                    class="col-6"
                                >
                                    <button
                                        type="button"
                                        :disabled="day.availableTurns === 0"
                                        :aria-pressed="
                                            selectedRescheduleDate ===
                                            day.dateIso
                                        "
                                        class="patient-reschedule-day-btn w-100 text-start p-3 rounded-3 clinic-tabular"
                                        :class="{
                                            'is-selected':
                                                selectedRescheduleDate ===
                                                    day.dateIso &&
                                                day.availableTurns > 0,
                                            'is-full': day.availableTurns === 0,
                                        }"
                                        @click="
                                            day.availableTurns > 0 &&
                                            (selectedRescheduleDate =
                                                day.dateIso)
                                        "
                                    >
                                        <div
                                            class="d-flex align-items-center justify-content-between gap-1 mb-1"
                                        >
                                            <span
                                                class="clinic-text-sm fw-semibold"
                                            >
                                                {{ day.dayShort }}
                                                {{ day.dayNumber }}
                                                {{ day.monthShort }}
                                            </span>
                                            <Calendar
                                                :size="14"
                                                class="opacity-75 flex-shrink-0"
                                                aria-hidden="true"
                                            />
                                        </div>
                                        <div class="clinic-text-xs">
                                            <span
                                                v-if="day.availableTurns > 0"
                                                class="fw-medium"
                                            >
                                                {{ day.availableTurns }}
                                                {{
                                                    day.availableTurns === 1
                                                        ? 'cupo libre'
                                                        : 'cupos libres'
                                                }}
                                            </span>
                                            <span v-else class="opacity-75">
                                                Sin cupos disponibles
                                            </span>
                                        </div>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Resumen del nuevo día y número asignado -->
                        <div
                            v-if="selectedRescheduleDay"
                            class="rounded-3 border border-primary-subtle bg-primary-subtle p-3 clinic-text-sm"
                        >
                            <div
                                class="clinic-text-xs fw-semibold text-primary-emphasis mb-1"
                            >
                                Nuevo turno asignado (por orden de llegada)
                            </div>
                            <div
                                class="fw-semibold text-primary-emphasis clinic-tabular"
                            >
                                {{ selectedRescheduleDay.fullLabel }} · Turno #{{
                                    selectedRescheduleDay.nextQueueNumber
                                }}
                                ({{ selectedRescheduleDay.shiftLabel }})
                            </div>
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="rescheduleSheetOpen = false"
                        >
                            Cerrar
                        </Button>
                        <Button
                            type="button"
                            :disabled="!selectedRescheduleDay"
                            @click="confirmReschedule"
                        >
                            Confirmar nuevo día
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Videollamada / Dirección / Indicaciones -->
        <Sheet v-model:open="detailSheetOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{
                                detailMode === 'video'
                                    ? 'Sala de Videoconsulta'
                                    : detailMode === 'location'
                                      ? 'Ubicación de tu consulta'
                                      : 'Indicaciones de preparación'
                            }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ selectedForDetail?.title }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            class="rounded-3 clinic-glass-subtle p-3 d-flex flex-column gap-2 clinic-text-sm"
                        >
                            <div class="fw-semibold text-body">
                                {{ selectedForDetail?.provider }}
                            </div>
                            <div class="text-body-secondary clinic-tabular">
                                {{ selectedForDetail?.dateTime }}
                            </div>
                            <div
                                v-if="selectedForDetail?.location"
                                class="text-body-secondary"
                            >
                                {{ selectedForDetail.location }}
                                <span v-if="selectedForDetail.address">
                                    · {{ selectedForDetail.address }}
                                </span>
                            </div>
                        </div>

                        <template v-if="detailMode === 'video'">
                            <div
                                class="rounded-3 border border-secondary-subtle p-3 d-flex flex-column gap-2 clinic-text-sm"
                            >
                                <div
                                    class="d-flex align-items-center justify-content-between"
                                >
                                    <span
                                        class="d-inline-flex align-items-center gap-2"
                                    >
                                        <Video
                                            :size="16"
                                            class="text-primary"
                                            aria-hidden="true"
                                        />
                                        Cámara web
                                    </span>
                                    <span
                                        class="badge rounded-pill bg-success-subtle text-success-emphasis"
                                    >
                                        Lista
                                    </span>
                                </div>
                                <div
                                    class="d-flex align-items-center justify-content-between"
                                >
                                    <span
                                        class="d-inline-flex align-items-center gap-2"
                                    >
                                        <Mic
                                            :size="16"
                                            class="text-primary"
                                            aria-hidden="true"
                                        />
                                        Micrófono
                                    </span>
                                    <span
                                        class="badge rounded-pill bg-success-subtle text-success-emphasis"
                                    >
                                        Listo
                                    </span>
                                </div>
                            </div>
                        </template>

                        <div
                            v-if="selectedForDetail?.preparationNotice"
                            class="alert bg-warning-subtle text-warning-emphasis border-warning-subtle d-flex align-items-center gap-2 mb-0 clinic-text-sm"
                            role="status"
                        >
                            <AlertTriangle
                                :size="16"
                                class="flex-shrink-0"
                                aria-hidden="true"
                            />
                            <span class="fw-semibold">{{
                                selectedForDetail.preparationNotice
                            }}</span>
                        </div>

                        <ul
                            v-if="selectedForDetail?.instructions?.length"
                            class="list-group list-group-flush clinic-text-sm"
                        >
                            <li
                                v-for="step in selectedForDetail.instructions"
                                :key="step"
                                class="list-group-item bg-transparent px-0 py-2 d-flex align-items-start gap-2"
                            >
                                <CheckCircle2
                                    :size="16"
                                    class="text-primary flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <span>{{ step }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="detailSheetOpen = false"
                        >
                            Cerrar
                        </Button>
                        <Button
                            v-if="detailMode === 'video'"
                            type="button"
                            @click="
                                detailSheetOpen = false;
                                showToast(
                                    `Conectando con ${selectedForDetail?.provider}...`,
                                );
                            "
                        >
                            <Video :size="16" aria-hidden="true" />
                            Entrar a la sala
                        </Button>
                        <Button
                            v-else-if="
                                detailMode === 'location' &&
                                selectedForDetail?.address
                            "
                            type="button"
                            @click="
                                copyAddress(
                                    `${selectedForDetail.location ?? ''} - ${selectedForDetail.address}`,
                                )
                            "
                        >
                            <Copy :size="16" aria-hidden="true" />
                            Copiar dirección
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Resumen de Salud (desde dropdown de cabecera) -->
        <Sheet v-model:open="healthSummaryOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle
                            class="clinic-text-title fw-semibold d-flex align-items-center gap-2 mb-1"
                        >
                            <HeartPulse
                                :size="18"
                                class="text-primary"
                                aria-hidden="true"
                            />
                            Resumen de salud
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            Accesos rápidos a tu cuenta y estado de citas
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            class="rounded-3 clinic-glass-subtle p-3 d-flex flex-column gap-1"
                        >
                            <div class="clinic-text-base fw-semibold text-body">
                                {{ userName }}
                            </div>
                            <div
                                v-if="userEmail"
                                class="clinic-text-xs text-body-secondary"
                            >
                                {{ userEmail }}
                            </div>
                            <div
                                class="clinic-text-xs text-primary fw-semibold mt-1 clinic-tabular"
                            >
                                {{ activeAppointments.length }} cita(s) activa(s)
                                programada(s)
                            </div>
                        </div>

                        <div
                            class="list-group list-group-flush border border-secondary-subtle rounded-3 overflow-hidden"
                        >
                            <Link
                                :href="patientHomeCareIndex()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center gap-2 py-3 clinic-text-sm"
                            >
                                <HeartHandshake
                                    :size="16"
                                    class="text-primary"
                                    aria-hidden="true"
                                />
                                <span>Atención domiciliaria</span>
                            </Link>
                            <Link
                                :href="patientDocumentsIndex()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center justify-content-between gap-2 py-3 clinic-text-sm"
                            >
                                <span
                                    class="d-inline-flex align-items-center gap-2"
                                >
                                    <FileText
                                        :size="16"
                                        class="text-primary"
                                        aria-hidden="true"
                                    />
                                    <span>Gestión de archivos (PDF)</span>
                                </span>
                                <span
                                    class="badge rounded-pill bg-secondary-subtle text-body-emphasis clinic-tabular"
                                >
                                    {{ props.documentsCount }}
                                </span>
                            </Link>
                            <Link
                                :href="editProfile()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center gap-2 py-3 clinic-text-sm"
                            >
                                <User
                                    :size="16"
                                    class="text-primary"
                                    aria-hidden="true"
                                />
                                <span>Perfil</span>
                            </Link>
                            <Link
                                :href="editSecurity()"
                                class="list-group-item list-group-item-action bg-transparent d-flex align-items-center gap-2 py-3 clinic-text-sm"
                            >
                                <Shield
                                    :size="16"
                                    class="text-primary"
                                    aria-hidden="true"
                                />
                                <span>Seguridad</span>
                            </Link>
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="healthSummaryOpen = false"
                        >
                            Cerrar
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Evaluación detallada de la cita -->
        <Sheet v-model:open="ratingSheetOpen">
            <SheetContent side="right" class="p-0">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{
                                selectedForRating?.modality === 'laboratorio'
                                    ? 'Evaluar servicio de laboratorio'
                                    : 'Evaluar atención médica'
                            }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ selectedForRating?.title }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-4 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            v-if="selectedForRating"
                            class="rounded-3 clinic-glass-subtle p-3 d-flex align-items-center gap-3"
                        >
                            <img
                                v-if="selectedForRating.providerPhoto"
                                :src="selectedForRating.providerPhoto"
                                :alt="`Foto de ${selectedForRating.provider}`"
                                class="patient-provider-avatar patient-provider-avatar--lg"
                            />
                            <span
                                v-else
                                class="patient-provider-avatar patient-provider-avatar--lg patient-provider-avatar--lab"
                                aria-hidden="true"
                            >
                                <Building2 :size="20" />
                            </span>
                            <div class="min-w-0">
                                <div class="clinic-text-base fw-semibold text-body">
                                    {{ selectedForRating.provider }}
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{ selectedForRating.dateTime }}
                                </div>
                            </div>
                        </div>

                        <div>
                            <div
                                class="d-flex align-items-center justify-content-between mb-2"
                            >
                                <span class="clinic-text-sm fw-semibold">
                                    Puntuación general
                                </span>
                                <span
                                    class="clinic-text-sm fw-semibold text-primary clinic-tabular"
                                >
                                    {{ ratingDraftStars }}/5 ·
                                    {{ RATING_LABELS[ratingDraftStars] }}
                                </span>
                            </div>

                            <div
                                class="d-inline-flex align-items-center gap-2"
                                role="radiogroup"
                                aria-label="Seleccionar puntuación de 1 a 5 estrellas"
                            >
                                <button
                                    v-for="star in 5"
                                    :key="star"
                                    type="button"
                                    role="radio"
                                    :aria-checked="ratingDraftStars === star"
                                    :aria-label="`${star} de 5 estrellas`"
                                    class="patient-star-btn patient-star-btn--lg"
                                    :class="{
                                        'is-filled': star <= ratingDraftStars,
                                    }"
                                    @click="ratingDraftStars = star"
                                >
                                    <Star
                                        :size="24"
                                        :fill="
                                            star <= ratingDraftStars
                                                ? 'currentColor'
                                                : 'none'
                                        "
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                        </div>

                        <div>
                            <label
                                for="appointment-rating-comment"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Comentario opcional
                            </label>
                            <textarea
                                id="appointment-rating-comment"
                                v-model="ratingDraftComment"
                                name="appointment_rating_comment"
                                rows="4"
                                class="crud-textarea"
                                placeholder="Cuéntanos cómo fue la puntualidad, el trato y la claridad de las indicaciones..."
                            />
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="ratingSheetOpen = false"
                        >
                            Cancelar
                        </Button>
                        <Button type="button" @click="saveDetailedRating">
                            Guardar evaluación
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- MODAL DESTRUCTIVO (Dialog): Cancelar Cita (clinic-ui regla 1.1) -->
        <Dialog v-model:open="cancelDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle class="clinic-text-title fw-semibold">
                        ¿Cancelar esta cita?
                    </DialogTitle>
                    <DialogDescription
                        class="clinic-text-sm text-body-secondary"
                    >
                        Vas a cancelar
                        <strong class="text-body">{{
                            selectedForCancel?.title
                        }}</strong>
                        programada para
                        <strong class="text-body clinic-tabular">{{
                            selectedForCancel?.dateTime
                        }}</strong
                        >. Esta acción liberará el cupo.
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter class="d-flex justify-content-end gap-2 mt-2">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Mantener cita
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        @click="confirmCancelAppointment"
                    >
                        Sí, cancelar cita
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Toast flotante accesible -->
        <Transition name="clinic-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="patient-toast d-inline-flex align-items-center gap-2 rounded-3 px-3 py-2 clinic-text-sm fw-medium"
            >
                <Check :size="16" class="text-primary" aria-hidden="true" />
                <span>{{ toastText }}</span>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
/* Sección 1: Banner principal verde teal profundo (#0F5C4D -> #136F5D) */
.patient-booking-banner {
    background: linear-gradient(135deg, #0f5c4d 0%, #136f5d 56%, #0c5244 100%);
    border: 1px solid rgba(255, 255, 255, 0.14);
    box-shadow: 0 12px 32px rgba(15, 92, 77, 0.18);
    color: #ffffff;
}

.patient-banner-subtitle {
    color: rgba(255, 255, 255, 0.86);
}

.patient-booking-tile {
    background-color: rgba(255, 255, 255, 0.11);
    border: 1px solid rgba(255, 255, 255, 0.18);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-booking-tile:hover {
    background-color: rgba(255, 255, 255, 0.16);
    border-color: rgba(255, 255, 255, 0.32);
    transform: translateY(-2px);
}

.patient-booking-tile-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius);
    background-color: rgba(255, 255, 255, 0.16);
    color: #ffffff;
}

.patient-tile-desc {
    color: rgba(255, 255, 255, 0.82);
}

.patient-tile-cta {
    background-color: #ffffff;
    border-color: transparent;
    color: #0f5c4d;
    font-size: var(--clinic-text-sm);
    padding: 0.5rem 1rem;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.12);
}

.patient-tile-cta:hover {
    background-color: #ecfdf5;
    color: #0b473c;
}

.patient-tile-cta:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.55);
}

/* Armonización Modo Oscuro: Smoked Clinical Teal Glass */
:global([data-bs-theme='dark']) .patient-booking-banner,
:global(.dark) .patient-booking-banner {
    background: linear-gradient(
        135deg,
        rgba(13, 66, 58, 0.86) 0%,
        rgba(15, 76, 67, 0.8) 54%,
        rgba(14, 42, 52, 0.88) 100%
    );
    border-color: rgba(49, 196, 179, 0.28);
    backdrop-filter: blur(16px) saturate(135%);
    -webkit-backdrop-filter: blur(16px) saturate(135%);
    box-shadow:
        0 14px 36px rgba(0, 0, 0, 0.38),
        inset 0 1px 0 rgba(153, 239, 228, 0.14);
    color: #f1f5f9;
}

:global([data-bs-theme='dark']) .patient-banner-subtitle,
:global(.dark) .patient-banner-subtitle {
    color: #c7e6e1;
}

:global([data-bs-theme='dark']) .patient-booking-tile,
:global(.dark) .patient-booking-tile {
    background-color: rgba(8, 22, 30, 0.42);
    border-color: rgba(153, 239, 228, 0.16);
}

:global([data-bs-theme='dark']) .patient-booking-tile:hover,
:global(.dark) .patient-booking-tile:hover {
    background-color: rgba(8, 28, 36, 0.56);
    border-color: rgba(49, 196, 179, 0.42);
}

:global([data-bs-theme='dark']) .patient-booking-tile-icon,
:global(.dark) .patient-booking-tile-icon {
    background-color: rgba(49, 196, 179, 0.16);
    color: #8be6db;
}

:global([data-bs-theme='dark']) .patient-tile-desc,
:global(.dark) .patient-tile-desc {
    color: #b7d7d3;
}

:global([data-bs-theme='dark']) .patient-tile-cta,
:global(.dark) .patient-tile-cta {
    background-color: var(--bs-primary);
    border-color: transparent;
    color: #08201e;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.25);
}

:global([data-bs-theme='dark']) .patient-tile-cta:hover,
:global(.dark) .patient-tile-cta:hover {
    background-color: #4ad6c6;
    color: #061816;
}

:global([data-bs-theme='dark']) .patient-tile-cta:focus-visible,
:global(.dark) .patient-tile-cta:focus-visible {
    box-shadow: 0 0 0 3px rgba(49, 196, 179, 0.48);
}

:global([data-bs-theme='dark']) .patient-video-join-btn,
:global(.dark) .patient-video-join-btn {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: #08201e;
}

:global([data-bs-theme='dark']) .patient-video-join-btn:hover,
:global(.dark) .patient-video-join-btn:hover {
    background-color: #4ad6c6;
    border-color: #4ad6c6;
    color: #061816;
}

@media (prefers-reduced-transparency: reduce) {
    :global([data-bs-theme='dark']) .patient-booking-banner,
    :global(.dark) .patient-booking-banner {
        background: linear-gradient(135deg, #0d423a 0%, #0f4c43 55%, #0e2a34 100%);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

/* Sección 2: Barra de filtros y tarjetas de citas */
.patient-toolbar-btn {
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
    color: var(--bs-body-color);
    padding: 0.425rem 0.85rem;
    font-weight: 500;
    box-shadow: var(--clinic-shadow-2xs);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-toolbar-btn:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.4);
    background-color: var(--bs-body-bg);
    color: var(--bs-emphasis-color);
    box-shadow: var(--clinic-shadow-xs);
}

.patient-toolbar-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-toolbar-btn:active {
    transform: scale(0.98);
}

.patient-toolbar-btn.is-active {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-toolbar-btn.is-active-solid {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.patient-toolbar-count.is-on-primary {
    background-color: rgba(255, 255, 255, 0.22);
    color: var(--bs-white);
}

:global(.patient-filter-dropdown-menu) {
    min-width: 14rem;
}

.patient-appt-card {
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-appt-card:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.35);
    transform: translateY(-2px);
}

.patient-modality-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    border: 1px solid transparent;
}

.patient-modality-badge.is-video {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.patient-modality-badge.is-presencial {
    background-color: #e0f2fe;
    color: #075985;
    border-color: #bae6fd;
}

:global([data-bs-theme='dark']) .patient-modality-badge.is-presencial,
:global(.dark) .patient-modality-badge.is-presencial {
    background-color: rgba(12, 74, 110, 0.45);
    color: #7dd3fc;
    border-color: rgba(56, 189, 248, 0.35);
}

.patient-modality-badge.is-laboratorio {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.patient-prep-warning {
    color: var(--bs-warning-text-emphasis);
}

.patient-provider-avatar {
    width: 2.35rem;
    height: 2.35rem;
    flex-shrink: 0;
    border-radius: 9999px;
    object-fit: cover;
    border: 1.5px solid var(--clinic-glass-surface-border);
    box-shadow: var(--clinic-shadow-xs);
    background-color: var(--bs-primary-bg-subtle);
}

.patient-provider-avatar--lg {
    width: 2.85rem;
    height: 2.85rem;
}

.patient-provider-avatar--lab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.patient-rating-box {
    background-color: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--clinic-glass-surface-border);
}

.patient-star-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.7rem;
    height: 1.7rem;
    padding: 0;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background: transparent;
    color: color-mix(in srgb, var(--bs-secondary-color) 48%, transparent);
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-star-btn--lg {
    width: 2.25rem;
    height: 2.25rem;
}

.patient-star-btn:hover {
    transform: scale(1.12);
    color: #d97706;
}

.patient-star-btn.is-filled {
    color: #f59e0b;
}

:global([data-bs-theme='dark']) .patient-star-btn.is-filled,
:global(.dark) .patient-star-btn.is-filled {
    color: #fbbf24;
}

.patient-star-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-reschedule-day-btn {
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-reschedule-day-btn:hover:not(:disabled) {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-reschedule-day-btn.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary);
    color: #ffffff;
}

:global([data-bs-theme='dark']) .patient-reschedule-day-btn.is-selected,
:global(.dark) .patient-reschedule-day-btn.is-selected {
    color: #08201e;
}

.patient-reschedule-day-btn.is-full,
.patient-reschedule-day-btn:disabled {
    cursor: not-allowed;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    text-decoration: line-through;
    opacity: 0.72;
}

.patient-reschedule-day-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-video-join-btn {
    background-color: #138a72;
    border-color: #138a72;
    color: #ffffff;
}

.patient-video-join-btn:hover {
    background-color: #0f6e5b;
    border-color: #0f6e5b;
    color: #ffffff;
}

.patient-confirm-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3.25rem;
    height: 3.25rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-mobile-search-icon {
    position: absolute;
    top: 50%;
    left: 0.85rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.patient-mobile-search-input {
    padding-left: 2.35rem;
    padding-right: 2.25rem;
}

.patient-mobile-search-clear {
    position: absolute;
    top: 50%;
    right: 0.5rem;
    transform: translateY(-50%);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.5rem;
    height: 1.5rem;
    padding: 0;
    border: 0;
    border-radius: 9999px;
    background: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
}

.patient-toast {
    position: fixed;
    bottom: 1.5rem;
    left: 50%;
    z-index: 1080;
    transform: translateX(-50%);
    background-color: var(--bs-emphasis-color);
    color: var(--bs-body-bg);
    box-shadow: var(--clinic-shadow-overlay);
}

.clinic-toast-enter-active,
.clinic-toast-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.clinic-toast-enter-from,
.clinic-toast-leave-to {
    opacity: 0;
    transform: translate(-50%, 12px);
}

@media (prefers-reduced-motion: reduce) {
    .patient-booking-tile,
    .patient-toolbar-btn,
    .patient-appt-card,
    .patient-star-btn,
    .clinic-toast-enter-active,
    .clinic-toast-leave-active {
        transition: none;
    }

    .patient-booking-tile:hover,
    .patient-toolbar-btn:active,
    .patient-appt-card:hover,
    .patient-star-btn:hover {
        transform: none;
    }
}
</style>
