<script setup lang="ts">
import { X } from '@lucide/vue';
import { reactiveOmit } from '@vueuse/core';
import type { DialogContentEmits, DialogContentProps } from 'reka-ui';
import {
    DialogClose,
    DialogContent,
    DialogPortal,
    useForwardPropsEmits,
} from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
import SheetOverlay from './SheetOverlay.vue';

interface SheetContentProps extends DialogContentProps {
    class?: HTMLAttributes['class'];
    side?: 'top' | 'right' | 'bottom' | 'left';
}

defineOptions({
    inheritAttrs: false,
});

const props = withDefaults(defineProps<SheetContentProps>(), {
    side: 'right',
});
const emits = defineEmits<DialogContentEmits>();

const delegatedProps = reactiveOmit(props, 'class', 'side');
const forwarded = useForwardPropsEmits(delegatedProps, emits);
</script>

<template>
    <DialogPortal>
        <SheetOverlay />
        <DialogContent
            data-slot="sheet-content"
            :data-side="side"
            :class="cn('clinic-sheet-panel gap-3', props.class)"
            v-bind="{ ...$attrs, ...forwarded }"
        >
            <div
                v-if="side === 'right' || side === 'bottom'"
                class="clinic-sheet-grab-handle d-md-none"
                aria-hidden="true"
            />
            <slot />

            <DialogClose
                class="clinic-close-icon-btn"
                aria-label="Cerrar panel"
            >
                <X :size="16" aria-hidden="true" />
                <span class="visually-hidden">Cerrar</span>
            </DialogClose>
        </DialogContent>
    </DialogPortal>
</template>
