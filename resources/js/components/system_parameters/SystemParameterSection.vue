<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';

withDefaults(
    defineProps<{
        id: string;
        title: string;
        description: string;
        groupBadge?: string;
        summaryText?: string;
        open: boolean;
        isDirty?: boolean;
        hasError?: boolean;
        superuserOnly?: boolean;
        isEmpty?: boolean;
        matchedParams?: string[];
    }>(),
    {
        groupBadge: '',
        summaryText: '',
        isDirty: false,
        hasError: false,
        superuserOnly: false,
        isEmpty: false,
        matchedParams: () => [],
    },
);

const emit = defineEmits<{
    (e: 'toggle'): void;
}>();
</script>

<template>
    <section
        class="card sysparam-acc-card"
        :class="{
            'is-open': open,
            'has-error': hasError,
            'is-dirty': isDirty && !hasError,
            'is-empty': isEmpty,
        }"
    >
        <h2 class="sysparam-acc-heading mb-0">
            <button
                :id="`sysparam-trigger-${id}`"
                type="button"
                class="sysparam-acc-trigger"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-controls="`sysparam-panel-${id}`"
                @click="emit('toggle')"
            >
                <span class="sysparam-acc-main">
                    <span class="sysparam-acc-icon" aria-hidden="true">
                        <slot name="icon" />
                    </span>

                    <span class="sysparam-acc-copy">
                        <span class="sysparam-acc-title-row">
                            <span class="clinic-text-title fw-semibold text-body">
                                {{ title }}
                            </span>
                            <span
                                v-if="superuserOnly"
                                class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 clinic-text-xs fw-semibold"
                            >
                                Solo Superusuario
                            </span>
                            <span
                                v-if="hasError"
                                class="badge rounded-pill text-bg-danger clinic-text-xs fw-semibold"
                            >
                                Revisar
                            </span>
                            <span
                                v-else-if="isDirty"
                                class="badge rounded-pill text-bg-warning text-dark clinic-text-xs fw-semibold"
                            >
                                Sin guardar
                            </span>
                        </span>
                        <span class="clinic-text-xs text-body-secondary">
                            {{ description }}
                        </span>
                        <span
                            v-if="matchedParams.length > 0"
                            class="sysparam-acc-matches"
                        >
                            <span
                                v-for="paramLabel in matchedParams"
                                :key="paramLabel"
                                class="sysparam-acc-match-pill clinic-text-xs"
                            >
                                {{ paramLabel }}
                            </span>
                        </span>
                    </span>
                </span>

                <span class="sysparam-acc-meta">
                    <span
                        v-if="summaryText"
                        class="sysparam-acc-summary clinic-text-xs"
                    >
                        {{ summaryText }}
                    </span>
                    <span
                        v-else-if="groupBadge"
                        class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                    >
                        {{ groupBadge }}
                    </span>

                    <span class="sysparam-acc-chevron" aria-hidden="true">
                        <ChevronDown :size="18" />
                    </span>
                </span>
            </button>
        </h2>

        <div
            :id="`sysparam-panel-${id}`"
            role="region"
            :aria-labelledby="`sysparam-trigger-${id}`"
            class="sysparam-acc-collapse"
            :class="{ 'is-open': open }"
            :aria-hidden="open ? 'false' : 'true'"
        >
            <div class="sysparam-acc-collapse-inner">
                <div class="sysparam-acc-body">
                    <slot />
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.sysparam-acc-card {
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
    overflow: hidden;
    transition:
        border-color 180ms var(--clinic-ease-smooth),
        box-shadow 180ms var(--clinic-ease-smooth);
}

.sysparam-acc-card.is-empty .sysparam-acc-icon {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.sysparam-acc-card.is-empty .sysparam-acc-summary {
    color: var(--bs-secondary-color);
    font-weight: 500;
}

.sysparam-acc-card.is-dirty {
    border-color: var(--bs-warning-border-subtle);
}

.sysparam-acc-card.has-error {
    border-color: var(--bs-danger);
    box-shadow: 0 0 0 1px rgba(var(--bs-danger-rgb), 0.2);
}

.sysparam-acc-heading {
    display: block;
}

.sysparam-acc-trigger {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem 1rem;
    width: 100%;
    min-height: 4.5rem;
    padding: 0.95rem 1.25rem;
    border: 0;
    background-color: transparent;
    color: var(--bs-body-color);
    text-align: start;
    cursor: pointer;
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth);
}

.sysparam-acc-trigger:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.04);
}

.sysparam-acc-trigger:focus-visible {
    outline: 0;
    box-shadow: inset 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.sysparam-acc-trigger:active {
    background-color: rgba(var(--bs-primary-rgb), 0.07);
}

.sysparam-acc-main {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    min-width: 0;
    flex: 1 1 16rem;
}

.sysparam-acc-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.35rem;
    height: 2.35rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.sysparam-acc-copy {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
}

.sysparam-acc-title-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.sysparam-acc-matches {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    margin-top: 0.25rem;
}

.sysparam-acc-match-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.5rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.sysparam-acc-meta {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    margin-inline-start: auto;
    flex-shrink: 0;
}

.sysparam-acc-summary {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.65rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
    font-weight: 600;
    white-space: nowrap;
}

.sysparam-acc-chevron {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    color: var(--bs-secondary-color);
    transition:
        transform 220ms var(--clinic-ease-out),
        background-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth);
}

.sysparam-acc-card.is-open .sysparam-acc-chevron {
    transform: rotate(180deg);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.sysparam-acc-collapse {
    display: grid;
    grid-template-rows: 0fr;
    opacity: 0;
    visibility: hidden;
    transition:
        grid-template-rows 240ms var(--clinic-ease-out),
        opacity 200ms var(--clinic-ease-smooth),
        visibility 240ms;
}

.sysparam-acc-collapse.is-open {
    grid-template-rows: 1fr;
    opacity: 1;
    visibility: visible;
}

.sysparam-acc-collapse-inner {
    overflow: hidden;
    min-height: 0;
}

.sysparam-acc-body {
    border-top: 1px solid var(--bs-border-color);
    padding: 1.25rem;
}

@media (max-width: 575.98px) {
    .sysparam-acc-trigger {
        padding: 0.85rem 1rem;
    }

    .sysparam-acc-body {
        padding: 1rem;
    }

    .sysparam-acc-meta {
        width: 100%;
        justify-content: space-between;
        margin-inline-start: 0;
        padding-inline-start: 3.2rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .sysparam-acc-card,
    .sysparam-acc-trigger,
    .sysparam-acc-chevron,
    .sysparam-acc-collapse {
        transition: none;
    }
}

@media (prefers-reduced-transparency: reduce) {
    .sysparam-acc-card {
        background-color: var(--bs-body-bg);
        backdrop-filter: none;
    }
}
</style>
