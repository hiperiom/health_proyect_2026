<script lang="ts" setup>
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <ol
        data-slot="breadcrumb-list"
        :class="
            cn(
                'breadcrumb mb-0 d-flex flex-wrap align-items-center gap-1 small text-body-secondary',
                props.class,
            )
        "
    >
        <slot />
    </ol>
</template>
