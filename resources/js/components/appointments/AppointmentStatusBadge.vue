<script setup lang="ts">
import { computed } from 'vue';
import {
    resolveAppointmentStatusIcon,
    resolveAppointmentStatusTone,
} from '@/lib/appointmentStatus';

const props = withDefaults(
    defineProps<{
        label: string;
        status?: string | null;
        tone?: string | null;
        size?: 'sm' | 'md';
        iconSize?: number;
    }>(),
    {
        status: null,
        tone: null,
        size: 'md',
        iconSize: undefined,
    },
);

const resolvedTone = computed(() =>
    resolveAppointmentStatusTone(props.tone, props.status),
);

const statusIcon = computed(() =>
    resolveAppointmentStatusIcon(props.status, props.label),
);

const resolvedIconSize = computed(
    () => props.iconSize ?? (props.size === 'sm' ? 12 : 13),
);
</script>

<template>
    <span
        class="appt-status-badge clinic-text-xs"
        :class="[
            `appt-status-badge--${resolvedTone}`,
            { 'appt-status-badge--sm': size === 'sm' },
        ]"
    >
        <component
            :is="statusIcon"
            :size="resolvedIconSize"
            :stroke-width="2"
            class="appt-status-badge__icon"
            aria-hidden="true"
        />
        <span class="appt-status-badge__label">{{ label }}</span>
    </span>
</template>

<style scoped>
.appt-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    max-width: 100%;
    padding: 0.2rem 0.6rem;
    border-radius: 9999px;
    border: 1px solid transparent;
    font-weight: 600;
    line-height: 1.25;
    white-space: nowrap;
    vertical-align: middle;
}

.appt-status-badge--sm {
    gap: 0.26rem;
    padding: 0.14rem 0.5rem;
}

.appt-status-badge__icon {
    flex-shrink: 0;
}

.appt-status-badge__label {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}

.appt-status-badge--primary {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.appt-status-badge--success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.appt-status-badge--warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.appt-status-badge--danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.appt-status-badge--info {
    background-color: var(--bs-info-bg-subtle);
    border-color: var(--bs-info-border-subtle);
    color: var(--bs-info-text-emphasis);
}

.appt-status-badge--neutral {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

@media (max-width: 575.98px) {
    .appt-status-badge {
        gap: 0.26rem;
        padding: 0.175rem 0.5rem;
    }
}

@media (min-width: 768px) {
    .appt-status-badge {
        gap: 0.35rem;
        padding: 0.22rem 0.65rem;
    }

    .appt-status-badge--sm {
        gap: 0.28rem;
        padding: 0.15rem 0.55rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .appt-status-badge {
        transition: none;
    }
}
</style>
