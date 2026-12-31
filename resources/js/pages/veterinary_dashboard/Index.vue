<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    ArrowUpRight,
    Calculator,
    Cat,
    Check,
    CheckCircle2,
    Clock,
    Dog,
    Droplets,
    Eye,
    FlaskConical,
    PawPrint,
    Scissors,
    Search,
    ShieldCheck,
    Stethoscope,
    Syringe,
    Thermometer,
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
import VeterinaryDosageCalculatorDialog from '@/components/veterinary_dashboard/VeterinaryDosageCalculatorDialog.vue';
import VeterinaryPatientDetailSheet from '@/components/veterinary_dashboard/VeterinaryPatientDetailSheet.vue';
import {
    INITIAL_VETERINARY_APPOINTMENTS,
    INITIAL_VETERINARY_BOXES,
    INITIAL_VETERINARY_LAB_RESULTS,
    INITIAL_VETERINARY_PROPHYLAXIS,
    INITIAL_VETERINARY_SURGERIES,
} from '@/data/veterinaryDashboardMock';
import { dashboard } from '@/routes';
import { index as veterinaryDashboardIndexRoute } from '@/routes/veterinary-dashboard';
import type {
    VeterinaryAppointmentItem,
    VeterinaryAppointmentStatus,
    VeterinaryBoxZone,
    VeterinaryHospitalizationBox,
    VeterinaryLabResultItem,
    VeterinaryProphylaxisItem,
    VeterinarySpecies,
    VeterinarySurgeryItem,
    VeterinarySurgeryStatus,
} from '@/types/veterinary_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Veterinario',
                href: veterinaryDashboardIndexRoute().url,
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
const veterinarianName = computed(
    () => page.props.auth?.user?.name || 'M.V. Alejandro Vargas',
);

const appointments = ref<VeterinaryAppointmentItem[]>(
    INITIAL_VETERINARY_APPOINTMENTS.map((item) => ({
        ...item,
        clinicalAlerts: [...item.clinicalAlerts],
        vitals: { ...item.vitals },
    })),
);
const boxes = ref<VeterinaryHospitalizationBox[]>(
    INITIAL_VETERINARY_BOXES.map((item) => ({ ...item })),
);
const surgeries = ref<VeterinarySurgeryItem[]>(
    INITIAL_VETERINARY_SURGERIES.map((item) => ({ ...item })),
);
const labResults = ref<VeterinaryLabResultItem[]>(
    INITIAL_VETERINARY_LAB_RESULTS.map((item) => ({ ...item })),
);
const prophylaxisItems = ref<VeterinaryProphylaxisItem[]>(
    INITIAL_VETERINARY_PROPHYLAXIS.map((item) => ({ ...item })),
);

const speciesFilter = ref<'all' | VeterinarySpecies>('all');
const statusFilter = ref<'all' | VeterinaryAppointmentStatus>('all');
const searchQuery = ref('');

const selectedPatient = ref<VeterinaryAppointmentItem | null>(null);
const detailSheetOpen = ref(false);

const calculatorOpen = ref(false);
const calculatorWeight = ref<number | null>(null);
const calculatorPatientName = ref<string | null>(null);
const calculatorSpecies = ref<VeterinarySpecies | null>(null);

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

const waitingCount = computed(
    () => appointments.value.filter((a) => a.status === 'waiting').length,
);

const inProgressCount = computed(
    () => appointments.value.filter((a) => a.status === 'in_progress').length,
);

const completedCount = computed(
    () => appointments.value.filter((a) => a.status === 'completed').length,
);

const criticalBoxesCount = computed(
    () =>
        boxes.value.filter(
            (b) => b.acuity === 'critico' || b.acuity === 'prioritario',
        ).length,
);

const pendingProphylaxisCount = computed(
    () => prophylaxisItems.value.filter((p) => !p.applied).length,
);

const unreviewedLabsCount = computed(
    () => labResults.value.filter((l) => !l.reviewed).length,
);

const criticalLabsCount = computed(
    () =>
        labResults.value.filter((l) => !l.reviewed && l.severity === 'critical')
            .length,
);

const filteredAppointments = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return appointments.value.filter((item) => {
        if (
            speciesFilter.value !== 'all' &&
            item.species !== speciesFilter.value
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
            item.petName.toLowerCase().includes(q) ||
            item.breed.toLowerCase().includes(q) ||
            item.tutorName.toLowerCase().includes(q) ||
            item.recordCode.toLowerCase().includes(q) ||
            item.chiefComplaint.toLowerCase().includes(q)
        );
    });
});

function speciesLabel(species: VeterinarySpecies): string {
    if (species === 'canino') {
        return 'Canino';
    }
    if (species === 'felino') {
        return 'Felino';
    }
    return 'Exótico';
}

function modalityLabel(
    modality: VeterinaryAppointmentItem['modality'],
): string {
    if (modality === 'urgencia') {
        return 'Urgencia';
    }
    if (modality === 'cirugia') {
        return 'Cirugía';
    }
    if (modality === 'vacunacion') {
        return 'Vacunación';
    }
    if (modality === 'teleconsulta') {
        return 'Teleconsulta';
    }
    return 'Consulta';
}

function acuityBadgeClass(acuity: VeterinaryAppointmentItem['acuity']): string {
    if (acuity === 'critico') {
        return 'border-destructive/30 bg-destructive/10 text-destructive';
    }
    if (acuity === 'prioritario') {
        return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    if (acuity === 'observacion') {
        return 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-300';
    }
    return 'border-primary/25 bg-primary/10 text-primary';
}

function acuityLabel(acuity: VeterinaryAppointmentItem['acuity']): string {
    if (acuity === 'critico') {
        return 'Crítico';
    }
    if (acuity === 'prioritario') {
        return 'Prioritario';
    }
    if (acuity === 'observacion') {
        return 'Observación';
    }
    return 'Estable';
}

function zoneLabel(zone: VeterinaryBoxZone): string {
    if (zone === 'uci') {
        return 'UCI Veterinaria';
    }
    if (zone === 'felinos') {
        return 'Sala Felina';
    }
    if (zone === 'aislamiento') {
        return 'Aislamiento';
    }
    return 'Sala Canina';
}

function surgeryStatusLabel(status: VeterinarySurgeryStatus): string {
    if (status === 'en_quirofano') {
        return 'En quirófano';
    }
    if (status === 'preanestesia') {
        return 'Pre-anestesia';
    }
    if (status === 'recuperacion') {
        return 'Recuperación';
    }
    return 'Programada';
}

function surgeryStatusClass(status: VeterinarySurgeryStatus): string {
    if (status === 'en_quirofano') {
        return 'border-primary/30 bg-primary/10 text-primary';
    }
    if (status === 'preanestesia') {
        return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    if (status === 'recuperacion') {
        return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
    }
    return 'border-border bg-muted/50 text-muted-foreground';
}

function openPatientDetail(patient: VeterinaryAppointmentItem): void {
    selectedPatient.value = patient;
    detailSheetOpen.value = true;
}

function openDosageCalculator(patient?: VeterinaryAppointmentItem | null): void {
    if (patient) {
        calculatorWeight.value = patient.weightKg;
        calculatorPatientName.value = `${patient.petName} (${speciesLabel(patient.species)} · ${patient.breed})`;
        calculatorSpecies.value = patient.species;
        detailSheetOpen.value = false;
    } else {
        calculatorWeight.value = null;
        calculatorPatientName.value = null;
        calculatorSpecies.value = null;
    }
    calculatorOpen.value = true;
}

function updateAppointmentStatus(
    item: VeterinaryAppointmentItem,
    nextStatus: VeterinaryAppointmentStatus,
): void {
    item.status = nextStatus;

    if (nextStatus === 'in_progress') {
        showToast(
            'Paciente en consultorio',
            `${item.petName} (${item.tutorName}) ingresó a ${item.boxLabel}.`,
        );
    } else if (nextStatus === 'completed') {
        showToast(
            'Consulta finalizada',
            `Episodio de ${item.petName} cerrado y listo para indicaciones al tutor.`,
        );
    }
}

function recordBoxRound(box: VeterinaryHospitalizationBox): void {
    box.checkedInShift = true;
    box.lastCheckLabel = 'Recién evaluado';
    showToast(
        `Ronda registrada · ${box.boxCode}`,
        `Constantes y fluidoterapia (${box.fluidRateMlHr} ml/h) verificadas en ${box.petName}.`,
    );
}

function advanceSurgeryStatus(surgery: VeterinarySurgeryItem): void {
    const order: VeterinarySurgeryStatus[] = [
        'programada',
        'preanestesia',
        'en_quirofano',
        'recuperacion',
    ];
    const currentIndex = order.indexOf(surgery.status);
    if (currentIndex < order.length - 1) {
        surgery.status = order[currentIndex + 1];
        showToast(
            `Quirófano actualizado · ${surgery.petName}`,
            `Estado actualizado a ${surgeryStatusLabel(surgery.status)}.`,
        );
    }
}

function markLabReviewed(lab: VeterinaryLabResultItem): void {
    lab.reviewed = true;
    showToast(
        'Resultado validado',
        `${lab.studyName} de ${lab.petName} marcado como revisado por el veterinario.`,
    );
}

function applyProphylaxis(item: VeterinaryProphylaxisItem): void {
    item.applied = true;
    showToast(
        'Profilaxis aplicada',
        `${item.productName} registrada en cartilla de ${item.petName} (Lote ${item.batchCode}).`,
    );
}
</script>

<template>
    <div class="crud-page space-y-6">
        <Head title="Dashboard Veterinario" />

        <!-- Encabezado clínico -->
        <div
            class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
        >
            <Heading
                variant="page"
                title="Dashboard Veterinario"
                :description="`${formattedToday} · ${veterinarianName} · Agenda por especie, hospitalización, quirófano ASA y profilaxis.`"
            />

            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    class="gap-1.5"
                    @click="openDosageCalculator(null)"
                >
                    <Calculator class="size-4 text-primary" />
                    Calculadora mg/kg
                </Button>
                <Button as-child variant="outline" class="gap-1.5">
                    <Link href="/telemedicine">
                        <Video class="size-4 text-primary" />
                        Teleconsulta
                    </Link>
                </Button>
                <Button as-child class="gap-1.5">
                    <Link href="/medical-consultation">
                        <Stethoscope class="size-4" />
                        Nueva Consulta
                        <ArrowUpRight class="size-3.5" />
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Riel unificado de telemetría veterinaria -->
        <section
            aria-label="Indicadores clínicos del turno veterinario"
            class="app-surface-card grid grid-cols-2 divide-y divide-border xl:grid-cols-4"
        >
            <div class="px-5 py-4 sm:border-r sm:border-b sm:border-border xl:border-b-0">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Agenda Veterinaria
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ appointments.length }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        pacientes hoy
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ waitingCount }} en espera · {{ inProgressCount }} en
                    box · {{ completedCount }}
                    {{ completedCount === 1 ? 'alta' : 'altas' }}
                </p>
            </div>

            <div class="px-5 py-4 sm:border-b sm:border-border xl:border-r xl:border-b-0">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Hospitalización y Boxes
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ boxes.length }} / 6
                    </span>
                    <span class="text-xs text-muted-foreground">
                        boxes activos
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ criticalBoxesCount }} en monitoreo estrecho (UCI /
                    Felinos)
                </p>
            </div>

            <div class="px-5 py-4 sm:border-r sm:border-border">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Vacunas y Profilaxis
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ pendingProphylaxisCount }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        {{
                            pendingProphylaxisCount === 1
                                ? 'dosis pendiente'
                                : 'dosis pendientes'
                        }}
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ prophylaxisItems.length - pendingProphylaxisCount }}
                    {{
                        prophylaxisItems.length - pendingProphylaxisCount === 1
                            ? 'aplicada'
                            : 'aplicadas'
                    }}
                    en cartilla digital
                </p>
            </div>

            <div class="px-5 py-4">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Laboratorio y Quirófano
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight tabular-nums"
                        :class="
                            criticalLabsCount > 0
                                ? 'text-destructive'
                                : 'text-foreground'
                        "
                    >
                        {{ unreviewedLabsCount }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        {{
                            unreviewedLabsCount === 1
                                ? 'estudio sin revisar'
                                : 'estudios sin revisar'
                        }}
                    </span>
                </div>
                <p
                    class="mt-1 text-xs tabular-nums"
                    :class="
                        criticalLabsCount > 0
                            ? 'font-medium text-destructive'
                            : 'text-muted-foreground'
                    "
                >
                    {{ criticalLabsCount }}
                    {{ criticalLabsCount === 1 ? 'crítico' : 'críticos' }} ·
                    {{ surgeries.length }}
                    {{
                        surgeries.length === 1
                            ? 'cirugía programada'
                            : 'cirugías programadas'
                    }}
                </p>
            </div>
        </section>

        <!-- Cuadrícula operativa asimétrica 12 columnas -->
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">
            <!-- Columna principal (8 cols): Agenda por especie + Hospitalización en boxes -->
            <div class="space-y-6 xl:col-span-8">
                <!-- Agenda Clínica Veterinaria -->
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
                                    Agenda Clínica Veterinaria del Día
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Control por especie, peso vivo, constantes
                                    fisiológicas y estado de atención.
                                </p>
                            </div>

                            <!-- Filtro rápido por especie -->
                            <div
                                class="clinic-dashboard-scroll-strip inline-flex max-w-full flex-nowrap items-center gap-1 rounded-lg border border-border bg-muted/40 p-1 sm:flex-wrap"
                                role="group"
                                aria-label="Filtrar por especie"
                            >
                                <button
                                    v-for="option in [
                                        { value: 'all', label: 'Todas' },
                                        { value: 'canino', label: 'Caninos' },
                                        { value: 'felino', label: 'Felinos' },
                                        { value: 'exotico', label: 'Exóticos' },
                                    ] as const"
                                    :key="option.value"
                                    type="button"
                                    class="min-h-11 sm:min-h-8 shrink-0 rounded-md px-2.5 py-1 text-xs font-medium whitespace-nowrap transition-[color,background-color,transform] duration-150 ease-out active:scale-[0.98] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="
                                        speciesFilter === option.value
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="speciesFilter = option.value"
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
                                    id="vet_agenda_search"
                                    v-model="searchQuery"
                                    name="vet_agenda_search"
                                    type="search"
                                    placeholder="Buscar por mascota, raza, tutor o expediente..."
                                    class="pl-9"
                                />
                            </div>
                            <Select
                                v-model="statusFilter"
                                name="vet_agenda_status"
                            >
                                <SelectTrigger
                                    id="vet_agenda_status"
                                    class="w-full sm:w-48"
                                    aria-label="Filtrar por estado de consulta"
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
                                    <SelectItem value="in_progress">
                                        En consultorio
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
                        No hay pacientes veterinarios que coincidan con el
                        filtro seleccionado.
                    </div>

                    <ul v-else class="divide-y divide-border">
                        <li
                            v-for="item in filteredAppointments"
                            :key="item.id"
                            class="px-5 py-4 transition-colors hover:bg-muted/25"
                        >
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                            >
                                <!-- Izquierda: Hora + Identidad + Motivo + Constantes -->
                                <div class="flex min-w-0 items-start gap-3.5">
                                    <div
                                        class="flex w-14 shrink-0 flex-col items-center rounded-lg border border-border bg-muted/30 py-1.5"
                                    >
                                        <span
                                            class="text-sm font-semibold text-foreground tabular-nums"
                                        >
                                            {{ item.time }}
                                        </span>
                                        <span
                                            class="text-[10px] font-medium text-muted-foreground"
                                        >
                                            {{ modalityLabel(item.modality) }}
                                        </span>
                                    </div>

                                    <div class="min-w-0 space-y-1.5">
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <span
                                                class="inline-flex size-6 items-center justify-center rounded-md bg-primary/10 text-primary"
                                            >
                                                <Dog
                                                    v-if="
                                                        item.species ===
                                                        'canino'
                                                    "
                                                    class="size-3.5"
                                                />
                                                <Cat
                                                    v-else-if="
                                                        item.species ===
                                                        'felino'
                                                    "
                                                    class="size-3.5"
                                                />
                                                <PawPrint
                                                    v-else
                                                    class="size-3.5"
                                                />
                                            </span>
                                            <span
                                                class="text-sm font-semibold text-foreground"
                                            >
                                                {{ item.petName }}
                                            </span>
                                            <span
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{ item.breed }} ·
                                                <strong
                                                    class="font-semibold text-foreground tabular-nums"
                                                    >{{
                                                        item.weightKg.toFixed(1)
                                                    }}
                                                    kg</strong
                                                >
                                            </span>
                                            <span
                                                class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium"
                                                :class="
                                                    acuityBadgeClass(
                                                        item.acuity,
                                                    )
                                                "
                                            >
                                                {{ acuityLabel(item.acuity) }}
                                            </span>
                                        </div>

                                        <p
                                            class="text-xs leading-relaxed text-foreground/90"
                                        >
                                            {{ item.chiefComplaint }}
                                        </p>

                                        <div
                                            class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted-foreground"
                                        >
                                            <span>
                                                Tutor:
                                                <strong
                                                    class="font-medium text-foreground"
                                                    >{{
                                                        item.tutorName
                                                    }}</strong
                                                >
                                            </span>
                                            <span>{{ item.boxLabel }}</span>
                                            <span
                                                class="inline-flex items-center gap-1 tabular-nums"
                                            >
                                                <Thermometer
                                                    class="size-3 text-primary"
                                                />
                                                {{
                                                    item.vitals.tempC.toFixed(
                                                        1,
                                                    )
                                                }}
                                                °C
                                            </span>
                                            <span class="tabular-nums">
                                                FC
                                                {{ item.vitals.heartRateBpm }}
                                                lpm
                                            </span>
                                            <span class="tabular-nums">
                                                FR
                                                {{ item.vitals.respRateRpm }}
                                                rpm
                                            </span>
                                        </div>

                                        <div
                                            v-if="
                                                item.clinicalAlerts.length > 0
                                            "
                                            class="flex flex-wrap items-center gap-1.5 pt-0.5"
                                        >
                                            <span
                                                v-for="(
                                                    alert, idx
                                                ) in item.clinicalAlerts"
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

                                <!-- Derecha: Acciones de turno -->
                                <div
                                    class="flex shrink-0 flex-wrap items-center gap-1.5 sm:flex-col sm:items-end"
                                >
                                    <div class="flex items-center gap-1.5">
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
                                                    'in_progress',
                                                )
                                            "
                                        >
                                            Pasar a box
                                        </Button>
                                        <Button
                                            v-else-if="
                                                item.status === 'in_progress'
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

                <!-- Hospitalización y Boxes Veterinarios -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex flex-col gap-2 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Hospitalización, Jaulas y UCI Veterinaria
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Seguimiento de fluidoterapia, escalas de dolor
                                (Glasgow / Feline Grimace) y rondas de guardia.
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-full border border-border bg-muted/40 px-2.5 py-1 text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums sm:self-center"
                        >
                            <Activity class="size-3.5 text-primary" />
                            {{ boxes.length }} hospitalizados
                        </span>
                    </div>

                    <div
                        class="grid grid-cols-1 divide-y divide-border md:grid-cols-2 md:divide-y-0"
                    >
                        <article
                            v-for="(box, index) in boxes"
                            :key="box.id"
                            class="flex flex-col justify-between gap-3 p-5"
                            :class="[
                                index % 2 === 0 ? 'md:border-r md:border-border' : '',
                                index < boxes.length - 2
                                    ? 'md:border-b md:border-border'
                                    : '',
                            ]"
                        >
                            <div class="space-y-2.5">
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <div class="min-w-0">
                                        <div
                                            class="flex flex-wrap items-center gap-1.5"
                                        >
                                            <span
                                                class="rounded-md bg-muted/60 px-2 py-0.5 text-[11px] font-semibold text-foreground"
                                            >
                                                {{ box.boxCode }}
                                            </span>
                                            <span
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                {{ zoneLabel(box.zone) }}
                                            </span>
                                        </div>
                                        <h3
                                            class="mt-1.5 flex items-center gap-1.5 text-sm font-semibold text-foreground"
                                        >
                                            <Dog
                                                v-if="box.species === 'canino'"
                                                class="size-3.5 shrink-0 text-primary"
                                            />
                                            <Cat
                                                v-else
                                                class="size-3.5 shrink-0 text-primary"
                                            />
                                            <span>{{ box.petName }}</span>
                                        </h3>
                                        <p
                                            class="mt-0.5 text-xs text-muted-foreground"
                                        >
                                            {{ box.breed }} ·
                                            <span class="tabular-nums"
                                                >{{
                                                    box.weightKg.toFixed(1)
                                                }}
                                                kg</span
                                            >
                                        </p>
                                    </div>
                                    <span
                                        class="inline-flex shrink-0 items-center rounded-full border px-2 py-0.5 text-[11px] font-medium"
                                        :class="acuityBadgeClass(box.acuity)"
                                    >
                                        {{ acuityLabel(box.acuity) }}
                                    </span>
                                </div>

                                <p
                                    class="text-xs leading-relaxed text-foreground/90"
                                >
                                    {{ box.diagnosis }}
                                </p>

                                <div
                                    class="grid grid-cols-2 gap-3 rounded-lg bg-muted/40 p-2.5 text-[11px]"
                                >
                                    <div>
                                        <span
                                            class="flex items-center gap-1 text-muted-foreground"
                                        >
                                            <Droplets
                                                class="size-3 text-primary"
                                            />
                                            Fluidoterapia
                                        </span>
                                        <p
                                            class="mt-0.5 font-semibold text-foreground tabular-nums"
                                        >
                                            {{ box.fluidRateMlHr }} ml/h
                                        </p>
                                        <p
                                            class="truncate text-[10px] text-muted-foreground"
                                        >
                                            {{ box.fluidType }}
                                        </p>
                                    </div>
                                    <div>
                                        <span class="text-muted-foreground">
                                            Dolor ({{ box.painScaleLabel }})
                                        </span>
                                        <p
                                            class="mt-0.5 font-semibold text-foreground tabular-nums"
                                        >
                                            {{ box.painScore }}
                                        </p>
                                        <p
                                            class="text-[10px] text-muted-foreground tabular-nums"
                                        >
                                            Próx. ronda: {{ box.nextRoundTime }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="flex items-center justify-between gap-2 pt-1"
                            >
                                <span
                                    class="flex items-center gap-1 text-[11px] text-muted-foreground"
                                >
                                    <Clock class="size-3" />
                                    {{ box.lastCheckLabel }}
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        box.checkedInShift
                                            ? 'outline'
                                            : 'default'
                                    "
                                    class="min-h-10 sm:min-h-7 gap-1 px-2.5 text-xs"
                                    @click="recordBoxRound(box)"
                                >
                                    <CheckCircle2 class="size-3.5" />
                                    {{
                                        box.checkedInShift
                                            ? 'Re-evaluar'
                                            : 'Registrar ronda'
                                    }}
                                </Button>
                            </div>
                        </article>
                    </div>
                </section>
            </div>

            <!-- Columna lateral (4 cols): Quirófano ASA + Laboratorio crítico + Vacunación -->
            <div class="space-y-6 xl:col-span-4">
                <!-- Quirófano Veterinario -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
                    >
                        <div class="flex items-center gap-2">
                            <Scissors class="size-4 text-primary" />
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Quirófano y Anestesia
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ surgeries.length }} hoy
                        </span>
                    </div>

                    <ul class="divide-y divide-border">
                        <li
                            v-for="surgery in surgeries"
                            :key="surgery.id"
                            class="px-5 py-3.5"
                        >
                            <div
                                class="flex items-start justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="text-sm font-semibold text-foreground"
                                    >
                                        {{ surgery.petName }}
                                        <span
                                            class="text-xs font-normal text-muted-foreground"
                                        >
                                            · {{ surgery.breed }} ({{
                                                surgery.weightKg.toFixed(1)
                                            }}
                                            kg)
                                        </span>
                                    </p>
                                    <p
                                        class="mt-0.5 text-xs text-foreground/90"
                                    >
                                        {{ surgery.procedure }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="surgeryStatusClass(surgery.status)"
                                >
                                    {{ surgeryStatusLabel(surgery.status) }}
                                </span>
                            </div>

                            <div
                                class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground"
                            >
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="font-semibold text-foreground tabular-nums"
                                        >{{ surgery.time }}</span
                                    >
                                    <span
                                        class="rounded bg-muted/50 px-1.5 py-0.5 font-medium text-foreground"
                                    >
                                        {{ surgery.asaClass }}
                                    </span>
                                    <span
                                        v-if="surgery.fastingConfirmed"
                                        class="inline-flex items-center gap-0.5 text-primary"
                                    >
                                        <ShieldCheck class="size-3" />
                                        Ayuno OK
                                    </span>
                                </div>

                                <button
                                    v-if="surgery.status !== 'recuperacion'"
                                    type="button"
                                    class="rounded px-1 font-semibold text-primary transition-colors hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    @click="advanceSurgeryStatus(surgery)"
                                >
                                    Avanzar fase
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Resultados de Laboratorio e Imagen -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
                    >
                        <div class="flex items-center gap-2">
                            <FlaskConical class="size-4 text-primary" />
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Laboratorio e Imagen
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ unreviewedLabsCount }}
                            {{
                                unreviewedLabsCount === 1
                                    ? 'pendiente'
                                    : 'pendientes'
                            }}
                        </span>
                    </div>

                    <ul class="divide-y divide-border">
                        <li
                            v-for="lab in labResults"
                            :key="lab.id"
                            class="px-5 py-3.5 transition-colors"
                            :class="
                                !lab.reviewed && lab.severity === 'critical'
                                    ? 'bg-destructive/5'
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
                                        {{ lab.petName }} · {{ lab.studyName }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-xs leading-snug text-muted-foreground"
                                    >
                                        {{ lab.summary }}
                                    </p>
                                </div>
                                <span
                                    v-if="lab.severity === 'critical'"
                                    class="shrink-0 rounded-full border border-destructive/30 bg-destructive/10 px-2 py-0.5 text-[10px] font-semibold text-destructive"
                                >
                                    Crítico
                                </span>
                                <span
                                    v-else-if="lab.severity === 'abnormal'"
                                    class="shrink-0 rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:text-amber-300"
                                >
                                    Alterado
                                </span>
                            </div>

                            <div
                                class="mt-2 flex items-center justify-between gap-2 text-[11px] text-muted-foreground"
                            >
                                <span>{{ lab.reportedAt }}</span>
                                <Button
                                    v-if="!lab.reviewed"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    class="min-h-10 sm:min-h-7 px-2 text-xs sm:text-[11px]"
                                    @click="markLabReviewed(lab)"
                                >
                                    Marcar revisado
                                </Button>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 font-medium text-primary"
                                >
                                    <Check class="size-3" />
                                    Revisado
                                </span>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Vacunación y Desparasitación del Día -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
                    >
                        <div class="flex items-center gap-2">
                            <Syringe class="size-4 text-primary" />
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Vacunas y Profilaxis
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ pendingProphylaxisCount }} por aplicar
                        </span>
                    </div>

                    <ul class="divide-y divide-border">
                        <li
                            v-for="item in prophylaxisItems"
                            :key="item.id"
                            class="flex items-start justify-between gap-2.5 px-5 py-3.5"
                        >
                            <div class="min-w-0 space-y-0.5">
                                <p
                                    class="text-xs font-semibold text-foreground"
                                >
                                    {{ item.petName }}
                                    <span
                                        class="font-normal text-muted-foreground"
                                    >
                                        · {{ item.tutorName }}
                                    </span>
                                </p>
                                <p class="text-xs text-foreground/90">
                                    {{ item.productName }}
                                </p>
                                <p
                                    class="text-[11px] text-muted-foreground tabular-nums"
                                >
                                    {{ item.dueTime }} · Vía {{ item.route }} ·
                                    Lote {{ item.batchCode }}
                                </p>
                            </div>

                            <Button
                                v-if="!item.applied"
                                type="button"
                                size="sm"
                                class="min-h-10 sm:min-h-7 shrink-0 px-2.5 text-xs sm:text-[11px]"
                                @click="applyProphylaxis(item)"
                            >
                                Aplicar
                            </Button>
                            <span
                                v-else
                                class="inline-flex shrink-0 items-center gap-1 rounded-md border border-primary/25 bg-primary/10 px-2 py-1 text-[11px] font-medium text-primary"
                            >
                                <Check class="size-3" />
                                Aplicada
                            </span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <!-- Ficha Clínica Veterinaria (Solo lectura) -->
        <VeterinaryPatientDetailSheet
            v-model:open="detailSheetOpen"
            :patient="selectedPatient"
            @open-calculator="openDosageCalculator"
        />

        <!-- Calculadora Veterinaria de Dosis (mg/kg) -->
        <VeterinaryDosageCalculatorDialog
            v-model:open="calculatorOpen"
            :initial-weight-kg="calculatorWeight"
            :initial-patient-name="calculatorPatientName"
            :initial-species="calculatorSpecies"
        />

        <!-- Notificación operativa discreta -->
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
