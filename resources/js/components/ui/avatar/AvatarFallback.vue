<script setup lang="ts">
import { reactiveOmit } from '@vueuse/core';
import type { AvatarFallbackProps } from 'reka-ui';
import { AvatarFallback } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<
    AvatarFallbackProps & { class?: HTMLAttributes['class'] }
>();

const delegatedProps = reactiveOmit(props, 'class');
</script>

<template>
    <AvatarFallback
        data-slot="avatar-fallback"
        v-bind="delegatedProps"
        :class="
            cn(
                'd-flex w-100 h-100 align-items-center justify-content-center rounded-circle bg-body-secondary text-body-emphasis fw-semibold',
                props.class,
            )
        "
    >
        <slot />
    </AvatarFallback>
</template>
