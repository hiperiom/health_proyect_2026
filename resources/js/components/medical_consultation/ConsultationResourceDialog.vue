<script setup lang="ts">
import {
    Camera,
    CheckCircle2,
    FileText,
    FlaskConical,
    FolderOpen,
    Image as ImageIcon,
    Pill,
} from '@lucide/vue';
import type { Component } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    ConsultationResourceKey,
    ConsultationResourceMeta,
    ConsultationResourceRecord,
    StructuredCertificate,
    StructuredLabOrder,
    StructuredPrescription,
    StructuredPrescriptionItem,
} from '@/types/medical_consultation';
import ConsultationResourcePanel from './ConsultationResourcePanel.vue';

withDefaults(
    defineProps<{
        open: boolean;
        resource: ConsultationResourceMeta | null;
        records: ConsultationResourceRecord[];
        allergies?: string[];
        prescriptions?: StructuredPrescription[];
        labOrders?: StructuredLabOrder[];
        certificates?: StructuredCertificate[];
        defaultDiagnosisCode?: string;
        defaultDiagnosisName?: string;
        readonly?: boolean;
        savingRx?: boolean;
        savingLab?: boolean;
        savingCert?: boolean;
    }>(),
    {
        allergies: () => [],
        prescriptions: () => [],
        labOrders: () => [],
        certificates: () => [],
        defaultDiagnosisCode: '',
        defaultDiagnosisName: '',
        readonly: false,
        savingRx: false,
        savingLab: false,
        savingCert: false,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    add: [
        payload: {
            key: ConsultationResourceKey;
            title: string;
            notes: string;
        },
    ];
    remove: [payload: { key: ConsultationResourceKey; id: string }];
    'add-prescription': [
        payload: { notes: string; items: StructuredPrescriptionItem[] },
    ];
    'remove-prescription': [id: string];
    'preview-prescription': [prescription: StructuredPrescription];
    'add-lab-order': [
        payload: {
            priority: 'rutina' | 'urgente';
            studies: string[];
            observations: string;
        },
    ];
    'remove-lab-order': [id: string];
    'add-certificate': [
        payload: {
            type: 'attendance' | 'rest';
            rest_days: number;
            start_date: string;
            cie10_code: string;
            diagnosis: string;
            observations: string;
        },
    ];
    'remove-certificate': [id: string];
    'preview-certificate': [certificate: StructuredCertificate];
}>();

const RESOURCE_ICONS: Record<ConsultationResourceKey, Component> = {
    recipes: Pill,
    estudios: FlaskConical,
    fotos: Camera,
    imagenes: ImageIcon,
    archivos: FolderOpen,
    constancias: CheckCircle2,
};
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="mc-resource-sheet">
            <SheetHeader class="mc-sheet-header">
                <div class="mc-sheet-heading-row">
                    <div class="mc-sheet-icon-badge" aria-hidden="true">
                        <component
                            :is="
                                resource
                                    ? RESOURCE_ICONS[resource.key]
                                    : FileText
                            "
                            :size="20"
                        />
                    </div>
                    <div class="mc-min-w-0 flex-grow-1">
                        <SheetTitle
                            class="clinic-text-title fw-semibold text-body mb-0"
                        >
                            {{ resource?.title ?? 'Recurso Clínico' }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0 mt-1"
                        >
                            Gestión rápida vinculada a la consulta actual
                        </SheetDescription>
                    </div>
                </div>
            </SheetHeader>

            <ConsultationResourcePanel
                :resource="resource"
                :records="records"
                :allergies="allergies"
                :prescriptions="prescriptions"
                :lab-orders="labOrders"
                :certificates="certificates"
                :default-diagnosis-code="defaultDiagnosisCode"
                :default-diagnosis-name="defaultDiagnosisName"
                :readonly="readonly"
                :saving-rx="savingRx"
                :saving-lab="savingLab"
                :saving-cert="savingCert"
                :reset-trigger="open"
                @add="emit('add', $event)"
                @remove="emit('remove', $event)"
                @add-prescription="emit('add-prescription', $event)"
                @remove-prescription="emit('remove-prescription', $event)"
                @preview-prescription="emit('preview-prescription', $event)"
                @add-lab-order="emit('add-lab-order', $event)"
                @remove-lab-order="emit('remove-lab-order', $event)"
                @add-certificate="emit('add-certificate', $event)"
                @remove-certificate="emit('remove-certificate', $event)"
                @preview-certificate="emit('preview-certificate', $event)"
            />

            <SheetFooter class="mc-sheet-footer">
                <Button
                    type="button"
                    variant="outline"
                    class="mc-footer-close-btn"
                    @click="emit('update:open', false)"
                >
                    Volver a la consulta
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
.mc-min-w-0 {
    min-width: 0;
}

.mc-resource-sheet {
    gap: 0;
}

@media (min-width: 768px) {
    .mc-resource-sheet {
        width: min(100vw, 36rem);
    }
}

.mc-sheet-header {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 1.25rem 3.5rem 1.125rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
    flex-shrink: 0;
}

.mc-sheet-heading-row {
    display: flex;
    align-items: center;
    gap: 0.875rem;
    min-width: 0;
}

.mc-sheet-icon-badge {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 0.75rem;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background-color: rgba(var(--bs-primary-rgb), 0.12);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid rgba(var(--bs-primary-rgb), 0.2);
}

.mc-sheet-footer {
    display: flex;
    flex-direction: row;
    justify-content: flex-end;
    align-items: center;
    gap: 0.75rem;
    padding: 0.9rem 1.25rem;
    border-top: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    flex-shrink: 0;
}

.mc-footer-close-btn {
    min-height: 2.625rem;
    padding-inline: 1.125rem;
    border-radius: 0.5rem;
}
</style>
