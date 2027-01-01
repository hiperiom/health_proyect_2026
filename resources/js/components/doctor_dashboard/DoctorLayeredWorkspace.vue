<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    Building2,
    Calendar,
    CalendarCheck,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Clock,
    FileText,
    FlaskConical,
    LayoutGrid,
    List,
    RefreshCw,
    RotateCcw,
    Search,
    Stethoscope,
    Users,
    Video,
    XCircle,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BookingDetailSheet from '@/components/assistance_dashboard/BookingDetailSheet.vue';
import DoctorLayeredPatientCard from '@/components/doctor_dashboard/DoctorLayeredPatientCard.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useRoleRouting } from '@/composables/useRoleRouting';
import {
    details as doctorBookingDetailsRoute,
    openConsultation as doctorOpenConsultationRoute,
    openVideo as doctorOpenVideoRoute,
    status as doctorBookingStatusRoute,
} from '@/routes/doctor-dashboard/bookings';
import type { AssistanceBookingItem } from '@/types/assistance_dashboard';
import type {
    DoctorAssignableStatus,
    DoctorBookingItem,
    DoctorDashboardKpis,
    DoctorFacilityContext,
    DoctorModalityFilter,
    DoctorTabKey,
} from '@/types/doctor_dashboard';

const props = withDefaults(
    defineProps<{
        clinicToday?: string;
        selectedDate?: string;
        selectedDateFormatted?: string;
        selectedDateWeekdayFormatted?: string;
        facilityContext?: DoctorFacilityContext;
        kpis?: DoctorDashboardKpis;
        consultationBookings?: DoctorBookingItem[];
        managementBookings?: DoctorBookingItem[];
        historyBookings?: DoctorBookingItem[];
        allowDatePicker?: boolean;
        pageTitle?: string;
        pageSubtitle?: string;
        dateBaseUrl?: string;
    }>(),
    {
        clinicToday: '',
        selectedDate: '',
        selectedDateFormatted: '',
        selectedDateWeekdayFormatted: '',
        facilityContext: () => ({
            healthCenterName: null,
            branchName: null,
            doctorName: null,
            hasDoctorProfile: true,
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
        }),
        consultationBookings: () => [],
        managementBookings: () => [],
        historyBookings: () => [],
        allowDatePicker: false,
        pageTitle: 'Consultorio Médico',
        pageSubtitle:
            'Pacientes en consulta, listos para atención y videollamadas del día',
        dateBaseUrl: '',
    },
);

const page = usePage();
const { moduleUrl } = useRoleRouting();

const isSuperuser = computed<boolean>(() =>
    Boolean(
        (page.props.auth as { isSuperuser?: boolean } | undefined)
            ?.isSuperuser,
    ),
);

const accessibleModules = computed<string[]>(
    () =>
        (page.props.auth as { accessibleModules?: string[] } | undefined)
            ?.accessibleModules ?? [],
);

const canAccessTelemedicine = computed<boolean>(
    () => isSuperuser.value || accessibleModules.value.includes('telemedicine'),
);

const canAccessMedicalConsultation = computed<boolean>(
    () =>
        isSuperuser.value ||
        accessibleModules.value.includes('medical-consultation'),
);

const telemedicineUrl = computed(() => moduleUrl('telemedicine'));
const medicalConsultationUrl = computed(() => moduleUrl('medical-consultation'));
const doctorDashboardBaseUrl = computed(
    () => props.dateBaseUrl || moduleUrl('doctor-dashboard'),
);

function resolveBookingDetailsUrl(bookingId: number): string {
    return doctorBookingDetailsRoute.url({ booking: bookingId });
}

const activeTab = ref<DoctorTabKey>('consultation');
const viewMode = ref<'grid' | 'list'>('grid');
const searchQuery = ref('');
const modalityFilter = ref<DoctorModalityFilter>('all');
const statusFilter = ref<string>('all');

const isRefreshing = ref(false);
const refreshError = ref<string | null>(null);
const busyBookingIds = ref<number[]>([]);

const detailSheetOpen = ref(false);
const bookingToInspect = ref<AssistanceBookingItem | null>(null);
const detailSheetInitialTab = ref<'details' | 'audit'>('details');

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

watch(activeTab, () => {
    statusFilter.value = 'all';
});

const dateInputValue = ref(props.selectedDate || props.clinicToday || '');
watch(
    () => props.selectedDate,
    (next) => {
        if (next) {
            dateInputValue.value = next;
        }
    },
);

const reloadOnlyKeys = [
    'clinicToday',
    'selectedDate',
    'selectedDateFormatted',
    'selectedDateWeekdayFormatted',
    'facilityContext',
    'kpis',
    'consultationBookings',
    'managementBookings',
    'historyBookings',
];

const displayDateLabel = computed(
    () =>
        props.selectedDateWeekdayFormatted?.trim() ||
        props.selectedDateFormatted?.trim() ||
        '',
);

const branchLabel = computed(
    () => props.facilityContext?.branchName?.trim() || '',
);

const doctorBadgeLabel = computed(
    () => props.facilityContext?.doctorName?.trim() || '',
);

const statusOptionsForTab = computed<Array<{ value: string; label: string }>>(
    () => {
        if (activeTab.value === 'consultation') {
            return [
                { value: 'all', label: 'Todos los estados' },
                { value: 'in_consultation', label: 'En consulta' },
                { value: 'ready_for_consultation', label: 'Listas para consulta' },
                { value: 'confirmed', label: 'Videollamadas confirmadas' },
            ];
        }

        if (activeTab.value === 'management') {
            return [
                { value: 'all', label: 'Todos los estados' },
                { value: 'pending_confirmation', label: 'Por confirmar' },
                { value: 'confirmed', label: 'Confirmadas' },
                { value: 'waiting_attention', label: 'En espera' },
                { value: 'preconsultation', label: 'En preconsulta' },
            ];
        }

        return [
            { value: 'all', label: 'Todo el historial' },
            { value: 'completed', label: 'Finalizadas' },
            { value: 'cancelled', label: 'Canceladas' },
            { value: 'no_show', label: 'No asistió' },
            { value: 'expired', label: 'Expiradas' },
        ];
    },
);

const rawItemsForTab = computed<DoctorBookingItem[]>(() => {
    if (activeTab.value === 'management') {
        return props.managementBookings;
    }

    if (activeTab.value === 'history') {
        return props.historyBookings;
    }

    return props.consultationBookings;
});

const filteredBookings = computed<DoctorBookingItem[]>(() => {
    const term = searchQuery.value.trim().toLowerCase();
    const modality = modalityFilter.value;
    const status = statusFilter.value;

    return rawItemsForTab.value.filter((booking) => {
        if (modality !== 'all' && booking.modality !== modality) {
            return false;
        }

        if (status !== 'all' && booking.status !== status) {
            return false;
        }

        if (term === '') {
            return true;
        }

        const haystack = [
            booking.patientName,
            booking.patientFullName,
            booking.documentId,
            booking.representativeName,
            booking.representativeDocument,
            booking.specialtyName,
            booking.code,
            booking.consultationReason,
            booking.roomLabel,
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();

        return haystack.includes(term);
    });
});

const hasActiveFilters = computed(
    () =>
        searchQuery.value.trim() !== '' ||
        modalityFilter.value !== 'all' ||
        statusFilter.value !== 'all',
);

const isSelectedToday = computed(
    () =>
        !props.selectedDate ||
        !props.clinicToday ||
        props.selectedDate === props.clinicToday,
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
    const keys = Object.keys(errors);
    for (const key of keys) {
        const msg = errors[key];
        if (msg) {
            return msg;
        }
    }

    return 'No se pudo completar la acción solicitada.';
}

function isBookingBusy(bookingId: number): boolean {
    return busyBookingIds.value.includes(bookingId);
}

function markBusy(bookingId: number): void {
    if (!busyBookingIds.value.includes(bookingId)) {
        busyBookingIds.value = [...busyBookingIds.value, bookingId];
    }
}

function clearBusy(bookingId: number): void {
    busyBookingIds.value = busyBookingIds.value.filter((id) => id !== bookingId);
}

function clearFilters(): void {
    searchQuery.value = '';
    modalityFilter.value = 'all';
    statusFilter.value = 'all';
}

function selectKpiFilter(
    tab: DoctorTabKey,
    modality: DoctorModalityFilter = 'all',
    status = 'all',
): void {
    activeTab.value = tab;
    modalityFilter.value = modality;
    statusFilter.value = status;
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

function navigateToDate(targetDate: string): void {
    if (!props.allowDatePicker || !targetDate) {
        return;
    }

    isRefreshing.value = true;
    refreshError.value = null;

    router.get(
        doctorDashboardBaseUrl.value,
        { date: targetDate },
        {
            preserveScroll: true,
            preserveState: true,
            only: reloadOnlyKeys,
            onError: () => {
                refreshError.value =
                    'No se pudo cargar la agenda para la fecha seleccionada.';
            },
            onFinish: () => {
                isRefreshing.value = false;
            },
        },
    );
}

function shiftDate(offsetDays: number): void {
    const base = props.selectedDate || props.clinicToday;
    if (!base) {
        return;
    }

    const parts = base.split('-').map(Number);
    if (parts.length !== 3 || parts.some(Number.isNaN)) {
        return;
    }

    const dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
    dt.setUTCDate(dt.getUTCDate() + offsetDays);
    const iso = dt.toISOString().slice(0, 10);
    navigateToDate(iso);
}

function handleAssignStatus(
    booking: DoctorBookingItem,
    status: DoctorAssignableStatus,
): void {
    if (isBookingBusy(booking.id)) {
        return;
    }

    const labels: Record<DoctorAssignableStatus, string> = {
        confirmed: 'Confirmada',
        preconsultation: 'Preconsulta',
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

function handleOpenVideo(booking: DoctorBookingItem): void {
    if (isBookingBusy(booking.id) || !booking.canOpenVideoRoom) {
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

function handleOpenConsultation(booking: DoctorBookingItem): void {
    if (isBookingBusy(booking.id) || !booking.canOpenConsultation) {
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
    booking: DoctorBookingItem,
    tab: 'details' | 'audit' = 'details',
): void {
    bookingToInspect.value = {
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
        isRescheduled: false,
        rescheduledAt: null,
        canConfirm: booking.canAssignConfirmed,
        canToggleCheckIn: false,
        canSendToPreconsultation: booking.canAssignPreconsultation,
        canCallPatient: false,
        canMarkDeferred: false,
        canReschedule: false,
        canCancel: false,
        canAssignArrivalOrder: false,
    };
    detailSheetInitialTab.value = tab;
    detailSheetOpen.value = true;
}

function statusBadgeClass(tone: string | undefined): string {
    switch (tone) {
        case 'success':
            return 'is-success';
        case 'primary':
            return 'is-primary';
        case 'warning':
            return 'is-warning';
        case 'danger':
            return 'is-danger';
        default:
            return 'is-neutral';
    }
}
</script>

<template>
    <div class="crud-page clinic-overflow-x-clip doctor-layered-page">
        <Head :title="pageTitle" />

        <!-- Cabecera contextual -->
        <header class="app-surface-card doctor-layered-header">
            <div class="doctor-layered-header-left">
                <div class="doctor-layered-title-row">
                    <h1 class="doctor-layered-title clinic-text-page mb-0">
                        {{ pageTitle }}
                    </h1>
                    <span
                        v-if="branchLabel"
                        class="doctor-layered-badge clinic-text-xs"
                    >
                        <Building2 :size="13" aria-hidden="true" />
                        <span>{{ branchLabel }}</span>
                    </span>
                    <span
                        v-if="doctorBadgeLabel"
                        class="doctor-layered-badge is-doctor clinic-text-xs"
                    >
                        <Stethoscope :size="13" aria-hidden="true" />
                        <span>{{ doctorBadgeLabel }}</span>
                    </span>
                </div>

                <div class="doctor-layered-meta-row">
                    <p
                        v-if="displayDateLabel"
                        class="doctor-layered-subtitle clinic-text-sm clinic-tabular mb-0"
                    >
                        <Calendar :size="14" aria-hidden="true" />
                        <span>{{ displayDateLabel }}</span>
                    </p>
                    <p class="doctor-layered-desc clinic-text-xs mb-0">
                        {{ pageSubtitle }}
                    </p>
                </div>
            </div>

            <div class="doctor-layered-header-actions">
                <!-- Selector de fecha (habilitado en /doctor-dashboard) -->
                <div
                    v-if="allowDatePicker"
                    class="doctor-date-picker"
                    role="group"
                    aria-label="Seleccionar fecha de agenda"
                >
                    <button
                        type="button"
                        class="doctor-layered-icon-btn"
                        aria-label="Día anterior"
                        @click="shiftDate(-1)"
                    >
                        <ChevronLeft :size="16" aria-hidden="true" />
                    </button>
                    <input
                        v-model="dateInputValue"
                        type="date"
                        class="form-control doctor-date-input clinic-tabular"
                        aria-label="Fecha de agenda"
                        @change="navigateToDate(dateInputValue)"
                    />
                    <button
                        type="button"
                        class="doctor-layered-icon-btn"
                        aria-label="Día siguiente"
                        @click="shiftDate(1)"
                    >
                        <ChevronRight :size="16" aria-hidden="true" />
                    </button>
                    <button
                        v-if="!isSelectedToday && clinicToday"
                        type="button"
                        class="doctor-layered-today-btn clinic-text-xs"
                        @click="navigateToDate(clinicToday)"
                    >
                        Hoy
                    </button>
                </div>

                <div class="doctor-layered-search-wrap">
                    <Search
                        :size="15"
                        class="doctor-layered-search-icon"
                        aria-hidden="true"
                    />
                    <input
                        v-model="searchQuery"
                        type="search"
                        class="form-control doctor-layered-search-input"
                        placeholder="Buscar paciente, cédula o motivo..."
                        aria-label="Buscar paciente, cédula o motivo"
                    />
                </div>

                <TooltipProvider :delay-duration="150">
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                id="doctor-refresh-btn"
                                type="button"
                                class="doctor-layered-icon-btn"
                                :disabled="isRefreshing"
                                :aria-busy="isRefreshing"
                                :aria-label="
                                    isRefreshing
                                        ? 'Actualizando...'
                                        : 'Actualizar'
                                "
                                @click="handleRefresh"
                            >
                                <RefreshCw
                                    :size="16"
                                    :class="{
                                        'doctor-layered-spin': isRefreshing,
                                    }"
                                    aria-hidden="true"
                                />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent side="bottom" :side-offset="6">
                            {{
                                isRefreshing ? 'Actualizando...' : 'Actualizar'
                            }}
                        </TooltipContent>
                    </Tooltip>
                </TooltipProvider>

                <Link
                    v-if="canAccessTelemedicine"
                    :href="telemedicineUrl"
                    class="doctor-nav-cta is-video"
                >
                    <Video :size="15" aria-hidden="true" />
                    <span>Telemedicina</span>
                </Link>

                <Link
                    v-if="canAccessMedicalConsultation"
                    :href="medicalConsultationUrl"
                    class="doctor-nav-cta is-primary"
                >
                    <Stethoscope :size="15" aria-hidden="true" />
                    <span>Consulta Médica</span>
                </Link>
            </div>
        </header>

        <!-- Aviso si el usuario no tiene perfil médico vinculado -->
        <div
            v-if="!facilityContext.hasDoctorProfile"
            role="status"
            class="doctor-layered-warning clinic-text-sm"
        >
            <AlertCircle :size="18" aria-hidden="true" />
            <span>
                Tu cuenta aún no tiene un perfil médico vinculado. Solicita al
                administrador asociar tu usuario en el módulo de Doctores para
                visualizar tu agenda.
            </span>
        </div>

        <!-- Error de recarga -->
        <Transition name="doctor-layered-fade">
            <div
                v-if="refreshError"
                role="alert"
                class="doctor-layered-error clinic-text-sm"
            >
                <AlertCircle :size="17" aria-hidden="true" />
                <span>{{ refreshError }}</span>
                <button
                    type="button"
                    class="doctor-layered-error-retry clinic-text-xs"
                    :disabled="isRefreshing"
                    @click="handleRefresh"
                >
                    Reintentar
                </button>
            </div>
        </Transition>

        <!-- 4 KPIs superiores clicables -->
        <section
            aria-label="Indicadores de atención médica"
            class="row g-3"
        >
            <div class="col-12 col-sm-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card doctor-layered-kpi"
                    :class="{
                        'is-active':
                            activeTab === 'consultation' &&
                            modalityFilter === 'all' &&
                            statusFilter === 'all',
                    }"
                    @click="selectKpiFilter('consultation', 'all', 'all')"
                >
                    <div class="doctor-layered-kpi-body">
                        <span class="doctor-layered-kpi-title clinic-text-sm">
                            Pacientes de Hoy
                        </span>
                        <span
                            class="doctor-layered-kpi-metric clinic-text-hero clinic-tabular is-primary"
                        >
                            {{ kpis.todayTotal }}
                        </span>
                        <span class="doctor-layered-kpi-caption clinic-text-xs">
                            {{ kpis.inPersonToday }} presenciales,
                            {{ kpis.videoToday }} videollamadas
                        </span>
                    </div>
                    <span
                        class="doctor-layered-kpi-icon is-primary"
                        aria-hidden="true"
                    >
                        <CalendarCheck :size="24" />
                    </span>
                </button>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card doctor-layered-kpi"
                    :class="{
                        'is-active':
                            activeTab === 'consultation' &&
                            statusFilter === 'in_consultation',
                    }"
                    @click="
                        selectKpiFilter(
                            'consultation',
                            'all',
                            'in_consultation',
                        )
                    "
                >
                    <div class="doctor-layered-kpi-body">
                        <span class="doctor-layered-kpi-title clinic-text-sm">
                            En Consulta y Listos
                        </span>
                        <span
                            class="doctor-layered-kpi-metric clinic-text-hero clinic-tabular is-success"
                        >
                            {{ kpis.consultationTabCount }}
                        </span>
                        <span class="doctor-layered-kpi-caption clinic-text-xs">
                            {{ kpis.inConsultationCount }} en consulta,
                            {{ kpis.readyForConsultationCount }} listos
                        </span>
                    </div>
                    <span
                        class="doctor-layered-kpi-icon is-success"
                        aria-hidden="true"
                    >
                        <Stethoscope :size="24" />
                    </span>
                </button>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card doctor-layered-kpi"
                    :class="{
                        'is-active':
                            activeTab === 'consultation' &&
                            modalityFilter === 'video',
                    }"
                    @click="selectKpiFilter('consultation', 'video', 'all')"
                >
                    <div class="doctor-layered-kpi-body">
                        <span class="doctor-layered-kpi-title clinic-text-sm">
                            Videollamadas Hoy
                        </span>
                        <span
                            class="doctor-layered-kpi-metric clinic-text-hero clinic-tabular is-info"
                        >
                            {{ kpis.videoToday }}
                        </span>
                        <span class="doctor-layered-kpi-caption clinic-text-xs">
                            Acceso directo a Telemedicina
                        </span>
                    </div>
                    <span
                        class="doctor-layered-kpi-icon is-info"
                        aria-hidden="true"
                    >
                        <Video :size="24" />
                    </span>
                </button>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card doctor-layered-kpi"
                    :class="{ 'is-active': activeTab === 'management' }"
                    @click="selectKpiFilter('management', 'all', 'all')"
                >
                    <div class="doctor-layered-kpi-body">
                        <span class="doctor-layered-kpi-title clinic-text-sm">
                            Gestión de Citas
                        </span>
                        <span
                            class="doctor-layered-kpi-metric clinic-text-hero clinic-tabular is-warning"
                        >
                            {{ kpis.pendingManagementCount }}
                        </span>
                        <span class="doctor-layered-kpi-caption clinic-text-xs">
                            {{ kpis.pendingConfirmationCount }} por confirmar,
                            {{ kpis.preconsultationCount }} en preconsulta
                        </span>
                    </div>
                    <span
                        class="doctor-layered-kpi-icon is-warning"
                        aria-hidden="true"
                    >
                        <ClipboardCheck :size="24" />
                    </span>
                </button>
            </div>
        </section>

        <!-- Barra de 3 pestañas -->
        <nav
            class="doctor-layered-tabs"
            aria-label="Vistas del panel médico"
            role="tablist"
        >
            <button
                type="button"
                role="tab"
                class="doctor-layered-tab"
                :class="{ 'is-active': activeTab === 'consultation' }"
                :aria-selected="activeTab === 'consultation'"
                @click="activeTab = 'consultation'"
            >
                <span>
                    En Consulta y Listos ({{ consultationBookings.length }})
                </span>
            </button>

            <button
                type="button"
                role="tab"
                class="doctor-layered-tab"
                :class="{ 'is-active': activeTab === 'management' }"
                :aria-selected="activeTab === 'management'"
                @click="activeTab = 'management'"
            >
                <span>Gestión de Citas</span>
                <span class="doctor-layered-tab-badge clinic-tabular">
                    {{ managementBookings.length }}
                </span>
            </button>

            <button
                type="button"
                role="tab"
                class="doctor-layered-tab"
                :class="{ 'is-active': activeTab === 'history' }"
                :aria-selected="activeTab === 'history'"
                @click="activeTab = 'history'"
            >
                <span>
                    Finalizadas e Historial ({{ historyBookings.length }})
                </span>
            </button>
        </nav>

        <!-- Toolbar de filtros + alternador Cuadrícula / Lista -->
        <section
            aria-label="Filtros y modo de visualización"
            class="doctor-layered-toolbar"
        >
            <div class="doctor-layered-toolbar-search">
                <Search
                    :size="15"
                    class="doctor-layered-search-icon"
                    aria-hidden="true"
                />
                <input
                    v-model="searchQuery"
                    type="search"
                    class="form-control doctor-layered-search-input"
                    placeholder="Filtrar en esta pestaña..."
                    aria-label="Filtrar en esta pestaña"
                />
            </div>

            <div class="doctor-layered-toolbar-controls">
                <select
                    v-model="modalityFilter"
                    class="form-select doctor-layered-select"
                    aria-label="Filtrar por modalidad"
                >
                    <option value="all">Todas las Modalidades</option>
                    <option value="in_person">Presencial</option>
                    <option value="video">Videollamada</option>
                    <option value="laboratory">Laboratorio</option>
                </select>

                <select
                    v-model="statusFilter"
                    class="form-select doctor-layered-select"
                    aria-label="Filtrar por estado"
                >
                    <option
                        v-for="opt in statusOptionsForTab"
                        :key="opt.value"
                        :value="opt.value"
                    >
                        {{ opt.label }}
                    </option>
                </select>

                <div
                    class="doctor-layered-view-toggle"
                    role="group"
                    aria-label="Alternar vista entre cuadrícula y lista"
                >
                    <button
                        type="button"
                        class="doctor-layered-view-btn"
                        :class="{ 'is-active': viewMode === 'grid' }"
                        :aria-pressed="viewMode === 'grid'"
                        aria-label="Vista en cuadrícula"
                        title="Vista en cuadrícula"
                        @click="viewMode = 'grid'"
                    >
                        <LayoutGrid :size="16" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="doctor-layered-view-btn"
                        :class="{ 'is-active': viewMode === 'list' }"
                        :aria-pressed="viewMode === 'list'"
                        aria-label="Vista en lista"
                        title="Vista en lista"
                        @click="viewMode = 'list'"
                    >
                        <List :size="16" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </section>

        <!-- Contenido principal -->
        <section
            aria-label="Listado de pacientes"
            :aria-busy="isRefreshing"
            class="doctor-layered-content"
        >
            <!-- Skeleton de carga -->
            <div v-if="isRefreshing" class="row g-3" aria-hidden="true">
                <div
                    v-for="idx in 6"
                    :key="`doc-skel-${idx}`"
                    class="col-12 col-md-6 col-xl-4"
                >
                    <div class="app-surface-card doctor-layered-skeleton-card">
                        <div class="doctor-skel-row">
                            <span class="clinic-skeleton doctor-skel-pill" />
                            <span class="clinic-skeleton doctor-skel-pill-sm" />
                        </div>
                        <div class="doctor-skel-patient">
                            <span class="clinic-skeleton doctor-skel-avatar" />
                            <div class="doctor-skel-lines">
                                <span class="clinic-skeleton doctor-skel-name" />
                                <span class="clinic-skeleton doctor-skel-meta" />
                            </div>
                        </div>
                        <span class="clinic-skeleton doctor-skel-bar" />
                        <span class="clinic-skeleton doctor-skel-btn" />
                    </div>
                </div>
            </div>

            <!-- Estado vacío -->
            <div
                v-else-if="filteredBookings.length === 0"
                class="app-surface-card doctor-layered-empty"
            >
                <span class="doctor-layered-empty-icon" aria-hidden="true">
                    <Users :size="26" />
                </span>
                <h2 class="doctor-layered-empty-title clinic-text-title mb-0">
                    Sin pacientes para mostrar
                </h2>
                <p class="doctor-layered-empty-desc clinic-text-sm mb-0">
                    {{
                        hasActiveFilters
                            ? 'Ninguna cita coincide con los filtros activos. Prueba limpiando la búsqueda.'
                            : activeTab === 'consultation'
                              ? 'No hay pacientes en consulta, listos ni videollamadas activas para esta fecha.'
                              : activeTab === 'management'
                                ? 'No hay citas pendientes por confirmar o en preconsulta.'
                                : 'No hay consultas finalizadas o canceladas en esta fecha.'
                    }}
                </p>
                <div class="doctor-layered-empty-actions">
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="doctor-empty-btn is-outline"
                        @click="clearFilters"
                    >
                        <RotateCcw :size="15" aria-hidden="true" />
                        <span>Limpiar filtros</span>
                    </button>
                    <button
                        v-if="activeTab === 'consultation' && managementBookings.length > 0"
                        type="button"
                        class="doctor-empty-btn is-primary"
                        @click="activeTab = 'management'"
                    >
                        <ClipboardCheck :size="15" aria-hidden="true" />
                        <span>Ir a Gestión de Citas ({{ managementBookings.length }})</span>
                    </button>
                    <button
                        type="button"
                        class="doctor-empty-btn is-outline"
                        :disabled="isRefreshing"
                        @click="handleRefresh"
                    >
                        <RefreshCw :size="15" aria-hidden="true" />
                        <span>Actualizar</span>
                    </button>
                </div>
            </div>

            <!-- Vista Cuadrícula Bootstrap (por defecto) -->
            <div v-else-if="viewMode === 'grid'" class="row g-3">
                <div
                    v-for="booking in filteredBookings"
                    :key="booking.id"
                    class="col-12 col-md-6 col-xl-4"
                >
                    <DoctorLayeredPatientCard
                        :booking="booking"
                        :tab="activeTab"
                        :is-busy="isBookingBusy(booking.id)"
                        :can-view-audit="isSuperuser"
                        @open-video="handleOpenVideo"
                        @open-consultation="handleOpenConsultation"
                        @assign-status="handleAssignStatus"
                        @view-details="(b) => openDetailSheet(b, 'details')"
                        @view-audit="(b) => openDetailSheet(b, 'audit')"
                    />
                </div>
            </div>

            <!-- Vista Lista alternativa -->
            <div v-else class="doctor-layered-list">
                <article
                    v-for="booking in filteredBookings"
                    :key="booking.id"
                    class="app-surface-card doctor-list-row"
                    :class="{
                        'is-in-consultation':
                            booking.status === 'in_consultation',
                        'is-video': booking.isVideo,
                    }"
                >
                    <div class="doctor-list-leading">
                        <span
                            class="doctor-list-modality clinic-text-xs"
                            :class="
                                booking.isVideo
                                    ? 'is-video'
                                    : booking.modality === 'laboratory'
                                      ? 'is-lab'
                                      : 'is-in-person'
                            "
                        >
                            <Video
                                v-if="booking.isVideo"
                                :size="13"
                                aria-hidden="true"
                            />
                            <FlaskConical
                                v-else-if="booking.modality === 'laboratory'"
                                :size="13"
                                aria-hidden="true"
                            />
                            <Stethoscope v-else :size="13" aria-hidden="true" />
                            <span>{{ booking.modalityLabel }}</span>
                        </span>

                        <span class="doctor-list-time clinic-text-xs clinic-tabular">
                            <Clock :size="12" aria-hidden="true" />
                            <span>
                                {{
                                    booking.arrivalOrder !== null
                                        ? `Turno #${booking.arrivalOrder}`
                                        : booking.isFuture &&
                                            booking.appointmentDateFormatted
                                          ? `${booking.appointmentDateFormatted} · ${booking.formattedTime}`
                                          : booking.formattedTime
                                }}
                            </span>
                        </span>
                    </div>

                    <div class="doctor-list-main">
                        <div class="doctor-list-title-row">
                            <strong class="doctor-list-name clinic-text-base">
                                {{ booking.patientName }}
                            </strong>
                            <span
                                class="doctor-list-status clinic-text-xs"
                                :class="
                                    statusBadgeClass(booking.statusBadge?.tone)
                                "
                            >
                                {{
                                    booking.statusBadge?.label ||
                                    booking.statusLabel
                                }}
                            </span>
                        </div>
                        <p class="doctor-list-meta clinic-text-xs mb-0">
                            <span class="clinic-tabular">
                                {{ booking.documentId }}
                            </span>
                            <span>·</span>
                            <span>{{ booking.specialtyName }}</span>
                            <span>·</span>
                            <span>{{ booking.roomLabel }}</span>
                        </p>
                    </div>

                    <div class="doctor-list-actions">
                        <template v-if="activeTab === 'consultation'">
                            <button
                                v-if="booking.isVideo"
                                type="button"
                                class="doctor-list-btn is-video"
                                :disabled="
                                    isBookingBusy(booking.id) ||
                                    !booking.canOpenVideoRoom
                                "
                                @click="handleOpenVideo(booking)"
                            >
                                <Video :size="14" aria-hidden="true" />
                                <span>Abrir Videollamada</span>
                            </button>
                            <button
                                v-else
                                type="button"
                                class="doctor-list-btn is-primary"
                                :disabled="
                                    isBookingBusy(booking.id) ||
                                    !booking.canOpenConsultation
                                "
                                @click="handleOpenConsultation(booking)"
                            >
                                <Stethoscope :size="14" aria-hidden="true" />
                                <span>
                                    {{
                                        booking.status === 'in_consultation'
                                            ? 'Continuar'
                                            : 'Iniciar'
                                    }}
                                </span>
                            </button>

                            <button
                                v-if="booking.canComplete"
                                type="button"
                                class="doctor-list-btn is-outline"
                                :disabled="isBookingBusy(booking.id)"
                                @click="
                                    handleAssignStatus(booking, 'completed')
                                "
                            >
                                <CheckCircle2 :size="14" aria-hidden="true" />
                                <span>Finalizar</span>
                            </button>
                        </template>

                        <template v-else-if="activeTab === 'management'">
                            <button
                                type="button"
                                class="doctor-list-btn is-outline"
                                :disabled="
                                    isBookingBusy(booking.id) ||
                                    !booking.canAssignConfirmed
                                "
                                @click="
                                    handleAssignStatus(booking, 'confirmed')
                                "
                            >
                                Confirmada
                            </button>
                            <button
                                type="button"
                                class="doctor-list-btn is-outline"
                                :disabled="
                                    isBookingBusy(booking.id) ||
                                    !booking.canAssignPreconsultation
                                "
                                @click="
                                    handleAssignStatus(
                                        booking,
                                        'preconsultation',
                                    )
                                "
                            >
                                Preconsulta
                            </button>
                            <button
                                type="button"
                                class="doctor-list-btn is-primary"
                                :disabled="
                                    isBookingBusy(booking.id) ||
                                    !booking.canAssignInConsultation
                                "
                                @click="
                                    handleAssignStatus(
                                        booking,
                                        'in_consultation',
                                    )
                                "
                            >
                                Consulta
                            </button>
                        </template>

                        <button
                            type="button"
                            class="doctor-list-btn is-icon"
                            :aria-label="`Ver detalles de ${booking.patientName}`"
                            @click="openDetailSheet(booking, 'details')"
                        >
                            <FileText :size="15" aria-hidden="true" />
                        </button>
                    </div>
                </article>
            </div>
        </section>

        <!-- Sheet de detalles y auditoría reutilizado -->
        <BookingDetailSheet
            v-model:open="detailSheetOpen"
            :booking="bookingToInspect"
            :initial-tab="detailSheetInitialTab"
            :can-view-audit="isSuperuser"
            :details-url-resolver="resolveBookingDetailsUrl"
        />

        <!-- Toast flotante -->
        <Transition name="doctor-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="doctor-toast"
                :class="toastTone === 'error' ? 'is-error' : 'is-success'"
            >
                <span class="doctor-toast-icon" aria-hidden="true">
                    <XCircle v-if="toastTone === 'error'" :size="18" />
                    <CheckCircle2 v-else :size="18" />
                </span>
                <div class="doctor-toast-copy">
                    <strong class="clinic-text-sm">{{ toastTitle }}</strong>
                    <span class="clinic-text-xs">{{ toastMessage }}</span>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.doctor-layered-page {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
    padding: clamp(1rem, 2vw, 1.5rem);
    min-width: 0;
}

.doctor-layered-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.9rem 1.25rem;
    padding: 1rem 1.25rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
}

.doctor-layered-header-left {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
}

.doctor-layered-title-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.doctor-layered-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.2;
}

.doctor-layered-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.6rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.doctor-layered-badge.is-doctor {
    border-color: var(--bs-info-border-subtle);
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
}

.doctor-layered-meta-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem 0.9rem;
}

.doctor-layered-subtitle {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-emphasis-color);
    font-weight: 600;
}

.doctor-layered-desc {
    color: var(--bs-secondary-color);
}

.doctor-layered-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.55rem;
    min-width: 0;
}

.doctor-date-picker {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.doctor-date-input {
    min-height: 2.75rem;
    max-width: 10.5rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-input-bg);
}

.doctor-layered-today-btn {
    min-height: 2.75rem;
    padding: 0 0.75rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 700;
    cursor: pointer;
}

.doctor-layered-search-wrap,
.doctor-layered-toolbar-search {
    position: relative;
    min-width: 0;
    flex: 1 1 14rem;
}

.doctor-layered-search-icon {
    position: absolute;
    top: 50%;
    inset-inline-start: 0.85rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.doctor-layered-search-input {
    min-height: 2.75rem;
    padding-inline-start: 2.35rem;
    padding-inline-end: 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-input-bg);
}

.doctor-layered-search-input:focus-visible,
.doctor-date-input:focus-visible,
.doctor-layered-select:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctor-layered-icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.75rem;
    min-height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
    color: var(--bs-emphasis-color);
    cursor: pointer;
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        border-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth);
}

.doctor-layered-icon-btn:hover:not(:disabled) {
    border-color: var(--bs-primary);
    color: var(--bs-primary);
}

.doctor-layered-icon-btn:focus-visible,
.doctor-layered-today-btn:focus-visible,
.doctor-layered-view-btn:focus-visible,
.doctor-empty-btn:focus-visible,
.doctor-list-btn:focus-visible,
.doctor-nav-cta:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctor-layered-icon-btn:active:not(:disabled),
.doctor-layered-today-btn:active:not(:disabled),
.doctor-layered-view-btn:active:not(:disabled),
.doctor-empty-btn:active:not(:disabled),
.doctor-list-btn:active:not(:disabled),
.doctor-nav-cta:active {
    transform: scale(0.985);
}

.doctor-nav-cta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.75rem;
    padding: 0 0.95rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid transparent;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        border-color 160ms var(--clinic-ease-smooth),
        transform 150ms var(--clinic-ease-out);
}

.doctor-nav-cta.is-primary {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--bs-white);
}

.doctor-nav-cta.is-primary:hover {
    filter: brightness(0.95);
    transform: translate3d(0, -1px, 0);
}

.doctor-nav-cta.is-video {
    background-color: var(--bs-info-bg-subtle);
    border-color: var(--bs-info-border-subtle);
    color: var(--bs-info-text-emphasis);
}

.doctor-nav-cta.is-video:hover {
    background-color: var(--bs-info);
    color: var(--bs-dark);
    transform: translate3d(0, -1px, 0);
}

.doctor-layered-warning,
.doctor-layered-error {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem;
    padding: 0.75rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doctor-layered-error {
    border-color: var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.doctor-layered-error-retry {
    margin-inline-start: auto;
    min-height: 2.25rem;
    padding: 0 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid currentColor;
    background-color: transparent;
    color: inherit;
    font-weight: 600;
    cursor: pointer;
}

/* KPIs */
.doctor-layered-kpi {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    width: 100%;
    height: 100%;
    padding: 1rem 1.15rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
    text-align: start;
    cursor: pointer;
    transition:
        border-color 180ms var(--clinic-ease-smooth),
        box-shadow 180ms var(--clinic-ease-smooth),
        transform 160ms var(--clinic-ease-out);
}

.doctor-layered-kpi:hover {
    border-color: var(--bs-primary-border-subtle);
    transform: translate3d(0, -1px, 0);
}

.doctor-layered-kpi.is-active {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 1px var(--bs-primary);
}

.doctor-layered-kpi:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctor-layered-kpi-body {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
}

.doctor-layered-kpi-title {
    font-weight: 600;
    color: var(--bs-secondary-color);
}

.doctor-layered-kpi-metric {
    font-weight: 800;
    line-height: 1.05;
    color: var(--bs-emphasis-color);
}

.doctor-layered-kpi-metric.is-primary {
    color: var(--bs-primary);
}

.doctor-layered-kpi-metric.is-success {
    color: var(--bs-success-text-emphasis);
}

.doctor-layered-kpi-metric.is-info {
    color: var(--bs-info-text-emphasis);
}

.doctor-layered-kpi-metric.is-warning {
    color: var(--bs-warning-text-emphasis);
}

.doctor-layered-kpi-caption {
    color: var(--bs-secondary-color);
}

.doctor-layered-kpi-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3rem;
    height: 3rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid transparent;
}

.doctor-layered-kpi-icon.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-layered-kpi-icon.is-success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.doctor-layered-kpi-icon.is-info {
    background-color: var(--bs-info-bg-subtle);
    border-color: var(--bs-info-border-subtle);
    color: var(--bs-info-text-emphasis);
}

.doctor-layered-kpi-icon.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

/* Tabs */
.doctor-layered-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    padding: 0.35rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
}

.doctor-layered-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    flex: 1 1 12rem;
    min-height: 2.75rem;
    padding: 0.45rem 0.9rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid transparent;
    background-color: transparent;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth),
        border-color 160ms var(--clinic-ease-smooth);
}

.doctor-layered-tab:hover:not(.is-active) {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-emphasis-color);
}

.doctor-layered-tab.is-active {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--bs-white);
}

.doctor-layered-tab:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctor-layered-tab-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.5rem;
    height: 1.5rem;
    padding: 0 0.4rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doctor-layered-tab.is-active .doctor-layered-tab-badge {
    background-color: rgba(var(--bs-white-rgb), 0.24);
    color: var(--bs-white);
}

/* Toolbar */
.doctor-layered-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.doctor-layered-toolbar-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.55rem;
}

.doctor-layered-select {
    min-height: 2.75rem;
    min-width: 11.5rem;
    flex: 1 1 11.5rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-input-bg);
}

.doctor-layered-view-toggle {
    display: inline-flex;
    padding: 0.2rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
}

.doctor-layered-view-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.5rem;
    min-height: 2.5rem;
    border-radius: var(--bs-border-radius);
    border: 0;
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
}

.doctor-layered-view-btn.is-active {
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

/* Skeleton */
.doctor-layered-skeleton-card {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    padding: 1rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
}

.doctor-skel-row {
    display: flex;
    justify-content: space-between;
    gap: 0.5rem;
}

.doctor-skel-pill {
    width: 6rem;
    height: 1.4rem;
    border-radius: 9999px;
}

.doctor-skel-pill-sm {
    width: 4.5rem;
    height: 1.4rem;
    border-radius: 9999px;
}

.doctor-skel-patient {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.doctor-skel-avatar {
    width: 3rem;
    height: 3rem;
    border-radius: 9999px;
    flex-shrink: 0;
}

.doctor-skel-lines {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    flex: 1 1 auto;
}

.doctor-skel-name {
    width: 65%;
    height: 1rem;
    border-radius: var(--bs-border-radius);
}

.doctor-skel-meta {
    width: 45%;
    height: 0.85rem;
    border-radius: var(--bs-border-radius);
}

.doctor-skel-bar {
    width: 100%;
    height: 2.5rem;
    border-radius: var(--bs-border-radius-lg);
}

.doctor-skel-btn {
    width: 100%;
    height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
}

/* Empty state */
.doctor-layered-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 0.65rem;
    padding: 3rem 1.5rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
}

.doctor-layered-empty-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3.5rem;
    height: 3.5rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-layered-empty-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doctor-layered-empty-desc {
    max-width: 30rem;
    color: var(--bs-secondary-color);
}

.doctor-layered-empty-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.55rem;
    margin-top: 0.35rem;
}

.doctor-empty-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    min-height: 2.75rem;
    padding: 0 1rem;
    border-radius: var(--bs-border-radius-lg);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    cursor: pointer;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
    color: var(--bs-emphasis-color);
}

.doctor-empty-btn.is-primary {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

/* List view */
.doctor-layered-list {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.doctor-list-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem 1rem;
    padding: 0.9rem 1.05rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
}

.doctor-list-row.is-in-consultation {
    border-color: var(--bs-success-border-subtle);
    box-shadow: inset 3px 0 0 var(--bs-success);
}

.doctor-list-row.is-video:not(.is-in-consultation) {
    border-color: var(--bs-info-border-subtle);
}

.doctor-list-leading {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    min-width: 9rem;
}

.doctor-list-modality {
    display: inline-flex;
    align-self: flex-start;
    align-items: center;
    gap: 0.3rem;
    padding: 0.2rem 0.55rem;
    border-radius: 9999px;
    font-weight: 700;
    border: 1px solid transparent;
}

.doctor-list-modality.is-video {
    background-color: var(--bs-info-bg-subtle);
    border-color: var(--bs-info-border-subtle);
    color: var(--bs-info-text-emphasis);
}

.doctor-list-modality.is-in-person {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-list-modality.is-lab {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-emphasis-color);
}

.doctor-list-time {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    color: var(--bs-secondary-color);
    font-weight: 600;
}

.doctor-list-main {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    flex: 1 1 14rem;
    min-width: 0;
}

.doctor-list-title-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.doctor-list-name {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doctor-list-status {
    padding: 0.15rem 0.5rem;
    border-radius: 9999px;
    font-weight: 700;
    border: 1px solid transparent;
}

.doctor-list-status.is-success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.doctor-list-status.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-list-status.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doctor-list-status.is-danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.doctor-list-status.is-neutral {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.doctor-list-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.3rem;
    color: var(--bs-secondary-color);
}

.doctor-list-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.doctor-list-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    min-height: 2.5rem;
    padding: 0 0.75rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
    color: var(--bs-emphasis-color);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
}

.doctor-list-btn.is-primary {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--bs-white);
}

.doctor-list-btn.is-video {
    background-color: var(--bs-info);
    border-color: var(--bs-info);
    color: var(--bs-dark);
}

.doctor-list-btn.is-icon {
    min-width: 2.5rem;
    padding: 0;
}

.doctor-list-btn:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

/* Toast */
.doctor-toast {
    position: fixed;
    inset-inline-end: 1.25rem;
    inset-block-end: 1.25rem;
    z-index: 1080;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    max-width: 24rem;
    padding: 0.85rem 1rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-overlay-bg);
    box-shadow: var(--bs-box-shadow-lg);
}

.doctor-toast-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 9999px;
    flex-shrink: 0;
}

.doctor-toast.is-success .doctor-toast-icon {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.doctor-toast.is-error .doctor-toast-icon {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.doctor-toast-copy {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

@keyframes doctor-spin {
    to {
        transform: rotate(360deg);
    }
}

.doctor-layered-spin {
    animation: doctor-spin 0.8s linear infinite;
}

.doctor-layered-fade-enter-active,
.doctor-layered-fade-leave-active,
.doctor-toast-enter-active,
.doctor-toast-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.doctor-layered-fade-enter-from,
.doctor-layered-fade-leave-to,
.doctor-toast-enter-from,
.doctor-toast-leave-to {
    opacity: 0;
    transform: translate3d(0, 8px, 0);
}

@media (max-width: 575.98px) {
    .doctor-layered-view-btn,
    .doctor-list-btn {
        min-height: 2.75rem;
    }

    .doctor-list-btn.is-icon {
        min-width: 2.75rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .doctor-layered-kpi,
    .doctor-layered-tab,
    .doctor-layered-icon-btn,
    .doctor-nav-cta,
    .doctor-layered-fade-enter-active,
    .doctor-layered-fade-leave-active,
    .doctor-toast-enter-active,
    .doctor-toast-leave-active {
        transition: none;
    }

    .doctor-layered-spin {
        animation: none;
    }
}

@media (prefers-reduced-transparency: reduce) {
    .doctor-layered-header,
    .doctor-layered-kpi,
    .doctor-layered-tabs,
    .doctor-layered-empty,
    .doctor-list-row,
    .doctor-toast {
        background-color: var(--bs-body-bg);
        backdrop-filter: none;
    }
}
</style>
