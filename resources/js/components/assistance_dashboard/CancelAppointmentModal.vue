<script setup lang="ts">
import { AlertCircle } from '@lucide/vue';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { AssistanceBookingItem } from '@/types/assistance_dashboard';

const props = withDefaults(
    defineProps<{
        open: boolean;
        booking: AssistanceBookingItem | null;
        isSubmitting?: boolean;
        serverError?: string | null;
    }>(),
    {
        isSubmitting: false,
        serverError: null,
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'submit', reason: string): void;
}>();

const COMMON_CANCELLATION_REASONS = [
    'Solicitud del paciente',
    'Paciente no se presentó',
    'Falta de cobertura o clave de seguro',
    'Médico no disponible por contingencia',
    'Cita duplicada o error de agendamiento',
    'Paciente reprogramó por otra vía',
];

const reason = ref('');
const reasonTextareaRef = ref<HTMLTextAreaElement | null>(null);
const localError = ref<string | null>(null);

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            reason.value = '';
            localError.value = null;
        }
    },
);

function selectPresetReason(preset: string): void {
    reason.value = preset;
    localError.value = null;
    reasonTextareaRef.value?.focus();
}

function handleSubmit(): void {
    const trimmed = reason.value.trim();

    if (trimmed.length < 3) {
        localError.value =
            'Debe indicar un motivo de cancelación de al menos 3 caracteres.';

        return;
    }

    localError.value = null;
    emit('submit', trimmed);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="assist-modal-content">
            <DialogHeader>
                <DialogTitle class="clinic-text-title">
                    Cancelar cita médica
                </DialogTitle>
                <DialogDescription class="clinic-text-sm">
                    Registra el motivo obligatorio de la cancelación. Se
                    conservará la auditoría del usuario y la fecha/hora exacta.
                </DialogDescription>
            </DialogHeader>

            <form class="assist-modal-form" @submit.prevent="handleSubmit">
                <div v-if="booking" class="assist-modal-summary">
                    <p class="assist-summary-title clinic-text-sm mb-0">
                        {{ booking.patientName }}
                        <span class="assist-summary-doc clinic-tabular">
                            · {{ booking.documentId }}
                        </span>
                    </p>
                    <p class="assist-summary-meta clinic-text-xs mb-0">
                        {{ booking.specialtyName }} · {{ booking.doctorName }} ·
                        <span class="clinic-tabular">
                            {{ booking.formattedTime }}
                        </span>
                    </p>
                </div>

                <div class="assist-field-group">
                    <span class="clinic-text-xs assist-presets-label">
                        Motivos frecuentes
                    </span>
                    <div
                        class="assist-presets-group"
                        role="group"
                        aria-label="Motivos frecuentes de cancelación"
                    >
                        <button
                            v-for="preset in COMMON_CANCELLATION_REASONS"
                            :key="preset"
                            type="button"
                            class="assist-preset-chip clinic-text-xs"
                            :class="{
                                'is-selected': reason.trim() === preset,
                            }"
                            :aria-pressed="reason.trim() === preset"
                            :disabled="isSubmitting"
                            @click="selectPresetReason(preset)"
                        >
                            {{ preset }}
                        </button>
                    </div>
                </div>

                <div class="assist-field-group">
                    <label
                        for="cancel-booking-reason"
                        class="form-label clinic-text-sm assist-field-label"
                    >
                        Motivo de cancelación
                        <span class="assist-required-mark" aria-hidden="true">
                            *
                        </span>
                    </label>
                    <textarea
                        id="cancel-booking-reason"
                        ref="reasonTextareaRef"
                        v-model="reason"
                        name="reason"
                        rows="3"
                        maxlength="255"
                        required
                        class="form-control assist-reason-textarea"
                        placeholder="Selecciona un motivo frecuente o escribe uno manualmente..."
                        :disabled="isSubmitting"
                        :aria-invalid="Boolean(localError || serverError)"
                    ></textarea>
                    <div class="assist-field-footer clinic-text-xs">
                        <span>Obligatorio (mín. 3 caracteres)</span>
                        <span class="clinic-tabular">
                            {{ reason.length }}/255
                        </span>
                    </div>
                </div>

                <Transition name="assist-alert">
                    <div
                        v-if="localError || serverError"
                        role="alert"
                        class="assist-modal-alert clinic-text-xs"
                    >
                        <AlertCircle :size="15" aria-hidden="true" />
                        <span>{{ localError || serverError }}</span>
                    </div>
                </Transition>

                <DialogFooter class="assist-modal-actions">
                    <Button
                        type="button"
                        variant="outline"
                        class="assist-modal-btn"
                        :disabled="isSubmitting"
                        @click="emit('update:open', false)"
                    >
                        Cerrar
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        class="assist-modal-btn"
                        :disabled="isSubmitting"
                    >
                        {{ isSubmitting ? 'Guardando...' : 'Guardar' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.assist-modal-content {
    max-width: 30rem;
}

.assist-modal-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.assist-modal-summary {
    padding: 0.75rem 0.875rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
}

.assist-summary-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.assist-summary-doc {
    font-weight: 400;
    color: var(--bs-secondary-color);
}

.assist-summary-meta {
    margin-top: 0.2rem;
    color: var(--bs-secondary-color);
}

.assist-field-group {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.assist-field-label {
    margin-bottom: 0;
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.assist-required-mark {
    color: var(--bs-danger-text-emphasis);
}

.assist-presets-label {
    font-weight: 600;
    color: var(--bs-secondary-color);
}

.assist-presets-group {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.assist-preset-chip {
    display: inline-flex;
    align-items: center;
    min-height: 2rem;
    padding: 0.25rem 0.65rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    font-weight: 500;
    line-height: 1.25;
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.assist-preset-chip:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-preset-chip:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-preset-chip:active:not(:disabled) {
    transform: scale(0.97);
}

.assist-preset-chip.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.assist-preset-chip:disabled {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    opacity: 1;
}

.assist-reason-textarea {
    background-color: var(--clinic-input-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    resize: vertical;
}

.assist-reason-textarea:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-reason-textarea:disabled {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    opacity: 1;
}

.assist-field-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    color: var(--bs-secondary-color);
}

.assist-modal-alert {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.65rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-modal-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
}

.assist-modal-btn {
    min-height: 2.5rem;
}

.assist-alert-enter-active,
.assist-alert-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.assist-alert-enter-from,
.assist-alert-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .assist-preset-chip,
    .assist-alert-enter-active,
    .assist-alert-leave-active {
        transition: none !important;
    }

    .assist-preset-chip:active:not(:disabled) {
        transform: none;
    }
}
</style>
