<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        length?: number;
        disabled?: boolean;
        invalid?: boolean;
        describedBy?: string;
        inputId?: string;
        autofocus?: boolean;
    }>(),
    {
        length: 6,
        disabled: false,
        invalid: false,
        describedBy: undefined,
        inputId: 'otp-code',
        autofocus: true,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
    (e: 'complete', value: string): void;
}>();

const inputRefs = ref<Array<HTMLInputElement | null>>([]);

const digits = computed<string[]>(() => {
    const clean = props.modelValue.replace(/\D/g, '').slice(0, props.length);

    return Array.from({ length: props.length }, (_, index) => clean[index] ?? '');
});

function setRef(element: unknown, index: number): void {
    inputRefs.value[index] =
        element instanceof HTMLInputElement ? element : null;
}

function focusIndex(index: number): void {
    const bounded = Math.max(0, Math.min(props.length - 1, index));
    void nextTick(() => {
        const target = inputRefs.value[bounded];
        target?.focus();
        target?.select();
    });
}

function updateValue(nextDigits: string[]): void {
    const normalized = nextDigits
        .map((char) => char.replace(/\D/g, '').slice(0, 1))
        .join('')
        .slice(0, props.length);

    emit('update:modelValue', normalized);

    if (normalized.length === props.length) {
        emit('complete', normalized);
    }
}

function handleInput(index: number, event: Event): void {
    const target = event.target as HTMLInputElement;
    const rawDigits = target.value.replace(/\D/g, '');

    if (rawDigits.length === 0) {
        const next = [...digits.value];
        next[index] = '';
        updateValue(next);

        return;
    }

    const next = [...digits.value];

    if (rawDigits.length > 1) {
        const pasted = rawDigits.slice(0, props.length);

        for (let i = 0; i < props.length; i += 1) {
            next[i] = pasted[i] ?? '';
        }

        updateValue(next);
        focusIndex(Math.min(pasted.length, props.length - 1));

        return;
    }

    next[index] = rawDigits[0];
    updateValue(next);

    if (index < props.length - 1) {
        focusIndex(index + 1);
    }
}

function handlePaste(event: ClipboardEvent): void {
    if (props.disabled) {
        return;
    }

    event.preventDefault();

    const text = event.clipboardData?.getData('text') ?? '';
    const pasted = text.replace(/\D/g, '').slice(0, props.length);

    if (pasted.length === 0) {
        return;
    }

    const next = Array.from(
        { length: props.length },
        (_, index) => pasted[index] ?? '',
    );

    updateValue(next);
    focusIndex(Math.min(pasted.length, props.length - 1));
}

function handleKeydown(index: number, event: KeyboardEvent): void {
    if (props.disabled) {
        return;
    }

    if (event.key === 'Backspace') {
        if (digits.value[index] === '' && index > 0) {
            event.preventDefault();
            const next = [...digits.value];
            next[index - 1] = '';
            updateValue(next);
            focusIndex(index - 1);
        }

        return;
    }

    if (event.key === 'ArrowLeft') {
        event.preventDefault();
        focusIndex(index - 1);

        return;
    }

    if (event.key === 'ArrowRight') {
        event.preventDefault();
        focusIndex(index + 1);

        return;
    }

    if (event.key === 'Home') {
        event.preventDefault();
        focusIndex(0);

        return;
    }

    if (event.key === 'End') {
        event.preventDefault();
        focusIndex(props.length - 1);
    }
}

function handleFocus(event: FocusEvent): void {
    const target = event.target as HTMLInputElement;
    target.select();
}

onMounted(() => {
    if (props.autofocus && !props.disabled) {
        focusIndex(0);
    }
});

defineExpose({
    focus: () => focusIndex(0),
});
</script>

<template>
    <div
        class="clinic-otp-group"
        role="group"
        :aria-label="`Código de verificación de ${length} dígitos`"
        :aria-invalid="invalid || undefined"
    >
        <input
            v-for="(digit, index) in digits"
            :id="index === 0 ? inputId : `${inputId}-${index}`"
            :key="index"
            :ref="(el) => setRef(el, index)"
            type="text"
            inputmode="numeric"
            pattern="[0-9]*"
            maxlength="1"
            :value="digit"
            :autocomplete="index === 0 ? 'one-time-code' : 'off'"
            :disabled="disabled"
            :aria-label="`Dígito ${index + 1} de ${length}`"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            :class="[
                'clinic-otp-slot',
                {
                    'clinic-otp-slot--filled': digit !== '',
                    'clinic-otp-slot--invalid': invalid,
                },
            ]"
            :data-test="`otp-slot-${index}`"
            @input="handleInput(index, $event)"
            @paste="handlePaste"
            @keydown="handleKeydown(index, $event)"
            @focus="handleFocus"
        />
    </div>
</template>

<style scoped>
.clinic-otp-group {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: clamp(0.4rem, 1.4vw, 0.7rem);
    width: 100%;
    min-width: 0;
}

.clinic-otp-slot {
    width: 100%;
    min-width: 0;
    height: clamp(3rem, 2.75rem + 0.9vw, 3.625rem);
    border-radius: 0.75rem;
    border: 1.5px solid var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    text-align: center;
    font-size: clamp(1.25rem, 1.1rem + 0.45vw, 1.5rem);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    caret-color: var(--bs-primary);
    box-shadow: var(--clinic-shadow-xs);
    transition:
        border-color 160ms var(--clinic-ease-out),
        background-color 160ms var(--clinic-ease-out),
        box-shadow 180ms var(--clinic-ease-out),
        transform 140ms var(--clinic-ease-out);
}

.clinic-otp-slot--filled {
    border-color: color-mix(
        in srgb,
        var(--bs-primary) 55%,
        var(--clinic-input-border)
    );
    background-color: var(--clinic-surface);
}

.clinic-otp-slot:hover:not(:focus):not(:disabled) {
    border-color: rgba(var(--bs-primary-rgb), 0.55);
}

.clinic-otp-slot:focus,
.clinic-otp-slot:focus-visible {
    outline: none;
    background-color: var(--clinic-surface);
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
    transform: translate3d(0, -1px, 0);
}

.clinic-otp-slot:active:not(:disabled) {
    transform: scale(0.975);
}

.clinic-otp-slot--invalid {
    border-color: var(--bs-danger);
    background-color: color-mix(
        in srgb,
        var(--bs-danger-bg-subtle) 35%,
        var(--clinic-input-bg)
    );
}

.clinic-otp-slot--invalid:hover:not(:focus):not(:disabled) {
    border-color: var(--bs-danger);
}

.clinic-otp-slot--invalid:focus,
.clinic-otp-slot--invalid:focus-visible {
    border-color: var(--bs-danger);
    box-shadow: 0 0 0 3px rgba(var(--bs-danger-rgb), 0.28);
}

.clinic-otp-slot:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
    cursor: not-allowed;
    transform: none;
}

@media (prefers-reduced-motion: reduce) {
    .clinic-otp-slot {
        transition: none;
    }

    .clinic-otp-slot:focus,
    .clinic-otp-slot:focus-visible,
    .clinic-otp-slot:active:not(:disabled) {
        transform: none;
    }
}
</style>
