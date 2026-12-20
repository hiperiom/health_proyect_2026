<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Building2,
    Calendar,
    CalendarCheck2,
    CalendarDays,
    Check,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Copy,
    ExternalLink,
    FileText,
    FlaskConical,
    FolderOpen,
    HeartHandshake,
    HeartPulse,
    History,
    Home,
    Info,
    Menu,
    MessageSquare,
    Mic,
    Search,
    Shield,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
    Star,
    Stethoscope,
    Tag,
    User,
    UserPlus,
    Users,
    Video,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import PatientAppointmentCard from '@/components/patient_dashboard/PatientAppointmentCard.vue';
import PatientPromotionCard from '@/components/patient_dashboard/PatientPromotionCard.vue';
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
import { RichTextContent } from '@/components/ui/rich-text';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useSidebar } from '@/components/ui/sidebar/utils';
import { usePatientDashboardState } from '@/composables/usePatientDashboard';
import { dashboard } from '@/routes';
import { index as newAppointmentIndex } from '@/routes/new-appointment';
import { index as patientDashboardIndex } from '@/routes/patient-dashboard';
import { index as patientDocumentsIndex } from '@/routes/patient-dashboard/documents';
import { index as patientHomeCareIndex } from '@/routes/patient-dashboard/home-care';
import { index as patientRelativesIndex } from '@/routes/patient-dashboard/relatives';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type {
    BookingPenaltyStatus,
    PatientAppointmentDetailMode,
    PatientAppointmentModality,
    PatientDashboardAppointment,
    PatientDashboardPromotion,
} from '@/types/patient_dashboard';
import type { BookingBeneficiaryOption } from '@/types/patient_relatives';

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

type AppointmentModality = PatientAppointmentModality;
type ActiveAppointment = PatientDashboardAppointment;

const props = withDefaults(
    defineProps<{
        initialView?: 'active' | 'completed';
        documentsCount?: number;
        relativesCount?: number;
        eligibleBeneficiaries?: BookingBeneficiaryOption[];
        bookingPenalty?: BookingPenaltyStatus | null;
        appointments?: PatientDashboardAppointment[];
        promotions?: PatientDashboardPromotion[];
    }>(),
    {
        initialView: 'active',
        documentsCount: 0,
        relativesCount: 0,
        eligibleBeneficiaries: () => [],
        bookingPenalty: null,
        appointments: () => [],
        promotions: () => [],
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
const sidebarContext = useSidebar(null);
const {
    patientSearchQuery,
    healthSummaryOpen,
    mobileSearchOpen,
    clearSearch,
} = usePatientDashboardState();

const userName = computed(
    () => page.props.auth?.user?.name?.trim() || 'Paciente',
);
const userEmail = computed(() => page.props.auth?.user?.email || '');
const canBookAppointment = computed(() =>
    (page.props.auth?.accessibleModules ?? []).includes('new-appointment'),
);

const hasManagedRelatives = computed(
    () => props.eligibleBeneficiaries.length > 1,
);

/* ---- Modal de selección de beneficiario ("¿Para quién es esta cita?") ---- */
const beneficiaryModalOpen = ref(false);
const pendingModalModality = ref<'in_person' | 'video' | 'laboratory'>(
    'in_person',
);
const selectedBeneficiaryId = ref<number | null>(null);

const PENDING_MODALITY_LABELS: Record<
    'in_person' | 'video' | 'laboratory',
    string
> = {
    in_person: 'Consulta Presencial',
    video: 'Videoconsulta',
    laboratory: 'Orden de Laboratorio',
};

function openBeneficiaryPicker(
    modality: 'in_person' | 'video' | 'laboratory',
): void {
    pendingModalModality.value = modality;
    const defaultTarget =
        props.eligibleBeneficiaries.find((b) => b.isSelf) ??
        props.eligibleBeneficiaries[0] ??
        null;
    selectedBeneficiaryId.value = defaultTarget?.userId ?? null;
    beneficiaryModalOpen.value = true;
}

const selectedBeneficiaryOption = computed<BookingBeneficiaryOption | null>(
    () =>
        props.eligibleBeneficiaries.find(
            (b) => b.userId === selectedBeneficiaryId.value,
        ) ?? null,
);

function proceedWithSelectedBeneficiary(): void {
    if (!selectedBeneficiaryId.value) {
        return;
    }

    beneficiaryModalOpen.value = false;

    const query: Record<string, string | number> = {
        appointment_type: pendingModalModality.value,
    };

    if (!selectedBeneficiaryOption.value?.isSelf) {
        query.beneficiary_user_id = selectedBeneficiaryId.value;
    }

    router.visit(newAppointmentIndex({ query }).url);
}

const appointmentsView = ref<'active' | 'completed'>(props.initialView);

function toggleCompletedView(): void {
    appointmentsView.value =
        appointmentsView.value === 'completed' ? 'active' : 'completed';
}

const appointments = ref<ActiveAppointment[]>(
    props.appointments.map((item) => ({ ...item })),
);

watch(
    () => props.appointments,
    (nextAppointments) => {
        appointments.value = nextAppointments.map((item) => ({ ...item }));
    },
    { deep: true },
);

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

const filteredAppointments = computed(() => {
    const query = patientSearchQuery.value.trim().toLowerCase();

    return currentViewAppointments.value.filter((item) => {
        if (!query) {
            return true;
        }

        const searchable = [
            item.code ?? '',
            item.title,
            item.provider,
            item.providerRole ?? '',
            item.badgeLabel,
            item.dateTime,
            item.location ?? '',
            item.address ?? '',
            item.consultationReason ?? '',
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
const remoteRescheduleDays = ref<RescheduleDayOption[] | null>(null);
const rescheduleOptionsLoading = ref(false);
const rescheduleSubmitting = ref(false);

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
    if (remoteRescheduleDays.value !== null) {
        return remoteRescheduleDays.value;
    }

    const appt = selectedForReschedule.value;

    if (!appt) {
        return [];
    }

    // Fallback local únicamente para pruebas SSR sin backend URL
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

async function openRescheduleSheet(appt: ActiveAppointment): Promise<void> {
    if (appt.canCancelOrReschedule === false) {
        showToast(
            appt.modifyBlockedReason ??
                'Solo puedes reprogramar hasta 24 horas antes del día de la consulta.',
        );

        return;
    }

    selectedForReschedule.value = appt;
    selectedRescheduleDate.value = '';
    remoteRescheduleDays.value = null;
    rescheduleSheetOpen.value = true;

    if (!appt.rescheduleOptionsUrl) {
        const firstAvailable = rescheduleDays.value.find(
            (day) => day.availableTurns > 0,
        );
        selectedRescheduleDate.value = firstAvailable?.dateIso ?? '';

        return;
    }

    rescheduleOptionsLoading.value = true;

    try {
        const response = await fetch(appt.rescheduleOptionsUrl, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (response.ok) {
            const payload = (await response.json()) as {
                days?: RescheduleDayOption[];
            };
            remoteRescheduleDays.value = Array.isArray(payload.days)
                ? payload.days
                : [];
            selectedRescheduleDate.value =
                remoteRescheduleDays.value.find((d) => d.availableTurns > 0)
                    ?.dateIso ?? '';
        } else {
            remoteRescheduleDays.value = [];
        }
    } catch {
        remoteRescheduleDays.value = [];
    } finally {
        rescheduleOptionsLoading.value = false;
    }
}

function confirmReschedule(): void {
    const day = selectedRescheduleDay.value;

    if (
        !selectedForReschedule.value ||
        !day ||
        day.availableTurns <= 0 ||
        rescheduleSubmitting.value
    ) {
        return;
    }

    if (selectedForReschedule.value.rescheduleUrl) {
        rescheduleSubmitting.value = true;
        router.post(
            selectedForReschedule.value.rescheduleUrl,
            { appointment_date: day.dateIso },
            {
                preserveScroll: true,
                onSuccess: () => {
                    rescheduleSheetOpen.value = false;
                    showToast(`Cita reprogramada para el ${day.fullLabel}`);
                },
                onError: (errors) => {
                    const msg =
                        Object.values(errors)[0] ??
                        'No se pudo reprogramar la cita.';
                    showToast(msg);
                },
                onFinish: () => {
                    rescheduleSubmitting.value = false;
                },
            },
        );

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
const detailMode = ref<PatientAppointmentDetailMode>('video');
const selectedForDetail = ref<ActiveAppointment | null>(null);

function openDetailSheet(
    appt: ActiveAppointment,
    mode: PatientAppointmentDetailMode,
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
const cancelReasonDraft = ref('');
const cancelSubmitting = ref(false);

function openCancelDialog(appt: ActiveAppointment): void {
    if (appt.canCancelOrReschedule === false) {
        showToast(
            appt.modifyBlockedReason ??
                'Solo puedes cancelar hasta 24 horas antes del día de la consulta.',
        );

        return;
    }

    selectedForCancel.value = appt;
    cancelReasonDraft.value = '';
    cancelDialogOpen.value = true;
}

function confirmCancelAppointment(): void {
    if (!selectedForCancel.value || cancelSubmitting.value) {
        return;
    }

    if (selectedForCancel.value.cancelUrl) {
        cancelSubmitting.value = true;
        router.post(
            selectedForCancel.value.cancelUrl,
            {
                cancellation_reason:
                    cancelReasonDraft.value.trim() ||
                    'Cancelada desde el Dashboard del paciente.',
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    cancelDialogOpen.value = false;
                    selectedForCancel.value = null;
                    showToast('Cita cancelada correctamente y cupo liberado.');
                },
                onError: (errors) => {
                    const msg =
                        Object.values(errors)[0] ??
                        'No fue posible cancelar esta cita.';
                    showToast(msg);
                },
                onFinish: () => {
                    cancelSubmitting.value = false;
                },
            },
        );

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

/* ---- Mobile Navigation & Unavailable Section Alert ---- */
const mobileSection = ref<'home' | 'promotions'>('home');
const unavailableAlertMessage = ref<string | null>(null);

function selectMobileHome(): void {
    mobileSection.value = 'home';

    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

function selectMobilePromotions(): void {
    mobileSection.value = 'promotions';

    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

function scrollToAppointments(): void {
    mobileSection.value = 'home';

    if (typeof document !== 'undefined') {
        const target = document.getElementById('active-appointments-title');
        target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function showUnavailableSectionAlert(sectionLabel: string): void {
    const message = `La sección de ${sectionLabel} aún no está disponible.`;
    unavailableAlertMessage.value = message;
    showToast(message);
}

function openMobileSidebar(): void {
    sidebarContext?.toggleSidebar();
}

/* ---- Top Horizontal Pills Carousel ---- */
const pillsTrackRef = ref<HTMLElement | null>(null);
const canScrollPillsPrev = ref(false);
const canScrollPillsNext = ref(false);
let pillsResizeObserver: ResizeObserver | null = null;

function syncPillsOverflow(): void {
    const el = pillsTrackRef.value;

    if (!el) {
        canScrollPillsPrev.value = false;
        canScrollPillsNext.value = false;

        return;
    }

    const maxScroll = Math.max(0, el.scrollWidth - el.clientWidth);
    canScrollPillsPrev.value = el.scrollLeft > 4;
    canScrollPillsNext.value = maxScroll > 4 && el.scrollLeft < maxScroll - 4;
}

function scrollPillsBy(delta: number): void {
    const el = pillsTrackRef.value;

    if (!el) {
        return;
    }

    const prefersReducedMotion =
        typeof window !== 'undefined' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    el.scrollBy({
        left: delta,
        behavior: prefersReducedMotion ? 'auto' : 'smooth',
    });
}

onMounted(() => {
    if (typeof window === 'undefined') {
        return;
    }

    syncPillsOverflow();

    if (typeof ResizeObserver !== 'undefined' && pillsTrackRef.value) {
        pillsResizeObserver = new ResizeObserver(() => {
            syncPillsOverflow();
        });
        pillsResizeObserver.observe(pillsTrackRef.value);
    }

    window.addEventListener('resize', syncPillsOverflow, { passive: true });
});

/* ---- Interactive Sheet: Promotion Detail ---- */
const PROMOTION_ICON_MAP: Record<string, Component> = {
    'heart-pulse': HeartPulse,
    'flask-conical': FlaskConical,
    stethoscope: Stethoscope,
    video: Video,
    'calendar-check': CalendarCheck2,
    'shield-check': ShieldCheck,
    sparkles: Sparkles,
    tag: Tag,
};

const promotionSheetOpen = ref(false);
const selectedPromotion = ref<PatientDashboardPromotion | null>(null);

const selectedPromotionIcon = computed<Component>(() => {
    const iconKey = selectedPromotion.value?.icon ?? 'heart-pulse';

    return PROMOTION_ICON_MAP[iconKey] ?? HeartPulse;
});

function openPromotionSheet(promotion: PatientDashboardPromotion): void {
    selectedPromotion.value = promotion;
    promotionSheetOpen.value = true;
}

function resolveBookingModalityFromPromotion(
    modality: string | null,
): AppointmentModality {
    if (modality === 'video') {
        return 'video';
    }

    if (modality === 'laboratory') {
        return 'laboratorio';
    }

    return 'presencial';
}

function openBookingFromPromotion(promotion: PatientDashboardPromotion): void {
    promotionSheetOpen.value = false;
    openBookingSheet(
        resolveBookingModalityFromPromotion(promotion.appointmentModality),
    );
}

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }

    if (pillsResizeObserver) {
        pillsResizeObserver.disconnect();
        pillsResizeObserver = null;
    }

    if (typeof window !== 'undefined') {
        window.removeEventListener('resize', syncPillsOverflow);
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
    <div class="container-xxl px-3 px-sm-4 py-3 py-xl-4 patient-dashboard-page">
        <Head title="Dashboard Pacientes" />

        <div class="d-flex flex-column gap-3 gap-xl-4">
            <!-- Barra superior horizontal de píldoras (siempre visible, carrusel si desborda) -->
            <div class="patient-pills-carousel">
                <button
                    v-if="canScrollPillsPrev"
                    type="button"
                    class="patient-pills-nav-btn is-prev"
                    aria-label="Desplazar opciones a la izquierda"
                    @click="scrollPillsBy(-200)"
                >
                    <ChevronLeft :size="15" aria-hidden="true" />
                </button>

                <nav
                    ref="pillsTrackRef"
                    class="patient-mobile-pills"
                    aria-label="Accesos rápidos de paciente"
                    @scroll="syncPillsOverflow"
                >
                    <button
                        type="button"
                        class="patient-mobile-pill clinic-text-sm"
                        :class="{ 'is-active': mobileSection === 'home' }"
                        @click="selectMobileHome"
                    >
                        <Home :size="15" aria-hidden="true" />
                        <span>Inicio</span>
                    </button>

                    <Link
                        id="patient-relatives-link-btn"
                        :href="patientRelativesIndex()"
                        class="patient-mobile-pill clinic-text-sm"
                        aria-label="Gestionar mis familiares"
                    >
                        <Users :size="15" aria-hidden="true" />
                        <span>Familiares</span>
                        <span
                            class="badge rounded-pill clinic-tabular patient-toolbar-count bg-secondary-subtle text-body-emphasis"
                        >
                            {{ props.relativesCount }}
                        </span>
                    </Link>

                    <Link
                        id="patient-documents-link-btn"
                        :href="patientDocumentsIndex()"
                        class="patient-mobile-pill clinic-text-sm"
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

                    <button
                        type="button"
                        class="patient-mobile-pill clinic-text-sm"
                        @click="showUnavailableSectionAlert('Opiniones')"
                    >
                        <MessageSquare :size="15" aria-hidden="true" />
                        <span>Opiniones</span>
                    </button>

                    <button
                        type="button"
                        class="patient-mobile-pill clinic-text-sm"
                        @click="showUnavailableSectionAlert('Precios')"
                    >
                        <Tag :size="15" aria-hidden="true" />
                        <span>Precios</span>
                    </button>
                </nav>

                <button
                    v-if="canScrollPillsNext"
                    type="button"
                    class="patient-pills-nav-btn is-next"
                    aria-label="Desplazar opciones a la derecha"
                    @click="scrollPillsBy(200)"
                >
                    <ChevronRight :size="15" aria-hidden="true" />
                </button>
            </div>

            <!-- Alerta no bloqueante para secciones aún no disponibles -->
            <div
                v-if="unavailableAlertMessage"
                role="alert"
                class="alert alert-warning clinic-glass-surface border border-warning-subtle rounded-4 d-flex align-items-center justify-content-between gap-2 py-2 px-3 mb-0"
            >
                <div class="d-flex align-items-center gap-2 clinic-text-sm">
                    <Info
                        :size="16"
                        class="text-warning-emphasis flex-shrink-0"
                        aria-hidden="true"
                    />
                    <span>{{ unavailableAlertMessage }}</span>
                </div>
                <button
                    type="button"
                    class="btn btn-sm btn-link text-body-secondary p-1"
                    aria-label="Cerrar aviso"
                    @click="unavailableAlertMessage = null"
                >
                    <X :size="15" aria-hidden="true" />
                </button>
            </div>

            <!-- Búsqueda rápida en móvil (se despliega desde la lupa del Header o cuando hay consulta) -->
            <div
                v-if="mobileSearchOpen || patientSearchQuery"
                class="d-md-none position-relative"
            >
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

            <!-- LAYOUT PRINCIPAL DE ESCRITORIO: Columna Principal (9) + Promociones (3) -->
            <div class="row g-4 align-items-start">
                <div
                    class="col-12 col-xl-9 flex-column gap-4"
                    :class="
                        mobileSection === 'promotions'
                            ? 'd-none d-xl-flex'
                            : 'd-flex'
                    "
                >
                    <!-- SECCIÓN 1: AGENDAR NUEVA CITA (Banner compacto fiel al diseño) -->
                    <section
                        aria-labelledby="booking-section-title"
                        class="d-flex flex-column gap-2 gap-md-3"
                    >
                        <h2
                            id="booking-section-title"
                            class="clinic-text-section fw-semibold text-body mb-0"
                        >
                            Agendar Nueva Cita
                        </h2>

                        <div
                            class="patient-booking-banner rounded-4 p-3 p-lg-4"
                        >
                            <div
                                class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-lg-between gap-3"
                            >
                                <div class="d-flex flex-column gap-1">
                                    <h1
                                        class="clinic-text-page fw-bold text-white mb-0"
                                    >
                                        ¿Qué cita necesitas hoy?
                                    </h1>
                                    <p
                                        class="clinic-text-sm patient-banner-subtitle d-inline-flex align-items-center gap-2 mb-0"
                                    >
                                        <CalendarDays
                                            :size="15"
                                            aria-hidden="true"
                                        />
                                        <span>Reserva en pocos pasos</span>
                                    </p>
                                </div>

                                <div class="patient-booking-actions">
                                    <!-- Acción 1: Presencial -->
                                    <button
                                        v-if="
                                            canBookAppointment &&
                                            hasManagedRelatives
                                        "
                                        type="button"
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Agendar consulta presencial"
                                        @click="
                                            openBeneficiaryPicker('in_person')
                                        "
                                    >
                                        <Calendar
                                            :size="16"
                                            aria-hidden="true"
                                        />
                                        <span>Presencial</span>
                                    </button>
                                    <Link
                                        v-else-if="canBookAppointment"
                                        :href="
                                            newAppointmentIndex({
                                                query: {
                                                    appointment_type:
                                                        'in_person',
                                                },
                                            })
                                        "
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Agendar consulta presencial"
                                    >
                                        <Calendar
                                            :size="16"
                                            aria-hidden="true"
                                        />
                                        <span>Presencial</span>
                                    </Link>
                                    <button
                                        v-else
                                        type="button"
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Agendar consulta presencial"
                                        @click="openBookingSheet('presencial')"
                                    >
                                        <Calendar
                                            :size="16"
                                            aria-hidden="true"
                                        />
                                        <span>Presencial</span>
                                    </button>

                                    <!-- Acción 2: Videoconsulta -->
                                    <button
                                        v-if="
                                            canBookAppointment &&
                                            hasManagedRelatives
                                        "
                                        type="button"
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Reservar videoconsulta"
                                        @click="openBeneficiaryPicker('video')"
                                    >
                                        <Video :size="16" aria-hidden="true" />
                                        <span>Videoconsulta</span>
                                    </button>
                                    <Link
                                        v-else-if="canBookAppointment"
                                        :href="
                                            newAppointmentIndex({
                                                query: {
                                                    appointment_type: 'video',
                                                },
                                            })
                                        "
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Reservar videoconsulta"
                                    >
                                        <Video :size="16" aria-hidden="true" />
                                        <span>Videoconsulta</span>
                                    </Link>
                                    <button
                                        v-else
                                        type="button"
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Reservar videoconsulta"
                                        @click="openBookingSheet('video')"
                                    >
                                        <Video :size="16" aria-hidden="true" />
                                        <span>Videoconsulta</span>
                                    </button>

                                    <!-- Acción 3: Laboratorio -->
                                    <button
                                        v-if="
                                            canBookAppointment &&
                                            hasManagedRelatives
                                        "
                                        type="button"
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Solicitar orden de laboratorio"
                                        @click="
                                            openBeneficiaryPicker('laboratory')
                                        "
                                    >
                                        <FlaskConical
                                            :size="16"
                                            aria-hidden="true"
                                        />
                                        <span>Laboratorio</span>
                                    </button>
                                    <Link
                                        v-else-if="canBookAppointment"
                                        :href="
                                            newAppointmentIndex({
                                                query: {
                                                    appointment_type:
                                                        'laboratory',
                                                },
                                            })
                                        "
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Solicitar orden de laboratorio"
                                    >
                                        <FlaskConical
                                            :size="16"
                                            aria-hidden="true"
                                        />
                                        <span>Laboratorio</span>
                                    </Link>
                                    <button
                                        v-else
                                        type="button"
                                        class="btn patient-tile-cta fw-semibold"
                                        aria-label="Solicitar orden de laboratorio"
                                        @click="openBookingSheet('laboratorio')"
                                    >
                                        <FlaskConical
                                            :size="16"
                                            aria-hidden="true"
                                        />
                                        <span>Laboratorio</span>
                                    </button>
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

                    <!-- Barra compacta: Botón Finalizadas -->
                    <div
                        class="d-flex flex-wrap align-items-center gap-2"
                        role="group"
                        aria-label="Controles de citas"
                    >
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
                            <span>Finalizadas</span>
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
                    </div>
                </div>

                <!-- Cuadrícula de tarjetas de citas -->
                <div
                    v-if="filteredAppointments.length > 0"
                    class="patient-appts-grid"
                >
                    <PatientAppointmentCard
                        v-for="(appt, index) in filteredAppointments"
                        :key="appt.id"
                        :appointment="appt"
                        :rating-labels="RATING_LABELS"
                        :style="{ '--card-index': index }"
                        @open-detail="openDetailSheet"
                        @reschedule="openRescheduleSheet"
                        @cancel="openCancelDialog"
                        @quick-rate="setQuickRating"
                        @open-rating="openRatingSheet"
                    />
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
                            v-if="patientSearchQuery"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="clearSearch()"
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
                        <Link
                            v-else-if="canBookAppointment"
                            :href="
                                newAppointmentIndex({
                                    query: { appointment_type: 'in_person' },
                                })
                            "
                            class="btn btn-primary btn-sm"
                        >
                            Agendar nueva cita
                        </Link>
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

                <!-- COLUMNA DERECHA: PROMOCIONES Y DESTACADOS -->
                <aside
                    aria-labelledby="promotions-section-title"
                    class="col-12 col-xl-3 flex-column gap-3 patient-promos-rail"
                    :class="
                        mobileSection === 'promotions'
                            ? 'd-flex'
                            : 'd-none d-xl-flex'
                    "
                >
                    <div
                        class="d-flex align-items-center justify-content-between gap-2"
                    >
                        <h2
                            id="promotions-section-title"
                            class="clinic-text-section fw-semibold text-body mb-0"
                        >
                            Promociones y Destacados
                        </h2>

                        <button
                            type="button"
                            class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex d-xl-none align-items-center gap-1 clinic-text-sm fw-semibold text-primary"
                            @click="selectMobileHome"
                        >
                            <ArrowLeft :size="14" aria-hidden="true" />
                            <span>Inicio</span>
                        </button>
                    </div>

                    <div
                        v-if="props.promotions.length > 0"
                        class="patient-promos-grid"
                    >
                        <PatientPromotionCard
                            v-for="(promo, index) in props.promotions"
                            :key="promo.id"
                            :promotion="promo"
                            :style="{ '--card-index': index }"
                            @select="openPromotionSheet"
                        />
                    </div>

                    <div
                        v-else
                        class="card clinic-glass-surface clinic-border-dashed rounded-4 p-4 text-center"
                    >
                        <Tag
                            :size="24"
                            class="text-body-secondary mx-auto mb-2 opacity-75"
                            aria-hidden="true"
                        />
                        <p class="clinic-text-sm fw-semibold text-body mb-1">
                            Sin promociones activas
                        </p>
                        <p class="clinic-text-xs text-body-secondary mb-0">
                            Cuando existan campañas vigentes aparecerán aquí.
                        </p>
                    </div>
                </aside>
            </div>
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

                            <div
                                v-if="rescheduleOptionsLoading"
                                class="rounded-3 clinic-glass-subtle p-4 text-center clinic-text-sm text-body-secondary"
                            >
                                Consultando fechas reales con cupos disponibles...
                            </div>

                            <div
                                v-else-if="rescheduleDays.length === 0"
                                class="rounded-3 clinic-glass-subtle clinic-border-dashed p-4 text-center clinic-text-sm text-body-secondary"
                            >
                                No hay otros días disponibles próximamente en la agenda de este médico.
                            </div>

                            <div v-else class="row g-2">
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
                            :disabled="
                                !selectedRescheduleDay || rescheduleSubmitting
                            "
                            @click="confirmReschedule"
                        >
                            {{
                                rescheduleSubmitting
                                    ? 'Reprogramando...'
                                    : 'Confirmar nuevo día'
                            }}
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
                            <div
                                v-if="selectedForDetail?.code"
                                class="clinic-text-xs fw-semibold text-primary clinic-tabular"
                            >
                                Código {{ selectedForDetail.code }}
                            </div>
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
                            <div
                                v-if="selectedForDetail?.consultationReason"
                                class="clinic-text-xs text-body-secondary"
                            >
                                <span class="fw-medium text-body">Motivo:</span>
                                {{ selectedForDetail.consultationReason }}
                            </div>
                            <div
                                v-if="
                                    detailMode === 'location' &&
                                    selectedForDetail?.googleMapsUrl
                                "
                                class="pt-1"
                            >
                                <a
                                    :href="selectedForDetail.googleMapsUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex align-items-center gap-1 fw-semibold text-primary"
                                >
                                    <ExternalLink
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <span>Abrir en Google Maps</span>
                                </a>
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
                                v-else-if="
                                    selectedForRating.modality === 'laboratorio'
                                "
                                class="patient-provider-avatar patient-provider-avatar--lg patient-provider-avatar--lab"
                                aria-hidden="true"
                            >
                                <Building2 :size="20" />
                            </span>
                            <span
                                v-else
                                class="patient-provider-avatar patient-provider-avatar--lg patient-provider-avatar--doctor"
                                aria-hidden="true"
                            >
                                <Stethoscope :size="20" />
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

                <div>
                    <label
                        for="cancel-appointment-reason"
                        class="form-label clinic-text-xs fw-semibold text-body-secondary"
                    >
                        Motivo de cancelación (opcional)
                    </label>
                    <input
                        id="cancel-appointment-reason"
                        v-model="cancelReasonDraft"
                        type="text"
                        maxlength="255"
                        placeholder="Ej. Reprogramación personal o cambio de fecha"
                        class="form-control form-control-sm"
                    />
                </div>

                <DialogFooter class="d-flex justify-content-end gap-2 mt-2">
                    <DialogClose as-child>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="cancelSubmitting"
                        >
                            Mantener cita
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="cancelSubmitting"
                        @click="confirmCancelAppointment"
                    >
                        {{
                            cancelSubmitting
                                ? 'Cancelando...'
                                : 'Sí, cancelar cita'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- MODAL: Selección de beneficiario ("¿Para quién es esta cita?") -->
        <Dialog v-model:open="beneficiaryModalOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        class="clinic-text-title fw-semibold d-flex align-items-center gap-2"
                    >
                        <Users
                            :size="18"
                            class="text-primary"
                            aria-hidden="true"
                        />
                        <span>¿Para quién es esta cita?</span>
                    </DialogTitle>
                    <DialogDescription class="clinic-text-sm text-body-secondary">
                        Elige si la
                        <strong class="text-body">{{
                            PENDING_MODALITY_LABELS[pendingModalModality]
                        }}</strong>
                        es para ti, para un hijo menor o para un familiar con
                        gestión delegada activa.
                    </DialogDescription>
                </DialogHeader>

                <div class="d-flex flex-column gap-2 my-1">
                    <button
                        v-for="person in eligibleBeneficiaries"
                        :key="person.userId"
                        type="button"
                        class="btn text-start p-3 rounded-3 border d-flex align-items-center justify-content-between gap-3"
                        :class="
                            selectedBeneficiaryId === person.userId
                                ? 'border-primary bg-primary-subtle'
                                : 'border-secondary-subtle clinic-glass-subtle'
                        "
                        @click="selectedBeneficiaryId = person.userId"
                    >
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <span
                                class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                                style="width: 2.35rem; height: 2.35rem"
                                aria-hidden="true"
                            >
                                {{ person.initials }}
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="d-flex flex-wrap align-items-center gap-2"
                                >
                                    <span
                                        class="clinic-text-sm fw-semibold text-body text-truncate"
                                    >
                                        {{ person.fullName }}
                                    </span>
                                    <span
                                        class="badge rounded-pill clinic-text-xs"
                                        :class="
                                            person.isSelf
                                                ? 'bg-primary text-white'
                                                : person.isMinor
                                                  ? 'bg-info-subtle text-info-emphasis border border-info-subtle'
                                                  : 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle'
                                        "
                                    >
                                        {{
                                            person.isSelf
                                                ? 'Titular'
                                                : person.isMinor
                                                  ? 'Menor dependiente'
                                                  : person.relationshipLabel
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular mt-1"
                                >
                                    <span v-if="person.formattedDni">
                                        {{ person.formattedDni }} ·
                                    </span>
                                    <span v-if="person.age !== null">
                                        {{ person.age }} años ·
                                    </span>
                                    <span>
                                        {{ person.activeBookingsCount }} cita(s)
                                        activa(s)
                                    </span>
                                </div>
                                <div
                                    v-if="person.isPenalized"
                                    class="clinic-text-xs text-danger fw-medium mt-1 d-inline-flex align-items-center gap-1"
                                >
                                    <ShieldAlert :size="12" aria-hidden="true" />
                                    <span>
                                        Suspendido hasta
                                        {{ person.penaltyUntilFormatted }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <Check
                            v-if="selectedBeneficiaryId === person.userId"
                            :size="18"
                            class="text-primary flex-shrink-0"
                            aria-hidden="true"
                        />
                    </button>
                </div>

                <DialogFooter
                    class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2"
                >
                    <Link
                        :href="patientRelativesIndex()"
                        class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex align-items-center gap-1 clinic-text-xs fw-semibold"
                    >
                        <UserPlus :size="14" aria-hidden="true" />
                        <span>Registrar familiar o menor</span>
                    </Link>

                    <div class="d-flex gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="outline">
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            id="beneficiary-modal-continue-btn"
                            type="button"
                            :disabled="
                                !selectedBeneficiaryId ||
                                selectedBeneficiaryOption?.isPenalized
                            "
                            @click="proceedWithSelectedBeneficiary"
                        >
                            Continuar con la cita
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- PANEL LATERAL (Sheet): Detalle de Promoción / Oferta -->
        <Sheet v-model:open="promotionSheetOpen">
            <SheetContent side="right" class="p-0">
                <div
                    v-if="selectedPromotion"
                    class="d-flex flex-column h-100"
                >
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span
                                class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs fw-semibold"
                            >
                                {{ selectedPromotion.badgeLabel }}
                            </span>
                        </div>
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{ selectedPromotion.title }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ selectedPromotion.description }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-4 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            class="rounded-3 clinic-glass-subtle p-3 d-flex align-items-center gap-3"
                        >
                            <span
                                class="patient-promo-detail-icon"
                                aria-hidden="true"
                            >
                                <component
                                    :is="selectedPromotionIcon"
                                    :size="22"
                                />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-sm fw-semibold text-body"
                                >
                                    {{ selectedPromotion.title }}
                                </div>
                                <div
                                    v-if="
                                        selectedPromotion.startsAt ||
                                        selectedPromotion.endsAt
                                    "
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    Vigencia:
                                    {{
                                        selectedPromotion.startsAt ?? 'Activa'
                                    }}
                                    —
                                    {{
                                        selectedPromotion.endsAt ??
                                        'Hasta agotar cupos'
                                    }}
                                </div>
                                <div
                                    v-else
                                    class="clinic-text-xs text-body-secondary"
                                >
                                    Beneficio vigente para pacientes
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="selectedPromotion.terms"
                            class="rounded-3 border border-secondary-subtle clinic-glass-subtle p-3"
                        >
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary text-uppercase mb-2"
                            >
                                Condiciones y detalles
                            </div>
                            <RichTextContent
                                :content="selectedPromotion.terms"
                                compact
                                class="clinic-text-sm text-body mb-0"
                            />
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="promotionSheetOpen = false"
                        >
                            Cerrar
                        </Button>

                        <Link
                            v-if="canBookAppointment"
                            :href="
                                newAppointmentIndex({
                                    query: selectedPromotion.appointmentModality
                                        ? {
                                              appointment_type:
                                                  selectedPromotion.appointmentModality,
                                          }
                                        : {},
                                })
                            "
                            class="btn btn-primary fw-semibold"
                            @click="promotionSheetOpen = false"
                        >
                            {{ selectedPromotion.ctaLabel }}
                        </Link>
                        <Button
                            v-else
                            type="button"
                            @click="openBookingFromPromotion(selectedPromotion)"
                        >
                            {{ selectedPromotion.ctaLabel }}
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- Barra de navegación inferior fija en móvil -->
        <nav
            class="patient-mobile-bottom-nav clinic-glass-shell d-xl-none"
            aria-label="Navegación rápida de paciente"
        >
            <button
                type="button"
                class="patient-bottom-nav-item"
                :class="{ 'is-active': mobileSection === 'home' }"
                @click="selectMobileHome"
            >
                <Home :size="19" aria-hidden="true" />
                <span>Inicio</span>
            </button>

            <button
                type="button"
                class="patient-bottom-nav-item"
                @click="scrollToAppointments"
            >
                <CalendarDays :size="19" aria-hidden="true" />
                <span>Mis Citas</span>
            </button>

            <Link
                :href="patientDocumentsIndex()"
                class="patient-bottom-nav-item"
            >
                <FileText :size="19" aria-hidden="true" />
                <span>Documentos</span>
            </Link>

            <button
                type="button"
                class="patient-bottom-nav-item position-relative"
                :class="{ 'is-active': mobileSection === 'promotions' }"
                @click="selectMobilePromotions"
            >
                <Tag :size="19" aria-hidden="true" />
                <span>Promociones</span>
                <span
                    v-if="props.promotions.length > 0"
                    class="patient-bottom-nav-dot"
                    aria-hidden="true"
                />
            </button>

            <button
                type="button"
                class="patient-bottom-nav-item"
                @click="openMobileSidebar"
            >
                <Menu :size="19" aria-hidden="true" />
                <span>Menú</span>
            </button>
        </nav>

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
.patient-dashboard-page {
    padding-bottom: 5.5rem;
}

@media (min-width: 1200px) {
    .patient-dashboard-page {
        padding-bottom: 2rem;
    }
}

/* Barra superior horizontal de píldoras (siempre visible, carrusel en overflow) */
.patient-pills-carousel {
    position: relative;
    display: flex;
    align-items: center;
    gap: 0.4rem;
    min-width: 0;
}

.patient-mobile-pills {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    gap: 0.5rem;
    flex: 1 1 auto;
    min-width: 0;
    overflow-x: auto;
    padding-bottom: 0.15rem;
    scroll-behavior: smooth;
    scroll-snap-type: x proximity;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}

.patient-mobile-pills::-webkit-scrollbar {
    display: none;
}

.patient-pills-nav-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.9rem;
    height: 1.9rem;
    flex-shrink: 0;
    padding: 0;
    border-radius: 9999px;
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
    color: var(--bs-body-color);
    box-shadow: var(--clinic-shadow-2xs);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-pills-nav-btn:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.4);
    color: var(--bs-emphasis-color);
}

.patient-pills-nav-btn:active {
    transform: scale(0.95);
}

.patient-pills-nav-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-mobile-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    flex-shrink: 0;
    scroll-snap-align: start;
    white-space: nowrap;
    padding: 0.42rem 0.9rem;
    border-radius: 9999px;
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
    color: var(--bs-body-color);
    font-weight: 500;
    text-decoration: none;
    box-shadow: var(--clinic-shadow-2xs);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-mobile-pill:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.4);
    color: var(--bs-emphasis-color);
}

.patient-mobile-pill:active {
    transform: scale(0.98);
}

.patient-mobile-pill:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-mobile-pill.is-active {
    border-color: var(--clinic-banner-start);
    background-color: var(--clinic-banner-start);
    color: var(--clinic-primary-fg);
}

/* Columna derecha sticky en escritorio */
@media (min-width: 1200px) {
    .patient-promos-rail {
        position: sticky;
        top: calc(var(--clinic-header-height, 3.5rem) + 1rem);
    }
}

.patient-promo-detail-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

/* Barra inferior fija en móvil */
.patient-mobile-bottom-nav {
    position: fixed;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 1030;
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    align-items: center;
    gap: 0.25rem;
    padding: 0.45rem 0.5rem max(0.55rem, env(safe-area-inset-bottom));
    border-top: 1px solid var(--clinic-glass-shell-border);
    background-color: var(--clinic-glass-overlay-bg);
    backdrop-filter: blur(18px) saturate(140%);
    -webkit-backdrop-filter: blur(18px) saturate(140%);
}

.patient-bottom-nav-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.2rem;
    padding: 0.35rem 0.25rem;
    border: 0;
    border-radius: var(--bs-border-radius);
    background: transparent;
    color: var(--bs-secondary-color);
    font-size: 0.72rem;
    font-weight: 500;
    text-decoration: none;
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-bottom-nav-item:hover {
    color: var(--bs-body-color);
}

.patient-bottom-nav-item:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-bottom-nav-item.is-active {
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.patient-bottom-nav-dot {
    position: absolute;
    top: 0.3rem;
    right: calc(50% - 0.85rem);
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
}

/* Sección 1: Banner compacto verde teal profundo */
.patient-booking-banner {
    background: linear-gradient(
        135deg,
        var(--clinic-banner-start) 0%,
        var(--bs-primary-text-emphasis) 58%,
        var(--clinic-banner-end) 100%
    );
    border: 1px solid rgba(var(--bs-white-rgb), 0.14);
    box-shadow: var(--clinic-shadow-overlay);
    color: var(--bs-white);
}

.patient-banner-subtitle {
    color: rgba(var(--bs-white-rgb), 0.86);
}

.patient-booking-actions {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    align-items: stretch;
    gap: 0.5rem;
}

@media (min-width: 576px) {
    .patient-booking-actions {
        gap: 0.6rem;
    }
}

@media (min-width: 992px) {
    .patient-booking-actions {
        display: flex;
        flex-wrap: nowrap;
        align-items: center;
        gap: 0.65rem;
        flex-shrink: 0;
    }
}

.patient-tile-cta {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.325rem;
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 4rem;
    background-color: var(--bs-white);
    border: 1px solid rgba(var(--bs-white-rgb), 0.25);
    border-radius: var(--bs-border-radius-lg);
    color: var(--bs-primary-text-emphasis);
    font-size: clamp(0.71875rem, 2.9vw, 0.8125rem);
    line-height: 1.15;
    text-align: center;
    padding: 0.625rem 0.3rem;
    white-space: nowrap;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-tile-cta svg {
    flex-shrink: 0;
    width: 1.125rem;
    height: 1.125rem;
}

.patient-tile-cta span {
    display: block;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
}

@media (min-width: 576px) {
    .patient-tile-cta {
        flex-direction: row;
        gap: 0.45rem;
        min-height: 2.75rem;
        padding: 0.6rem 0.75rem;
        font-size: var(--clinic-text-sm);
    }

    .patient-tile-cta svg {
        width: 1rem;
        height: 1rem;
    }
}

@media (min-width: 992px) {
    .patient-tile-cta {
        width: auto;
        padding: 0.62rem 1.05rem;
    }
}

.patient-tile-cta:hover {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    transform: translateY(-1px);
}

.patient-tile-cta:active {
    transform: scale(0.98);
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
        rgba(13, 66, 58, 0.88) 0%,
        rgba(15, 76, 67, 0.82) 54%,
        rgba(14, 42, 52, 0.9) 100%
    );
    border-color: rgba(49, 196, 179, 0.28);
    backdrop-filter: blur(16px) saturate(135%);
    -webkit-backdrop-filter: blur(16px) saturate(135%);
    box-shadow:
        0 14px 36px rgba(0, 0, 0, 0.38),
        inset 0 1px 0 rgba(153, 239, 228, 0.14);
    color: var(--bs-body-color);
}

:global([data-bs-theme='dark']) .patient-banner-subtitle,
:global(.dark) .patient-banner-subtitle {
    color: var(--bs-primary-text-emphasis);
}

:global([data-bs-theme='dark']) .patient-tile-cta,
:global(.dark) .patient-tile-cta {
    background-color: var(--bs-body-color);
    border-color: transparent;
    color: var(--bs-body-bg);
    box-shadow: var(--clinic-shadow-overlay);
}

:global([data-bs-theme='dark']) .patient-tile-cta:hover,
:global(.dark) .patient-tile-cta:hover {
    background-color: var(--bs-white);
    color: var(--bs-body-bg);
}

:global([data-bs-theme='dark']) .patient-tile-cta:focus-visible,
:global(.dark) .patient-tile-cta:focus-visible {
    box-shadow: 0 0 0 3px rgba(49, 196, 179, 0.48);
}

@media (prefers-reduced-transparency: reduce) {
    .patient-mobile-bottom-nav {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }

    :global([data-bs-theme='dark']) .patient-booking-banner,
    :global(.dark) .patient-booking-banner {
        background: linear-gradient(
            135deg,
            var(--clinic-banner-start) 0%,
            var(--bs-primary-bg-subtle) 55%,
            var(--clinic-banner-end) 100%
        );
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

.patient-provider-avatar--doctor {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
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
    color: var(--bs-warning-text-emphasis);
}

.patient-star-btn.is-filled {
    color: var(--bs-warning);
}

:global([data-bs-theme='dark']) .patient-star-btn.is-filled,
:global(.dark) .patient-star-btn.is-filled {
    color: var(--bs-warning-text-emphasis);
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
    color: var(--clinic-primary-fg);
}

:global([data-bs-theme='dark']) .patient-reschedule-day-btn.is-selected,
:global(.dark) .patient-reschedule-day-btn.is-selected {
    color: var(--clinic-primary-fg);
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
    bottom: 5rem;
    left: 50%;
    z-index: 1080;
    transform: translateX(-50%);
    background-color: var(--bs-emphasis-color);
    color: var(--bs-body-bg);
    box-shadow: var(--clinic-shadow-overlay);
}

@media (min-width: 1200px) {
    .patient-toast {
        bottom: 1.5rem;
    }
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

.patient-appts-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    grid-auto-rows: 1fr;
    gap: 1rem;
}

@media (min-width: 768px) {
    .patient-appts-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 992px) {
    .patient-appts-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (min-width: 1400px) {
    .patient-appts-grid {
        gap: 1.25rem;
    }
}

.patient-promos-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    grid-auto-rows: 1fr;
    gap: 0.75rem;
}

@media (min-width: 768px) {
    .patient-promos-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 1rem;
    }
}

@media (min-width: 1200px) {
    .patient-promos-grid {
        grid-template-columns: minmax(0, 1fr);
        grid-auto-rows: auto;
        gap: 1rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .patient-mobile-pills {
        scroll-behavior: auto;
    }

    .patient-pills-nav-btn,
    .patient-mobile-pill,
    .patient-bottom-nav-item,
    .patient-tile-cta,
    .patient-toolbar-btn,
    .patient-star-btn,
    .clinic-toast-enter-active,
    .clinic-toast-leave-active {
        transition: none;
    }

    .patient-pills-nav-btn:active,
    .patient-mobile-pill:active,
    .patient-tile-cta:hover,
    .patient-tile-cta:active,
    .patient-toolbar-btn:active,
    .patient-star-btn:hover {
        transform: none;
    }
}
</style>
