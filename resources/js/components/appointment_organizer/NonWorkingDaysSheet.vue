<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarOff,
    ExternalLink,
    Info,
    Repeat,
    Search,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { index as nonWorkingDaysIndex } from '@/routes/non-working-days';
import type {
    NonWorkingDayModel,
    OrganizerOption,
} from '@/types/appointment_organizer';

const props = withDefaults(
    defineProps<{
        open: boolean;
        nonWorkingDays: NonWorkingDayModel[];
        availableTypes: OrganizerOption[];
        selectedSpecialtyId?: number | null;
        selectedDoctorId?: number | null;
    }>(),
    {
        selectedSpecialtyId: null,
        selectedDoctorId: null,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const page = usePage();

const search = ref('');
const typeFilter = ref('');
const onlyAffectingActiveFilters = ref(false);

const canManageNonWorkingDays = computed<boolean>(() => {
    const auth = page.props.auth as
        | { accessibleModules?: string[] }
        | undefined;

    return (auth?.accessibleModules ?? []).includes('non-working-days');
});

const hasActiveContextFilter = computed<boolean>(
    () =>
        props.selectedSpecialtyId !== null || props.selectedDoctorId !== null,
);

const filteredDays = computed<NonWorkingDayModel[]>(() => {
    const query = search.value.trim().toLowerCase();

    return props.nonWorkingDays.filter((day) => {
        if (typeFilter.value !== '' && day.type !== typeFilter.value) {
            return false;
        }

        if (onlyAffectingActiveFilters.value && hasActiveContextFilter.value) {
            const matchesSpecialty =
                day.medicalSpecialtyId === null ||
                (props.selectedSpecialtyId !== null &&
                    day.medicalSpecialtyId === props.selectedSpecialtyId);
            const matchesDoctor =
                day.doctorId === null ||
                (props.selectedDoctorId !== null &&
                    day.doctorId === props.selectedDoctorId);

            if (!matchesSpecialty || !matchesDoctor) {
                return false;
            }
        }

        if (query === '') {
            return true;
        }

        const haystack = [
            day.title,
            day.date,
            formatDate(day.date),
            day.typeLabel,
            day.medicalSpecialtyName ?? '',
            day.doctorName ?? '',
            day.notes ?? '',
        ]
            .join(' ')
            .toLowerCase();

        return haystack.includes(query);
    });
});

function formatDate(iso: string): string {
    const [y, m, d] = iso.split('-');

    return `${d}/${m}/${y}`;
}

function scopeLabel(day: NonWorkingDayModel): string {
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
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="nwd-sheet-content overflow-y-auto">
            <SheetHeader>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <SheetTitle class="mb-0">
                        Días No Laborables
                    </SheetTitle>
                    <span
                        class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-semibold"
                    >
                        Solo consulta
                    </span>
                </div>
                <SheetDescription>
                    Consulta los días festivos, vacaciones médicas y bloqueos
                    administrativos vigentes. Estas fechas se omiten
                    automáticamente al generar agendas o mover bloques.
                </SheetDescription>
            </SheetHeader>

            <div class="d-flex flex-column gap-3 px-4 pt-3 pb-4">
                <!-- Filtros de consulta rápida -->
                <div class="card nwd-sheet-card">
                    <div class="card-body p-3 d-flex flex-column gap-2">
                        <div class="row g-2">
                            <div class="col-12 col-sm-7">
                                <div class="position-relative">
                                    <Search
                                        :size="15"
                                        class="nwd-sheet-search-icon text-body-secondary"
                                        aria-hidden="true"
                                    />
                                    <input
                                        v-model="search"
                                        type="search"
                                        class="form-control form-control-sm nwd-sheet-input nwd-sheet-search-input clinic-text-sm"
                                        placeholder="Buscar motivo, fecha o doctor..."
                                        aria-label="Buscar días no laborables"
                                    />
                                </div>
                            </div>
                            <div class="col-12 col-sm-5">
                                <select
                                    v-model="typeFilter"
                                    class="form-select form-select-sm nwd-sheet-input clinic-text-sm"
                                    aria-label="Filtrar por tipo de día no laborable"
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
                        </div>

                        <div
                            v-if="hasActiveContextFilter"
                            class="form-check pt-1 mb-0"
                        >
                            <input
                                id="nwd-sheet-context-filter"
                                v-model="onlyAffectingActiveFilters"
                                class="form-check-input"
                                type="checkbox"
                            />
                            <label
                                class="form-check-label clinic-text-xs text-body-secondary"
                                for="nwd-sheet-context-filter"
                            >
                                Solo los que afectan la vista filtrada actual
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Encabezado del listado -->
                <div
                    class="d-flex align-items-center justify-content-between gap-2"
                >
                    <h4 class="clinic-text-sm fw-semibold text-body mb-0">
                        Excepciones vigentes
                    </h4>
                    <span
                        class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs clinic-tabular"
                    >
                        {{ filteredDays.length }} de {{ nonWorkingDays.length }}
                    </span>
                </div>

                <!-- Estado vacío -->
                <div
                    v-if="filteredDays.length === 0"
                    class="nwd-sheet-empty rounded-3 p-4 text-center"
                >
                    <CalendarOff
                        :size="22"
                        class="text-body-secondary mb-2"
                        aria-hidden="true"
                    />
                    <p class="clinic-text-sm fw-medium text-body mb-1">
                        Sin resultados para mostrar
                    </p>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        {{
                            nonWorkingDays.length === 0
                                ? 'No hay días festivos, vacaciones ni bloqueos registrados en el sistema.'
                                : 'Ningún día no laborable coincide con los filtros aplicados.'
                        }}
                    </p>
                </div>

                <!-- Listado de solo lectura -->
                <div v-else class="card nwd-sheet-card overflow-hidden">
                    <div class="list-group list-group-flush">
                        <div
                            v-for="day in filteredDays"
                            :key="day.id"
                            class="list-group-item nwd-sheet-item p-3"
                        >
                            <div class="d-flex align-items-start gap-3">
                                <span
                                    class="nwd-sheet-day-badge d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0"
                                    aria-hidden="true"
                                >
                                    <CalendarOff :size="16" />
                                </span>
                                <div class="flex-grow-1 nwd-min-w-0">
                                    <div
                                        class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                                    >
                                        <p
                                            class="clinic-text-sm fw-semibold text-body mb-0 text-truncate"
                                        >
                                            {{ day.title }}
                                        </p>
                                        <span
                                            class="clinic-text-xs fw-semibold text-body-secondary clinic-tabular"
                                        >
                                            {{ formatDate(day.date) }}
                                        </span>
                                    </div>

                                    <div
                                        class="d-flex flex-wrap align-items-center gap-2 mt-2"
                                    >
                                        <span
                                            class="badge rounded-pill clinic-text-xs fw-medium"
                                            :class="typeBadgeClass(day.type)"
                                        >
                                            {{ day.typeLabel }}
                                        </span>
                                        <span
                                            class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs"
                                        >
                                            {{ scopeLabel(day) }}
                                        </span>
                                        <span
                                            v-if="day.isRecurring"
                                            class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 clinic-text-xs d-inline-flex align-items-center gap-1"
                                        >
                                            <Repeat :size="11" aria-hidden="true" />
                                            <span>Anual</span>
                                        </span>
                                    </div>

                                    <p
                                        v-if="day.notes"
                                        class="clinic-text-xs text-body-secondary mt-2 mb-0"
                                    >
                                        {{ day.notes }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Nota informativa de separación de módulos -->
                <div class="nwd-sheet-info rounded-3 p-3">
                    <div class="d-flex align-items-start gap-2">
                        <Info
                            :size="16"
                            class="text-primary flex-shrink-0 mt-1"
                            aria-hidden="true"
                        />
                        <div class="flex-grow-1">
                            <p class="clinic-text-xs text-body mb-2">
                                La creación, edición y eliminación de días no
                                laborables se administra en
                                <strong>Configuración y Seguridad → Calendario
                                de Días No Laborables</strong>.
                            </p>
                            <Link
                                v-if="canManageNonWorkingDays"
                                :href="nonWorkingDaysIndex().url"
                                class="btn btn-sm btn-outline-primary rounded-pill nwd-sheet-btn d-inline-flex align-items-center gap-1"
                            >
                                <span>Gestionar en Configuración</span>
                                <ExternalLink :size="12" aria-hidden="true" />
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>

<style>
.nwd-sheet-content {
    max-width: 36rem;
}
</style>

<style scoped>
.nwd-min-w-0 {
    min-width: 0;
}

.nwd-sheet-card {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
}

.nwd-sheet-item {
    background-color: transparent;
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.nwd-sheet-day-badge {
    width: 2rem;
    height: 2rem;
    background-color: rgba(var(--bs-danger-rgb), 0.12);
    color: var(--bs-danger);
}

.nwd-sheet-search-icon {
    position: absolute;
    left: 0.65rem;
    top: 50%;
    transform: translateY(-50%);
    pointer-events: none;
}

.nwd-sheet-search-input {
    padding-left: 2rem;
}

.nwd-sheet-input {
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
    color: var(--bs-body-color);
    transition:
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        box-shadow 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.nwd-sheet-input:focus-visible {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.nwd-sheet-empty {
    border: 1px dashed var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.nwd-sheet-info {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.nwd-sheet-btn {
    transition:
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        transform 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.nwd-sheet-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.nwd-sheet-btn:active {
    transform: scale(0.98);
}

@media (prefers-reduced-motion: reduce) {
    .nwd-sheet-input,
    .nwd-sheet-btn {
        transition: none;
    }

    .nwd-sheet-btn:active {
        transform: none;
    }
}
</style>
