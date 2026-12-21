<script setup lang="ts">
import type { LinkComponentBaseProps, Method } from '@inertiajs/core';
import { Link } from '@inertiajs/vue3';

type Props = {
    href: LinkComponentBaseProps['href'];
    tabindex?: number;
    method?: Method;
    as?: string;
};

defineProps<Props>();
</script>

<template>
    <Link
        :href="href"
        :tabindex="tabindex"
        :method="method"
        :as="as"
        class="clinic-text-link"
    >
        <slot />
    </Link>
</template>

<style scoped>
:where(.clinic-text-link) {
    color: var(--bs-primary-text-emphasis);
    text-decoration: underline;
    text-decoration-color: color-mix(in srgb, currentColor 38%, transparent);
    text-underline-offset: 0.25em;
    border-radius: 0.25rem;
    transition:
        color 160ms var(--clinic-ease-out),
        text-decoration-color 160ms var(--clinic-ease-out),
        opacity 120ms var(--clinic-ease-out);
}

:where(.clinic-text-link):hover {
    text-decoration-color: currentColor;
    color: var(--bs-body-color);
}

:where(.clinic-text-link):focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

:where(.clinic-text-link):active {
    opacity: 0.82;
}

@media (prefers-reduced-motion: reduce) {
    :where(.clinic-text-link) {
        transition: none;
    }
}
</style>
