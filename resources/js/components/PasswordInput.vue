<script setup lang="ts">
import { Eye, EyeOff } from '@lucide/vue';
import { ref, useTemplateRef } from 'vue';
import type { HTMLAttributes } from 'vue';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();

const showPassword = ref(false);
const inputRef = useTemplateRef('inputRef');

defineExpose({
    $el: inputRef,
    focus: () => inputRef.value?.$el?.focus(),
});
</script>

<template>
    <div class="clinic-password-wrap">
        <Input
            ref="inputRef"
            :type="showPassword ? 'text' : 'password'"
            :class="cn('clinic-password-input', props.class)"
            v-bind="$attrs"
        />
        <button
            type="button"
            class="clinic-password-toggle"
            :aria-label="
                showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'
            "
            :aria-pressed="showPassword"
            :tabindex="-1"
            @click="showPassword = !showPassword"
        >
            <EyeOff
                v-if="showPassword"
                class="clinic-password-icon"
                aria-hidden="true"
            />
            <Eye v-else class="clinic-password-icon" aria-hidden="true" />
        </button>
    </div>
</template>

<style scoped>
:where(.clinic-password-wrap) {
    position: relative;
    width: 100%;
    min-width: 0;
}

:where(.clinic-password-input) {
    width: 100%;
    padding-inline-end: 2.875rem;
}

:where(.clinic-password-toggle) {
    position: absolute;
    inset-block: 0;
    inset-inline-end: 0;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.75rem;
    min-height: 2.75rem;
    padding: 0;
    border: 0;
    border-start-end-radius: var(--bs-border-radius);
    border-end-end-radius: var(--bs-border-radius);
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        color 160ms var(--clinic-ease-out),
        background-color 160ms var(--clinic-ease-out),
        transform 120ms var(--clinic-ease-out);
}

:where(.clinic-password-toggle):hover:not(:disabled) {
    color: var(--bs-body-color);
    background-color: color-mix(in srgb, var(--bs-body-color) 6%, transparent);
}

:where(.clinic-password-toggle):active:not(:disabled) {
    transform: scale(0.95);
}

:where(.clinic-password-toggle):focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

:where(.clinic-password-toggle):disabled {
    cursor: not-allowed;
    color: var(--bs-secondary-color);
    opacity: 0.72;
}

:where(.clinic-password-icon) {
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
}

@media (prefers-reduced-motion: reduce) {
    :where(.clinic-password-toggle) {
        transition: none;
    }

    :where(.clinic-password-toggle):active:not(:disabled) {
        transform: none;
    }
}
</style>
