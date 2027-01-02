<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    Building2,
    Calendar,
    CalendarCheck,
    RefreshCw,
    RotateCcw,
    Stethoscope,
    TrendingUp,
    Video,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BookingDetailSheet from '@/components/assistance_dashboard/BookingDetailSheet.vue';
import CancelAppointmentModal from '@/components/assistance_dashboard/CancelAppointmentModal.vue';
import RescheduleAppointmentModal from '@/components/assistance_dashboard/RescheduleAppointmentModal.vue';
import DoctorAgendaSidebar from '@/components/doctor_dashboard/home/DoctorAgendaSidebar.vue';
import DoctorConsultationMasterDetail from '@/components/doctor_dashboard/home/DoctorConsultationMasterDetail.vue';
import DoctorHistoryArchive from '@/components/doctor_dashboard/home/DoctorHistoryArchive.vue';
import DoctorManagementInbox from '@/components/doctor_dashboard/home/DoctorManagementInbox.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useRoleRouting } from '@/composables/useRoleRouting';
import {
    cancel as doctorBookingCancelRoute,
    details as doctorBookingDetailsRoute,
    openConsultation as doctorOpenConsultationRoute,
    openVideo as doctorOpenVideoRoute,
    reschedule as doctorBookingRescheduleRoute,
    rescheduleAvailability as doctorRescheduleAvailabilityRoute,
    rescheduleOptions as doctorRescheduleOptionsRoute,
    status as doctorBookingStatusRoute,
} from '@/routes/doctor-dashboard/bookings';
import type { AssistanceBookingItem } from '@/types/assistance_dashboard';
import type {
    DoctorAssignableStatus,
    DoctorCalendarMonth,
    DoctorHistoryRange,
    DoctorHomeBookingItem,
    DoctorHomeFacilityContext,
    DoctorHomeKpis,
    DoctorModalityFilter,
    DoctorTabKey,
    DoctorUpcomingActivity,
} from '@/types/doctor_dashboard';

const props = withDefaults(
    defineProps<{
        clinicToday?: string;
        selectedDate?: string;
        selectedDateFormatted?: string;
        selectedDateWeekdayFormatted?: string;
        historyRange?: DoctorHistoryRange;
        facilityContext?: DoctorHomeFacilityContext;
        kpis?: DoctorHomeKpis;
        consultationBookings?: DoctorHomeBookingItem[];
        managementBookings?: DoctorHomeBookingItem[];
        historyBookings?: DoctorHomeBookingItem[];
        calendarMonth?: DoctorCalendarMonth;
        upcomingActivities?: DoctorUpcomingActivity[];
    }>(),
    {
        clinicToday: '',
        selectedDate: '',
        selectedDateFormatted: '',
        selectedDateWeekdayFormatted: '',
        historyRange: '7d',
        facilityContext: () => ({
            healthCenterName: null,
            branchName: null,
            doctorName: null,
            hasDoctorProfile: true,
            specialties: [],
            licenseNumber: null,
            greetingLabel: '¡Buen día',
        }),
        kpis: () => ({
            todayTotal: 0,
            inPersonToday: 0,
            videoToday: 0,
            inConsultationCount: 0,
            readyForConsultationCount: 0,
            consultationTabCount: 0,
            pendingManagementCount: 0,
            pendingConfirmationCount: 0,
            preconsultationCount: 0,
            completedToday: 0,
            newPatientsCount: 0,
            newPatientsTodayCount: 0,
            newPatientsDeltaPct: null,
            historyTotalCount: 0,
        }),
        consultationBookings: () => [],
        managementBookings: () => [],
        historyBookings: () => [],
        calendarMonth: () => ({
            yearMonth: '',
            label: '',
            shortLabel: '',
            consultationDaysCount: 0,
            daysWithActivity: {},
        }),
        upcomingActivities: () => [],
    },
);

const page = usePage();
const { moduleUrl, homeUrl } = useRoleRouting();

const isSuperuser = computed<boolean>(() =>
    Boolean(
        (page.props.auth as { isSuperuser?: boolean } | undefined)?.isSuperuser,
    ),
);

const accessibleModules = computed<string[]>(
    () =>
        (page.props.auth as { accessibleModules?: string[] } | undefined)
            ?.accessibleModules ?? [],
);

const hasModule = (slug: string): boolean =>
    isSuperuser.value || accessibleModules.value.includes(slug);

const canAccessMedicalConsultation = computed(() =>
    hasModule('medical-consultation'),
);
const canAccessMedicalRecords = computed(() => hasModule('medical-records'));
const canAccessClinicalTimeline = computed(() =>
    hasModule('clinical-timeline'),
);
const canAccessAppointmentOrganizer = computed(() =>
    hasModule('appointment-organizer'),
);

const medicalConsultationUrl = computed(() => moduleUrl('medical-consultation'));
const medicalRecordsUrl = computed(() => moduleUrl('medical-records'));
const clinicalTimelineUrl = computed(() => moduleUrl('clinical-timeline'));
const appointmentOrganizerUrl = computed(() =>
    moduleUrl('appointment-organizer'),
);

const reloadOnlyKeys = [
    'clinicToday',
    'selectedDate',
    'selectedDateFormatted',
    'selectedDateWeekdayFormatted',
    'historyRange',
    'facilityContext',
    'kpis',
    'consultationBookings',
    'managementBookings',
    'historyBookings',
    'calendarMonth',
    'upcomingActivities',
];

const activeTab = ref<DoctorTabKey>('consultation');
const modalityFilter = ref<DoctorModalityFilter>('all');
const statusFilter = ref<string>('all');
const managementPeriodFilter = ref<'all' | 'today' | 'upcoming'>('all');
const managementModalityFilter = ref<DoctorModalityFilter>('all');
const selectedBookingId = ref<number | null>(
    props.consultationBookings[0]?.id ?? null,
);
const contextPatient = ref<DoctorHomeBookingItem | null>(
    props.consultationBookings[0] ?? null,
);

const isRefreshing = ref(false);
const isLoadingCalendar = ref(false);
const refreshError = ref<string | null>(null);
const busyBookingIds = ref<number[]>([]);

const detailSheetOpen = ref(false);
const bookingToInspect = ref<AssistanceBookingItem | null>(null);
const detailSheetInitialTab = ref<'details' | 'audit'>('details');

const cancelModalOpen = ref(false);
const bookingToCancel = ref<DoctorHomeBookingItem | null>(null);
const isCancelling = ref(false);
const cancelError = ref<string | null>(null);

const rescheduleModalOpen = ref(false);
const bookingToReschedule = ref<DoctorHomeBookingItem | null>(null);
const isRescheduling = ref(false);
const rescheduleError = ref<string | null>(null);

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

watch(
    () => props.consultationBookings,
    (list) => {
        if (list.length === 0) {
            selectedBookingId.value = null;

            return;
        }
        if (
            selectedBookingId.value === null ||
            !list.some((item) => item.id === selectedBookingId.value)
        ) {
            selectedBookingId.value = list[0].id;
            contextPatient.value = list[0];
        } else {
            const matched = list.find(
                (item) => item.id === selectedBookingId.value,
            );
            if (matched) {
                contextPatient.value = matched;
            }
        }
    },
);

watch(selectedBookingId, (id) => {
    if (id === null) {
        return;
    }
    const found = props.consultationBookings.find((item) => item.id === id);
    if (found) {
        contextPatient.value = found;
    }
});

const displayDateLabel = computed(
    () =>
        props.selectedDateWeekdayFormatted?.trim() ||
        props.selectedDateFormatted?.trim() ||
        '',
);

const branchLabel = computed(
    () => props.facilityContext?.branchName?.trim() || '',
);

const greetingHeading = computed(() => {
    const greeting = props.facilityContext?.greetingLabel || '¡Buen día';
    const name = props.facilityContext?.doctorName?.trim();

    return name ? `${greeting}, ${name}!` : `${greeting}!`;
});

const specialtiesLabel = computed(() =>
    (props.facilityContext?.specialties ?? []).join(' · '),
);

const filteredConsultationBookings = computed<DoctorHomeBookingItem[]>(() =>
    props.consultationBookings.filter((booking) => {
        if (
            modalityFilter.value !== 'all' &&
            booking.modality !== modalityFilter.value
        ) {
            return false;
        }
        if (statusFilter.value !== 'all' && booking.status !== statusFilter.value) {
            return false;
        }

        return true;
    }),
);

const filteredManagementBookings = computed<DoctorHomeBookingItem[]>(
    () => props.managementBookings,
);

const filteredHistoryBookings = computed<DoctorHomeBookingItem[]>(
    () => props.historyBookings,
);

const hasActiveConsultationFilters = computed(
    () => modalityFilter.value !== 'all' || statusFilter.value !== 'all',
);

const newPatientsCaption = computed(() => {
    if (props.kpis.newPatientsDeltaPct !== null) {
        const sign = props.kpis.newPatientsDeltaPct > 0 ? '+' : '';

        return `${sign}${props.kpis.newPatientsDeltaPct}% vs. semana ant.`;
    }

    return `${props.kpis.newPatientsTodayCount} nuevos hoy`;
});

function resolveMedicalRecordUrl(booking: DoctorHomeBookingItem): string | null {
    if (booking.medicalRecordId && canAccessMedicalRecords.value) {
        return `${medicalRecordsUrl.value}/${booking.medicalRecordId}`;
    }
    if (booking.medicalRecordId && canAccessClinicalTimeline.value) {
        return `${clinicalTimelineUrl.value}?record=${booking.medicalRecordId}`;
    }
    if (canAccessMedicalRecords.value) {
        return medicalRecordsUrl.value;
    }

    return null;
}

function resolveEncounterUrl(booking: DoctorHomeBookingItem): string | null {
    if (booking.medicalRecordId && canAccessClinicalTimeline.value) {
        return `${clinicalTimelineUrl.value}?record=${booking.medicalRecordId}`;
    }

    return resolveMedicalRecordUrl(booking);
}

function resolveCompleteNoteUrl(booking: DoctorHomeBookingItem): string | null {
    if (booking.medicalRecordId && canAccessClinicalTimeline.value) {
        return `${clinicalTimelineUrl.value}?record=${booking.medicalRecordId}&category=note`;
    }
    if (canAccessMedicalConsultation.value) {
        return `${medicalConsultationUrl.value}?booking=${booking.id}`;
    }

    return resolveMedicalRecordUrl(booking);
}

function resolveAddendumUrl(booking: DoctorHomeBookingItem): string | null {
    if (booking.medicalRecordId && canAccessClinicalTimeline.value) {
        return `${clinicalTimelineUrl.value}?record=${booking.medicalRecordId}&category=addendum`;
    }

    return null;
}

function resolveBookingDetailsUrl(bookingId: number): string {
    return doctorBookingDetailsRoute.url({ booking: bookingId });
}

function resolveDoctorRescheduleOptionsUrl(bookingId: number): string {
    return doctorRescheduleOptionsRoute.url({ booking: bookingId });
}

function resolveDoctorRescheduleAvailabilityUrl(
    bookingId: number,
    query: { ambulatory_id: number; doctor_id: number; month?: string },
): string {
    return doctorRescheduleAvailabilityRoute.url(
        { booking: bookingId },
        { query },
    );
}

function toModalBookingItem(
    booking: DoctorHomeBookingItem,
): AssistanceBookingItem {
    return {
        id: booking.id,
        code: booking.code,
        appointmentDate: booking.appointmentDate,
        appointmentTime: booking.appointmentTime,
        formattedTime: booking.formattedTime,
        slotHour: null,
        status: booking.status,
        statusBadge: booking.statusBadge,
        patientName: booking.patientName,
        patientPhotoUrl: booking.patientPhotoUrl,
        documentId: booking.documentId,
        specialtyName: booking.specialtyName,
        doctorId: booking.doctorId,
        doctorName: booking.doctorName,
        doctorPhotoUrl: null,
        roomLabel: booking.roomLabel,
        healthCenterId: null,
        healthCenterName: booking.healthCenterName,
        ambulatoryId: null,
        branchName: booking.branchName,
        consultationReason: booking.consultationReason,
        arrivalOrder: booking.arrivalOrder,
        dailyCapacity: 1,
        takenArrivalOrders: [],
        isCheckedIn: booking.isCheckedIn,
        checkedInAt: null,
        callCount: 0,
        calledAt: null,
        isCalled: false,
        isDeferred: false,
        deferredAt: null,
        deferredCount: 0,
        isRescheduled: booking.isRescheduled,
        rescheduledAt: null,
        canConfirm: booking.canAssignConfirmed,
        canToggleCheckIn: false,
        canSendToPreconsultation: booking.canAssignPreconsultation,
        canCallPatient: false,
        canMarkDeferred: false,
        canReschedule: booking.canReschedule,
        canCancel: booking.canCancel,
        canAssignArrivalOrder: false,
    };
}

const modalBookingToCancel = computed<AssistanceBookingItem | null>(() =>
    bookingToCancel.value ? toModalBookingItem(bookingToCancel.value) : null,
);

const modalBookingToReschedule = computed<AssistanceBookingItem | null>(() =>
    bookingToReschedule.value
        ? toModalBookingItem(bookingToReschedule.value)
        : null,
);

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
    }, 3400);
}

function firstErrorMessage(errors: Record<string, string | undefined>): string {
    for (const key of Object.keys(errors)) {
        const msg = errors[key];
        if (msg) {
            return msg;
        }
    }

    return 'No se pudo completar la acción solicitada.';
}

function markBusy(bookingId: number): void {
    if (!busyBookingIds.value.includes(bookingId)) {
        busyBookingIds.value = [...busyBookingIds.value, bookingId];
    }
}

function clearBusy(bookingId: number): void {
    busyBookingIds.value = busyBookingIds.value.filter((id) => id !== bookingId);
}

function clearConsultationFilters(): void {
    modalityFilter.value = 'all';
    statusFilter.value = 'all';
}

function selectKpi(
    tab: DoctorTabKey,
    modality: DoctorModalityFilter = 'all',
    status = 'all',
): void {
    activeTab.value = tab;
    if (tab === 'consultation') {
        modalityFilter.value = modality;
        statusFilter.value = status;
    }
}

function reloadHomeQuery(
    overrides: { date?: string; month?: string; history_range?: DoctorHistoryRange },
    isCalendar = false,
): void {
    if (isCalendar) {
        isLoadingCalendar.value = true;
    } else {
        isRefreshing.value = true;
    }
    refreshError.value = null;

    router.get(
        homeUrl.value || '/dashboard/doctor',
        {
            date: overrides.date ?? props.selectedDate,
            month: overrides.month ?? props.calendarMonth.yearMonth,
            history_range: overrides.history_range ?? props.historyRange,
        },
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onError: () => {
                refreshError.value =
                    'No pudimos actualizar la agenda médica en este momento.';
            },
            onFinish: () => {
                isRefreshing.value = false;
                isLoadingCalendar.value = false;
            },
        },
    );
}

function handleRefresh(): void {
    if (isRefreshing.value) {
        return;
    }

    isRefreshing.value = true;
    refreshError.value = null;

    router.reload({
        only: reloadOnlyKeys,
        onError: () => {
            refreshError.value =
                'No pudimos actualizar la agenda médica en este momento.';
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function handleSelectDate(date: string): void {
    reloadHomeQuery({ date, month: date.slice(0, 7) }, true);
}

function handleChangeMonth(yearMonth: string): void {
    reloadHomeQuery({ month: yearMonth }, true);
}

function handleChangeHistoryRange(range: DoctorHistoryRange): void {
    reloadHomeQuery({ history_range: range });
}

function handleAssignStatus(
    booking: DoctorHomeBookingItem,
    status: DoctorAssignableStatus,
): void {
    if (busyBookingIds.value.includes(booking.id)) {
        return;
    }

    const labels: Record<DoctorAssignableStatus, string> = {
        confirmed: 'Confirmada',
        preconsultation: 'Preconsulta',
        ready_for_consultation: 'Lista para consulta',
        in_consultation: 'En consulta',
        completed: 'Finalizada',
    };

    markBusy(booking.id);

    router.post(
        doctorBookingStatusRoute.url({ booking: booking.id }),
        { status },
        {
            preserveScroll: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                showToast(
                    'Estado actualizado',
                    `${booking.patientName} pasó a «${labels[status]}».`,
                    'success',
                );
            },
            onError: (errors) => {
                showToast(
                    'No se pudo cambiar el estado',
                    firstErrorMessage(errors),
                    'error',
                );
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function handleOpenVideo(booking: DoctorHomeBookingItem): void {
    if (busyBookingIds.value.includes(booking.id) || !booking.canOpenVideoRoom) {
        return;
    }

    markBusy(booking.id);

    router.post(
        doctorOpenVideoRoute.url({ booking: booking.id }),
        {},
        {
            onError: (errors) => {
                showToast(
                    'No se pudo abrir la videollamada',
                    firstErrorMessage(errors),
                    'error',
                );
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function handleOpenConsultation(booking: DoctorHomeBookingItem): void {
    if (
        busyBookingIds.value.includes(booking.id) ||
        !booking.canOpenConsultation
    ) {
        return;
    }

    markBusy(booking.id);

    router.post(
        doctorOpenConsultationRoute.url({ booking: booking.id }),
        {},
        {
            onError: (errors) => {
                showToast(
                    'No se pudo abrir la consulta',
                    firstErrorMessage(errors),
                    'error',
                );
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function openDetailSheet(
    booking: DoctorHomeBookingItem,
    tab: 'details' | 'audit' = 'details',
): void {
    bookingToInspect.value = toModalBookingItem(booking);
    detailSheetInitialTab.value = tab;
    detailSheetOpen.value = true;
}

function openCancelModal(booking: DoctorHomeBookingItem): void {
    bookingToCancel.value = booking;
    cancelError.value = null;
    cancelModalOpen.value = true;
}

function submitCancel(reason: string): void {
    if (!bookingToCancel.value || isCancelling.value) {
        return;
    }

    const target = bookingToCancel.value;
    isCancelling.value = true;
    cancelError.value = null;

    router.post(
        doctorBookingCancelRoute.url({ booking: target.id }),
        { reason },
        {
            preserveScroll: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                cancelModalOpen.value = false;
                bookingToCancel.value = null;
                showToast(
                    'Cita cancelada',
                    `La cita de ${target.patientName} fue cancelada.`,
                    'success',
                );
            },
            onError: (errors) => {
                cancelError.value = firstErrorMessage(errors);
            },
            onFinish: () => {
                isCancelling.value = false;
            },
        },
    );
}

function openRescheduleModal(booking: DoctorHomeBookingItem): void {
    bookingToReschedule.value = booking;
    rescheduleError.value = null;
    rescheduleModalOpen.value = true;
}

function submitReschedule(payload: {
    ambulatory_id: number;
    doctor_id: number;
    appointment_date: string;
}): void {
    if (!bookingToReschedule.value || isRescheduling.value) {
        return;
    }

    const target = bookingToReschedule.value;
    isRescheduling.value = true;
    rescheduleError.value = null;

    router.post(
        doctorBookingRescheduleRoute.url({ booking: target.id }),
        payload,
        {
            preserveScroll: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                rescheduleModalOpen.value = false;
                bookingToReschedule.value = null;
                showToast(
                    'Cita reprogramada',
                    `La cita de ${target.patientName} fue reprogramada.`,
                    'success',
                );
            },
            onError: (errors) => {
                rescheduleError.value = firstErrorMessage(errors);
            },
            onFinish: () => {
                isRescheduling.value = false;
            },
        },
    );
}

function handleOpenActivity(activity: DoctorUpcomingActivity): void {
    if (activity.type === 'video' && activity.canOpenVideoRoom) {
        const match = [
            ...props.consultationBookings,
            ...props.managementBookings,
        ].find((item) => item.id === activity.bookingId);
        if (match) {
            handleOpenVideo(match);

            return;
        }
    }

    if (activity.date && activity.date !== props.selectedDate) {
        handleSelectDate(activity.date);
    }
    selectedBookingId.value = activity.bookingId;
    activeTab.value = 'consultation';
}
</script>

<template>
    <div class="crud-page doc-home-page">
        <Head title="Consultorio Médico" />

        <!-- Cabecera unificada -->
        <header class="app-surface-card doc-home-header">
            <div class="doc-home-header-left">
                <div class="doc-home-title-row">
                    <h1 class="doc-home-title clinic-text-page mb-0">
                        Consultorio Médico
                    </h1>
                    <span
                        v-if="branchLabel"
                        class="doc-branch-pill clinic-text-xs"
                    >
                        <Building2 :size="13" aria-hidden="true" />
                        <span>{{ branchLabel }}</span>
                    </span>
                </div>

                <p class="doc-home-subtitle clinic-text-xs mb-0">
                    <Calendar :size="13" aria-hidden="true" />
                    <span v-if="displayDateLabel" class="clinic-tabular fw-semibold">
                        {{ displayDateLabel }}
                    </span>
                    <span aria-hidden="true">·</span>
                    <span>
                        Pacientes en consulta, listos para atención y videollamadas del día
                    </span>
                </p>
            </div>

            <div class="doc-home-header-actions">
                <TooltipProvider :delay-duration="150">
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                id="doctor-home-refresh-btn"
                                type="button"
                                class="doc-icon-btn"
                                :disabled="isRefreshing"
                                :aria-busy="isRefreshing"
                                aria-label="Actualizar agenda"
                                @click="handleRefresh"
                            >
                                <RefreshCw
                                    :size="16"
                                    :class="{ 'doc-spin': isRefreshing }"
                                    aria-hidden="true"
                                />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent side="bottom" :side-offset="6">
                            {{ isRefreshing ? 'Actualizando...' : 'Actualizar' }}
                        </TooltipContent>
                    </Tooltip>
                </TooltipProvider>
            </div>
        </header>

        <!-- Aviso si no hay perfil médico -->
        <div
            v-if="!facilityContext.hasDoctorProfile"
            role="status"
            class="doc-banner-alert is-warning clinic-text-sm"
        >
            <AlertCircle :size="18" aria-hidden="true" />
            <span>
                Tu cuenta aún no tiene un perfil médico vinculado. Solicita al
                administrador asociar tu usuario en el módulo de Doctores para
                visualizar tu agenda.
            </span>
        </div>

        <!-- Error de actualización -->
        <Transition name="doc-fade">
            <div
                v-if="refreshError"
                role="alert"
                class="doc-banner-alert is-danger clinic-text-sm"
            >
                <AlertCircle :size="17" aria-hidden="true" />
                <span>{{ refreshError }}</span>
                <button
                    type="button"
                    class="doc-retry-btn clinic-text-xs"
                    :disabled="isRefreshing"
                    @click="handleRefresh"
                >
                    Reintentar
                </button>
            </div>
        </Transition>

        <!-- Layout principal 2 columnas -->
        <div class="doc-home-grid">
            <!-- Columna Principal -->
            <div class="doc-home-main">
                <!-- Hero Clinical Banner independiente (4 esquinas redondeadas) -->
                <section
                    class="app-surface-card doc-hero-banner"
                    aria-label="Resumen clínico del consultorio"
                >
                    <!-- Motivo decorativo ECG + cruz médica -->
                    <svg
                        class="doc-hero-motif"
                        viewBox="0 0 420 160"
                        fill="none"
                        aria-hidden="true"
                    >
                        <path
                            d="M170 98h56l16-40 24 76 20-54 14 18h120"
                            stroke="currentColor"
                            stroke-width="7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                        <path
                            d="M292 18v48M268 42h48"
                            stroke="currentColor"
                            stroke-width="11"
                            stroke-linecap="round"
                        />
                        <path
                            d="M358 30v26M345 43h26"
                            stroke="currentColor"
                            stroke-width="6"
                            stroke-linecap="round"
                        />
                    </svg>

                    <div class="doc-hero-top">
                        <div class="doc-hero-greet-group">
                            <h2 class="doc-hero-greeting clinic-text-section mb-0">
                                {{ greetingHeading }}
                            </h2>
                            <span
                                v-if="specialtiesLabel"
                                class="doc-spec-pill clinic-text-xs"
                            >
                                {{ specialtiesLabel }}
                            </span>
                        </div>
                    </div>

                    <div class="doc-hero-summary">
                        <div class="doc-hero-headline clinic-tabular">
                            <span class="doc-hero-big-num">
                                {{ kpis.todayTotal }}
                            </span>
                            <span class="doc-hero-big-label">
                                Pacientes de Hoy
                            </span>
                        </div>
                    </div>

                    <!-- 4 KPI Cards (sin segundo backdrop-filter) -->
                    <div class="doc-kpi-grid">
                        <button
                            type="button"
                            class="doc-kpi-card"
                            :class="{
                                'is-active':
                                    activeTab === 'consultation' &&
                                    modalityFilter === 'all',
                            }"
                            @click="selectKpi('consultation', 'all', 'all')"
                        >
                            <span class="doc-kpi-body">
                                <span class="doc-kpi-label clinic-text-xs">
                                    En Consulta y Listos
                                </span>
                                <span
                                    class="doc-kpi-value is-primary clinic-text-hero clinic-tabular"
                                >
                                    {{ kpis.consultationTabCount }}
                                </span>
                                <span class="doc-kpi-caption clinic-text-xs">
                                    {{ kpis.inConsultationCount }} en consulta,
                                    {{ kpis.readyForConsultationCount }} listos
                                </span>
                            </span>
                            <span
                                class="doc-kpi-icon is-primary"
                                aria-hidden="true"
                            >
                                <Stethoscope :size="20" />
                            </span>
                        </button>

                        <button
                            type="button"
                            class="doc-kpi-card"
                            @click="selectKpi('consultation', 'all', 'all')"
                        >
                            <span class="doc-kpi-body">
                                <span class="doc-kpi-label clinic-text-xs">
                                    Nuevos Pacientes
                                </span>
                                <span
                                    class="doc-kpi-value is-primary clinic-text-hero clinic-tabular"
                                >
                                    {{ kpis.newPatientsCount }}
                                </span>
                                <span class="doc-kpi-caption clinic-text-xs">
                                    {{ newPatientsCaption }}
                                </span>
                            </span>
                            <span
                                class="doc-kpi-icon is-primary"
                                aria-hidden="true"
                            >
                                <TrendingUp :size="20" />
                            </span>
                        </button>

                        <button
                            type="button"
                            class="doc-kpi-card"
                            :class="{
                                'is-active':
                                    activeTab === 'consultation' &&
                                    modalityFilter === 'video',
                            }"
                            @click="selectKpi('consultation', 'video', 'all')"
                        >
                            <span class="doc-kpi-body">
                                <span class="doc-kpi-label clinic-text-xs">
                                    Videollamadas Hoy
                                </span>
                                <span
                                    class="doc-kpi-value is-info clinic-text-hero clinic-tabular"
                                >
                                    {{ kpis.videoToday }}
                                </span>
                                <span class="doc-kpi-caption clinic-text-xs">
                                    {{
                                        kpis.videoToday > 0
                                            ? 'Sala OpenVidu activa'
                                            : 'Sin videollamadas hoy'
                                    }}
                                </span>
                            </span>
                            <span
                                class="doc-kpi-icon is-info"
                                aria-hidden="true"
                            >
                                <Video :size="20" />
                            </span>
                        </button>

                        <button
                            type="button"
                            class="doc-kpi-card"
                            :class="{ 'is-active': activeTab === 'management' }"
                            @click="selectKpi('management')"
                        >
                            <span class="doc-kpi-body">
                                <span class="doc-kpi-label clinic-text-xs">
                                    Gestión de Citas
                                </span>
                                <span
                                    class="doc-kpi-value is-warning clinic-text-hero clinic-tabular"
                                >
                                    {{ kpis.pendingManagementCount }}
                                </span>
                                <span class="doc-kpi-caption clinic-text-xs">
                                    {{ kpis.pendingConfirmationCount }} por confirmar,
                                    {{ kpis.preconsultationCount }} preconsulta
                                </span>
                            </span>
                            <span
                                class="doc-kpi-icon is-warning"
                                aria-hidden="true"
                            >
                                <CalendarCheck :size="20" />
                            </span>
                        </button>
                    </div>
                </section>

                <!-- Barra segmentada de Tabs independiente + filtros select a la derecha -->
                <div class="doc-tabs-row">
                    <nav
                        class="app-surface-card doc-tabs-segmented"
                        role="tablist"
                        aria-label="Secciones del consultorio médico"
                    >
                        <button
                            type="button"
                            role="tab"
                            class="doc-tab-btn clinic-text-sm"
                            :class="{ 'is-active': activeTab === 'consultation' }"
                            :aria-selected="activeTab === 'consultation'"
                            @click="activeTab = 'consultation'"
                        >
                            En Consulta y Listos ({{ kpis.consultationTabCount }})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            class="doc-tab-btn clinic-text-sm"
                            :class="{ 'is-active': activeTab === 'management' }"
                            :aria-selected="activeTab === 'management'"
                            @click="activeTab = 'management'"
                        >
                            Gestión de Citas ({{ kpis.pendingManagementCount }})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            class="doc-tab-btn clinic-text-sm"
                            :class="{ 'is-active': activeTab === 'history' }"
                            :aria-selected="activeTab === 'history'"
                            @click="activeTab = 'history'"
                        >
                            Finalizadas e Historial ({{ kpis.historyTotalCount }})
                        </button>
                    </nav>

                    <div class="doc-tabs-filters">
                        <template v-if="activeTab === 'consultation'">
                            <select
                                v-model="modalityFilter"
                                class="form-select doc-tabs-select clinic-text-sm"
                                aria-label="Filtrar por modalidad"
                            >
                                <option value="all">Todas las Modalidades</option>
                                <option value="in_person">Presencial</option>
                                <option value="video">Videollamada</option>
                            </select>

                            <select
                                v-model="statusFilter"
                                class="form-select doc-tabs-select clinic-text-sm"
                                aria-label="Filtrar por estado"
                            >
                                <option value="all">Todos los estados</option>
                                <option value="in_consultation">En consulta</option>
                                <option value="ready_for_consultation">Listos en sala</option>
                                <option value="confirmed">Videollamadas confirmadas</option>
                            </select>

                            <button
                                v-if="hasActiveConsultationFilters"
                                type="button"
                                class="doc-tabs-clear-btn clinic-text-xs"
                                @click="clearConsultationFilters"
                            >
                                <RotateCcw :size="13" aria-hidden="true" />
                                <span>Limpiar</span>
                            </button>
                        </template>

                        <template v-else-if="activeTab === 'management'">
                            <select
                                v-model="managementPeriodFilter"
                                class="form-select doc-tabs-select clinic-text-sm"
                                aria-label="Filtrar por periodo"
                            >
                                <option value="all">Hoy y Próximas</option>
                                <option value="today">Solo hoy</option>
                                <option value="upcoming">Próximas fechas</option>
                            </select>

                            <select
                                v-model="managementModalityFilter"
                                class="form-select doc-tabs-select clinic-text-sm"
                                aria-label="Filtrar por modalidad"
                            >
                                <option value="all">Todas las Modalidades</option>
                                <option value="in_person">Presencial</option>
                                <option value="video">Videollamada</option>
                            </select>
                        </template>

                        <template v-else>
                            <select
                                :value="historyRange"
                                class="form-select doc-tabs-select clinic-text-sm"
                                :disabled="isRefreshing"
                                aria-label="Seleccionar rango del historial"
                                @change="
                                    handleChangeHistoryRange(
                                        ($event.target as HTMLSelectElement)
                                            .value as DoctorHistoryRange,
                                    )
                                "
                            >
                                <option value="today">Solo hoy</option>
                                <option value="7d">Hoy y últimos 7 días</option>
                                <option value="30d">Últimos 30 días</option>
                            </select>
                        </template>
                    </div>
                </div>

                <!-- Contenido de pestaña con transición GPU -->
                <Transition name="doc-tab-swap" mode="out-in">
                    <DoctorConsultationMasterDetail
                        v-if="activeTab === 'consultation'"
                        key="tab-consultation"
                        v-model:selected-booking-id="selectedBookingId"
                        :bookings="filteredConsultationBookings"
                        :has-active-filters="hasActiveConsultationFilters"
                        :busy-booking-ids="busyBookingIds"
                        :can-access-medical-records="canAccessMedicalRecords"
                        :can-access-clinical-timeline="canAccessClinicalTimeline"
                        :medical-record-url-resolver="resolveMedicalRecordUrl"
                        @clear-filters="clearConsultationFilters"
                        @open-consultation="handleOpenConsultation"
                        @open-video="handleOpenVideo"
                        @assign-status="handleAssignStatus"
                        @view-details="openDetailSheet($event, 'details')"
                    />

                    <DoctorManagementInbox
                        v-else-if="activeTab === 'management'"
                        key="tab-management"
                        :bookings="filteredManagementBookings"
                        :period-filter="managementPeriodFilter"
                        :modality-filter="managementModalityFilter"
                        :busy-booking-ids="busyBookingIds"
                        :appointment-organizer-url="appointmentOrganizerUrl"
                        :can-access-appointment-organizer="
                            canAccessAppointmentOrganizer
                        "
                        :can-access-medical-records="canAccessMedicalRecords"
                        :can-access-clinical-timeline="canAccessClinicalTimeline"
                        :medical-record-url-resolver="resolveMedicalRecordUrl"
                        @assign-status="handleAssignStatus"
                        @reschedule="openRescheduleModal"
                        @cancel="openCancelModal"
                        @view-details="openDetailSheet($event, 'details')"
                        @select-patient="contextPatient = $event"
                    />

                    <DoctorHistoryArchive
                        v-else
                        key="tab-history"
                        :bookings="filteredHistoryBookings"
                        :can-access-medical-records="canAccessMedicalRecords"
                        :can-access-clinical-timeline="canAccessClinicalTimeline"
                        :can-access-medical-consultation="
                            canAccessMedicalConsultation
                        "
                        :encounter-url-resolver="resolveEncounterUrl"
                        :complete-note-url-resolver="resolveCompleteNoteUrl"
                        :addendum-url-resolver="resolveAddendumUrl"
                        @view-details="openDetailSheet($event, 'details')"
                        @select-patient="contextPatient = $event"
                    />
                </Transition>
            </div>

            <!-- Columna Derecha Sticky -->
            <DoctorAgendaSidebar
                :calendar-month="calendarMonth"
                :selected-date="selectedDate"
                :clinic-today="clinicToday"
                :upcoming-activities="upcomingActivities"
                :appointment-organizer-url="appointmentOrganizerUrl"
                :can-access-appointment-organizer="canAccessAppointmentOrganizer"
                :is-loading-calendar="isLoadingCalendar"
                @select-date="handleSelectDate"
                @change-month="handleChangeMonth"
                @open-activity="handleOpenActivity"
            />
        </div>

        <!-- Paneles y Modales Reutilizados -->
        <BookingDetailSheet
            v-model:open="detailSheetOpen"
            :booking="bookingToInspect"
            :initial-tab="detailSheetInitialTab"
            :details-url-resolver="resolveBookingDetailsUrl"
        />

        <CancelAppointmentModal
            v-model:open="cancelModalOpen"
            :booking="modalBookingToCancel"
            :is-submitting="isCancelling"
            :server-error="cancelError"
            @submit="submitCancel"
        />

        <RescheduleAppointmentModal
            v-model:open="rescheduleModalOpen"
            :booking="modalBookingToReschedule"
            :is-submitting="isRescheduling"
            :server-error="rescheduleError"
            :options-url-resolver="resolveDoctorRescheduleOptionsUrl"
            :availability-url-resolver="resolveDoctorRescheduleAvailabilityUrl"
            @submit="submitReschedule"
        />

        <!-- Toast accesible -->
        <Transition name="doc-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="doc-toast"
                :class="toastTone === 'error' ? 'is-error' : 'is-success'"
            >
                <strong class="clinic-text-sm">{{ toastTitle }}</strong>
                <span class="clinic-text-xs">{{ toastMessage }}</span>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.doc-home-page {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    overflow-x: clip;
    min-width: 0;
}

.doc-home-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.9rem 1.25rem;
    padding: 0.95rem 1.2rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
}

.doc-home-header-left {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
}

.doc-home-title-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.6rem;
}

.doc-home-title {
    font-weight: 800;
    color: var(--bs-emphasis-color);
    line-height: 1.15;
}

.doc-branch-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.7rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.doc-home-subtitle {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-secondary-color);
}

.doc-home-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.55rem;
}

.doc-icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.55rem;
    min-height: 2.55rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-emphasis-color);
    cursor: pointer;
    transition:
        border-color 150ms var(--clinic-ease-smooth),
        background-color 150ms var(--clinic-ease-smooth),
        color 150ms var(--clinic-ease-smooth);
}

.doc-icon-btn:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-icon-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-banner-alert {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem;
    padding: 0.8rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid transparent;
}

.doc-banner-alert.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doc-banner-alert.is-danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.doc-retry-btn {
    margin-inline-start: auto;
    border: 1px solid var(--bs-danger-border-subtle);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-danger-text-emphasis);
    border-radius: var(--bs-border-radius);
    padding: 0.25rem 0.7rem;
    font-weight: 600;
    cursor: pointer;
}

.doc-home-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
    align-items: start;
}

@media (min-width: 1200px) {
    .doc-home-grid {
        grid-template-columns: minmax(0, 1fr) minmax(19rem, 21.5rem);
    }
}

.doc-home-main {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    min-width: 0;
}

.doc-hero-banner {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    padding: 1.25rem 1.35rem 1.25rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-primary-border-subtle);
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--bs-primary) 16%, var(--clinic-glass-surface-bg)) 0%,
        color-mix(in srgb, var(--bs-primary) 7%, var(--clinic-glass-surface-bg)) 100%
    );
    overflow: hidden;
}

.doc-hero-motif {
    position: absolute;
    right: -0.5rem;
    top: 0;
    width: 25rem;
    max-width: 62%;
    height: auto;
    color: var(--bs-primary);
    opacity: 0.14;
    pointer-events: none;
}

.doc-hero-top {
    position: relative;
    z-index: 1;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem 1rem;
}

.doc-hero-greet-group {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    min-width: 0;
}

.doc-hero-greeting {
    font-weight: 800;
    color: var(--bs-emphasis-color);
    line-height: 1.2;
}

.doc-spec-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.22rem 0.7rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-primary-text-emphasis);
    font-weight: 700;
}

.doc-hero-summary {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
}

.doc-hero-headline {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.45rem;
}

.doc-hero-big-num {
    font-size: clamp(2rem, 1.65rem + 1.2vw, 2.75rem);
    font-weight: 800;
    line-height: 1;
    color: var(--bs-primary-text-emphasis);
}

.doc-hero-big-label {
    font-size: clamp(1.2rem, 1.05rem + 0.5vw, 1.6rem);
    font-weight: 800;
    line-height: 1.15;
    color: var(--bs-emphasis-color);
}

.doc-kpi-grid {
    position: relative;
    z-index: 1;
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.75rem;
}

@media (min-width: 576px) {
    .doc-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 992px) {
    .doc-kpi-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}

.doc-kpi-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    text-align: left;
    padding: 0.85rem 0.95rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    cursor: pointer;
    transition:
        border-color 160ms var(--clinic-ease-smooth),
        box-shadow 160ms var(--clinic-ease-smooth),
        transform 150ms var(--clinic-ease-out);
}

.doc-kpi-card:hover {
    border-color: var(--bs-primary-border-subtle);
    transform: translate3d(0, -1px, 0);
}

.doc-kpi-card:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-kpi-card.is-active {
    border-color: var(--bs-primary);
    box-shadow: inset 0 2px 0 var(--bs-primary);
}

.doc-kpi-body {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

.doc-kpi-label {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.25;
}

.doc-kpi-value {
    font-weight: 800;
    line-height: 1.1;
}

.doc-kpi-value.is-primary {
    color: var(--bs-primary);
}

.doc-kpi-value.is-info {
    color: var(--bs-info);
}

.doc-kpi-value.is-warning {
    color: var(--bs-warning);
}

.doc-kpi-caption {
    color: var(--bs-secondary-color);
    line-height: 1.25;
}

.doc-kpi-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: var(--bs-border-radius-lg);
    flex-shrink: 0;
}

.doc-kpi-icon.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-kpi-icon.is-info {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
}

.doc-kpi-icon.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doc-tabs-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.doc-tabs-segmented {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.2rem;
    padding: 0.28rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
    box-shadow: var(--clinic-shadow-2xs);
    max-width: 100%;
}

.doc-tab-btn {
    min-height: 2.45rem;
    padding: 0.42rem 1.05rem;
    border: 1px solid transparent;
    border-radius: var(--bs-border-radius-lg);
    background-color: transparent;
    color: var(--bs-emphasis-color);
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth),
        box-shadow 160ms var(--clinic-ease-smooth);
}

.doc-tab-btn:hover:not(.is-active) {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-tab-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-tab-btn.is-active {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
    font-weight: 700;
    box-shadow: var(--clinic-shadow-xs);
}

.doc-tabs-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.55rem;
}

.doc-tabs-select {
    width: auto;
    min-height: 2.65rem;
    padding-inline-end: 2.15rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
    color: var(--bs-emphasis-color);
    font-weight: 600;
    box-shadow: var(--clinic-shadow-2xs);
}

.doc-tabs-select:focus-visible {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-tabs-clear-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    min-height: 2.65rem;
    padding: 0 0.8rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
    color: var(--bs-secondary-color);
    font-weight: 600;
    cursor: pointer;
}

.doc-tabs-clear-btn:hover {
    color: var(--bs-emphasis-color);
    border-color: var(--bs-primary-border-subtle);
}

@media (max-width: 767.98px) {
    .doc-tabs-segmented {
        display: flex;
        width: 100%;
    }

    .doc-tab-btn {
        flex: 1 1 auto;
        text-align: center;
        min-height: 2.75rem;
    }

    .doc-tabs-filters {
        width: 100%;
    }

    .doc-tabs-select {
        flex: 1 1 10rem;
        min-height: 2.75rem;
    }
}

.doc-toast {
    position: fixed;
    right: 1.25rem;
    bottom: 1.25rem;
    z-index: 1090;
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    max-width: 24rem;
    padding: 0.85rem 1.05rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid transparent;
    box-shadow: var(--clinic-shadow-overlay);
}

.doc-toast.is-success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.doc-toast.is-error {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.doc-spin {
    animation: doc-spin 0.9s linear infinite;
}

@keyframes doc-spin {
    to {
        transform: rotate(360deg);
    }
}

.doc-fade-enter-active,
.doc-fade-leave-active,
.doc-tab-swap-enter-active,
.doc-tab-swap-leave-active,
.doc-toast-enter-active,
.doc-toast-leave-active {
    transition:
        opacity 190ms var(--clinic-ease-out),
        transform 190ms var(--clinic-ease-out);
}

.doc-fade-enter-from,
.doc-fade-leave-to,
.doc-tab-swap-enter-from,
.doc-tab-swap-leave-to,
.doc-toast-enter-from,
.doc-toast-leave-to {
    opacity: 0;
    transform: translate3d(0, 6px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .doc-icon-btn,
    .doc-kpi-card,
    .doc-tab-btn,
    .doc-fade-enter-active,
    .doc-fade-leave-active,
    .doc-tab-swap-enter-active,
    .doc-tab-swap-leave-active,
    .doc-toast-enter-active,
    .doc-toast-leave-active {
        transition: none;
    }

    .doc-spin {
        animation: none;
    }
}

@media print {
    .doc-home-header-actions,
    .doc-tabs-row,
    .doc-toast {
        display: none !important;
    }

    .doc-home-grid {
        grid-template-columns: minmax(0, 1fr) !important;
    }
}
</style>
