<script setup lang="ts">
import { Printer, Stethoscope } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { RichTextContent } from '@/components/ui/rich-text';
import { useAppName } from '@/composables/useAppName';
import type {
    ConsultationMode,
    StructuredCertificate,
    StructuredPrescription,
} from '@/types/medical_consultation';

const { appName } = useAppName();

withDefaults(
    defineProps<{
        open: boolean;
        mode?: ConsultationMode;
        specialtyName: string;
        consultationCode: string;
        patientName: string;
        patientEmail?: string;
        patientRecordNumber?: string | null;
        doctorName: string;
        prescription: StructuredPrescription | null;
        certificate: StructuredCertificate | null;
    }>(),
    {
        mode: 'in_person',
        patientEmail: '',
        patientRecordNumber: null,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

function handlePrint(): void {
    window.print();
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="mc-doc-dialog">
            <DialogHeader class="mc-doc-header">
                <DialogTitle class="clinic-text-title fw-semibold text-body mb-0">
                    {{
                        prescription
                            ? `Vista previa de Récipe · ${prescription.code}`
                            : certificate
                              ? `${certificate.type_label} · ${certificate.code}`
                              : 'Documento Clínico'
                    }}
                </DialogTitle>
                <DialogDescription class="clinic-text-xs text-body-secondary mb-0 mt-1">
                    Documento listo para impresión o exportación a PDF desde el
                    navegador sin interrumpir la consulta.
                </DialogDescription>
            </DialogHeader>

            <article class="mc-doc-paper">
                <header class="mc-doc-paper-head">
                    <div class="mc-doc-brand">
                        <span class="mc-doc-brand-icon" aria-hidden="true">
                            <Stethoscope :size="18" />
                        </span>
                        <div class="min-w-0">
                            <p class="clinic-text-sm fw-semibold text-body mb-0">
                                {{ appName }} ·
                                {{
                                    mode === 'virtual'
                                        ? 'Telemedicina'
                                        : 'Consulta Médica'
                                }}
                            </p>
                            <p class="clinic-text-xs text-body-secondary mb-0">
                                {{ specialtyName }} · Código {{ consultationCode }}
                            </p>
                        </div>
                    </div>

                    <div class="mc-doc-meta clinic-tabular">
                        <p class="mc-doc-code mb-0">
                            {{ prescription?.code ?? certificate?.code }}
                        </p>
                        <p class="clinic-text-xs text-body-secondary mb-0">
                            {{
                                prescription?.issued_at ??
                                certificate?.issued_at
                            }}
                        </p>
                    </div>
                </header>

                <section class="mc-doc-parties">
                    <div class="min-w-0">
                        <span class="mc-doc-label clinic-text-xs">Paciente</span>
                        <div class="clinic-text-sm fw-semibold text-body">
                            {{ patientName }}
                        </div>
                        <div
                            v-if="patientRecordNumber"
                            class="clinic-text-xs text-body-secondary clinic-tabular"
                        >
                            Historia: {{ patientRecordNumber }}
                        </div>
                        <div
                            v-if="patientEmail"
                            class="clinic-text-xs text-body-secondary"
                        >
                            {{ patientEmail }}
                        </div>
                    </div>

                    <div class="min-w-0">
                        <span class="mc-doc-label clinic-text-xs">
                            Médico tratante
                        </span>
                        <div class="clinic-text-sm fw-semibold text-body">
                            {{
                                prescription?.doctor_name ??
                                certificate?.doctor_name ??
                                doctorName
                            }}
                        </div>
                        <div class="clinic-text-xs text-body-secondary">
                            {{ specialtyName }}
                        </div>
                    </div>
                </section>

                <!-- Cuerpo de Récipe -->
                <section v-if="prescription" class="mc-doc-body">
                    <h3 class="mc-doc-section-title clinic-text-xs mb-0">
                        Rp. / Indicaciones farmacológicas
                    </h3>

                    <div class="mc-doc-rx-list">
                        <div
                            v-for="(item, idx) in prescription.items"
                            :key="`${prescription.id}-item-${idx}`"
                            class="mc-doc-rx-item"
                        >
                            <div class="mc-doc-rx-head">
                                <span class="clinic-text-sm fw-semibold text-body">
                                    {{ idx + 1 }}. {{ item.drug }}
                                </span>
                                <span class="clinic-text-xs text-body-secondary">
                                    {{ item.presentation }}
                                </span>
                            </div>
                            <p class="clinic-text-xs text-body mb-0 mt-1">
                                <strong>Dosis:</strong> {{ item.dosage }} ·
                                <strong>Frecuencia:</strong>
                                {{ item.frequency }} ·
                                <strong>Duración:</strong> {{ item.duration }}
                            </p>
                            <p
                                v-if="item.instructions"
                                class="clinic-text-xs text-body-secondary mb-0 mt-1"
                            >
                                {{ item.instructions }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="prescription.notes"
                        class="mc-doc-notes"
                    >
                        <span class="mc-doc-label clinic-text-xs">
                            Indicaciones generales
                        </span>
                        <p class="clinic-text-xs text-body mb-0 mt-1">
                            {{ prescription.notes }}
                        </p>
                    </div>
                </section>

                <!-- Cuerpo de Constancia / Reposo -->
                <section v-else-if="certificate" class="mc-doc-body">
                    <h3 class="mc-doc-section-title clinic-text-xs mb-0">
                        {{ certificate.type_label }}
                    </h3>

                    <p class="clinic-text-sm text-body mc-doc-prose mb-0">
                        Se hace constar que el(la) paciente
                        <strong>{{ patientName }}</strong>
                        fue evaluado(a) mediante
                        <strong>{{
                            mode === 'virtual'
                                ? 'teleconsulta médica'
                                : 'consulta médica presencial'
                        }}</strong>
                        de {{ specialtyName }} en fecha
                        <strong class="clinic-tabular">
                            {{ certificate.issued_at }}
                        </strong>.
                        <template v-if="certificate.type === 'rest'">
                            Por criterio clínico se indica
                            <strong class="clinic-tabular">
                                reposo médico por {{ certificate.rest_days }}
                                {{
                                    certificate.rest_days === 1
                                        ? 'día'
                                        : 'días'
                                }}
                            </strong>,
                            desde el
                            <strong class="clinic-tabular">
                                {{ certificate.start_date }}
                            </strong>
                            hasta el
                            <strong class="clinic-tabular">
                                {{ certificate.end_date }}
                            </strong>.
                        </template>
                    </p>

                    <div
                        v-if="certificate.cie10_code || certificate.diagnosis"
                        class="mc-doc-notes"
                    >
                        <span class="mc-doc-label clinic-text-xs">
                            Diagnóstico asociado
                        </span>
                        <p class="clinic-text-xs text-body fw-medium mb-0 mt-1">
                            <span
                                v-if="certificate.cie10_code"
                                class="mc-doc-cie clinic-tabular me-1"
                            >
                                {{ certificate.cie10_code }}
                            </span>
                            <span>
                                {{
                                    certificate.diagnosis ||
                                    'Evaluación clínica'
                                }}
                            </span>
                        </p>
                    </div>

                    <div
                        v-if="certificate.observations"
                        class="mc-doc-notes"
                    >
                        <span class="mc-doc-label clinic-text-xs">
                            Observaciones médicas
                        </span>
                        <div class="clinic-text-xs text-body mt-1">
                            <RichTextContent
                                :content="certificate.observations"
                                compact
                            />
                        </div>
                    </div>
                </section>

                <footer class="mc-doc-signature">
                    <div class="mc-doc-sig-line">
                        <span class="clinic-text-xs fw-semibold text-body">
                            {{
                                prescription?.doctor_name ??
                                certificate?.doctor_name ??
                                doctorName
                            }}
                        </span>
                        <span class="clinic-text-xs text-body-secondary">
                            Firma electrónica y sello médico
                        </span>
                    </div>
                    <span class="mc-doc-sig-note clinic-text-xs text-body-secondary">
                        Emitido en {{ appName }}
                    </span>
                </footer>
            </article>

            <DialogFooter class="mc-doc-footer mc-no-print">
                <DialogClose as-child>
                    <Button type="button" variant="outline" class="mc-doc-btn">
                        Cerrar
                    </Button>
                </DialogClose>
                <Button type="button" class="mc-doc-btn" @click="handlePrint">
                    <Printer :size="16" aria-hidden="true" />
                    <span>Imprimir / Exportar PDF</span>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.mc-doc-dialog {
    max-width: min(94vw, 42rem);
    max-height: 90dvh;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.mc-doc-header {
    padding-bottom: 0.75rem;
    border-bottom: 1px solid var(--bs-border-color);
    padding-inline-end: 2.5rem;
}

.mc-doc-paper {
    display: flex;
    flex-direction: column;
    gap: 1.125rem;
    padding: 1.25rem;
    border-radius: 0.75rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
}

.mc-doc-paper-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    padding-bottom: 0.875rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.mc-doc-brand {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    min-width: 0;
}

.mc-doc-brand-icon {
    width: 2.375rem;
    height: 2.375rem;
    border-radius: 0.625rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.mc-doc-meta {
    text-align: right;
}

.mc-doc-code {
    font-family: var(--bs-font-monospace);
    font-size: var(--clinic-text-sm);
    font-weight: 700;
    color: var(--bs-primary-text-emphasis);
}

.mc-doc-parties {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.875rem;
    padding: 0.875rem;
    border-radius: 0.625rem;
    background-color: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
}

@media (min-width: 576px) {
    .mc-doc-parties {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.mc-doc-label {
    display: block;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: var(--bs-secondary-color);
}

.mc-doc-body {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.mc-doc-section-title {
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: var(--bs-primary-text-emphasis);
}

.mc-doc-rx-list {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
}

.mc-doc-rx-item {
    padding: 0.75rem 0.875rem;
    border-radius: 0.625rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.mc-doc-rx-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.35rem 0.75rem;
}

.mc-doc-notes {
    padding: 0.75rem 0.875rem;
    border-radius: 0.625rem;
    border: 1px dashed rgba(var(--bs-body-color-rgb), 0.18);
    background-color: var(--clinic-glass-subtle-bg);
}

.mc-doc-prose {
    line-height: 1.65;
}

.mc-doc-cie {
    display: inline-flex;
    padding: 0.05rem 0.45rem;
    border-radius: 9999px;
    font-family: var(--bs-font-monospace);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.mc-doc-signature {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 0.75rem;
    padding-top: 1.25rem;
    margin-top: 0.5rem;
    border-top: 1px solid var(--bs-border-color);
}

.mc-doc-sig-line {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    padding-top: 0.5rem;
    min-width: 14rem;
    border-top: 1px solid rgba(var(--bs-body-color-rgb), 0.25);
}

.mc-doc-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.625rem;
}

.mc-doc-btn {
    min-height: 2.625rem;
    padding-inline: 1rem;
    border-radius: 0.5rem;
}

@media print {
    .mc-no-print {
        display: none !important;
    }

    .mc-doc-paper {
        border: 0;
        padding: 0;
        background: transparent;
    }
}
</style>
