<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Baby,
    ChevronLeft,
    ChevronRight,
    FileText,
    Filter,
    Globe,
    LogOut,
    RefreshCw,
    Search,
    Star,
    User,
    UserPlus,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import AdmitPatientSheet from '@/components/patient_tracking/AdmitPatientSheet.vue';
import PatientTrackingDetailSheet from '@/components/patient_tracking/PatientTrackingDetailSheet.vue';
import PatientTrackingRow from '@/components/patient_tracking/PatientTrackingRow.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { INITIAL_TRACKED_PATIENTS } from '@/data/patientTrackingMock';
import { dashboard } from '@/routes';
import { index as patientTrackingIndexRoute } from '@/routes/patient-tracking';
import type {
    DetailSectionKey,
    RiskLevel,
    TrackedPatient,
    TrackingFilterKey,
} from '@/types/patient_tracking';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Seguimiento de Pacientes',
                href: patientTrackingIndexRoute().url,
            },
        ],
    }),
});

const patients = ref<TrackedPatient[]>(
    INITIAL_TRACKED_PATIENTS.map((p) => ({
        ...p,
        vitals: { ...p.vitals },
        indicators: { ...p.indicators },
        pastEpisodes: [...p.pastEpisodes],
        pendingTasks: [...p.pendingTasks],
        studiesList: [...p.studiesList],
    })),
);

const search = ref('');
const activeFilter = ref<TrackingFilterKey>('all');
const perPage = ref('5');
const currentPage = ref(1);
const isRefreshing = ref(false);
const highlightedPatientId = ref<number | null>(5);
const feedbackBanner = ref<string | null>(null);

const detailSheetOpen = ref(false);
const selectedPatient = ref<TrackedPatient | null>(null);
const selectedSection = ref<DetailSectionKey>('patient_info');
const admitSheetOpen = ref(false);

const FILTER_LABELS: Record<TrackingFilterKey, string> = {
    all: 'Filtrar',
    male: 'Masculino',
    female: 'Femenino',
    adult: 'Adultos (18+)',
    pediatric: 'Pediátricos (<18)',
    vip: 'VIP',
    high_risk: 'Alto riesgo',
};

const admittedPatients = computed(() =>
    patients.value.filter((p) => p.status === 'admitted'),
);

const dischargedPatients = computed(() =>
    patients.value.filter((p) => p.status === 'discharged'),
);

const kpis = computed(() => {
    const admitted = admittedPatients.value;
    const discharged = dischargedPatients.value;
    const vips = admitted.filter((p) => p.isVip);

    return {
        admittedTotal: admitted.length,
        admittedMale: admitted.filter((p) => p.gender === 'M').length,
        admittedFemale: admitted.filter((p) => p.gender === 'F').length,
        dischargedTotal: discharged.length,
        dischargedMale: discharged.filter((p) => p.gender === 'M').length,
        dischargedFemale: discharged.filter((p) => p.gender === 'F').length,
        vipTotal: vips.length,
        vipMale: vips.filter((p) => p.gender === 'M').length,
        vipFemale: vips.filter((p) => p.gender === 'F').length,
    };
});

function normalizeText(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

const filteredPatients = computed<TrackedPatient[]>(() => {
    const query = normalizeText(search.value);

    return admittedPatients.value.filter((patient) => {
        if (activeFilter.value === 'male' && patient.gender !== 'M') {
            return false;
        }
        if (activeFilter.value === 'female' && patient.gender !== 'F') {
            return false;
        }
        if (activeFilter.value === 'adult' && patient.age < 18) {
            return false;
        }
        if (activeFilter.value === 'pediatric' && patient.age >= 18) {
            return false;
        }
        if (activeFilter.value === 'vip' && !patient.isVip) {
            return false;
        }
        if (
            activeFilter.value === 'high_risk' &&
            patient.riskLevel !== 'high'
        ) {
            return false;
        }

        if (query === '') {
            return true;
        }

        const haystack = normalizeText(
            `${patient.fullName} ${patient.documentId} ${patient.locationCode} ${patient.serviceArea} ${patient.attendingDoctor}`,
        );

        return haystack.includes(query);
    });
});

const perPageNumber = computed(() => Math.max(1, Number(perPage.value) || 5));

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filteredPatients.value.length / perPageNumber.value)),
);

const paginatedPatients = computed<TrackedPatient[]>(() => {
    const safePage = Math.min(currentPage.value, totalPages.value);
    const start = (safePage - 1) * perPageNumber.value;

    return filteredPatients.value.slice(start, start + perPageNumber.value);
});

const rangeInfo = computed(() => {
    const total = filteredPatients.value.length;
    if (total === 0) {
        return { from: 0, to: 0, total: 0 };
    }
    const safePage = Math.min(currentPage.value, totalPages.value);
    const from = (safePage - 1) * perPageNumber.value + 1;
    const to = Math.min(total, safePage * perPageNumber.value);

    return { from, to, total };
});

watch([search, activeFilter, perPage], () => {
    currentPage.value = 1;
});

function showFeedback(message: string): void {
    feedbackBanner.value = message;
    setTimeout(() => {
        if (feedbackBanner.value === message) {
            feedbackBanner.value = null;
        }
    }, 2600);
}

function handleRefresh(): void {
    isRefreshing.value = true;
    setTimeout(() => {
        isRefreshing.value = false;
    }, 350);
}

function handleExportPdf(): void {
    window.print();
}

function openPatientSection(payload: {
    patient: TrackedPatient;
    section: DetailSectionKey;
}): void {
    selectedPatient.value = payload.patient;
    selectedSection.value = payload.section;
    highlightedPatientId.value = payload.patient.id;
    detailSheetOpen.value = true;
}

function toggleVip(patientId: number): void {
    const target = patients.value.find((p) => p.id === patientId);
    if (!target) {
        return;
    }
    target.isVip = !target.isVip;
    highlightedPatientId.value = patientId;
}

function cycleRisk(patientId: number): void {
    const target = patients.value.find((p) => p.id === patientId);
    if (!target) {
        return;
    }

    const order: RiskLevel[] = ['low', 'medium', 'high'];
    const nextIdx = (order.indexOf(target.riskLevel) + 1) % order.length;
    target.riskLevel = order[nextIdx];
    highlightedPatientId.value = patientId;
}

function handleSaveRow(patient: TrackedPatient): void {
    highlightedPatientId.value = patient.id;
    showFeedback(`Cambios de ${patient.fullName} guardados en vista local.`);
}

function handlePrintRow(patient: TrackedPatient): void {
    highlightedPatientId.value = patient.id;
    window.print();
}

function handleDischarge(patientId: number): void {
    const target = patients.value.find((p) => p.id === patientId);
    if (!target) {
        return;
    }

    target.status = 'discharged';
    detailSheetOpen.value = false;
    showFeedback(`Egreso registrado para ${target.fullName}.`);
}

function handleAdmitPatient(payload: Omit<TrackedPatient, 'id'>): void {
    const nextId =
        patients.value.reduce((max, p) => Math.max(max, p.id), 0) + 1;
    patients.value.unshift({
        id: nextId,
        ...payload,
    });
    currentPage.value = 1;
    highlightedPatientId.value = nextId;
    showFeedback(`Ingreso registrado para ${payload.fullName}.`);
}

function resetFilters(): void {
    search.value = '';
    activeFilter.value = 'all';
    currentPage.value = 1;
}
</script>

<template>
    <div class="crud-page">
        <Head title="Seguimiento de Pacientes" />

        <!-- Page Heading -->
        <div class="crud-header">
            <Heading
                variant="page"
                title="Seguimiento de Pacientes"
                description="Monitoreo y seguimiento de pacientes en tiempo real"
            />
        </div>

        <!-- 3 KPI Summary Cards (Ingresos, Egresos, VIP) -->
        <div class="grid gap-4 md:grid-cols-3">
            <!-- Card 1: Ingresos -->
            <div
                class="app-surface-card flex items-center justify-between gap-4 px-5 py-4"
            >
                <div class="flex items-center gap-3.5">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <UserPlus class="size-5" />
                    </span>
                    <div>
                        <p
                            class="text-2xl leading-none font-bold tracking-tight text-foreground tabular-nums"
                        >
                            {{ kpis.admittedTotal }}
                        </p>
                        <p class="mt-1 text-xs font-medium text-muted-foreground">
                            Ingresos
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-end gap-2">
                        <span
                            class="inline-flex size-5 items-center justify-center rounded bg-sky-500/15 text-[10px] font-bold text-sky-700 dark:text-sky-300"
                        >
                            M
                        </span>
                        <span
                            class="w-4 text-right text-xs font-semibold text-foreground tabular-nums"
                        >
                            {{ kpis.admittedMale }}
                        </span>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <span
                            class="inline-flex size-5 items-center justify-center rounded bg-rose-500/15 text-[10px] font-bold text-rose-700 dark:text-rose-300"
                        >
                            F
                        </span>
                        <span
                            class="w-4 text-right text-xs font-semibold text-foreground tabular-nums"
                        >
                            {{ kpis.admittedFemale }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Card 2: Egresos -->
            <div
                class="app-surface-card flex items-center justify-between gap-4 px-5 py-4"
            >
                <div class="flex items-center gap-3.5">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-rose-500/12 text-rose-600 dark:bg-rose-500/18 dark:text-rose-400"
                    >
                        <LogOut class="size-5" />
                    </span>
                    <div>
                        <p
                            class="text-2xl leading-none font-bold tracking-tight text-foreground tabular-nums"
                        >
                            {{ kpis.dischargedTotal }}
                        </p>
                        <p class="mt-1 text-xs font-medium text-muted-foreground">
                            Egresos
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-end gap-2">
                        <span
                            class="inline-flex size-5 items-center justify-center rounded bg-sky-500/15 text-[10px] font-bold text-sky-700 dark:text-sky-300"
                        >
                            M
                        </span>
                        <span
                            class="w-4 text-right text-xs font-semibold text-foreground tabular-nums"
                        >
                            {{ kpis.dischargedMale }}
                        </span>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <span
                            class="inline-flex size-5 items-center justify-center rounded bg-rose-500/15 text-[10px] font-bold text-rose-700 dark:text-rose-300"
                        >
                            F
                        </span>
                        <span
                            class="w-4 text-right text-xs font-semibold text-foreground tabular-nums"
                        >
                            {{ kpis.dischargedFemale }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Card 3: VIP -->
            <div
                class="app-surface-card flex items-center justify-between gap-4 px-5 py-4"
            >
                <div class="flex items-center gap-3.5">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:bg-amber-500/20 dark:text-amber-400"
                    >
                        <Star class="size-5 fill-current" />
                    </span>
                    <div>
                        <p
                            class="text-2xl leading-none font-bold tracking-tight text-foreground tabular-nums"
                        >
                            {{ kpis.vipTotal }}
                        </p>
                        <p class="mt-1 text-xs font-medium text-muted-foreground">
                            VIP
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-end gap-2">
                        <span
                            class="inline-flex size-5 items-center justify-center rounded bg-sky-500/15 text-[10px] font-bold text-sky-700 dark:text-sky-300"
                        >
                            M
                        </span>
                        <span
                            class="w-4 text-right text-xs font-semibold text-foreground tabular-nums"
                        >
                            {{ kpis.vipMale }}
                        </span>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <span
                            class="inline-flex size-5 items-center justify-center rounded bg-rose-500/15 text-[10px] font-bold text-rose-700 dark:text-rose-300"
                        >
                            F
                        </span>
                        <span
                            class="w-4 text-right text-xs font-semibold text-foreground tabular-nums"
                        >
                            {{ kpis.vipFemale }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Toolbar: Search, Filter Menu, Reload, Export PDF, Admit Patient -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
        >
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-full sm:w-64">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="patient-tracking-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar paciente..."
                        class="bg-card pl-9"
                        aria-label="Buscar paciente"
                    />
                </div>

                <!-- Filtrar Dropdown Menu (7 clinical filter options) -->
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            type="button"
                            variant="outline"
                            class="bg-card"
                            :class="
                                activeFilter !== 'all'
                                    ? 'border-primary/50 text-primary'
                                    : ''
                            "
                        >
                            <Filter class="size-4" />
                            {{ FILTER_LABELS[activeFilter] }}
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" class="w-52">
                        <DropdownMenuItem
                            :class="
                                activeFilter === 'all'
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : ''
                            "
                            @click="activeFilter = 'all'"
                        >
                            <Globe class="size-4 text-primary" />
                            Todos los pacientes
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            :class="
                                activeFilter === 'male'
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : ''
                            "
                            @click="activeFilter = 'male'"
                        >
                            <span
                                class="inline-flex size-4 items-center justify-center text-sm font-bold text-sky-600 dark:text-sky-400"
                            >
                                ♂
                            </span>
                            Masculino
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            :class="
                                activeFilter === 'female'
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : ''
                            "
                            @click="activeFilter = 'female'"
                        >
                            <span
                                class="inline-flex size-4 items-center justify-center text-sm font-bold text-rose-600 dark:text-rose-400"
                            >
                                ♀
                            </span>
                            Femenino
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            :class="
                                activeFilter === 'adult'
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : ''
                            "
                            @click="activeFilter = 'adult'"
                        >
                            <User class="size-4 text-muted-foreground" />
                            Adultos (18+)
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            :class="
                                activeFilter === 'pediatric'
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : ''
                            "
                            @click="activeFilter = 'pediatric'"
                        >
                            <Baby class="size-4 text-muted-foreground" />
                            Pediátricos (&lt;18)
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            :class="
                                activeFilter === 'vip'
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : ''
                            "
                            @click="activeFilter = 'vip'"
                        >
                            <Star class="size-4 text-amber-500" />
                            VIP
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            :class="
                                activeFilter === 'high_risk'
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : ''
                            "
                            @click="activeFilter = 'high_risk'"
                        >
                            <AlertTriangle class="size-4 text-rose-600 dark:text-rose-400" />
                            Alto riesgo
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>

                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="bg-card"
                    aria-label="Actualizar tablero de seguimiento"
                    @click="handleRefresh"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': isRefreshing }"
                    />
                </Button>

                <Button
                    type="button"
                    variant="outline"
                    class="bg-card"
                    @click="handleExportPdf"
                >
                    <FileText class="size-4" />
                    Exportar PDF
                </Button>

                <Button type="button" @click="admitSheetOpen = true">
                    <UserPlus class="size-4" />
                    Ingresar paciente
                </Button>
            </div>

            <p
                v-if="feedbackBanner"
                class="rounded-md border border-primary/30 bg-primary/10 px-3 py-1.5 text-xs font-medium text-primary"
            >
                {{ feedbackBanner }}
            </p>
        </div>

        <!-- Main Patient Monitoring List Surface -->
        <section class="crud-table-card overflow-hidden">
            <!-- Refreshing Skeleton -->
            <div v-if="isRefreshing" class="divide-y divide-border">
                <div
                    v-for="row in 4"
                    :key="row"
                    class="flex items-center justify-between gap-4 px-4 py-4"
                >
                    <div class="flex items-center gap-3">
                        <div class="flex flex-col gap-2">
                            <div class="h-12 w-24 animate-pulse rounded-xl bg-muted" />
                            <div class="h-11 w-24 animate-pulse rounded-xl bg-muted" />
                        </div>
                        <div class="h-28 w-80 animate-pulse rounded-xl bg-muted sm:w-[410px]" />
                    </div>
                    <div class="hidden flex-col gap-2 lg:flex">
                        <div class="h-8 w-28 animate-pulse rounded-lg bg-muted" />
                        <div class="h-8 w-28 animate-pulse rounded-lg bg-muted" />
                    </div>
                </div>
            </div>

            <!-- Empty Filtered State -->
            <div
                v-else-if="paginatedPatients.length === 0"
                class="flex flex-col items-center justify-center gap-2 px-6 py-14 text-center"
            >
                <p class="text-sm font-medium text-foreground">
                    No se encontraron pacientes con los filtros actuales.
                </p>
                <p class="text-xs text-muted-foreground">
                    Prueba ajustando el término de búsqueda o seleccionando otro
                    criterio en Filtrar.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="mt-2"
                    @click="resetFilters"
                >
                    Restablecer filtros
                </Button>
            </div>

            <!-- Patient Monitoring Rows -->
            <div v-else class="divide-y divide-border">
                <PatientTrackingRow
                    v-for="patient in paginatedPatients"
                    :key="patient.id"
                    :patient="patient"
                    :is-highlighted="highlightedPatientId === patient.id"
                    @open-section="openPatientSection"
                    @toggle-vip="toggleVip"
                    @cycle-risk="cycleRisk"
                    @save-row="handleSaveRow"
                    @print-row="handlePrintRow"
                />
            </div>

            <!-- Footer Pagination Bar -->
            <div
                class="flex flex-col gap-3 border-t border-border bg-muted/15 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                    <span class="tabular-nums">
                        Mostrando
                        <strong class="font-semibold text-foreground">
                            {{ rangeInfo.from }}-{{ rangeInfo.to }}
                        </strong>
                        de
                        <strong class="font-semibold text-foreground">
                            {{ rangeInfo.total }}
                        </strong>
                        pacientes
                    </span>

                    <div class="flex items-center gap-2">
                        <span>Filas por página:</span>
                        <Select v-model="perPage">
                            <SelectTrigger
                                class="h-8 w-[72px] bg-card text-xs tabular-nums"
                                aria-label="Filas por página"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="5">5</SelectItem>
                                <SelectItem value="10">10</SelectItem>
                                <SelectItem value="25">25</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="flex items-center gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-8 bg-card"
                        :disabled="currentPage <= 1"
                        aria-label="Página anterior"
                        @click="currentPage = Math.max(1, currentPage - 1)"
                    >
                        <ChevronLeft class="size-4" />
                    </Button>

                    <Button
                        v-for="page in totalPages"
                        :key="page"
                        type="button"
                        size="icon"
                        class="size-8 text-xs tabular-nums"
                        :variant="currentPage === page ? 'default' : 'outline'"
                        :class="currentPage === page ? '' : 'bg-card'"
                        @click="currentPage = page"
                    >
                        {{ page }}
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-8 bg-card"
                        :disabled="currentPage >= totalPages"
                        aria-label="Página siguiente"
                        @click="
                            currentPage = Math.min(totalPages, currentPage + 1)
                        "
                    >
                        <ChevronRight class="size-4" />
                    </Button>
                </div>
            </div>
        </section>

        <!-- Detail Clinical Sheet -->
        <PatientTrackingDetailSheet
            v-model:open="detailSheetOpen"
            :patient="selectedPatient"
            :initial-section="selectedSection"
            @discharge="handleDischarge"
            @print="handlePrintRow"
        />

        <!-- Admit Patient Sheet -->
        <AdmitPatientSheet
            v-model:open="admitSheetOpen"
            @admit="handleAdmitPatient"
        />
    </div>
</template>
