<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarDays, Clock, Star } from '@lucide/vue';
import { computed } from 'vue';
import type { DoctorModel } from '@/types/doctors';
import {
    doctorInitials,
    formatCompactWorkDays,
    formatDoctorDisplayName,
} from './formatters';

const props = defineProps<{
    item: DoctorModel;
    specialtyName?: string | null;
    appointmentHref?: string;
    canCreateAppointment: boolean;
}>();

const emit = defineEmits<{
    (e: 'inspect', doctor: DoctorModel): void;
}>();

const displayName = computed<string>(() => formatDoctorDisplayName(props.item));

const specialtyBadge = computed<string>(() => {
    if (props.specialtyName && props.specialtyName.trim() !== '') {
        return props.specialtyName;
    }

    return props.item.specialties[0]?.name ?? 'Medicina General';
});

const ratingAverage = computed<number>(() => props.item.ratingAverage ?? 0);
const ratingCount = computed<number>(() => props.item.ratingCount ?? 0);
const filledStars = computed<number>(() =>
    Math.min(5, Math.max(0, Math.round(ratingAverage.value))),
);

const attentionDaysLabel = computed<string>(() =>
    formatCompactWorkDays(props.item.attentionDays ?? []),
);

const shiftLabel = computed<string>(
    () => props.item.primaryShiftLabel ?? 'Sin turno asignado',
);

const canBook = computed<boolean>(
    () =>
        Boolean(props.item.hasAgenda) &&
        props.canCreateAppointment &&
        Boolean(props.appointmentHref),
);

const disabledBookTitle = computed<string>(() =>
    !props.canCreateAppointment
        ? 'No tienes permiso para agendar citas'
        : 'Este médico no tiene cupos públicos disponibles actualmente',
);
</script>

<template>
    <article class="doc-card clinic-glass-surface h-100 d-flex flex-column">
        <div class="doc-card-hero">
            <span
                class="doc-status-pill clinic-text-xs"
                :class="item.hasAgenda ? 'is-available' : 'is-unavailable'"
            >
                <span class="doc-status-dot" aria-hidden="true" />
                {{ item.hasAgenda ? 'Disponible' : 'Sin cupos' }}
            </span>

            <div class="doc-card-avatar">
                <img
                    v-if="item.photoUrl"
                    :src="item.photoUrl"
                    :alt="displayName"
                    loading="lazy"
                    class="doc-card-avatar-img"
                />
                <span v-else class="doc-card-initials" aria-hidden="true">
                    {{ doctorInitials(item.name) }}
                </span>
            </div>
        </div>

        <div class="doc-card-body d-flex flex-column flex-grow-1">
            <h3 class="doc-card-title clinic-text-title mb-2">
                {{ displayName }}
            </h3>

            <div class="mb-2">
                <span class="doc-specialty-pill clinic-text-xs">
                    {{ specialtyBadge }}
                </span>
            </div>

            <div
                v-if="ratingCount > 0"
                class="doc-rating-row clinic-text-sm mb-3"
                :aria-label="`Valoración ${ratingAverage.toFixed(1)} de 5 basada en ${ratingCount} opiniones`"
            >
                <div class="doc-stars" aria-hidden="true">
                    <Star
                        v-for="star in 5"
                        :key="star"
                        :size="15"
                        class="doc-star"
                        :class="{ 'is-filled': star <= filledStars }"
                    />
                </div>
                <span class="doc-rating-value clinic-tabular">
                    {{ ratingAverage.toFixed(1) }}
                </span>
                <span class="text-body-secondary clinic-text-xs clinic-tabular">
                    ({{ ratingCount }}
                    {{ ratingCount === 1 ? 'opinión' : 'opiniones' }})
                </span>
            </div>
            <p
                v-else
                class="doc-rating-empty clinic-text-xs text-body-secondary mb-3"
            >
                Sin valoraciones aún
            </p>

            <div class="doc-card-meta mt-auto pt-3">
                <div class="doc-meta-row clinic-text-sm text-body-secondary">
                    <CalendarDays
                        :size="15"
                        class="doc-meta-icon flex-shrink-0"
                        aria-hidden="true"
                    />
                    <span class="doc-meta-text">
                        <strong class="fw-medium text-body">Días de atención:</strong>
                        {{ attentionDaysLabel }}
                    </span>
                </div>

                <div class="doc-meta-row clinic-text-sm text-body-secondary">
                    <Clock
                        :size="15"
                        class="doc-meta-icon flex-shrink-0"
                        aria-hidden="true"
                    />
                    <span class="doc-meta-text">
                        <strong class="fw-medium text-body">Turno:</strong>
                        {{ shiftLabel }}
                    </span>
                </div>
            </div>

            <div class="doc-card-actions mt-3">
                <button
                    type="button"
                    class="btn btn-outline-secondary doc-btn doc-btn-secondary clinic-text-sm"
                    @click="emit('inspect', item)"
                >
                    Ver Perfil
                </button>

                <Link
                    v-if="canBook"
                    :href="appointmentHref!"
                    class="btn btn-primary doc-btn doc-btn-primary clinic-text-sm"
                >
                    Agendar Cita
                </Link>
                <button
                    v-else
                    type="button"
                    class="btn doc-btn doc-btn-disabled clinic-text-sm"
                    disabled
                    :title="disabledBookTitle"
                >
                    Agendar Cita
                </button>
            </div>
        </div>
    </article>
</template>

<style scoped>
.doc-card {
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    overflow: hidden;
    min-width: 0;
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.doc-card:hover {
    transform: translate3d(0, -2px, 0);
    border-color: rgba(var(--bs-primary-rgb), 0.36);
    box-shadow: var(--clinic-shadow-glass);
}

.doc-card-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.55rem 1.25rem 1.15rem;
    background-color: color-mix(
        in srgb,
        var(--bs-secondary-bg) 50%,
        transparent
    );
    border-bottom: 1px solid var(--bs-border-color-translucent);
}

.doc-status-pill {
    position: absolute;
    top: 0.75rem;
    right: 0.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.65rem;
    border-radius: 9999px;
    font-weight: 600;
    line-height: 1.25;
    border: 1px solid transparent;
}

.doc-status-pill.is-available {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border-color: var(--bs-success-border-subtle);
}

.doc-status-pill.is-unavailable {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color);
}

.doc-status-dot {
    width: 0.44rem;
    height: 0.44rem;
    border-radius: 9999px;
    background-color: currentColor;
    flex-shrink: 0;
}

.doc-card-avatar {
    width: 6.25rem;
    height: 6.25rem;
    border-radius: 9999px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background-color: var(--bs-primary-bg-subtle);
    border: 3px solid rgba(var(--bs-body-bg-rgb), 0.92);
    box-shadow: var(--clinic-shadow-xs);
}

.doc-card-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center top;
}

.doc-card-initials {
    font-size: 1.75rem;
    font-weight: 700;
    color: var(--bs-primary-text-emphasis);
    letter-spacing: 0.02em;
}

.doc-card-body {
    padding: 1.15rem 1.25rem 1.25rem;
    min-width: 0;
}

.doc-card-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.25;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.doc-specialty-pill {
    display: inline-flex;
    align-items: center;
    max-width: 100%;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    font-weight: 600;
    line-height: 1.25;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.doc-rating-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    min-height: 1.4rem;
}

.doc-stars {
    display: inline-flex;
    align-items: center;
    gap: 0.1rem;
}

.doc-star {
    color: var(--bs-border-color);
}

.doc-star.is-filled {
    color: var(--clinic-star-filled);
    fill: var(--clinic-star-filled);
}

.doc-rating-value {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doc-rating-empty {
    min-height: 1.4rem;
    display: flex;
    align-items: center;
}

.doc-card-meta {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    border-top: 1px solid var(--bs-border-color-translucent);
}

.doc-meta-row {
    display: flex;
    align-items: flex-start;
    gap: 0.45rem;
    min-width: 0;
}

.doc-meta-icon {
    margin-top: 0.18rem;
    color: var(--bs-primary);
}

.doc-meta-text {
    min-width: 0;
    line-height: 1.38;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.doc-card-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.6rem;
}

.doc-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 0;
    min-height: 2.75rem;
    padding: 0.5rem 0.75rem;
    border-radius: var(--bs-border-radius-lg);
    font-weight: 600;
    white-space: nowrap;
    text-decoration: none;
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.doc-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.doc-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-btn-secondary {
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
    background-color: transparent;
}

.doc-btn-secondary:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-emphasis-color);
}

.doc-btn-primary {
    color: var(--clinic-primary-fg);
}

.doc-btn-primary:hover {
    transform: translate3d(0, -1px, 0);
}

.doc-btn-disabled {
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    opacity: 1;
}

@media (max-width: 380px) {
    .doc-card-actions {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (prefers-reduced-motion: reduce) {
    .doc-card,
    .doc-btn {
        transition: none;
    }

    .doc-card:hover,
    .doc-btn:hover,
    .doc-btn:active {
        transform: none;
    }
}
</style>
