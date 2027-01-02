<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowUpRight,
    Calendar,
    Eye,
    FlaskConical,
    RotateCcw,
    Search,
    Video,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useRoleRouting } from '@/composables/useRoleRouting';
import type {
    DoctorIssuedLabOrder,
    DoctorIssuedLabOrderSummary,
} from '@/types/doctor_issued';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Consultorio Médico',
                href: '/dashboard/doctor',
            },
            { title: 'Órdenes de Laboratorio', href: '#' },
        ],
    }),
});

const props = defineProps<{
    items: DoctorIssuedLabOrder[];
    summary: DoctorIssuedLabOrderSummary;
    filters: {
        search: string;
        origin: string;
        status: string;
        orderType: string;
        dateFrom: string;
        dateTo: string;
    };
}>();

const { homeUrl, moduleUrl } = useRoleRouting();

const filterForm = reactive({
    search: props.filters.search ?? '',
    origin: props.filters.origin ?? 'all',
    status: props.filters.status ?? 'all',
    dateFrom: props.filters.dateFrom ?? '',
    dateTo: props.filters.dateTo ?? '',
});

const detailSheetOpen = ref(false);
const selectedOrder = ref<DoctorIssuedLabOrder | null>(null);
let searchTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
});

const hasActiveFilters = computed(
    () =>
        filterForm.search.trim() !== '' ||
        filterForm.origin !== 'all' ||
        filterForm.status !== 'all' ||
        filterForm.dateFrom !== '' ||
        filterForm.dateTo !== '',
);

function applyFilters(): void {
    const query: Record<string, string> = {};

    if (filterForm.search.trim() !== '') {
        query.search = filterForm.search.trim();
    }

    if (filterForm.origin !== 'all') {
        query.origin = filterForm.origin;
    }

    if (filterForm.status !== 'all') {
        query.status = filterForm.status;
    }

    if (filterForm.dateFrom !== '') {
        query.date_from = filterForm.dateFrom;
    }

    if (filterForm.dateTo !== '') {
        query.date_to = filterForm.dateTo;
    }

    router.get(moduleUrl('doctor-dashboard/lab-orders'), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function scheduleSearch(): void {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    searchTimer = setTimeout(() => {
        applyFilters();
    }, 300);
}

function resetFilters(): void {
    filterForm.search = '';
    filterForm.origin = 'all';
    filterForm.status = 'all';
    filterForm.dateFrom = '';
    filterForm.dateTo = '';
    applyFilters();
}

function openDetail(order: DoctorIssuedLabOrder): void {
    selectedOrder.value = order;
    detailSheetOpen.value = true;
}

function statusToneClass(status: string): string {
    if (status === 'final' || status === 'amended') {
        return 'is-final';
    }

    if (status === 'cancelled') {
        return 'is-cancelled';
    }

    return 'is-pending';
}
</script>

<template>
    <div class="crud-page di-page">
        <Head title="Órdenes de Laboratorio" />

        <div class="di-header">
            <div class="min-w-0">
                <Heading
                    variant="page"
                    title="Órdenes de Laboratorio"
                    description="Consulta de solo lectura de las órdenes de laboratorio y estudios diagnósticos emitidos a tus pacientes."
                />
            </div>

            <Button as-child variant="outline" class="di-back-btn">
                <Link :href="homeUrl">
                    <ArrowLeft :size="16" aria-hidden="true" />
                    <span>Volver al panel</span>
                </Link>
            </Button>
        </div>

        <!-- Resumen KPI -->
        <section class="di-kpi-grid" aria-label="Resumen de órdenes emitidas">
            <article class="app-surface-card di-kpi-card">
                <span class="clinic-text-xs di-kpi-label">Total órdenes</span>
                <span class="clinic-text-hero clinic-tabular di-kpi-value">
                    {{ summary.total }}
                </span>
            </article>

            <article class="app-surface-card di-kpi-card">
                <span class="clinic-text-xs di-kpi-label">Pendientes</span>
                <span
                    class="clinic-text-hero clinic-tabular di-kpi-value is-warning"
                >
                    {{ summary.pendingCount }}
                </span>
            </article>

            <article class="app-surface-card di-kpi-card">
                <span class="clinic-text-xs di-kpi-label">
                    Con resultado final
                </span>
                <span
                    class="clinic-text-hero clinic-tabular di-kpi-value is-primary"
                >
                    {{ summary.finalCount }}
                </span>
            </article>

            <article class="app-surface-card di-kpi-card">
                <span class="clinic-text-xs di-kpi-label">Telemedicina</span>
                <span class="clinic-text-hero clinic-tabular di-kpi-value">
                    {{ summary.telemedicineCount }}
                </span>
            </article>
        </section>

        <!-- Barra de filtros -->
        <section
            class="app-surface-card di-filters-card"
            aria-label="Filtros de búsqueda"
        >
            <div class="di-search-wrap">
                <Search :size="15" class="di-search-icon" aria-hidden="true" />
                <input
                    id="lab-filter-search"
                    v-model="filterForm.search"
                    name="search"
                    type="search"
                    placeholder="Buscar por código, paciente, cédula, NHC o estudio..."
                    aria-label="Buscar órdenes de laboratorio"
                    class="di-input is-search clinic-text-sm"
                    @input="scheduleSearch"
                    @keydown.enter.prevent="applyFilters"
                />
            </div>

            <div class="di-filter-controls">
                <select
                    id="lab-filter-origin"
                    v-model="filterForm.origin"
                    name="origin"
                    aria-label="Filtrar por origen"
                    class="form-select di-select clinic-text-sm"
                    @change="applyFilters"
                >
                    <option value="all">Todos los orígenes</option>
                    <option value="hce">HCE Presencial</option>
                    <option value="telemedicine">Telemedicina</option>
                </select>

                <select
                    id="lab-filter-status"
                    v-model="filterForm.status"
                    name="status"
                    aria-label="Filtrar por estado"
                    class="form-select di-select clinic-text-sm"
                    @change="applyFilters"
                >
                    <option value="all">Todos los estados</option>
                    <option value="ordered">Orden Emitida</option>
                    <option value="sample_collected">Muestra Tomada</option>
                    <option value="preliminary">Preliminar</option>
                    <option value="final">Resultado Final</option>
                    <option value="cancelled">Cancelada</option>
                </select>

                <input
                    id="lab-filter-from"
                    v-model="filterForm.dateFrom"
                    name="date_from"
                    type="date"
                    aria-label="Fecha desde"
                    class="di-input clinic-text-sm clinic-tabular"
                    @change="applyFilters"
                />

                <input
                    id="lab-filter-to"
                    v-model="filterForm.dateTo"
                    name="date_to"
                    type="date"
                    aria-label="Fecha hasta"
                    class="di-input clinic-text-sm clinic-tabular"
                    @change="applyFilters"
                />

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="di-reset-btn clinic-text-xs"
                    @click="resetFilters"
                >
                    <RotateCcw :size="14" aria-hidden="true" />
                    <span>Limpiar</span>
                </button>
            </div>
        </section>

        <!-- Listado responsivo -->
        <section class="app-surface-card di-list-card">
            <div v-if="items.length === 0" class="di-empty-state">
                <FlaskConical
                    :size="32"
                    class="di-empty-icon"
                    aria-hidden="true"
                />
                <p class="clinic-text-title fw-semibold text-body mb-1">
                    No se encontraron órdenes de laboratorio
                </p>
                <p class="clinic-text-sm text-body-secondary mb-0">
                    {{
                        hasActiveFilters
                            ? 'Prueba ajustando o limpiando los filtros de búsqueda.'
                            : 'Las órdenes emitidas en consultas presenciales y telemedicina aparecerán aquí.'
                    }}
                </p>
            </div>

            <template v-else>
                <!-- Tarjetas móviles (< 768px) -->
                <div class="d-md-none di-mobile-list">
                    <article
                        v-for="order in items"
                        :key="`card-${order.id}`"
                        class="clinic-glass-subtle di-mobile-card"
                    >
                        <div class="di-mobile-head">
                            <span class="di-code-pill clinic-text-xs clinic-tabular">
                                {{ order.code }}
                            </span>
                            <span
                                class="di-status-pill clinic-text-xs"
                                :class="statusToneClass(order.orderStatus)"
                            >
                                {{ order.orderStatusLabel }}
                            </span>
                        </div>

                        <div class="clinic-text-sm fw-semibold text-body">
                            {{ order.patientName }}
                        </div>
                        <div class="clinic-text-xs text-body-secondary clinic-tabular">
                            {{ order.patientDocumentId }}
                            <template v-if="order.mrn">
                                · {{ order.mrn }}
                            </template>
                        </div>

                        <div class="clinic-text-xs text-body mt-1">
                            {{ order.testName }}
                        </div>

                        <div class="di-mobile-foot">
                            <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                {{ order.occurredAt }}
                            </span>
                            <button
                                type="button"
                                class="di-icon-btn"
                                :aria-label="`Ver detalle de ${order.code}`"
                                @click="openDetail(order)"
                            >
                                <Eye :size="16" aria-hidden="true" />
                            </button>
                        </div>
                    </article>
                </div>

                <!-- Tabla escritorio (md+) -->
                <div class="d-none d-md-block table-responsive">
                    <table class="table di-table mb-0">
                        <thead>
                            <tr>
                                <th class="clinic-text-xs">Código</th>
                                <th class="clinic-text-xs">Paciente</th>
                                <th class="clinic-text-xs">Estudios / Tipo</th>
                                <th class="clinic-text-xs">Prioridad</th>
                                <th class="clinic-text-xs">Estado</th>
                                <th class="clinic-text-xs">Origen</th>
                                <th class="clinic-text-xs">Fecha</th>
                                <th class="clinic-text-xs text-end">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="order in items" :key="order.id">
                                <td>
                                    <span class="di-code-pill clinic-text-xs clinic-tabular">
                                        {{ order.code }}
                                    </span>
                                </td>
                                <td>
                                    <div class="clinic-text-sm fw-semibold text-body">
                                        {{ order.patientName }}
                                    </div>
                                    <div class="clinic-text-xs text-body-secondary clinic-tabular">
                                        {{ order.patientDocumentId }}
                                        <template v-if="order.mrn">
                                            · {{ order.mrn }}
                                        </template>
                                    </div>
                                </td>
                                <td>
                                    <div class="clinic-text-sm text-body">
                                        {{ order.testName }}
                                    </div>
                                    <div class="clinic-text-xs text-body-secondary">
                                        {{ order.orderTypeLabel }}
                                    </div>
                                </td>
                                <td>
                                    <span
                                        class="di-priority-pill clinic-text-xs"
                                        :class="{
                                            'is-urgent':
                                                order.priority === 'urgente',
                                        }"
                                    >
                                        {{
                                            order.priority === 'urgente'
                                                ? 'Urgente'
                                                : 'Rutina'
                                        }}
                                    </span>
                                </td>
                                <td>
                                    <span
                                        class="di-status-pill clinic-text-xs"
                                        :class="
                                            statusToneClass(order.orderStatus)
                                        "
                                    >
                                        {{ order.orderStatusLabel }}
                                    </span>
                                </td>
                                <td>
                                    <span
                                        class="di-origin-pill clinic-text-xs"
                                        :class="{
                                            'is-video':
                                                order.origin === 'telemedicine',
                                        }"
                                    >
                                        <Video
                                            v-if="
                                                order.origin === 'telemedicine'
                                            "
                                            :size="12"
                                            aria-hidden="true"
                                        />
                                        <span>{{ order.originLabel }}</span>
                                    </span>
                                </td>
                                <td class="clinic-text-xs text-body-secondary clinic-tabular text-nowrap">
                                    {{ order.occurredAt }}
                                </td>
                                <td class="text-end">
                                    <button
                                        type="button"
                                        class="di-icon-btn"
                                        title="Ver detalle"
                                        :aria-label="`Ver detalle de orden ${order.code}`"
                                        @click="openDetail(order)"
                                    >
                                        <Eye :size="16" aria-hidden="true" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </section>

        <!-- Sheet de detalle (solo lectura) -->
        <Sheet v-model:open="detailSheetOpen">
            <SheetContent side="right" class="di-detail-sheet">
                <SheetHeader class="di-sheet-header">
                    <SheetTitle class="clinic-text-title fw-semibold text-body mb-0">
                        Orden {{ selectedOrder?.code }}
                    </SheetTitle>
                    <SheetDescription class="clinic-text-xs text-body-secondary mb-0 mt-1">
                        Vista de solo consulta · {{ selectedOrder?.originLabel }}
                    </SheetDescription>
                </SheetHeader>

                <div v-if="selectedOrder" class="di-sheet-body">
                    <section class="clinic-glass-subtle di-detail-box">
                        <div class="clinic-text-sm fw-semibold text-body">
                            {{ selectedOrder.patientName }}
                        </div>
                        <div class="clinic-text-xs text-body-secondary clinic-tabular">
                            {{ selectedOrder.patientDocumentId }}
                            <template v-if="selectedOrder.mrn">
                                · {{ selectedOrder.mrn }}
                            </template>
                        </div>
                        <div class="clinic-text-xs text-body-secondary d-flex align-items-center gap-1 mt-2 clinic-tabular">
                            <Calendar :size="13" aria-hidden="true" />
                            <span>Emitida: {{ selectedOrder.occurredAt }}</span>
                        </div>
                    </section>

                    <div class="d-flex flex-wrap gap-2">
                        <span
                            class="di-status-pill clinic-text-xs"
                            :class="statusToneClass(selectedOrder.orderStatus)"
                        >
                            {{ selectedOrder.orderStatusLabel }}
                        </span>
                        <span
                            class="di-priority-pill clinic-text-xs"
                            :class="{
                                'is-urgent':
                                    selectedOrder.priority === 'urgente',
                            }"
                        >
                            {{
                                selectedOrder.priority === 'urgente'
                                    ? 'Urgente'
                                    : 'Rutina'
                            }}
                        </span>
                        <span class="di-origin-pill clinic-text-xs">
                            {{ selectedOrder.orderTypeLabel }}
                        </span>
                    </div>

                    <section class="di-detail-section">
                        <h3 class="di-section-label clinic-text-xs mb-0">
                            Estudios solicitados
                        </h3>
                        <div class="di-tag-list">
                            <span
                                v-for="study in selectedOrder.studies"
                                :key="study"
                                class="di-study-tag clinic-text-xs"
                            >
                                {{ study }}
                            </span>
                        </div>
                    </section>

                    <section
                        v-if="selectedOrder.observations"
                        class="di-detail-section"
                    >
                        <h3 class="di-section-label clinic-text-xs mb-0">
                            Observaciones / interpretación clínica
                        </h3>
                        <p class="clinic-text-sm text-body mb-0">
                            {{ selectedOrder.observations }}
                        </p>
                    </section>

                    <section
                        v-if="selectedOrder.resultSummary"
                        class="clinic-glass-subtle di-detail-box"
                    >
                        <h3 class="di-section-label clinic-text-xs mb-1">
                            Resultado reportado
                        </h3>
                        <p class="clinic-text-sm text-body mb-0">
                            {{ selectedOrder.resultSummary }}
                        </p>
                        <p
                            v-if="selectedOrder.referenceRange"
                            class="clinic-text-xs text-body-secondary mb-0 mt-1 clinic-tabular"
                        >
                            Referencia: {{ selectedOrder.referenceRange }}
                        </p>
                    </section>
                </div>

                <SheetFooter class="di-sheet-footer">
                    <Link
                        v-if="selectedOrder?.medicalRecordId"
                        :href="
                            moduleUrl(
                                `clinical-timeline?record=${selectedOrder.medicalRecordId}`,
                            )
                        "
                        class="di-link-btn clinic-text-xs"
                    >
                        <span>Ver HCE</span>
                        <ArrowUpRight :size="14" aria-hidden="true" />
                    </Link>

                    <Button
                        type="button"
                        variant="outline"
                        class="di-footer-btn"
                        @click="detailSheetOpen = false"
                    >
                        Cerrar
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    </div>
</template>

<style scoped>
.di-page {
    padding-bottom: 1.5rem;
}

.di-header {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

@media (min-width: 768px) {
    .di-header {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
}

.di-back-btn {
    min-height: 2.5rem;
    border-radius: 0.5rem;
    align-self: flex-start;
}

.di-kpi-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.875rem;
}

@media (min-width: 992px) {
    .di-kpi-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}

.di-kpi-card {
    padding: 1rem 1.125rem;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.di-kpi-label {
    font-weight: 600;
    color: var(--bs-secondary-color);
}

.di-kpi-value {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.15;
}

.di-kpi-value.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.di-kpi-value.is-warning {
    color: var(--bs-warning-text-emphasis);
}

.di-filters-card {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 0.9rem 1rem;
}

@media (min-width: 992px) {
    .di-filters-card {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
}

.di-search-wrap {
    position: relative;
    flex: 1;
    min-width: 0;
}

.di-search-icon {
    position: absolute;
    left: 0.75rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.di-filter-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.di-input,
.di-select {
    min-height: 2.5rem;
    padding: 0.4rem 0.75rem;
    border-radius: 0.5rem;
    border: 1px solid var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    outline: none;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.di-input.is-search {
    width: 100%;
    padding-inline-start: 2.25rem;
}

.di-select {
    width: auto;
    min-width: 10.5rem;
}

.di-input:focus,
.di-select:focus {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.di-reset-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.5rem;
    padding: 0 0.75rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    font-weight: 600;
    cursor: pointer;
}

.di-list-card {
    overflow: hidden;
}

.di-empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 3rem 1.5rem;
}

.di-empty-icon {
    color: var(--bs-secondary-color);
    opacity: 0.5;
    margin-bottom: 0.75rem;
}

.di-mobile-list {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
    padding: 0.875rem;
}

.di-mobile-card {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0.875rem;
    border-radius: 0.75rem;
}

.di-mobile-head,
.di-mobile-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.di-mobile-foot {
    margin-top: 0.45rem;
    padding-top: 0.45rem;
    border-top: 1px solid var(--bs-border-color);
}

.di-table {
    --bs-table-bg: transparent;
    --bs-table-color: var(--bs-body-color);
    --bs-table-border-color: var(--bs-border-color);
}

.di-table thead th {
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-secondary-color);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.di-table tbody td {
    padding: 0.85rem 1rem;
    vertical-align: middle;
}

.di-table tbody tr:last-child td {
    border-bottom: 0;
}

.di-code-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.5rem;
    border-radius: 9999px;
    font-family: var(--bs-font-monospace);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    white-space: nowrap;
}

.di-origin-pill,
.di-priority-pill,
.di-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-weight: 600;
    white-space: nowrap;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
}

.di-origin-pill.is-video {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
    border-color: var(--bs-info-border-subtle);
}

.di-priority-pill.is-urgent {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border-color: var(--bs-danger-border-subtle);
}

.di-status-pill.is-pending {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.di-status-pill.is-final {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border-color: var(--bs-success-border-subtle);
}

.di-status-pill.is-cancelled {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.di-icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.375rem;
    min-height: 2.375rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.di-icon-btn:hover {
    color: var(--bs-primary-text-emphasis);
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
}

.di-icon-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.di-detail-sheet {
    gap: 0;
}

@media (min-width: 768px) {
    .di-detail-sheet {
        width: min(100vw, 34rem);
    }
}

.di-sheet-header {
    padding: 1.25rem 3.5rem 1rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.di-sheet-body {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 1.125rem;
    padding: 1.25rem;
}

.di-detail-box {
    padding: 0.875rem 1rem;
    border-radius: 0.75rem;
}

.di-detail-section {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.di-section-label {
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: var(--bs-secondary-color);
}

.di-tag-list {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.di-study-tag {
    padding: 0.2rem 0.65rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    font-weight: 500;
}

.di-sheet-footer {
    display: flex;
    flex-direction: row;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
    gap: 0.625rem;
    padding: 0.9rem 1.25rem;
    border-top: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.di-link-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    min-height: 2.5rem;
    padding: 0 0.85rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    font-weight: 600;
    text-decoration: none;
}

.di-footer-btn {
    min-height: 2.5rem;
    border-radius: 0.5rem;
}

@media (prefers-reduced-motion: reduce) {
    .di-input,
    .di-select,
    .di-icon-btn {
        transition: none;
    }
}
</style>
