<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowUpRight,
    Calculator,
    Check,
    CheckCircle2,
    Clock,
    Eye,
    FileSignature,
    FlaskConical,
    Grid3X3,
    Scan,
    Search,
    Sparkles,
    Stethoscope,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import DentalAnestheticCalculatorDialog from '@/components/dental_dashboard/DentalAnestheticCalculatorDialog.vue';
import DentalOdontogramPanel from '@/components/dental_dashboard/DentalOdontogramPanel.vue';
import DentalPatientDetailSheet from '@/components/dental_dashboard/DentalPatientDetailSheet.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    INITIAL_DENTAL_APPOINTMENTS,
    INITIAL_DENTAL_CHAIRS,
    INITIAL_DENTAL_IMAGING_CONSENTS,
    INITIAL_DENTAL_LAB_ORDERS,
} from '@/data/dentalDashboardMock';
import { dashboard } from '@/routes';
import { index as dentalDashboardIndexRoute } from '@/routes/dental-dashboard';
import type {
    DentalAppointmentItem,
    DentalAppointmentStatus,
    DentalChairItem,
    DentalChairStatus,
    DentalImagingConsentItem,
    DentalLabOrderItem,
    DentalLabStatus,
    DentalSpecialtyKey,
    ToothCondition,
} from '@/types/dental_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Odontológico',
                href: dentalDashboardIndexRoute().url,
            },
        ],
    }),
});

type AuthProps = {
    auth?: {
        user?: {
            name?: string;
        } | null;
    };
};

const page = usePage<AuthProps>();
const dentistName = computed(
    () => page.props.auth?.user?.name || 'Od. Alejandro Vargas',
);

const appointments = ref<DentalAppointmentItem[]>(
    INITIAL_DENTAL_APPOINTMENTS.map((item) => ({
        ...item,
        teethInvolved: [...item.teethInvolved],
        medicalAlerts: [...item.medicalAlerts],
        odontogram: Object.fromEntries(
            Object.entries(item.odontogram).map(([k, v]) => [k, { ...v }]),
        ),
    })),
);
const chairs = ref<DentalChairItem[]>(
    INITIAL_DENTAL_CHAIRS.map((item) => ({ ...item })),
);
const labOrders = ref<DentalLabOrderItem[]>(
    INITIAL_DENTAL_LAB_ORDERS.map((item) => ({ ...item })),
);
const imagingConsents = ref<DentalImagingConsentItem[]>(
    INITIAL_DENTAL_IMAGING_CONSENTS.map((item) => ({ ...item })),
);

const specialtyFilter = ref<'all' | DentalSpecialtyKey>('all');
const statusFilter = ref<'all' | DentalAppointmentStatus>('all');
const searchQuery = ref('');

const odontogramPatientId = ref<string>(appointments.value[0]?.id ?? '');
const detailPatient = ref<DentalAppointmentItem | null>(null);
const detailSheetOpen = ref(false);

const calculatorOpen = ref(false);
const calculatorWeight = ref<number | null>(null);
const calculatorPatientName = ref<string | null>(null);
const calculatorAsaClass = ref<'ASA I' | 'ASA II' | 'ASA III' | null>(null);

const toastTitle = ref('');
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function showToast(title: string, message: string): void {
    toastTitle.value = title;
    toastMessage.value = message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3200);
}

const formattedToday = computed(() => {
    const raw = new Date().toLocaleDateString('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
    return raw.charAt(0).toUpperCase() + raw.slice(1);
});

const activeOdontogramPatient = computed<DentalAppointmentItem | null>(
    () =>
        appointments.value.find((a) => a.id === odontogramPatientId.value) ??
        appointments.value[0] ??
        null,
);

const waitingCount = computed(
    () => appointments.value.filter((a) => a.status === 'waiting').length,
);

const inChairCount = computed(
    () => appointments.value.filter((a) => a.status === 'in_chair').length,
);

const completedCount = computed(
    () => appointments.value.filter((a) => a.status === 'completed').length,
);

const readyChairsCount = computed(
    () =>
        chairs.value.filter(
            (c) => c.status === 'disponible' || c.status === 'en_atencion',
        ).length,
);

const disinfectingChairsCount = computed(
    () => chairs.value.filter((c) => c.status === 'desinfeccion').length,
);

const readyLabOrdersCount = computed(
    () => labOrders.value.filter((l) => l.status === 'listo_prueba').length,
);

const activeLabOrdersCount = computed(
    () => labOrders.value.filter((l) => l.status !== 'entregado').length,
);

const pendingImagingCount = computed(
    () => imagingConsents.value.filter((i) => !i.completed).length,
);

const highPriorityImagingCount = computed(
    () =>
        imagingConsents.value.filter(
            (i) => !i.completed && i.priority === 'alta',
        ).length,
);

const filteredAppointments = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return appointments.value.filter((item) => {
        if (
            specialtyFilter.value !== 'all' &&
            item.specialty !== specialtyFilter.value
        ) {
            return false;
        }
        if (
            statusFilter.value !== 'all' &&
            item.status !== statusFilter.value
        ) {
            return false;
        }
        if (!q) {
            return true;
        }
        return (
            item.patientName.toLowerCase().includes(q) ||
            item.documentId.toLowerCase().includes(q) ||
            item.procedure.toLowerCase().includes(q) ||
            item.chairLabel.toLowerCase().includes(q) ||
            item.teethInvolved.some((fdi) => String(fdi).includes(q))
        );
    });
});

function specialtyLabel(key: DentalSpecialtyKey): string {
    const map: Record<DentalSpecialtyKey, string> = {
        operatoria: 'Operatoria',
        endodoncia: 'Endodoncia',
        ortodoncia: 'Ortodoncia',
        cirugia: 'Cirugía Oral',
        periodoncia: 'Periodoncia',
        rehabilitacion: 'Rehabilitación',
    };
    return map[key];
}

function chairStatusLabel(status: DentalChairStatus): string {
    if (status === 'en_atencion') {
        return 'En atención';
    }
    if (status === 'desinfeccion') {
        return 'Desinfección';
    }
    if (status === 'preparacion') {
        return 'Preparación';
    }
    return 'Disponible';
}

function chairStatusClass(status: DentalChairStatus): string {
    if (status === 'en_atencion') {
        return 'border-primary/30 bg-primary/10 text-primary';
    }
    if (status === 'desinfeccion') {
        return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    if (status === 'preparacion') {
        return 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-300';
    }
    return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
}

function labStatusLabel(status: DentalLabStatus): string {
    if (status === 'listo_prueba') {
        return 'Listo en clínica';
    }
    if (status === 'entregado') {
        return 'Entregado';
    }
    return 'En laboratorio';
}

function labStatusClass(status: DentalLabStatus): string {
    if (status === 'listo_prueba') {
        return 'border-primary/30 bg-primary/10 text-primary';
    }
    if (status === 'entregado') {
        return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
    }
    return 'border-border bg-muted/50 text-muted-foreground';
}

function selectOdontogramPatient(item: DentalAppointmentItem): void {
    odontogramPatientId.value = item.id;
    showToast(
        'Odontograma activo',
        `Mostrando carta dental FDI de ${item.patientName} (piezas ${item.teethInvolved.join(', ')}).`,
    );
}

function openPatientDetail(item: DentalAppointmentItem): void {
    detailPatient.value = item;
    detailSheetOpen.value = true;
}

function openAnestheticCalculator(item?: DentalAppointmentItem | null): void {
    if (item) {
        calculatorWeight.value = item.weightKg;
        calculatorPatientName.value = item.patientName;
        calculatorAsaClass.value = item.asaClass;
        detailSheetOpen.value = false;
    } else {
        calculatorWeight.value = null;
        calculatorPatientName.value = null;
        calculatorAsaClass.value = null;
    }
    calculatorOpen.value = true;
}

function updateAppointmentStatus(
    item: DentalAppointmentItem,
    nextStatus: DentalAppointmentStatus,
): void {
    item.status = nextStatus;

    if (nextStatus === 'in_chair') {
        odontogramPatientId.value = item.id;
        showToast(
            'Paciente en sillón',
            `${item.patientName} ingresó a ${item.chairLabel}. Odontograma FDI cargado.`,
        );
    } else if (nextStatus === 'completed') {
        showToast(
            'Procedimiento finalizado',
            `Cita de ${item.patientName} cerrada. Sillón listo para protocolo de desinfección.`,
        );
    }
}

function handleUpdateTooth(payload: {
    patientId: string;
    fdi: number;
    condition: ToothCondition;
}): void {
    const patient = appointments.value.find((a) => a.id === payload.patientId);
    if (!patient) {
        return;
    }
    const existing = patient.odontogram[payload.fdi];
    patient.odontogram[payload.fdi] = {
        fdi: payload.fdi,
        condition: payload.condition,
        surfaces: existing?.surfaces,
        note:
            existing?.note ||
            `Hallazgo actualizado a "${payload.condition}" en sesión actual.`,
    };
    showToast(
        `Odontograma FDI · Pieza ${payload.fdi}`,
        `${patient.patientName}: estado actualizado a ${payload.condition}.`,
    );
}

function advanceChairStatus(chair: DentalChairItem): void {
    if (chair.status === 'desinfeccion' || chair.status === 'preparacion') {
        chair.status = 'disponible';
        chair.currentPatient = null;
        chair.updatedLabel = 'Recién esterilizado';
        showToast(
            `${chair.name} disponible`,
            'Protocolo de bioseguridad y desinfección de superficies completado.',
        );
    } else if (chair.status === 'en_atencion') {
        chair.status = 'desinfeccion';
        chair.updatedLabel = 'En ciclo de desinfección';
        showToast(
            `Desinfección iniciada · ${chair.name}`,
            'Se activó la limpieza de barreras y cambio de instrumental estéril.',
        );
    } else {
        chair.status = 'preparacion';
        chair.updatedLabel = 'Preparando bandeja estéril';
        showToast(
            `Preparando ${chair.name}`,
            'Bandeja y barreras estériles en montaje para el próximo paciente.',
        );
    }
}

function advanceLabOrder(order: DentalLabOrderItem): void {
    if (order.status === 'en_laboratorio') {
        order.status = 'listo_prueba';
        showToast(
            `Orden ${order.orderCode} recibida`,
            `${order.workDescription} de ${order.patientName} disponible para prueba clínica.`,
        );
    } else if (order.status === 'listo_prueba') {
        order.status = 'entregado';
        showToast(
            `Trabajo entregado · ${order.orderCode}`,
            `${order.workDescription} cementado/entregado a ${order.patientName}.`,
        );
    }
}

function completeImagingConsent(item: DentalImagingConsentItem): void {
    item.completed = true;

    if (item.studyType === 'Consentimiento') {
        const patient = appointments.value.find(
            (a) => a.patientName === item.patientName,
        );
        if (patient) {
            patient.consentSigned = true;
        }
        showToast(
            'Consentimiento firmado',
            `Documento quirúrgico de ${item.patientName} validado en expediente.`,
        );
    } else {
        showToast(
            `${item.studyType} revisada`,
            `Lectura radiográfica de ${item.patientName} registrada.`,
        );
    }
}
</script>

<template>
    <div class="crud-page space-y-6">
        <Head title="Dashboard Odontológico" />

        <!-- Encabezado clínico -->
        <div
            class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
        >
            <Heading
                variant="page"
                title="Dashboard Odontológico"
                :description="`${formattedToday} · ${dentistName} · Agenda por sillón, odontograma FDI, bioseguridad, laboratorio y anestesia.`"
            />

            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    class="gap-1.5"
                    @click="openAnestheticCalculator(null)"
                >
                    <Calculator class="size-4 text-primary" />
                    Anestésicos (Carpules)
                </Button>
                <Button as-child class="gap-1.5">
                    <Link href="/medical-consultation">
                        <Stethoscope class="size-4" />
                        Historia Clínica
                        <ArrowUpRight class="size-3.5" />
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Riel unificado de telemetría odontológica -->
        <section
            aria-label="Indicadores clínicos de la jornada odontológica"
            class="app-surface-card grid grid-cols-2 divide-y divide-border xl:grid-cols-4"
        >
            <div class="px-5 py-4 sm:border-r sm:border-b sm:border-border xl:border-b-0">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Agenda de Sillones
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ appointments.length }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        citas hoy
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ waitingCount }} en espera · {{ inChairCount }} en
                    sillón · {{ completedCount }}
                    {{ completedCount === 1 ? 'alta' : 'altas' }}
                </p>
            </div>

            <div class="px-5 py-4 sm:border-b sm:border-border xl:border-r xl:border-b-0">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Sillones y Bioseguridad
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ readyChairsCount }} / {{ chairs.length }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        operativos
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ disinfectingChairsCount }} en desinfección · Autoclave B
                    134 °C OK
                </p>
            </div>

            <div class="px-5 py-4 sm:border-r sm:border-border">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Laboratorio y Prótesis
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ activeLabOrdersCount }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        {{
                            activeLabOrdersCount === 1
                                ? 'caso activo'
                                : 'casos activos'
                        }}
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ readyLabOrdersCount }}
                    {{
                        readyLabOrdersCount === 1
                            ? 'listo en clínica para prueba'
                            : 'listos en clínica para prueba'
                    }}
                </p>
            </div>

            <div class="px-5 py-4">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Imagenología y Firmas
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight tabular-nums"
                        :class="
                            highPriorityImagingCount > 0
                                ? 'text-amber-700 dark:text-amber-300'
                                : 'text-foreground'
                        "
                    >
                        {{ pendingImagingCount }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        {{
                            pendingImagingCount === 1
                                ? 'pendiente'
                                : 'pendientes'
                        }}
                    </span>
                </div>
                <p
                    class="mt-1 text-xs tabular-nums"
                    :class="
                        highPriorityImagingCount > 0
                            ? 'font-medium text-amber-700 dark:text-amber-300'
                            : 'text-muted-foreground'
                    "
                >
                    {{ highPriorityImagingCount }}
                    {{
                        highPriorityImagingCount === 1
                            ? 'prioritario antes de cirugía'
                            : 'prioritarios antes de cirugía'
                    }}
                </p>
            </div>
        </section>

        <!-- Cuadrícula operativa 12 columnas -->
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">
            <!-- Columna Principal (8 cols): Agenda por sillón + Odontograma FDI -->
            <div class="space-y-6 xl:col-span-8">
                <!-- Agenda Odontológica del Día -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex flex-col gap-3 border-b border-border px-5 py-4"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div>
                                <h2
                                    class="text-base font-semibold tracking-tight text-foreground"
                                >
                                    Agenda Clínica por Sillón y Especialidad
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Piezas FDI involucradas, clasificación ASA,
                                    alertas sistémicas y control de sillón.
                                </p>
                            </div>

                            <!-- Filtros de especialidad -->
                            <div
                                class="clinic-dashboard-scroll-strip inline-flex max-w-full flex-nowrap items-center gap-1 rounded-lg border border-border bg-muted/40 p-1 sm:flex-wrap"
                                role="group"
                                aria-label="Filtrar por especialidad odontológica"
                            >
                                <button
                                    v-for="option in [
                                        { value: 'all', label: 'Todas' },
                                        {
                                            value: 'endodoncia',
                                            label: 'Endodoncia',
                                        },
                                        {
                                            value: 'rehabilitacion',
                                            label: 'Rehab.',
                                        },
                                        { value: 'cirugia', label: 'Cirugía' },
                                        {
                                            value: 'ortodoncia',
                                            label: 'Ortodoncia',
                                        },
                                        {
                                            value: 'operatoria',
                                            label: 'Operatoria',
                                        },
                                    ] as const"
                                    :key="option.value"
                                    type="button"
                                    class="min-h-11 sm:min-h-8 shrink-0 rounded-md px-2.5 py-1 text-xs font-medium whitespace-nowrap transition-[color,background-color,transform] duration-150 ease-out active:scale-[0.98] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="
                                        specialtyFilter === option.value
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="specialtyFilter = option.value"
                                >
                                    {{ option.label }}
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-col gap-2.5 sm:flex-row">
                            <div class="relative flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="dental_agenda_search"
                                    v-model="searchQuery"
                                    name="dental_agenda_search"
                                    type="search"
                                    placeholder="Buscar por paciente, cédula, pieza FDI (ej. 46) o procedimiento..."
                                    class="pl-9"
                                />
                            </div>
                            <Select
                                v-model="statusFilter"
                                name="dental_agenda_status"
                            >
                                <SelectTrigger
                                    id="dental_agenda_status"
                                    class="w-full sm:w-48"
                                    aria-label="Filtrar por estado de cita odontológica"
                                >
                                    <SelectValue placeholder="Estado" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los estados
                                    </SelectItem>
                                    <SelectItem value="waiting">
                                        En sala de espera
                                    </SelectItem>
                                    <SelectItem value="in_chair">
                                        En sillón
                                    </SelectItem>
                                    <SelectItem value="completed">
                                        Completadas
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div
                        v-if="filteredAppointments.length === 0"
                        class="px-5 py-10 text-center text-sm text-muted-foreground"
                    >
                        No hay citas odontológicas que coincidan con el filtro
                        actual.
                    </div>

                    <ul v-else class="divide-y divide-border">
                        <li
                            v-for="item in filteredAppointments"
                            :key="item.id"
                            class="px-5 py-4 transition-colors"
                            :class="
                                odontogramPatientId === item.id
                                    ? 'bg-primary/5'
                                    : 'hover:bg-muted/25'
                            "
                        >
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                            >
                                <div class="flex min-w-0 items-start gap-3.5">
                                    <!-- Bloque hora y duración -->
                                    <div
                                        class="flex w-15 shrink-0 flex-col items-center rounded-lg border border-border bg-muted/30 py-1.5"
                                    >
                                        <span
                                            class="text-sm font-semibold text-foreground tabular-nums"
                                        >
                                            {{ item.time }}
                                        </span>
                                        <span
                                            class="text-[10px] font-medium text-muted-foreground tabular-nums"
                                        >
                                            {{ item.durationMinutes }} min
                                        </span>
                                    </div>

                                    <div class="min-w-0 space-y-1.5">
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <span
                                                class="text-sm font-semibold text-foreground"
                                            >
                                                {{ item.patientName }}
                                            </span>
                                            <span
                                                class="text-xs text-muted-foreground tabular-nums"
                                            >
                                                {{ item.age }} años ·
                                                {{ item.asaClass }}
                                            </span>
                                            <span
                                                class="rounded-full border border-primary/25 bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary"
                                            >
                                                {{
                                                    specialtyLabel(
                                                        item.specialty,
                                                    )
                                                }}
                                            </span>
                                            <span
                                                v-if="item.vitaShade"
                                                class="rounded border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold text-foreground"
                                            >
                                                Vita {{ item.vitaShade }}
                                            </span>
                                        </div>

                                        <p
                                            class="text-xs leading-relaxed text-foreground/90"
                                        >
                                            {{ item.procedure }}
                                        </p>

                                        <div
                                            class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted-foreground"
                                        >
                                            <span>{{ item.chairLabel }}</span>
                                            <span class="tabular-nums">
                                                Piezas FDI:
                                                <strong
                                                    class="font-semibold text-foreground"
                                                >
                                                    {{
                                                        item.teethInvolved.join(
                                                            ', ',
                                                        )
                                                    }}
                                                </strong>
                                            </span>
                                            <span class="tabular-nums">
                                                PA {{ item.bloodPressure }}
                                            </span>
                                            <span
                                                v-if="!item.consentSigned"
                                                class="inline-flex items-center gap-1 font-medium text-destructive"
                                            >
                                                <FileSignature class="size-3" />
                                                Falta consentimiento
                                            </span>
                                        </div>

                                        <div
                                            v-if="item.medicalAlerts.length > 0"
                                            class="flex flex-wrap items-center gap-1.5 pt-0.5"
                                        >
                                            <span
                                                v-for="(
                                                    alert, idx
                                                ) in item.medicalAlerts"
                                                :key="idx"
                                                class="inline-flex items-center gap-1 rounded-md border border-amber-500/25 bg-amber-500/10 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:text-amber-200"
                                            >
                                                <AlertTriangle
                                                    class="size-3 shrink-0"
                                                />
                                                {{ alert }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Acciones por paciente -->
                                <div
                                    class="flex shrink-0 flex-wrap items-center gap-1.5 sm:flex-col sm:items-end"
                                >
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <Button
                                            type="button"
                                            size="sm"
                                            :variant="
                                                odontogramPatientId === item.id
                                                    ? 'secondary'
                                                    : 'outline'
                                            "
                                            class="min-h-11 sm:min-h-8 gap-1 px-2.5 text-xs"
                                            @click="
                                                selectOdontogramPatient(item)
                                            "
                                        >
                                            <Grid3X3 class="size-3.5" />
                                            FDI
                                        </Button>

                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            class="min-h-11 sm:min-h-8 gap-1 px-2.5 text-xs"
                                            @click="openPatientDetail(item)"
                                        >
                                            <Eye class="size-3.5" />
                                            Ficha
                                        </Button>

                                        <Button
                                            v-if="item.status === 'waiting'"
                                            type="button"
                                            size="sm"
                                            class="min-h-11 sm:min-h-8 px-2.5 text-xs"
                                            @click="
                                                updateAppointmentStatus(
                                                    item,
                                                    'in_chair',
                                                )
                                            "
                                        >
                                            A sillón
                                        </Button>
                                        <Button
                                            v-else-if="
                                                item.status === 'in_chair'
                                            "
                                            type="button"
                                            size="sm"
                                            class="min-h-11 sm:min-h-8 gap-1 px-2.5 text-xs"
                                            @click="
                                                updateAppointmentStatus(
                                                    item,
                                                    'completed',
                                                )
                                            "
                                        >
                                            <Check class="size-3.5" />
                                            Finalizar
                                        </Button>
                                        <span
                                            v-else
                                            class="inline-flex min-h-11 sm:min-h-8 items-center gap-1 rounded-md border border-border bg-muted/40 px-2.5 text-xs font-medium text-muted-foreground"
                                        >
                                            <CheckCircle2
                                                class="size-3.5 text-primary"
                                            />
                                            Atendido
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Odontograma Interactivo FDI -->
                <DentalOdontogramPanel
                    v-if="activeOdontogramPatient"
                    :patient="activeOdontogramPatient"
                    @update-tooth="handleUpdateTooth"
                />
            </div>

            <!-- Columna Lateral (4 cols): Sillones/Bioseguridad + Laboratorio + Imagenología/Firmas -->
            <div class="space-y-6 xl:col-span-4">
                <!-- Estado de Sillones y Esterilización -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
                    >
                        <div class="flex items-center gap-2">
                            <Sparkles class="size-4 text-primary" />
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Sillones y Bioseguridad
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ chairs.length }} módulos
                        </span>
                    </div>

                    <ul class="divide-y divide-border">
                        <li
                            v-for="chair in chairs"
                            :key="chair.id"
                            class="px-5 py-3.5"
                        >
                            <div
                                class="flex items-start justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="text-sm font-semibold text-foreground"
                                    >
                                        {{ chair.name }}
                                    </p>
                                    <p class="text-[11px] text-muted-foreground">
                                        {{
                                            chair.currentPatient ||
                                            chair.specialtyFocus
                                        }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="chairStatusClass(chair.status)"
                                >
                                    {{ chairStatusLabel(chair.status) }}
                                </span>
                            </div>

                            <div
                                class="mt-2 flex items-center justify-between gap-2 text-[11px] text-muted-foreground"
                            >
                                <span class="flex items-center gap-1 truncate">
                                    <Clock class="size-3 shrink-0" />
                                    {{ chair.autoclaveBatch }}
                                </span>

                                <button
                                    type="button"
                                    class="shrink-0 rounded px-1 font-semibold text-primary transition-colors hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    @click="advanceChairStatus(chair)"
                                >
                                    {{
                                        chair.status === 'desinfeccion' ||
                                        chair.status === 'preparacion'
                                            ? 'Marcar listo'
                                            : chair.status === 'en_atencion'
                                              ? 'Desinfectar'
                                              : 'Preparar'
                                    }}
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Órdenes de Laboratorio Dental -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
                    >
                        <div class="flex items-center gap-2">
                            <FlaskConical class="size-4 text-primary" />
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Laboratorio y Prótesis
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ activeLabOrdersCount }}
                            {{
                                activeLabOrdersCount === 1
                                    ? 'activo'
                                    : 'activos'
                            }}
                        </span>
                    </div>

                    <ul class="divide-y divide-border">
                        <li
                            v-for="order in labOrders"
                            :key="order.id"
                            class="px-5 py-3.5"
                        >
                            <div
                                class="flex items-start justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="text-xs font-semibold text-foreground"
                                    >
                                        {{ order.patientName }} ·
                                        {{ order.teethLabel }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-foreground/90">
                                        {{ order.workDescription }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ order.labName }} ·
                                        {{ order.vitaShade }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="labStatusClass(order.status)"
                                >
                                    {{ labStatusLabel(order.status) }}
                                </span>
                            </div>

                            <div
                                class="mt-2 flex items-center justify-between gap-2 text-[11px] text-muted-foreground"
                            >
                                <span class="tabular-nums">
                                    {{ order.orderCode }} ·
                                    {{ order.dueDateLabel }}
                                </span>
                                <Button
                                    v-if="order.status !== 'entregado'"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    class="min-h-10 sm:min-h-7 px-2 text-xs sm:text-[11px]"
                                    @click="advanceLabOrder(order)"
                                >
                                    {{
                                        order.status === 'en_laboratorio'
                                            ? 'Recibir'
                                            : 'Entregar'
                                    }}
                                </Button>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 font-medium text-primary"
                                >
                                    <Check class="size-3" />
                                    Cementado
                                </span>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Imagenología Dental y Consentimientos -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
                    >
                        <div class="flex min-w-0 items-center gap-2">
                            <Scan class="size-4 shrink-0 text-primary" />
                            <h2
                                class="truncate text-base font-semibold tracking-tight text-foreground"
                            >
                                Imagenología y Firmas
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ pendingImagingCount }}
                            {{
                                pendingImagingCount === 1
                                    ? 'pendiente'
                                    : 'pendientes'
                            }}
                        </span>
                    </div>

                    <ul class="divide-y divide-border">
                        <li
                            v-for="entry in imagingConsents"
                            :key="entry.id"
                            class="px-5 py-3.5"
                            :class="
                                !entry.completed && entry.priority === 'alta'
                                    ? 'bg-amber-500/5'
                                    : ''
                            "
                        >
                            <div
                                class="flex items-start justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="text-xs font-semibold text-foreground"
                                    >
                                        {{ entry.patientName }} ·
                                        {{ entry.studyType }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-xs leading-snug text-muted-foreground"
                                    >
                                        {{ entry.summary }}
                                    </p>
                                </div>
                                <span
                                    v-if="
                                        !entry.completed &&
                                        entry.priority === 'alta'
                                    "
                                    class="shrink-0 rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:text-amber-300"
                                >
                                    Prioritario
                                </span>
                            </div>

                            <div
                                class="mt-2 flex items-center justify-between gap-2 text-[11px] text-muted-foreground"
                            >
                                <span>{{ entry.reportedAt }}</span>
                                <Button
                                    v-if="!entry.completed"
                                    type="button"
                                    size="sm"
                                    class="min-h-10 sm:min-h-7 px-2.5 text-xs sm:text-[11px]"
                                    @click="completeImagingConsent(entry)"
                                >
                                    {{
                                        entry.studyType === 'Consentimiento'
                                            ? 'Validar firma'
                                            : 'Marcar revisada'
                                    }}
                                </Button>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 font-medium text-primary"
                                >
                                    <Check class="size-3" />
                                    Completado
                                </span>
                            </div>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <!-- Ficha Clínica Odontológica (Solo lectura) -->
        <DentalPatientDetailSheet
            v-model:open="detailSheetOpen"
            :patient="detailPatient"
            @open-calculator="openAnestheticCalculator"
        />

        <!-- Calculadora de Anestésico Local (Carpules 1.8 ml) -->
        <DentalAnestheticCalculatorDialog
            v-model:open="calculatorOpen"
            :initial-weight-kg="calculatorWeight"
            :initial-patient-name="calculatorPatientName"
            :initial-asa-class="calculatorAsaClass"
        />

        <!-- Notificación discreta -->
        <div
            v-if="toastVisible"
            role="status"
            aria-live="polite"
            class="fixed right-5 bottom-5 z-50 max-w-sm rounded-xl border border-border bg-card p-3.5 shadow-lg"
        >
            <div class="flex items-start gap-2.5">
                <CheckCircle2 class="mt-0.5 size-4 shrink-0 text-primary" />
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-foreground">
                        {{ toastTitle }}
                    </p>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        {{ toastMessage }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
