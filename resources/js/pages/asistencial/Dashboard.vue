<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    AlertTriangle,
    Bell,
    Building2,
    Calendar,
    CalendarCheck,
    CalendarSync,
    Check,
    CheckCircle2,
    ChevronDown,
    FileText,
    History,
    LayoutGrid,
    List,
    MoreVertical,
    Plus,
    RefreshCw,
    RotateCcw,
    Search,
    Siren,
    Stethoscope,
    Ticket,
    UserPlus,
    Users,
    X,
    XCircle,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AssistanceLayeredPatientCard from '@/components/assistance_dashboard/AssistanceLayeredPatientCard.vue';
import BookingDetailSheet from '@/components/assistance_dashboard/BookingDetailSheet.vue';
import CancelAppointmentModal from '@/components/assistance_dashboard/CancelAppointmentModal.vue';
import ConfirmArrivalTurnModal from '@/components/assistance_dashboard/ConfirmArrivalTurnModal.vue';
import RescheduleAppointmentModal from '@/components/assistance_dashboard/RescheduleAppointmentModal.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useRoleRouting } from '@/composables/useRoleRouting';
import {
    arriveAndAssign as arriveAndAssignRoute,
    cancel as cancelBookingRoute,
    confirm as confirmBookingRoute,
    reschedule as rescheduleBookingRoute,
} from '@/routes/assistance-dashboard/bookings';
import type {
    AssistanceBookingItem,
    AssistanceDoctorOption,
    AssistanceFacilityContext,
    AssistanceLayeredKpis,
} from '@/types/assistance_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Atención al Paciente',
                href: '/dashboard/asistencial',
            },
        ],
    }),
});

type TabKey = 'agenda' | 'online' | 'history';
type ViewMode = 'grid' | 'list';

const props = withDefaults(
    defineProps<{
        clinicToday?: string;
        clinicTodayFormatted?: string;
        clinicTodayWeekdayFormatted?: string;
        facilityContext?: AssistanceFacilityContext;
        kpis?: AssistanceLayeredKpis;
        agendaBookings?: AssistanceBookingItem[];
        onlinePendingBookings?: AssistanceBookingItem[];
        historyBookings?: AssistanceBookingItem[];
        doctorOptions?: AssistanceDoctorOption[];
    }>(),
    {
        clinicToday: '',
        clinicTodayFormatted: '',
        clinicTodayWeekdayFormatted: '',
        facilityContext: () => ({
            healthCenterName: null,
            branchName: null,
        }),
        kpis: () => ({
            todayTotal: 0,
            confirmedToday: 0,
            pendingArrivalToday: 0,
            onlinePendingCount: 0,
            assignedTurns: 0,
            pendingProfileDataCount: 0,
            attendees: 0,
            completedPatients: 0,
        }),
        agendaBookings: () => [],
        onlinePendingBookings: () => [],
        historyBookings: () => [],
        doctorOptions: () => [],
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

const canRegisterPatient = computed<boolean>(
    () =>
        isSuperuser.value ||
        accessibleModules.value.includes('patient-registration'),
);

const canAccessEmergencyCare = computed<boolean>(
    () =>
        isSuperuser.value || accessibleModules.value.includes('emergency-care'),
);

const canOpenIntakeMenu = computed<boolean>(
    () => canRegisterPatient.value || canAccessEmergencyCare.value,
);

const activeTab = ref<TabKey>('agenda');
const viewMode = ref<ViewMode>('grid');
const searchQuery = ref('');
const selectedDoctorId = ref<string>('all');
const statusFilter = ref<string>('all');

const isRefreshing = ref(false);
const refreshError = ref<string | null>(null);
const busyBookingIds = ref<number[]>([]);

const arrivalModalOpen = ref(false);
const bookingForArrival = ref<AssistanceBookingItem | null>(null);
const arrivalServerError = ref<string | null>(null);
const isArriving = ref(false);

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

const ambulatoryLabel = computed(
    () => props.facilityContext?.branchName?.trim() || '',
);

const todayDateLabel = computed(
    () =>
        props.clinicTodayWeekdayFormatted?.trim() ||
        props.clinicTodayFormatted?.trim() ||
        '',
);

const registerPatientUrl = computed(() => moduleUrl('patient-registration'));
const emergencyCareUrl = computed(() => moduleUrl('emergency-care'));

const statusOptionsForTab = computed<Array<{ value: string; label: string }>>(
    () => {
        if (activeTab.value === 'online') {
            return [
                { value: 'all', label: 'Todas las solicitudes' },
                { value: 'conflict', label: 'Con indisponibilidad médica' },
            ];
        }

        if (activeTab.value === 'history') {
            return [
                { value: 'all', label: 'Todos los cambios' },
                { value: 'rescheduled', label: 'Reprogramadas' },
                { value: 'cancelled', label: 'Canceladas' },
                { value: 'completed', label: 'Finalizadas' },
            ];
        }

        return [
            { value: 'all', label: 'Todos' },
            { value: 'in_room', label: 'Solo en Sala' },
            { value: 'pending_arrival', label: 'Por llegar' },
            { value: 'missing_data', label: 'Faltan datos' },
        ];
    },
);

const rawItemsForTab = computed<AssistanceBookingItem[]>(() => {
    if (activeTab.value === 'online') {
        return props.onlinePendingBookings;
    }

    if (activeTab.value === 'history') {
        return props.historyBookings;
    }

    return props.agendaBookings;
});

const filteredBookings = computed<AssistanceBookingItem[]>(() => {
    const term = searchQuery.value.trim().toLowerCase();
    const docId = selectedDoctorId.value;
    const status = statusFilter.value;

    const list = rawItemsForTab.value.filter((booking) => {
        if (docId !== 'all' && String(booking.doctorId ?? '') !== docId) {
            return false;
        }

        if (activeTab.value === 'agenda') {
            if (status === 'in_room' && booking.arrivalOrder === null) {
                return false;
            }
            if (status === 'pending_arrival' && booking.arrivalOrder !== null) {
                return false;
            }
            if (
                status === 'missing_data' &&
                (booking.profileCompletion ?? 0) >= 100
            ) {
                return false;
            }
        } else if (activeTab.value === 'online') {
            if (status === 'conflict' && !booking.doctorUnavailability) {
                return false;
            }
        } else if (activeTab.value === 'history') {
            if (status !== 'all' && booking.historyCategory !== status) {
                return false;
            }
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
            booking.doctorName,
            booking.specialtyName,
            booking.code,
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();

        return haystack.includes(term);
    });

    if (activeTab.value !== 'agenda') {
        return list;
    }

    // Orden estricto: primero tarjetas con turno asignado (en sala), al final por llegar.
    return [...list].sort((a, b) => {
        const aHasTurn = a.arrivalOrder !== null;
        const bHasTurn = b.arrivalOrder !== null;

        if (aHasTurn !== bHasTurn) {
            return aHasTurn ? -1 : 1;
        }

        if (aHasTurn && bHasTurn) {
            return (a.arrivalOrder ?? 0) - (b.arrivalOrder ?? 0);
        }

        return (a.appointmentTime ?? '').localeCompare(b.appointmentTime ?? '');
    });
});

const hasActiveFilters = computed(
    () =>
        searchQuery.value.trim() !== '' ||
        selectedDoctorId.value !== 'all' ||
        statusFilter.value !== 'all',
);

const footerSummaryText = computed(() => {
    const shown = filteredBookings.value.length;
    const total = rawItemsForTab.value.length;

    if (activeTab.value === 'online') {
        return `Mostrando ${shown} de ${props.kpis.onlinePendingCount} solicitudes online pendientes`;
    }

    if (activeTab.value === 'history') {
        return `Mostrando ${shown} de ${total} movimientos registrados hoy`;
    }

    return `Mostrando ${shown} de ${props.kpis.todayTotal} pacientes hoy · ${props.kpis.assignedTurns} turnos otorgados · ${props.kpis.pendingArrivalToday} pendientes`;
});

const reloadOnlyKeys = [
    'clinicToday',
    'clinicTodayFormatted',
    'clinicTodayWeekdayFormatted',
    'facilityContext',
    'kpis',
    'agendaBookings',
    'onlinePendingBookings',
    'historyBookings',
    'doctorOptions',
];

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
    return (
        Object.values(errors)[0] ||
        'No se pudo completar la acción solicitada.'
    );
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

function notifyDigitalQueueChannel(bookingId: number): void {
    if (typeof BroadcastChannel === 'undefined') {
        return;
    }

    try {
        const channel = new BroadcastChannel('medicalapp-digital-queue');
        channel.postMessage({
            type: 'turn-assigned',
            bookingId,
            at: Date.now(),
        });
        channel.close();
    } catch {
        // Ignore broadcast errors in restricted contexts
    }
}

function selectKpiFilter(tab: TabKey, filter: string): void {
    activeTab.value = tab;
    statusFilter.value = filter;
}

function clearFilters(): void {
    searchQuery.value = '';
    selectedDoctorId.value = 'all';
    statusFilter.value = 'all';
}

function handleRefresh(): void {
    if (isRefreshing.value) {
        return;
    }

    refreshError.value = null;

    router.reload({
        only: reloadOnlyKeys,
        onStart: () => {
            isRefreshing.value = true;
        },
        onError: () => {
            refreshError.value =
                'No se pudieron actualizar los datos de la jornada. Intenta nuevamente.';
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function openArrivalModal(booking: AssistanceBookingItem): void {
    bookingForArrival.value = booking;
    arrivalServerError.value = null;
    arrivalModalOpen.value = true;
}

function handleConfirmArrival(): void {
    const target = bookingForArrival.value;
    if (!target || isArriving.value) {
        return;
    }

    arrivalServerError.value = null;
    isArriving.value = true;
    markBusy(target.id);

    router.post(
        arriveAndAssignRoute({ booking: target.id }).url,
        {},
        {
            preserveScroll: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                arrivalModalOpen.value = false;
                bookingForArrival.value = null;
                notifyDigitalQueueChannel(target.id);
                showToast(
                    'Llegada y turno registrados',
                    `Se registró la llegada de ${target.patientName} en sala.`,
                    'success',
                );
            },
            onError: (errors) => {
                arrivalServerError.value = firstErrorMessage(errors);
            },
            onFinish: () => {
                isArriving.value = false;
                clearBusy(target.id);
            },
        },
    );
}

function handleConfirmOnline(booking: AssistanceBookingItem): void {
    if (isBookingBusy(booking.id)) {
        return;
    }

    markBusy(booking.id);

    router.post(
        confirmBookingRoute({ booking: booking.id }).url,
        {},
        {
            preserveScroll: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                showToast(
                    'Cita confirmada',
                    `La cita de ${booking.patientName} pasó a confirmada.`,
                    'success',
                );
            },
            onError: (errors) => {
                showToast('No se pudo confirmar', firstErrorMessage(errors), 'error');
            },
            onFinish: () => {
                clearBusy(booking.id);
            },
        },
    );
}

function openDetailSheet(
    booking: AssistanceBookingItem,
    tab: 'details' | 'audit' = 'details',
): void {
    bookingToInspect.value = booking;
    detailSheetInitialTab.value = tab;
    detailSheetOpen.value = true;
}

function openRescheduleModal(booking: AssistanceBookingItem): void {
    bookingToReschedule.value = booking;
    rescheduleServerError.value = null;
    rescheduleModalOpen.value = true;
}

function handleRescheduleSubmit(payload: {
    ambulatory_id: number;
    doctor_id: number;
    appointment_date: string;
    appointment_slot_id?: number | null;
    appointment_time?: string | null;
}): void {
    const target = bookingToReschedule.value;
    if (!target || isRescheduling.value) {
        return;
    }

    rescheduleServerError.value = null;
    isRescheduling.value = true;
    markBusy(target.id);

    router.post(rescheduleBookingRoute({ booking: target.id }).url, payload, {
        preserveScroll: true,
        only: reloadOnlyKeys,
        onSuccess: () => {
            rescheduleModalOpen.value = false;
            bookingToReschedule.value = null;
            showToast(
                'Cita reprogramada',
                `Se reprogramó la cita de ${target.patientName}.`,
                'success',
            );
        },
        onError: (errors) => {
            rescheduleServerError.value = firstErrorMessage(errors);
        },
        onFinish: () => {
            isRescheduling.value = false;
            clearBusy(target.id);
        },
    });
}

function openCancelModal(booking: AssistanceBookingItem): void {
    bookingToCancel.value = booking;
    cancelServerError.value = null;
    cancelModalOpen.value = true;
}

function handleCancelSubmit(reason: string): void {
    const target = bookingToCancel.value;
    if (!target || isCancelling.value) {
        return;
    }

    cancelServerError.value = null;
    isCancelling.value = true;
    markBusy(target.id);

    router.post(
        cancelBookingRoute({ booking: target.id }).url,
        { reason },
        {
            preserveScroll: true,
            only: reloadOnlyKeys,
            onSuccess: () => {
                cancelModalOpen.value = false;
                bookingToCancel.value = null;
                showToast(
                    'Cita cancelada',
                    `Se canceló la cita de ${target.patientName}.`,
                    'success',
                );
            },
            onError: (errors) => {
                cancelServerError.value = firstErrorMessage(errors);
            },
            onFinish: () => {
                isCancelling.value = false;
                clearBusy(target.id);
            },
        },
    );
}

function completionToneClass(percent: number): string {
    if (percent >= 80) {
        return 'is-complete';
    }

    if (percent >= 40) {
        return 'is-progress';
    }

    return 'is-low';
}

function clampPct(percent?: number): number {
    return Math.min(100, Math.max(0, Math.round(percent ?? 0)));
}
</script>

<template>
    <div class="crud-page clinic-overflow-x-clip assist-layered-page">
        <Head title="Atención al Paciente · Panel Asistencial" />

        <!-- Cabecera contextual -->
        <header class="app-surface-card assist-layered-header">
            <div class="assist-layered-header-left">
                <h1 class="assist-layered-title clinic-text-page mb-0">
                    Atención al Paciente
                </h1>
                <span
                    v-if="ambulatoryLabel"
                    class="assist-layered-branch-badge clinic-text-xs"
                >
                    <Building2 :size="13" aria-hidden="true" />
                    <span>{{ ambulatoryLabel }}</span>
                </span>
                <p
                    v-if="todayDateLabel"
                    class="assist-layered-subtitle clinic-text-sm clinic-tabular mb-0"
                >
                    <Calendar :size="14" aria-hidden="true" />
                    <span>{{ todayDateLabel }}</span>
                </p>
            </div>

            <div class="assist-layered-header-actions">
                <div class="assist-layered-search-wrap">
                    <Search
                        :size="15"
                        class="assist-layered-search-icon"
                        aria-hidden="true"
                    />
                    <input
                        v-model="searchQuery"
                        type="search"
                        class="form-control assist-layered-search-input"
                        placeholder="Buscar paciente por cédula o nombre..."
                        aria-label="Buscar paciente por cédula o nombre"
                    />
                </div>

                <TooltipProvider :delay-duration="150">
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                id="assist-refresh-btn"
                                type="button"
                                class="assist-layered-icon-btn"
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
                                        'assist-layered-spin': isRefreshing,
                                    }"
                                    aria-hidden="true"
                                />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent side="bottom" :side-offset="6">
                            {{ isRefreshing ? 'Actualizando...' : 'Actualizar' }}
                        </TooltipContent>
                    </Tooltip>
                </TooltipProvider>

                <DropdownMenu v-if="canOpenIntakeMenu">
                    <DropdownMenuTrigger as-child>
                        <button
                            id="assist-new-intake-trigger"
                            type="button"
                            class="assist-intake-trigger"
                            aria-label="Abrir opciones de nuevo ingreso"
                        >
                            <span
                                class="assist-intake-trigger-plus"
                                aria-hidden="true"
                            >
                                <Plus :size="15" :stroke-width="2.5" />
                            </span>
                            <span>Nuevo ingreso</span>
                            <ChevronDown
                                :size="15"
                                class="assist-intake-chevron"
                                aria-hidden="true"
                            />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        :side-offset="8"
                        class="assist-intake-menu"
                    >
                        <DropdownMenuLabel
                            class="assist-intake-menu-label clinic-text-xs"
                        >
                            Tipo de ingreso
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem v-if="canRegisterPatient" as-child>
                            <Link
                                :href="registerPatientUrl"
                                class="assist-intake-item"
                            >
                                <span
                                    class="assist-intake-item-icon is-primary"
                                    aria-hidden="true"
                                >
                                    <UserPlus :size="16" />
                                </span>
                                <span class="assist-intake-item-copy">
                                    <span class="assist-intake-item-title">
                                        Nuevo Paciente
                                    </span>
                                    <span class="assist-intake-item-desc">
                                        Registro presencial y apertura de ficha
                                    </span>
                                </span>
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator
                            v-if="canRegisterPatient && canAccessEmergencyCare"
                        />
                        <DropdownMenuItem v-if="canAccessEmergencyCare" as-child>
                            <Link
                                :href="emergencyCareUrl"
                                class="assist-intake-item is-emergency"
                            >
                                <span
                                    class="assist-intake-item-icon is-emergency"
                                    aria-hidden="true"
                                >
                                    <Siren :size="16" />
                                </span>
                                <span class="assist-intake-item-copy">
                                    <span class="assist-intake-item-title">
                                        Atención de Emergencia
                                    </span>
                                    <span class="assist-intake-item-desc">
                                        Ingreso prioritario inmediato a sala
                                    </span>
                                </span>
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>

        <!-- Error de recarga -->
        <Transition name="assist-layered-fade">
            <div
                v-if="refreshError"
                role="alert"
                class="assist-layered-error clinic-text-sm"
            >
                <AlertCircle :size="17" aria-hidden="true" />
                <span>{{ refreshError }}</span>
                <button
                    type="button"
                    class="assist-layered-error-retry clinic-text-xs"
                    :disabled="isRefreshing"
                    @click="handleRefresh"
                >
                    Reintentar
                </button>
            </div>
        </Transition>

        <!-- 4 KPIs superiores -->
        <section
            aria-label="Indicadores operativos de la jornada"
            class="row g-3"
        >
            <div class="col-12 col-sm-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card assist-layered-kpi"
                    :class="{
                        'is-active':
                            activeTab === 'agenda' && statusFilter === 'all',
                    }"
                    @click="selectKpiFilter('agenda', 'all')"
                >
                    <div class="assist-layered-kpi-body">
                        <span class="assist-layered-kpi-title clinic-text-sm">
                            Citas de Hoy
                        </span>
                        <span
                            class="assist-layered-kpi-metric clinic-text-hero clinic-tabular is-primary"
                        >
                            {{ kpis.todayTotal }}
                        </span>
                        <span class="assist-layered-kpi-caption clinic-text-xs">
                            {{ kpis.confirmedToday }} confirmados,
                            {{ kpis.pendingArrivalToday }} por llegar
                        </span>
                    </div>
                    <span
                        class="assist-layered-kpi-icon is-primary"
                        aria-hidden="true"
                    >
                        <CalendarCheck :size="24" />
                    </span>
                </button>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card assist-layered-kpi"
                    :class="{ 'is-active': activeTab === 'online' }"
                    @click="selectKpiFilter('online', 'all')"
                >
                    <div class="assist-layered-kpi-body">
                        <span class="assist-layered-kpi-title clinic-text-sm">
                            Por Confirmar (Online)
                        </span>
                        <span
                            class="assist-layered-kpi-metric clinic-text-hero clinic-tabular is-warning"
                        >
                            {{ kpis.onlinePendingCount }}
                        </span>
                        <span class="assist-layered-kpi-caption clinic-text-xs">
                            Solicitudes web pendientes
                        </span>
                    </div>
                    <span
                        class="assist-layered-kpi-icon is-warning"
                        aria-hidden="true"
                    >
                        <Bell :size="24" />
                    </span>
                </button>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card assist-layered-kpi"
                    :class="{
                        'is-active':
                            activeTab === 'agenda' && statusFilter === 'in_room',
                    }"
                    @click="selectKpiFilter('agenda', 'in_room')"
                >
                    <div class="assist-layered-kpi-body">
                        <span class="assist-layered-kpi-title clinic-text-sm">
                            Turnos Otorgados
                        </span>
                        <span
                            class="assist-layered-kpi-metric clinic-text-hero clinic-tabular is-primary"
                        >
                            {{ kpis.assignedTurns }}
                        </span>
                        <span class="assist-layered-kpi-caption clinic-text-xs">
                            Pacientes en sala
                        </span>
                    </div>
                    <span
                        class="assist-layered-kpi-icon is-primary"
                        aria-hidden="true"
                    >
                        <Ticket :size="24" />
                    </span>
                </button>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card assist-layered-kpi"
                    :class="{
                        'is-active':
                            activeTab === 'agenda' &&
                            statusFilter === 'missing_data',
                    }"
                    @click="selectKpiFilter('agenda', 'missing_data')"
                >
                    <div class="assist-layered-kpi-body">
                        <span class="assist-layered-kpi-title clinic-text-sm">
                            Pendientes por Datos
                        </span>
                        <span
                            class="assist-layered-kpi-metric clinic-text-hero clinic-tabular is-caution"
                        >
                            {{ kpis.pendingProfileDataCount }}
                        </span>
                        <span class="assist-layered-kpi-caption clinic-text-xs">
                            Faltan datos de perfil
                        </span>
                    </div>
                    <span
                        class="assist-layered-kpi-icon is-caution"
                        aria-hidden="true"
                    >
                        <AlertTriangle :size="24" />
                    </span>
                </button>
            </div>
        </section>

        <!-- Barra de 3 pestañas -->
        <nav
            class="assist-layered-tabs"
            aria-label="Vistas del panel asistencial"
            role="tablist"
        >
            <button
                type="button"
                role="tab"
                class="assist-layered-tab"
                :class="{ 'is-active': activeTab === 'agenda' }"
                :aria-selected="activeTab === 'agenda'"
                @click="activeTab = 'agenda'"
            >
                <span>Agenda de Hoy y Turnos ({{ agendaBookings.length }})</span>
            </button>

            <button
                type="button"
                role="tab"
                class="assist-layered-tab"
                :class="{ 'is-active': activeTab === 'online' }"
                :aria-selected="activeTab === 'online'"
                @click="activeTab = 'online'"
            >
                <span>Por Confirmar Online</span>
                <span class="assist-layered-tab-badge clinic-tabular">
                    {{ kpis.onlinePendingCount }}
                </span>
            </button>

            <button
                type="button"
                role="tab"
                class="assist-layered-tab"
                :class="{ 'is-active': activeTab === 'history' }"
                :aria-selected="activeTab === 'history'"
                @click="activeTab = 'history'"
            >
                <span>Historial y Cambios ({{ historyBookings.length }})</span>
            </button>
        </nav>

        <!-- Barra de filtros + alternador Cuadrícula / Lista -->
        <section
            aria-label="Filtros y modo de visualización"
            class="assist-layered-toolbar"
        >
            <div class="assist-layered-toolbar-search">
                <Search
                    :size="15"
                    class="assist-layered-search-icon"
                    aria-hidden="true"
                />
                <input
                    v-model="searchQuery"
                    type="search"
                    class="form-control assist-layered-search-input"
                    placeholder="Buscar en la agenda..."
                    aria-label="Buscar en la agenda"
                />
            </div>

            <div class="assist-layered-toolbar-controls">
                <select
                    v-model="selectedDoctorId"
                    class="form-select assist-layered-select"
                    aria-label="Filtrar por médico"
                >
                    <option value="all">Todos los Médicos</option>
                    <option
                        v-for="doc in doctorOptions"
                        :key="doc.id"
                        :value="String(doc.id)"
                    >
                        {{ doc.name }}
                    </option>
                </select>

                <select
                    v-model="statusFilter"
                    class="form-select assist-layered-select"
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
                    class="assist-layered-view-toggle"
                    role="group"
                    aria-label="Alternar vista entre cuadrícula y lista"
                >
                    <button
                        type="button"
                        class="assist-layered-view-btn"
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
                        class="assist-layered-view-btn"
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
            class="assist-layered-content"
        >
            <!-- Skeleton de carga -->
            <div v-if="isRefreshing" class="row g-3" aria-hidden="true">
                <div
                    v-for="idx in 6"
                    :key="`layered-skel-${idx}`"
                    class="col-12 col-md-6 col-xl-4"
                >
                    <div class="app-surface-card assist-layered-skeleton-card">
                        <div class="assist-layered-skel-row">
                            <span class="clinic-skeleton assist-layered-skel-pill" />
                            <span class="clinic-skeleton assist-layered-skel-pill-sm" />
                        </div>
                        <div class="assist-layered-skel-patient">
                            <span class="clinic-skeleton assist-layered-skel-avatar" />
                            <div class="assist-layered-skel-lines">
                                <span class="clinic-skeleton assist-layered-skel-name" />
                                <span class="clinic-skeleton assist-layered-skel-meta" />
                            </div>
                        </div>
                        <span class="clinic-skeleton assist-layered-skel-bar" />
                        <span class="clinic-skeleton assist-layered-skel-btn" />
                    </div>
                </div>
            </div>

            <!-- Estado vacío -->
            <div
                v-else-if="filteredBookings.length === 0"
                class="app-surface-card assist-layered-empty"
            >
                <span class="assist-layered-empty-icon" aria-hidden="true">
                    <Users :size="26" />
                </span>
                <h2 class="assist-layered-empty-title clinic-text-title mb-0">
                    Sin pacientes para mostrar
                </h2>
                <p class="assist-layered-empty-desc clinic-text-sm mb-0">
                    {{
                        hasActiveFilters
                            ? 'Ninguna cita coincide con los filtros activos. Prueba limpiando la búsqueda.'
                            : 'No hay citas registradas en esta vista para la jornada actual.'
                    }}
                </p>
                <div class="assist-layered-empty-actions">
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="assist-layered-action-btn assist-layered-action-btn--outline"
                        @click="clearFilters"
                    >
                        <RotateCcw :size="15" aria-hidden="true" />
                        <span>Limpiar filtros</span>
                    </button>
                    <button
                        type="button"
                        class="assist-layered-action-btn assist-layered-action-btn--primary"
                        :disabled="isRefreshing"
                        @click="handleRefresh"
                    >
                        <RefreshCw :size="15" aria-hidden="true" />
                        <span>Actualizar</span>
                    </button>
                </div>
            </div>

            <!-- Vista Cuadrícula Bootstrap (por defecto: col-12 col-md-6 col-xl-4) -->
            <TooltipProvider
                v-else-if="viewMode === 'grid'"
                :delay-duration="150"
            >
                <div class="row g-3">
                    <div
                        v-for="booking in filteredBookings"
                        :key="booking.id"
                        class="col-12 col-md-6 col-xl-4"
                    >
                        <AssistanceLayeredPatientCard
                            :booking="booking"
                            :tab="activeTab"
                            :is-busy="isBookingBusy(booking.id)"
                            :can-view-audit="isSuperuser"
                            @arrive-and-assign="openArrivalModal"
                            @confirm="handleConfirmOnline"
                            @view-details="(b) => openDetailSheet(b, 'details')"
                            @view-audit="(b) => openDetailSheet(b, 'audit')"
                            @reschedule="openRescheduleModal"
                            @cancel="openCancelModal"
                        />
                    </div>
                </div>
            </TooltipProvider>

            <!-- Vista Lista alternativa -->
            <div v-else class="assist-layered-list">
                <article
                    v-for="booking in filteredBookings"
                    :key="booking.id"
                    class="app-surface-card assist-layered-list-row"
                    :class="{
                        'is-conflict':
                            activeTab === 'online' &&
                            Boolean(booking.doctorUnavailability),
                    }"
                >
                    <div class="assist-layered-list-turn">
                        <span
                            v-if="booking.arrivalOrder !== null"
                            class="assist-layered-list-badge is-assigned clinic-tabular"
                        >
                            TURNO #{{ booking.arrivalOrder }}
                        </span>
                        <span
                            v-else-if="activeTab === 'online'"
                            class="assist-layered-list-badge is-online clinic-tabular"
                        >
                            <Calendar :size="12" aria-hidden="true" />
                            <span>{{ booking.appointmentDateFormatted }}</span>
                        </span>
                        <span
                            v-else
                            class="assist-layered-list-badge is-waiting"
                        >
                            {{ activeTab === 'history' ? 'Sin turno' : 'Por llegar' }}
                        </span>
                    </div>

                    <div class="assist-layered-list-patient">
                        <div class="assist-layered-list-name-line">
                            <span class="assist-layered-list-name clinic-text-base">
                                {{ booking.patientName }}
                            </span>
                            <span
                                v-if="booking.isMinor"
                                class="assist-layered-list-sub clinic-text-xs"
                            >
                                (Menor de edad)
                            </span>
                        </div>
                        <span class="assist-layered-list-sub clinic-text-xs clinic-tabular">
                            {{ booking.documentId }}
                            <span v-if="booking.patientGenderLabel">
                                · {{ booking.patientGenderLabel }}
                            </span>
                            <span v-if="booking.patientAgeLabel">
                                · {{ booking.patientAgeLabel }}
                            </span>
                            <span
                                v-if="
                                    (booking.isMinor ||
                                        booking.documentId === 'Sin documento') &&
                                    booking.representativeName
                                "
                            >
                                · Rep: {{ booking.representativeName }}
                            </span>
                        </span>
                    </div>

                    <div class="assist-layered-list-doctor clinic-text-xs">
                        <Stethoscope :size="14" aria-hidden="true" />
                        <span>
                            {{ booking.doctorName }} ({{ booking.specialtyName }})
                        </span>
                        <span
                            v-if="
                                activeTab === 'online' &&
                                booking.doctorUnavailability
                            "
                            class="assist-layered-list-conflict"
                        >
                            · No disponible
                        </span>
                    </div>

                    <div class="assist-layered-list-progress clinic-tabular">
                        <div
                            class="assist-layered-list-track"
                            role="progressbar"
                            :aria-valuenow="clampPct(booking.profileCompletion)"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        >
                            <div
                                class="assist-layered-list-fill"
                                :class="
                                    completionToneClass(
                                        clampPct(booking.profileCompletion),
                                    )
                                "
                                :style="{
                                    transform: `scaleX(${clampPct(booking.profileCompletion) / 100})`,
                                }"
                            />
                        </div>
                        <span class="clinic-text-xs">
                            {{ clampPct(booking.profileCompletion) }}%
                        </span>
                    </div>

                    <div class="assist-layered-list-actions">
                        <template
                            v-if="
                                activeTab === 'agenda' &&
                                booking.arrivalOrder === null
                            "
                        >
                            <button
                                type="button"
                                class="assist-layered-action-btn assist-layered-action-btn--primary"
                                :disabled="
                                    isBookingBusy(booking.id) ||
                                    !booking.canAssignArrivalOrder
                                "
                                @click="openArrivalModal(booking)"
                            >
                                <Check :size="15" aria-hidden="true" />
                                <span>Marcar Llegada y Asignar Turno</span>
                            </button>
                        </template>
                        <template v-else-if="activeTab === 'online'">
                            <button
                                type="button"
                                class="assist-layered-action-btn assist-layered-action-btn--primary"
                                :disabled="
                                    isBookingBusy(booking.id) ||
                                    !booking.canConfirm ||
                                    Boolean(booking.doctorUnavailability)
                                "
                                @click="handleConfirmOnline(booking)"
                            >
                                <Check :size="14" aria-hidden="true" />
                                <span>Confirmar</span>
                            </button>
                            <button
                                type="button"
                                class="assist-layered-action-btn assist-layered-action-btn--outline"
                                @click="openDetailSheet(booking, 'details')"
                            >
                                <span>Ver Ficha</span>
                            </button>
                        </template>
                        <template v-else>
                            <button
                                type="button"
                                class="assist-layered-action-btn assist-layered-action-btn--outline"
                                @click="openDetailSheet(booking, 'details')"
                            >
                                <FileText :size="14" aria-hidden="true" />
                                <span>Ver Ficha</span>
                            </button>
                            <DropdownMenu v-if="activeTab === 'agenda'">
                                <DropdownMenuTrigger as-child>
                                    <button
                                        type="button"
                                        class="assist-layered-icon-btn"
                                        :aria-label="`Acciones para ${booking.patientName}`"
                                    >
                                        <MoreVertical :size="16" aria-hidden="true" />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" :side-offset="6">
                                    <DropdownMenuItem
                                        :disabled="!booking.canReschedule"
                                        @select="openRescheduleModal(booking)"
                                    >
                                        <CalendarSync :size="15" aria-hidden="true" />
                                        <span>Reprogramar</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        variant="destructive"
                                        :disabled="!booking.canCancel"
                                        @select="openCancelModal(booking)"
                                    >
                                        <XCircle :size="15" aria-hidden="true" />
                                        <span>Cancelar</span>
                                    </DropdownMenuItem>
                                    <template v-if="isSuperuser">
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            @select="
                                                openDetailSheet(booking, 'audit')
                                            "
                                        >
                                            <History :size="15" aria-hidden="true" />
                                            <span>Ver Auditoría</span>
                                        </DropdownMenuItem>
                                    </template>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </template>
                    </div>
                </article>
            </div>
        </section>

        <!-- Pie resumen -->
        <footer class="assist-layered-footer clinic-text-xs clinic-tabular">
            {{ footerSummaryText }}
        </footer>

        <!-- Modales y Panel lateral -->
        <ConfirmArrivalTurnModal
            :open="arrivalModalOpen"
            :booking="bookingForArrival"
            :is-submitting="isArriving"
            :server-error="arrivalServerError"
            @update:open="(val) => (arrivalModalOpen = val)"
            @confirm="handleConfirmArrival"
        />

        <BookingDetailSheet
            :open="detailSheetOpen"
            :booking="bookingToInspect"
            :initial-tab="detailSheetInitialTab"
            :can-view-audit="isSuperuser"
            @update:open="(val) => (detailSheetOpen = val)"
        />

        <RescheduleAppointmentModal
            :open="rescheduleModalOpen"
            :booking="bookingToReschedule"
            :is-submitting="isRescheduling"
            :server-error="rescheduleServerError"
            @update:open="(val) => (rescheduleModalOpen = val)"
            @submit="handleRescheduleSubmit"
        />

        <CancelAppointmentModal
            :open="cancelModalOpen"
            :booking="bookingToCancel"
            :is-submitting="isCancelling"
            :server-error="cancelServerError"
            @update:open="(val) => (cancelModalOpen = val)"
            @submit="handleCancelSubmit"
        />

        <!-- Toast accesible -->
        <Transition name="assist-layered-fade">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="assist-layered-toast"
                :class="toastTone === 'error' ? 'is-error' : 'is-success'"
            >
                <CheckCircle2
                    v-if="toastTone === 'success'"
                    :size="17"
                    aria-hidden="true"
                />
                <AlertCircle v-else :size="17" aria-hidden="true" />
                <div class="assist-layered-toast-copy">
                    <strong class="clinic-text-sm">{{ toastTitle }}</strong>
                    <span class="clinic-text-xs">{{ toastMessage }}</span>
                </div>
                <button
                    type="button"
                    class="assist-layered-toast-close"
                    aria-label="Cerrar notificación"
                    @click="dismissToast"
                >
                    <X :size="14" aria-hidden="true" />
                </button>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.assist-layered-page {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
    padding: clamp(1rem, 2vw, 1.5rem);
    min-width: 0;
}

/* Cabecera contextual */
.assist-layered-header {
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

.assist-layered-header-left {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
}

.assist-layered-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.2;
}

.assist-layered-branch-badge {
    display: inline-flex;
    align-self: flex-start;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem 0.65rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.assist-layered-subtitle {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-secondary-color);
}

.assist-layered-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.6rem;
    min-width: 0;
}

.assist-layered-search-wrap,
.assist-layered-toolbar-search {
    position: relative;
    min-width: 0;
    flex: 1 1 15rem;
}

.assist-layered-search-icon {
    position: absolute;
    top: 50%;
    inset-inline-start: 0.85rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.assist-layered-search-input {
    min-height: 2.75rem;
    padding-inline-start: 2.35rem;
    padding-inline-end: 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-input-bg);
}

.assist-layered-search-input:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-layered-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.75rem;
    padding: 0.45rem 0.95rem;
    border-radius: var(--bs-border-radius-lg);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    border: 1px solid transparent;
    transition:
        background-color 180ms var(--clinic-ease-smooth),
        border-color 180ms var(--clinic-ease-smooth),
        color 180ms var(--clinic-ease-smooth),
        transform 150ms var(--clinic-ease-out);
}

.assist-layered-action-btn--primary {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.assist-layered-action-btn--primary:hover:not(:disabled) {
    filter: brightness(0.95);
    transform: translate3d(0, -1px, 0);
}

.assist-intake-trigger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    min-height: 2.75rem;
    padding: 0.45rem 1.05rem 0.45rem 0.65rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid color-mix(in srgb, var(--bs-primary) 88%, var(--bs-black));
    background: linear-gradient(
        135deg,
        var(--bs-primary) 0%,
        color-mix(in srgb, var(--bs-primary) 82%, var(--bs-teal)) 100%
    );
    color: var(--bs-white);
    font-size: var(--clinic-text-sm);
    font-weight: 700;
    letter-spacing: 0.01em;
    white-space: nowrap;
    cursor: pointer;
    box-shadow:
        0 6px 18px -6px rgba(var(--bs-primary-rgb), 0.45),
        inset 0 1px 0 rgba(var(--bs-white-rgb), 0.25);
    transition:
        transform 180ms var(--clinic-ease-out),
        box-shadow 180ms var(--clinic-ease-smooth),
        filter 180ms var(--clinic-ease-smooth);
}

.assist-intake-trigger:hover:not(:disabled) {
    filter: brightness(1.04);
    box-shadow:
        0 10px 22px -6px rgba(var(--bs-primary-rgb), 0.52),
        inset 0 1px 0 rgba(var(--bs-white-rgb), 0.3);
    transform: translate3d(0, -1px, 0);
}

.assist-intake-trigger:focus-visible {
    outline: 0;
    box-shadow:
        0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color),
        0 8px 20px -6px rgba(var(--bs-primary-rgb), 0.45);
}

.assist-intake-trigger:active:not(:disabled) {
    transform: scale(0.985);
}

.assist-intake-trigger:disabled {
    background: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
    cursor: not-allowed;
    transform: none;
}

.assist-intake-trigger-plus {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.65rem;
    height: 1.65rem;
    border-radius: 9999px;
    background-color: rgba(var(--bs-white-rgb), 0.22);
    color: var(--bs-white);
    flex-shrink: 0;
}

.assist-intake-chevron {
    opacity: 0.92;
    flex-shrink: 0;
    transition: transform 200ms var(--clinic-ease-out);
}

.assist-intake-trigger[data-state='open'] .assist-intake-chevron {
    transform: rotate(180deg);
}

:global(.assist-intake-menu) {
    min-width: 18.5rem;
    padding: 0.4rem;
    border-radius: var(--bs-border-radius-xl);
}

:global(.assist-intake-menu-label) {
    padding: 0.35rem 0.6rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--bs-secondary-color);
}

:global(.assist-intake-item) {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    width: 100%;
    padding: 0.6rem 0.65rem;
    border-radius: var(--bs-border-radius-lg);
    text-decoration: none;
    color: var(--bs-body-color);
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth);
}

:global(.assist-intake-item[data-highlighted]),
:global(.assist-intake-item:hover) {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-emphasis-color);
}

:global(.assist-intake-item.is-emergency[data-highlighted]),
:global(.assist-intake-item.is-emergency:hover) {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

:global(.assist-intake-item-icon) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid transparent;
}

:global(.assist-intake-item-icon.is-primary) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

:global(.assist-intake-item-icon.is-emergency) {
    border-color: var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

:global(.assist-intake-item-copy) {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

:global(.assist-intake-item-title) {
    font-size: var(--clinic-text-sm);
    font-weight: 700;
    line-height: 1.2;
}

:global(.assist-intake-item-desc) {
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
    line-height: 1.25;
}

:global(.assist-intake-item.is-emergency .assist-intake-item-title) {
    color: var(--bs-danger-text-emphasis);
}

.assist-layered-action-btn--outline {
    border-color: var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
}

.assist-layered-action-btn--outline:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-layered-action-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-layered-action-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.assist-layered-action-btn:disabled {
    border-color: var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    transform: none;
}

.assist-layered-icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        background-color 180ms var(--clinic-ease-smooth),
        border-color 180ms var(--clinic-ease-smooth),
        color 180ms var(--clinic-ease-smooth),
        transform 150ms var(--clinic-ease-out);
}

.assist-layered-icon-btn:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-layered-icon-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-layered-icon-btn:active:not(:disabled) {
    transform: scale(0.97);
}

.assist-layered-icon-btn:disabled {
    border-color: var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    transform: none;
}

/* Error */
.assist-layered-error {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem;
    padding: 0.75rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-layered-error-retry {
    margin-inline-start: auto;
    padding: 0.35rem 0.75rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-danger-border-subtle);
    background-color: var(--clinic-surface);
    color: var(--bs-danger-text-emphasis);
    font-weight: 600;
    cursor: pointer;
}

.assist-layered-error-retry:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

/* 4 KPIs */
.assist-layered-kpi {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    width: 100%;
    height: 100%;
    min-width: 0;
    padding: 1.05rem 1.15rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
    box-shadow: var(--clinic-shadow-xs);
    text-align: left;
    cursor: pointer;
    transition:
        border-color 220ms var(--clinic-ease-smooth),
        box-shadow 220ms var(--clinic-ease-smooth),
        transform 220ms var(--clinic-ease-out);
}

.assist-layered-kpi:hover {
    border-color: var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-sm);
    transform: translate3d(0, -1px, 0);
}

.assist-layered-kpi:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-layered-kpi:active {
    transform: scale(0.99);
}

.assist-layered-kpi.is-active {
    border-color: var(--bs-primary);
    box-shadow: var(--clinic-shadow-sm);
}

.assist-layered-kpi-body {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
}

.assist-layered-kpi-title {
    font-weight: 600;
    color: var(--bs-body-color);
}

.assist-layered-kpi-metric {
    font-weight: 800;
    line-height: 1.05;
    color: var(--bs-emphasis-color);
}

.assist-layered-kpi-metric.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.assist-layered-kpi-metric.is-warning,
.assist-layered-kpi-metric.is-caution {
    color: var(--bs-warning-text-emphasis);
}

.assist-layered-kpi-caption {
    color: var(--bs-secondary-color);
}

.assist-layered-kpi-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-lg);
}

.assist-layered-kpi-icon.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-layered-kpi-icon.is-warning,
.assist-layered-kpi-icon.is-caution {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

/* 3 Pestañas */
.assist-layered-tabs {
    display: flex;
    flex-wrap: nowrap;
    overflow-x: auto;
    gap: 0.5rem;
    border-bottom: 1px solid var(--bs-border-color);
    padding-bottom: 0;
}

.assist-layered-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    min-height: 2.85rem;
    padding: 0.6rem 1rem;
    flex: 1 0 auto;
    border: 0;
    border-bottom: 2px solid transparent;
    background: transparent;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition:
        color 180ms var(--clinic-ease-smooth),
        border-color 180ms var(--clinic-ease-smooth),
        background-color 180ms var(--clinic-ease-smooth);
}

.assist-layered-tab:hover {
    color: var(--bs-emphasis-color);
    background-color: var(--bs-tertiary-bg);
}

.assist-layered-tab:focus-visible {
    outline: 0;
    box-shadow: inset 0 0 0 2px var(--bs-focus-ring-color);
}

.assist-layered-tab.is-active {
    border-bottom-color: var(--bs-primary);
    color: var(--bs-primary-text-emphasis);
}

.assist-layered-tab-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.5rem;
    padding: 0.1rem 0.45rem;
    border-radius: 9999px;
    background-color: var(--bs-warning);
    color: var(--bs-white);
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    line-height: 1.25;
}

/* Barra de filtros + toggle */
.assist-layered-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.assist-layered-toolbar-search {
    max-width: 24rem;
}

.assist-layered-toolbar-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.55rem;
    margin-inline-start: auto;
}

.assist-layered-select {
    width: auto;
    min-width: 11.5rem;
    min-height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-input-bg);
}

.assist-layered-select:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-layered-view-toggle {
    display: inline-flex;
    align-items: center;
    padding: 0.18rem;
    gap: 0.15rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
}

.assist-layered-view-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.4rem;
    border: 0;
    border-radius: var(--bs-border-radius);
    background: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth);
}

.assist-layered-view-btn:hover {
    color: var(--bs-emphasis-color);
    background-color: var(--bs-tertiary-bg);
}

.assist-layered-view-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-layered-view-btn.is-active {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

/* Contenido */
.assist-layered-content {
    min-width: 0;
}

/* Skeleton */
.assist-layered-skeleton-card {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    padding: 1.05rem 1.125rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
}

.assist-layered-skel-row {
    display: flex;
    justify-content: space-between;
}

.assist-layered-skel-pill {
    width: 5.5rem;
    height: 1.5rem;
    border-radius: 9999px;
}

.assist-layered-skel-pill-sm {
    width: 4.5rem;
    height: 1.4rem;
    border-radius: 9999px;
}

.assist-layered-skel-patient {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.assist-layered-skel-avatar {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 9999px;
    flex-shrink: 0;
}

.assist-layered-skel-lines {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    flex: 1 1 0%;
}

.assist-layered-skel-name {
    width: 65%;
    height: 1rem;
    border-radius: 0.35rem;
}

.assist-layered-skel-meta {
    width: 85%;
    height: 0.8rem;
    border-radius: 0.35rem;
}

.assist-layered-skel-bar {
    width: 100%;
    height: 0.5rem;
    border-radius: 9999px;
}

.assist-layered-skel-btn {
    width: 100%;
    height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
}

/* Estado vacío */
.assist-layered-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.65rem;
    padding: 3rem 1.25rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    text-align: center;
}

.assist-layered-empty-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3.25rem;
    height: 3.25rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.assist-layered-empty-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.assist-layered-empty-desc {
    max-width: 28rem;
    color: var(--bs-secondary-color);
}

.assist-layered-empty-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.6rem;
    margin-top: 0.35rem;
}

/* Vista Lista alternativa */
.assist-layered-list {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.assist-layered-list-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem 1.1rem;
    padding: 0.85rem 1rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
}

.assist-layered-list-row.is-conflict {
    border: 2px dashed var(--bs-danger-border-subtle);
}

.assist-layered-list-turn {
    flex: 0 0 auto;
    min-width: 6.5rem;
}

.assist-layered-list-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.22rem 0.65rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 700;
}

.assist-layered-list-badge.is-assigned {
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.assist-layered-list-badge.is-waiting {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.assist-layered-list-badge.is-online {
    border: 1px solid var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.assist-layered-list-patient {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 12rem;
    flex: 1 1 15rem;
}

.assist-layered-list-name-line {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.35rem;
}

.assist-layered-list-name {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.assist-layered-list-sub {
    color: var(--bs-secondary-color);
}

.assist-layered-list-doctor {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-body-color);
    min-width: 0;
    flex: 1 1 12rem;
}

.assist-layered-list-conflict {
    color: var(--bs-danger-text-emphasis);
    font-weight: 600;
}

.assist-layered-list-progress {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    width: 8.5rem;
    flex-shrink: 0;
}

.assist-layered-list-track {
    flex: 1 1 0%;
    height: 0.42rem;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
}

.assist-layered-list-fill {
    width: 100%;
    height: 100%;
    border-radius: 9999px;
    transform-origin: left center;
}

.assist-layered-list-fill.is-complete {
    background-color: var(--bs-primary);
}

.assist-layered-list-fill.is-progress {
    background-color: var(--bs-warning);
}

.assist-layered-list-fill.is-low {
    background-color: var(--bs-danger);
}

.assist-layered-list-actions {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    margin-inline-start: auto;
}

/* Pie resumen */
.assist-layered-footer {
    text-align: center;
    color: var(--bs-secondary-color);
    padding: 0.25rem 0 0.5rem;
}

/* Toast */
.assist-layered-toast {
    position: fixed;
    inset-block-end: 1.25rem;
    inset-inline-end: 1.25rem;
    z-index: 1080;
    display: flex;
    align-items: center;
    gap: 0.65rem;
    max-width: 24rem;
    padding: 0.75rem 0.9rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    box-shadow: var(--clinic-shadow-overlay);
}

.assist-layered-toast.is-success {
    border-color: var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.assist-layered-toast.is-error {
    border-color: var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-layered-toast-copy {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

.assist-layered-toast-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    border: 0;
    border-radius: 9999px;
    background: transparent;
    color: currentColor;
    cursor: pointer;
}

.assist-layered-spin {
    animation: assistLayeredSpin 0.85s linear infinite;
}

@keyframes assistLayeredSpin {
    to {
        transform: rotate(360deg);
    }
}

.assist-layered-fade-enter-active,
.assist-layered-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-smooth),
        transform 180ms var(--clinic-ease-out);
}

.assist-layered-fade-enter-from,
.assist-layered-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@supports not (backdrop-filter: blur(1px)) {
    .assist-layered-header,
    .assist-layered-kpi,
    .assist-layered-list-row {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .assist-layered-header,
    .assist-layered-kpi,
    .assist-layered-list-row {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-motion: reduce) {
    .assist-layered-action-btn,
    .assist-layered-icon-btn,
    .assist-intake-trigger,
    .assist-intake-chevron,
    .assist-layered-kpi,
    .assist-layered-tab,
    .assist-layered-view-btn,
    .assist-layered-spin,
    .assist-layered-fade-enter-active,
    .assist-layered-fade-leave-active {
        transition: none !important;
        animation: none !important;
    }

    .assist-layered-action-btn:hover:not(:disabled),
    .assist-layered-action-btn:active:not(:disabled),
    .assist-intake-trigger:hover:not(:disabled),
    .assist-intake-trigger:active:not(:disabled),
    .assist-layered-kpi:hover,
    .assist-layered-kpi:active,
    .assist-layered-icon-btn:active:not(:disabled) {
        transform: none;
    }
}
</style>
