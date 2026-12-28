<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    Building2,
    Calendar,
    CalendarCheck,
    CalendarPlus,
    CalendarSync,
    CheckCircle2,
    ClipboardCheck,
    ListOrdered,
    RefreshCw,
    RotateCcw,
    Search,
    Stethoscope,
    Ticket,
    UserCheck,
    X,
    XCircle,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AssistanceAppointmentCard from '@/components/assistance_dashboard/AssistanceAppointmentCard.vue';
import BookingDetailSheet from '@/components/assistance_dashboard/BookingDetailSheet.vue';
import CancelAppointmentModal from '@/components/assistance_dashboard/CancelAppointmentModal.vue';
import ConfirmTurnoModal from '@/components/assistance_dashboard/ConfirmTurnoModal.vue';
import RescheduleAppointmentModal from '@/components/assistance_dashboard/RescheduleAppointmentModal.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as assistanceDashboardIndexRoute } from '@/routes/assistance-dashboard';
import {
    arrivalOrder as arrivalOrderRoute,
    call as callPatientRoute,
    cancel as cancelBookingRoute,
    checkIn as checkInBookingRoute,
    confirm as confirmBookingRoute,
    defer as deferPatientRoute,
    preconsultation as preconsultationRoute,
    reschedule as rescheduleBookingRoute,
} from '@/routes/assistance-dashboard/bookings';
import { index as digitalQueueIndex } from '@/routes/digital-queue';
import { index as newAppointmentIndex } from '@/routes/new-appointment';
import type {
    AssistanceBookingItem,
    AssistanceFacilityContext,
    AssistanceKpis,
    AssistanceStageCounts,
    AssistanceStageKey,
} from '@/types/assistance_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Personal Asistencial',
                href: assistanceDashboardIndexRoute().url,
            },
        ],
    }),
});

const props = withDefaults(
    defineProps<{
        bookings?: AssistanceBookingItem[];
        kpis?: AssistanceKpis;
        stageCounts?: AssistanceStageCounts;
        activeStage?: AssistanceStageKey | null;
        selectedDate?: string;
        clinicToday?: string;
        facilityContext?: AssistanceFacilityContext;
    }>(),
    {
        bookings: () => [],
        kpis: () => ({
            pendingCheckins: 0,
            inWaitingOrPreconsultation: 0,
            inConsultation: 0,
            checkedInWithOrder: 0,
            checkedInTotal: 0,
            checkedInWithoutOrder: 0,
            confirmedTotal: 0,
            confirmedTodayCount: 0,
            rescheduledTodayCount: 0,
            cancelledTodayCount: 0,
            totalActiveDay: 0,
            availableRooms: 0,
            totalRooms: 0,
        }),
        stageCounts: () => ({
            pending_confirmation: 0,
            to_check: 0,
            preconsultation: 0,
            cancelled: 0,
            rescheduled: 0,
            in_consultation: 0,
            completed: 0,
        }),
        activeStage: null,
        selectedDate: '',
        clinicToday: '',
        facilityContext: () => ({
            healthCenterName: null,
            branchName: null,
        }),
    },
);

const STAGE_META: Record<
    AssistanceStageKey,
    { label: string; title: string; subtitle: string }
> = {
    pending_confirmation: {
        label: 'Por Confirmar',
        title: 'Pacientes por Confirmar',
        subtitle: 'Solicitudes pendientes de confirmación para la jornada',
    },
    to_check: {
        label: 'Confirmadas',
        title: 'Pacientes Confirmados',
        subtitle:
            'Recepción, verificación de llegada y derivación a preconsulta',
    },
    preconsultation: {
        label: 'En Preconsulta',
        title: 'Pacientes en Preconsulta',
        subtitle: 'Pacientes derivados a estación de enfermería y triaje',
    },
    cancelled: {
        label: 'Canceladas',
        title: 'Citas Canceladas',
        subtitle: 'Solicitudes canceladas con registro de motivo y auditoría',
    },
    rescheduled: {
        label: 'Reprogramadas',
        title: 'Citas Reprogramadas',
        subtitle: 'Solicitudes reubicadas en nueva fecha, sucursal u horario',
    },
    in_consultation: {
        label: 'En Consulta',
        title: 'Pacientes en Consulta',
        subtitle: 'Pacientes actualmente en atención médica en consultorio',
    },
    completed: {
        label: 'Finalizadas',
        title: 'Consultas Finalizadas',
        subtitle: 'Atenciones médicas completadas durante la jornada',
    },
};

const FILTER_META: Record<string, { title: string; subtitle: string }> = {
    pending_arrival: {
        title: 'Pacientes por Confirmar',
        subtitle: 'Solicitudes pendientes de confirmación para la jornada',
    },
    confirmed: {
        title: 'Pacientes Confirmados',
        subtitle: 'Citas confirmadas pendientes de chequeo de llegada',
    },
    checked_in: {
        title: 'Pacientes Admitidos',
        subtitle: 'Pacientes chequeados y listos para derivar a preconsulta',
    },
    in_triage: {
        title: 'Pacientes en Triaje',
        subtitle: 'Pacientes en valoración inicial de enfermería',
    },
    in_consultation: {
        title: 'Pacientes en Consulta',
        subtitle: 'Pacientes actualmente en atención médica en consultorio',
    },
    completed: {
        title: 'Consultas Finalizadas',
        subtitle: 'Atenciones médicas completadas durante la jornada',
    },
    cancelled: {
        title: 'Citas Canceladas',
        subtitle: 'Solicitudes canceladas con registro de motivo y auditoría',
    },
};

const facilitySubtitle = computed(() => {
    const parts = [
        props.facilityContext?.healthCenterName,
        props.facilityContext?.branchName,
    ].filter((value): value is string => Boolean(value && value.trim()));

    if (parts.length > 0) {
        return parts.join(' · ');
    }

    return 'Admisión Central y Recepción';
});

const page = usePage();
const isSuperuser = computed<boolean>(() =>
    Boolean(
        (page.props.auth as { isSuperuser?: boolean } | undefined)
            ?.isSuperuser,
    ),
);

const newAppointmentUrl = newAppointmentIndex().url;
const digitalQueueUrl = digitalQueueIndex().url;

const checkinFilter = ref<string>('all');
const checkinSearch = ref('');
const isRefreshing = ref(false);
const busyBookingIds = ref<number[]>([]);
const actionError = ref<string | null>(null);

const cancelModalOpen = ref(false);
const bookingToCancel = ref<AssistanceBookingItem | null>(null);
const cancelServerError = ref<string | null>(null);
const isCancelling = ref(false);

const rescheduleModalOpen = ref(false);
const bookingToReschedule = ref<AssistanceBookingItem | null>(null);
const rescheduleServerError = ref<string | null>(null);
const isRescheduling = ref(false);

const detailSheetOpen = ref(false);
const bookingToInspect = ref<AssistanceBookingItem | null>(null);
const detailSheetInitialTab = ref<'details' | 'audit'>('details');

const turnoModalOpen = ref(false);
const bookingForTurno = ref<AssistanceBookingItem | null>(null);
const pendingTurnoNumber = ref<number | null>(null);
const turnoServerError = ref<string | null>(null);
const isAssigningTurno = ref(false);

function notifyDigitalQueueChannel(
    bookingId: number,
    turno: number | null,
): void {
    if (typeof BroadcastChannel === 'undefined') {
        return;
    }

    try {
        const channel = new BroadcastChannel('medicalapp-digital-queue');
        channel.postMessage({
            type: 'patient-called',
            bookingId,
            turno,
            at: Date.now(),
        });
        channel.close();
    } catch {
        // Ignore broadcast errors in restricted contexts
    }
}

const toastTitle = ref('');
const toastMessage = ref('');
const toastTone = ref<'success' | 'error'>('success');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function showToast(
    title: string,
    message: string,
    tone: 'success' | 'error' = 'success',
): void {
    toastTitle.value = title;
    toastMessage.value = message;
    toastTone.value = tone;
    toastVisible.value = true;

    if (toastTimer) {
        clearTimeout(toastTimer);
    }

    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3500);
}

function dismissToast(): void {
    if (toastTimer) {
        clearTimeout(toastTimer);
        toastTimer = null;
    }

    toastVisible.value = false;
}

function firstErrorMessage(errors: Record<string, string>): string {
    const first = Object.values(errors)[0];

    return first || 'No se pudo completar la acción solicitada.';
}

function markBusy(id: number): void {
    if (!busyBookingIds.value.includes(id)) {
        busyBookingIds.value = [...busyBookingIds.value, id];
    }
}

function clearBusy(id: number): void {
    busyBookingIds.value = busyBookingIds.value.filter((item) => item !== id);
}

function isBookingBusy(id: number): boolean {
    return busyBookingIds.value.includes(id);
}

const activeStageLabel = computed(() =>
    props.activeStage ? STAGE_META[props.activeStage].label : null,
);

const queueHeadingTitle = computed(() => {
    if (props.activeStage) {
        return STAGE_META[props.activeStage].title;
    }

    if (checkinFilter.value !== 'all' && FILTER_META[checkinFilter.value]) {
        return FILTER_META[checkinFilter.value].title;
    }

    return 'Listado de Pacientes';
});

const queueHeadingSubtitle = computed(() => {
    if (props.activeStage) {
        return STAGE_META[props.activeStage].subtitle;
    }

    if (checkinFilter.value !== 'all' && FILTER_META[checkinFilter.value]) {
        return FILTER_META[checkinFilter.value].subtitle;
    }

    return 'Todos los pacientes programados para la jornada operativa';
});

const reloadOnlyKeys = [
    'bookings',
    'kpis',
    'stageCounts',
    'activeStage',
    'selectedDate',
    'clinicToday',
    'facilityContext',
];

function refreshDashboard(): void {
    if (isRefreshing.value) {
        return;
    }

    actionError.value = null;

    router.reload({
        only: reloadOnlyKeys,
        onStart: () => {
            isRefreshing.value = true;
        },
        onError: () => {
            actionError.value =
                'No se pudo sincronizar la cola de admisión. Intenta nuevamente.';
        },
        onFinish: () => {
            isRefreshing.value = false;
            if (!actionError.value) {
                showToast(
                    'Panel actualizado',
                    'Estado operativo de la cola de admisión sincronizado.',
                );
            }
        },
    });
}

function handleDateChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const nextDate = input.value;

    if (!nextDate) {
        return;
    }

    const query: Record<string, string> = { date: nextDate };
    if (props.activeStage) {
        query.stage = props.activeStage;
    }

    router.get(assistanceDashboardIndexRoute.url(undefined, { query }), undefined, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            isRefreshing.value = true;
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function clearStageFilter(): void {
    const query: Record<string, string> = {};
    if (props.selectedDate) {
        query.date = props.selectedDate;
    }

    router.get(assistanceDashboardIndexRoute.url(undefined, { query }), undefined, {
        preserveScroll: true,
        preserveState: true,
    });
}

function navigateToStage(stage: AssistanceStageKey): void {
    if (props.activeStage === stage) {
        clearStageFilter();

        return;
    }

    const query: Record<string, string> = { stage };
    if (props.selectedDate) {
        query.date = props.selectedDate;
    }

    router.get(assistanceDashboardIndexRoute.url(undefined, { query }), undefined, {
        preserveScroll: true,
        preserveState: true,
    });
}

function navigateToTodayStage(stage: AssistanceStageKey): void {
    const targetDate = props.clinicToday || props.selectedDate;

    if (
        props.activeStage === stage &&
        (!targetDate || props.selectedDate === targetDate)
    ) {
        clearStageFilter();

        return;
    }

    const query: Record<string, string> = { stage };
    if (targetDate) {
        query.date = targetDate;
    }

    router.get(assistanceDashboardIndexRoute.url(undefined, { query }), undefined, {
        preserveScroll: true,
        preserveState: true,
    });
}

const CONFIRMATION_KPI_STAGES = new Set<AssistanceStageKey>([
    'pending_confirmation',
    'rescheduled',
    'cancelled',
]);

const isConfirmationKpiView = computed<boolean>(
    () =>
        props.activeStage !== null &&
        CONFIRMATION_KPI_STAGES.has(props.activeStage),
);

const isConfirmedKpiView = computed<boolean>(
    () => props.activeStage === 'to_check',
);

const confirmedTodayCountSafe = computed(() =>
    Math.max(0, Number(props.kpis.confirmedTodayCount ?? 0) || 0),
);

const confirmedTodayCaption = computed(() => {
    if (confirmedTodayCountSafe.value <= 0) {
        return 'Sin confirmaciones registradas';
    }

    return confirmedTodayCountSafe.value === 1
        ? 'Cita confirmada en la jornada'
        : 'Citas confirmadas en la jornada';
});

const pendingConfirmationCountSafe = computed(() =>
    Math.max(0, Number(props.stageCounts?.pending_confirmation ?? 0) || 0),
);

const pendingConfirmationCaption = computed(() => {
    if (pendingConfirmationCountSafe.value <= 0) {
        return 'Sin solicitudes por confirmar';
    }

    return pendingConfirmationCountSafe.value === 1
        ? 'Solicitud pendiente de confirmación'
        : 'Solicitudes pendientes de confirmación';
});

const rescheduledCountSafe = computed(() =>
    Math.max(
        0,
        Number(
            props.kpis.rescheduledTodayCount ??
                props.stageCounts?.rescheduled ??
                0,
        ) || 0,
    ),
);

const rescheduledCaption = computed(() => {
    if (rescheduledCountSafe.value <= 0) {
        return 'Sin reprogramaciones hoy';
    }

    return rescheduledCountSafe.value === 1
        ? 'Cita reubicada en la jornada'
        : 'Citas reubicadas en la jornada';
});

const cancelledCountSafe = computed(() =>
    Math.max(
        0,
        Number(
            props.kpis.cancelledTodayCount ?? props.stageCounts?.cancelled ?? 0,
        ) || 0,
    ),
);

const cancelledCaption = computed(() => {
    if (cancelledCountSafe.value <= 0) {
        return 'Sin cancelaciones hoy';
    }

    return cancelledCountSafe.value === 1
        ? 'Cita cancelada en la jornada'
        : 'Citas canceladas en la jornada';
});

watch(
    () => props.activeStage,
    (stage) => {
        if (stage !== null) {
            checkinFilter.value = 'all';
        }
    },
);

const checkedInTotalSafe = computed(() =>
    Math.max(0, Number(props.kpis.checkedInTotal ?? 0) || 0),
);

const confirmedTotalSafe = computed(() =>
    Math.max(
        checkedInTotalSafe.value,
        Number(props.kpis.confirmedTotal ?? 0) || 0,
    ),
);

const toCheckStageCountSafe = computed(() =>
    Math.max(0, Number(props.stageCounts?.to_check ?? 0) || 0),
);

const preconsultationCountSafe = computed(() =>
    Math.max(0, Number(props.stageCounts?.preconsultation ?? 0) || 0),
);

const confirmedStageCaption = computed(() => {
    if (confirmedTotalSafe.value <= 0) {
        return 'Sin confirmadas hoy';
    }

    if (toCheckStageCountSafe.value <= 0) {
        return 'Todas ya en preconsulta o consulta';
    }

    return toCheckStageCountSafe.value === 1
        ? '1 cita en bandeja de recepción'
        : `${toCheckStageCountSafe.value} citas en bandeja de recepción`;
});

const attendeesCaption = computed(() => {
    if (confirmedTotalSafe.value <= 0) {
        return 'Sin confirmadas hoy';
    }

    if (pendingConfirmedCount.value === 0) {
        return '100% · Todos asistentes';
    }

    return `${checkedInPercent.value}% · ${pendingConfirmedCount.value} por llegar`;
});

const confirmedTurnoCaption = computed(() => {
    if (checkedInTotalSafe.value <= 0) {
        return 'Sin asistentes registrados';
    }

    if (checkedInWithoutOrderSafe.value === 0) {
        return 'Todos con turno';
    }

    return `${checkedInWithoutOrderSafe.value} sin turno`;
});

const inConsultationSafe = computed(() =>
    Math.max(
        0,
        Number(
            props.kpis.inConsultation ??
                props.stageCounts?.in_consultation ??
                0,
        ) || 0,
    ),
);

const inConsultationCaption = computed(() => {
    if (inConsultationSafe.value <= 0) {
        return 'Sin pacientes en consultorio';
    }

    return inConsultationSafe.value === 1
        ? 'Paciente en atención médica'
        : 'Pacientes en atención médica';
});

const checkedInWithOrderSafe = computed(() =>
    Math.max(0, Number(props.kpis.checkedInWithOrder ?? 0) || 0),
);

const checkedInWithoutOrderSafe = computed(() =>
    Math.max(
        0,
        Number(
            props.kpis.checkedInWithoutOrder ??
                Math.max(
                    0,
                    checkedInTotalSafe.value - checkedInWithOrderSafe.value,
                ),
        ) || 0,
    ),
);

const pendingConfirmedCount = computed(() =>
    Math.max(0, confirmedTotalSafe.value - checkedInTotalSafe.value),
);

const orderedCoveragePercent = computed(() => {
    if (checkedInTotalSafe.value <= 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.max(
            0,
            Math.round(
                (checkedInWithOrderSafe.value / checkedInTotalSafe.value) *
                    100,
            ),
        ),
    );
});

const orderedCoverageTone = computed<
    'success' | 'primary' | 'warning' | 'neutral'
>(() => {
    if (checkedInTotalSafe.value <= 0) {
        return 'neutral';
    }

    if (checkedInWithoutOrderSafe.value === 0) {
        return 'success';
    }

    return orderedCoveragePercent.value >= 50 ? 'primary' : 'warning';
});

const orderedCoverageCaption = computed(() => {
    if (checkedInTotalSafe.value <= 0) {
        return 'Sin pacientes chequeados';
    }

    if (checkedInWithoutOrderSafe.value === 0) {
        return 'Todos con turno';
    }

    return `${checkedInWithoutOrderSafe.value} sin turno`;
});

const checkedInPercent = computed(() => {
    if (confirmedTotalSafe.value <= 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.max(
            0,
            Math.round(
                (checkedInTotalSafe.value / confirmedTotalSafe.value) * 100,
            ),
        ),
    );
});

const checkedInTone = computed<
    'success' | 'primary' | 'warning' | 'neutral'
>(() => {
    if (confirmedTotalSafe.value <= 0) {
        return 'neutral';
    }

    if (pendingConfirmedCount.value === 0) {
        return 'success';
    }

    return checkedInPercent.value >= 50 ? 'primary' : 'warning';
});

const checkedInCaption = computed(() => {
    if (confirmedTotalSafe.value <= 0) {
        return 'Sin confirmados hoy';
    }

    if (pendingConfirmedCount.value === 0) {
        return '100% · Todos chequeados';
    }

    return `${checkedInPercent.value}% · ${pendingConfirmedCount.value} por chequear`;
});

const hasActiveCheckinFilters = computed(
    () =>
        checkinSearch.value.trim().length > 0 ||
        (!props.activeStage && checkinFilter.value !== 'all'),
);

function clearCheckinFilters(): void {
    checkinSearch.value = '';
    checkinFilter.value = 'all';
}

const filteredBookings = computed(() => {
    const query = checkinSearch.value.trim().toLowerCase();

    return props.bookings.filter((item) => {
        if (
            !props.activeStage &&
            checkinFilter.value !== 'all' &&
            item.statusBadge.category !== checkinFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        return (
            item.patientName.toLowerCase().includes(query) ||
            (item.patientFullName?.toLowerCase().includes(query) ?? false) ||
            item.documentId.toLowerCase().includes(query) ||
            item.specialtyName.toLowerCase().includes(query) ||
            item.doctorName.toLowerCase().includes(query) ||
            (item.doctorFullName?.toLowerCase().includes(query) ?? false) ||
            item.roomLabel.toLowerCase().includes(query)
        );
    });
});

function openConfirmTurnoModal(
    booking: AssistanceBookingItem,
    value: number,
): void {
    bookingForTurno.value = booking;
    pendingTurnoNumber.value = value;
    turnoServerError.value = null;
    turnoModalOpen.value = true;
}

function submitConfirmTurno(): void {
    if (!bookingForTurno.value || pendingTurnoNumber.value === null) {
        return;
    }

    const booking = bookingForTurno.value;
    const turno = pendingTurnoNumber.value;
    isAssigningTurno.value = true;
    turnoServerError.value = null;
    actionError.value = null;
    markBusy(booking.id);

    router.patch(
        arrivalOrderRoute.url({ booking: booking.id }),
        { arrival_order: turno },
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                turnoModalOpen.value = false;
                bookingForTurno.value = null;
                pendingTurnoNumber.value = null;
                showToast(
                    'Turno confirmado',
                    `${booking.patientName} quedó asignado definitivamente al Turno #${turno}.`,
                );
            },
            onError: (errors) => {
                const msg = firstErrorMessage(errors);
                turnoServerError.value = msg;
                showToast('Error al asignar turno', msg, 'error');
            },
            onFinish: () => {
                isAssigningTurno.value = false;
                clearBusy(booking.id);
            },
        },
    );
}

function handleToggleCheckIn(booking: AssistanceBookingItem): void {
    const nextState = !booking.isCheckedIn;
    actionError.value = null;
    markBusy(booking.id);

    router.patch(
        checkInBookingRoute.url({ booking: booking.id }),
        { checked_in: nextState },
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                showToast(
                    nextState ? 'Paciente chequeado' : 'Chequeo revertido',
                    nextState
                        ? `${booking.patientName} está listo para pasar a Preconsulta.`
                        : `${booking.patientName} volvió al estado Por Chequear.`,
                );
            },
            onError: (errors) => {
                const msg = firstErrorMessage(errors);
                actionError.value = msg;
                showToast('Error de chequeo', msg, 'error');
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function handleConfirmBooking(booking: AssistanceBookingItem): void {
    actionError.value = null;
    markBusy(booking.id);

    router.post(
        confirmBookingRoute.url({ booking: booking.id }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                showToast(
                    'Cita confirmada',
                    `Se confirmó la cita de ${booking.patientName}.`,
                );
            },
            onError: (errors) => {
                const msg = firstErrorMessage(errors);
                actionError.value = msg;
                showToast('No se pudo confirmar', msg, 'error');
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function handleSendToPreconsultation(booking: AssistanceBookingItem): void {
    actionError.value = null;
    markBusy(booking.id);

    router.post(
        preconsultationRoute.url({ booking: booking.id }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                showToast(
                    'Enviado a Preconsulta',
                    `${booking.patientName} transferido a la cola de Enfermería.`,
                );
            },
            onError: (errors) => {
                const msg = firstErrorMessage(errors);
                actionError.value = msg;
                showToast('No se pudo derivar', msg, 'error');
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function handleCallPatient(booking: AssistanceBookingItem): void {
    actionError.value = null;
    markBusy(booking.id);

    router.post(
        callPatientRoute.url({ booking: booking.id }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                notifyDigitalQueueChannel(booking.id, booking.arrivalOrder);
                showToast(
                    'Paciente llamado',
                    `Llamado registrado para ${booking.patientName} (Turno #${booking.arrivalOrder ?? '—'}).`,
                );
            },
            onError: (errors) => {
                const msg = firstErrorMessage(errors);
                actionError.value = msg;
                showToast('No se pudo llamar', msg, 'error');
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function handleMarkDeferred(booking: AssistanceBookingItem): void {
    actionError.value = null;
    markBusy(booking.id);

    router.post(
        deferPatientRoute.url({ booking: booking.id }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                showToast(
                    'Paciente rezagado',
                    `${booking.patientName} pasó al final de la cola.`,
                );
            },
            onError: (errors) => {
                const msg = firstErrorMessage(errors);
                actionError.value = msg;
                showToast('No se pudo rezagar', msg, 'error');
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function openDetailSheet(booking: AssistanceBookingItem): void {
    detailSheetInitialTab.value = 'details';
    bookingToInspect.value = booking;
    detailSheetOpen.value = true;
}

function openAuditSheet(booking: AssistanceBookingItem): void {
    if (!isSuperuser.value) {
        openDetailSheet(booking);

        return;
    }

    detailSheetInitialTab.value = 'audit';
    bookingToInspect.value = booking;
    detailSheetOpen.value = true;
}

function openCancelModal(booking: AssistanceBookingItem): void {
    bookingToCancel.value = booking;
    cancelServerError.value = null;
    cancelModalOpen.value = true;
}

function submitCancelBooking(reason: string): void {
    if (!bookingToCancel.value) {
        return;
    }

    const booking = bookingToCancel.value;
    isCancelling.value = true;
    cancelServerError.value = null;
    markBusy(booking.id);

    router.post(
        cancelBookingRoute.url({ booking: booking.id }),
        { reason },
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                cancelModalOpen.value = false;
                bookingToCancel.value = null;
                showToast(
                    'Cita cancelada',
                    `Cancelación registrada para ${booking.patientName}.`,
                );
            },
            onError: (errors) => {
                cancelServerError.value = firstErrorMessage(errors);
            },
            onFinish: () => {
                isCancelling.value = false;
                clearBusy(booking.id);
            },
        },
    );
}

function openRescheduleModal(booking: AssistanceBookingItem): void {
    bookingToReschedule.value = booking;
    rescheduleServerError.value = null;
    rescheduleModalOpen.value = true;
}

function submitRescheduleBooking(payload: {
    ambulatory_id: number;
    doctor_id: number;
    appointment_date: string;
}): void {
    if (!bookingToReschedule.value) {
        return;
    }

    const booking = bookingToReschedule.value;
    isRescheduling.value = true;
    rescheduleServerError.value = null;
    markBusy(booking.id);

    router.post(rescheduleBookingRoute.url({ booking: booking.id }), payload, {
        preserveScroll: true,
        preserveState: true,
        only: reloadOnlyKeys,
        onSuccess: () => {
            rescheduleModalOpen.value = false;
            bookingToReschedule.value = null;
            showToast(
                'Cita reprogramada',
                `Se reprogramó la cita de ${booking.patientName}.`,
            );
        },
        onError: (errors) => {
            rescheduleServerError.value = firstErrorMessage(errors);
        },
        onFinish: () => {
            isRescheduling.value = false;
            clearBusy(booking.id);
        },
    });
}
</script>

<template>
    <div class="crud-page clinic-overflow-x-clip assist-page">
        <Head title="Dashboard Personal Asistencial" />

        <!-- Cabecera de página -->
        <div class="assist-header">
            <div class="assist-header-titles">
                <Heading
                    variant="page"
                    title="Dashboard Personal Asistencial"
                    description="Gestión de citas médicas."
                />
                <p class="assist-facility-subtitle clinic-text-sm mb-0">
                    <Building2
                        :size="15"
                        class="assist-facility-icon"
                        aria-hidden="true"
                    />
                    <span>{{ facilitySubtitle }}</span>
                </p>
            </div>

            <div class="assist-header-actions">
                <div class="assist-date-wrap">
                    <label
                        for="assistance-date-picker"
                        class="visually-hidden"
                    >
                        Fecha operativa
                    </label>
                    <Calendar
                        :size="15"
                        class="assist-date-icon"
                        aria-hidden="true"
                    />
                    <input
                        id="assistance-date-picker"
                        type="date"
                        class="form-control assist-date-input clinic-tabular"
                        :value="selectedDate"
                        :disabled="isRefreshing"
                        @change="handleDateChange"
                    />
                </div>

                <Button
                    type="button"
                    variant="outline"
                    class="assist-touch-btn"
                    :disabled="isRefreshing"
                    :aria-busy="isRefreshing"
                    @click="refreshDashboard"
                >
                    <RefreshCw
                        :size="16"
                        class="assist-btn-icon"
                        :class="{ 'assist-spin': isRefreshing }"
                        aria-hidden="true"
                    />
                    <span>Actualizar</span>
                </Button>

                <Button variant="outline" class="assist-touch-btn" as-child>
                    <Link :href="newAppointmentUrl">
                        <CalendarPlus
                            :size="16"
                            class="assist-btn-icon assist-icon-primary"
                            aria-hidden="true"
                        />
                        <span>Nueva cita</span>
                    </Link>
                </Button>

                <Button class="assist-touch-btn" as-child>
                    <Link :href="digitalQueueUrl">
                        <Ticket
                            :size="16"
                            class="assist-btn-icon"
                            aria-hidden="true"
                        />
                        <span>Abrir turnero</span>
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Grilla de KPIs operativos (4 tarjetas de confirmación, 4 de confirmadas o 4 clínicas) -->
        <section
            :aria-label="
                isConfirmationKpiView
                    ? 'Resumen de confirmación y estado de citas'
                    : isConfirmedKpiView
                      ? 'Resumen de citas confirmadas y asistencia'
                      : 'Resumen operativo de admisión'
            "
            :aria-busy="isRefreshing"
            class="assist-kpi-grid"
        >
            <template v-if="isRefreshing">
                <div
                    v-for="idx in 4"
                    :key="`kpi-skel-${idx}`"
                    class="app-surface-card assist-kpi-card"
                    aria-hidden="true"
                >
                    <div class="assist-kpi-content">
                        <span class="clinic-skeleton assist-skel-kpi"></span>
                        <span class="clinic-skeleton assist-skel-label"></span>
                        <span
                            class="clinic-skeleton assist-skel-kpi-caption"
                        ></span>
                    </div>
                    <span
                        class="clinic-skeleton assist-skel-kpi-bg"
                        aria-hidden="true"
                    ></span>
                </div>
            </template>
            <template v-else-if="isConfirmationKpiView">
                <!-- KPI 1: Por Confirmar -->
                <button
                    type="button"
                    class="app-surface-card assist-kpi-card assist-kpi-card--interactive"
                    :class="{
                        'is-active': activeStage === 'pending_confirmation',
                    }"
                    :aria-pressed="activeStage === 'pending_confirmation'"
                    @click="navigateToStage('pending_confirmation')"
                >
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-warning': pendingConfirmationCountSafe > 0,
                            }"
                        >
                            {{ pendingConfirmationCountSafe }}
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Por Confirmar
                        </span>
                        <p class="assist-kpi-caption clinic-text-xs mb-0">
                            {{ pendingConfirmationCaption }}
                        </p>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="
                            pendingConfirmationCountSafe > 0
                                ? 'is-warning'
                                : 'is-neutral'
                        "
                        aria-hidden="true"
                    >
                        <CalendarCheck :size="68" :stroke-width="1.5" />
                    </span>
                </button>

                <!-- KPI 2: Confirmadas hoy (informativa por confirmed_at del día actual) -->
                <article class="app-surface-card assist-kpi-card">
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-success': confirmedTodayCountSafe > 0,
                            }"
                        >
                            {{ confirmedTodayCountSafe }}
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Confirmadas hoy
                        </span>
                        <p class="assist-kpi-caption clinic-text-xs mb-0">
                            {{ confirmedTodayCaption }}
                        </p>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="
                            confirmedTodayCountSafe > 0
                                ? 'is-success'
                                : 'is-neutral'
                        "
                        aria-hidden="true"
                    >
                        <CheckCircle2 :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <!-- KPI 3: Reprogramadas hoy -->
                <button
                    type="button"
                    class="app-surface-card assist-kpi-card assist-kpi-card--interactive"
                    :class="{
                        'is-active': activeStage === 'rescheduled',
                    }"
                    :aria-pressed="activeStage === 'rescheduled'"
                    @click="navigateToTodayStage('rescheduled')"
                >
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-primary': rescheduledCountSafe > 0,
                            }"
                        >
                            {{ rescheduledCountSafe }}
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Reprogramadas hoy
                        </span>
                        <p class="assist-kpi-caption clinic-text-xs mb-0">
                            {{ rescheduledCaption }}
                        </p>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="
                            rescheduledCountSafe > 0
                                ? 'is-primary'
                                : 'is-neutral'
                        "
                        aria-hidden="true"
                    >
                        <CalendarSync :size="68" :stroke-width="1.5" />
                    </span>
                </button>

                <!-- KPI 4: Canceladas hoy -->
                <button
                    type="button"
                    class="app-surface-card assist-kpi-card assist-kpi-card--interactive"
                    :class="{
                        'is-active': activeStage === 'cancelled',
                    }"
                    :aria-pressed="activeStage === 'cancelled'"
                    @click="navigateToTodayStage('cancelled')"
                >
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-danger': cancelledCountSafe > 0,
                            }"
                        >
                            {{ cancelledCountSafe }}
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Canceladas hoy
                        </span>
                        <p class="assist-kpi-caption clinic-text-xs mb-0">
                            {{ cancelledCaption }}
                        </p>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="
                            cancelledCountSafe > 0
                                ? 'is-danger'
                                : 'is-neutral'
                        "
                        aria-hidden="true"
                    >
                        <XCircle :size="68" :stroke-width="1.5" />
                    </span>
                </button>
            </template>
            <template v-else-if="isConfirmedKpiView">
                <!-- KPI 1: Confirmadas -->
                <button
                    type="button"
                    class="app-surface-card assist-kpi-card assist-kpi-card--interactive"
                    :class="{
                        'is-active': activeStage === 'to_check',
                    }"
                    :aria-pressed="activeStage === 'to_check'"
                    @click="navigateToStage('to_check')"
                >
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-primary': confirmedTotalSafe > 0,
                            }"
                        >
                            {{ confirmedTotalSafe }}
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Confirmadas
                        </span>
                        <p class="assist-kpi-caption clinic-text-xs mb-0">
                            {{ confirmedStageCaption }}
                        </p>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="
                            confirmedTotalSafe > 0
                                ? 'is-primary'
                                : 'is-neutral'
                        "
                        aria-hidden="true"
                    >
                        <CheckCircle2 :size="68" :stroke-width="1.5" />
                    </span>
                </button>

                <!-- KPI 2: Asistentes / Confirmadas -->
                <article class="app-surface-card assist-kpi-card">
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-primary': pendingConfirmedCount > 0,
                            }"
                        >
                            <span>{{ checkedInTotalSafe }}</span>
                            <span class="assist-kpi-denom">
                                /{{ confirmedTotalSafe }}
                            </span>
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Asistentes
                        </span>
                        <div class="assist-kpi-meter-wrap">
                            <div
                                class="assist-kpi-meter"
                                role="progressbar"
                                aria-label="Pacientes asistentes sobre citas confirmadas"
                                :aria-valuenow="checkedInTotalSafe"
                                aria-valuemin="0"
                                :aria-valuemax="confirmedTotalSafe"
                            >
                                <div
                                    class="assist-kpi-meter-fill"
                                    :class="`is-${checkedInTone}`"
                                    :style="{
                                        transform: `scaleX(${checkedInPercent / 100})`,
                                    }"
                                ></div>
                            </div>
                            <span
                                class="assist-kpi-caption clinic-text-xs clinic-tabular"
                            >
                                {{ attendeesCaption }}
                            </span>
                        </div>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="`is-${checkedInTone}`"
                        aria-hidden="true"
                    >
                        <UserCheck :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <!-- KPI 3: Con turno / Asistentes -->
                <article class="app-surface-card assist-kpi-card">
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            <span>{{ checkedInWithOrderSafe }}</span>
                            <span class="assist-kpi-denom">
                                /{{ checkedInTotalSafe }}
                            </span>
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Con turno
                        </span>
                        <div class="assist-kpi-meter-wrap">
                            <div
                                class="assist-kpi-meter"
                                role="progressbar"
                                aria-label="Pacientes asistentes con turno asignado"
                                :aria-valuenow="checkedInWithOrderSafe"
                                aria-valuemin="0"
                                :aria-valuemax="checkedInTotalSafe"
                            >
                                <div
                                    class="assist-kpi-meter-fill"
                                    :class="`is-${orderedCoverageTone}`"
                                    :style="{
                                        transform: `scaleX(${orderedCoveragePercent / 100})`,
                                    }"
                                ></div>
                            </div>
                            <span
                                class="assist-kpi-caption clinic-text-xs clinic-tabular"
                            >
                                {{ confirmedTurnoCaption }}
                            </span>
                        </div>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="`is-${orderedCoverageTone}`"
                        aria-hidden="true"
                    >
                        <ListOrdered :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <!-- KPI 4: En Preconsulta -->
                <button
                    type="button"
                    class="app-surface-card assist-kpi-card assist-kpi-card--interactive"
                    :class="{
                        'is-active': activeStage === 'preconsultation',
                    }"
                    :aria-pressed="activeStage === 'preconsultation'"
                    @click="navigateToStage('preconsultation')"
                >
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-primary': preconsultationCountSafe > 0,
                            }"
                        >
                            {{ preconsultationCountSafe }}
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            En Preconsulta
                        </span>
                        <p class="assist-kpi-caption clinic-text-xs mb-0">
                            En valoración de Enfermería
                        </p>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="
                            preconsultationCountSafe > 0
                                ? 'is-primary'
                                : 'is-neutral'
                        "
                        aria-hidden="true"
                    >
                        <svg
                            class="assist-nurse-icon"
                            width="68"
                            height="68"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.5"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M7.5 8.5 8.5 4.2A1.2 1.2 0 0 1 9.65 3.25h4.7a1.2 1.2 0 0 1 1.15.95l1 4.3Z" />
                            <path d="M12 4.75v2.3" />
                            <path d="M10.85 5.9h2.3" />
                            <path d="M8.5 8.5a3.5 3.8 0 0 0 7 0" />
                            <path d="M4.5 20.5V19a4.5 4.5 0 0 1 4.5-4.5h6a4.5 4.5 0 0 1 4.5 4.5v1.5" />
                            <path d="m9.5 14.5 2.5 3 2.5-3" />
                        </svg>
                    </span>
                </button>
            </template>
            <template v-else>
                <!-- KPI 1: Chequeados (chequeados vs confirmados, acceso directo a Confirmadas) -->
                <button
                    type="button"
                    class="app-surface-card assist-kpi-card assist-kpi-card--interactive"
                    :class="{
                        'is-active': activeStage === 'to_check',
                    }"
                    :aria-pressed="activeStage === 'to_check'"
                    @click="navigateToStage('to_check')"
                >
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-primary': pendingConfirmedCount > 0,
                            }"
                        >
                            <span>{{ checkedInTotalSafe }}</span>
                            <span class="assist-kpi-denom">
                                /{{ confirmedTotalSafe }}
                            </span>
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Chequeados
                        </span>
                        <div class="assist-kpi-meter-wrap">
                            <div
                                class="assist-kpi-meter"
                                role="progressbar"
                                aria-label="Pacientes confirmados chequeados"
                                :aria-valuenow="checkedInTotalSafe"
                                aria-valuemin="0"
                                :aria-valuemax="confirmedTotalSafe"
                            >
                                <div
                                    class="assist-kpi-meter-fill"
                                    :class="`is-${checkedInTone}`"
                                    :style="{
                                        transform: `scaleX(${checkedInPercent / 100})`,
                                    }"
                                ></div>
                            </div>
                            <span
                                class="assist-kpi-caption clinic-text-xs clinic-tabular"
                            >
                                {{ checkedInCaption }}
                            </span>
                        </div>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="`is-${checkedInTone}`"
                        aria-hidden="true"
                    >
                        <ClipboardCheck :size="68" :stroke-width="1.5" />
                    </span>
                </button>

                <!-- KPI 3: Con Turno (chequeados con turno vs sin turno) -->
                <article class="app-surface-card assist-kpi-card">
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            <span>{{ kpis.checkedInWithOrder }}</span>
                            <span class="assist-kpi-denom">
                                /{{ kpis.checkedInTotal }}
                            </span>
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            Con Turno
                        </span>
                        <div class="assist-kpi-meter-wrap">
                            <div
                                class="assist-kpi-meter"
                                role="progressbar"
                                aria-label="Pacientes chequeados con turno asignado"
                                :aria-valuenow="kpis.checkedInWithOrder"
                                aria-valuemin="0"
                                :aria-valuemax="kpis.checkedInTotal"
                            >
                                <div
                                    class="assist-kpi-meter-fill"
                                    :class="`is-${orderedCoverageTone}`"
                                    :style="{
                                        transform: `scaleX(${orderedCoveragePercent / 100})`,
                                    }"
                                ></div>
                            </div>
                            <span
                                class="assist-kpi-caption clinic-text-xs clinic-tabular"
                            >
                                {{ orderedCoverageCaption }}
                            </span>
                        </div>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="`is-${orderedCoverageTone}`"
                        aria-hidden="true"
                    >
                        <ListOrdered :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <!-- KPI 4: En Preconsulta (acceso directo a En Preconsulta) -->
                <button
                    type="button"
                    class="app-surface-card assist-kpi-card assist-kpi-card--interactive"
                    :class="{
                        'is-active': activeStage === 'preconsultation',
                    }"
                    :aria-pressed="activeStage === 'preconsultation'"
                    @click="navigateToStage('preconsultation')"
                >
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ preconsultationCountSafe }}
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            En Preconsulta
                        </span>
                        <p class="assist-kpi-caption clinic-text-xs mb-0">
                            En valoración de Enfermería
                        </p>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="
                            preconsultationCountSafe > 0
                                ? 'is-primary'
                                : 'is-neutral'
                        "
                        aria-hidden="true"
                    >
                        <svg
                            class="assist-nurse-icon"
                            width="68"
                            height="68"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.5"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M7.5 8.5 8.5 4.2A1.2 1.2 0 0 1 9.65 3.25h4.7a1.2 1.2 0 0 1 1.15.95l1 4.3Z" />
                            <path d="M12 4.75v2.3" />
                            <path d="M10.85 5.9h2.3" />
                            <path d="M8.5 8.5a3.5 3.8 0 0 0 7 0" />
                            <path d="M4.5 20.5V19a4.5 4.5 0 0 1 4.5-4.5h6a4.5 4.5 0 0 1 4.5 4.5v1.5" />
                            <path d="m9.5 14.5 2.5 3 2.5-3" />
                        </svg>
                    </span>
                </button>

                <!-- KPI 4: En consulta (acceso directo a En Consulta) -->
                <button
                    type="button"
                    class="app-surface-card assist-kpi-card assist-kpi-card--interactive"
                    :class="{
                        'is-active': activeStage === 'in_consultation',
                    }"
                    :aria-pressed="activeStage === 'in_consultation'"
                    @click="navigateToStage('in_consultation')"
                >
                    <div class="assist-kpi-content">
                        <span
                            class="assist-kpi-metric clinic-text-hero clinic-tabular"
                            :class="{
                                'is-primary': inConsultationSafe > 0,
                            }"
                        >
                            {{ inConsultationSafe }}
                        </span>
                        <span class="assist-kpi-label clinic-text-base">
                            En consulta
                        </span>
                        <p class="assist-kpi-caption clinic-text-xs mb-0">
                            {{ inConsultationCaption }}
                        </p>
                    </div>

                    <span
                        class="assist-kpi-bg-icon"
                        :class="
                            inConsultationSafe > 0
                                ? 'is-primary'
                                : 'is-neutral'
                        "
                        aria-hidden="true"
                    >
                        <Stethoscope :size="68" :stroke-width="1.5" />
                    </span>
                </button>
            </template>
        </section>

        <!-- Error contextual global de acción -->
        <Transition name="assist-toast">
            <div
                v-if="actionError"
                role="alert"
                class="assist-error-banner clinic-text-sm"
            >
                <AlertCircle :size="16" aria-hidden="true" />
                <span class="assist-flex-1">{{ actionError }}</span>
                <button
                    type="button"
                    class="assist-toast-close"
                    aria-label="Descartar error"
                    @click="actionError = null"
                >
                    <X :size="15" aria-hidden="true" />
                </button>
            </div>
        </Transition>

        <!-- Cola de Admisión y Check-in a ancho completo -->
        <section
            aria-labelledby="assist-checkins-heading"
            :aria-busy="isRefreshing"
            class="app-surface-card assist-card"
        >
            <div class="assist-card-header assist-card-header--toolbar">
                <div class="assist-card-heading">
                    <UserCheck
                        :size="18"
                        class="assist-section-icon"
                        aria-hidden="true"
                    />
                    <div class="assist-min-w-0">
                        <div class="assist-heading-line">
                            <h2
                                id="assist-checkins-heading"
                                class="assist-card-title clinic-text-title mb-0"
                            >
                                {{ queueHeadingTitle }}
                            </h2>
                            <span class="assist-count-pill clinic-tabular">
                                {{ filteredBookings.length }}/{{
                                    bookings.length
                                }}
                            </span>
                            <button
                                v-if="activeStageLabel"
                                type="button"
                                class="assist-stage-chip clinic-text-xs"
                                @click="clearStageFilter"
                            >
                                <span>{{ activeStageLabel }}</span>
                                <X :size="12" aria-hidden="true" />
                            </button>
                        </div>
                        <p class="assist-card-subtitle clinic-text-xs mb-0">
                            {{ queueHeadingSubtitle }}
                        </p>
                    </div>
                </div>

                <div class="assist-filter-toolbar">
                    <div class="assist-search-wrap">
                        <label
                            for="assistance-checkin-search"
                            class="visually-hidden"
                        >
                            Buscar paciente en admisión
                        </label>
                        <Search
                            :size="15"
                            class="assist-search-icon"
                            aria-hidden="true"
                        />
                        <input
                            id="assistance-checkin-search"
                            v-model="checkinSearch"
                            name="assistance_checkin_search"
                            type="search"
                            placeholder="Buscar paciente..."
                            aria-label="Buscar paciente en admisión"
                            class="form-control assist-search-input"
                            :class="{
                                'has-clear': checkinSearch.trim().length > 0,
                            }"
                            :disabled="isRefreshing"
                        />
                        <button
                            v-if="checkinSearch.trim().length > 0"
                            type="button"
                            class="assist-search-clear"
                            aria-label="Limpiar búsqueda"
                            :disabled="isRefreshing"
                            @click="checkinSearch = ''"
                        >
                            <X :size="14" aria-hidden="true" />
                        </button>
                    </div>

                    <div v-if="!activeStage" class="assist-select-wrap">
                        <label
                            for="assistance-checkin-filter"
                            class="visually-hidden"
                        >
                            Filtrar admisiones por estado
                        </label>
                        <select
                            id="assistance-checkin-filter"
                            v-model="checkinFilter"
                            aria-label="Filtrar admisiones por estado"
                            class="form-select assist-filter-select"
                            :disabled="isRefreshing"
                        >
                            <option value="all">Todos</option>
                            <option value="pending_arrival">
                                Por confirmar
                            </option>
                            <option value="confirmed">Confirmadas</option>
                            <option value="checked_in">Admitidos</option>
                            <option value="in_triage">En triaje</option>
                            <option value="in_consultation">
                                En consulta
                            </option>
                            <option value="completed">Finalizadas</option>
                            <option value="cancelled">Canceladas</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="assist-cards-container">
                <div
                    v-if="isRefreshing"
                    class="assist-cards-grid"
                    aria-hidden="true"
                >
                    <div
                        v-for="idx in 6"
                        :key="`chk-skel-${idx}`"
                        class="assist-card-skeleton"
                    >
                        <div class="assist-skel-row">
                            <span
                                class="clinic-skeleton assist-skel-time"
                            ></span>
                            <span
                                class="clinic-skeleton assist-skel-pill"
                            ></span>
                        </div>
                        <div class="assist-skel-patient">
                            <span
                                class="clinic-skeleton assist-skel-avatar"
                            ></span>
                            <div class="assist-skel-patient-lines">
                                <span
                                    class="clinic-skeleton assist-skel-title"
                                ></span>
                                <span
                                    class="clinic-skeleton assist-skel-short"
                                ></span>
                            </div>
                        </div>
                        <span class="clinic-skeleton assist-skel-line"></span>
                        <div class="assist-skel-row assist-skel-footer">
                            <span
                                class="clinic-skeleton assist-skel-btn"
                            ></span>
                            <span
                                class="clinic-skeleton assist-skel-btn-primary"
                            ></span>
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="filteredBookings.length === 0"
                    class="assist-empty-state"
                >
                    <span class="assist-empty-icon" aria-hidden="true">
                        <UserCheck :size="20" />
                    </span>
                    <p class="assist-empty-title clinic-text-sm mb-0">
                        No hay pacientes en admisión con los criterios
                        seleccionados.
                    </p>
                    <p class="assist-empty-desc clinic-text-xs mb-0">
                        Ajusta la búsqueda, la etapa o la fecha para volver a
                        ver la cola operativa.
                    </p>
                    <div class="assist-empty-actions">
                        <button
                            v-if="hasActiveCheckinFilters"
                            type="button"
                            class="btn btn-outline-secondary btn-sm assist-touch-btn"
                            @click="clearCheckinFilters"
                        >
                            <RotateCcw :size="14" aria-hidden="true" />
                            <span>Limpiar filtros</span>
                        </button>
                        <button
                            v-if="activeStageLabel"
                            type="button"
                            class="btn btn-outline-primary btn-sm assist-touch-btn"
                            @click="clearStageFilter"
                        >
                            Ver todas las etapas
                        </button>
                    </div>
                </div>

                <TransitionGroup
                    v-else
                    name="assist-cards"
                    tag="div"
                    class="assist-cards-grid"
                >
                    <AssistanceAppointmentCard
                        v-for="item in filteredBookings"
                        :key="item.id"
                        :booking="item"
                        :is-busy="isBookingBusy(item.id)"
                        :can-view-audit="isSuperuser"
                        :active-stage="activeStage"
                        @request-assign-turno="openConfirmTurnoModal"
                        @toggle-check-in="handleToggleCheckIn"
                        @view-details="openDetailSheet"
                        @view-audit="openAuditSheet"
                        @call-patient="handleCallPatient"
                        @mark-deferred="handleMarkDeferred"
                        @confirm="handleConfirmBooking"
                        @reschedule="openRescheduleModal"
                        @cancel="openCancelModal"
                        @send-preconsultation="handleSendToPreconsultation"
                    />
                </TransitionGroup>
            </div>
        </section>

        <!-- Modales de acción -->
        <ConfirmTurnoModal
            v-model:open="turnoModalOpen"
            :booking="bookingForTurno"
            :turno-number="pendingTurnoNumber"
            :is-submitting="isAssigningTurno"
            :server-error="turnoServerError"
            @confirm="submitConfirmTurno"
        />

        <CancelAppointmentModal
            v-model:open="cancelModalOpen"
            :booking="bookingToCancel"
            :is-submitting="isCancelling"
            :server-error="cancelServerError"
            @submit="submitCancelBooking"
        />

        <RescheduleAppointmentModal
            v-model:open="rescheduleModalOpen"
            :booking="bookingToReschedule"
            :is-submitting="isRescheduling"
            :server-error="rescheduleServerError"
            @submit="submitRescheduleBooking"
        />

        <BookingDetailSheet
            v-model:open="detailSheetOpen"
            :booking="bookingToInspect"
            :initial-tab="detailSheetInitialTab"
            :can-view-audit="isSuperuser"
        />

        <!-- Toast flotante accesible -->
        <Transition name="assist-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                aria-atomic="true"
                class="clinic-glass-overlay assist-toast"
            >
                <span
                    class="assist-toast-icon"
                    :class="{ 'is-error': toastTone === 'error' }"
                    aria-hidden="true"
                >
                    <AlertCircle v-if="toastTone === 'error'" :size="17" />
                    <CheckCircle2 v-else :size="17" />
                </span>
                <div class="assist-min-w-0 assist-flex-1">
                    <p class="assist-toast-title clinic-text-sm mb-0">
                        {{ toastTitle }}
                    </p>
                    <p class="assist-toast-message clinic-text-xs mb-0">
                        {{ toastMessage }}
                    </p>
                </div>
                <button
                    type="button"
                    class="assist-toast-close"
                    aria-label="Cerrar notificación"
                    @click="dismissToast"
                >
                    <X :size="15" aria-hidden="true" />
                </button>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.assist-page {
    padding-bottom: 1.75rem;
}

.assist-min-w-0 {
    min-width: 0;
}

.assist-flex-1 {
    flex: 1 1 0%;
}

/* Header */
.assist-header {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

@media (min-width: 992px) {
    .assist-header {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
}

.assist-header-titles {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.35rem;
}

.assist-facility-subtitle {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-weight: 500;
    color: var(--bs-secondary-color);
    overflow-wrap: anywhere;
}

.assist-facility-icon {
    flex-shrink: 0;
    color: var(--bs-primary-text-emphasis);
}

.assist-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.assist-date-wrap {
    position: relative;
    display: flex;
    align-items: center;
}

.assist-date-icon {
    position: absolute;
    left: 0.65rem;
    z-index: 2;
    pointer-events: none;
    color: var(--bs-secondary-color);
}

.assist-date-input {
    min-height: 2.5rem;
    padding-left: 2.1rem;
    font-size: var(--clinic-text-sm);
    background-color: var(--clinic-input-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.assist-date-input:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-btn-icon {
    flex-shrink: 0;
}

.assist-icon-primary {
    color: var(--bs-primary-text-emphasis);
}

.assist-touch-btn {
    min-height: 2.75rem;
    gap: 0.45rem;
}

@media (min-width: 640px) {
    .assist-touch-btn {
        min-height: 2.5rem;
    }
}

/* KPI Grid (4 clinical telemetry cards) */
.assist-kpi-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.875rem;
}

@media (min-width: 576px) {
    .assist-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1rem;
    }
}

@media (min-width: 1200px) {
    .assist-kpi-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
    }
}

.assist-kpi-card {
    position: relative;
    display: flex;
    min-width: 0;
    min-height: 7.25rem;
    align-items: center;
    overflow: hidden;
    padding: 1.125rem 1.25rem;
    text-align: left;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    box-shadow: var(--clinic-shadow-xs);
    transition:
        border-color 300ms var(--clinic-ease-smooth),
        box-shadow 300ms var(--clinic-ease-smooth),
        background-color 300ms var(--clinic-ease-smooth),
        transform 320ms var(--clinic-ease-smooth);
}

.assist-kpi-card:hover {
    border-color: var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-sm);
    transform: translate3d(0, -1px, 0);
}

.assist-kpi-card--interactive {
    width: 100%;
    cursor: pointer;
    color: inherit;
    font: inherit;
}

.assist-kpi-card--interactive:disabled:hover {
    border-color: var(--bs-border-color);
    box-shadow: var(--clinic-shadow-xs);
    transform: none;
}

.assist-kpi-card--interactive:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-kpi-card--interactive:active:not(:disabled) {
    transform: scale(0.985);
}

.assist-kpi-card--interactive.is-active {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.assist-kpi-card--interactive:disabled {
    cursor: not-allowed;
    color: var(--bs-secondary-color);
    background-color: var(--bs-secondary-bg);
}

.assist-kpi-content {
    position: relative;
    z-index: 1;
    display: flex;
    width: 100%;
    min-width: 0;
    flex-direction: column;
    gap: 0.2rem;
    padding-right: 3.25rem;
}

.assist-kpi-metric {
    display: inline-flex;
    align-items: baseline;
    font-weight: 700;
    line-height: 1.05;
    color: var(--bs-emphasis-color);
    letter-spacing: -0.025em;
}

.assist-kpi-metric.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.assist-kpi-metric.is-success {
    color: var(--bs-success-text-emphasis);
}

.assist-kpi-metric.is-warning {
    color: var(--bs-warning-text-emphasis);
}

.assist-kpi-metric.is-danger {
    color: var(--bs-danger-text-emphasis);
}

.assist-kpi-denom {
    font-weight: 500;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-section);
}

.assist-kpi-label {
    color: var(--bs-body-color);
    font-weight: 600;
    line-height: 1.25;
}

.assist-kpi-caption {
    color: var(--bs-secondary-color);
    line-height: 1.3;
}

.assist-kpi-bg-icon {
    position: absolute;
    top: 50%;
    right: 1rem;
    z-index: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    color: var(--bs-secondary-color);
    opacity: 0.14;
    transform: translate3d(0, -50%, 0) scale(1);
    transform-origin: center;
    will-change: transform, opacity;
    transition:
        transform 420ms var(--clinic-ease-smooth),
        opacity 380ms var(--clinic-ease-smooth);
}

.assist-kpi-bg-icon.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.assist-kpi-bg-icon.is-success {
    color: var(--bs-success-text-emphasis);
}

.assist-kpi-bg-icon.is-warning {
    color: var(--bs-warning-text-emphasis);
}

.assist-kpi-bg-icon.is-danger {
    color: var(--bs-danger-text-emphasis);
}

.assist-kpi-card:hover .assist-kpi-bg-icon,
.assist-kpi-card:focus-visible .assist-kpi-bg-icon {
    opacity: 0.22;
    transform: translate3d(0, -50%, 0) scale(1.15);
}

.assist-kpi-meter-wrap {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.25rem;
    margin-top: 0.15rem;
}

.assist-kpi-meter {
    flex: none;
    width: 100%;
    max-width: 7.5rem;
    height: 0.375rem;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
}

.assist-kpi-meter-fill {
    width: 100%;
    height: 100%;
    transform-origin: left center;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    transition: transform 280ms var(--clinic-ease-out);
}

.assist-kpi-meter-fill.is-success {
    background-color: var(--bs-success);
}

.assist-kpi-meter-fill.is-warning {
    background-color: var(--bs-warning);
}

.assist-kpi-meter-fill.is-danger {
    background-color: var(--bs-danger);
}

.assist-kpi-meter-fill.is-neutral {
    background-color: var(--bs-secondary-color);
}

/* Contextual error banner */
.assist-error-banner {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.75rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

/* Main Queue Surface */
.assist-card {
    overflow: hidden;
}

.assist-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.assist-card-header--toolbar {
    flex-direction: column;
    align-items: stretch;
}

@media (min-width: 992px) {
    .assist-card-header--toolbar {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
}

.assist-card-heading {
    display: flex;
    min-width: 0;
    align-items: flex-start;
    gap: 0.625rem;
}

.assist-section-icon {
    flex-shrink: 0;
    margin-top: 0.15rem;
    color: var(--bs-primary-text-emphasis);
}

.assist-heading-line {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.assist-card-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.assist-card-subtitle {
    margin-top: 0.15rem;
    color: var(--bs-secondary-color);
}

.assist-count-pill {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-secondary-color);
    padding: 0.15rem 0.6rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    line-height: 1.3;
    white-space: nowrap;
}

.assist-stage-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.6rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.assist-stage-chip:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

/* Filter Toolbar */
.assist-filter-toolbar {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

@media (min-width: 576px) {
    .assist-filter-toolbar {
        flex-direction: row;
        align-items: center;
    }
}

.assist-search-wrap {
    position: relative;
    width: 100%;
    min-width: 0;
}

@media (min-width: 576px) {
    .assist-search-wrap {
        width: 14rem;
    }
}

.assist-search-icon {
    position: absolute;
    top: 50%;
    left: 0.75rem;
    z-index: 2;
    pointer-events: none;
    transform: translate3d(0, -50%, 0);
    color: var(--bs-secondary-color);
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.assist-search-wrap:focus-within .assist-search-icon {
    color: var(--bs-primary-text-emphasis);
    transform: translate3d(0, -50%, 0) scale(1.06);
}

.assist-search-input {
    min-height: 2.75rem;
    padding-left: 2.25rem;
    padding-right: 0.75rem;
    font-size: var(--clinic-text-sm);
    background-color: var(--clinic-input-bg);
}

.assist-search-input.has-clear {
    padding-right: 2.75rem;
}

@media (min-width: 640px) {
    .assist-search-input {
        min-height: 2.375rem;
    }
}

.assist-search-clear {
    position: absolute;
    top: 50%;
    right: 0;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.75rem;
    min-height: 2.75rem;
    padding: 0;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transform: translate3d(0, -50%, 0);
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.assist-search-clear:hover:not(:disabled) {
    color: var(--bs-emphasis-color);
    background-color: var(--bs-secondary-bg);
}

.assist-search-clear:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-search-clear:active:not(:disabled) {
    transform: translate3d(0, -50%, 0) scale(0.95);
}

.assist-search-clear:disabled {
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

@media (min-width: 640px) {
    .assist-search-clear {
        min-width: 2.125rem;
        min-height: 2.125rem;
        right: 0.125rem;
    }
}

.assist-select-wrap {
    width: 100%;
    flex-shrink: 0;
}

@media (min-width: 576px) {
    .assist-select-wrap {
        width: 11rem;
    }
}

.assist-filter-select {
    min-height: 2.75rem;
    font-size: var(--clinic-text-sm);
    background-color: var(--clinic-input-bg);
}

@media (min-width: 640px) {
    .assist-filter-select {
        min-height: 2.375rem;
    }
}

/* 3-Column Responsive Card Grid (100% Native CSS) */
.assist-cards-container {
    padding: 1.125rem 1.25rem 1.25rem;
}

.assist-cards-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
}

@media (min-width: 768px) {
    .assist-cards-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 1200px) {
    .assist-cards-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

/* Skeleton Geometry */
.assist-card-skeleton {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    padding: 1rem 1.125rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.assist-skel-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.assist-skel-footer {
    margin-top: 0.5rem;
    padding-top: 0.75rem;
    border-top: 1px solid var(--bs-border-color);
}

.assist-skel-label {
    width: 6rem;
    height: 0.9rem;
}

.assist-skel-kpi-bg {
    position: absolute;
    top: 50%;
    right: 1rem;
    width: 3.75rem;
    height: 3.75rem;
    border-radius: var(--bs-border-radius-lg);
    transform: translate3d(0, -50%, 0);
}

.assist-skel-kpi {
    width: 3.5rem;
    height: 2.1rem;
}

.assist-skel-kpi-caption {
    width: 72%;
    height: 0.8rem;
}

.assist-skel-time {
    width: 4.5rem;
    height: 1rem;
}

.assist-skel-pill {
    width: 5.5rem;
    height: 1.25rem;
    border-radius: 9999px;
}

.assist-skel-patient {
    display: flex;
    align-items: center;
    gap: 0.7rem;
}

.assist-skel-avatar {
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    border-radius: 9999px;
}

.assist-skel-patient-lines {
    display: flex;
    flex: 1 1 0%;
    min-width: 0;
    flex-direction: column;
    gap: 0.35rem;
}

.assist-skel-title {
    width: 70%;
    height: 1.1rem;
}

.assist-skel-line {
    width: 88%;
    height: 0.9rem;
}

.assist-skel-short {
    width: 55%;
    height: 0.85rem;
}

.assist-skel-btn {
    width: 6.5rem;
    height: 2.25rem;
}

.assist-skel-btn-primary {
    width: 8.5rem;
    height: 2.25rem;
}

/* Empty State */
.assist-empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 2.75rem 1.25rem;
    text-align: center;
}

.assist-empty-icon {
    display: inline-flex;
    width: 2.75rem;
    height: 2.75rem;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    background-color: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    margin-bottom: 0.25rem;
}

.assist-empty-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.assist-empty-desc {
    color: var(--bs-secondary-color);
    max-width: 28rem;
}

.assist-empty-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.5rem;
    margin-top: 0.5rem;
}

/* Accessible Floating Toast */
.assist-toast {
    position: fixed;
    right: 1rem;
    bottom: 1rem;
    left: 1rem;
    z-index: 1080;
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    border-radius: var(--bs-border-radius-xl);
    padding: 0.85rem 1rem;
    color: var(--bs-body-color);
}

@media (min-width: 576px) {
    .assist-toast {
        right: 1.25rem;
        bottom: 1.25rem;
        left: auto;
        width: min(24rem, calc(100vw - 2.5rem));
    }
}

.assist-toast-icon {
    display: inline-flex;
    width: 2rem;
    height: 2rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-toast-icon.is-error {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-toast-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.assist-toast-message {
    margin-top: 0.1rem;
    color: var(--bs-secondary-color);
}

.assist-toast-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.75rem;
    min-height: 2.75rem;
    margin: -0.35rem -0.35rem -0.35rem 0;
    padding: 0;
    flex-shrink: 0;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.assist-toast-close:hover {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-emphasis-color);
}

.assist-toast-close:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-toast-close:active {
    transform: scale(0.95);
}

@media (min-width: 640px) {
    .assist-toast-close {
        min-width: 2rem;
        min-height: 2rem;
        margin: -0.15rem -0.25rem -0.15rem 0;
    }
}

/* Spin & Vue Transitions (GPU transform + opacity only) */
.assist-spin {
    animation: assist-rotate 750ms linear infinite;
}

@keyframes assist-rotate {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}

.assist-cards-enter-active,
.assist-cards-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.assist-cards-enter-from,
.assist-cards-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

.assist-cards-move {
    transition: transform 200ms var(--clinic-ease-out);
}

.assist-toast-enter-active,
.assist-toast-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.assist-toast-enter-from,
.assist-toast-leave-to {
    opacity: 0;
    transform: translate3d(0, 12px, 0);
}

/* Glass fallbacks */
@supports not (backdrop-filter: blur(1px)) {
    .assist-toast {
        background-color: var(--clinic-surface);
        border-color: var(--bs-border-color);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .assist-toast {
        background-color: var(--clinic-surface);
        border-color: var(--bs-border-color);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

/* Strict reduced-motion support preserving instant state feedback */
@media (prefers-reduced-motion: reduce) {
    .assist-kpi-card,
    .assist-kpi-bg-icon,
    .assist-kpi-meter-fill,
    .assist-search-icon,
    .assist-search-clear,
    .assist-stage-chip,
    .assist-toast-close,
    .assist-cards-enter-active,
    .assist-cards-leave-active,
    .assist-cards-move,
    .assist-toast-enter-active,
    .assist-toast-leave-active {
        transition: none !important;
        animation: none !important;
    }

    .assist-kpi-card:hover,
    .assist-kpi-card--interactive:hover:not(:disabled),
    .assist-kpi-card--interactive:active:not(:disabled) {
        transform: none;
    }

    .assist-kpi-card:hover .assist-kpi-bg-icon,
    .assist-kpi-card:focus-visible .assist-kpi-bg-icon {
        transform: translate3d(0, -50%, 0) scale(1);
    }

    .assist-spin {
        animation: none !important;
    }

    .assist-toast-close:active {
        transform: none;
    }

    .assist-search-icon,
    .assist-search-wrap:focus-within .assist-search-icon,
    .assist-search-clear,
    .assist-search-clear:active:not(:disabled) {
        transform: translate3d(0, -50%, 0);
    }

    .clinic-skeleton {
        animation: none !important;
        opacity: 0.72;
    }
}
</style>
