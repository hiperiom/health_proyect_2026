<script setup lang="ts">
import { Printer, Stethoscope } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useAppName } from '@/composables/useAppName';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type {
    TelemedicineCertificate,
    TelemedicinePrescription,
    TelemedicineSessionDto,
} from '@/types/telemedicine';

const { appName } = useAppName();

defineProps<{
    open: boolean;
    session: TelemedicineSessionDto;
    prescription: TelemedicinePrescription | null;
    certificate: TelemedicineCertificate | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

function handlePrint(): void {
    window.print();
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="max-h-[90vh] overflow-y-auto sm:max-w-[640px]"
        >
            <DialogHeader class="border-b border-border pb-3">
                <DialogTitle class="text-base font-semibold text-foreground">
                    {{
                        prescription
                            ? `Vista previa de Récipe · ${prescription.code}`
                            : certificate
                              ? `${certificate.type_label} · ${certificate.code}`
                              : 'Documento Clínico'
                    }}
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    Documento listo para impresión o exportación a PDF desde el
                    navegador sin interrumpir la videollamada.
                </DialogDescription>
            </DialogHeader>

            <!-- Cuerpo formal del documento -->
            <div
                class="space-y-4 rounded-xl border border-border bg-card p-5 text-xs"
            >
                <!-- Encabezado institucional -->
                <div
                    class="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4"
                >
                    <div class="flex items-center gap-2.5">
                        <div
                            class="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                        >
                            <Stethoscope class="size-4" />
                        </div>
                        <div>
                            <p class="text-sm font-bold text-foreground">
                                {{ appName }} · Telemedicina
                            </p>
                            <p class="text-[11px] text-muted-foreground">
                                {{ session.specialty_name }} · Consulta
                                {{ session.code }}
                            </p>
                        </div>
                    </div>

                    <div class="text-right tabular-nums">
                        <p class="font-mono font-bold text-primary">
                            {{ prescription?.code ?? certificate?.code }}
                        </p>
                        <p class="text-[11px] text-muted-foreground">
                            {{
                                prescription?.issued_at ??
                                certificate?.issued_at
                            }}
                        </p>
                    </div>
                </div>

                <!-- Datos paciente y médico -->
                <div
                    class="grid grid-cols-1 gap-3 rounded-lg bg-muted/35 p-3 sm:grid-cols-2"
                >
                    <div>
                        <span
                            class="block text-[10px] font-semibold text-muted-foreground uppercase"
                        >
                            Paciente
                        </span>
                        <span class="font-semibold text-foreground">
                            {{ session.patient.name }}
                        </span>
                        <span class="block text-[11px] text-muted-foreground">
                            {{ session.patient.email }}
                        </span>
                    </div>
                    <div>
                        <span
                            class="block text-[10px] font-semibold text-muted-foreground uppercase"
                        >
                            Médico tratante
                        </span>
                        <span class="font-semibold text-foreground">
                            {{
                                prescription?.doctor_name ??
                                certificate?.doctor_name ??
                                session.doctor.name
                            }}
                        </span>
                        <span class="block text-[11px] text-muted-foreground">
                            {{ session.specialty_name }}
                        </span>
                    </div>
                </div>

                <!-- Contenido Récipe -->
                <div v-if="prescription" class="space-y-3">
                    <p
                        class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Prescripción Farmacológica (Rp/)
                    </p>
                    <div class="divide-y divide-border rounded-lg border border-border">
                        <div
                            v-for="(item, idx) in prescription.items"
                            :key="`${item.drug}-${idx}`"
                            class="p-3"
                        >
                            <p class="text-sm font-semibold text-foreground">
                                {{ idx + 1 }}. {{ item.drug }} —
                                {{ item.presentation }}
                            </p>
                            <p class="mt-1 text-foreground/85">
                                <strong>Dosis:</strong> {{ item.dosage }} ·
                                <strong>Frecuencia:</strong>
                                {{ item.frequency }} ·
                                <strong>Duración:</strong> {{ item.duration }}
                            </p>
                            <p
                                v-if="item.instructions"
                                class="mt-1 text-muted-foreground"
                            >
                                <strong>Indicaciones:</strong>
                                {{ item.instructions }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="prescription.notes"
                        class="rounded-lg bg-muted/25 p-3 text-muted-foreground"
                    >
                        <strong class="text-foreground">
                            Recomendaciones generales:
                        </strong>
                        {{ prescription.notes }}
                    </div>
                </div>

                <!-- Contenido Constancia / Reposo -->
                <div v-else-if="certificate" class="space-y-3 leading-relaxed">
                    <p
                        class="text-sm font-bold text-foreground uppercase"
                    >
                        {{ certificate.type_label }}
                    </p>

                    <p class="text-foreground/90">
                        Se hace constar que el(la) paciente
                        <strong>{{ session.patient.name }}</strong> fue
                        evaluado(a) mediante teleconsulta clínica en la
                        especialidad de
                        <strong>{{ session.specialty_name }}</strong>
                        (episodio <strong>{{ session.code }}</strong>).
                    </p>

                    <div
                        v-if="certificate.type === 'rest'"
                        class="rounded-lg border border-primary/25 bg-primary/[0.06] p-3 text-foreground tabular-nums"
                    >
                        Se indica <strong>reposo médico</strong> por
                        <strong>{{ certificate.rest_days }} día(s)</strong>,
                        desde el <strong>{{ certificate.start_date }}</strong>
                        hasta el <strong>{{ certificate.end_date }}</strong>
                        (ambos inclusive).
                    </div>

                    <div
                        v-if="certificate.cie10_code || certificate.diagnosis"
                        class="rounded-lg bg-muted/35 p-3"
                    >
                        <span
                            class="block text-[10px] font-semibold text-muted-foreground uppercase"
                        >
                            Diagnóstico clínico
                        </span>
                        <p class="mt-0.5 font-semibold text-foreground">
                            <span
                                v-if="certificate.cie10_code"
                                class="mr-1.5 font-mono text-primary"
                            >
                                [{{ certificate.cie10_code }}]
                            </span>
                            {{ certificate.diagnosis || 'Registrado en historia clínica' }}
                        </p>
                    </div>

                    <p
                        v-if="certificate.observations"
                        class="text-muted-foreground"
                    >
                        <strong class="text-foreground">Observaciones:</strong>
                        {{ certificate.observations }}
                    </p>
                </div>

                <!-- Bloque de firma digital -->
                <div
                    class="flex items-end justify-between border-t border-dashed border-border pt-4 text-[11px] text-muted-foreground"
                >
                    <span>Emitido electrónicamente en {{ appName }}</span>
                    <div class="text-right">
                        <div class="mb-1 h-px w-40 bg-border" />
                        <p class="font-semibold text-foreground">
                            {{
                                prescription?.doctor_name ??
                                certificate?.doctor_name ??
                                session.doctor.name
                            }}
                        </p>
                        <p>{{ session.specialty_name }}</p>
                    </div>
                </div>
            </div>

            <DialogFooter class="border-t border-border pt-3">
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cerrar</Button>
                </DialogClose>
                <Button type="button" class="gap-1.5" @click="handlePrint">
                    <Printer class="size-4" />
                    Imprimir / Guardar PDF
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
