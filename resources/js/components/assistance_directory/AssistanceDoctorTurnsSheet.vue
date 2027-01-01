<script setup lang="ts">
import {
    AlertCircle,
    CalendarOff,
    Clock,
    DoorOpen,
    Eye,
    FlaskConical,
    Hash,
    IdCard,
    MapPin,
    Phone,
    RefreshCw,
    RotateCcw,
    UserRound,
    Video,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    AssistanceDirectoryDoctor,
    AssistanceDirectoryTurnsPayload,
} from '@/types/assistance_directory';

type FilterTab = 'all' | 'patients' | 'empty';

const props = defineProps<{
    open: boolean;
    doctor: AssistanceDirectoryDoctor | null;
    payload: AssistanceDirectoryTurnsPayload | null;
    loading: boolean;
    error: string | null;
    selectedDate: string;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'refresh'): void;
}>();

const activeTab = ref<FilterTab>('all');

watch(
    () => [props.open, props.doctor?.id, props.selectedDate],
    () => {
        activeTab.value = 'all';
    },
);

const headerDisplayName = computed<string>(
    () => props.payload?.doctor.displayName ?? props.doctor?.displayName ?? '',
);

const headerInitials = computed<string>(
    () => props.payload?.doctor.initials ?? props.doctor?.initials ?? 'MD',
);

const headerPhotoUrl = computed<string | null>(
    () => props.payload?.doctor.photoUrl ?? props.doctor?.photoUrl ?? null,
);

const headerSpecialty = computed<string>(
    () =>
        props.payload?.doctor.specialtyName ??
        props.doctor?.specialtyName ??
        '',
);

const headerRooms = computed<string[]>(
    () =>
        props.payload?.doctor.consultingRooms ??
        props.doctor?.consultingRooms ??
        [],
);

const formattedDate = computed<string>(() => {
    const raw = props.payload?.date ?? props.selectedDate;

    if (!raw || !/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
        return raw;
    }

    const parsed = new Date(`${raw}T12:00:00`);

    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }

    const text = parsed.toLocaleDateString('es-VE', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

    return text.charAt(0).toUpperCase() + text.slice(1);
});

const summary = computed(() => {
    if (props.payload) {
        return props.payload.summary;
    }

    return {
        bookedCount: props.doctor?.bookedCount ?? 0,
        remainingCount: props.doctor?.remainingCount ?? 0,
        totalCapacity: props.doctor?.totalCapacity ?? 0,
        occupancyPercent: props.doctor?.occupancyPercent ?? 0,
    };
});

const patients = computed(() => props.payload?.patients ?? []);
const emptySlots = computed(() => props.payload?.emptySlots ?? []);

const showPatients = computed<boolean>(
    () => activeTab.value === 'all' || activeTab.value === 'patients',
);

const showEmptySlots = computed<boolean>(
    () => activeTab.value === 'all' || activeTab.value === 'empty',
);

const hasNoAgendaOrBookings = computed<boolean>(
    () =>
        props.payload !== null &&
        !props.payload.hasAgenda &&
        props.payload.patients.length === 0 &&
        props.payload.emptySlots.length === 0,
);

const progressStyle = computed<Record<string, string>>(() => ({
    width: `${Math.min(100, Math.max(0, summary.value.occupancyPercent))}%`,
}));

function statusToneClass(tone: string): string {
    switch (tone) {
        case 'warning':
            return 'is-warning';
        case 'info':
            return 'is-info';
        case 'success':
            return 'is-success';
        case 'danger':
            return 'is-danger';
        case 'secondary':
            return 'is-neutral';
        default:
            return 'is-primary';
    }
}

function modalityIcon(value: string) {
    if (value === 'video') {
        return Video;
    }

    if (value === 'laboratory') {
        return FlaskConical;
    }

    return MapPin;
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="right"
            class="turns-sheet clinic-glass-overlay d-flex flex-column p-0"
        >
            <div class="turns-sheet-header">
                <SheetHeader class="pe-5 text-start">
                    <div class="d-flex align-items-start gap-3">
                        <div class="turns-avatar flex-shrink-0">
                            <img
                                v-if="headerPhotoUrl"
                                :src="headerPhotoUrl"
                                :alt="headerDisplayName"
                                class="turns-avatar-img"
                            />
                            <span
                                v-else
                                class="turns-initials"
                                aria-hidden="true"
                            >
                                {{ headerInitials }}
                            </span>
                        </div>

                        <div class="min-w-0 flex-grow-1">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <span class="turns-readonly-badge clinic-text-xs">
                                    <Eye :size="12" aria-hidden="true" />
                                    <span>Solo consulta</span>
                                </span>
                                <span
                                    v-if="headerSpecialty"
                                    class="turns-specialty-badge clinic-text-xs"
                                >
                                    {{ headerSpecialty }}
                                </span>
                            </div>

                            <SheetTitle class="clinic-text-section fw-bold mb-1">
                                {{ headerDisplayName }}
                            </SheetTitle>

                            <SheetDescription class="clinic-text-sm text-body-secondary mb-0">
                                {{ formattedDate }}
                            </SheetDescription>

                            <div
                                v-if="headerRooms.length > 0"
                                class="d-flex align-items-center gap-1 clinic-text-xs text-body-secondary mt-1"
                            >
                                <DoorOpen :size="13" aria-hidden="true" />
                                <span>{{ headerRooms.join(', ') }}</span>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="btn btn-outline-secondary turns-refresh-btn flex-shrink-0"
                            :disabled="loading"
                            aria-label="Actualizar turnos"
                            title="Actualizar turnos del día"
                            @click="emit('refresh')"
                        >
                            <RefreshCw
                                :size="16"
                                :class="{ 'turns-spin': loading }"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                </SheetHeader>

                <!-- Resumen numérico -->
                <div class="turns-summary clinic-glass-subtle mt-3">
                    <div class="turns-summary-grid">
                        <div class="turns-summary-item">
                            <span class="turns-summary-value clinic-tabular text-primary">
                                {{ summary.bookedCount }}
                            </span>
                            <span class="clinic-text-xs text-body-secondary">
                                Pacientes citados
                            </span>
                        </div>
                        <div class="turns-summary-item">
                            <span class="turns-summary-value clinic-tabular text-success">
                                {{ summary.remainingCount }}
                            </span>
                            <span class="clinic-text-xs text-body-secondary">
                                Turnos vacíos
                            </span>
                        </div>
                        <div class="turns-summary-item">
                            <span class="turns-summary-value clinic-tabular text-body">
                                {{ summary.totalCapacity }}
                            </span>
                            <span class="clinic-text-xs text-body-secondary">
                                Total del día
                            </span>
                        </div>
                    </div>

                    <div
                        class="turns-progress mt-2"
                        role="progressbar"
                        :aria-valuenow="summary.occupancyPercent"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-label="Porcentaje de ocupación diaria"
                    >
                        <div
                            class="turns-progress-bar"
                            :class="
                                summary.totalCapacity > 0 &&
                                summary.remainingCount === 0
                                    ? 'is-full'
                                    : 'is-active'
                            "
                            :style="progressStyle"
                        />
                    </div>
                </div>

                <!-- Filtros rápidos -->
                <div
                    v-if="!loading && !error && !hasNoAgendaOrBookings"
                    class="turns-filter-chips mt-3"
                    role="tablist"
                    aria-label="Filtrar turnos del día"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'all'"
                        class="turns-chip clinic-text-xs clinic-tabular"
                        :class="{ 'is-active': activeTab === 'all' }"
                        @click="activeTab = 'all'"
                    >
                        Todos ({{ summary.totalCapacity }})
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'patients'"
                        class="turns-chip clinic-text-xs clinic-tabular"
                        :class="{ 'is-active': activeTab === 'patients' }"
                        @click="activeTab = 'patients'"
                    >
                        Citados ({{ patients.length }})
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'empty'"
                        class="turns-chip clinic-text-xs clinic-tabular"
                        :class="{ 'is-active': activeTab === 'empty' }"
                        @click="activeTab = 'empty'"
                    >
                        Vacíos ({{ emptySlots.length }})
                    </button>
                </div>
            </div>

            <div class="turns-sheet-body flex-grow-1" :aria-busy="loading">
                <Transition name="turns-fade" mode="out-in">
                    <!-- Carga -->
                    <div
                        v-if="loading"
                        key="loading"
                        class="d-flex flex-column gap-3"
                    >
                        <div
                            v-for="idx in 5"
                            :key="idx"
                            class="turns-skeleton-card"
                            aria-hidden="true"
                        >
                            <div class="d-flex justify-content-between gap-2 mb-2">
                                <span class="clinic-skeleton turns-sk-pill" />
                                <span class="clinic-skeleton turns-sk-badge" />
                            </div>
                            <span class="clinic-skeleton turns-sk-title mb-2" />
                            <span class="clinic-skeleton turns-sk-line" />
                        </div>
                    </div>

                    <!-- Error -->
                    <div
                        v-else-if="error"
                        key="error"
                        class="turns-state-box is-error"
                        role="alert"
                    >
                        <AlertCircle
                            :size="30"
                            class="text-danger mb-2"
                            aria-hidden="true"
                        />
                        <p class="clinic-text-base fw-semibold text-body mb-1">
                            No se pudieron cargar los turnos
                        </p>
                        <p class="clinic-text-sm text-body-secondary mb-3">
                            {{ error }}
                        </p>
                        <button
                            type="button"
                            class="btn btn-outline-danger clinic-text-sm d-inline-flex align-items-center gap-2"
                            @click="emit('refresh')"
                        >
                            <RotateCcw :size="15" aria-hidden="true" />
                            <span>Reintentar</span>
                        </button>
                    </div>

                    <!-- Sin agenda ni citas -->
                    <div
                        v-else-if="hasNoAgendaOrBookings"
                        key="no-agenda"
                        class="turns-state-box"
                    >
                        <CalendarOff
                            :size="34"
                            class="text-body-secondary mb-2"
                            aria-hidden="true"
                        />
                        <p class="clinic-text-base fw-semibold text-body mb-1">
                            Sin agenda para este día
                        </p>
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            {{
                                payload?.nonWorkingDayTitle
                                    ? `Día no laborable: ${payload.nonWorkingDayTitle}.`
                                    : 'Este médico no tiene horarios ni pacientes citados para la fecha seleccionada.'
                            }}
                        </p>
                    </div>

                    <!-- Lista de pacientes y tarjetas vacías -->
                    <div
                        v-else
                        key="content"
                        class="d-flex flex-column gap-4"
                    >
                        <!-- Sección de pacientes citados -->
                        <section v-if="showPatients" aria-label="Pacientes citados">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <h3 class="clinic-text-xs fw-bold text-uppercase text-body-secondary mb-0">
                                    Pacientes que han solicitado cita
                                </h3>
                                <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                    {{ patients.length }}
                                </span>
                            </div>

                            <div
                                v-if="patients.length === 0"
                                class="turns-inline-empty clinic-text-sm text-body-secondary"
                            >
                                Aún no hay pacientes citados para esta fecha.
                            </div>

                            <TransitionGroup
                                v-else
                                name="turns-list"
                                tag="div"
                                class="d-flex flex-column gap-2"
                            >
                                <article
                                    v-for="turn in patients"
                                    :key="`patient-${turn.id}`"
                                    class="turns-patient-card"
                                >
                                    <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                        <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                                            <span class="turns-num-badge clinic-text-xs clinic-tabular">
                                                <Hash :size="12" aria-hidden="true" />
                                                <span>{{ turn.turnNumber }}</span>
                                            </span>
                                            <span class="turns-time-chip clinic-text-xs clinic-tabular">
                                                <Clock :size="12" aria-hidden="true" />
                                                <span>{{ turn.appointmentTimeFormatted }}</span>
                                            </span>
                                            <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                                {{ turn.code }}
                                            </span>
                                        </div>

                                        <span
                                            class="turns-status-pill clinic-text-xs flex-shrink-0"
                                            :class="statusToneClass(turn.statusTone)"
                                        >
                                            {{ turn.statusLabel }}
                                        </span>
                                    </div>

                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <div class="turns-patient-icon flex-shrink-0">
                                            <UserRound :size="16" aria-hidden="true" />
                                        </div>
                                        <div class="min-w-0 flex-grow-1">
                                            <p class="clinic-text-base fw-semibold text-body mb-0 text-truncate">
                                                {{ turn.patientName }}
                                            </p>
                                            <div class="d-flex flex-wrap align-items-center column-gap-3 row-gap-1 clinic-text-xs text-body-secondary">
                                                <span
                                                    v-if="turn.patientDni"
                                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                                >
                                                    <IdCard :size="12" aria-hidden="true" />
                                                    {{ turn.patientDni }}
                                                </span>
                                                <span v-if="turn.patientAge">
                                                    {{ turn.patientAge }}
                                                </span>
                                                <span
                                                    v-if="turn.patientPhone"
                                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                                >
                                                    <Phone :size="12" aria-hidden="true" />
                                                    {{ turn.patientPhone }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="turns-meta-pill clinic-text-xs">
                                            <component
                                                :is="modalityIcon(turn.modality)"
                                                :size="12"
                                                aria-hidden="true"
                                            />
                                            <span>{{ turn.modalityLabel }}</span>
                                        </span>
                                        <span
                                            v-if="turn.consultingRoom"
                                            class="turns-meta-pill clinic-text-xs"
                                        >
                                            <DoorOpen :size="12" aria-hidden="true" />
                                            <span>{{ turn.consultingRoom }}</span>
                                        </span>
                                    </div>

                                    <p
                                        v-if="turn.consultationReason"
                                        class="turns-reason clinic-text-xs text-body-secondary mt-2 mb-0"
                                    >
                                        <strong class="fw-medium text-body">Motivo:</strong>
                                        {{ turn.consultationReason }}
                                    </p>
                                </article>
                            </TransitionGroup>
                        </section>

                        <!-- Sección de turnos vacíos restantes -->
                        <section v-if="showEmptySlots" aria-label="Turnos vacíos disponibles">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <h3 class="clinic-text-xs fw-bold text-uppercase text-body-secondary mb-0">
                                    Turnos vacíos para completar el día
                                </h3>
                                <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                    {{ emptySlots.length }}
                                </span>
                            </div>

                            <div
                                v-if="emptySlots.length === 0"
                                class="turns-inline-empty clinic-text-sm text-body-secondary"
                            >
                                No quedan turnos vacíos; la agenda del día está completa.
                            </div>

                            <TransitionGroup
                                v-else
                                name="turns-list"
                                tag="div"
                                class="turns-empty-grid"
                            >
                                <article
                                    v-for="slot in emptySlots"
                                    :key="slot.key"
                                    class="turns-empty-card"
                                >
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                        <span class="clinic-text-xs fw-semibold text-body-secondary clinic-tabular">
                                            Turno #{{ slot.turnNumber }}
                                        </span>
                                        <span class="turns-free-pill clinic-text-xs">
                                            Disponible
                                        </span>
                                    </div>

                                    <p class="clinic-text-sm fw-medium text-body mb-1">
                                        Cupo sin paciente asignado
                                    </p>

                                    <div class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs text-body-secondary">
                                        <span class="d-inline-flex align-items-center gap-1 clinic-tabular">
                                            <Clock :size="12" aria-hidden="true" />
                                            <span>{{ slot.timeRangeFormatted }}</span>
                                        </span>
                                        <span
                                            v-if="slot.consultingRoom"
                                            class="d-inline-flex align-items-center gap-1"
                                        >
                                            <DoorOpen :size="12" aria-hidden="true" />
                                            <span>{{ slot.consultingRoom }}</span>
                                        </span>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center gap-1 mt-2">
                                        <span class="turns-meta-pill clinic-text-xs">
                                            <component
                                                :is="modalityIcon(slot.modality)"
                                                :size="12"
                                                aria-hidden="true"
                                            />
                                            <span>{{ slot.modalityLabel }}</span>
                                        </span>
                                        <span class="turns-meta-pill clinic-text-xs">
                                            {{ slot.visibilityLabel }}
                                        </span>
                                    </div>
                                </article>
                            </TransitionGroup>
                        </section>
                    </div>
                </Transition>
            </div>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
:deep(.turns-sheet) {
    width: min(44rem, 100vw);
    max-width: 100vw;
    border-left: 1px solid var(--clinic-glass-surface-border);
}

.turns-sheet-header {
    padding: 1.25rem 1.25rem 1rem;
    border-bottom: 1px solid var(--bs-border-color-translucent);
    flex-shrink: 0;
}

.turns-sheet-body {
    padding: 1.25rem;
    overflow-y: auto;
    min-height: 0;
}

.turns-avatar {
    width: 3.5rem;
    height: 3.5rem;
    border-radius: 9999px;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    border: 2px solid rgba(var(--bs-body-bg-rgb), 0.9);
}

.turns-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center top;
}

.turns-initials {
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--bs-primary-text-emphasis);
}

.turns-readonly-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.16rem 0.55rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.turns-specialty-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.16rem 0.55rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.turns-refresh-btn {
    min-width: 2.75rem;
    min-height: 2.75rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--bs-border-radius-lg);
}

.turns-summary {
    padding: 0.85rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color-translucent);
}

.turns-summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.75rem;
    text-align: center;
}

.turns-summary-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.1rem;
}

.turns-summary-value {
    font-size: 1.3rem;
    font-weight: 700;
    line-height: 1.15;
}

.turns-progress {
    height: 0.45rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    overflow: hidden;
}

.turns-progress-bar {
    height: 100%;
    border-radius: 9999px;
    transition: width var(--clinic-duration-base) var(--clinic-ease-out);
}

.turns-progress-bar.is-active {
    background-color: var(--bs-primary);
}

.turns-progress-bar.is-full {
    background-color: var(--bs-warning);
}

.turns-filter-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.turns-chip {
    min-height: 2.25rem;
    padding: 0.35rem 0.8rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: transparent;
    color: var(--bs-body-color);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.turns-chip:hover {
    background-color: var(--bs-secondary-bg);
}

.turns-chip:active {
    transform: scale(0.98);
}

.turns-chip:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.turns-chip.is-active {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.turns-patient-card {
    padding: 0.95rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: color-mix(in srgb, var(--bs-body-bg) 82%, transparent);
    border: 1px solid var(--bs-border-color);
    transition: border-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.turns-patient-card:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.38);
}

.turns-patient-icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 9999px;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.turns-num-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.15rem;
    padding: 0.16rem 0.45rem;
    border-radius: var(--bs-border-radius-sm);
    font-weight: 700;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.turns-time-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    font-weight: 600;
    color: var(--bs-body-color);
}

.turns-status-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.18rem 0.55rem;
    border-radius: 9999px;
    font-weight: 600;
    border: 1px solid transparent;
}

.turns-status-pill.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.turns-status-pill.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.turns-status-pill.is-info {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
    border-color: var(--bs-info-border-subtle);
}

.turns-status-pill.is-success {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border-color: var(--bs-success-border-subtle);
}

.turns-status-pill.is-danger {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border-color: var(--bs-danger-border-subtle);
}

.turns-status-pill.is-neutral {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color);
}

.turns-meta-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.16rem 0.5rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color-translucent);
}

.turns-reason {
    padding-top: 0.5rem;
    border-top: 1px solid var(--bs-border-color-translucent);
    line-height: 1.4;
}

.turns-empty-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.65rem;
}

.turns-empty-card {
    padding: 0.85rem 0.95rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1.5px dashed var(--bs-border-color);
    background-color: color-mix(in srgb, var(--bs-secondary-bg) 45%, transparent);
    min-width: 0;
}

.turns-free-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.5rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
}

.turns-inline-empty {
    padding: 1rem;
    text-align: center;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-border-color);
    background-color: color-mix(in srgb, var(--bs-secondary-bg) 35%, transparent);
}

.turns-state-box {
    padding: 2.5rem 1.25rem;
    text-align: center;
    border-radius: var(--bs-border-radius-xl);
    border: 1px dashed var(--bs-border-color);
    background-color: color-mix(in srgb, var(--bs-secondary-bg) 40%, transparent);
}

.turns-state-box.is-error {
    border-color: var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
}

.turns-skeleton-card {
    padding: 0.95rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color-translucent);
    background-color: color-mix(in srgb, var(--bs-secondary-bg) 35%, transparent);
}

.turns-sk-pill {
    display: block;
    width: 6rem;
    height: 0.9rem;
    border-radius: 9999px;
}

.turns-sk-badge {
    display: block;
    width: 4.5rem;
    height: 1.1rem;
    border-radius: 9999px;
}

.turns-sk-title {
    display: block;
    width: 65%;
    height: 1.05rem;
    border-radius: var(--bs-border-radius-sm);
}

.turns-sk-line {
    display: block;
    width: 48%;
    height: 0.85rem;
    border-radius: var(--bs-border-radius-sm);
}

.turns-spin {
    animation: turns-spin 0.85s linear infinite;
}

@keyframes turns-spin {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}

.turns-fade-enter-active,
.turns-fade-leave-active {
    transition:
        opacity var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.turns-fade-enter-from,
.turns-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, 4px, 0);
}

.turns-list-move,
.turns-list-enter-active,
.turns-list-leave-active {
    transition:
        opacity var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.turns-list-enter-from,
.turns-list-leave-to {
    opacity: 0;
    transform: translate3d(0, 6px, 0);
}

@media (max-width: 575.98px) {
    .turns-empty-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (prefers-reduced-motion: reduce) {
    .turns-progress-bar,
    .turns-chip,
    .turns-patient-card,
    .turns-fade-enter-active,
    .turns-fade-leave-active,
    .turns-list-move,
    .turns-list-enter-active,
    .turns-list-leave-active {
        transition: none;
    }

    .turns-spin {
        animation: none;
    }
}
</style>
