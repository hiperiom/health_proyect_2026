<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Calendar,
    CalendarOff,
    CalendarPlus,
    CheckCircle2,
    FilterX,
    Pencil,
    RefreshCw,
    Repeat,
    Search,
    ShieldAlert,
    Sparkles,
    Stethoscope,
    Trash,
    UserCheck,
    X,
} from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import MobileFiltersSheet from '@/components/MobileFiltersSheet.vue';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { dashboard } from '@/routes';
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/non-working-days';
import type {
    NonWorkingDayDoctorOption,
    NonWorkingDayRecord,
    NonWorkingDaysPageProps,
} from '@/types';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Calendario de Días No Laborables', href: index().url },
        ],
    }),
});

const props = defineProps<NonWorkingDaysPageProps>();

const MAX_TITLE_LENGTH = 150;
const MAX_NOTES_LENGTH = 300;
const NONE_VALUE = '';

const titleInputRef = ref<HTMLInputElement | null>(null);
const editingItem = ref<NonWorkingDayRecord | null>(null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<NonWorkingDayRecord | null>(null);
const isNavigating = ref(false);
const isDeleting = ref(false);

const search = ref<string>(props.filters?.search ?? '');
const typeFilter = ref<string>(props.filters?.type ?? '');
const scopeFilter = ref<string>(props.filters?.scope ?? '');
const recurringFilter = ref<string>(props.filters?.recurring ?? '');
const perPage = ref<string>(
    props.filters?.per_page &&
        [10, 25, 50, 100].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '10',
);

const form = useForm<{
    date: string;
    title: string;
    type: string;
    medical_specialty_id: string;
    doctor_id: string;
    is_recurring: boolean;
    clear_existing_slots: boolean;
    notes: string;
}>({
    date: new Date().toISOString().slice(0, 10),
    title: '',
    type: props.availableTypes[0]?.value ?? 'holiday',
    medical_specialty_id: NONE_VALUE,
    doctor_id: NONE_VALUE,
    is_recurring: false,
    clear_existing_slots: true,
    notes: '',
});

const pagination = computed(() => {
    const source = props.items?.meta ?? props.items;

    return {
        current_page: Number(source?.current_page ?? 1),
        last_page: Number(source?.last_page ?? 1),
        total: Number(source?.total ?? props.items?.data?.length ?? 0),
        from: source?.from ?? null,
        to: source?.to ?? null,
    };
});

const pageNumbers = computed<number[]>(() => {
    const totalPages = pagination.value.last_page;
    const current = pagination.value.current_page;
    const delta = 2;
    const pages: number[] = [];

    for (
        let i = Math.max(1, current - delta);
        i <= Math.min(totalPages, current + delta);
        i++
    ) {
        pages.push(i);
    }

    return pages;
});

const hasActiveFilters = computed<boolean>(
    () =>
        search.value.trim() !== '' ||
        typeFilter.value !== '' ||
        scopeFilter.value !== '' ||
        recurringFilter.value !== '',
);

const activeFiltersCount = computed<number>(() => {
    let count = 0;
    if (typeFilter.value !== '') {
        count++;
    }
    if (scopeFilter.value !== '') {
        count++;
    }
    if (recurringFilter.value !== '') {
        count++;
    }
    return count;
});

const isEditing = computed<boolean>(() => editingItem.value !== null);

const canModifyForm = computed<boolean>(() =>
    isEditing.value ? props.can.update : props.can.create,
);

const filteredDoctors = computed<NonWorkingDayDoctorOption[]>(() => {
    if (form.medical_specialty_id === NONE_VALUE) {
        return props.availableDoctors;
    }

    const selectedSpecId = Number(form.medical_specialty_id);
    const selectedDocId =
        form.doctor_id !== NONE_VALUE ? Number(form.doctor_id) : null;

    return props.availableDoctors.filter(
        (doc) =>
            doc.specialtyIds.includes(selectedSpecId) ||
            (selectedDocId !== null && doc.id === selectedDocId),
    );
});

const normalizedTitle = computed<string>(() => form.title.trim());
const titleCount = computed<number>(() => normalizedTitle.value.length);
const notesCount = computed<number>(() => form.notes.trim().length);

const formErrorList = computed<string[]>(() =>
    Object.values(form.errors).filter(
        (msg): msg is string => typeof msg === 'string' && msg.trim() !== '',
    ),
);

const hasFormErrors = computed<boolean>(() => formErrorList.value.length > 0);

const scopeSummaryLabel = computed<string>(() => {
    const specName = props.availableSpecialties.find(
        (s) => String(s.id) === form.medical_specialty_id,
    )?.name;
    const docName = props.availableDoctors.find(
        (d) => String(d.id) === form.doctor_id,
    )?.name;

    if (docName && specName) {
        return `${docName} · ${specName}`;
    }

    if (docName) {
        return docName;
    }

    if (specName) {
        return `Especialidad: ${specName}`;
    }

    return 'Todo el centro de salud';
});

const canSubmit = computed<boolean>(
    () =>
        canModifyForm.value &&
        !form.processing &&
        form.date.trim() !== '' &&
        normalizedTitle.value.length > 0 &&
        form.type.trim() !== '',
);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (typeFilter.value !== '') {
        query.type = typeFilter.value;
    }

    if (scopeFilter.value !== '') {
        query.scope = scopeFilter.value;
    }

    if (recurringFilter.value !== '') {
        query.recurring = recurringFilter.value;
    }

    if (perPage.value !== '10') {
        query.per_page = perPage.value;
    }

    return query;
}

function applyFilters(): void {
    router.get(index().url, buildQuery(1), {
        preserveState: true,
        replace: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function reloadList(): void {
    router.get(
        index().url,
        {},
        {
            preserveState: false,
            preserveScroll: true,
            onStart: () => {
                isNavigating.value = true;
            },
            onFinish: () => {
                isNavigating.value = false;
            },
        },
    );
}

function clearFilters(): void {
    search.value = '';
    typeFilter.value = '';
    scopeFilter.value = '';
    recurringFilter.value = '';
    applyFilters();
}

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => {
        applyFilters();
    }, 300);
});

watch([typeFilter, scopeFilter, recurringFilter, perPage], () => {
    applyFilters();
});

function goToPage(pageNumber: number): void {
    if (pageNumber < 1 || pageNumber > pagination.value.last_page) {
        return;
    }

    router.get(index().url, buildQuery(pageNumber), {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function resetToCreate(): void {
    editingItem.value = null;
    form.clearErrors();
    form.date = new Date().toISOString().slice(0, 10);
    form.title = '';
    form.type = props.availableTypes[0]?.value ?? 'holiday';
    form.medical_specialty_id = NONE_VALUE;
    form.doctor_id = NONE_VALUE;
    form.is_recurring = false;
    form.clear_existing_slots = true;
    form.notes = '';

    void nextTick(() => {
        titleInputRef.value?.focus();
    });
}

function startEdit(day: NonWorkingDayRecord): void {
    editingItem.value = day;
    form.clearErrors();
    form.date = day.date;
    form.title = day.title;
    form.type = day.type;
    form.medical_specialty_id = day.medicalSpecialtyId
        ? String(day.medicalSpecialtyId)
        : NONE_VALUE;
    form.doctor_id = day.doctorId ? String(day.doctorId) : NONE_VALUE;
    form.is_recurring = day.isRecurring;
    form.clear_existing_slots = false;
    form.notes = day.notes ?? '';

    void nextTick(() => {
        titleInputRef.value?.focus();
    });
}

function submit(): void {
    if (!canSubmit.value) {
        return;
    }

    const transformed = form.transform((data) => ({
        date: data.date,
        title: data.title.trim(),
        type: data.type,
        medical_specialty_id: data.medical_specialty_id || null,
        doctor_id: data.doctor_id || null,
        is_recurring: data.is_recurring ? '1' : '0',
        clear_existing_slots: data.clear_existing_slots ? '1' : '0',
        notes: data.notes.trim() || null,
    }));

    if (editingItem.value) {
        transformed.patch(update({ nonWorkingDay: editingItem.value.id }).url, {
            preserveScroll: true,
            onSuccess: () => {
                resetToCreate();
            },
        });

        return;
    }

    transformed.post(store().url, {
        preserveScroll: true,
        onSuccess: () => {
            resetToCreate();
        },
    });
}

function confirmDelete(day: NonWorkingDayRecord): void {
    itemToDelete.value = day;
    deleteDialogOpen.value = true;
}

function performDelete(): void {
    if (!itemToDelete.value || isDeleting.value) {
        return;
    }

    const deletingId = itemToDelete.value.id;
    isDeleting.value = true;

    router.delete(destroy({ nonWorkingDay: deletingId }).url, {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogOpen.value = false;
            itemToDelete.value = null;

            if (editingItem.value?.id === deletingId) {
                resetToCreate();
            }
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}

function formatDate(iso: string): string {
    const parts = iso.split('-');

    if (parts.length !== 3) {
        return iso;
    }

    return `${parts[2]}/${parts[1]}/${parts[0]}`;
}

function typeBadgeClass(type: string): string {
    switch (type) {
        case 'holiday':
            return 'text-bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
        case 'medical_vacation':
            return 'text-bg-warning bg-opacity-15 text-warning-emphasis border border-warning border-opacity-25';
        case 'administrative_block':
            return 'text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25';
        default:
            return 'text-bg-secondary bg-opacity-10 text-body-secondary border';
    }
}

function scopeLabel(day: NonWorkingDayRecord): string {
    if (day.doctorName && day.medicalSpecialtyName) {
        return `${day.doctorName} · ${day.medicalSpecialtyName}`;
    }

    if (day.doctorName) {
        return day.doctorName;
    }

    if (day.medicalSpecialtyName) {
        return day.medicalSpecialtyName;
    }

    return 'Todo el centro';
}
</script>

<template>
    <div class="crud-page pb-4">
        <Head title="Calendario de Días No Laborables" />

        <div
            class="d-flex flex-column flex-lg-row align-items-lg-end justify-content-between gap-3 mb-4"
        >
            <Heading
                variant="page"
                title="Calendario de Días No Laborables"
                description="Administra días festivos, vacaciones médicas y bloqueos administrativos aplicados al calendario clínico y al Organizador de Citas."
            >
                <template #title-aside>
                    <span
                        class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 clinic-text-xs fw-semibold"
                    >
                        Configuración
                    </span>
                </template>
            </Heading>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <button
                    v-if="can.create"
                    type="button"
                    class="btn btn-primary nwd-btn d-inline-flex align-items-center gap-2"
                    @click="resetToCreate"
                >
                    <CalendarPlus :size="16" aria-hidden="true" />
                    <span>Nuevo día no laborable</span>
                </button>
            </div>
        </div>

        <!-- KPI Summary Row -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card nwd-card h-100">
                    <div class="card-body p-3">
                        <div
                            class="d-flex align-items-center justify-content-between mb-2"
                        >
                            <span class="clinic-text-xs text-body-secondary fw-medium">
                                Total registrados
                            </span>
                            <CalendarOff
                                :size="16"
                                class="text-primary"
                                aria-hidden="true"
                            />
                        </div>
                        <div class="d-flex align-items-baseline gap-2">
                            <span
                                class="clinic-text-section fw-bold text-body tabular-nums"
                            >
                                {{ stats.total }}
                            </span>
                            <span
                                class="clinic-text-xs text-body-secondary tabular-nums"
                            >
                                {{ stats.upcomingCount }} vigentes / próximos
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card nwd-card h-100">
                    <div class="card-body p-3">
                        <div
                            class="d-flex align-items-center justify-content-between mb-2"
                        >
                            <span class="clinic-text-xs text-body-secondary fw-medium">
                                Días festivos / feriados
                            </span>
                            <Calendar
                                :size="16"
                                class="text-danger"
                                aria-hidden="true"
                            />
                        </div>
                        <div class="d-flex align-items-baseline gap-2">
                            <span
                                class="clinic-text-section fw-bold text-body tabular-nums"
                            >
                                {{ stats.holidays }}
                            </span>
                            <span
                                class="clinic-text-xs text-body-secondary tabular-nums"
                            >
                                {{ stats.recurringCount }} anuales
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card nwd-card h-100">
                    <div class="card-body p-3">
                        <div
                            class="d-flex align-items-center justify-content-between mb-2"
                        >
                            <span class="clinic-text-xs text-body-secondary fw-medium">
                                Vacaciones médicas
                            </span>
                            <UserCheck
                                :size="16"
                                class="text-warning"
                                aria-hidden="true"
                            />
                        </div>
                        <div class="d-flex align-items-baseline gap-2">
                            <span
                                class="clinic-text-section fw-bold text-body tabular-nums"
                            >
                                {{ stats.medicalVacations }}
                            </span>
                            <span class="clinic-text-xs text-body-secondary">
                                por profesional / área
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card nwd-card h-100">
                    <div class="card-body p-3">
                        <div
                            class="d-flex align-items-center justify-content-between mb-2"
                        >
                            <span class="clinic-text-xs text-body-secondary fw-medium">
                                Bloqueos administrativos
                            </span>
                            <Stethoscope
                                :size="16"
                                class="text-primary"
                                aria-hidden="true"
                            />
                        </div>
                        <div class="d-flex align-items-baseline gap-2">
                            <span
                                class="clinic-text-section fw-bold text-body tabular-nums"
                            >
                                {{ stats.administrativeBlocks }}
                            </span>
                            <span class="clinic-text-xs text-body-secondary">
                                mantenimiento / cierre
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Master-Detail Workspace -->
        <div class="row g-4 align-items-start">
            <!-- Left Column: Filter Toolbar + Table -->
            <div class="col-12 col-lg-7 col-xl-8">
                <section class="card nwd-card mb-3">
                    <div class="card-body p-3">
                        <div class="row g-2 align-items-center">
                            <div class="col-12 col-md-4 d-flex align-items-center gap-2">
                                <div class="position-relative flex-grow-1">
                                    <Search
                                        :size="15"
                                        class="nwd-search-icon text-body-secondary"
                                        aria-hidden="true"
                                    />
                                    <input
                                        v-model="search"
                                        type="search"
                                        class="form-control nwd-input nwd-search-input clinic-text-sm"
                                        placeholder="Buscar motivo, doctor o especialidad..."
                                        aria-label="Buscar días no laborables"
                                    />
                                </div>
                                <MobileFiltersSheet
                                    title="Filtrar días no laborables"
                                    :active-count="activeFiltersCount"
                                    @reset="clearFilters"
                                >
                                    <div>
                                        <label class="form-label clinic-text-xs mb-1" for="nwd-mob-type">Tipo</label>
                                        <select
                                            id="nwd-mob-type"
                                            v-model="typeFilter"
                                            class="form-select clinic-text-sm"
                                            aria-label="Filtrar por tipo"
                                        >
                                            <option value="">Todos los tipos</option>
                                            <option
                                                v-for="opt in availableTypes"
                                                :key="`mob-opt-${opt.value}`"
                                                :value="opt.value"
                                            >
                                                {{ opt.label }}
                                            </option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label clinic-text-xs mb-1" for="nwd-mob-scope">Alcance</label>
                                        <select
                                            id="nwd-mob-scope"
                                            v-model="scopeFilter"
                                            class="form-select clinic-text-sm"
                                            aria-label="Filtrar por alcance"
                                        >
                                            <option value="">Todo alcance</option>
                                            <option value="global">Todo el centro</option>
                                            <option value="specialty">Por especialidad</option>
                                            <option value="doctor">Por doctor</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label clinic-text-xs mb-1" for="nwd-mob-recurring">Frecuencia</label>
                                        <select
                                            id="nwd-mob-recurring"
                                            v-model="recurringFilter"
                                            class="form-select clinic-text-sm"
                                            aria-label="Filtrar por frecuencia"
                                        >
                                            <option value="">Frecuencia</option>
                                            <option value="recurring">Anual fijo</option>
                                            <option value="single">Fecha única</option>
                                        </select>
                                    </div>
                                </MobileFiltersSheet>
                            </div>

                            <div class="col-6 col-md-3 d-none d-md-block">
                                <select
                                    v-model="typeFilter"
                                    class="form-select nwd-input clinic-text-sm"
                                    aria-label="Filtrar por tipo"
                                >
                                    <option value="">Todos los tipos</option>
                                    <option
                                        v-for="opt in availableTypes"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>

                            <div class="col-6 col-md-2 d-none d-md-block">
                                <select
                                    v-model="scopeFilter"
                                    class="form-select nwd-input clinic-text-sm"
                                    aria-label="Filtrar por alcance"
                                >
                                    <option value="">Todo alcance</option>
                                    <option value="global">
                                        Todo el centro
                                    </option>
                                    <option value="specialty">
                                        Por especialidad
                                    </option>
                                    <option value="doctor">Por doctor</option>
                                </select>
                            </div>

                            <div class="col-6 col-md-2 d-none d-md-block">
                                <select
                                    v-model="recurringFilter"
                                    class="form-select nwd-input clinic-text-sm"
                                    aria-label="Filtrar por frecuencia"
                                >
                                    <option value="">Frecuencia</option>
                                    <option value="recurring">
                                        Anual fijo
                                    </option>
                                    <option value="single">Fecha única</option>
                                </select>
                            </div>

                            <div
                                class="col-12 col-md-1 d-none d-md-flex justify-content-end gap-1"
                            >
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary nwd-btn px-2"
                                    aria-label="Recargar listado"
                                    title="Recargar listado"
                                    @click="reloadList"
                                >
                                    <RefreshCw
                                        :size="15"
                                        :class="{ 'nwd-spin': isNavigating }"
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="hasActiveFilters"
                            class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 mt-2 border-top"
                        >
                            <span class="clinic-text-xs text-body-secondary">
                                Filtros activos aplicados sobre el calendario
                            </span>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary rounded-pill nwd-btn d-inline-flex align-items-center gap-1"
                                @click="clearFilters"
                            >
                                <FilterX :size="13" aria-hidden="true" />
                                <span>Limpiar filtros</span>
                            </button>
                        </div>
                    </div>
                </section>

                <section class="card nwd-card" :aria-busy="isNavigating">
                    <div
                        class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 px-4"
                    >
                        <div>
                            <h2
                                class="clinic-text-title fw-semibold mb-0 text-body"
                            >
                                Excepciones y días no laborables
                            </h2>
                            <p class="clinic-text-xs text-body-secondary mb-0">
                                El Organizador de Citas y Nueva Cita consultan
                                automáticamente este catálogo.
                            </p>
                        </div>

                        <div class="d-flex align-items-center gap-2">
                            <select
                                v-model="perPage"
                                class="form-select form-select-sm nwd-input clinic-text-xs"
                                style="width: 6.75rem"
                                aria-label="Registros por página"
                            >
                                <option value="10">10 / pág</option>
                                <option value="25">25 / pág</option>
                                <option value="50">50 / pág</option>
                                <option value="100">100 / pág</option>
                            </select>
                        </div>
                    </div>

                    <div class="clinic-mobile-card-list d-md-none p-3" :aria-busy="isNavigating">
                        <template v-if="isNavigating">
                            <div
                                v-for="n in 4"
                                :key="`nwd-mobile-skel-${n}`"
                                class="clinic-mobile-record-card"
                                aria-hidden="true"
                            >
                                <div class="clinic-mobile-record-header">
                                    <span class="clinic-skeleton" style="width: 55%; height: 1rem" />
                                    <span class="clinic-skeleton" style="width: 4.5rem; height: 1.35rem; border-radius: 9999px" />
                                </div>
                                <span class="clinic-skeleton" style="width: 75%; height: 0.9rem" />
                            </div>
                        </template>

                        <div v-else-if="items.data.length === 0" class="clinic-mobile-record-empty">
                            <p class="fw-semibold text-body mb-1">
                                No se encontraron días no laborables
                            </p>
                            <p class="clinic-text-xs text-body-secondary mb-2">
                                {{
                                    hasActiveFilters
                                        ? 'Prueba ajustando o limpiando los filtros de búsqueda.'
                                        : 'Registra el primer feriado, vacación médica o bloqueo administrativo.'
                                }}
                            </p>
                            <button
                                v-if="hasActiveFilters"
                                type="button"
                                class="btn btn-sm btn-outline-secondary rounded-pill"
                                style="min-height: 2.75rem"
                                @click="clearFilters"
                            >
                                Limpiar filtros
                            </button>
                        </div>

                        <article
                            v-for="day in items.data"
                            v-else
                            :key="`nwd-mobile-${day.id}`"
                            class="clinic-mobile-record-card"
                            :class="{
                                'is-tappable': can.update,
                                'border-primary': editingItem?.id === day.id,
                            }"
                            :tabindex="can.update ? 0 : undefined"
                            @click="can.update && startEdit(day)"
                            @keydown.enter.prevent="can.update && startEdit(day)"
                        >
                            <div class="clinic-mobile-record-header">
                                <div class="min-w-0">
                                    <div class="clinic-text-sm fw-semibold text-body">
                                        {{ day.title }}
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                        <span
                                            class="badge rounded-pill clinic-text-xs fw-medium"
                                            :class="typeBadgeClass(day.type)"
                                        >
                                            {{ day.typeLabel }}
                                        </span>
                                        <span
                                            v-if="day.isRecurring"
                                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs d-inline-flex align-items-center gap-1"
                                        >
                                            <Repeat :size="11" aria-hidden="true" />
                                            <span>Anual</span>
                                        </span>
                                    </div>
                                </div>
                                <span class="badge rounded-pill bg-secondary-subtle text-body border clinic-text-xs fw-semibold clinic-tabular flex-shrink-0">
                                    {{ formatDate(day.date) }}
                                </span>
                            </div>

                            <div class="clinic-mobile-record-meta">
                                <div class="clinic-mobile-record-meta-item">
                                    <span class="clinic-mobile-record-meta-label">Alcance</span>
                                    <span class="clinic-mobile-record-meta-value">
                                        {{ scopeLabel(day) }}
                                    </span>
                                </div>
                                <div class="clinic-mobile-record-meta-item">
                                    <span class="clinic-mobile-record-meta-label">Frecuencia</span>
                                    <span class="clinic-mobile-record-meta-value">
                                        {{ day.isRecurring ? 'Anual fijo' : 'Fecha única' }}
                                    </span>
                                </div>
                            </div>

                            <p v-if="day.notes" class="clinic-text-xs text-body-secondary mb-0">
                                {{ day.notes }}
                            </p>

                            <div v-if="can.update || can.delete" class="clinic-mobile-record-footer">
                                <span class="clinic-text-xs text-body-secondary">Excepción de agenda</span>
                                <div class="clinic-mobile-record-actions">
                                    <button
                                        v-if="can.update"
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                        style="min-height: 2.75rem"
                                        :aria-label="`Editar ${day.title}`"
                                        @click.stop="startEdit(day)"
                                    >
                                        <Pencil :size="14" aria-hidden="true" />
                                        <span>Editar</span>
                                    </button>
                                    <button
                                        v-if="can.delete"
                                        type="button"
                                        class="btn btn-sm btn-outline-danger d-inline-flex align-items-center justify-content-center"
                                        style="min-width: 2.75rem; min-height: 2.75rem"
                                        :aria-label="`Eliminar ${day.title}`"
                                        @click.stop="confirmDelete(day)"
                                    >
                                        <Trash :size="15" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        </article>
                    </div>

                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-hover align-middle mb-0 nwd-table">
                            <thead>
                                <tr>
                                    <th class="clinic-text-xs text-uppercase text-body-secondary fw-semibold ps-4">
                                        Fecha
                                    </th>
                                    <th class="clinic-text-xs text-uppercase text-body-secondary fw-semibold">
                                        Motivo y tipo
                                    </th>
                                    <th class="clinic-text-xs text-uppercase text-body-secondary fw-semibold">
                                        Alcance
                                    </th>
                                    <th class="clinic-text-xs text-uppercase text-body-secondary fw-semibold">
                                        Frecuencia
                                    </th>
                                    <th
                                        v-if="can.update || can.delete"
                                        class="clinic-text-xs text-uppercase text-body-secondary fw-semibold text-end pe-4"
                                    >
                                        Acciones
                                    </th>
                                </tr>
                            </thead>

                            <tbody v-if="isNavigating">
                                <tr v-for="n in 6" :key="`skeleton-${n}`">
                                    <td class="ps-4">
                                        <span class="placeholder-glow d-block">
                                            <span class="placeholder col-8 rounded" />
                                        </span>
                                    </td>
                                    <td>
                                        <span class="placeholder-glow d-block">
                                            <span class="placeholder col-10 rounded mb-1" />
                                            <span class="placeholder col-5 rounded" />
                                        </span>
                                    </td>
                                    <td>
                                        <span class="placeholder-glow d-block">
                                            <span class="placeholder col-7 rounded" />
                                        </span>
                                    </td>
                                    <td>
                                        <span class="placeholder-glow d-block">
                                            <span class="placeholder col-6 rounded" />
                                        </span>
                                    </td>
                                    <td v-if="can.update || can.delete" class="pe-4 text-end">
                                        <span class="placeholder-glow d-block">
                                            <span class="placeholder col-6 rounded" />
                                        </span>
                                    </td>
                                </tr>
                            </tbody>

                            <tbody v-else-if="items.data.length === 0">
                                <tr>
                                    <td
                                        :colspan="can.update || can.delete ? 5 : 4"
                                        class="py-5 text-center"
                                    >
                                        <div
                                            class="d-flex flex-column align-items-center justify-content-center gap-2 py-3"
                                        >
                                            <span
                                                class="nwd-empty-icon rounded-circle d-inline-flex align-items-center justify-content-center"
                                            >
                                                <CalendarOff
                                                    :size="22"
                                                    class="text-body-secondary"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <p
                                                class="clinic-text-base fw-semibold text-body mb-0"
                                            >
                                                No se encontraron días no laborables
                                            </p>
                                            <p
                                                class="clinic-text-sm text-body-secondary mb-2"
                                            >
                                                {{
                                                    hasActiveFilters
                                                        ? 'Prueba ajustando o limpiando los filtros de búsqueda.'
                                                        : 'Registra el primer feriado, vacación médica o bloqueo administrativo desde el panel lateral.'
                                                }}
                                            </p>
                                            <button
                                                v-if="hasActiveFilters"
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary rounded-pill nwd-btn"
                                                @click="clearFilters"
                                            >
                                                Limpiar filtros
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>

                            <tbody v-else>
                                <tr
                                    v-for="day in items.data"
                                    :key="day.id"
                                    :class="{
                                        'nwd-row-active': editingItem?.id === day.id,
                                    }"
                                >
                                    <td class="ps-4 text-nowrap">
                                        <span
                                            class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body border clinic-text-xs fw-semibold tabular-nums"
                                        >
                                            {{ formatDate(day.date) }}
                                        </span>
                                    </td>

                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            <span
                                                class="clinic-text-sm fw-semibold text-body"
                                            >
                                                {{ day.title }}
                                            </span>
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <span
                                                    class="badge rounded-pill clinic-text-xs fw-medium"
                                                    :class="typeBadgeClass(day.type)"
                                                >
                                                    {{ day.typeLabel }}
                                                </span>
                                                <span
                                                    v-if="day.notes"
                                                    class="clinic-text-xs text-body-secondary text-truncate"
                                                    style="max-width: 16rem"
                                                    :title="day.notes"
                                                >
                                                    {{ day.notes }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <span
                                            class="clinic-text-sm text-body-secondary"
                                        >
                                            {{ scopeLabel(day) }}
                                        </span>
                                    </td>

                                    <td>
                                        <span
                                            v-if="day.isRecurring"
                                            class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 clinic-text-xs d-inline-flex align-items-center gap-1"
                                        >
                                            <Repeat :size="11" aria-hidden="true" />
                                            <span>Anual</span>
                                        </span>
                                        <span
                                            v-else
                                            class="clinic-text-xs text-body-secondary"
                                        >
                                            Fecha única
                                        </span>
                                    </td>

                                    <td
                                        v-if="can.update || can.delete"
                                        class="pe-4 text-end text-nowrap"
                                    >
                                        <div
                                            class="d-inline-flex align-items-center gap-1"
                                        >
                                            <button
                                                v-if="can.update"
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary nwd-icon-btn"
                                                :aria-label="`Editar ${day.title}`"
                                                :title="`Editar ${day.title}`"
                                                @click="startEdit(day)"
                                            >
                                                <Pencil :size="14" aria-hidden="true" />
                                            </button>
                                            <button
                                                v-if="can.delete"
                                                type="button"
                                                class="btn btn-sm btn-outline-danger nwd-icon-btn"
                                                :aria-label="`Eliminar ${day.title}`"
                                                :title="`Eliminar ${day.title}`"
                                                @click="confirmDelete(day)"
                                            >
                                                <Trash :size="14" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        class="card-footer bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 px-4"
                    >
                        <p class="clinic-text-xs text-body-secondary mb-0 tabular-nums">
                            <template v-if="pagination.total > 0">
                                Mostrando {{ pagination.from ?? 0 }} a
                                {{ pagination.to ?? 0 }} de
                                {{ pagination.total }} resultados
                            </template>
                            <template v-else>0 resultados</template>
                        </p>

                        <div
                            v-if="pagination.last_page > 1"
                            class="d-flex flex-wrap align-items-center gap-1"
                        >
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary nwd-btn"
                                :disabled="pagination.current_page <= 1"
                                @click="goToPage(pagination.current_page - 1)"
                            >
                                Anterior
                            </button>
                            <button
                                v-for="p in pageNumbers"
                                :key="p"
                                type="button"
                                class="btn btn-sm nwd-btn tabular-nums"
                                :class="
                                    p === pagination.current_page
                                        ? 'btn-primary'
                                        : 'btn-outline-secondary'
                                "
                                @click="goToPage(p)"
                            >
                                {{ p }}
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary nwd-btn"
                                :disabled="
                                    pagination.current_page >=
                                    pagination.last_page
                                "
                                @click="goToPage(pagination.current_page + 1)"
                            >
                                Siguiente
                            </button>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Right Column: Sticky Inspector / Form -->
            <aside class="col-12 col-lg-5 col-xl-4 nwd-inspector">
                <section class="card nwd-card">
                    <div
                        class="card-header bg-transparent d-flex align-items-center justify-content-between gap-2 py-3 px-4"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <span
                                class="nwd-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                aria-hidden="true"
                            >
                                <Sparkles :size="17" />
                            </span>
                            <div>
                                <h2
                                    class="clinic-text-title fw-semibold mb-0 text-body"
                                >
                                    {{
                                        isEditing
                                            ? 'Editar día no laborable'
                                            : 'Registrar día no laborable'
                                    }}
                                </h2>
                                <p class="clinic-text-xs text-body-secondary mb-0">
                                    {{
                                        isEditing
                                            ? 'Modifica fecha, tipo o alcance seleccionado'
                                            : 'Define excepciones que omitirá el motor de agendas'
                                    }}
                                </p>
                            </div>
                        </div>

                        <button
                            v-if="isEditing"
                            type="button"
                            class="btn btn-sm btn-outline-secondary rounded-pill nwd-btn d-inline-flex align-items-center gap-1"
                            @click="resetToCreate"
                        >
                            <X :size="13" aria-hidden="true" />
                            <span>Cancelar</span>
                        </button>
                    </div>

                    <form class="card-body p-4" novalidate @submit.prevent="submit">
                        <div
                            v-if="!canModifyForm"
                            class="alert alert-warning d-flex align-items-start gap-2 mb-4"
                            role="status"
                        >
                            <ShieldAlert
                                :size="18"
                                class="flex-shrink-0 mt-1"
                                aria-hidden="true"
                            />
                            <div class="clinic-text-sm">
                                <strong class="d-block fw-semibold">
                                    Modo de solo lectura
                                </strong>
                                Tu rol activo tiene acceso de consulta, pero no
                                cuenta con permisos para crear o editar días no
                                laborables.
                            </div>
                        </div>

                        <div
                            v-if="hasFormErrors"
                            class="nwd-conflict-alert rounded-3 p-3 mb-3"
                            role="alert"
                        >
                            <div class="d-flex align-items-start gap-2">
                                <AlertTriangle
                                    :size="18"
                                    class="text-danger flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <div class="clinic-text-sm text-danger-emphasis">
                                    <p class="fw-semibold mb-1">
                                        Revisa los campos marcados:
                                    </p>
                                    <ul class="mb-0 ps-3">
                                        <li
                                            v-for="(err, idx) in formErrorList"
                                            :key="idx"
                                        >
                                            {{ err }}
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="nwd-form-date"
                                    class="form-label fw-semibold clinic-text-sm"
                                >
                                    Fecha
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <input
                                    id="nwd-form-date"
                                    v-model="form.date"
                                    type="date"
                                    name="date"
                                    class="form-control nwd-input"
                                    :class="{ 'nwd-input-conflict': form.errors.date }"
                                    :disabled="!canModifyForm || form.processing"
                                    required
                                />
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="nwd-form-type"
                                    class="form-label fw-semibold clinic-text-sm"
                                >
                                    Tipo
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="nwd-form-type"
                                    v-model="form.type"
                                    name="type"
                                    class="form-select nwd-input"
                                    :class="{ 'nwd-input-conflict': form.errors.type }"
                                    :disabled="!canModifyForm || form.processing"
                                    required
                                >
                                    <option
                                        v-for="opt in availableTypes"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div
                                class="d-flex align-items-center justify-content-between gap-2 mb-1"
                            >
                                <label
                                    for="nwd-form-title"
                                    class="form-label fw-semibold clinic-text-sm mb-0"
                                >
                                    Motivo / Nombre
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <span
                                    class="clinic-text-xs text-body-secondary tabular-nums"
                                >
                                    {{ titleCount }} / {{ MAX_TITLE_LENGTH }}
                                </span>
                            </div>
                            <input
                                id="nwd-form-title"
                                ref="titleInputRef"
                                v-model="form.title"
                                type="text"
                                name="title"
                                class="form-control nwd-input"
                                :class="{ 'nwd-input-conflict': form.errors.title }"
                                :maxlength="MAX_TITLE_LENGTH"
                                :disabled="!canModifyForm || form.processing"
                                placeholder="Ej. Día del Trabajador, Vacaciones Dr. Vargas..."
                                required
                            />
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="nwd-form-specialty"
                                    class="form-label fw-semibold clinic-text-sm"
                                >
                                    Especialidad
                                </label>
                                <select
                                    id="nwd-form-specialty"
                                    v-model="form.medical_specialty_id"
                                    name="medical_specialty_id"
                                    class="form-select nwd-input"
                                    :class="{
                                        'nwd-input-conflict':
                                            form.errors.medical_specialty_id,
                                    }"
                                    :disabled="!canModifyForm || form.processing"
                                >
                                    <option :value="NONE_VALUE">
                                        Todas las especialidades
                                    </option>
                                    <option
                                        v-for="spec in availableSpecialties"
                                        :key="spec.id"
                                        :value="String(spec.id)"
                                    >
                                        {{ spec.name }}
                                    </option>
                                </select>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label
                                    for="nwd-form-doctor"
                                    class="form-label fw-semibold clinic-text-sm"
                                >
                                    Doctor
                                </label>
                                <select
                                    id="nwd-form-doctor"
                                    v-model="form.doctor_id"
                                    name="doctor_id"
                                    class="form-select nwd-input"
                                    :class="{
                                        'nwd-input-conflict': form.errors.doctor_id,
                                    }"
                                    :disabled="!canModifyForm || form.processing"
                                >
                                    <option :value="NONE_VALUE">
                                        Todos los doctores
                                    </option>
                                    <option
                                        v-for="doc in filteredDoctors"
                                        :key="doc.id"
                                        :value="String(doc.id)"
                                    >
                                        {{ doc.name }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div
                                class="d-flex align-items-center justify-content-between gap-2 mb-1"
                            >
                                <label
                                    for="nwd-form-notes"
                                    class="form-label fw-semibold clinic-text-sm mb-0"
                                >
                                    Notas operativas (opcional)
                                </label>
                                <span
                                    class="clinic-text-xs text-body-secondary tabular-nums"
                                >
                                    {{ notesCount }} / {{ MAX_NOTES_LENGTH }}
                                </span>
                            </div>
                            <textarea
                                id="nwd-form-notes"
                                v-model="form.notes"
                                name="notes"
                                rows="2"
                                class="form-control nwd-input"
                                :class="{ 'nwd-input-conflict': form.errors.notes }"
                                :maxlength="MAX_NOTES_LENGTH"
                                :disabled="!canModifyForm || form.processing"
                                placeholder="Detalles adicionales o instrucciones de cobertura..."
                            />
                        </div>

                        <div class="d-flex flex-column gap-2 mb-3">
                            <div class="form-check">
                                <input
                                    id="nwd-form-recurring"
                                    v-model="form.is_recurring"
                                    class="form-check-input"
                                    type="checkbox"
                                    :disabled="!canModifyForm || form.processing"
                                />
                                <label
                                    class="form-check-label clinic-text-sm"
                                    for="nwd-form-recurring"
                                >
                                    Repetir anualmente en el mismo día/mes
                                    (feriado fijo)
                                </label>
                            </div>

                            <div class="form-check">
                                <input
                                    id="nwd-form-clear-slots"
                                    v-model="form.clear_existing_slots"
                                    class="form-check-input"
                                    type="checkbox"
                                    :disabled="!canModifyForm || form.processing"
                                />
                                <label
                                    class="form-check-label clinic-text-sm"
                                    for="nwd-form-clear-slots"
                                >
                                    Liberar cupos disponibles ya generados en
                                    esa fecha
                                </label>
                            </div>
                            <p class="clinic-text-xs text-body-secondary mb-0 ps-4">
                                Las citas ya reservadas por pacientes se
                                conservan intactas.
                            </p>
                        </div>

                        <div
                            class="nwd-checklist rounded-3 p-3 mb-4 d-flex flex-column gap-2"
                        >
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="15"
                                    :class="
                                        form.date
                                            ? 'text-success'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-xs">
                                    Fecha definida:
                                    <strong class="tabular-nums">{{
                                        form.date ? formatDate(form.date) : 'Pendiente'
                                    }}</strong>
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="15"
                                    :class="
                                        normalizedTitle.length > 0
                                            ? 'text-success'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-xs">
                                    Motivo descriptivo completo
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="15"
                                    class="text-primary"
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-xs">
                                    Alcance: <strong>{{ scopeSummaryLabel }}</strong>
                                </span>
                            </div>
                        </div>

                        <div class="d-grid gap-2">
                            <button
                                type="submit"
                                class="btn btn-primary nwd-btn nwd-btn-submit d-inline-flex align-items-center justify-content-center gap-2"
                                :disabled="!canSubmit"
                            >
                                <span
                                    v-if="form.processing"
                                    class="spinner-border spinner-border-sm"
                                    role="status"
                                    aria-hidden="true"
                                />
                                <CalendarPlus
                                    v-else
                                    :size="16"
                                    aria-hidden="true"
                                />
                                <span>
                                    {{
                                        form.processing
                                            ? 'Guardando...'
                                            : isEditing
                                              ? 'Guardar cambios'
                                              : 'Registrar día no laborable'
                                    }}
                                </span>
                            </button>
                        </div>
                    </form>
                </section>
            </aside>
        </div>

        <!-- Destructive Confirmation Dialog -->
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar día no laborable</DialogTitle>
                    <DialogDescription>
                        ¿Confirmas que deseas eliminar
                        <strong>{{ itemToDelete?.title }}</strong>
                        ({{ itemToDelete ? formatDate(itemToDelete.date) : '' }})?
                        Esta fecha volverá a habilitarse para la generación de
                        nuevas agendas médicas.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <button
                            type="button"
                            class="btn btn-outline-secondary nwd-btn"
                            :disabled="isDeleting"
                        >
                            Cancelar
                        </button>
                    </DialogClose>
                    <button
                        type="button"
                        class="btn btn-danger nwd-btn"
                        :disabled="isDeleting"
                        @click="performDelete"
                    >
                        {{ isDeleting ? 'Eliminando...' : 'Eliminar' }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.nwd-card {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
}

.nwd-icon-badge {
    width: 2.25rem;
    height: 2.25rem;
    background-color: rgba(var(--bs-primary-rgb), 0.12);
    color: var(--bs-primary);
}

.nwd-empty-icon {
    width: 3rem;
    height: 3rem;
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
}

.nwd-search-icon {
    position: absolute;
    left: 0.75rem;
    top: 50%;
    transform: translateY(-50%);
    pointer-events: none;
}

.nwd-search-input {
    padding-left: 2.25rem;
}

.nwd-input {
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
    color: var(--bs-body-color);
    transition:
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        box-shadow 150ms cubic-bezier(0.16, 1, 0.3, 1),
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.nwd-input:focus-visible {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.nwd-input-conflict,
.nwd-input-conflict:focus-visible {
    border-width: 2px;
    border-style: dashed;
    border-color: var(--bs-danger);
    background-color: rgba(var(--bs-danger-rgb), 0.08);
    box-shadow: 0 0 0 3px rgba(var(--bs-danger-rgb), 0.18);
}

.nwd-conflict-alert {
    border: 2px dashed var(--bs-danger);
    background-color: rgba(var(--bs-danger-rgb), 0.09);
}

.nwd-checklist {
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
}

.nwd-table > :not(caption) > * > * {
    border-bottom-color: var(--bs-border-color);
}

.nwd-row-active {
    background-color: rgba(var(--bs-primary-rgb), 0.06);
}

.nwd-btn,
.nwd-icon-btn {
    transition:
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        transform 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.nwd-btn:focus-visible,
.nwd-icon-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.nwd-btn:active:not(:disabled),
.nwd-icon-btn:active:not(:disabled) {
    transform: scale(0.98);
}

.nwd-btn-submit:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

.nwd-spin {
    animation: nwd-spin 1s linear infinite;
}

@keyframes nwd-spin {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}

@media (min-width: 992px) {
    .nwd-inspector {
        position: sticky;
        top: 5rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .nwd-input,
    .nwd-btn,
    .nwd-icon-btn {
        transition: none;
    }

    .nwd-btn:active:not(:disabled),
    .nwd-icon-btn:active:not(:disabled) {
        transform: none;
    }

    .nwd-spin {
        animation: none;
    }
}
</style>
