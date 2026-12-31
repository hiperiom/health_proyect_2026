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
import DialogOverlay from './DialogOverlay.vue';

defineOptions({
    inheritAttrs: false,
});

const props = withDefaults(
    defineProps<
        DialogContentProps & {
            class?: HTMLAttributes['class'];
            showCloseButton?: boolean;
        }
    >(),
    {
        showCloseButton: true,
    },
);
const emits = defineEmits<DialogContentEmits>();

const delegatedProps = reactiveOmit(props, 'class', 'showCloseButton');
const forwarded = useForwardPropsEmits(delegatedProps, emits);
</script>

<template>
    <DialogPortal>
        <DialogOverlay />
        <DialogContent
            data-slot="dialog-content"
            v-bind="{ ...$attrs, ...forwarded }"
            :class="cn('clinic-dialog-panel', props.class)"
        >
            <div class="clinic-dialog-grab-handle" aria-hidden="true" />
            <slot />

            <DialogClose
                v-if="showCloseButton"
                data-slot="dialog-close"
                class="clinic-close-icon-btn"
                aria-label="Cerrar diálogo"
            >
                <X :size="16" aria-hidden="true" />
                <span class="visually-hidden">Cerrar</span>
            </DialogClose>
        </DialogContent>
    </DialogPortal>
</template>
