<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    ArrowUpRight,
    Check,
    CheckCircle2,
    ClipboardList,
    ClipboardPlus,
    Clock,
    FileText,
    HeartPulse,
    Monitor,
    Pill,
    Save,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { RichTextEditor } from '@/components/ui/rich-text';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    INITIAL_NURSE_CARE_TASKS,
    INITIAL_NURSE_MEDICATIONS,
    INITIAL_NURSE_VITAL_WATCH,
} from '@/data/nurseDashboardMock';
import { dashboard } from '@/routes';
import { index as nurseDashboardIndexRoute } from '@/routes/nurse-dashboard';
import type {
    MedicationScheduleStatus,
    News2RiskLevel,
    NurseCareTask,
    NurseMedicationItem,
    NurseVitalWatchItem,
} from '@/types/nurse_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Enfermería',
                href: nurseDashboardIndexRoute().url,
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
const nurseName = computed(
    () => page.props.auth?.user?.name || 'Lic. Mariana Rivas',
);

const medications = ref<NurseMedicationItem[]>(
    INITIAL_NURSE_MEDICATIONS.map((item) => ({ ...item })),
);
const vitalWatchList = ref<NurseVitalWatchItem[]>(
    INITIAL_NURSE_VITAL_WATCH.map((item) => ({ ...item })),
);
const careTasks = ref<NurseCareTask[]>(
    INITIAL_NURSE_CARE_TASKS.map((item) => ({ ...item })),
);

const medicationFilter = ref<'all' | MedicationScheduleStatus>('all');
const sbarNote = ref(
    'S: UCI Cama 5 (C. Pérez) con NEWS2 7 y TA 158/96.\nA: Pendiente Furosemida 40 mg IV y balance hídrico estricto.\nR: Reevaluar signos vitales en 30 min y notificar a Cardiología.',
);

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

function currentTimeLabel(): string {
    const now = new Date();
    const hours = now.getHours();
    const mins = String(now.getMinutes()).padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    return `${hours % 12 || 12}:${mins} ${ampm}`;
}

const pendingMedsCount = computed(
    () => medications.value.filter((m) => m.status !== 'administered').length,
);

const overdueMedsCount = computed(
    () => medications.value.filter((m) => m.status === 'overdue').length,
);

const highAlertPatientsCount = computed(
    () => vitalWatchList.value.filter((v) => v.news2Score >= 5).length,
);

const openCareTasksCount = computed(
    () => careTasks.value.filter((t) => !t.completed).length,
);

const filteredMedications = computed(() => {
    if (medicationFilter.value === 'all') {
        return medications.value;
    }
    return medications.value.filter(
        (item) => item.status === medicationFilter.value,
    );
});

function medStatusLabel(status: MedicationScheduleStatus): string {
    switch (status) {
        case 'overdue':
            return 'Atrasada';
        case 'due':
            return 'Próxima';
        case 'administered':
            return 'Administrada';
    }
}

function medStatusClass(status: MedicationScheduleStatus): string {
    switch (status) {
        case 'overdue':
            return 'bg-rose-500/15 text-rose-700 dark:text-rose-300';
        case 'due':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
        case 'administered':
            return 'bg-primary/12 text-primary';
    }
}

function news2BadgeClass(level: News2RiskLevel): string {
    switch (level) {
        case 'high':
            return 'bg-rose-500/15 text-rose-700 dark:text-rose-300';
        case 'medium':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
        default:
            return 'bg-primary/12 text-primary';
    }
}

function administerMedication(item: NurseMedicationItem): void {
    const time = currentTimeLabel();
    item.status = 'administered';
    item.administeredAt = time;
    showToast(
        'Dosis administrada (eMAR)',
        `${item.drug} ${item.dosage} (${item.route}) registrado para ${item.patientName} a las ${time}.`,
    );
}

function confirmVitalRecheck(item: NurseVitalWatchItem): void {
    item.rechecked = true;
    item.lastCheck = 'Recién verificado';
    showToast(
        'Signos vitales revalidados',
        `Control de ${item.patientName} (${item.room}) actualizado en la guardia.`,
    );
}

function toggleCareTask(task: NurseCareTask): void {
    task.completed = !task.completed;
    showToast(
        task.completed ? 'Cuidado registrado' : 'Cuidado reabierto',
        `${task.procedure} (${task.room}).`,
    );
}

function saveSbarDraft(): void {
    showToast(
        'Entrega de guardia SBAR guardada',
        `Resumen actualizado a las ${currentTimeLabel()} para el relevo de turno.`,
    );
}

const NURSING_SHORTCUTS = [
    {
        title: 'Triaje Preconsulta',
        description: 'Antecedentes, alergias y toma inicial de vitales',
        href: '/preconsultation-triage',
        icon: ClipboardPlus,
    },
    {
        title: 'Seguimiento de Pacientes',
        description: 'Monitoreo por cama, riesgo y estancia',
        href: '/patient-tracking',
        icon: Activity,
    },
    {
        title: 'Evolución del Paciente',
        description: 'Notas de enfermería e indicaciones activas',
        href: '/patient-evolution',
        icon: FileText,
    },
    {
        title: 'Sala de Espera',
        description: 'Flujo de pacientes listos para atención',
        href: '/waiting-room',
        icon: Monitor,
    },
];
</script>

<template>
    <div class="crud-page pb-6">
        <Head title="Dashboard Enfermería" />

        <!-- Cabecera de página -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="page"
                title="Dashboard Enfermería"
                description="Ronda de medicación eMAR, vigilancia hemodinámica NEWS2, cuidados de guardia y entrega de turno SBAR."
            />

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" class="gap-1.5 bg-card" as-child>
                    <Link href="/patient-tracking">
                        <Activity class="size-4 text-primary" />
                        Seguimiento
                    </Link>
                </Button>
                <Button class="gap-1.5" as-child>
                    <Link href="/preconsultation-triage">
                        <ClipboardPlus class="size-4" />
                        Nuevo triaje
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Banner de turno de enfermería -->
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
                        Guardia de Enfermería · {{ nurseName }}
                    </h2>
                    <p class="mt-1 text-xs text-white/85 sm:text-sm">
                        Piso 2 · Hospitalización, UCI y Estación de Triaje ·
                        Protocolo de los 5 correctos activo
                    </p>
                </div>

                <div
                    class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] px-3 py-1.5 text-xs font-medium text-white/90 tabular-nums sm:self-center"
                >
                    <Clock class="size-3.5" />
                    <span>Turno Diurno · 07:00 – 19:00</span>
                </div>
            </div>
        </section>

        <!-- Barra de pulso asistencial -->
        <section
            aria-label="Resumen de guardia de enfermería"
            class="app-surface-card grid grid-cols-2 divide-y divide-border sm:grid-cols-4 sm:divide-x sm:divide-y-0"
        >
            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Pacientes bajo cuidado
                </span>
                <span class="text-lg font-bold text-foreground tabular-nums">
                    {{ vitalWatchList.length }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Alertas NEWS2 ≥ 5
                </span>
                <span
                    class="text-lg font-bold tabular-nums"
                    :class="
                        highAlertPatientsCount > 0
                            ? 'text-rose-600 dark:text-rose-400'
                            : 'text-foreground'
                    "
                >
                    {{ highAlertPatientsCount }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Dosis pendientes (eMAR)
                </span>
                <span
                    class="text-lg font-bold tabular-nums"
                    :class="
                        overdueMedsCount > 0
                            ? 'text-amber-600 dark:text-amber-400'
                            : 'text-primary'
                    "
                >
                    {{ pendingMedsCount }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Cuidados por realizar
                </span>
                <span class="text-lg font-bold text-foreground tabular-nums">
                    {{ openCareTasksCount }}
                </span>
            </div>
        </section>

        <!-- Área operativa 8 / 4 -->
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
            <!-- Columna Principal: Ronda eMAR + Vigilancia NEWS2 -->
            <div class="flex flex-col gap-6 lg:col-span-8">
                <!-- Ronda de Medicación (eMAR) -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex items-center gap-2">
                            <Pill class="size-4 text-primary" />
                            <div>
                                <h2
                                    class="text-sm font-semibold tracking-tight text-foreground"
                                >
                                    Ronda de medicación programada (eMAR)
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Administración controlada por cama, vía y
                                    alertas de alergia
                                </p>
                            </div>
                        </div>

                        <Select v-model="medicationFilter">
                            <SelectTrigger
                                id="nurse-med-filter"
                                aria-label="Filtrar ronda de medicación"
                                class="min-h-11 sm:min-h-8 w-full sm:w-[164px] bg-background text-base sm:text-xs"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todas</SelectItem>
                                <SelectItem value="overdue">
                                    Atrasadas
                                </SelectItem>
                                <SelectItem value="due">Próximas</SelectItem>
                                <SelectItem value="administered">
                                    Administradas
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div
                        v-if="filteredMedications.length === 0"
                        class="px-5 py-10 text-center text-xs text-muted-foreground"
                    >
                        No hay dosis registradas en este filtro.
                    </div>

                    <div v-else class="divide-y divide-border">
                        <div
                            v-for="med in filteredMedications"
                            :key="med.id"
                            class="flex flex-col gap-3 px-5 py-4 transition-colors hover:bg-muted/30 sm:flex-row sm:items-center sm:justify-between"
                            :class="
                                med.status === 'administered'
                                    ? 'opacity-65'
                                    : ''
                            "
                        >
                            <div class="flex min-w-0 items-start gap-3.5">
                                <div
                                    class="min-w-[68px] shrink-0 pt-0.5 text-xs font-bold text-foreground tabular-nums"
                                >
                                    {{ med.scheduledTime }}
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            class="text-sm font-semibold text-foreground"
                                        >
                                            {{ med.drug }} · {{ med.dosage }}
                                        </span>
                                        <span
                                            class="rounded-md border border-border bg-muted/50 px-1.5 py-0.5 text-[10px] font-bold text-foreground"
                                        >
                                            {{ med.route }}
                                        </span>
                                        <span
                                            class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                            :class="medStatusClass(med.status)"
                                        >
                                            {{ medStatusLabel(med.status) }}
                                        </span>
                                    </div>

                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        <strong
                                            class="font-medium text-foreground"
                                        >
                                            {{ med.room }}
                                        </strong>
                                        · {{ med.patientName }}
                                        <span
                                            v-if="med.administeredAt"
                                            class="tabular-nums"
                                        >
                                            · Aplicada {{ med.administeredAt }}
                                        </span>
                                    </p>

                                    <span
                                        v-if="med.allergyAlert"
                                        class="mt-1.5 inline-flex items-center gap-1 rounded-md bg-rose-500/12 px-2 py-0.5 text-[11px] font-semibold text-rose-700 dark:text-rose-300"
                                    >
                                        <AlertTriangle class="size-3" />
                                        {{ med.allergyAlert }}
                                    </span>
                                </div>
                            </div>

                            <Button
                                type="button"
                                :variant="
                                    med.status === 'overdue'
                                        ? 'default'
                                        : 'outline'
                                "
                                size="sm"
                                class="min-h-11 sm:min-h-8 shrink-0 gap-1.5 text-xs"
                                :disabled="med.status === 'administered'"
                                @click="administerMedication(med)"
                            >
                                <Check class="size-3.5" />
                                {{
                                    med.status === 'administered'
                                        ? 'Aplicada'
                                        : 'Administrar'
                                }}
                            </Button>
                        </div>
                    </div>
                </section>

                <!-- Vigilancia de Signos Vitales y NEWS2 -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div class="flex items-center gap-2">
                            <HeartPulse class="size-4 text-primary" />
                            <div>
                                <h2
                                    class="text-sm font-semibold tracking-tight text-foreground"
                                >
                                    Vigilancia hemodinámica (NEWS2)
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Pacientes priorizados por puntaje de alerta
                                    temprana
                                </p>
                            </div>
                        </div>

                        <Button variant="ghost" size="sm" as-child>
                            <Link href="/patient-tracking">
                                Ver tablero
                                <ArrowUpRight class="size-3.5" />
                            </Link>
                        </Button>
                    </div>

                    <div class="divide-y divide-border">
                        <div
                            v-for="patient in vitalWatchList"
                            :key="patient.id"
                            class="flex flex-col gap-3 px-5 py-4 transition-colors hover:bg-muted/30 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="rounded-md border border-border bg-muted/40 px-2 py-0.5 text-[11px] font-bold text-foreground"
                                    >
                                        {{ patient.room }}
                                    </span>
                                    <span
                                        class="text-sm font-semibold text-foreground"
                                    >
                                        {{ patient.patientName }}
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums"
                                        :class="
                                            news2BadgeClass(patient.riskLevel)
                                        "
                                    >
                                        NEWS2: {{ patient.news2Score }}
                                    </span>
                                </div>

                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ patient.diagnosis }}
                                </p>

                                <div
                                    class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-foreground tabular-nums"
                                >
                                    <span>
                                        <span class="text-muted-foreground">
                                            TA:
                                        </span>
                                        <strong>{{ patient.bp }}</strong>
                                    </span>
                                    <span>
                                        <span class="text-muted-foreground">
                                            FC:
                                        </span>
                                        <strong>{{ patient.hr }} lpm</strong>
                                    </span>
                                    <span>
                                        <span class="text-muted-foreground">
                                            SpO2:
                                        </span>
                                        <strong>{{ patient.spo2 }}%</strong>
                                    </span>
                                    <span>
                                        <span class="text-muted-foreground">
                                            Temp:
                                        </span>
                                        <strong>{{ patient.temp }}</strong>
                                    </span>
                                    <span class="text-muted-foreground">
                                        · {{ patient.lastCheck }}
                                    </span>
                                </div>
                            </div>

                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="min-h-11 sm:min-h-8 shrink-0 gap-1.5 bg-card text-xs"
                                :disabled="patient.rechecked"
                                @click="confirmVitalRecheck(patient)"
                            >
                                <Check class="size-3.5 text-primary" />
                                {{
                                    patient.rechecked
                                        ? 'Verificado'
                                        : 'Registrar control'
                                }}
                            </Button>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Columna Lateral: Cuidados + Entrega SBAR + Accesos -->
            <aside class="flex flex-col gap-6 lg:col-span-4">
                <!-- Cuidados y Procedimientos de Guardia -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div class="flex items-center gap-2">
                            <ClipboardList class="size-4 text-primary" />
                            <h2
                                class="text-sm font-semibold tracking-tight text-foreground"
                            >
                                Cuidados de guardia
                            </h2>
                        </div>
                        <span
                            class="text-xs font-semibold text-muted-foreground tabular-nums"
                        >
                            {{ openCareTasksCount }}/{{ careTasks.length }}
                        </span>
                    </div>

                    <div class="divide-y divide-border">
                        <button
                            v-for="task in careTasks"
                            :key="task.id"
                            type="button"
                            class="flex w-full items-start gap-3 px-5 py-3.5 text-left transition-colors hover:bg-muted/35"
                            @click="toggleCareTask(task)"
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
                                    {{ task.procedure }}
                                </p>
                                <p
                                    class="mt-0.5 text-[11px] text-muted-foreground tabular-nums"
                                >
                                    {{ task.room }} · {{ task.patientName }} ·
                                    {{ task.dueTime }}
                                </p>
                            </div>
                        </button>
                    </div>
                </section>

                <!-- Nota rápida de Entrega de Guardia (SBAR) -->
                <section class="app-surface-card p-5">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <label
                            for="nurse-sbar-note"
                            class="text-sm font-semibold text-foreground"
                        >
                            Entrega de guardia (SBAR)
                        </label>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="min-h-11 sm:min-h-8 gap-1.5 bg-card text-xs"
                            @click="saveSbarDraft"
                        >
                            <Save class="size-3.5 text-primary" />
                            Guardar
                        </Button>
                    </div>
                    <p class="mb-2.5 text-xs text-muted-foreground">
                        Situación, antecedentes, evaluación y recomendaciones
                        para el relevo.
                    </p>
                    <RichTextEditor
                        id="nurse-sbar-note"
                        name="sbar_note"
                        v-model="sbarNote"
                        compact
                        min-height="104px"
                        placeholder="Situación, antecedentes, evaluación y recomendaciones..."
                    />
                </section>

                <!-- Accesos Directos de Enfermería -->
                <section class="app-surface-card overflow-hidden">
                    <div class="border-b border-border px-5 py-4">
                        <h2
                            class="text-sm font-semibold tracking-tight text-foreground"
                        >
                            Accesos asistenciales
                        </h2>
                    </div>

                    <div class="divide-y divide-border">
                        <Link
                            v-for="shortcut in NURSING_SHORTCUTS"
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
