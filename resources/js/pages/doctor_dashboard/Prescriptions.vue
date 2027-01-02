<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowUpRight,
    Calendar,
    Eye,
    Pill,
    Printer,
    RotateCcw,
    Search,
    Video,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ClinicalDocumentPreviewDialog from '@/components/medical_consultation/ClinicalDocumentPreviewDialog.vue';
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
    DoctorIssuedPrescription,
    DoctorIssuedPrescriptionSummary,
} from '@/types/doctor_issued';
import type { StructuredPrescription } from '@/types/medical_consultation';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Consultorio Médico',
                href: '/dashboard/doctor',
            },
            { title: 'Récipes Emitidos', href: '#' },
        ],
    }),
});

const props = defineProps<{
    items: DoctorIssuedPrescription[];
    summary: DoctorIssuedPrescriptionSummary;
    filters: {
        search: string;
        origin: string;
        status: string;
        dateFrom: string;
        dateTo: string;
    };
}>();

const { homeUrl, moduleUrl } = useRoleRouting();

const filterForm = reactive({
    search: props.filters.search ?? '',
    origin: props.filters.origin ?? 'all',
    dateFrom: props.filters.dateFrom ?? '',
    dateTo: props.filters.dateTo ?? '',
});

const detailSheetOpen = ref(false);
const selectedPrescription = ref<DoctorIssuedPrescription | null>(null);

const previewOpen = ref(false);
const previewTarget = ref<DoctorIssuedPrescription | null>(null);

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
        filterForm.dateFrom !== '' ||
        filterForm.dateTo !== '',
);

const previewStructuredRx = computed<StructuredPrescription | null>(() => {
    const rx = previewTarget.value;

    if (!rx) {
        return null;
    }

    return {
        id: rx.id,
        code: rx.code,
        issued_at: rx.issuedAt,
        doctor_name: rx.doctorName,
        notes: rx.notes,
        items: rx.items,
    };
});

function applyFilters(): void {
    const query: Record<string, string> = {};

    if (filterForm.search.trim() !== '') {
        query.search = filterForm.search.trim();
    }

    if (filterForm.origin !== 'all') {
        query.origin = filterForm.origin;
    }

    if (filterForm.dateFrom !== '') {
        query.date_from = filterForm.dateFrom;
    }

    if (filterForm.dateTo !== '') {
        query.date_to = filterForm.dateTo;
    }

    router.get(moduleUrl('doctor-dashboard/prescriptions'), query, {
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
    filterForm.dateFrom = '';
    filterForm.dateTo = '';
    applyFilters();
}

function openDetail(item: DoctorIssuedPrescription): void {
    selectedPrescription.value = item;
    detailSheetOpen.value = true;
}

function openPreview(item: DoctorIssuedPrescription): void {
    previewTarget.value = item;
    previewOpen.value = true;
}

function summarizeMedications(item: DoctorIssuedPrescription): string {
    if (item.items.length === 0) {
        return 'Sin medicamentos detallados';
    }

    const first = item.items[0]?.drug ?? '';

    if (item.items.length === 1) {
        return first;
    }

    return `${first} y ${item.items.length - 1} más`;
}
</script>

<template>
    <div class="crud-page di-page">
        <Head title="Récipes Emitidos" />

        <div class="di-header">
            <div class="min-w-0">
                <Heading
                    variant="page"
                    title="Récipes Emitidos"
                    description="Consulta de solo lectura de las recetas médicas emitidas en consulta presencial y telemedicina."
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
        <section
            class="di-kpi-grid"
            aria-label="Resumen de récipes emitidos"
        >
            <article class="app-surface-card di-kpi-card">
                <span class="clinic-text-xs di-kpi-label">Total emitidos</span>
                <span class="clinic-text-hero clinic-tabular di-kpi-value">
                    {{ summary.total }}
                </span>
            </article>

            <article class="app-surface-card di-kpi-card">
                <span class="clinic-text-xs di-kpi-label">Emitidos hoy</span>
                <span
                    class="clinic-text-hero clinic-tabular di-kpi-value is-primary"
                >
                    {{ summary.todayCount }}
                </span>
            </article>

            <article class="app-surface-card di-kpi-card">
                <span class="clinic-text-xs di-kpi-label">HCE Presencial</span>
                <span class="clinic-text-hero clinic-tabular di-kpi-value">
                    {{ summary.hceCount }}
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
                    id="rx-filter-search"
                    v-model="filterForm.search"
                    name="search"
                    type="search"
                    placeholder="Buscar por código, paciente, cédula, NHC o medicamento..."
                    aria-label="Buscar récipes"
                    class="di-input is-search clinic-text-sm"
                    @input="scheduleSearch"
                    @keydown.enter.prevent="applyFilters"
                />
            </div>

            <div class="di-filter-controls">
                <select
                    id="rx-filter-origin"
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

                <input
                    id="rx-filter-from"
                    v-model="filterForm.dateFrom"
                    name="date_from"
                    type="date"
                    aria-label="Fecha desde"
                    class="di-input clinic-text-sm clinic-tabular"
                    @change="applyFilters"
                />

                <input
                    id="rx-filter-to"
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
                <Pill :size="32" class="di-empty-icon" aria-hidden="true" />
                <p class="clinic-text-title fw-semibold text-body mb-1">
                    No se encontraron récipes emitidos
                </p>
                <p class="clinic-text-sm text-body-secondary mb-0">
                    {{
                        hasActiveFilters
                            ? 'Prueba ajustando o limpiando los filtros de búsqueda.'
                            : 'Las recetas emitidas en consultas presenciales y telemedicina aparecerán aquí.'
                    }}
                </p>
            </div>

            <template v-else>
                <!-- Tarjetas móviles (< 768px) -->
                <div class="d-md-none di-mobile-list">
                    <article
                        v-for="rx in items"
                        :key="`card-${rx.id}`"
                        class="clinic-glass-subtle di-mobile-card"
                    >
                        <div class="di-mobile-head">
                            <span class="di-code-pill clinic-text-xs clinic-tabular">
                                {{ rx.code }}
                            </span>
                            <span
                                class="di-origin-pill clinic-text-xs"
                                :class="{
                                    'is-video': rx.origin === 'telemedicine',
                                }"
                            >
                                <Video
                                    v-if="rx.origin === 'telemedicine'"
                                    :size="12"
                                    aria-hidden="true"
                                />
                                <span>{{ rx.originLabel }}</span>
                            </span>
                        </div>

                        <div class="clinic-text-sm fw-semibold text-body">
                            {{ rx.patientName }}
                        </div>
                        <div class="clinic-text-xs text-body-secondary clinic-tabular">
                            {{ rx.patientDocumentId }}
                            <template v-if="rx.mrn"> · {{ rx.mrn }}</template>
                        </div>

                        <div class="clinic-text-xs text-body mt-1">
                            {{ summarizeMedications(rx) }}
                        </div>

                        <div class="di-mobile-foot">
                            <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                {{ rx.issuedAt }}
                            </span>
                            <div class="d-flex align-items-center gap-1">
                                <button
                                    type="button"
                                    class="di-icon-btn"
                                    :aria-label="`Ver detalle de ${rx.code}`"
                                    @click="openDetail(rx)"
                                >
                                    <Eye :size="16" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    class="di-icon-btn"
                                    :aria-label="`Imprimir récipe ${rx.code}`"
                                    @click="openPreview(rx)"
                                >
                                    <Printer :size="16" aria-hidden="true" />
                                </button>
                            </div>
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
                                <th class="clinic-text-xs">Medicamentos</th>
                                <th class="clinic-text-xs">Diagnóstico</th>
                                <th class="clinic-text-xs">Origen</th>
                                <th class="clinic-text-xs">Fecha</th>
                                <th class="clinic-text-xs text-end">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="rx in items" :key="rx.id">
                                <td>
                                    <span class="di-code-pill clinic-text-xs clinic-tabular">
                                        {{ rx.code }}
                                    </span>
                                </td>
                                <td>
                                    <div class="clinic-text-sm fw-semibold text-body">
                                        {{ rx.patientName }}
                                    </div>
                                    <div class="clinic-text-xs text-body-secondary clinic-tabular">
                                        {{ rx.patientDocumentId }}
                                        <template v-if="rx.mrn">
                                            · {{ rx.mrn }}
                                        </template>
                                    </div>
                                </td>
                                <td>
                                    <div class="clinic-text-sm text-body">
                                        {{ summarizeMedications(rx) }}
                                    </div>
                                    <div class="clinic-text-xs text-body-secondary clinic-tabular">
                                        {{ rx.items.length }}
                                        {{
                                            rx.items.length === 1
                                                ? 'ítem'
                                                : 'ítems'
                                        }}
                                    </div>
                                </td>
                                <td>
                                    <span
                                        v-if="rx.diagnosisCode"
                                        class="di-cie-pill clinic-text-xs clinic-tabular me-1"
                                    >
                                        {{ rx.diagnosisCode }}
                                    </span>
                                    <span class="clinic-text-xs text-body-secondary">
                                        {{ rx.diagnosisName || '—' }}
                                    </span>
                                </td>
                                <td>
                                    <span
                                        class="di-origin-pill clinic-text-xs"
                                        :class="{
                                            'is-video':
                                                rx.origin === 'telemedicine',
                                        }"
                                    >
                                        <Video
                                            v-if="rx.origin === 'telemedicine'"
                                            :size="12"
                                            aria-hidden="true"
                                        />
                                        <span>{{ rx.originLabel }}</span>
                                    </span>
                                </td>
                                <td class="clinic-text-xs text-body-secondary clinic-tabular text-nowrap">
                                    {{ rx.issuedAt }}
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <button
                                            type="button"
                                            class="di-icon-btn"
                                            title="Ver detalle"
                                            :aria-label="`Ver detalle de récipe ${rx.code}`"
                                            @click="openDetail(rx)"
                                        >
                                            <Eye :size="16" aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            class="di-icon-btn"
                                            title="Vista previa / PDF"
                                            :aria-label="`Imprimir récipe ${rx.code}`"
                                            @click="openPreview(rx)"
                                        >
                                            <Printer :size="16" aria-hidden="true" />
                                        </button>
                                    </div>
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
                        Récipe {{ selectedPrescription?.code }}
                    </SheetTitle>
                    <SheetDescription class="clinic-text-xs text-body-secondary mb-0 mt-1">
                        Vista de solo consulta · {{ selectedPrescription?.originLabel }}
                    </SheetDescription>
                </SheetHeader>

                <div v-if="selectedPrescription" class="di-sheet-body">
                    <section class="clinic-glass-subtle di-detail-box">
                        <div class="clinic-text-sm fw-semibold text-body">
                            {{ selectedPrescription.patientName }}
                        </div>
                        <div class="clinic-text-xs text-body-secondary clinic-tabular">
                            {{ selectedPrescription.patientDocumentId }}
                            <template v-if="selectedPrescription.mrn">
                                · {{ selectedPrescription.mrn }}
                            </template>
                        </div>
                        <div class="clinic-text-xs text-body-secondary d-flex align-items-center gap-1 mt-2 clinic-tabular">
                            <Calendar :size="13" aria-hidden="true" />
                            <span>Emitido: {{ selectedPrescription.issuedAt }}</span>
                            <template v-if="selectedPrescription.validUntil">
                                · Vigente hasta {{ selectedPrescription.validUntil }}
                            </template>
                        </div>
                    </section>

                    <section
                        v-if="
                            selectedPrescription.diagnosisCode ||
                            selectedPrescription.diagnosisName
                        "
                        class="di-detail-section"
                    >
                        <h3 class="di-section-label clinic-text-xs mb-0">
                            Diagnóstico asociado
                        </h3>
                        <p class="clinic-text-sm text-body mb-0">
                            <span
                                v-if="selectedPrescription.diagnosisCode"
                                class="di-cie-pill clinic-text-xs clinic-tabular me-1"
                            >
                                {{ selectedPrescription.diagnosisCode }}
                            </span>
                            {{ selectedPrescription.diagnosisName }}
                        </p>
                    </section>

                    <section class="di-detail-section">
                        <h3 class="di-section-label clinic-text-xs mb-0">
                            Medicamentos prescritos ({{ selectedPrescription.items.length }})
                        </h3>
                        <div class="di-med-list">
                            <article
                                v-for="(item, idx) in selectedPrescription.items"
                                :key="`${selectedPrescription.id}-m-${idx}`"
                                class="di-med-item"
                            >
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <strong class="clinic-text-sm text-body">
                                        {{ idx + 1 }}. {{ item.drug }}
                                    </strong>
                                    <span class="clinic-text-xs text-body-secondary">
                                        {{ item.presentation }}
                                    </span>
                                </div>
                                <p class="clinic-text-xs text-body mb-0 mt-1">
                                    Dosis: <strong>{{ item.dosage }}</strong> ·
                                    Frecuencia: <strong>{{ item.frequency }}</strong> ·
                                    Duración: <strong>{{ item.duration }}</strong>
                                </p>
                                <p
                                    v-if="item.instructions"
                                    class="clinic-text-xs text-body-secondary mb-0 mt-1"
                                >
                                    {{ item.instructions }}
                                </p>
                            </article>
                        </div>
                    </section>

                    <section
                        v-if="selectedPrescription.notes"
                        class="di-detail-section"
                    >
                        <h3 class="di-section-label clinic-text-xs mb-0">
                            Indicaciones generales
                        </h3>
                        <p class="clinic-text-sm text-body mb-0">
                            {{ selectedPrescription.notes }}
                        </p>
                    </section>
                </div>

                <SheetFooter class="di-sheet-footer">
                    <Link
                        v-if="selectedPrescription?.medicalRecordId"
                        :href="
                            moduleUrl(
                                `clinical-timeline?record=${selectedPrescription.medicalRecordId}`,
                            )
                        "
                        class="di-link-btn clinic-text-xs"
                    >
                        <span>Ver HCE</span>
                        <ArrowUpRight :size="14" aria-hidden="true" />
                    </Link>

                    <Button
                        v-if="selectedPrescription"
                        type="button"
                        class="di-footer-btn"
                        @click="openPreview(selectedPrescription)"
                    >
                        <Printer :size="15" aria-hidden="true" />
                        <span>Imprimir / PDF</span>
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>

        <ClinicalDocumentPreviewDialog
            v-if="previewTarget"
            v-model:open="previewOpen"
            :mode="previewTarget.origin === 'telemedicine' ? 'virtual' : 'in_person'"
            :specialty-name="previewTarget.specialtyName"
            :consultation-code="previewTarget.code"
            :patient-name="previewTarget.patientName"
            :patient-email="previewTarget.patientEmail"
            :patient-record-number="previewTarget.mrn"
            :doctor-name="previewTarget.doctorName"
            :prescription="previewStructuredRx"
            :certificate="null"
        />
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
    min-width: 11rem;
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

.di-code-pill,
.di-cie-pill {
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

.di-origin-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-border-color);
    white-space: nowrap;
}

.di-origin-pill.is-video {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
    border-color: var(--bs-info-border-subtle);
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

.di-med-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.di-med-item {
    padding: 0.75rem 0.875rem;
    border-radius: 0.625rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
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
