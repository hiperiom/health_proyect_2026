<script setup lang="ts">
import { Check } from '@lucide/vue';
import { reactiveOmit } from '@vueuse/core';
import type { CheckboxRootEmits, CheckboxRootProps } from 'reka-ui';
import { CheckboxIndicator, CheckboxRoot, useForwardPropsEmits } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<
    CheckboxRootProps & { class?: HTMLAttributes['class'] }
>();
const emits = defineEmits<CheckboxRootEmits>();

const delegatedProps = reactiveOmit(props, 'class');
const forwarded = useForwardPropsEmits(delegatedProps, emits);
</script>

<template>
    <CheckboxRoot
        v-slot="slotProps"
        data-slot="checkbox"
        v-bind="forwarded"
        :class="cn('clinic-checkbox', props.class)"
    >
        <CheckboxIndicator
            data-slot="checkbox-indicator"
            class="d-flex align-items-center justify-content-center"
        >
            <slot v-bind="slotProps">
                <Check :size="12" :stroke-width="2.5" />
            </slot>
        </CheckboxIndicator>
    </CheckboxRoot>
</template>
