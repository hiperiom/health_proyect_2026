<script setup lang="ts">
import {
    Cake,
    Calendar,
    Check,
    CheckCircle2,
    ClipboardCheck,
    Clock,
    FileText,
    FlaskConical,
    History,
    IdCard,
    Mars,
    MoreVertical,
    Stethoscope,
    Venus,
    Video,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type {
    DoctorAssignableStatus,
    DoctorBookingItem,
    DoctorTabKey,
} from '@/types/doctor_dashboard';

const props = withDefaults(
    defineProps<{
        booking: DoctorBookingItem;
        tab: DoctorTabKey;
        isBusy?: boolean;
        canViewAudit?: boolean;
    }>(),
    {
        isBusy: false,
        canViewAudit: false,
    },
);

const emit = defineEmits<{
    (e: 'open-video', booking: DoctorBookingItem): void;
    (e: 'open-consultation', booking: DoctorBookingItem): void;
    (
        e: 'assign-status',
        booking: DoctorBookingItem,
        status: DoctorAssignableStatus,
    ): void;
    (e: 'view-details', booking: DoctorBookingItem): void;
    (e: 'view-audit', booking: DoctorBookingItem): void;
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

const statusToneClass = computed(() => {
    switch (props.booking.statusBadge?.tone) {
        case 'success':
            return 'is-success';
        case 'primary':
            return 'is-primary';
        case 'warning':
            return 'is-warning';
        case 'danger':
            return 'is-danger';
        default:
            return 'is-neutral';
    }
});

const modalityClass = computed(() => {
    if (props.booking.isVideo) {
        return 'is-video';
    }

    if (props.booking.modality === 'laboratory') {
        return 'is-lab';
    }

    return 'is-in-person';
});

const showRepresentativeLine = computed(() =>
    Boolean(
        (props.booking.isMinor || props.booking.documentId === 'Sin documento') &&
            props.booking.representativeName,
    ),
);

const isInConsultation = computed(
    () => props.booking.status === 'in_consultation',
);

const isTerminal = computed(() =>
    ['completed', 'cancelled', 'no_show', 'expired'].includes(
        props.booking.status,
    ),
);

const primaryConsultationLabel = computed(() => {
    if (props.booking.isVideo) {
        return isInConsultation.value
            ? 'Volver a Videollamada'
            : 'Abrir Videollamada';
    }

    return isInConsultation.value ? 'Continuar Consulta' : 'Iniciar Consulta';
});
</script>

<template>
    <article
        class="app-surface-card doctor-card"
        :class="{
            'is-in-consultation': isInConsultation,
            'is-video': booking.isVideo,
            'is-busy': isBusy,
        }"
    >
        <!-- Cabecera: Modalidad + Turno/Hora + Estatus -->
        <header class="doctor-card-head">
            <div class="doctor-card-head-left">
                <span
                    class="doctor-modality-pill clinic-text-xs"
                    :class="modalityClass"
                >
                    <Video v-if="booking.isVideo" :size="13" aria-hidden="true" />
                    <FlaskConical
                        v-else-if="booking.modality === 'laboratory'"
                        :size="13"
                        aria-hidden="true"
                    />
                    <Stethoscope v-else :size="13" aria-hidden="true" />
                    <span>{{ booking.modalityLabel }}</span>
                </span>

                <span
                    v-if="booking.arrivalOrder !== null"
                    class="doctor-turn-pill clinic-text-xs clinic-tabular"
                >
                    TURNO #{{ booking.arrivalOrder }}
                </span>
                <span
                    v-else-if="booking.isFuture && booking.appointmentDateFormatted"
                    class="doctor-turn-pill is-date clinic-text-xs clinic-tabular"
                >
                    <Calendar :size="12" aria-hidden="true" />
                    <span>{{ booking.appointmentDateFormatted }}</span>
                </span>
                <span
                    v-else
                    class="doctor-turn-pill is-time clinic-text-xs clinic-tabular"
                >
                    <Clock :size="12" aria-hidden="true" />
                    <span>{{ booking.formattedTime }}</span>
                </span>
            </div>

            <div class="doctor-card-head-right">
                <span
                    class="doctor-status-pill clinic-text-xs"
                    :class="statusToneClass"
                >
                    {{ booking.statusBadge?.label || booking.statusLabel }}
                </span>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="doctor-card-menu-btn"
                            :disabled="isBusy"
                            :aria-label="`Más opciones para ${booking.patientName}`"
                        >
                            <MoreVertical :size="16" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" :side-offset="6">
                        <DropdownMenuItem
                            @select="emit('view-details', booking)"
                        >
                            <FileText :size="15" aria-hidden="true" />
                            <span>Ver detalles</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="canViewAudit"
                            @select="emit('view-audit', booking)"
                        >
                            <History :size="15" aria-hidden="true" />
                            <span>Ver auditoría</span>
                        </DropdownMenuItem>

                        <template v-if="!isTerminal">
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                v-if="booking.canOpenVideoRoom"
                                @select="emit('open-video', booking)"
                            >
                                <Video :size="15" aria-hidden="true" />
                                <span>Abrir videollamada</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="booking.canOpenConsultation"
                                @select="emit('open-consultation', booking)"
                            >
                                <Stethoscope :size="15" aria-hidden="true" />
                                <span>Abrir consulta médica</span>
                            </DropdownMenuItem>

                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                v-if="booking.canAssignConfirmed"
                                @select="
                                    emit('assign-status', booking, 'confirmed')
                                "
                            >
                                <Check :size="15" aria-hidden="true" />
                                <span>Marcar Confirmada</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="booking.canAssignPreconsultation"
                                @select="
                                    emit(
                                        'assign-status',
                                        booking,
                                        'preconsultation',
                                    )
                                "
                            >
                                <ClipboardCheck :size="15" aria-hidden="true" />
                                <span>Pasar a Preconsulta</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="booking.canAssignInConsultation"
                                @select="
                                    emit(
                                        'assign-status',
                                        booking,
                                        'in_consultation',
                                    )
                                "
                            >
                                <Stethoscope :size="15" aria-hidden="true" />
                                <span>Pasar a Consulta</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="booking.canComplete"
                                @select="
                                    emit('assign-status', booking, 'completed')
                                "
                            >
                                <CheckCircle2 :size="15" aria-hidden="true" />
                                <span>Finalizar consulta</span>
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>

        <!-- Cuerpo: Paciente + Meta clínica -->
        <div class="doctor-card-body">
            <div class="doctor-patient-row">
                <div class="doctor-patient-avatar" aria-hidden="true">
                    <img
                        v-if="showPatientPhoto"
                        :src="booking.patientPhotoUrl || ''"
                        :alt="booking.patientName"
                        class="doctor-patient-avatar-img"
                        @error="patientImgFailed = true"
                    />
                    <span v-else class="doctor-patient-initials">
                        {{ patientInitials }}
                    </span>
                </div>

                <div class="doctor-patient-info">
                    <h3 class="doctor-patient-name clinic-text-title mb-0">
                        {{ booking.patientName }}
                    </h3>

                    <div class="doctor-patient-meta clinic-text-xs">
                        <span class="doctor-meta-chip clinic-tabular">
                            <IdCard :size="13" aria-hidden="true" />
                            <span>{{ booking.documentId }}</span>
                        </span>
                        <span
                            v-if="booking.patientAgeLabel"
                            class="doctor-meta-chip clinic-tabular"
                        >
                            <Cake :size="13" aria-hidden="true" />
                            <span>{{ booking.patientAgeLabel }}</span>
                        </span>
                        <span
                            v-if="booking.patientGenderLabel"
                            class="doctor-meta-chip"
                        >
                            <Venus
                                v-if="booking.patientGender === 'F'"
                                :size="13"
                                aria-hidden="true"
                            />
                            <Mars
                                v-else-if="booking.patientGender === 'M'"
                                :size="13"
                                aria-hidden="true"
                            />
                            <span>{{ booking.patientGenderLabel }}</span>
                        </span>
                    </div>

                    <p
                        v-if="showRepresentativeLine"
                        class="doctor-rep-line clinic-text-xs mb-0"
                    >
                        Rep.: {{ booking.representativeName }}
                        <span
                            v-if="booking.representativeDocument"
                            class="clinic-tabular"
                        >
                            ({{ booking.representativeDocument }})
                        </span>
                    </p>
                </div>
            </div>

            <div class="doctor-card-clinical">
                <div class="doctor-clinical-row clinic-text-xs">
                    <span class="doctor-clinical-spec">
                        {{ booking.specialtyName }}
                    </span>
                    <span class="doctor-clinical-sep" aria-hidden="true">·</span>
                    <span class="doctor-clinical-room">
                        {{ booking.roomLabel }}
                    </span>
                    <template v-if="booking.arrivalOrder !== null">
                        <span class="doctor-clinical-sep" aria-hidden="true">
                            ·
                        </span>
                        <span class="clinic-tabular">
                            {{ booking.formattedTime }}
                        </span>
                    </template>
                </div>

                <p
                    v-if="booking.consultationReason"
                    class="doctor-reason clinic-text-xs mb-0"
                >
                    {{ booking.consultationReason }}
                </p>

                <p
                    v-if="tab === 'history' && booking.historyEventDateFormatted"
                    class="doctor-history-meta clinic-text-xs clinic-tabular mb-0"
                >
                    {{ booking.historyEventLabel || booking.statusLabel }} ·
                    {{ booking.historyEventDateFormatted }}
                </p>
            </div>
        </div>

        <!-- Pie de acciones según pestaña -->
        <footer class="doctor-card-footer">
            <!-- Pestaña 1: Foco Consulta / Listos / Videollamadas -->
            <template v-if="tab === 'consultation'">
                <div class="doctor-footer-actions">
                    <button
                        v-if="booking.isVideo"
                        type="button"
                        class="doctor-action-btn is-video-primary"
                        :disabled="isBusy || !booking.canOpenVideoRoom"
                        @click="emit('open-video', booking)"
                    >
                        <Video :size="15" aria-hidden="true" />
                        <span>{{ primaryConsultationLabel }}</span>
                    </button>
                    <button
                        v-else
                        type="button"
                        class="doctor-action-btn is-primary"
                        :disabled="isBusy || !booking.canOpenConsultation"
                        @click="emit('open-consultation', booking)"
                    >
                        <Stethoscope :size="15" aria-hidden="true" />
                        <span>{{ primaryConsultationLabel }}</span>
                    </button>

                    <button
                        v-if="booking.canComplete"
                        type="button"
                        class="doctor-action-btn is-outline"
                        :disabled="isBusy"
                        @click="emit('assign-status', booking, 'completed')"
                    >
                        <CheckCircle2 :size="15" aria-hidden="true" />
                        <span>Finalizar</span>
                    </button>
                </div>
            </template>

            <!-- Pestaña 2: Gestión de Citas (segundo nivel) -->
            <template v-else-if="tab === 'management'">
                <div class="doctor-status-assign-group">
                    <span class="doctor-assign-label clinic-text-xs">
                        Asignar estatus:
                    </span>
                    <div
                        class="doctor-assign-buttons"
                        role="group"
                        :aria-label="`Asignar estatus para ${booking.patientName}`"
                    >
                        <button
                            type="button"
                            class="doctor-chip-btn"
                            :class="{
                                'is-current': booking.status === 'confirmed',
                            }"
                            :disabled="isBusy || !booking.canAssignConfirmed"
                            @click="emit('assign-status', booking, 'confirmed')"
                        >
                            Confirmada
                        </button>
                        <button
                            type="button"
                            class="doctor-chip-btn is-warning-chip"
                            :class="{
                                'is-current':
                                    booking.status === 'preconsultation',
                            }"
                            :disabled="
                                isBusy || !booking.canAssignPreconsultation
                            "
                            @click="
                                emit(
                                    'assign-status',
                                    booking,
                                    'preconsultation',
                                )
                            "
                        >
                            Preconsulta
                        </button>
                        <button
                            type="button"
                            class="doctor-chip-btn is-primary-chip"
                            :class="{
                                'is-current':
                                    booking.status === 'in_consultation',
                            }"
                            :disabled="
                                isBusy || !booking.canAssignInConsultation
                            "
                            @click="
                                emit(
                                    'assign-status',
                                    booking,
                                    'in_consultation',
                                )
                            "
                        >
                            Consulta
                        </button>
                    </div>
                </div>

                <div
                    v-if="booking.canOpenVideoRoom"
                    class="doctor-footer-actions mt-2"
                >
                    <button
                        type="button"
                        class="doctor-action-btn is-video-outline"
                        :disabled="isBusy"
                        @click="emit('open-video', booking)"
                    >
                        <Video :size="15" aria-hidden="true" />
                        <span>Abrir Videollamada</span>
                    </button>
                </div>
            </template>

            <!-- Pestaña 3: Historial -->
            <template v-else>
                <div class="doctor-footer-actions">
                    <button
                        type="button"
                        class="doctor-action-btn is-outline"
                        @click="emit('view-details', booking)"
                    >
                        <FileText :size="15" aria-hidden="true" />
                        <span>Ver detalles</span>
                    </button>
                </div>
            </template>
        </footer>
    </article>
</template>

<style scoped>
.doctor-card {
    display: flex;
    flex-direction: column;
    height: 100%;
    padding: 1rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
    gap: 0.85rem;
    transition:
        border-color 180ms var(--clinic-ease-smooth),
        box-shadow 180ms var(--clinic-ease-smooth),
        transform 180ms var(--clinic-ease-out);
}

.doctor-card:hover {
    border-color: var(--bs-primary-border-subtle);
    transform: translate3d(0, -1px, 0);
}

.doctor-card.is-in-consultation {
    border-color: var(--bs-success-border-subtle);
    box-shadow: inset 0 2px 0 var(--bs-success);
}

.doctor-card.is-video:not(.is-in-consultation) {
    border-color: var(--bs-info-border-subtle);
}

.doctor-card.is-busy {
    opacity: 0.72;
    pointer-events: none;
}

.doctor-card-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.5rem;
}

.doctor-card-head-left {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
    min-width: 0;
}

.doctor-card-head-right {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    flex-shrink: 0;
}

.doctor-modality-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.2rem 0.55rem;
    border-radius: 9999px;
    font-weight: 700;
    border: 1px solid transparent;
}

.doctor-modality-pill.is-video {
    background-color: var(--bs-info-bg-subtle);
    border-color: var(--bs-info-border-subtle);
    color: var(--bs-info-text-emphasis);
}

.doctor-modality-pill.is-in-person {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-modality-pill.is-lab {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-emphasis-color);
}

.doctor-turn-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.2rem 0.55rem;
    border-radius: 9999px;
    font-weight: 700;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-turn-pill.is-time,
.doctor-turn-pill.is-date {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
    font-weight: 600;
}

.doctor-status-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.55rem;
    border-radius: 9999px;
    font-weight: 700;
    border: 1px solid transparent;
    white-space: nowrap;
}

.doctor-status-pill.is-success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.doctor-status-pill.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-status-pill.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doctor-status-pill.is-danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.doctor-status-pill.is-neutral {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.doctor-card-menu-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.25rem;
    min-height: 2.25rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid transparent;
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        background-color 150ms var(--clinic-ease-smooth),
        color 150ms var(--clinic-ease-smooth);
}

.doctor-card-menu-btn:hover:not(:disabled) {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-emphasis-color);
}

.doctor-card-menu-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctor-card-body {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    flex: 1 1 auto;
    min-width: 0;
}

.doctor-patient-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}

.doctor-patient-avatar {
    width: 3rem;
    height: 3rem;
    border-radius: 9999px;
    overflow: hidden;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 700;
}

.doctor-patient-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.doctor-patient-initials {
    font-size: var(--clinic-text-sm);
    font-weight: 700;
}

.doctor-patient-info {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
    flex: 1 1 auto;
}

.doctor-patient-name {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.doctor-patient-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem 0.6rem;
    color: var(--bs-secondary-color);
}

.doctor-meta-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.doctor-rep-line {
    color: var(--bs-secondary-color);
}

.doctor-card-clinical {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    padding: 0.65rem 0.75rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color-translucent);
    background-color: var(--bs-tertiary-bg);
}

.doctor-clinical-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.3rem;
    color: var(--bs-body-color);
}

.doctor-clinical-spec {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doctor-clinical-sep {
    color: var(--bs-secondary-color);
}

.doctor-clinical-room {
    color: var(--bs-secondary-color);
}

.doctor-reason {
    color: var(--bs-secondary-color);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.doctor-history-meta {
    color: var(--bs-secondary-color);
    font-weight: 600;
}

.doctor-card-footer {
    display: flex;
    flex-direction: column;
    padding-top: 0.65rem;
    border-top: 1px solid var(--bs-border-color-translucent);
}

.doctor-footer-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.doctor-action-btn {
    display: inline-flex;
    flex: 1 1 auto;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.75rem;
    padding: 0.45rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid transparent;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        border-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth),
        transform 140ms var(--clinic-ease-out);
}

.doctor-action-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.doctor-action-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctor-action-btn.is-primary {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--bs-white);
}

.doctor-action-btn.is-primary:hover:not(:disabled) {
    filter: brightness(0.95);
    transform: translate3d(0, -1px, 0);
}

.doctor-action-btn.is-video-primary {
    background-color: var(--bs-info);
    border-color: var(--bs-info);
    color: var(--bs-dark);
}

.doctor-action-btn.is-video-primary:hover:not(:disabled) {
    filter: brightness(0.96);
    transform: translate3d(0, -1px, 0);
}

.doctor-action-btn.is-video-outline {
    background-color: var(--bs-info-bg-subtle);
    border-color: var(--bs-info-border-subtle);
    color: var(--bs-info-text-emphasis);
}

.doctor-action-btn.is-video-outline:hover:not(:disabled) {
    background-color: var(--bs-info);
    color: var(--bs-dark);
}

.doctor-action-btn.is-outline {
    background-color: var(--clinic-input-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-emphasis-color);
}

.doctor-action-btn.is-outline:hover:not(:disabled) {
    border-color: var(--bs-primary);
    color: var(--bs-primary);
}

.doctor-action-btn:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    transform: none;
}

.doctor-status-assign-group {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.doctor-assign-label {
    font-weight: 600;
    color: var(--bs-secondary-color);
}

.doctor-assign-buttons {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.4rem;
}

.doctor-chip-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 2.5rem;
    padding: 0.35rem 0.45rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
    color: var(--bs-emphasis-color);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color 150ms var(--clinic-ease-smooth),
        border-color 150ms var(--clinic-ease-smooth),
        color 150ms var(--clinic-ease-smooth);
}

.doctor-chip-btn:hover:not(:disabled) {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-chip-btn.is-warning-chip:hover:not(:disabled) {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doctor-chip-btn.is-primary-chip {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctor-chip-btn.is-primary-chip:hover:not(:disabled) {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--bs-white);
}

.doctor-chip-btn.is-current,
.doctor-chip-btn:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

.doctor-chip-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

@media (max-width: 575.98px) {
    .doctor-card-menu-btn {
        min-width: 2.75rem;
        min-height: 2.75rem;
    }

    .doctor-chip-btn {
        min-height: 2.75rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .doctor-card,
    .doctor-action-btn,
    .doctor-chip-btn,
    .doctor-card-menu-btn {
        transition: none;
    }
}

@media (prefers-reduced-transparency: reduce) {
    .doctor-card {
        background-color: var(--bs-body-bg);
        backdrop-filter: none;
    }
}
</style>
