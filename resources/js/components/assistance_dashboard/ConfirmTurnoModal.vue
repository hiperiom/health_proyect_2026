<script setup lang="ts">
import { AlertTriangle, Check, Loader2, X } from '@lucide/vue';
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
        turnoNumber: number | null;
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
        <DialogContent class="assist-turno-dialog">
            <DialogHeader class="assist-turno-dialog-head">
                <DialogTitle class="clinic-text-section">
                    Confirmar asignación de turno
                </DialogTitle>
                <DialogDescription class="clinic-text-sm">
                    Revisa los datos antes de registrar definitivamente este
                    número en la cola de atención.
                </DialogDescription>
            </DialogHeader>

            <div v-if="booking && turnoNumber !== null" class="assist-turno-dialog-body">
                <div class="assist-turno-preview">
                    <div class="assist-turno-preview-tile">
                        <span class="assist-turno-preview-label">Turno</span>
                        <span class="assist-turno-preview-num clinic-tabular">
                            #{{ turnoNumber }}
                        </span>
                    </div>

                    <div class="assist-turno-preview-info">
                        <p class="assist-turno-preview-patient clinic-text-base mb-0">
                            {{ booking.patientName }}
                        </p>
                        <p class="assist-turno-preview-meta clinic-text-xs clinic-tabular mb-0">
                            {{ booking.documentId }} · {{ booking.formattedTime }}
                        </p>
                        <p class="assist-turno-preview-meta clinic-text-xs mb-0">
                            {{ booking.specialtyName }} · {{ booking.doctorName }}
                        </p>
                    </div>
                </div>

                <div
                    role="alert"
                    class="assist-turno-warning clinic-text-sm"
                >
                    <AlertTriangle
                        :size="18"
                        class="assist-turno-warning-icon"
                        aria-hidden="true"
                    />
                    <div class="assist-turno-warning-copy">
                        <p class="assist-turno-warning-title mb-0">
                            Esta acción no se puede deshacer
                        </p>
                        <p class="assist-turno-warning-desc clinic-text-xs mb-0">
                            Una vez confirmado el
                            <strong class="clinic-tabular">
                                Turno #{{ turnoNumber }}
                            </strong>
                            , quedará bloqueado y solo podrá cambiar si el
                            paciente es marcado como rezagado, reprogramado o
                            cancelado.
                        </p>
                    </div>
                </div>

                <div
                    v-if="serverError"
                    role="alert"
                    class="assist-turno-error clinic-text-xs"
                >
                    {{ serverError }}
                </div>
            </div>

            <DialogFooter class="assist-turno-dialog-footer">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="isSubmitting"
                    @click="handleOpenChange(false)"
                >
                    <X :size="15" aria-hidden="true" />
                    <span>Cancelar</span>
                </Button>
                <Button
                    type="button"
                    :disabled="isSubmitting || turnoNumber === null"
                    @click="emit('confirm')"
                >
                    <Loader2
                        v-if="isSubmitting"
                        :size="15"
                        class="assist-turno-spin"
                        aria-hidden="true"
                    />
                    <Check v-else :size="15" aria-hidden="true" />
                    <span>Confirmar Turno #{{ turnoNumber }}</span>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.assist-turno-dialog {
    max-width: 30rem;
    width: 100%;
    padding: 1.5rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    box-shadow: var(--clinic-shadow-overlay);
}

.assist-turno-dialog-head {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.assist-turno-dialog-body {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    margin-top: 0.25rem;
}

.assist-turno-preview {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 0.9rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
}

.assist-turno-preview-tile {
    display: flex;
    flex-shrink: 0;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-width: 5.25rem;
    padding: 0.55rem 0.75rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
    box-shadow: var(--clinic-shadow-xs);
    line-height: 1;
}

.assist-turno-preview-label {
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    opacity: 0.8;
}

.assist-turno-preview-num {
    margin-top: 0.2rem;
    font-size: var(--clinic-text-page);
    font-weight: 800;
    letter-spacing: -0.03em;
}

.assist-turno-preview-info {
    display: flex;
    min-width: 0;
    flex: 1 1 0%;
    flex-direction: column;
    gap: 0.15rem;
}

.assist-turno-preview-patient {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.assist-turno-preview-meta {
    color: var(--bs-secondary-color);
}

.assist-turno-warning {
    display: flex;
    align-items: flex-start;
    gap: 0.7rem;
    padding: 0.85rem 0.95rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.assist-turno-warning-icon {
    flex-shrink: 0;
    margin-top: 0.1rem;
}

.assist-turno-warning-copy {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.2rem;
}

.assist-turno-warning-title {
    font-weight: 700;
    line-height: 1.25;
}

.assist-turno-warning-desc {
    line-height: 1.4;
    color: var(--bs-warning-text-emphasis);
}

.assist-turno-error {
    padding: 0.65rem 0.85rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    font-weight: 500;
}

.assist-turno-dialog-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
    margin-top: 0.5rem;
}

.assist-turno-spin {
    animation: assistTurnoSpin 0.85s linear infinite;
}

@keyframes assistTurnoSpin {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}

@media (prefers-reduced-motion: reduce) {
    .assist-turno-spin {
        animation: none !important;
    }
}
</style>
