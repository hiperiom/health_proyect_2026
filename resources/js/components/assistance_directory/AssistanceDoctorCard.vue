<script setup lang="ts">
import {
    CalendarOff,
    Clock,
    DoorOpen,
    Eye,
    IdCard,
} from '@lucide/vue';
import { computed } from 'vue';
import type { AssistanceDirectoryDoctor } from '@/types/assistance_directory';

const props = defineProps<{
    item: AssistanceDirectoryDoctor;
}>();

const emit = defineEmits<{
    (e: 'inspect', doctor: AssistanceDirectoryDoctor): void;
}>();

const statusMeta = computed<{
    label: string;
    className: string;
}>(() => {
    if (!props.item.hasAgenda && props.item.bookedCount === 0) {
        return {
            label: props.item.nonWorkingDayTitle
                ? 'Día no laborable'
                : 'Sin agenda hoy',
            className: 'is-unavailable',
        };
    }

    if (props.item.totalCapacity > 0 && props.item.remainingCount === 0) {
        return {
            label: 'Agenda llena',
            className: 'is-full',
        };
    }

    return {
        label: 'Disponible',
        className: 'is-available',
    };
});

const roomsLabel = computed<string>(() =>
    props.item.consultingRooms.length > 0
        ? props.item.consultingRooms.join(', ')
        : 'Consultorio por asignar',
);

const scheduleLabel = computed<string>(() => {
    if (props.item.scheduleRanges.length > 0) {
        return props.item.scheduleRanges.join(' · ');
    }

    if (props.item.nonWorkingDayTitle) {
        return props.item.nonWorkingDayTitle;
    }

    return 'Sin agenda para este día';
});

const progressToneClass = computed<string>(() => {
    if (props.item.totalCapacity === 0) {
        return 'is-empty';
    }

    if (props.item.remainingCount === 0) {
        return 'is-full';
    }

    return 'is-active';
});

const progressStyle = computed<Record<string, string>>(() => ({
    width: `${Math.min(100, Math.max(0, props.item.occupancyPercent))}%`,
}));
</script>

<template>
    <article
        class="asst-doc-card clinic-glass-surface h-100 d-flex flex-column"
    >
        <div class="asst-doc-hero">
            <span
                class="asst-doc-status clinic-text-xs"
                :class="statusMeta.className"
            >
                <span class="asst-doc-status-dot" aria-hidden="true" />
                {{ statusMeta.label }}
            </span>

            <div class="asst-doc-avatar">
                <img
                    v-if="item.photoUrl"
                    :src="item.photoUrl"
                    :alt="item.displayName"
                    loading="lazy"
                    class="asst-doc-avatar-img"
                />
                <span v-else class="asst-doc-initials" aria-hidden="true">
                    {{ item.initials }}
                </span>
            </div>
        </div>

        <div class="asst-doc-body d-flex flex-column flex-grow-1">
            <h3 class="asst-doc-title clinic-text-title mb-2">
                {{ item.displayName }}
            </h3>

            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <span class="asst-doc-specialty clinic-text-xs">
                    {{ item.specialtyName }}
                </span>
                <span
                    v-if="item.licenseNumber"
                    class="asst-doc-license clinic-text-xs clinic-tabular"
                >
                    <IdCard :size="12" aria-hidden="true" />
                    <span>MPPS {{ item.licenseNumber }}</span>
                </span>
            </div>

            <div class="asst-doc-meta d-flex flex-column gap-2 mb-3">
                <div class="asst-doc-meta-row clinic-text-sm text-body-secondary">
                    <CalendarOff
                        v-if="!item.hasAgenda && item.scheduleRanges.length === 0"
                        :size="15"
                        class="asst-doc-meta-icon flex-shrink-0"
                        aria-hidden="true"
                    />
                    <Clock
                        v-else
                        :size="15"
                        class="asst-doc-meta-icon flex-shrink-0"
                        aria-hidden="true"
                    />
                    <span class="asst-doc-meta-text">{{ scheduleLabel }}</span>
                </div>

                <div class="asst-doc-meta-row clinic-text-sm text-body-secondary">
                    <DoorOpen
                        :size="15"
                        class="asst-doc-meta-icon flex-shrink-0"
                        aria-hidden="true"
                    />
                    <span class="asst-doc-meta-text">{{ roomsLabel }}</span>
                </div>
            </div>

            <div class="asst-doc-occupancy clinic-glass-subtle mt-auto mb-3">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <span class="clinic-text-xs fw-semibold text-body-secondary text-uppercase">
                        Ocupación del día
                    </span>
                    <span class="clinic-text-xs fw-semibold text-body clinic-tabular">
                        {{ item.occupancyPercent }}%
                    </span>
                </div>

                <div
                    class="asst-doc-progress"
                    role="progressbar"
                    :aria-valuenow="item.occupancyPercent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="`Ocupación de ${item.displayName}`"
                >
                    <div
                        class="asst-doc-progress-bar"
                        :class="progressToneClass"
                        :style="progressStyle"
                    />
                </div>

                <div class="asst-doc-counters mt-2">
                    <div class="asst-doc-counter">
                        <span class="asst-doc-counter-value clinic-tabular text-primary">
                            {{ item.bookedCount }}
                        </span>
                        <span class="asst-doc-counter-label clinic-text-xs text-body-secondary">
                            Citados
                        </span>
                    </div>
                    <div class="asst-doc-counter">
                        <span class="asst-doc-counter-value clinic-tabular text-success">
                            {{ item.remainingCount }}
                        </span>
                        <span class="asst-doc-counter-label clinic-text-xs text-body-secondary">
                            Libres
                        </span>
                    </div>
                    <div class="asst-doc-counter">
                        <span class="asst-doc-counter-value clinic-tabular text-body">
                            {{ item.totalCapacity }}
                        </span>
                        <span class="asst-doc-counter-label clinic-text-xs text-body-secondary">
                            Total
                        </span>
                    </div>
                </div>
            </div>

            <button
                type="button"
                class="btn btn-primary asst-doc-cta clinic-text-sm w-100"
                @click="emit('inspect', item)"
            >
                <Eye :size="16" aria-hidden="true" />
                <span>Ver turnos del día</span>
            </button>
        </div>
    </article>
</template>

<style scoped>
.asst-doc-card {
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    overflow: hidden;
    min-width: 0;
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.asst-doc-card:hover {
    transform: translate3d(0, -2px, 0);
    border-color: rgba(var(--bs-primary-rgb), 0.36);
    box-shadow: var(--clinic-shadow-glass);
}

.asst-doc-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.5rem 1.25rem 1.1rem;
    background-color: color-mix(
        in srgb,
        var(--bs-secondary-bg) 52%,
        transparent
    );
    border-bottom: 1px solid var(--bs-border-color-translucent);
}

.asst-doc-status {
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

.asst-doc-status.is-available {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border-color: var(--bs-success-border-subtle);
}

.asst-doc-status.is-full {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.asst-doc-status.is-unavailable {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color);
}

.asst-doc-status-dot {
    width: 0.44rem;
    height: 0.44rem;
    border-radius: 9999px;
    background-color: currentColor;
    flex-shrink: 0;
}

.asst-doc-avatar {
    width: 5.5rem;
    height: 5.5rem;
    border-radius: 9999px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background-color: var(--bs-primary-bg-subtle);
    border: 3px solid rgba(var(--bs-body-bg-rgb), 0.92);
    box-shadow: var(--clinic-shadow-xs);
}

.asst-doc-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center top;
}

.asst-doc-initials {
    font-size: 1.55rem;
    font-weight: 700;
    color: var(--bs-primary-text-emphasis);
    letter-spacing: 0.02em;
}

.asst-doc-body {
    padding: 1.15rem 1.25rem 1.25rem;
    min-width: 0;
}

.asst-doc-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.25;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.asst-doc-specialty {
    display: inline-flex;
    align-items: center;
    max-width: 100%;
    padding: 0.2rem 0.6rem;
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

.asst-doc-license {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    color: var(--bs-secondary-color);
    padding: 0.18rem 0.5rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color-translucent);
}

.asst-doc-meta-row {
    display: flex;
    align-items: flex-start;
    gap: 0.45rem;
    min-width: 0;
}

.asst-doc-meta-icon {
    margin-top: 0.15rem;
    color: var(--bs-primary);
}

.asst-doc-meta-text {
    min-width: 0;
    line-height: 1.38;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.asst-doc-occupancy {
    padding: 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color-translucent);
}

.asst-doc-progress {
    height: 0.45rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    overflow: hidden;
}

.asst-doc-progress-bar {
    height: 100%;
    border-radius: 9999px;
    transition: width var(--clinic-duration-base) var(--clinic-ease-out);
}

.asst-doc-progress-bar.is-active {
    background-color: var(--bs-primary);
}

.asst-doc-progress-bar.is-full {
    background-color: var(--bs-warning);
}

.asst-doc-progress-bar.is-empty {
    background-color: var(--bs-border-color);
}

.asst-doc-counters {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
    text-align: center;
}

.asst-doc-counter {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.05rem;
    min-width: 0;
}

.asst-doc-counter-value {
    font-size: 1.15rem;
    font-weight: 700;
    line-height: 1.15;
}

.asst-doc-cta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
    font-weight: 600;
    color: var(--clinic-primary-fg);
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.asst-doc-cta:hover {
    transform: translate3d(0, -1px, 0);
}

.asst-doc-cta:active {
    transform: scale(0.985);
}

.asst-doc-cta:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

@media (prefers-reduced-motion: reduce) {
    .asst-doc-card,
    .asst-doc-progress-bar,
    .asst-doc-cta {
        transition: none;
    }

    .asst-doc-card:hover,
    .asst-doc-cta:hover,
    .asst-doc-cta:active {
        transform: none;
    }
}
</style>
