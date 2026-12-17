<script setup lang="ts">
import {
    AlertTriangle,
    Building2,
    Calendar,
    CheckCircle2,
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

const isCompleted = computed(() => props.appointment.status === 'completed');

const isLaboratory = computed(
    () => props.appointment.modality === 'laboratorio',
);

const canRate = computed(() => props.appointment.status === 'completed');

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

const liveStatusBadgeClass = computed(() => {
    const tone = props.appointment.statusTone ?? 'primary';

    return `bg-${tone}-subtle text-${tone}-emphasis border border-${tone}-subtle`;
});
</script>

<template>
    <article class="card patient-appt-card h-100 d-flex flex-column p-3 p-xxl-4">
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

            <span
                v-if="isCompleted"
                class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle d-inline-flex align-items-center gap-1"
            >
                <CheckCircle2 :size="12" aria-hidden="true" />
                <span>Finalizada</span>
            </span>
            <div
                v-else
                class="d-inline-flex flex-wrap align-items-center justify-content-end gap-1"
            >
                <span
                    v-if="props.appointment.statusLabel"
                    class="badge rounded-pill clinic-text-xs"
                    :class="liveStatusBadgeClass"
                >
                    {{ props.appointment.statusLabel }}
                </span>
                <span
                    v-if="props.appointment.code"
                    class="badge rounded-pill bg-secondary-subtle text-body-secondary border border-secondary-subtle clinic-tabular"
                >
                    {{ props.appointment.code }}
                </span>
            </div>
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

        <!-- Título y metadatos -->
        <h3 class="clinic-text-title fw-semibold text-body mb-3">
            {{ props.appointment.title }}
        </h3>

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
                    <div
                        class="clinic-text-sm fw-semibold text-body text-truncate"
                    >
                        {{ props.appointment.provider }}
                    </div>
                    <div
                        v-if="props.appointment.providerRole"
                        class="clinic-text-xs text-body-secondary text-truncate"
                    >
                        {{ props.appointment.providerRole }}
                    </div>
                </div>
            </li>

            <li
                class="d-flex align-items-start gap-2 clinic-text-sm text-body-secondary clinic-tabular"
            >
                <Calendar
                    :size="16"
                    class="flex-shrink-0 mt-1"
                    aria-hidden="true"
                />
                <span>{{ props.appointment.dateTime }}</span>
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
                <div>
                    <div class="text-body">
                        {{ props.appointment.location }}
                    </div>
                    <div
                        v-if="props.appointment.address"
                        class="clinic-text-xs text-body-secondary"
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
                <span>{{ props.appointment.preparationNotice }}</span>
            </li>

            <li
                v-if="props.appointment.consultationReason"
                class="clinic-text-xs text-body-secondary patient-reason-clamp mb-0"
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
                    :aria-label="`Calificar ${props.appointment.title} de 1 a 5 estrellas`"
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

        <!-- Acciones: Tarjeta Finalizada -->
        <div
            v-if="isCompleted"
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
                class="btn patient-video-join-btn w-100 d-inline-flex align-items-center justify-content-center gap-2 fw-semibold py-2"
                @click="emit('openDetail', props.appointment, 'video')"
            >
                <Video :size="16" aria-hidden="true" />
                <span>Unirse a videollamada</span>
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
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-appt-card:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.35);
    transform: translateY(-2px);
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

.patient-reason-clamp {
    display: -webkit-box;
    -webkit-line-clamp: 2;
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
}

.patient-video-join-btn {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--bs-white);
}

.patient-video-join-btn:hover {
    background-color: color-mix(in srgb, var(--bs-primary) 86%, var(--bs-black));
    border-color: color-mix(in srgb, var(--bs-primary) 86%, var(--bs-black));
    color: var(--bs-white);
}

:global([data-bs-theme='dark']) .patient-video-join-btn,
:global(.dark) .patient-appt-action-btn {
    padding-inline: 0.55rem;
    font-size: var(--clinic-text-xs);
}

.patient-video-join-btn {
    color: var(--bs-dark);
}

:global([data-bs-theme='dark']) .patient-video-join-btn:hover,
:global(.dark) .patient-video-join-btn:hover {
    background-color: color-mix(in srgb, var(--bs-primary) 84%, var(--bs-white));
    border-color: color-mix(in srgb, var(--bs-primary) 84%, var(--bs-white));
    color: var(--bs-dark);
}

@media (prefers-reduced-motion: reduce) {
    .patient-appt-card,
    .patient-star-btn {
        transition: none;
    }

    .patient-appt-card:hover,
    .patient-star-btn:hover {
        transform: none;
    }
}
</style>
