<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    Eye,
    Link2,
    Pencil,
    RotateCcw,
    Search,
    Siren,
    Trash2,
    UserRoundX,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import EmergencyCareDetailSheet from '@/components/emergency_care/EmergencyCareDetailSheet.vue';
import EmergencyCareFormSheet from '@/components/emergency_care/EmergencyCareFormSheet.vue';
import LinkEmergencyPatientSheet from '@/components/emergency_care/LinkEmergencyPatientSheet.vue';
import Heading from '@/components/Heading.vue';
import MobileFiltersSheet from '@/components/MobileFiltersSheet.vue';
import TableSkeletonRows, {
    type TableSkeletonColumn,
} from '@/components/TableSkeletonRows.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useRoleRouting } from '@/composables/useRoleRouting';
import {
    destroy as destroyEmergencyRoute,
    index as indexEmergencyRoute,
} from '@/routes/emergency-care';
import type {
    EmergencyCareCatalogs,
    EmergencyCareFilters,
    EmergencyCareItem,
    EmergencyCareKpis,
    EmergencyCarePagination,
} from '@/types/emergency_care';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Atención de Emergencia', href: '/emergency-care' },
        ],
    }),
});

const props = defineProps<{
    items: EmergencyCarePagination<EmergencyCareItem>;
    filters: EmergencyCareFilters;
    kpis: EmergencyCareKpis;
    catalogs: EmergencyCareCatalogs;
    permissions: {
        create: boolean;
        update: boolean;
        delete: boolean;
    };
}>();

const { roleSlug } = useRoleRouting();

const emergencySkeletonColumns: TableSkeletonColumn[] = [
    { variant: 'two-line' },
    { variant: 'two-line' },
    { variant: 'two-line' },
    { variant: 'two-line' },
    { variant: 'badge' },
    { variant: 'text' },
    { variant: 'actions', align: 'right' },
];

const search = ref(props.filters.search ?? '');
const statusFilter = ref(props.filters.status || 'all');
const triageFilter = ref(props.filters.triage_level || 'all');
const eventTypeFilter = ref(props.filters.event_type || 'all');
const onlyUnidentified = ref(Boolean(props.filters.only_unidentified));
const isLoading = ref(false);

const formSheetOpen = ref(false);
const editingItem = ref<EmergencyCareItem | null>(null);

const detailSheetOpen = ref(false);
const detailItem = ref<EmergencyCareItem | null>(null);

const linkSheetOpen = ref(false);
const itemToLink = ref<EmergencyCareItem | null>(null);

const deleteDialogOpen = ref(false);
const itemToDelete = ref<EmergencyCareItem | null>(null);
const isDeleting = ref(false);

let filterTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (filterTimer) {
        clearTimeout(filterTimer);
    }
});

function applyFilters(page = 1): void {
    const query: Record<string, string | number | boolean> = {
        per_page: props.filters.per_page || 15,
    };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (statusFilter.value !== 'all') {
        query.status = statusFilter.value;
    }

    if (triageFilter.value !== 'all') {
        query.triage_level = triageFilter.value;
    }

    if (eventTypeFilter.value !== 'all') {
        query.event_type = eventTypeFilter.value;
    }

    if (onlyUnidentified.value) {
        query.only_unidentified = '1';
    }

    if (page > 1) {
        query.page = page;
    }

    router.get(
        indexEmergencyRoute.url(
            { role: roleSlug.value },
            { query },
        ),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                isLoading.value = true;
            },
            onFinish: () => {
                isLoading.value = false;
            },
        },
    );
}

watch(search, () => {
    if (filterTimer) {
        clearTimeout(filterTimer);
    }

    filterTimer = setTimeout(() => {
        applyFilters(1);
    }, 350);
});

watch([statusFilter, triageFilter, eventTypeFilter, onlyUnidentified], () => {
    applyFilters(1);
});

const activeFiltersCount = computed<number>(() => {
    let count = 0;
    if (triageFilter.value !== 'all') count += 1;
    if (statusFilter.value !== 'all') count += 1;
    if (eventTypeFilter.value !== 'all') count += 1;

    return count;
});

function resetFilters(): void {
    search.value = '';
    statusFilter.value = 'all';
    triageFilter.value = 'all';
    eventTypeFilter.value = 'all';
    onlyUnidentified.value = false;
}

function openCreate(): void {
    editingItem.value = null;
    formSheetOpen.value = true;
}

function openEdit(item: EmergencyCareItem): void {
    detailSheetOpen.value = false;
    editingItem.value = item;
    formSheetOpen.value = true;
}

function openDetail(item: EmergencyCareItem): void {
    detailItem.value = item;
    detailSheetOpen.value = true;
}

function openLinkPatient(item: EmergencyCareItem): void {
    detailSheetOpen.value = false;
    itemToLink.value = item;
    linkSheetOpen.value = true;
}

function promptDelete(item: EmergencyCareItem): void {
    itemToDelete.value = item;
    deleteDialogOpen.value = true;
}

function confirmDelete(): void {
    if (!itemToDelete.value || isDeleting.value) {
        return;
    }

    const url = destroyEmergencyRoute.url({
        role: roleSlug.value,
        emergencyCare: itemToDelete.value.id,
    });

    router.delete(url, {
        preserveScroll: true,
        onStart: () => {
            isDeleting.value = true;
        },
        onSuccess: () => {
            deleteDialogOpen.value = false;
            itemToDelete.value = null;
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    try {
        return new Date(iso).toLocaleString('es-VE', {
            dateStyle: 'short',
            timeStyle: 'short',
        });
    } catch {
        return iso;
    }
}

function triageBadgeClass(color: string): string {
    return `text-bg-${color}`;
}

function goToUrl(url: string | null): void {
    if (!url) {
        return;
    }

    router.get(
        url,
        {},
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                isLoading.value = true;
            },
            onFinish: () => {
                isLoading.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="emg-page container-fluid px-3 px-md-4 py-3 py-md-4">
        <Head title="Atención de Emergencia" />

        <header class="emg-header">
            <div class="emg-header-copy">
                <span class="emg-badge clinic-text-xs mb-1">
                    <Siren :size="14" aria-hidden="true" />
                    <span>Urgencias y Primeros Auxilios</span>
                </span>
                <Heading variant="page" title="Atención de Emergencia" />
                <p class="emg-subtitle clinic-text-sm mb-0">
                    Registra accidentes, primeros auxilios y emergencias con
                    asignación del equipo médico y de enfermería. Soporta
                    pacientes registrados, registro rápido y pacientes no
                    identificados (NN).
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <Button
                    v-if="permissions.create"
                    type="button"
                    class="emg-create-btn"
                    data-test="create-emergency-btn"
                    @click="openCreate"
                >
                    <Siren :size="16" aria-hidden="true" />
                    <span>Registrar Emergencia</span>
                </Button>
            </div>
        </header>

        <!-- KPIs -->
        <section class="row g-3 mb-4" aria-label="Indicadores de emergencias">
            <div class="col-6 col-xl-3">
                <div class="app-surface-card emg-kpi">
                    <span class="clinic-text-xs text-body-secondary">
                        Total registrados
                    </span>
                    <span class="clinic-text-hero fw-bold clinic-tabular">
                        {{ kpis.total }}
                    </span>
                    <span class="clinic-text-xs text-body-secondary">
                        {{ kpis.todayCount }} hoy
                    </span>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="app-surface-card emg-kpi emg-kpi--danger">
                    <span class="clinic-text-xs text-body-secondary">
                        Triaje crítico (I–II)
                    </span>
                    <span
                        class="clinic-text-hero fw-bold clinic-tabular text-danger"
                    >
                        {{ kpis.criticalTriage }}
                    </span>
                    <span class="clinic-text-xs text-body-secondary">
                        Casos activos
                    </span>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="app-surface-card emg-kpi">
                    <span class="clinic-text-xs text-body-secondary">
                        En atención
                    </span>
                    <span
                        class="clinic-text-hero fw-bold clinic-tabular text-primary"
                    >
                        {{ kpis.inAttention }}
                    </span>
                    <span class="clinic-text-xs text-body-secondary">
                        Requieren seguimiento
                    </span>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <button
                    type="button"
                    class="app-surface-card emg-kpi emg-kpi--btn w-100 text-start"
                    :class="{ 'is-active': onlyUnidentified }"
                    @click="onlyUnidentified = !onlyUnidentified"
                >
                    <span class="clinic-text-xs text-body-secondary">
                        Pendientes NN
                    </span>
                    <span
                        class="clinic-text-hero fw-bold clinic-tabular text-warning-emphasis"
                    >
                        {{ kpis.unidentifiedPending }}
                    </span>
                    <span class="clinic-text-xs text-body-secondary">
                        Por identificar
                    </span>
                </button>
            </div>
        </section>

        <!-- Barra de filtros -->
        <section class="app-surface-card emg-filters mb-3">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label
                        for="emg_search"
                        class="clinic-text-xs fw-semibold mb-1 d-block"
                    >
                        Buscar
                    </label>
                    <div class="d-flex align-items-center gap-2">
                        <div class="emg-search-wrap flex-grow-1 min-w-0">
                            <Search
                                :size="15"
                                class="emg-search-icon"
                                aria-hidden="true"
                            />
                            <Input
                                id="emg_search"
                                v-model="search"
                                type="search"
                                placeholder="Código, paciente, cédula, alias o motivo..."
                                class="emg-filter-input emg-filter-input--icon"
                            />
                        </div>

                        <MobileFiltersSheet
                            title="Filtrar emergencias"
                            description="Filtra los eventos por nivel de triaje, estado o tipo."
                            :active-count="activeFiltersCount"
                            @reset="resetFilters"
                        >
                            <div class="d-flex flex-column gap-1">
                                <span class="clinic-text-xs fw-semibold text-body-secondary">
                                    Triaje
                                </span>
                                <Select v-model="triageFilter">
                                    <SelectTrigger class="w-100" aria-label="Filtrar por triaje en móvil">
                                        <SelectValue placeholder="Todos" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Todos</SelectItem>
                                        <SelectItem
                                            v-for="opt in catalogs.triageLevels"
                                            :key="opt.value"
                                            :value="opt.value"
                                        >
                                            {{ opt.shortLabel }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div class="d-flex flex-column gap-1">
                                <span class="clinic-text-xs fw-semibold text-body-secondary">
                                    Estado
                                </span>
                                <Select v-model="statusFilter">
                                    <SelectTrigger class="w-100" aria-label="Filtrar por estado en móvil">
                                        <SelectValue placeholder="Todos" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Todos</SelectItem>
                                        <SelectItem
                                            v-for="opt in catalogs.statuses"
                                            :key="opt.value"
                                            :value="opt.value"
                                        >
                                            {{ opt.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div class="d-flex flex-column gap-1">
                                <span class="clinic-text-xs fw-semibold text-body-secondary">
                                    Tipo
                                </span>
                                <Select v-model="eventTypeFilter">
                                    <SelectTrigger class="w-100" aria-label="Filtrar por tipo en móvil">
                                        <SelectValue placeholder="Todos" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Todos</SelectItem>
                                        <SelectItem
                                            v-for="opt in catalogs.eventTypes"
                                            :key="opt.value"
                                            :value="opt.value"
                                        >
                                            {{ opt.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </MobileFiltersSheet>
                    </div>
                </div>

                <div class="d-none d-md-block col-md-2">
                    <label
                        for="emg_triage_filter"
                        class="clinic-text-xs fw-semibold mb-1 d-block"
                    >
                        Triaje
                    </label>
                    <Select v-model="triageFilter">
                        <SelectTrigger
                            id="emg_triage_filter"
                            class="emg-filter-input w-100"
                        >
                            <SelectValue placeholder="Todos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos</SelectItem>
                            <SelectItem
                                v-for="opt in catalogs.triageLevels"
                                :key="opt.value"
                                :value="opt.value"
                            >
                                {{ opt.shortLabel }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="d-none d-md-block col-md-3">
                    <label
                        for="emg_status_filter"
                        class="clinic-text-xs fw-semibold mb-1 d-block"
                    >
                        Estado
                    </label>
                    <Select v-model="statusFilter">
                        <SelectTrigger
                            id="emg_status_filter"
                            class="emg-filter-input w-100"
                        >
                            <SelectValue placeholder="Todos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos</SelectItem>
                            <SelectItem
                                v-for="opt in catalogs.statuses"
                                :key="opt.value"
                                :value="opt.value"
                            >
                                {{ opt.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="d-none d-md-block col-md-2">
                    <label
                        for="emg_type_filter"
                        class="clinic-text-xs fw-semibold mb-1 d-block"
                    >
                        Tipo
                    </label>
                    <Select v-model="eventTypeFilter">
                        <SelectTrigger
                            id="emg_type_filter"
                            class="emg-filter-input w-100"
                        >
                            <SelectValue placeholder="Todos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos</SelectItem>
                            <SelectItem
                                v-for="opt in catalogs.eventTypes"
                                :key="opt.value"
                                :value="opt.value"
                            >
                                {{ opt.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="d-none d-md-flex col-md-1 justify-content-md-end">
                    <Button
                        type="button"
                        variant="outline"
                        class="emg-reset-btn w-100"
                        aria-label="Restablecer filtros"
                        @click="resetFilters"
                    >
                        <RotateCcw :size="15" aria-hidden="true" />
                    </Button>
                </div>
            </div>
        </section>

        <!-- Tabla -->
        <section
            class="app-surface-card emg-table-card"
            :aria-busy="isLoading"
        >
            <!-- Tarjetas móviles de emergencias (< 768px) -->
            <div class="clinic-mobile-card-list d-md-none p-3">
                <template v-if="isLoading">
                    <div
                        v-for="row in 4"
                        :key="`emg-skel-${row}`"
                        class="clinic-mobile-record-card"
                    >
                        <div class="clinic-skeleton" style="width: 45%; height: 0.9rem" />
                        <div class="clinic-skeleton" style="width: 85%; height: 1.1rem" />
                        <div class="clinic-skeleton" style="width: 100%; height: 2rem" />
                    </div>
                </template>

                <div
                    v-else-if="items.data.length === 0"
                    class="clinic-mobile-record-empty d-flex flex-column align-items-center gap-2"
                >
                    <Activity :size="24" aria-hidden="true" />
                    <p class="mb-0 clinic-text-sm">
                        No se encontraron eventos de emergencia con los filtros aplicados.
                    </p>
                    <Button
                        v-if="permissions.create"
                        type="button"
                        size="sm"
                        @click="openCreate"
                    >
                        Registrar primera emergencia
                    </Button>
                </div>

                <template v-else>
                    <article
                        v-for="item in items.data"
                        :key="`emg-card-${item.id}`"
                        class="clinic-mobile-record-card is-tappable"
                        tabindex="0"
                        :aria-label="`Ver emergencia ${item.eventCode}`"
                        @click="openDetail(item)"
                        @keydown.enter.self="openDetail(item)"
                    >
                        <div class="clinic-mobile-record-header">
                            <div class="min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="fw-semibold clinic-text-sm clinic-tabular">
                                        {{ item.eventCode }}
                                    </span>
                                    <span
                                        class="badge rounded-pill clinic-text-xs clinic-tabular"
                                        :class="triageBadgeClass(item.triageColor)"
                                    >
                                        {{ item.triageShortLabel }}
                                    </span>
                                </div>
                                <div class="d-flex align-items-center gap-1 fw-semibold clinic-text-sm text-body">
                                    <UserRoundX
                                        v-if="item.isUnidentified"
                                        :size="14"
                                        class="text-warning-emphasis flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span class="text-truncate">{{ item.patientDisplayName }}</span>
                                </div>
                                <div
                                    v-if="item.isUnidentified"
                                    class="clinic-text-xs text-warning-emphasis"
                                >
                                    NN pendiente de vincular
                                </div>
                                <div
                                    v-else-if="item.patient?.dniFormatted"
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{ item.patient.dniFormatted }}
                                    <span v-if="item.medicalRecord">
                                        · {{ item.medicalRecord.mrn }}
                                    </span>
                                </div>
                            </div>

                            <span class="clinic-text-xs clinic-tabular text-body-secondary text-nowrap flex-shrink-0">
                                {{ formatDateTime(item.arrivedAt) }}
                            </span>
                        </div>

                        <div class="clinic-mobile-record-meta">
                            <div class="clinic-mobile-record-meta-item">
                                <span class="clinic-mobile-record-meta-label">Tipo</span>
                                <span class="clinic-mobile-record-meta-value text-truncate">
                                    {{ item.eventTypeLabel }}
                                </span>
                            </div>
                            <div class="clinic-mobile-record-meta-item">
                                <span class="clinic-mobile-record-meta-label">Equipo</span>
                                <span class="clinic-mobile-record-meta-value text-truncate clinic-tabular">
                                    {{ item.doctors.length }} méd. · {{ item.nurses.length }} enf.
                                </span>
                            </div>
                        </div>

                        <p
                            v-if="item.chiefComplaint"
                            class="mb-0 clinic-text-xs text-body-secondary"
                        >
                            {{ item.chiefComplaint }}
                        </p>

                        <div class="clinic-mobile-record-footer">
                            <span class="badge rounded-pill text-bg-light border clinic-text-xs">
                                {{ item.statusLabel }}
                            </span>

                            <div class="clinic-mobile-record-actions" @click.stop>
                                <button
                                    type="button"
                                    class="emg-icon-btn"
                                    aria-label="Ver detalles del evento"
                                    title="Ver detalles"
                                    @click="openDetail(item)"
                                >
                                    <Eye :size="15" />
                                </button>
                                <button
                                    v-if="permissions.update && item.isUnidentified"
                                    type="button"
                                    class="emg-icon-btn emg-icon-btn--warning"
                                    aria-label="Vincular paciente identificado"
                                    title="Vincular paciente"
                                    @click="openLinkPatient(item)"
                                >
                                    <Link2 :size="15" />
                                </button>
                                <button
                                    v-if="permissions.update"
                                    type="button"
                                    class="emg-icon-btn"
                                    aria-label="Editar evento"
                                    title="Editar"
                                    @click="openEdit(item)"
                                >
                                    <Pencil :size="15" />
                                </button>
                                <button
                                    v-if="permissions.delete"
                                    type="button"
                                    class="emg-icon-btn emg-icon-btn--danger"
                                    aria-label="Eliminar evento"
                                    title="Eliminar"
                                    @click="promptDelete(item)"
                                >
                                    <Trash2 :size="15" />
                                </button>
                            </div>
                        </div>
                    </article>
                </template>
            </div>

            <div class="table-responsive d-none d-md-block">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr class="clinic-text-xs">
                            <th>Evento / Triaje</th>
                            <th>Paciente</th>
                            <th>Tipo y Motivo</th>
                            <th>Equipo asignado</th>
                            <th>Estado</th>
                            <th>Ingreso</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <TableSkeletonRows
                        v-if="isLoading"
                        :columns="emergencySkeletonColumns"
                        :rows="5"
                    />
                    <tbody v-else>
                        <tr v-if="items.data.length === 0">
                            <td colspan="7" class="text-center py-5">
                                <div
                                    class="d-flex flex-column align-items-center gap-2 text-body-secondary"
                                >
                                    <Activity :size="28" aria-hidden="true" />
                                    <p class="mb-0 clinic-text-sm">
                                        No se encontraron eventos de emergencia
                                        con los filtros aplicados.
                                    </p>
                                    <Button
                                        v-if="permissions.create"
                                        type="button"
                                        size="sm"
                                        @click="openCreate"
                                    >
                                        Registrar primera emergencia
                                    </Button>
                                </div>
                            </td>
                        </tr>

                        <tr
                            v-for="item in items.data"
                            v-else
                            :key="item.id"
                        >
                            <td>
                                <div
                                    class="fw-semibold clinic-text-sm clinic-tabular"
                                >
                                    {{ item.eventCode }}
                                </div>
                                <span
                                    class="badge rounded-pill clinic-text-xs clinic-tabular"
                                    :class="triageBadgeClass(item.triageColor)"
                                >
                                    {{ item.triageShortLabel }}
                                </span>
                            </td>

                            <td>
                                <div
                                    class="d-flex align-items-center gap-1 fw-semibold clinic-text-sm"
                                >
                                    <UserRoundX
                                        v-if="item.isUnidentified"
                                        :size="14"
                                        class="text-warning-emphasis flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{ item.patientDisplayName }}</span>
                                </div>
                                <div
                                    v-if="item.isUnidentified"
                                    class="clinic-text-xs text-warning-emphasis"
                                >
                                    NN pendiente de vincular
                                </div>
                                <div
                                    v-else-if="item.patient?.dniFormatted"
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{ item.patient.dniFormatted }}
                                    <span v-if="item.medicalRecord">
                                        · {{ item.medicalRecord.mrn }}
                                    </span>
                                </div>
                            </td>

                            <td style="max-width: 18rem">
                                <div class="fw-medium clinic-text-sm">
                                    {{ item.eventTypeLabel }}
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary text-truncate"
                                    :title="item.chiefComplaint"
                                >
                                    {{ item.chiefComplaint }}
                                </div>
                            </td>

                            <td>
                                <div
                                    class="clinic-text-xs clinic-tabular fw-medium"
                                >
                                    {{ item.doctors.length }} médico(s) ·
                                    {{ item.nurses.length }} enfermería
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary text-truncate"
                                    style="max-width: 14rem"
                                >
                                    {{
                                        [
                                            ...item.doctors.map((d) => d.name),
                                            ...item.nurses.map((n) => n.name),
                                        ].join(', ') || 'Sin asignar'
                                    }}
                                </div>
                            </td>

                            <td>
                                <span
                                    class="badge rounded-pill text-bg-light border clinic-text-xs"
                                >
                                    {{ item.statusLabel }}
                                </span>
                            </td>

                            <td
                                class="clinic-text-xs clinic-tabular text-body-secondary text-nowrap"
                            >
                                {{ formatDateTime(item.arrivedAt) }}
                            </td>

                            <td class="text-end">
                                <div
                                    class="d-inline-flex align-items-center justify-content-end gap-1"
                                >
                                    <button
                                        type="button"
                                        class="emg-icon-btn"
                                        aria-label="Ver detalles del evento"
                                        title="Ver detalles"
                                        @click="openDetail(item)"
                                    >
                                        <Eye :size="15" />
                                    </button>
                                    <button
                                        v-if="
                                            permissions.update &&
                                            item.isUnidentified
                                        "
                                        type="button"
                                        class="emg-icon-btn emg-icon-btn--warning"
                                        aria-label="Vincular paciente identificado"
                                        title="Vincular paciente"
                                        @click="openLinkPatient(item)"
                                    >
                                        <Link2 :size="15" />
                                    </button>
                                    <button
                                        v-if="permissions.update"
                                        type="button"
                                        class="emg-icon-btn"
                                        aria-label="Editar evento"
                                        title="Editar"
                                        @click="openEdit(item)"
                                    >
                                        <Pencil :size="15" />
                                    </button>
                                    <button
                                        v-if="permissions.delete"
                                        type="button"
                                        class="emg-icon-btn emg-icon-btn--danger"
                                        aria-label="Eliminar evento"
                                        title="Eliminar"
                                        @click="promptDelete(item)"
                                    >
                                        <Trash2 :size="15" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <footer
                v-if="items.last_page > 1"
                class="emg-pagination d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-top"
            >
                <span class="clinic-text-xs text-body-secondary clinic-tabular">
                    Mostrando {{ items.from ?? 0 }}–{{ items.to ?? 0 }} de
                    {{ items.total }}
                </span>
                <div class="d-flex flex-wrap gap-1">
                    <button
                        v-for="(link, idx) in items.links"
                        :key="idx"
                        type="button"
                        class="emg-page-btn clinic-text-xs clinic-tabular"
                        :class="{ 'is-active': link.active }"
                        :disabled="!link.url || isLoading"
                        @click="goToUrl(link.url)"
                    >
                        {{
                            link.label
                                .replace('&laquo; Previous', '‹')
                                .replace('Next &raquo;', '›')
                        }}
                    </button>
                </div>
            </footer>
        </section>

        <!-- Sheets -->
        <EmergencyCareFormSheet
            v-model:open="formSheetOpen"
            :editing-item="editingItem"
            :catalogs="catalogs"
        />

        <EmergencyCareDetailSheet
            v-model:open="detailSheetOpen"
            :item="detailItem"
            :can-update="permissions.update"
            @edit="openEdit"
            @link-patient="openLinkPatient"
        />

        <LinkEmergencyPatientSheet
            v-model:open="linkSheetOpen"
            :item="itemToLink"
            :catalogs="catalogs"
        />

        <!-- Diálogo de confirmación de eliminación -->
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle class="d-flex align-items-center gap-2">
                        <AlertTriangle
                            :size="18"
                            class="text-danger"
                            aria-hidden="true"
                        />
                        <span>Eliminar registro de emergencia</span>
                    </DialogTitle>
                    <DialogDescription>
                        ¿Confirmas archivar el evento
                        <strong>{{ itemToDelete?.eventCode }}</strong>? El
                        episodio en la historia clínica vinculada no se
                        eliminará.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="isDeleting"
                        @click="deleteDialogOpen = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="isDeleting"
                        @click="confirmDelete"
                    >
                        <Spinner v-if="isDeleting" />
                        <span>Eliminar</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.emg-page {
    max-width: 1440px;
}

.emg-header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1.35rem;
}

.emg-header-copy {
    max-width: 48rem;
}

.emg-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.25rem 0.65rem;
    border-radius: 9999px;
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border: 1px solid var(--bs-danger-border-subtle);
    font-weight: 600;
}

.emg-subtitle {
    color: var(--bs-secondary-color);
    margin-top: 0.35rem;
}

.emg-create-btn {
    min-height: 2.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-weight: 600;
    background-color: var(--bs-danger);
    border-color: var(--bs-danger);
    color: var(--bs-white);
}

.emg-kpi {
    padding: 1rem 1.15rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background: var(--clinic-glass-surface-bg);
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    height: 100%;
}

.emg-kpi--danger {
    border-color: var(--bs-danger-border-subtle);
}

.emg-kpi--btn {
    cursor: pointer;
    transition: border-color 180ms var(--clinic-ease-smooth);
}

.emg-kpi--btn.is-active {
    border-color: var(--bs-warning);
    background-color: var(--bs-warning-bg-subtle);
}

.emg-filters {
    padding: 0.95rem 1rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background: var(--clinic-glass-surface-bg);
}

.emg-search-wrap {
    position: relative;
}

.emg-search-icon {
    position: absolute;
    inset-block: 0;
    inset-inline-start: 0.75rem;
    margin-block: auto;
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.emg-filter-input {
    min-height: 2.65rem;
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
}

.emg-filter-input--icon {
    padding-inline-start: 2.3rem;
}

.emg-reset-btn {
    min-height: 2.65rem;
}

.emg-table-card {
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background: var(--clinic-glass-surface-bg);
    overflow: hidden;
}

.emg-icon-btn {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition:
        border-color 160ms var(--clinic-ease-smooth),
        background-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth);
}

.emg-icon-btn:hover {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.emg-icon-btn--warning:hover {
    border-color: var(--bs-warning);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.emg-icon-btn--danger:hover {
    border-color: var(--bs-danger);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.emg-page-btn {
    min-width: 2rem;
    min-height: 2rem;
    padding: 0.25rem 0.55rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    cursor: pointer;
}

.emg-page-btn.is-active {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.emg-page-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
</style>
