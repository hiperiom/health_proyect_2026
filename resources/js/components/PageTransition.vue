<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        groupSettings?: boolean;
        fill?: boolean;
    }>(),
    {
        groupSettings: false,
        fill: true,
    },
);

const page = usePage();

const transitionKey = computed<string>(() => {
    const component = page.component || 'page';

    if (props.groupSettings && component.startsWith('settings/')) {
        return 'settings';
    }

    return component;
});
</script>

<template>
    <div
        :key="transitionKey"
        :class="
            fill
                ? 'page-enter d-flex flex-column flex-grow-1 min-h-0'
                : 'page-enter'
        "
    >
        <slot />
    </div>
</template>
