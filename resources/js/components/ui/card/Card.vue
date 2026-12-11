<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div
        data-slot="card"
        :class="cn('card d-flex flex-column gap-3 py-3', props.class)"
    >
        <slot />
    </div>
</template>
