<script setup lang="ts">
import { AlertCircle, Check, Loader2, Stethoscope, Ticket, X } from '@lucide/vue';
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

withDefaults(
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
    (e: 'confirm'): void;
}>();

function handleOpenChange(nextOpen: boolean): void {
    emit('update:open', nextOpen);
}
</script>

<template>
    <Dialog :open="open" @update:open="handleOpenChange">
        <DialogContent class="arrival-modal-dialog">
            <DialogHeader class="arrival-modal-head">
                <DialogTitle class="clinic-text-section">
                    Registrar llegada y asignar turno
                </DialogTitle>
                <DialogDescription class="clinic-text-sm">
                    Confirma el ingreso del paciente a sala para otorgarle
                    automáticamente el siguiente turno correlativo disponible.
                </DialogDescription>
            </DialogHeader>

            <div v-if="booking" class="arrival-modal-body">
                <div class="arrival-modal-summary">
                    <div class="arrival-modal-icon" aria-hidden="true">
                        <Ticket :size="22" />
                    </div>
                    <div class="arrival-modal-info">
                        <p class="arrival-modal-patient clinic-text-base mb-0">
                            {{ booking.patientName }}
                        </p>
                        <p class="arrival-modal-meta clinic-text-xs clinic-tabular mb-0">
                            {{ booking.documentId }}
                            <span v-if="booking.patientAgeLabel">
                                · {{ booking.patientAgeLabel }}
                            </span>
                        </p>
                        <p class="arrival-modal-doctor clinic-text-xs mb-0">
                            <Stethoscope :size="13" aria-hidden="true" />
                            <span>
                                {{ booking.doctorName }} ({{ booking.specialtyName }})
                            </span>
                        </p>
                    </div>
                </div>

                <p class="arrival-modal-note clinic-text-xs mb-0">
                    Se marcará la llegada en sala y se asignará automáticamente
                    el siguiente turno correlativo disponible para este médico
                    hoy.
                </p>

                <Transition name="arrival-modal-fade">
                    <div
                        v-if="serverError"
                        role="alert"
                        class="arrival-modal-error clinic-text-xs"
                    >
                        <AlertCircle :size="15" aria-hidden="true" />
                        <span>{{ serverError }}</span>
                    </div>
                </Transition>
            </div>

            <DialogFooter class="arrival-modal-footer">
                <Button
                    type="button"
                    variant="outline"
                    class="arrival-modal-btn"
                    :disabled="isSubmitting"
                    @click="handleOpenChange(false)"
                >
                    <X :size="15" aria-hidden="true" />
                    <span>Cancelar</span>
                </Button>
                <Button
                    type="button"
                    class="arrival-modal-btn"
                    :disabled="isSubmitting || !booking"
                    @click="emit('confirm')"
                >
                    <Loader2
                        v-if="isSubmitting"
                        :size="15"
                        class="arrival-modal-spin"
                        aria-hidden="true"
                    />
                    <Check v-else :size="15" aria-hidden="true" />
                    <span>Confirmar llegada y turno</span>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.arrival-modal-dialog {
    max-width: 29rem;
    width: 100%;
    padding: 1.5rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    box-shadow: var(--clinic-shadow-overlay);
}

.arrival-modal-head {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.arrival-modal-body {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    margin-top: 0.25rem;
}

.arrival-modal-summary {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    padding: 0.9rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
}

.arrival-modal-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.arrival-modal-info {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
    flex: 1 1 0%;
}

.arrival-modal-patient {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.arrival-modal-meta {
    color: var(--bs-secondary-color);
}

.arrival-modal-doctor {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-body-color);
}

.arrival-modal-note {
    padding: 0.7rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-secondary-color);
    line-height: 1.45;
}

.arrival-modal-error {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.65rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    font-weight: 500;
}

.arrival-modal-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
    margin-top: 0.5rem;
}

.arrival-modal-btn {
    min-height: 2.75rem;
    transition:
        background-color 180ms var(--clinic-ease-smooth),
        border-color 180ms var(--clinic-ease-smooth),
        color 180ms var(--clinic-ease-smooth),
        transform 150ms var(--clinic-ease-out);
}

.arrival-modal-btn:hover:not(:disabled) {
    transform: translate3d(0, -1px, 0);
}

.arrival-modal-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.arrival-modal-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.arrival-modal-btn:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.arrival-modal-spin {
    animation: arrivalModalSpin 0.85s linear infinite;
}

@keyframes arrivalModalSpin {
    to {
        transform: rotate(360deg);
    }
}

.arrival-modal-fade-enter-active,
.arrival-modal-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-smooth),
        transform 180ms var(--clinic-ease-out);
}

.arrival-modal-fade-enter-from,
.arrival-modal-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@supports not (backdrop-filter: blur(1px)) {
    .arrival-modal-dialog {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .arrival-modal-dialog {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-motion: reduce) {
    .arrival-modal-btn,
    .arrival-modal-spin,
    .arrival-modal-fade-enter-active,
    .arrival-modal-fade-leave-active {
        transition: none !important;
        animation: none !important;
    }

    .arrival-modal-btn:hover:not(:disabled),
    .arrival-modal-btn:active:not(:disabled) {
        transform: none;
    }
}
</style>
