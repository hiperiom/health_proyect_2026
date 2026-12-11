<script setup lang="ts">
import { reactiveOmit } from '@vueuse/core';
import type { LabelProps } from 'reka-ui';
import { Label } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<
    LabelProps & { class?: HTMLAttributes['class'] }
>();

const delegatedProps = reactiveOmit(props, 'class');
</script>

<template>
    <Label
        data-slot="label"
        v-bind="delegatedProps"
        :class="
            cn(
                'form-label mb-0 d-inline-flex align-items-center gap-2 small fw-medium user-select-none',
                props.class,
            )
        "
    >
        <slot />
    </Label>
</template>
