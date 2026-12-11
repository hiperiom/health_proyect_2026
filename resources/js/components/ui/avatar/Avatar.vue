<script setup lang="ts">
import { AvatarRoot } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <AvatarRoot
        data-slot="avatar"
        :class="cn('clinic-avatar', props.class)"
    >
        <slot />
    </AvatarRoot>
</template>
