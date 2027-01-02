<script setup lang="ts">
import {
    AlertTriangle,
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    FileText,
    FlaskConical,
    Info,
    Map as MapIcon,
    MapPin,
    MessageSquare,
    Star,
    Stethoscope,
    User,
    Video,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AppointmentStatusBadge from '@/components/appointments/AppointmentStatusBadge.vue';
import type {
    PatientAppointmentDetailMode,
    PatientDashboardAppointment,
} from '@/types/patient_dashboard';

const props = defineProps<{
    appointment: PatientDashboardAppointment;
    ratingLabels: Record<number, string>;
}>();

const emit = defineEmits<{
    openDetail: [
        appointment: PatientDashboardAppointment,
        mode: PatientAppointmentDetailMode,
    ];
    reschedule: [appointment: PatientDashboardAppointment];
    cancel: [appointment: PatientDashboardAppointment];
    quickRate: [appointment: PatientDashboardAppointment, stars: number];
    openRating: [appointment: PatientDashboardAppointment];
}>();

const hoveredStar = ref(0);

const isExpired = computed(() => props.appointment.rawStatus === 'expired');

const isCompleted = computed(() => props.appointment.status === 'completed');

const isAttendedCompleted = computed(
    () => isCompleted.value && !isExpired.value,
);

const isLaboratory = computed(
    () => props.appointment.modality === 'laboratorio',
);

const isArrivalOrderModality = computed(
    () =>
        props.appointment.modality === 'presencial' ||
        props.appointment.modality === 'laboratorio',
);

const hasCheckedInTurn = computed(
    () =>
        isArrivalOrderModality.value &&
        typeof props.appointment.queueNumber === 'number' &&
        props.appointment.queueNumber > 0,
);

const showArrivalOrderCallout = computed(
    () => isArrivalOrderModality.value && !isCompleted.value,
);

const displayDateText = computed(() => {
    if (!isArrivalOrderModality.value) {
        return props.appointment.dateTime;
    }

    const explicitDateLabel = props.appointment.dateLabel?.trim();

    if (explicitDateLabel) {
        return explicitDateLabel;
    }

    return props.appointment.dateTime
        .replace(/,\s*\d{1,2}:\d{2}\s*(?:AM|PM)/i, '')
        .replace(/\s*·\s*Turno\s*#\d+/i, '')
        .trim();
});

const canJoinVideo = computed(
    () => props.appointment.canJoinVideoRoom !== false,
);

const canRate = computed(() => isAttendedCompleted.value);

const activeStarCount = computed(
    () => hoveredStar.value || props.appointment.rating || 0,
);

const shouldShowLocation = computed(
    () =>
        props.appointment.modality === 'presencial' &&
        Boolean(props.appointment.location),
);

const hasAttachedDocuments = computed(
    () => (props.appointment.documentsCount ?? 0) > 0,
);

const isModificationLocked = computed(
    () => props.appointment.canCancelOrReschedule === false,
);

const modificationDisabledTitle = computed(
    () =>
        props.appointment.modifyBlockedReason ??
        'Solo puedes modificar o cancelar hasta 24 horas antes del día de la consulta.',
);
</script>

<template>
    <article class="card patient-appt-card h-100 d-flex flex-column p-3 p-xxl-4">
        <span
            class="patient-appt-bar"
            :class="`is-${props.appointment.modality}`"
            aria-hidden="true"
        />

        <!-- Badge de modalidad y estado o código real -->
        <div
            class="d-flex align-items-center justify-content-between gap-2 mb-3"
        >
            <span
                class="patient-modality-badge"
                :class="`is-${props.appointment.modality}`"
            >
                <Video
                    v-if="props.appointment.modality === 'video'"
                    :size="14"
                    aria-hidden="true"
                />
                <Calendar
                    v-else-if="props.appointment.modality === 'presencial'"
                    :size="14"
                    aria-hidden="true"
                />
                <FlaskConical v-else :size="14" aria-hidden="true" />
                <span>{{ props.appointment.badgeLabel }}</span>
            </span>

            <div
                v-if="isAttendedCompleted"
                class="d-inline-flex flex-wrap align-items-center justify-content-end gap-1"
            >
                <AppointmentStatusBadge
                    label="Finalizada"
                    status="completed"
                    tone="success"
                />
                <span
                    v-if="props.appointment.code"
                    class="badge rounded-pill bg-secondary-subtle text-body-secondary border border-secondary-subtle clinic-tabular"
                >
                    {{ props.appointment.code }}
                </span>
            </div>
            <div
                v-else-if="isExpired"
                class="d-inline-flex flex-wrap align-items-center justify-content-end gap-1"
            >
                <AppointmentStatusBadge
                    :label="props.appointment.statusLabel || 'Expirada'"
                    status="expired"
                    tone="neutral"
                />
                <span
                    v-if="props.appointment.code"
                    class="badge rounded-pill bg-secondary-subtle text-body-secondary border border-secondary-subtle clinic-tabular"
                >
                    {{ props.appointment.code }}
                </span>
            </div>
            <AppointmentStatusBadge
                v-else-if="props.appointment.statusLabel"
                :label="props.appointment.statusLabel"
                :status="props.appointment.rawStatus"
                :tone="props.appointment.statusTone ?? 'primary'"
            />
        </div>

        <div
            v-if="
                props.appointment.isForRelative &&
                props.appointment.beneficiaryName
            "
            class="mb-2"
        >
            <span
                class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle d-inline-flex align-items-center gap-1 clinic-text-xs"
            >
                <User :size="12" aria-hidden="true" />
                <span>
                    Para: {{ props.appointment.beneficiaryName }}
                    <span v-if="props.appointment.beneficiaryRelationship">
                        ({{ props.appointment.beneficiaryRelationship }})
                    </span>
                </span>
            </span>
        </div>

        <!-- Metadatos de la cita -->
        <ul class="list-unstyled d-flex flex-column gap-2 mb-3 flex-grow-1">
            <li class="d-flex align-items-center gap-2 pb-1">
                <img
                    v-if="props.appointment.providerPhoto"
                    :src="props.appointment.providerPhoto"
                    :alt="`Foto de ${props.appointment.provider}`"
                    class="patient-provider-avatar"
                />
                <span
                    v-else-if="isLaboratory"
                    class="patient-provider-avatar patient-provider-avatar--lab"
                    aria-hidden="true"
                >
                    <Building2 :size="18" />
                </span>
                <span
                    v-else
                    class="patient-provider-avatar patient-provider-avatar--doctor"
                    aria-hidden="true"
                >
                    <Stethoscope :size="18" />
                </span>

                <div class="min-w-0">
                    <h3
                        class="clinic-text-title fw-semibold text-body mb-0 patient-provider-name"
                        :title="props.appointment.provider"
                    >
                        {{ props.appointment.provider }}
                    </h3>
                    <div
                        v-if="props.appointment.providerRole"
                        class="clinic-text-sm text-body-secondary text-truncate"
                        :title="props.appointment.providerRole"
                    >
                        {{ props.appointment.providerRole }}
                    </div>
                </div>
            </li>

            <li
                class="d-flex align-items-start gap-2 clinic-text-sm clinic-tabular"
                :class="
                    isArrivalOrderModality
                        ? 'fw-medium text-body'
                        : 'text-body-secondary'
                "
            >
                <Calendar
                    :size="16"
                    class="flex-shrink-0 mt-1"
                    :class="isArrivalOrderModality ? 'text-body-secondary' : ''"
                    aria-hidden="true"
                />
                <span>{{ displayDateText }}</span>
            </li>

            <li
                v-if="showArrivalOrderCallout"
                class="patient-arrival-notice-item"
            >
                <div
                    class="patient-arrival-notice"
                    :class="{ 'is-checked-in': hasCheckedInTurn }"
                    role="note"
                >
                    <span
                        class="patient-arrival-notice__icon"
                        aria-hidden="true"
                    >
                        <CheckCircle2 v-if="hasCheckedInTurn" :size="14" />
                        <Clock v-else :size="14" />
                    </span>
                    <div class="min-w-0">
                        <template v-if="hasCheckedInTurn">
                            <div
                                class="patient-arrival-notice__title clinic-text-xs clinic-tabular"
                            >
                                Turno #{{ props.appointment.queueNumber }}
                                asignado
                            </div>
                            <div
                                class="patient-arrival-notice__text clinic-text-xs"
                            >
                                Registrado en recepción · Atención por orden de
                                llegada
                            </div>
                        </template>
                        <template v-else>
                            <div class="patient-arrival-notice__title clinic-text-xs">
                                Atención por orden de llegada
                            </div>
                            <div
                                class="patient-arrival-notice__text clinic-text-xs"
                            >
                                <template
                                    v-if="
                                        props.appointment.branchOpeningTimeLabel
                                    "
                                >
                                    A partir de la apertura del ambulatorio
                                    (<span
                                        class="fw-semibold text-body clinic-tabular"
                                        >{{
                                            props.appointment
                                                .branchOpeningTimeLabel
                                        }}</span
                                    >)
                                </template>
                                <template v-else>
                                    A partir de la hora de apertura del
                                    ambulatorio
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </li>

            <li
                v-if="shouldShowLocation"
                class="d-flex align-items-start gap-2 clinic-text-sm text-body-secondary"
            >
                <MapPin
                    :size="16"
                    class="flex-shrink-0 mt-1"
                    aria-hidden="true"
                />
                <div class="min-w-0">
                    <div
                        class="text-body patient-appt-location-line"
                        :title="props.appointment.location ?? undefined"
                    >
                        {{ props.appointment.location }}
                    </div>
                    <div
                        v-if="props.appointment.address"
                        class="clinic-text-xs text-body-secondary patient-appt-address-line"
                        :title="props.appointment.address ?? undefined"
                    >
                        {{ props.appointment.address }}
                    </div>
                </div>
            </li>

            <li
                v-if="props.appointment.preparationNotice"
                class="d-flex align-items-start gap-2 clinic-text-sm fw-medium patient-prep-warning"
            >
                <AlertTriangle
                    :size="16"
                    class="flex-shrink-0 mt-1"
                    aria-hidden="true"
                />
                <span
                    class="patient-appt-prep-text"
                    :title="props.appointment.preparationNotice ?? undefined"
                >
                    {{ props.appointment.preparationNotice }}
                </span>
            </li>

            <li
                v-if="props.appointment.consultationReason"
                class="clinic-text-xs text-body-secondary patient-reason-clamp mb-0"
                :title="props.appointment.consultationReason ?? undefined"
            >
                <span class="fw-medium text-body">Motivo:</span>
                {{ props.appointment.consultationReason }}
            </li>

            <li
                v-if="hasAttachedDocuments"
                class="d-inline-flex align-items-center gap-1 clinic-text-xs text-primary fw-medium clinic-tabular"
            >
                <FileText :size="13" aria-hidden="true" />
                <span>
                    {{ props.appointment.documentsCount }}
                    {{
                        props.appointment.documentsCount === 1
                            ? 'documento PDF adjunto'
                            : 'documentos PDF adjuntos'
                    }}
                </span>
            </li>
        </ul>

        <!-- Calificación de 5 estrellas (solo disponible cuando la cita está finalizada) -->
        <div v-if="canRate" class="patient-rating-box rounded-3 px-3 py-2 mb-3">
            <div
                class="d-flex align-items-center justify-content-between gap-2 mb-1"
            >
                <span class="clinic-text-xs fw-medium text-body-secondary">
                    {{
                        isLaboratory
                            ? 'Calificar servicio de laboratorio'
                            : 'Calificar atención médica'
                    }}
                </span>
                <span
                    v-if="props.appointment.rating"
                    class="clinic-text-xs fw-semibold text-primary clinic-tabular"
                >
                    {{ props.appointment.rating }}/5 ·
                    {{ props.ratingLabels[props.appointment.rating] }}
                </span>
            </div>

            <div class="d-flex align-items-center justify-content-between gap-2">
                <div
                    class="d-inline-flex align-items-center gap-1"
                    role="radiogroup"
                    :aria-label="`Calificar atención con ${props.appointment.provider} de 1 a 5 estrellas`"
                    @mouseleave="hoveredStar = 0"
                >
                    <button
                        v-for="star in 5"
                        :key="star"
                        type="button"
                        role="radio"
                        :aria-checked="props.appointment.rating === star"
                        :aria-label="`${star} de 5 estrellas`"
                        class="patient-star-btn"
                        :class="{ 'is-filled': star <= activeStarCount }"
                        @mouseenter="hoveredStar = star"
                        @focus="hoveredStar = star"
                        @blur="hoveredStar = 0"
                        @click="emit('quickRate', props.appointment, star)"
                    >
                        <Star
                            :size="17"
                            :fill="
                                star <= activeStarCount
                                    ? 'currentColor'
                                    : 'none'
                            "
                            aria-hidden="true"
                        />
                    </button>
                </div>

                <button
                    v-if="props.appointment.rating"
                    type="button"
                    class="btn btn-link btn-sm text-decoration-none p-0 d-inline-flex align-items-center gap-1 clinic-text-xs fw-medium text-primary"
                    @click="emit('openRating', props.appointment)"
                >
                    <MessageSquare :size="13" aria-hidden="true" />
                    <span>{{
                        props.appointment.ratingComment
                            ? 'Editar opinión'
                            : 'Comentar'
                    }}</span>
                </button>
            </div>

            <p
                v-if="props.appointment.ratingComment"
                class="clinic-text-xs text-body-secondary fst-italic mb-0 mt-2 text-truncate"
            >
                «{{ props.appointment.ratingComment }}»
            </p>
        </div>

        <!-- Acciones: Tarjeta Expirada -->
        <div
            v-if="isExpired"
            class="d-flex align-items-center gap-2 pt-3 border-top border-secondary-subtle mt-auto clinic-text-xs text-body-secondary"
        >
            <Info :size="14" class="flex-shrink-0" aria-hidden="true" />
            <span>Esta cita venció sin avanzar en la atención</span>
        </div>

        <!-- Acciones: Tarjeta Finalizada -->
        <div
            v-else-if="isAttendedCompleted"
            class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top border-secondary-subtle mt-auto"
        >
            <span class="clinic-text-xs text-body-secondary">
                {{
                    props.appointment.rating
                        ? 'Evaluación registrada'
                        : 'Pendiente de calificar'
                }}
            </span>
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                @click="emit('openRating', props.appointment)"
            >
                <MessageSquare :size="14" aria-hidden="true" />
                <span>{{
                    props.appointment.rating
                        ? 'Editar evaluación'
                        : 'Evaluar atención'
                }}</span>
            </button>
        </div>

        <!-- Acciones: Tarjeta Videoconsulta -->
        <div
            v-else-if="props.appointment.modality === 'video'"
            class="d-flex flex-column gap-2 mt-auto"
        >
            <button
                type="button"
                class="btn w-100 d-inline-flex align-items-center justify-content-center gap-2 fw-semibold py-2"
                :class="
                    canJoinVideo
                        ? 'patient-video-join-btn'
                        : 'btn-outline-secondary'
                "
                @click="emit('openDetail', props.appointment, 'video')"
            >
                <Video :size="16" aria-hidden="true" />
                <span>{{
                    canJoinVideo
                        ? 'Unirse a videollamada'
                        : 'Ver sala de videollamada'
                }}</span>
            </button>

            <div class="d-flex align-items-center justify-content-around pt-1">
                <button
                    type="button"
                    class="btn btn-link btn-sm text-decoration-none fw-semibold text-primary px-2"
                    :disabled="isModificationLocked"
                    :title="
                        isModificationLocked
                            ? modificationDisabledTitle
                            : undefined
                    "
                    @click="emit('reschedule', props.appointment)"
                >
                    Reprogramar
                </button>
                <button
                    type="button"
                    class="btn btn-link btn-sm text-decoration-none fw-semibold text-danger px-2"
                    :disabled="isModificationLocked"
                    :title="
                        isModificationLocked
                            ? modificationDisabledTitle
                            : undefined
                    "
                    @click="emit('cancel', props.appointment)"
                >
                    Cancelar
                </button>
            </div>
        </div>

        <!-- Acciones: Tarjeta Presencial o Laboratorio -->
        <div
            v-else
            class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top border-secondary-subtle mt-auto"
        >
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary patient-appt-action-btn"
                    :disabled="isModificationLocked"
                    :title="
                        isModificationLocked
                            ? modificationDisabledTitle
                            : undefined
                    "
                    @click="emit('reschedule', props.appointment)"
                >
                    Reprogramar
                </button>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary patient-appt-action-btn"
                    :disabled="isModificationLocked"
                    :title="
                        isModificationLocked
                            ? modificationDisabledTitle
                            : undefined
                    "
                    @click="emit('cancel', props.appointment)"
                >
                    Cancelar
                </button>
            </div>

            <button
                v-if="props.appointment.modality === 'presencial'"
                type="button"
                class="btn btn-link btn-sm text-decoration-none d-inline-flex align-items-center gap-1 fw-semibold text-primary p-0 text-nowrap"
                @click="emit('openDetail', props.appointment, 'location')"
            >
                <MapIcon :size="15" aria-hidden="true" />
                <span>Ver dirección</span>
            </button>

            <button
                v-else
                type="button"
                class="btn btn-link btn-sm text-decoration-none d-inline-flex align-items-center gap-1 fw-semibold text-primary p-0 text-nowrap"
                @click="emit('openDetail', props.appointment, 'instructions')"
            >
                <Info :size="15" aria-hidden="true" />
                <span>Ver indicaciones</span>
            </button>
        </div>
    </article>
</template>

<style scoped>
.patient-appt-card {
    --appt-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    position: relative;
    overflow: hidden;
    height: 100%;
    border-radius: 1rem;
    background: var(--clinic-glass-surface-bg);
    border: 1px solid var(--clinic-glass-surface-border);
    box-shadow:
        var(--clinic-shadow-glass),
        inset 0 1px 0 var(--clinic-glass-specular);
    -webkit-backdrop-filter: blur(14px) saturate(135%);
    backdrop-filter: blur(14px) saturate(135%);
    animation: patient-appt-enter 320ms var(--appt-ease-spring)
        calc(40ms + var(--card-index, 0) * 45ms) both;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform 210ms var(--appt-ease-spring),
        box-shadow 220ms var(--clinic-ease-out);
}

@supports not (backdrop-filter: blur(1px)) {
    .patient-appt-card {
        background: var(--clinic-glass-overlay-bg);
    }
}

.patient-appt-card:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.38);
    box-shadow:
        0 14px 32px rgba(var(--bs-body-color-rgb), 0.08),
        inset 0 1px 0 var(--clinic-glass-specular);
    transform: translate3d(0, -3px, 0);
}

.patient-appt-bar {
    position: absolute;
    inset-inline: 0;
    top: 0;
    height: 3px;
    background: var(--bs-primary);
    transform: scaleX(0);
    transform-origin: center;
    opacity: 0;
    transition:
        transform 240ms var(--appt-ease-spring),
        opacity 180ms var(--clinic-ease-out);
}

.patient-appt-bar.is-presencial {
    background: var(--bs-info);
}

.patient-appt-bar.is-laboratorio {
    background: var(--bs-warning);
}

.patient-appt-card:hover .patient-appt-bar {
    transform: scaleX(1);
    opacity: 1;
}

.patient-provider-name {
    line-height: 1.25;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
}

.patient-appt-location-line,
.patient-appt-address-line {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 1;
    line-clamp: 1;
    overflow: hidden;
}

.patient-appt-prep-text {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
}

.patient-modality-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    border: 1px solid transparent;
}

.patient-modality-badge.is-video {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.patient-modality-badge.is-presencial {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
    border-color: var(--bs-info-border-subtle);
}

.patient-modality-badge.is-laboratorio {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.patient-prep-warning {
    color: var(--bs-warning-text-emphasis);
}

.patient-arrival-notice-item {
    min-width: 0;
}

.patient-arrival-notice {
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    padding: 0.5rem 0.65rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: color-mix(
        in srgb,
        var(--bs-info-bg-subtle) 55%,
        var(--clinic-glass-subtle-bg)
    );
    border: 1px solid
        color-mix(in srgb, var(--bs-info-border-subtle) 75%, transparent);
}

.patient-arrival-notice.is-checked-in {
    background-color: color-mix(
        in srgb,
        var(--bs-primary-bg-subtle) 65%,
        var(--clinic-glass-subtle-bg)
    );
    border-color: var(--bs-primary-border-subtle);
}

.patient-arrival-notice__icon {
    width: 1.55rem;
    height: 1.55rem;
    flex-shrink: 0;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-top: 0.05rem;
    background-color: color-mix(
        in srgb,
        var(--bs-info-bg-subtle) 90%,
        transparent
    );
    color: var(--bs-info-text-emphasis);
}

.patient-arrival-notice.is-checked-in .patient-arrival-notice__icon {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-arrival-notice__title {
    font-weight: 600;
    line-height: 1.3;
    color: var(--bs-info-text-emphasis);
}

.patient-arrival-notice.is-checked-in .patient-arrival-notice__title {
    color: var(--bs-primary-text-emphasis);
}

.patient-arrival-notice__text {
    line-height: 1.35;
    color: var(--bs-secondary-color);
    margin-top: 0.1rem;
}

.patient-reason-clamp {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.patient-provider-avatar {
    width: 2.35rem;
    height: 2.35rem;
    flex-shrink: 0;
    border-radius: 9999px;
    object-fit: cover;
    border: 1.5px solid var(--clinic-glass-surface-border);
    box-shadow: var(--clinic-shadow-xs);
    background-color: var(--bs-primary-bg-subtle);
}

.patient-provider-avatar--lab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.patient-provider-avatar--doctor {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.patient-rating-box {
    background-color: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--clinic-glass-surface-border);
}

.patient-star-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.7rem;
    height: 1.7rem;
    padding: 0;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background: transparent;
    color: color-mix(in srgb, var(--bs-secondary-color) 48%, transparent);
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-star-btn:hover {
    transform: scale(1.12);
    color: var(--bs-warning-text-emphasis);
}

.patient-star-btn.is-filled {
    color: var(--bs-warning);
}

.patient-star-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-appt-action-btn {
    padding-inline: 0.55rem;
    font-size: var(--clinic-text-xs);
    transition:
        transform 150ms var(--appt-ease-spring),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-appt-action-btn:active:not(:disabled) {
    transform: scale(0.975);
}

.patient-video-join-btn {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-video-join-fg);
    transition:
        transform 160ms var(--appt-ease-spring),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-video-join-btn:hover {
    background-color: var(--clinic-video-join-hover-bg);
    border-color: var(--clinic-video-join-hover-bg);
    color: var(--clinic-video-join-fg);
}

.patient-video-join-btn:active:not(:disabled) {
    transform: scale(0.985);
}

@keyframes patient-appt-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 12px, 0) scale(0.985);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .patient-appt-card {
        animation: none;
    }

    .patient-appt-card,
    .patient-appt-bar,
    .patient-appt-action-btn,
    .patient-video-join-btn,
    .patient-star-btn {
        transition: none;
    }

    .patient-appt-card:hover,
    .patient-appt-action-btn:active:not(:disabled),
    .patient-video-join-btn:active:not(:disabled),
    .patient-star-btn:hover {
        transform: none;
    }
}
</style>
