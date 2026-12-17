<script setup lang="ts">
import {
    CalendarCheck2,
    FlaskConical,
    HeartPulse,
    ShieldCheck,
    Sparkles,
    Stethoscope,
    Tag,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import type { PatientDashboardPromotion } from '@/types/patient_dashboard';

const props = withDefaults(
    defineProps<{
        promotion: PatientDashboardPromotion;
        previewMode?: boolean;
    }>(),
    {
        previewMode: false,
    },
);

const emit = defineEmits<{
    select: [promotion: PatientDashboardPromotion];
}>();

const ICON_MAP: Record<string, Component> = {
    'heart-pulse': HeartPulse,
    'flask-conical': FlaskConical,
    stethoscope: Stethoscope,
    video: Video,
    'calendar-check': CalendarCheck2,
    'shield-check': ShieldCheck,
    sparkles: Sparkles,
    tag: Tag,
};

const resolvedIcon = computed<Component>(
    () => ICON_MAP[props.promotion.icon] ?? HeartPulse,
);

const isPrimaryCta = computed(() => props.promotion.ctaVariant !== 'outline');
</script>

<template>
    <article
        class="card clinic-glass-surface patient-promo-card rounded-4 p-4 d-flex flex-column gap-3"
        :class="{ 'is-featured': props.promotion.isFeatured }"
    >
        <div class="d-flex align-items-center justify-content-between gap-2">
            <span
                class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle patient-promo-badge clinic-text-xs fw-semibold"
            >
                {{ props.promotion.badgeLabel }}
            </span>
        </div>

        <div class="d-flex flex-column gap-2">
            <span class="patient-promo-icon-box" aria-hidden="true">
                <component :is="resolvedIcon" :size="20" />
            </span>

            <div class="d-flex flex-column gap-1">
                <h3 class="clinic-text-title fw-semibold text-body mb-0">
                    {{ props.promotion.title }}
                </h3>
                <p class="clinic-text-sm text-body-secondary mb-0">
                    {{ props.promotion.description }}
                </p>
            </div>
        </div>

        <button
            type="button"
            class="btn w-100 fw-semibold clinic-text-sm mt-auto"
            :class="
                isPrimaryCta
                    ? 'patient-promo-cta-primary'
                    : 'patient-promo-cta-outline'
            "
            :disabled="props.previewMode"
            @click="emit('select', props.promotion)"
        >
            {{ props.promotion.ctaLabel }}
        </button>
    </article>
</template>

<style scoped>
.patient-promo-card {
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-promo-card:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.36);
    transform: translateY(-2px);
}

.patient-promo-badge {
    width: fit-content;
    padding: 0.3rem 0.7rem;
    letter-spacing: 0.02em;
}

.patient-promo-icon-box {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-promo-cta-primary {
    background-color: var(--clinic-banner-start);
    border-color: var(--clinic-banner-start);
    color: var(--clinic-primary-fg);
    padding: 0.575rem 1rem;
    border-radius: var(--bs-border-radius);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-promo-cta-primary:hover:not(:disabled) {
    background-color: var(--clinic-banner-end);
    border-color: var(--clinic-banner-end);
    color: var(--clinic-primary-fg);
}

.patient-promo-cta-primary:active:not(:disabled),
.patient-promo-cta-outline:active:not(:disabled) {
    transform: scale(0.98);
}

.patient-promo-cta-primary:focus-visible,
.patient-promo-cta-outline:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-promo-cta-outline {
    background-color: var(--clinic-surface);
    border: 1px solid var(--clinic-glass-surface-border);
    color: var(--bs-body-color);
    padding: 0.575rem 1rem;
    border-radius: var(--bs-border-radius);
    box-shadow: var(--clinic-shadow-2xs);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-promo-cta-outline:hover:not(:disabled) {
    border-color: rgba(var(--bs-primary-rgb), 0.42);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

@media (prefers-reduced-motion: reduce) {
    .patient-promo-card,
    .patient-promo-cta-primary,
    .patient-promo-cta-outline {
        transition: none;
    }

    .patient-promo-card:hover,
    .patient-promo-cta-primary:active:not(:disabled),
    .patient-promo-cta-outline:active:not(:disabled) {
        transform: none;
    }
}
</style>
