<script setup lang="ts">
import {
    AlertTriangle,
    Cake,
    Calendar,
    CalendarSync,
    Check,
    CheckCircle2,
    FileText,
    History,
    IdCard,
    Mars,
    MoreVertical,
    Stethoscope,
    Venus,
    XCircle,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { AssistanceBookingItem } from '@/types/assistance_dashboard';

const props = withDefaults(
    defineProps<{
        booking: AssistanceBookingItem;
        tab: 'agenda' | 'online' | 'history';
        isBusy?: boolean;
        canViewAudit?: boolean;
    }>(),
    {
        isBusy: false,
        canViewAudit: false,
    },
);

const emit = defineEmits<{
    (e: 'arrive-and-assign', booking: AssistanceBookingItem): void;
    (e: 'confirm', booking: AssistanceBookingItem): void;
    (e: 'view-details', booking: AssistanceBookingItem): void;
    (e: 'view-audit', booking: AssistanceBookingItem): void;
    (e: 'reschedule', booking: AssistanceBookingItem): void;
    (e: 'cancel', booking: AssistanceBookingItem): void;
}>();

const patientImgFailed = ref(false);

watch(
    () => props.booking.patientPhotoUrl,
    () => {
        patientImgFailed.value = false;
    },
);

const showPatientPhoto = computed(
    () => Boolean(props.booking.patientPhotoUrl) && !patientImgFailed.value,
);

const hasAssignedTurn = computed(() => props.booking.arrivalOrder !== null);

const patientInitials = computed(() => {
    const parts = (props.booking.patientName ?? '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
});

const safeCompletion = computed(() =>
    Math.min(100, Math.max(0, Math.round(props.booking.profileCompletion ?? 0))),
);

const missingFields = computed(() => props.booking.missingFields ?? []);

const totalProfileFields = computed(() => props.booking.totalProfileFields ?? 13);

const completionToneClass = computed(() => {
    if (safeCompletion.value >= 80) {
        return 'is-complete';
    }

    if (safeCompletion.value >= 40) {
        return 'is-progress';
    }

    return 'is-low';
});

const completionCaption = computed(() => {
    if (safeCompletion.value >= 100 || missingFields.value.length === 0) {
        return 'Datos completos';
    }

    if (safeCompletion.value >= 40) {
        return 'Completar datos';
    }

    return 'Faltan datos';
});

const showRepresentativeLine = computed(() => {
    const missingDoc = props.booking.documentId === 'Sin documento';

    return Boolean(
        (props.booking.isMinor || missingDoc) &&
            props.booking.representativeName,
    );
});

const headerRightBadge = computed<{
    label: string;
    toneClass: string;
}>(() => {
    if (props.tab === 'online') {
        return {
            label: props.booking.doctorUnavailability
                ? 'Conflicto agenda'
                : 'Por confirmar',
            toneClass: props.booking.doctorUnavailability
                ? 'is-danger'
                : 'is-warning',
        };
    }

    if (props.tab === 'history') {
        if (props.booking.historyCategory === 'cancelled') {
            return { label: 'Cancelada', toneClass: 'is-danger' };
        }

        if (props.booking.historyCategory === 'rescheduled') {
            return { label: 'Reprogramada', toneClass: 'is-warning' };
        }

        return { label: 'Finalizada', toneClass: 'is-success' };
    }

    if (hasAssignedTurn.value) {
        return { label: 'En sala', toneClass: 'is-success' };
    }

    return { label: 'Pendiente', toneClass: 'is-neutral' };
});

const doctorSuffixLabel = computed(() => {
    if (props.tab === 'agenda') {
        return hasAssignedTurn.value ? 'Confirmada' : null;
    }

    return props.booking.appointmentDateFormatted ?? null;
});

const hasUnavailabilityAlert = computed(
    () => props.tab === 'online' && Boolean(props.booking.doctorUnavailability),
);

const canConfirmOnline = computed(
    () =>
        props.tab === 'online' &&
        props.booking.canConfirm &&
        !props.booking.doctorUnavailability,
);
</script>

<template>
    <article
        class="app-surface-card layered-card"
        :class="{
            'is-in-room': tab === 'agenda' && hasAssignedTurn,
            'is-conflict': hasUnavailabilityAlert,
            'is-busy': isBusy,
        }"
        :data-booking-id="booking.id"
    >
        <!-- Bloque 1: Cabecera -->
        <header class="layered-card-head">
            <div class="layered-card-head-left">
                <span
                    v-if="hasAssignedTurn"
                    class="layered-turn-badge is-assigned clinic-tabular"
                >
                    TURNO #{{ booking.arrivalOrder }}
                </span>
                <span
                    v-else-if="tab === 'online'"
                    class="layered-turn-badge is-online clinic-tabular"
                >
                    <Calendar :size="13" aria-hidden="true" />
                    <span>{{ booking.appointmentDateFormatted ?? 'Sin fecha' }}</span>
                </span>
                <span
                    v-else-if="tab === 'history'"
                    class="layered-turn-badge is-waiting"
                >
                    Sin turno
                </span>
                <span v-else class="layered-turn-badge is-waiting">
                    Por llegar
                </span>
            </div>

            <span
                class="layered-status-pill"
                :class="headerRightBadge.toneClass"
            >
                {{ headerRightBadge.label }}
            </span>
        </header>

        <!-- Bloque 2: Paciente -->
        <section class="layered-card-patient" aria-label="Datos del paciente">
            <div class="layered-patient-row">
                <div
                    class="layered-avatar"
                    :class="{ 'is-in-room': tab === 'agenda' && hasAssignedTurn }"
                >
                    <img
                        v-if="showPatientPhoto"
                        :src="booking.patientPhotoUrl!"
                        :alt="`Foto de ${booking.patientName}`"
                        class="layered-avatar-img"
                        loading="lazy"
                        decoding="async"
                        @error="patientImgFailed = true"
                    />
                    <span v-else class="layered-avatar-fallback" aria-hidden="true">
                        {{ patientInitials }}
                    </span>
                </div>

                <div class="layered-patient-info">
                    <h3 class="layered-patient-name clinic-text-title mb-0">
                        <span>{{ booking.patientName }}</span>
                        <span
                            v-if="booking.isMinor"
                            class="layered-minor-tag clinic-text-xs"
                        >
                            (Menor de edad)
                        </span>
                    </h3>

                    <div class="layered-meta-row clinic-text-xs">
                        <span class="layered-meta-item clinic-tabular">
                            <IdCard :size="13" aria-hidden="true" />
                            <span>{{ booking.documentId }}</span>
                        </span>

                        <span
                            v-if="booking.patientGenderLabel"
                            class="layered-meta-item"
                        >
                            <Venus
                                v-if="booking.patientGender === 'F'"
                                :size="13"
                                class="layered-gender-icon is-female"
                                aria-hidden="true"
                            />
                            <Mars
                                v-else
                                :size="13"
                                class="layered-gender-icon is-male"
                                aria-hidden="true"
                            />
                            <span>{{ booking.patientGenderLabel }}</span>
                        </span>

                        <span
                            v-if="booking.patientAgeLabel"
                            class="layered-meta-item clinic-tabular"
                        >
                            <Cake :size="13" aria-hidden="true" />
                            <span>{{ booking.patientAgeLabel }}</span>
                        </span>
                    </div>

                    <p
                        v-if="showRepresentativeLine"
                        class="layered-rep-line clinic-text-xs mb-0"
                    >
                        <strong>Rep:</strong>
                        {{ booking.representativeName }}
                        <span
                            v-if="booking.representativeDocument"
                            class="clinic-tabular"
                        >
                            · {{ booking.representativeDocument }}
                        </span>
                    </p>
                </div>
            </div>

            <!-- Barra de completitud de datos (13 campos) -->
            <div class="layered-completion">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button
                            type="button"
                            class="layered-completion-trigger"
                            :aria-label="`Datos del perfil de ${booking.patientName} completados al ${safeCompletion}%. ${missingFields.length > 0 ? `Faltan ${missingFields.length} de ${totalProfileFields} campos` : 'Todos los datos completos'}`"
                        >
                            <div class="layered-completion-bar-row">
                                <div
                                    class="layered-completion-track"
                                    role="progressbar"
                                    :aria-valuenow="safeCompletion"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="`Progreso de datos de ${booking.patientName}`"
                                >
                                    <div
                                        class="layered-completion-fill"
                                        :class="completionToneClass"
                                        :style="{
                                            transform: `scaleX(${safeCompletion / 100})`,
                                        }"
                                    />
                                </div>
                                <span
                                    class="layered-completion-pct clinic-text-xs clinic-tabular"
                                    :class="completionToneClass"
                                >
                                    {{ safeCompletion }}%
                                </span>
                            </div>
                            <span
                                class="layered-completion-caption clinic-text-xs"
                                :class="completionToneClass"
                            >
                                {{ completionCaption }}
                            </span>
                        </button>
                    </TooltipTrigger>
                    <TooltipContent
                        side="top"
                        :side-offset="6"
                        class="layered-completion-tooltip"
                    >
                        <p class="layered-tooltip-head mb-0">
                            {{ safeCompletion }}% completado ({{ missingFields.length }}
                            de {{ totalProfileFields }} pendientes)
                        </p>
                        <template v-if="missingFields.length > 0">
                            <p class="layered-tooltip-label mb-0">
                                Campos faltantes:
                            </p>
                            <p class="layered-tooltip-list mb-0">
                                {{ missingFields.join(', ') }}
                            </p>
                        </template>
                        <p v-else class="layered-tooltip-complete mb-0">
                            <CheckCircle2 :size="13" aria-hidden="true" />
                            <span>Perfil completo</span>
                        </p>
                    </TooltipContent>
                </Tooltip>
            </div>
        </section>

        <!-- Bloque 3: Médico y alertas -->
        <section class="layered-card-doctor" aria-label="Médico y especialidad">
            <div class="layered-doctor-line clinic-text-xs">
                <Stethoscope
                    :size="14"
                    class="layered-doctor-icon"
                    aria-hidden="true"
                />
                <span class="layered-doctor-text">
                    <strong>{{ booking.doctorName }}</strong>
                    <span class="layered-doctor-spec">
                        ({{ booking.specialtyName }})
                    </span>
                    <span
                        v-if="doctorSuffixLabel"
                        class="layered-doctor-state"
                        :class="{ 'is-confirmed': tab === 'agenda' && hasAssignedTurn }"
                    >
                        · {{ doctorSuffixLabel }}
                    </span>
                </span>
            </div>

            <div
                v-if="tab === 'history' && booking.historyEventDateFormatted"
                class="layered-history-meta clinic-text-xs clinic-tabular"
            >
                <span>{{ booking.historyEventLabel }}: {{ booking.historyEventDateFormatted }}</span>
            </div>

            <Transition name="layered-fade">
                <div
                    v-if="hasUnavailabilityAlert"
                    role="alert"
                    class="layered-conflict-alert clinic-text-xs"
                >
                    <AlertTriangle
                        :size="15"
                        class="layered-conflict-icon"
                        aria-hidden="true"
                    />
                    <div class="layered-conflict-copy">
                        <strong>Médico no disponible:</strong>
                        {{ booking.doctorUnavailability?.title }}
                        <span v-if="booking.doctorUnavailability?.typeLabel">
                            ({{ booking.doctorUnavailability.typeLabel }})
                        </span>
                    </div>
                </div>
            </Transition>
        </section>

        <!-- Bloque 4: Pie de tarjeta (separación estricta de roles) -->
        <footer class="layered-card-footer">
            <!-- Agenda: paciente por llegar -->
            <template v-if="tab === 'agenda' && !hasAssignedTurn">
                <button
                    type="button"
                    class="layered-btn layered-btn--primary w-100"
                    :disabled="isBusy || !booking.canAssignArrivalOrder"
                    @click="emit('arrive-and-assign', booking)"
                >
                    <Check :size="16" aria-hidden="true" />
                    <span>Marcar Llegada y Asignar Turno</span>
                </button>
            </template>

            <!-- Agenda: paciente ya con turno en sala -->
            <template v-else-if="tab === 'agenda' && hasAssignedTurn">
                <button
                    type="button"
                    class="layered-btn layered-btn--outline layered-btn--grow"
                    :disabled="isBusy"
                    @click="emit('view-details', booking)"
                >
                    <FileText :size="15" aria-hidden="true" />
                    <span>Ver Ficha</span>
                </button>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="layered-btn layered-btn--icon"
                            :disabled="isBusy"
                            :aria-label="`Acciones para ${booking.patientName}`"
                        >
                            <MoreVertical :size="16" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" :side-offset="6">
                        <DropdownMenuItem
                            :disabled="!booking.canReschedule"
                            @select="emit('reschedule', booking)"
                        >
                            <CalendarSync :size="15" aria-hidden="true" />
                            <span>Reprogramar</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            variant="destructive"
                            :disabled="!booking.canCancel"
                            @select="emit('cancel', booking)"
                        >
                            <XCircle :size="15" aria-hidden="true" />
                            <span>Cancelar</span>
                        </DropdownMenuItem>
                        <template v-if="canViewAudit">
                            <DropdownMenuSeparator />
                            <DropdownMenuItem @select="emit('view-audit', booking)">
                                <History :size="15" aria-hidden="true" />
                                <span>Ver Auditoría</span>
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>

            <!-- Por Confirmar Online -->
            <template v-else-if="tab === 'online'">
                <button
                    v-if="hasUnavailabilityAlert"
                    type="button"
                    class="layered-btn layered-btn--outline"
                    disabled
                    aria-disabled="true"
                >
                    <Check :size="15" aria-hidden="true" />
                    <span>Confirmar</span>
                </button>
                <button
                    v-else
                    type="button"
                    class="layered-btn layered-btn--primary layered-btn--grow"
                    :disabled="isBusy || !canConfirmOnline"
                    @click="emit('confirm', booking)"
                >
                    <Check :size="15" aria-hidden="true" />
                    <span>Confirmar</span>
                </button>

                <button
                    v-if="hasUnavailabilityAlert"
                    type="button"
                    class="layered-btn layered-btn--primary layered-btn--grow"
                    :disabled="isBusy || !booking.canReschedule"
                    @click="emit('reschedule', booking)"
                >
                    <CalendarSync :size="15" aria-hidden="true" />
                    <span>Reprogramar</span>
                </button>
                <button
                    v-else
                    type="button"
                    class="layered-btn layered-btn--outline"
                    :disabled="isBusy"
                    @click="emit('view-details', booking)"
                >
                    <span>Ver Ficha</span>
                </button>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="layered-btn layered-btn--icon"
                            :disabled="isBusy"
                            :aria-label="`Más acciones para ${booking.patientName}`"
                        >
                            <MoreVertical :size="16" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" :side-offset="6">
                        <DropdownMenuItem
                            v-if="hasUnavailabilityAlert"
                            @select="emit('view-details', booking)"
                        >
                            <FileText :size="15" aria-hidden="true" />
                            <span>Ver Ficha</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="!hasUnavailabilityAlert"
                            :disabled="!booking.canReschedule"
                            @select="emit('reschedule', booking)"
                        >
                            <CalendarSync :size="15" aria-hidden="true" />
                            <span>Reprogramar</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            variant="destructive"
                            :disabled="!booking.canCancel"
                            @select="emit('cancel', booking)"
                        >
                            <XCircle :size="15" aria-hidden="true" />
                            <span>Cancelar</span>
                        </DropdownMenuItem>
                        <template v-if="canViewAudit">
                            <DropdownMenuSeparator />
                            <DropdownMenuItem @select="emit('view-audit', booking)">
                                <History :size="15" aria-hidden="true" />
                                <span>Ver Auditoría</span>
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>

            <!-- Historial y Cambios -->
            <template v-else>
                <button
                    type="button"
                    class="layered-btn layered-btn--outline layered-btn--grow"
                    @click="emit('view-details', booking)"
                >
                    <FileText :size="15" aria-hidden="true" />
                    <span>Ver Ficha</span>
                </button>
                <button
                    v-if="canViewAudit"
                    type="button"
                    class="layered-btn layered-btn--icon"
                    aria-label="Ver auditoría de la cita"
                    @click="emit('view-audit', booking)"
                >
                    <History :size="16" aria-hidden="true" />
                </button>
            </template>
        </footer>
    </article>
</template>

<style scoped>
.layered-card {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    height: 100%;
    min-width: 0;
    padding: 1.05rem 1.125rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
    box-shadow: var(--clinic-shadow-xs);
    transition:
        border-color 220ms var(--clinic-ease-smooth),
        box-shadow 220ms var(--clinic-ease-smooth),
        transform 220ms var(--clinic-ease-out);
}

.layered-card:hover {
    border-color: var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-sm);
    transform: translate3d(0, -1px, 0);
}

.layered-card:focus-within {
    border-color: var(--bs-primary-border-subtle);
}

.layered-card.is-conflict {
    border: 2px dashed var(--bs-danger-border-subtle);
}

.layered-card.is-busy {
    opacity: 0.72;
}

.layered-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    min-width: 0;
}

.layered-card-head-left {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    min-width: 0;
}

.layered-turn-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.25rem 0.7rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    letter-spacing: 0.02em;
    line-height: 1.25;
}

.layered-turn-badge.is-assigned {
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.layered-turn-badge.is-waiting {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.layered-turn-badge.is-online {
    border: 1px solid var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.layered-status-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.22rem 0.65rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    line-height: 1.2;
    border: 1px solid var(--bs-border-color);
    white-space: nowrap;
}

.layered-status-pill.is-success {
    border-color: var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.layered-status-pill.is-warning {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.layered-status-pill.is-danger {
    border-color: var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.layered-status-pill.is-neutral {
    border-color: var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
}

.layered-card-patient {
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
    min-width: 0;
}

.layered-patient-row {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    min-width: 0;
}

.layered-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    flex-shrink: 0;
    overflow: hidden;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    font-weight: 700;
}

.layered-avatar.is-in-room {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.layered-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.layered-avatar-fallback {
    font-size: var(--clinic-text-sm);
    line-height: 1;
}

.layered-patient-info {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
    flex: 1 1 0%;
}

.layered-patient-name {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.35rem;
    font-weight: 700;
    line-height: 1.25;
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.layered-minor-tag {
    font-weight: 500;
    color: var(--bs-secondary-color);
}

.layered-meta-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem 0.75rem;
    color: var(--bs-secondary-color);
}

.layered-meta-item {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    min-width: 0;
}

.layered-gender-icon.is-female {
    color: var(--bs-danger-text-emphasis);
}

.layered-gender-icon.is-male {
    color: var(--bs-info-text-emphasis);
}

.layered-rep-line {
    color: var(--bs-secondary-color);
    overflow-wrap: anywhere;
}

.layered-completion {
    display: flex;
    min-width: 0;
}

.layered-completion-trigger {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    width: 100%;
    padding: 0.2rem 0.25rem;
    border: 0;
    border-radius: var(--bs-border-radius);
    background: transparent;
    text-align: left;
    cursor: pointer;
    transition: background-color 180ms var(--clinic-ease-smooth);
}

.layered-completion-trigger:hover {
    background-color: var(--bs-tertiary-bg);
}

.layered-completion-trigger:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.layered-completion-trigger:active {
    transform: scale(0.99);
}

.layered-completion-bar-row {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    width: 100%;
}

.layered-completion-track {
    position: relative;
    flex: 1 1 0%;
    height: 0.45rem;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
}

.layered-completion-fill {
    width: 100%;
    height: 100%;
    border-radius: 9999px;
    transform-origin: left center;
    transition: transform 280ms var(--clinic-ease-out);
}

.layered-completion-fill.is-complete {
    background-color: var(--bs-primary);
}

.layered-completion-fill.is-progress {
    background-color: var(--bs-warning);
}

.layered-completion-fill.is-low {
    background-color: var(--bs-danger);
}

.layered-completion-pct {
    flex-shrink: 0;
    font-weight: 700;
}

.layered-completion-pct.is-complete,
.layered-completion-caption.is-complete {
    color: var(--bs-primary-text-emphasis);
}

.layered-completion-pct.is-progress,
.layered-completion-caption.is-progress {
    color: var(--bs-warning-text-emphasis);
}

.layered-completion-pct.is-low,
.layered-completion-caption.is-low {
    color: var(--bs-danger-text-emphasis);
}

.layered-completion-caption {
    font-weight: 500;
    line-height: 1.2;
}

.layered-completion-tooltip {
    max-width: 19rem;
}

.layered-tooltip-head {
    font-weight: 700;
}

.layered-tooltip-label {
    margin-top: 0.25rem;
    opacity: 0.85;
}

.layered-tooltip-list {
    margin-top: 0.1rem;
    line-height: 1.35;
}

.layered-tooltip-complete {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    margin-top: 0.2rem;
}

.layered-card-doctor {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    min-width: 0;
    padding-top: 0.65rem;
    border-top: 1px solid var(--bs-border-color);
}

.layered-doctor-line {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    min-width: 0;
    color: var(--bs-body-color);
}

.layered-doctor-icon {
    flex-shrink: 0;
    color: var(--bs-secondary-color);
}

.layered-doctor-text {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.layered-doctor-spec {
    color: var(--bs-secondary-color);
}

.layered-doctor-state {
    color: var(--bs-secondary-color);
}

.layered-doctor-state.is-confirmed {
    color: var(--bs-success-text-emphasis);
    font-weight: 600;
}

.layered-history-meta {
    color: var(--bs-secondary-color);
}

.layered-conflict-alert {
    display: flex;
    align-items: flex-start;
    gap: 0.45rem;
    padding: 0.5rem 0.65rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.layered-conflict-icon {
    flex-shrink: 0;
    margin-top: 0.1rem;
}

.layered-conflict-copy {
    min-width: 0;
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.layered-card-footer {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-top: auto;
    padding-top: 0.25rem;
}

.layered-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    min-height: 2.75rem;
    padding: 0.45rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    border: 1px solid transparent;
    transition:
        background-color 180ms var(--clinic-ease-smooth),
        border-color 180ms var(--clinic-ease-smooth),
        color 180ms var(--clinic-ease-smooth),
        transform 150ms var(--clinic-ease-out);
}

.layered-btn--grow {
    flex: 1 1 0%;
}

.layered-btn--icon {
    min-width: 2.75rem;
    padding: 0;
    border-color: var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-body-color);
}

.layered-btn--icon:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.layered-btn--primary {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--bs-white);
}

.layered-btn--primary:hover:not(:disabled) {
    filter: brightness(0.95);
    transform: translate3d(0, -1px, 0);
}

.layered-btn--outline {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
}

.layered-btn--outline:hover:not(:disabled) {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.layered-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.layered-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.layered-btn:disabled {
    border-color: var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    transform: none;
}

.layered-fade-enter-active,
.layered-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-smooth),
        transform 180ms var(--clinic-ease-out);
}

.layered-fade-enter-from,
.layered-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@supports not (backdrop-filter: blur(1px)) {
    .layered-card {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .layered-card {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-motion: reduce) {
    .layered-card,
    .layered-btn,
    .layered-completion-trigger,
    .layered-completion-fill,
    .layered-fade-enter-active,
    .layered-fade-leave-active {
        transition: none !important;
        animation: none !important;
    }

    .layered-card:hover,
    .layered-btn:hover:not(:disabled),
    .layered-btn:active:not(:disabled),
    .layered-completion-trigger:active {
        transform: none;
    }
}
</style>
