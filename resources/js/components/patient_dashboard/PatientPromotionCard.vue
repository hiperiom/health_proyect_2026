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
        class="card clinic-glass-surface patient-promo-card rounded-4 d-flex flex-column"
        :class="{ 'is-featured': props.promotion.isFeatured }"
    >
        <span class="patient-promo-bar" aria-hidden="true" />

        <div class="d-flex align-items-center justify-content-between gap-2">
            <span
                class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle patient-promo-badge clinic-text-xs fw-semibold"
            >
                {{ props.promotion.badgeLabel }}
            </span>
        </div>

        <div class="d-flex flex-column gap-2 patient-promo-body">
            <span class="patient-promo-icon-box" aria-hidden="true">
                <component :is="resolvedIcon" :size="19" />
            </span>

            <div class="d-flex flex-column gap-1">
                <h3
                    class="clinic-text-title fw-semibold text-body mb-0 patient-promo-title"
                    :title="props.promotion.title"
                >
                    {{ props.promotion.title }}
                </h3>
                <p
                    class="clinic-text-sm text-body-secondary mb-0 patient-promo-desc"
                    :title="props.promotion.description"
                >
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
    --promo-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    position: relative;
    overflow: hidden;
    height: 100%;
    padding: 1rem 0.875rem;
    gap: 0.75rem;
    background: var(--clinic-glass-surface-bg);
    border: 1px solid var(--clinic-glass-surface-border);
    box-shadow:
        var(--clinic-shadow-glass),
        inset 0 1px 0 var(--clinic-glass-specular);
    -webkit-backdrop-filter: blur(14px) saturate(135%);
    backdrop-filter: blur(14px) saturate(135%);
    animation: patient-promo-enter 320ms var(--promo-ease-spring)
        calc(50ms + var(--card-index, 0) * 45ms) both;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform 210ms var(--promo-ease-spring),
        box-shadow 220ms var(--clinic-ease-out);
}

@supports not (backdrop-filter: blur(1px)) {
    .patient-promo-card {
        background: var(--clinic-glass-overlay-bg);
    }
}

.patient-promo-card:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.38);
    box-shadow:
        0 14px 32px rgba(var(--bs-body-color-rgb), 0.08),
        inset 0 1px 0 var(--clinic-glass-specular);
    transform: translate3d(0, -3px, 0);
}

.patient-promo-bar {
    position: absolute;
    inset-inline: 0;
    top: 0;
    height: 3px;
    background: linear-gradient(90deg, var(--bs-primary), var(--clinic-banner-start));
    transform: scaleX(0);
    transform-origin: center;
    opacity: 0;
    transition:
        transform 240ms var(--promo-ease-spring),
        opacity 180ms var(--clinic-ease-out);
}

.patient-promo-card:hover .patient-promo-bar,
.patient-promo-card.is-featured .patient-promo-bar {
    transform: scaleX(1);
    opacity: 1;
}

.patient-promo-badge {
    width: fit-content;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    padding: 0.25rem 0.625rem;
    letter-spacing: 0.02em;
}

.patient-promo-body {
    flex: 1 1 auto;
    min-width: 0;
}

.patient-promo-icon-box {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.125rem;
    height: 2.125rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    transition: transform 200ms var(--promo-ease-spring);
}

.patient-promo-card:hover .patient-promo-icon-box {
    transform: scale(1.06);
}

.patient-promo-title {
    line-height: 1.28;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
    min-height: calc(1.28em * 2);
}

.patient-promo-desc {
    line-height: 1.42;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
    height: calc(1.42em * 2);
}

.patient-promo-cta-primary {
    background-color: var(--clinic-banner-start);
    border-color: var(--clinic-banner-start);
    color: var(--clinic-primary-fg);
    min-height: 2.375rem;
    padding: 0.475rem 0.65rem;
    font-size: 0.8125rem;
    border-radius: var(--bs-border-radius);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform 160ms var(--promo-ease-spring),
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
    min-height: 2.375rem;
    padding: 0.475rem 0.65rem;
    font-size: 0.8125rem;
    border-radius: var(--bs-border-radius);
    box-shadow: var(--clinic-shadow-2xs);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform 160ms var(--promo-ease-spring),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-promo-cta-outline:hover:not(:disabled) {
    border-color: rgba(var(--bs-primary-rgb), 0.42);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

@media (min-width: 640px) {
    .patient-promo-card {
        padding: 1.35rem;
        gap: 0.9rem;
    }

    .patient-promo-badge {
        padding: 0.3rem 0.7rem;
    }

    .patient-promo-icon-box {
        width: 2.5rem;
        height: 2.5rem;
    }

    .patient-promo-cta-primary,
    .patient-promo-cta-outline {
        min-height: 2.625rem;
        padding: 0.575rem 1rem;
        font-size: var(--clinic-text-sm);
    }
}

@keyframes patient-promo-enter {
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
    .patient-promo-card {
        animation: none;
    }

    .patient-promo-card,
    .patient-promo-bar,
    .patient-promo-icon-box,
    .patient-promo-cta-primary,
    .patient-promo-cta-outline {
        transition: none;
    }

    .patient-promo-card:hover,
    .patient-promo-card:hover .patient-promo-icon-box,
    .patient-promo-cta-primary:active:not(:disabled),
    .patient-promo-cta-outline:active:not(:disabled) {
        transform: none;
    }
}
</style>
