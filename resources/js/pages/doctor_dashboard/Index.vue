<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowUpRight,
    Calendar,
    Check,
    CheckCircle2,
    ClipboardCheck,
    FileSignature,
    FileText,
    FlaskConical,
    Scan,
    Search,
    Stethoscope,
    Video,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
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
    INITIAL_DOCTOR_APPOINTMENTS,
    INITIAL_DOCTOR_PENDING_RESULTS,
    INITIAL_DOCTOR_PENDING_TASKS,
} from '@/data/doctorDashboardMock';
import { dashboard } from '@/routes';
import { index as doctorDashboardIndexRoute } from '@/routes/doctor-dashboard';
import type {
    DoctorAppointmentItem,
    DoctorAppointmentStatus,
    DoctorPendingResult,
    DoctorPendingTask,
} from '@/types/doctor_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Doctores',
                href: doctorDashboardIndexRoute().url,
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
const clinicianName = computed(
    () => page.props.auth?.user?.name || 'Dr. Alejandro Vargas',
);

const appointments = ref<DoctorAppointmentItem[]>(
    INITIAL_DOCTOR_APPOINTMENTS.map((item) => ({ ...item })),
);
const pendingResults = ref<DoctorPendingResult[]>(
    INITIAL_DOCTOR_PENDING_RESULTS.map((item) => ({ ...item })),
);
const pendingTasks = ref<DoctorPendingTask[]>(
    INITIAL_DOCTOR_PENDING_TASKS.map((item) => ({ ...item })),
);

const appointmentFilter = ref<
    'all' | 'waiting' | 'in_progress' | 'telemedicina' | 'completed'
>('all');
const appointmentSearch = ref('');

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
    }, 3000);
}

const formattedToday = computed(() => {
    const raw = new Date().toLocaleDateString('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
    return raw.charAt(0).toUpperCase() + raw.slice(1);
});

const waitingCount = computed(
    () => appointments.value.filter((a) => a.status === 'waiting').length,
);

const completedCount = computed(
    () => appointments.value.filter((a) => a.status === 'completed').length,
);

const unreviewedResultsCount = computed(
    () => pendingResults.value.filter((r) => !r.reviewed).length,
);

const criticalResultsCount = computed(
    () =>
        pendingResults.value.filter(
            (r) => !r.reviewed && r.severity === 'critical',
        ).length,
);

const openTasksCount = computed(
    () => pendingTasks.value.filter((t) => !t.completed).length,
);

const filteredAppointments = computed(() => {
    const query = appointmentSearch.value.trim().toLowerCase();

    return appointments.value.filter((item) => {
        if (
            appointmentFilter.value === 'telemedicina' &&
            item.modality !== 'telemedicina'
        ) {
            return false;
        }
        if (
            appointmentFilter.value !== 'all' &&
            appointmentFilter.value !== 'telemedicina' &&
            item.status !== appointmentFilter.value
        ) {
            return false;
        }
        if (!query) {
            return true;
        }
        return (
            item.patientName.toLowerCase().includes(query) ||
            item.documentId.toLowerCase().includes(query) ||
            item.reason.toLowerCase().includes(query)
        );
    });
});

function statusLabel(status: DoctorAppointmentStatus): string {
    switch (status) {
        case 'in_progress':
            return 'En consulta';
        case 'waiting':
            return 'En sala';
        case 'scheduled':
            return 'Programada';
        case 'completed':
            return 'Atendida';
    }
}

function statusBadgeClass(status: DoctorAppointmentStatus): string {
    switch (status) {
        case 'in_progress':
            return 'bg-primary/15 text-primary';
        case 'waiting':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
        case 'completed':
            return 'bg-muted text-muted-foreground';
        default:
            return 'bg-muted/70 text-foreground/80';
    }
}

function severityBadgeClass(severity: DoctorPendingResult['severity']): string {
    switch (severity) {
        case 'critical':
            return 'bg-rose-500/15 text-rose-700 dark:text-rose-300';
        case 'abnormal':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
        default:
            return 'bg-primary/12 text-primary';
    }
}

function severityLabel(severity: DoctorPendingResult['severity']): string {
    switch (severity) {
        case 'critical':
            return 'Crítico';
        case 'abnormal':
            return 'Fuera de rango';
        default:
            return 'En rango';
    }
}

function advanceAppointment(appt: DoctorAppointmentItem): void {
    if (appt.status === 'waiting' || appt.status === 'scheduled') {
        for (const other of appointments.value) {
            if (other.status === 'in_progress') {
                other.status = 'completed';
            }
        }
        appt.status = 'in_progress';
        showToast(
            'Paciente en consulta',
            `${appt.patientName} ingresó a ${appt.roomOrChannel}.`,
        );
        return;
    }

    if (appt.status === 'in_progress') {
        appt.status = 'completed';
        showToast(
            'Consulta finalizada',
            `La atención de ${appt.patientName} se marcó como completada.`,
        );
    }
}

function markResultReviewed(result: DoctorPendingResult): void {
    result.reviewed = true;
    showToast(
        'Resultado revisado',
        `${result.study} de ${result.patientName} archivado en historia.`,
    );
}

function toggleTask(task: DoctorPendingTask): void {
    task.completed = !task.completed;
    showToast(
        task.completed ? 'Pendiente completado' : 'Pendiente reabierto',
        task.title,
    );
}

const CLINICAL_SHORTCUTS = [
    {
        title: 'Consulta Médica',
        description: 'Historia actual, signos vitales y CIE-11',
        href: '/medical-consultation',
        icon: ClipboardCheck,
    },
    {
        title: 'Telemedicina',
        description: 'Videoconsulta OpenVidu y récipes en vivo',
        href: '/telemedicine',
        icon: Video,
    },
    {
        title: 'Evolución del Paciente',
        description: 'Línea temporal clínica por episodios',
        href: '/patient-evolution',
        icon: FileText,
    },
    {
        title: 'Anatomía Interactiva',
        description: 'Atlas corporal para registrar hallazgos',
        href: '/interactive-anatomy',
        icon: Scan,
    },
    {
        title: 'Buscador General',
        description: 'Localizar expedientes, estudios y citas',
        href: '/general-search',
        icon: Search,
    },
];
</script>

<template>
    <div class="crud-page pb-6">
        <Head title="Dashboard Doctores" />

        <!-- Cabecera de página -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="page"
                title="Dashboard Doctores"
                description="Agenda clínica diaria, resultados críticos por validar, bandeja de firmas y accesos a consulta y telemedicina."
            />

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" class="gap-1.5 bg-card" as-child>
                    <Link href="/telemedicine">
                        <Video class="size-4 text-primary" />
                        Telemedicina
                    </Link>
                </Button>
                <Button class="gap-1.5" as-child>
                    <Link href="/medical-consultation">
                        <Stethoscope class="size-4" />
                        Iniciar consulta
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Banner clínico de jornada (contraste AAA en claro y oscuro) -->
        <section
            class="clinical-banner-surface rounded-xl px-6 py-5 shadow-xs sm:px-7"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="min-w-0">
                    <h2
                        class="truncate text-lg font-semibold tracking-tight text-white sm:text-xl"
                    >
                        Jornada clínica · {{ clinicianName }}
                    </h2>
                    <p class="mt-1 text-xs text-white/85 tabular-nums sm:text-sm">
                        Consultorio 04 · Piso 1 ·
                        {{ completedCount }} de {{ appointments.length }} citas
                        atendidas hoy
                    </p>
                </div>

                <div
                    class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] px-3 py-1.5 text-xs font-medium text-white/90 sm:self-center"
                >
                    <Calendar class="size-3.5" />
                    <span>{{ formattedToday }}</span>
                </div>
            </div>
        </section>

        <!-- Barra de pulso clínico -->
        <section
            aria-label="Resumen de la jornada médica"
            class="app-surface-card grid grid-cols-2 divide-y divide-border sm:grid-cols-4 sm:divide-x sm:divide-y-0"
        >
            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Agenda de hoy
                </span>
                <span
                    class="text-lg font-bold text-foreground tabular-nums"
                >
                    {{ appointments.length }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    En sala esperando
                </span>
                <span class="text-lg font-bold text-primary tabular-nums">
                    {{ waitingCount }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Resultados por revisar
                </span>
                <span
                    class="text-lg font-bold tabular-nums"
                    :class="
                        criticalResultsCount > 0
                            ? 'text-rose-600 dark:text-rose-400'
                            : 'text-foreground'
                    "
                >
                    {{ unreviewedResultsCount }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Firmas pendientes
                </span>
                <span
                    class="text-lg font-bold text-foreground tabular-nums"
                >
                    {{ openTasksCount }}
                </span>
            </div>
        </section>

        <!-- Área operativa 8 / 4 -->
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
            <!-- Columna Principal: Agenda del día + Resultados por revisar -->
            <div class="flex flex-col gap-6 lg:col-span-8">
                <!-- Agenda Clínica del Día -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div>
                            <h2
                                class="text-sm font-semibold tracking-tight text-foreground"
                            >
                                Agenda clínica del día
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Pacientes presenciales y videoconsultas con
                                alertas de triaje
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative w-full sm:w-48">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 z-10 size-3.5 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="doctor-agenda-search"
                                    name="doctor_agenda_search"
                                    v-model="appointmentSearch"
                                    type="text"
                                    placeholder="Buscar paciente..."
                                    aria-label="Buscar paciente en agenda"
                                    class="min-h-11 sm:min-h-8 bg-background pl-8 text-base sm:text-xs"
                                />
                            </div>

                            <Select v-model="appointmentFilter">
                                <SelectTrigger
                                    id="doctor-agenda-filter"
                                    aria-label="Filtrar citas por estado o modalidad"
                                    class="min-h-11 sm:min-h-8 w-full sm:w-[156px] bg-background text-base sm:text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todas</SelectItem>
                                    <SelectItem value="waiting">
                                        En sala
                                    </SelectItem>
                                    <SelectItem value="in_progress">
                                        En consulta
                                    </SelectItem>
                                    <SelectItem value="telemedicina">
                                        Telemedicina
                                    </SelectItem>
                                    <SelectItem value="completed">
                                        Atendidas
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div
                        v-if="filteredAppointments.length === 0"
                        class="px-5 py-10 text-center text-xs text-muted-foreground"
                    >
                        No hay citas que coincidan con el filtro seleccionado.
                    </div>

                    <div v-else class="divide-y divide-border">
                        <div
                            v-for="appt in filteredAppointments"
                            :key="appt.id"
                            class="flex flex-col gap-3 px-5 py-4 transition-colors hover:bg-muted/30 sm:flex-row sm:items-center sm:justify-between"
                            :class="
                                appt.status === 'in_progress'
                                    ? 'bg-primary/[0.04]'
                                    : ''
                            "
                        >
                            <div class="flex min-w-0 items-start gap-3.5">
                                <div
                                    class="min-w-[68px] shrink-0 pt-0.5 text-xs font-bold text-foreground tabular-nums"
                                >
                                    {{ appt.time }}
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            class="text-sm font-semibold text-foreground"
                                        >
                                            {{ appt.patientName }}
                                        </span>
                                        <span
                                            class="text-xs text-muted-foreground tabular-nums"
                                        >
                                            {{ appt.documentId }} ·
                                            {{ appt.age }} años
                                        </span>
                                        <span
                                            class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                            :class="
                                                statusBadgeClass(appt.status)
                                            "
                                        >
                                            {{ statusLabel(appt.status) }}
                                        </span>
                                    </div>

                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ appt.reason }}
                                    </p>

                                    <div
                                        class="mt-1.5 flex flex-wrap items-center gap-2 text-[11px]"
                                    >
                                        <span
                                            class="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-0.5 font-medium text-foreground/80"
                                        >
                                            <Video
                                                v-if="
                                                    appt.modality ===
                                                    'telemedicina'
                                                "
                                                class="size-3 text-primary"
                                            />
                                            <Stethoscope
                                                v-else
                                                class="size-3 text-primary"
                                            />
                                            {{ appt.roomOrChannel }}
                                        </span>

                                        <span
                                            v-if="appt.vitalsBrief"
                                            class="text-muted-foreground tabular-nums"
                                        >
                                            {{ appt.vitalsBrief }}
                                        </span>

                                        <span
                                            v-if="appt.clinicalAlert"
                                            class="inline-flex items-center gap-1 rounded-md bg-rose-500/12 px-2 py-0.5 font-semibold text-rose-700 dark:text-rose-300"
                                        >
                                            <AlertTriangle class="size-3" />
                                            {{ appt.clinicalAlert }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-2">
                                <Button
                                    v-if="
                                        appt.modality === 'telemedicina' &&
                                        appt.status !== 'completed'
                                    "
                                    variant="outline"
                                    size="sm"
                                    class="min-h-11 sm:min-h-8 gap-1 bg-card text-xs"
                                    as-child
                                >
                                    <Link href="/telemedicine">
                                        <Video class="size-3.5 text-primary" />
                                        Unirse
                                    </Link>
                                </Button>

                                <Button
                                    v-if="appt.status !== 'completed'"
                                    type="button"
                                    :variant="
                                        appt.status === 'in_progress'
                                            ? 'outline'
                                            : 'default'
                                    "
                                    size="sm"
                                    class="min-h-11 sm:min-h-8 text-xs"
                                    @click="advanceAppointment(appt)"
                                >
                                    {{
                                        appt.status === 'in_progress'
                                            ? 'Completar'
                                            : 'Atender'
                                    }}
                                </Button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Resultados Críticos y de Laboratorio por Revisar -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div class="flex items-center gap-2">
                            <FlaskConical class="size-4 text-primary" />
                            <div>
                                <h2
                                    class="text-sm font-semibold tracking-tight text-foreground"
                                >
                                    Resultados pendientes de revisión
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Alertas de laboratorio recibidas durante la
                                    jornada
                                </p>
                            </div>
                        </div>

                        <span
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground tabular-nums"
                        >
                            {{ unreviewedResultsCount }} pendientes
                        </span>
                    </div>

                    <div class="divide-y divide-border">
                        <div
                            v-for="result in pendingResults"
                            :key="result.id"
                            class="flex flex-col gap-3 px-5 py-3.5 transition-colors hover:bg-muted/30 sm:flex-row sm:items-center sm:justify-between"
                            :class="result.reviewed ? 'opacity-60' : ''"
                        >
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="text-sm font-semibold text-foreground"
                                    >
                                        {{ result.study }}
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="
                                            severityBadgeClass(result.severity)
                                        "
                                    >
                                        {{ severityLabel(result.severity) }}
                                    </span>
                                </div>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    {{ result.patientName }} ·
                                    <strong
                                        class="font-semibold text-foreground tabular-nums"
                                    >
                                        {{ result.finding }}
                                    </strong>
                                    <span class="tabular-nums">
                                        ({{ result.referenceRange }})
                                    </span>
                                    · {{ result.reportedAt }}
                                </p>
                            </div>

                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="min-h-11 sm:min-h-8 shrink-0 gap-1.5 bg-card text-xs"
                                :disabled="result.reviewed"
                                @click="markResultReviewed(result)"
                            >
                                <Check class="size-3.5 text-primary" />
                                {{
                                    result.reviewed
                                        ? 'Revisado'
                                        : 'Marcar revisado'
                                }}
                            </Button>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Columna Lateral: Bandeja de Firmas + Accesos Clínicos -->
            <aside class="flex flex-col gap-6 lg:col-span-4">
                <!-- Bandeja de Firmas y Pendientes Clínicos -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div class="flex items-center gap-2">
                            <FileSignature class="size-4 text-primary" />
                            <h2
                                class="text-sm font-semibold tracking-tight text-foreground"
                            >
                                Firmas y pendientes
                            </h2>
                        </div>
                        <span
                            class="text-xs font-semibold text-muted-foreground tabular-nums"
                        >
                            {{ openTasksCount }}/{{ pendingTasks.length }}
                        </span>
                    </div>

                    <div class="divide-y divide-border">
                        <button
                            v-for="task in pendingTasks"
                            :key="task.id"
                            type="button"
                            class="flex w-full items-start gap-3 px-5 py-3.5 text-left transition-colors hover:bg-muted/35"
                            @click="toggleTask(task)"
                        >
                            <span
                                class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded border transition-colors"
                                :class="
                                    task.completed
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-input bg-background'
                                "
                            >
                                <Check
                                    v-if="task.completed"
                                    class="size-3 stroke-[3]"
                                />
                            </span>

                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-xs font-semibold leading-snug text-foreground"
                                    :class="
                                        task.completed
                                            ? 'line-through opacity-60'
                                            : ''
                                    "
                                >
                                    {{ task.title }}
                                </p>
                                <p
                                    class="mt-0.5 text-[11px] text-muted-foreground"
                                >
                                    {{ task.patientName }} · {{ task.dueLabel }}
                                </p>
                            </div>
                        </button>
                    </div>
                </section>

                <!-- Accesos Clínicos Directos -->
                <section class="app-surface-card overflow-hidden">
                    <div class="border-b border-border px-5 py-4">
                        <h2
                            class="text-sm font-semibold tracking-tight text-foreground"
                        >
                            Herramientas clínicas
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Módulos integrados a tu flujo de consulta
                        </p>
                    </div>

                    <div class="divide-y divide-border">
                        <Link
                            v-for="shortcut in CLINICAL_SHORTCUTS"
                            :key="shortcut.href"
                            :href="shortcut.href"
                            class="group flex items-center gap-3 px-5 py-3 transition-colors hover:bg-muted/35"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                            >
                                <component
                                    :is="shortcut.icon"
                                    class="size-4"
                                />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-xs font-semibold text-foreground"
                                >
                                    {{ shortcut.title }}
                                </p>
                                <p
                                    class="text-[11px] leading-snug text-muted-foreground"
                                >
                                    {{ shortcut.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                            />
                        </Link>
                    </div>
                </section>
            </aside>
        </div>

        <!-- Toast flotante -->
        <Transition name="dash-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="fixed right-5 bottom-5 z-50 flex max-w-sm items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-lg"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/12 text-primary"
                >
                    <CheckCircle2 class="size-4" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-foreground">
                        {{ toastTitle }}
                    </p>
                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                        {{ toastMessage }}
                    </p>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.dash-toast-enter-active,
.dash-toast-leave-active {
    transition:
        opacity 180ms ease-out,
        transform 180ms ease-out;
}

.dash-toast-enter-from,
.dash-toast-leave-to {
    opacity: 0;
    transform: translateY(12px);
}

@media (prefers-reduced-motion: reduce) {
    .dash-toast-enter-active,
    .dash-toast-leave-active {
        transition: none;
    }
}
</style>
