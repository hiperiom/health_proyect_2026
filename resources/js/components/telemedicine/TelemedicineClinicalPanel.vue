<script setup lang="ts">
import {
    Check,
    FileBadge,
    FileText,
    FlaskConical,
    Loader2,
    Pill,
    Plus,
    Printer,
    Save,
    Search,
    ShieldAlert,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RichTextContent, RichTextEditor } from '@/components/ui/rich-text';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { telemedicineJsonRequest } from '@/lib/openviduClient';
import {
    destroy as destroyCertificateRoute,
    store as storeCertificateRoute,
} from '@/routes/telemedicine/certificates';
import {
    destroy as destroyLabOrderRoute,
    store as storeLabOrderRoute,
} from '@/routes/telemedicine/lab-orders';
import { update as updateNotesRoute } from '@/routes/telemedicine/notes';
import {
    destroy as destroyPrescriptionRoute,
    store as storePrescriptionRoute,
} from '@/routes/telemedicine/prescriptions';
import type {
    TelemedicineCertificate,
    TelemedicineLabOrder,
    TelemedicinePrescription,
    TelemedicinePrescriptionItem,
    TelemedicineSessionDto,
} from '@/types/telemedicine';

const props = withDefaults(
    defineProps<{
        session: TelemedicineSessionDto;
        inSheet?: boolean;
    }>(),
    {
        inSheet: false,
    },
);

const emit = defineEmits<{
    'notes-saved': [notes: string];
    'prescriptions-updated': [items: TelemedicinePrescription[]];
    'lab-orders-updated': [items: TelemedicineLabOrder[]];
    'certificates-updated': [items: TelemedicineCertificate[]];
    'preview-prescription': [prescription: TelemedicinePrescription];
    'preview-certificate': [certificate: TelemedicineCertificate];
    notify: [payload: { title: string; message: string }];
}>();

type PanelTab = 'history' | 'prescriptions' | 'labs' | 'certificates';
const activeTab = ref<PanelTab>('history');

// =========================================================================
// TAB 1: Historia Médica + Evolución con autoguardado real vía AJAX
// =========================================================================
const clinicalNotes = ref(props.session.clinical_notes ?? '');
const isSavingNotes = ref(false);
const notesSavedAt = ref<string | null>(null);
const notesError = ref<string | null>(null);
let autosaveTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.session.id,
    () => {
        clinicalNotes.value = props.session.clinical_notes ?? '';
        notesSavedAt.value = null;
        notesError.value = null;
    },
);

onBeforeUnmount(() => {
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }
});

async function persistNotes(silent = false): Promise<void> {
    if (!props.session.can_manage_clinical_data) {
        return;
    }

    isSavingNotes.value = true;
    notesError.value = null;

    try {
        const res = await telemedicineJsonRequest<{
            clinical_notes: string;
            saved_at: string;
        }>(updateNotesRoute.url({ telemedicineSession: props.session.id }), 'PATCH', {
            clinical_notes: clinicalNotes.value,
        });

        notesSavedAt.value = res.saved_at;
        emit('notes-saved', res.clinical_notes);

        if (!silent) {
            emit('notify', {
                title: 'Evolución guardada',
                message: `Nota médica guardada a las ${res.saved_at} sin interrumpir el video.`,
            });
        }
    } catch (error) {
        notesError.value =
            error instanceof Error
                ? error.message
                : 'No se pudo guardar la nota.';
    } finally {
        isSavingNotes.value = false;
    }
}

function handleNotesInput(): void {
    if (!props.session.can_manage_clinical_data) {
        return;
    }
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }
    autosaveTimer = setTimeout(() => {
        void persistNotes(true);
    }, 1200);
}

// =========================================================================
// TAB 2: Récipes (Recetas Médicas) con alerta de alergia cruzada
// =========================================================================
const rxItemsDraft = ref<TelemedicinePrescriptionItem[]>([]);
const rxNotes = ref('');
const isSavingRx = ref(false);

const rxForm = reactive<TelemedicinePrescriptionItem>({
    drug: '',
    presentation: 'Tabletas 500 mg',
    dosage: '1 tableta',
    frequency: 'Cada 8 horas',
    duration: '5 días',
    instructions: '',
});

const allergyWarning = computed<string | null>(() => {
    const allergies = props.session.medical_history_snapshot.allergies ?? [];
    if (allergies.length === 0) {
        return null;
    }

    const haystack = [rxForm.drug, ...rxItemsDraft.value.map((i) => i.drug)]
        .join(' ')
        .toLowerCase();

    if (!haystack.trim()) {
        return null;
    }

    for (const allergy of allergies) {
        const norm = allergy.toLowerCase();
        const terms = [norm];
        if (norm.includes('penicilina')) {
            terms.push('amoxicilina', 'ampicilina', 'sultamicilina', 'augmentin');
        }
        if (norm.includes('ibuprofeno') || norm.includes('aine')) {
            terms.push('ibuprofeno', 'diclofenac', 'naproxeno', 'ketoprofeno');
        }
        if (terms.some((t) => haystack.includes(t))) {
            return allergy;
        }
    }

    return null;
});

function addMedicationDraft(): void {
    if (!rxForm.drug.trim()) {
        return;
    }

    rxItemsDraft.value.push({
        drug: rxForm.drug.trim(),
        presentation: rxForm.presentation.trim() || 'Tabletas',
        dosage: rxForm.dosage.trim() || '1 unidad',
        frequency: rxForm.frequency.trim() || 'Cada 8 horas',
        duration: rxForm.duration.trim() || '5 días',
        instructions: rxForm.instructions?.trim() || '',
    });

    rxForm.drug = '';
    rxForm.instructions = '';
}

function removeMedicationDraft(index: number): void {
    rxItemsDraft.value.splice(index, 1);
}

async function submitPrescription(): Promise<void> {
    if (!props.session.can_manage_clinical_data) {
        return;
    }

    if (rxForm.drug.trim()) {
        addMedicationDraft();
    }

    if (rxItemsDraft.value.length === 0) {
        return;
    }

    isSavingRx.value = true;
    try {
        const res = await telemedicineJsonRequest<{
            prescription: TelemedicinePrescription;
            prescriptions: TelemedicinePrescription[];
        }>(storePrescriptionRoute.url({ telemedicineSession: props.session.id }), 'POST', {
            notes: rxNotes.value.trim(),
            items: rxItemsDraft.value,
        });

        emit('prescriptions-updated', res.prescriptions);
        rxItemsDraft.value = [];
        rxNotes.value = '';

        emit('notify', {
            title: `Récipe ${res.prescription.code} guardado`,
            message: 'Ya puedes previsualizarlo o imprimirlo en PDF.',
        });
    } catch (error) {
        emit('notify', {
            title: 'Error al emitir récipe',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        isSavingRx.value = false;
    }
}

async function deletePrescription(prescriptionId: string): Promise<void> {
    try {
        const res = await telemedicineJsonRequest<{
            prescriptions: TelemedicinePrescription[];
        }>(
            destroyPrescriptionRoute.url({
                telemedicineSession: props.session.id,
                prescriptionId,
            }),
            'DELETE',
        );
        emit('prescriptions-updated', res.prescriptions);
    } catch (error) {
        emit('notify', {
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}

// =========================================================================
// TAB 3: Estudios de Laboratorio e Imagenología
// =========================================================================
const STUDY_CATALOG = [
    { name: 'Hematología completa', category: 'Laboratorio' },
    { name: 'Perfil lipídico completo', category: 'Laboratorio' },
    { name: 'Glicemia basal y HbA1c', category: 'Laboratorio' },
    { name: 'Perfil renal (Urea y Creatinina)', category: 'Laboratorio' },
    { name: 'Perfil hepático (TGO, TGP, Bilirrubina)', category: 'Laboratorio' },
    { name: 'Uroanálisis completo', category: 'Laboratorio' },
    { name: 'Electrolitos séricos (Na, K, Cl)', category: 'Laboratorio' },
    { name: 'Perfil tiroideo (TSH y T4 libre)', category: 'Laboratorio' },
    { name: 'Proteína C Reactiva (PCR) y VSG', category: 'Laboratorio' },
    { name: 'Rayos X de tórax PA', category: 'Imagenología' },
    { name: 'Ecografía abdominal total', category: 'Imagenología' },
    { name: 'Electrocardiograma (12 derivaciones)', category: 'Cardiología' },
    { name: 'Ecocardiograma transtorácico', category: 'Cardiología' },
    { name: 'Tomografía computarizada', category: 'Imagenología' },
];

const labSearch = ref('');
const selectedStudies = ref<string[]>([]);
const labPriority = ref<'rutina' | 'urgente'>('rutina');
const labObservations = ref('');
const isSavingLab = ref(false);

const filteredStudies = computed(() => {
    const q = labSearch.value.trim().toLowerCase();
    if (!q) {
        return STUDY_CATALOG;
    }
    return STUDY_CATALOG.filter(
        (item) =>
            item.name.toLowerCase().includes(q) ||
            item.category.toLowerCase().includes(q),
    );
});

function toggleStudy(name: string): void {
    if (selectedStudies.value.includes(name)) {
        selectedStudies.value = selectedStudies.value.filter((s) => s !== name);
    } else {
        selectedStudies.value = [...selectedStudies.value, name];
    }
}

async function submitLabOrder(): Promise<void> {
    if (
        !props.session.can_manage_clinical_data ||
        selectedStudies.value.length === 0
    ) {
        return;
    }

    isSavingLab.value = true;
    try {
        const res = await telemedicineJsonRequest<{
            lab_order: TelemedicineLabOrder;
            lab_orders: TelemedicineLabOrder[];
        }>(storeLabOrderRoute.url({ telemedicineSession: props.session.id }), 'POST', {
            priority: labPriority.value,
            studies: selectedStudies.value,
            observations: labObservations.value.trim(),
        });

        emit('lab-orders-updated', res.lab_orders);
        selectedStudies.value = [];
        labObservations.value = '';
        labPriority.value = 'rutina';

        emit('notify', {
            title: `Orden ${res.lab_order.code} registrada`,
            message: `${res.lab_order.studies.length} estudio(s) guardados en la consulta.`,
        });
    } catch (error) {
        emit('notify', {
            title: 'Error al registrar orden',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        isSavingLab.value = false;
    }
}

async function deleteLabOrder(orderId: string): Promise<void> {
    try {
        const res = await telemedicineJsonRequest<{
            lab_orders: TelemedicineLabOrder[];
        }>(
            destroyLabOrderRoute.url({
                telemedicineSession: props.session.id,
                orderId,
            }),
            'DELETE',
        );
        emit('lab-orders-updated', res.lab_orders);
    } catch (error) {
        emit('notify', {
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}

// =========================================================================
// TAB 4: Constancias Médicas y Reposos
// =========================================================================
const certType = ref<'attendance' | 'rest'>('attendance');
const certRestDays = ref(3);
const certStartDate = ref(new Date().toISOString().slice(0, 10));
const certCie10 = ref('');
const certDiagnosis = ref('');
const certObservations = ref('');
const isSavingCert = ref(false);

const certPreviewEndDate = computed(() => {
    if (certType.value !== 'rest' || !certStartDate.value) {
        return null;
    }
    const [year, month, day] = certStartDate.value.split('-').map(Number);
    if (!year || !month || !day) {
        return null;
    }
    const days = Math.max(1, Math.min(90, Number(certRestDays.value) || 1));
    const date = new Date(Date.UTC(year, month - 1, day + (days - 1)));
    return date.toISOString().slice(0, 10);
});

async function submitCertificate(): Promise<void> {
    if (!props.session.can_manage_clinical_data) {
        return;
    }

    isSavingCert.value = true;
    try {
        const res = await telemedicineJsonRequest<{
            certificate: TelemedicineCertificate;
            certificates: TelemedicineCertificate[];
        }>(storeCertificateRoute.url({ telemedicineSession: props.session.id }), 'POST', {
            type: certType.value,
            rest_days: certType.value === 'rest' ? Number(certRestDays.value) : 0,
            start_date: certStartDate.value,
            cie10_code: certCie10.value.trim().toUpperCase(),
            diagnosis: certDiagnosis.value.trim(),
            observations: certObservations.value.trim(),
        });

        emit('certificates-updated', res.certificates);
        certCie10.value = '';
        certDiagnosis.value = '';
        certObservations.value = '';

        emit('notify', {
            title:
                res.certificate.type === 'rest'
                    ? 'Reposo Médico emitido'
                    : 'Constancia de Asistencia emitida',
            message: `Código ${res.certificate.code} guardado correctamente.`,
        });
    } catch (error) {
        emit('notify', {
            title: 'Error al emitir constancia',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        isSavingCert.value = false;
    }
}

async function deleteCertificate(certificateId: string): Promise<void> {
    try {
        const res = await telemedicineJsonRequest<{
            certificates: TelemedicineCertificate[];
        }>(
            destroyCertificateRoute.url({
                telemedicineSession: props.session.id,
                certificateId,
            }),
            'DELETE',
        );
        emit('certificates-updated', res.certificates);
    } catch (error) {
        emit('notify', {
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}
</script>

<template>
    <aside
        aria-label="Panel clínico interactivo de la consulta"
        :class="
            inSheet
                ? 'flex h-full min-h-0 flex-col overflow-hidden'
                : 'app-surface-card flex min-h-[520px] flex-col overflow-hidden lg:max-h-[680px]'
        "
    >
        <!-- Barra de 4 Pestañas Clínicas (v-show mantiene el video y los borradores intactos) -->
        <div
            role="tablist"
            aria-label="Módulos clínicos de la consulta"
            class="grid grid-cols-4 border-b border-border bg-muted/25"
        >
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'history'"
                class="inline-flex min-h-11 flex-col items-center justify-center gap-0.5 border-b-2 px-1.5 py-2 text-[11px] font-semibold transition-colors"
                :class="
                    activeTab === 'history'
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="activeTab = 'history'"
            >
                <FileText class="size-3.5" />
                <span class="truncate">Historia</span>
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'prescriptions'"
                class="inline-flex min-h-11 flex-col items-center justify-center gap-0.5 border-b-2 px-1.5 py-2 text-[11px] font-semibold transition-colors"
                :class="
                    activeTab === 'prescriptions'
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="activeTab = 'prescriptions'"
            >
                <span class="inline-flex items-center gap-1">
                    <Pill class="size-3.5" />
                    <span
                        v-if="session.prescriptions.length > 0"
                        class="text-[10px] tabular-nums"
                    >
                        {{ session.prescriptions.length }}
                    </span>
                </span>
                <span class="truncate">Récipes</span>
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'labs'"
                class="inline-flex min-h-11 flex-col items-center justify-center gap-0.5 border-b-2 px-1.5 py-2 text-[11px] font-semibold transition-colors"
                :class="
                    activeTab === 'labs'
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="activeTab = 'labs'"
            >
                <span class="inline-flex items-center gap-1">
                    <FlaskConical class="size-3.5" />
                    <span
                        v-if="session.lab_orders.length > 0"
                        class="text-[10px] tabular-nums"
                    >
                        {{ session.lab_orders.length }}
                    </span>
                </span>
                <span class="truncate">Laboratorio</span>
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'certificates'"
                class="inline-flex min-h-11 flex-col items-center justify-center gap-0.5 border-b-2 px-1.5 py-2 text-[11px] font-semibold transition-colors"
                :class="
                    activeTab === 'certificates'
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="activeTab = 'certificates'"
            >
                <span class="inline-flex items-center gap-1">
                    <FileBadge class="size-3.5" />
                    <span
                        v-if="session.certificates.length > 0"
                        class="text-[10px] tabular-nums"
                    >
                        {{ session.certificates.length }}
                    </span>
                </span>
                <span class="truncate">Constancias</span>
            </button>
        </div>

        <!-- Contenedor scrollable de las 4 pestañas -->
        <div class="flex-1 overflow-y-auto p-4 text-xs">
            <!-- =========================================================== -->
            <!-- PESTAÑA 1: HISTORIA MÉDICA + EVOLUCIÓN EN TIEMPO REAL       -->
            <!-- =========================================================== -->
            <div v-show="activeTab === 'history'" class="space-y-4">
                <!-- Alergias destacadas -->
                <div
                    v-if="
                        (session.medical_history_snapshot.allergies ?? [])
                            .length > 0
                    "
                    class="flex items-start gap-2 rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-rose-800 dark:text-rose-200"
                >
                    <ShieldAlert
                        class="mt-0.5 size-4 shrink-0 text-rose-600 dark:text-rose-400"
                    />
                    <div>
                        <p class="font-semibold">Alergias documentadas</p>
                        <p class="mt-0.5">
                            {{
                                session.medical_history_snapshot.allergies?.join(
                                    ', ',
                                )
                            }}
                        </p>
                    </div>
                </div>

                <!-- Signos vitales previos -->
                <div
                    class="rounded-lg border border-border bg-muted/25 p-3 space-y-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-foreground">
                            Signos vitales previos
                        </span>
                        <span
                            class="text-[11px] text-muted-foreground tabular-nums"
                        >
                            {{ session.vitals_snapshot.recorded_at || 'Previos' }}
                        </span>
                    </div>
                    <div
                        class="grid grid-cols-3 gap-2 text-center tabular-nums"
                    >
                        <div class="rounded-md bg-card px-2 py-1.5 ring-1 ring-border/70">
                            <span class="block text-[10px] text-muted-foreground">
                                TA
                            </span>
                            <span class="font-semibold text-foreground">
                                {{ session.vitals_snapshot.bp || '—' }}
                            </span>
                        </div>
                        <div class="rounded-md bg-card px-2 py-1.5 ring-1 ring-border/70">
                            <span class="block text-[10px] text-muted-foreground">
                                SpO2
                            </span>
                            <span class="font-semibold text-foreground">
                                {{ session.vitals_snapshot.spo2 || '—' }}
                            </span>
                        </div>
                        <div class="rounded-md bg-card px-2 py-1.5 ring-1 ring-border/70">
                            <span class="block text-[10px] text-muted-foreground">
                                FC
                            </span>
                            <span class="font-semibold text-foreground">
                                {{ session.vitals_snapshot.hr || '—' }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Antecedentes y medicación -->
                <div class="space-y-2.5 rounded-lg border border-border bg-muted/20 p-3">
                    <div>
                        <p class="font-semibold text-foreground">Antecedentes</p>
                        <p class="mt-0.5 text-muted-foreground">
                            {{
                                session.medical_history_snapshot.chronic_conditions?.join(
                                    ' · ',
                                ) || 'Sin antecedentes crónicos'
                            }}
                        </p>
                    </div>
                    <div class="border-t border-border/60 pt-2">
                        <p class="font-semibold text-foreground">
                            Medicación habitual
                        </p>
                        <p class="mt-0.5 text-muted-foreground">
                            {{
                                session.medical_history_snapshot.daily_medications?.join(
                                    ' · ',
                                ) || 'Ninguna'
                            }}
                        </p>
                    </div>
                </div>

                <!-- Evolución / Nota médica con autoguardado -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <Label
                            for="tlm-clinical-notes"
                            class="text-xs font-semibold text-foreground"
                        >
                            Evolución / Nota médica actual
                        </Label>

                        <span
                            class="inline-flex items-center gap-1 text-[11px] text-muted-foreground tabular-nums"
                        >
                            <Loader2
                                v-if="isSavingNotes"
                                class="size-3 animate-spin text-primary"
                            />
                            <Check
                                v-else-if="notesSavedAt"
                                class="size-3 text-primary"
                            />
                            <span>
                                {{
                                    isSavingNotes
                                        ? 'Guardando...'
                                        : notesSavedAt
                                          ? `Guardado ${notesSavedAt}`
                                          : 'Autoguardado activo'
                                }}
                            </span>
                        </span>
                    </div>

                    <RichTextEditor
                        id="tlm-clinical-notes"
                        name="clinical_notes"
                        v-model="clinicalNotes"
                        min-height="140px"
                        :readonly="!session.can_manage_clinical_data"
                        placeholder="Redacta aquí la anamnesis, hallazgos y evolución de la teleconsulta..."
                        @input="handleNotesInput"
                    />

                    <p
                        v-if="notesError"
                        role="alert"
                        class="text-[11px] text-destructive"
                    >
                        {{ notesError }}
                    </p>

                    <div
                        v-if="session.can_manage_clinical_data"
                        class="flex justify-end"
                    >
                        <Button
                            type="button"
                            size="sm"
                            class="min-h-11 sm:min-h-8 gap-1.5 text-xs"
                            :disabled="isSavingNotes"
                            @click="persistNotes(false)"
                        >
                            <Save class="size-3.5" />
                            Guardar evolución
                        </Button>
                    </div>
                </div>
            </div>

            <!-- =========================================================== -->
            <!-- PESTAÑA 2: RÉCIPES (RECETAS MÉDICAS)                        -->
            <!-- =========================================================== -->
            <div v-show="activeTab === 'prescriptions'" class="space-y-4">
                <div
                    v-if="allergyWarning"
                    role="alert"
                    class="flex items-start gap-2 rounded-lg border border-rose-500/35 bg-rose-500/10 p-3 text-rose-800 dark:text-rose-200"
                >
                    <ShieldAlert
                        class="mt-0.5 size-4 shrink-0 text-rose-600 dark:text-rose-400"
                    />
                    <div>
                        <p class="font-semibold">
                            Alerta de alergia ({{ allergyWarning }})
                        </p>
                        <p class="mt-0.5">
                            El fármaco coincide con una alergia registrada del
                            paciente.
                        </p>
                    </div>
                </div>

                <div
                    v-if="session.can_manage_clinical_data"
                    class="space-y-3 rounded-lg border border-border bg-muted/25 p-3"
                >
                    <p class="font-semibold text-foreground">
                        Agregar medicamento al récipe
                    </p>

                    <div class="grid grid-cols-1 items-end gap-2.5 sm:grid-cols-2">
                        <div class="space-y-1 sm:col-span-2">
                            <Label for="tlm-rx-drug" class="text-[11px]">
                                Nombre del fármaco *
                            </Label>
                            <Input
                                id="tlm-rx-drug"
                                name="rx_drug"
                                v-model="rxForm.drug"
                                placeholder="Ej. Acetaminofén"
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                            />
                        </div>

                        <div class="space-y-1">
                            <Label for="tlm-rx-pres" class="text-[11px]">
                                Presentación
                            </Label>
                            <Input
                                id="tlm-rx-pres"
                                name="rx_presentation"
                                v-model="rxForm.presentation"
                                placeholder="Tabletas 500 mg"
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                            />
                        </div>

                        <div class="space-y-1">
                            <Label for="tlm-rx-dosage" class="text-[11px]">
                                Dosis
                            </Label>
                            <Input
                                id="tlm-rx-dosage"
                                name="rx_dosage"
                                v-model="rxForm.dosage"
                                placeholder="1 tableta"
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                            />
                        </div>

                        <div class="space-y-1">
                            <Label for="tlm-rx-freq" class="text-[11px]">
                                Frecuencia
                            </Label>
                            <Input
                                id="tlm-rx-freq"
                                name="rx_frequency"
                                v-model="rxForm.frequency"
                                placeholder="Cada 8 horas"
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                            />
                        </div>

                        <div class="space-y-1">
                            <Label for="tlm-rx-dur" class="text-[11px]">
                                Duración
                            </Label>
                            <Input
                                id="tlm-rx-dur"
                                name="rx_duration"
                                v-model="rxForm.duration"
                                placeholder="5 días"
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                            />
                        </div>

                        <div class="space-y-1 sm:col-span-2">
                            <Label for="tlm-rx-inst" class="text-[11px]">
                                Indicaciones específicas
                            </Label>
                            <Input
                                id="tlm-rx-inst"
                                name="rx_instructions"
                                v-model="rxForm.instructions"
                                placeholder="Tomar con alimentos..."
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                            />
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="min-h-11 sm:min-h-8 gap-1 bg-card text-xs"
                            :disabled="!rxForm.drug.trim()"
                            @click="addMedicationDraft"
                        >
                            <Plus class="size-3.5" />
                            Añadir a la lista
                        </Button>
                    </div>

                    <!-- Medicamentos en borrador -->
                    <div
                        v-if="rxItemsDraft.length > 0"
                        class="space-y-1.5 border-t border-border pt-2.5"
                    >
                        <div
                            v-for="(item, idx) in rxItemsDraft"
                            :key="`${item.drug}-${idx}`"
                            class="flex items-center justify-between gap-2 rounded-md border border-border bg-card px-2.5 py-2"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-foreground">
                                    {{ item.drug }} · {{ item.presentation }}
                                </p>
                                <p class="truncate text-[11px] text-muted-foreground">
                                    {{ item.dosage }} · {{ item.frequency }} ·
                                    {{ item.duration }}
                                </p>
                            </div>
                            <button
                                type="button"
                                aria-label="Quitar medicamento"
                                class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                @click="removeMedicationDraft(idx)"
                            >
                                <X class="size-3.5" />
                            </button>
                        </div>
                    </div>

                    <div class="space-y-1 border-t border-border pt-2.5">
                        <Label for="tlm-rx-notes" class="text-[11px]">
                            Recomendaciones generales del récipe
                        </Label>
                        <Input
                            id="tlm-rx-notes"
                            name="rx_notes"
                            v-model="rxNotes"
                            placeholder="Dieta, hidratación, fecha de control..."
                            class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                        />
                    </div>

                    <div class="flex justify-end">
                        <Button
                            type="button"
                            size="sm"
                            class="min-h-11 sm:min-h-8 gap-1.5 text-xs"
                            :disabled="
                                isSavingRx ||
                                (rxItemsDraft.length === 0 &&
                                    !rxForm.drug.trim())
                            "
                            @click="submitPrescription"
                        >
                            <Pill class="size-3.5" />
                            {{
                                isSavingRx
                                    ? 'Guardando...'
                                    : 'Guardar récipe'
                            }}
                        </Button>
                    </div>
                </div>

                <!-- Récipes guardados -->
                <div class="space-y-2">
                    <p class="font-semibold text-foreground">
                        Récipes emitidos ({{ session.prescriptions.length }})
                    </p>

                    <div
                        v-if="session.prescriptions.length === 0"
                        class="rounded-lg border border-dashed border-border py-6 text-center text-muted-foreground"
                    >
                        Sin récipes emitidos en esta consulta.
                    </div>

                    <article
                        v-for="rx in session.prescriptions"
                        :key="rx.id"
                        class="rounded-lg border border-border bg-background/60 p-3 space-y-2"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-bold text-primary">
                                {{ rx.code }}
                            </span>
                            <div class="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="min-h-10 sm:min-h-7 gap-1 px-2 text-xs sm:text-[11px]"
                                    @click="emit('preview-prescription', rx)"
                                >
                                    <Printer class="size-3" />
                                    PDF
                                </Button>
                                <button
                                    v-if="session.can_manage_clinical_data"
                                    type="button"
                                    aria-label="Eliminar récipe"
                                    class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                    @click="deletePrescription(rx.id)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </div>
                        </div>

                        <ul class="space-y-1">
                            <li
                                v-for="(item, idx) in rx.items"
                                :key="`${rx.id}-${idx}`"
                                class="text-foreground"
                            >
                                <strong>{{ item.drug }}</strong>
                                ({{ item.presentation }}) — {{ item.dosage }},
                                {{ item.frequency }} × {{ item.duration }}
                            </li>
                        </ul>
                    </article>
                </div>
            </div>

            <!-- =========================================================== -->
            <!-- PESTAÑA 3: ESTUDIOS DE LABORATORIO E IMAGENOLOGÍA           -->
            <!-- =========================================================== -->
            <div v-show="activeTab === 'labs'" class="space-y-4">
                <div
                    v-if="session.can_manage_clinical_data"
                    class="space-y-3 rounded-lg border border-border bg-muted/25 p-3"
                >
                    <p class="font-semibold text-foreground">
                        Solicitar exámenes e imagenología
                    </p>

                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 z-10 size-3.5 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="tlm-lab-search"
                            name="lab_search"
                            v-model="labSearch"
                            placeholder="Buscar hematología, perfil lipídico, rayos X..."
                            aria-label="Buscar estudio de laboratorio o imagenología"
                            class="min-h-11 sm:min-h-8 bg-background pl-8 text-base sm:text-xs"
                        />
                    </div>

                    <!-- Chips seleccionados -->
                    <div
                        v-if="selectedStudies.length > 0"
                        class="flex flex-wrap gap-1.5"
                    >
                        <button
                            v-for="study in selectedStudies"
                            :key="study"
                            type="button"
                            class="inline-flex items-center gap-1 rounded-full bg-primary px-2.5 py-0.5 text-[11px] font-medium text-primary-foreground"
                            @click="toggleStudy(study)"
                        >
                            <span>{{ study }}</span>
                            <X class="size-3" />
                        </button>
                    </div>

                    <!-- Catálogo seleccionable -->
                    <div
                        class="max-h-[168px] space-y-1 overflow-y-auto rounded-md border border-border bg-card p-1.5"
                    >
                        <button
                            v-for="item in filteredStudies"
                            :key="item.name"
                            type="button"
                            class="flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left transition-colors"
                            :class="
                                selectedStudies.includes(item.name)
                                    ? 'bg-primary/12 font-semibold text-primary'
                                    : 'text-foreground hover:bg-muted/60'
                            "
                            @click="toggleStudy(item.name)"
                        >
                            <span class="truncate">{{ item.name }}</span>
                            <span
                                class="shrink-0 text-[10px] text-muted-foreground"
                            >
                                {{ item.category }}
                            </span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-2.5">
                        <div class="space-y-1">
                            <Label for="tlm-lab-priority" class="text-[11px]">
                                Prioridad
                            </Label>
                            <Select v-model="labPriority">
                                <SelectTrigger
                                    id="tlm-lab-priority"
                                    class="min-h-11 sm:min-h-8 w-full bg-background text-base sm:text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="rutina">
                                        Rutina
                                    </SelectItem>
                                    <SelectItem value="urgente">
                                        Urgente
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="space-y-1">
                            <Label for="tlm-lab-obs" class="text-[11px]">
                                Observaciones clínicas
                            </Label>
                            <RichTextEditor
                                id="tlm-lab-obs"
                                name="lab_observations"
                                v-model="labObservations"
                                compact
                                min-height="72px"
                                placeholder="Ayuno de 12 horas, sospecha clínica..."
                            />
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <Button
                            type="button"
                            size="sm"
                            class="min-h-11 sm:min-h-8 gap-1.5 text-xs"
                            :disabled="
                                isSavingLab || selectedStudies.length === 0
                            "
                            @click="submitLabOrder"
                        >
                            <FlaskConical class="size-3.5" />
                            {{
                                isSavingLab
                                    ? 'Guardando...'
                                    : 'Guardar orden'
                            }}
                        </Button>
                    </div>
                </div>

                <!-- Órdenes guardadas -->
                <div class="space-y-2">
                    <p class="font-semibold text-foreground">
                        Órdenes generadas ({{ session.lab_orders.length }})
                    </p>

                    <div
                        v-if="session.lab_orders.length === 0"
                        class="rounded-lg border border-dashed border-border py-6 text-center text-muted-foreground"
                    >
                        Sin órdenes de laboratorio registradas.
                    </div>

                    <article
                        v-for="order in session.lab_orders"
                        :key="order.id"
                        class="rounded-lg border border-border bg-background/60 p-3 space-y-1.5"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-bold text-primary">
                                    {{ order.code }}
                                </span>
                                <Badge
                                    :variant="
                                        order.priority === 'urgente'
                                            ? 'destructive'
                                            : 'secondary'
                                    "
                                    class="text-[10px] capitalize"
                                >
                                    {{ order.priority }}
                                </Badge>
                            </div>
                            <button
                                v-if="session.can_manage_clinical_data"
                                type="button"
                                aria-label="Eliminar orden de laboratorio"
                                class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                @click="deleteLabOrder(order.id)"
                            >
                                <Trash2 class="size-3.5" />
                            </button>
                        </div>

                        <p class="text-foreground">
                            {{ order.studies.join(' · ') }}
                        </p>
                        <div
                            v-if="order.observations"
                            class="text-[11px] text-muted-foreground"
                        >
                            <RichTextContent :content="order.observations" compact />
                        </div>
                    </article>
                </div>
            </div>

            <!-- =========================================================== -->
            <!-- PESTAÑA 4: CONSTANCIAS MÉDICAS Y REPOSOS                    -->
            <!-- =========================================================== -->
            <div v-show="activeTab === 'certificates'" class="space-y-4">
                <form
                    v-if="session.can_manage_clinical_data"
                    class="space-y-3 rounded-lg border border-border bg-muted/25 p-3"
                    @submit.prevent="submitCertificate"
                >
                    <p class="font-semibold text-foreground">
                        Generar constancia o reposo médico
                    </p>

                    <div class="grid grid-cols-1 items-end gap-2.5 sm:grid-cols-2">
                        <div class="space-y-1 sm:col-span-2">
                            <Label for="tlm-cert-type" class="text-[11px]">
                                Tipo de documento
                            </Label>
                            <Select v-model="certType">
                                <SelectTrigger
                                    id="tlm-cert-type"
                                    class="min-h-11 sm:min-h-8 w-full bg-background text-base sm:text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="attendance">
                                        Constancia de Asistencia
                                    </SelectItem>
                                    <SelectItem value="rest">
                                        Reposo Médico
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="space-y-1">
                            <Label for="tlm-cert-start" class="text-[11px]">
                                Fecha de inicio
                            </Label>
                            <Input
                                id="tlm-cert-start"
                                name="cert_start_date"
                                v-model="certStartDate"
                                type="date"
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                            />
                        </div>

                        <div v-if="certType === 'rest'" class="space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <Label for="tlm-cert-days" class="text-[11px]">
                                    Días de reposo
                                </Label>
                                <span
                                    v-if="certPreviewEndDate"
                                    class="text-[10px] font-medium text-primary tabular-nums"
                                >
                                    Hasta {{ certPreviewEndDate }}
                                </span>
                            </div>
                            <Input
                                id="tlm-cert-days"
                                name="cert_rest_days"
                                v-model.number="certRestDays"
                                type="number"
                                min="1"
                                max="90"
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs tabular-nums"
                            />
                        </div>

                        <div class="space-y-1">
                            <Label for="tlm-cert-cie10" class="text-[11px]">
                                Código CIE-10 (opcional)
                            </Label>
                            <Input
                                id="tlm-cert-cie10"
                                name="cert_cie10"
                                v-model="certCie10"
                                placeholder="Ej. J06.9"
                                class="min-h-11 sm:min-h-8 bg-background font-mono text-base sm:text-xs uppercase"
                            />
                        </div>

                        <div class="space-y-1 sm:col-span-2">
                            <Label for="tlm-cert-diag" class="text-[11px]">
                                Diagnóstico (opcional)
                            </Label>
                            <Input
                                id="tlm-cert-diag"
                                name="cert_diagnosis"
                                v-model="certDiagnosis"
                                placeholder="Descripción clínica del diagnóstico"
                                class="min-h-11 sm:min-h-8 bg-background text-base sm:text-xs"
                            />
                        </div>
                    </div>

                    <div class="space-y-1">
                        <Label for="tlm-cert-obs" class="text-[11px]">
                            Observaciones
                        </Label>
                        <RichTextEditor
                            id="tlm-cert-obs"
                            name="cert_observations"
                            v-model="certObservations"
                            compact
                            min-height="72px"
                            placeholder="Indicaciones laborales, escolares o de control..."
                        />
                    </div>

                    <div class="flex justify-end">
                        <Button
                            type="submit"
                            size="sm"
                            class="min-h-11 sm:min-h-8 gap-1.5 text-xs"
                            :disabled="isSavingCert"
                        >
                            <FileBadge class="size-3.5" />
                            {{
                                isSavingCert
                                    ? 'Emitiendo...'
                                    : 'Emitir constancia'
                            }}
                        </Button>
                    </div>
                </form>

                <!-- Constancias guardadas -->
                <div class="space-y-2">
                    <p class="font-semibold text-foreground">
                        Constancias emitidas ({{ session.certificates.length }})
                    </p>

                    <div
                        v-if="session.certificates.length === 0"
                        class="rounded-lg border border-dashed border-border py-6 text-center text-muted-foreground"
                    >
                        Sin constancias ni reposos emitidos.
                    </div>

                    <article
                        v-for="cert in session.certificates"
                        :key="cert.id"
                        class="rounded-lg border border-border bg-background/60 p-3 space-y-1.5"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <span class="font-mono font-bold text-primary">
                                    {{ cert.code }}
                                </span>
                                <span class="ml-1.5 font-semibold text-foreground">
                                    {{ cert.type_label }}
                                </span>
                            </div>
                            <div class="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="min-h-10 sm:min-h-7 gap-1 px-2 text-xs sm:text-[11px]"
                                    @click="emit('preview-certificate', cert)"
                                >
                                    <Printer class="size-3" />
                                    PDF
                                </Button>
                                <button
                                    v-if="session.can_manage_clinical_data"
                                    type="button"
                                    aria-label="Eliminar constancia"
                                    class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                    @click="deleteCertificate(cert.id)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </div>
                        </div>

                        <p class="text-[11px] text-muted-foreground tabular-nums">
                            <template v-if="cert.type === 'rest'">
                                Reposo: {{ cert.rest_days }} día(s) ({{
                                    cert.start_date
                                }}
                                al {{ cert.end_date }})
                            </template>
                            <template v-else>
                                Fecha de consulta: {{ cert.start_date }}
                            </template>
                            <span
                                v-if="cert.cie10_code"
                                class="ml-1.5 font-mono text-primary"
                            >
                                · {{ cert.cie10_code }}
                            </span>
                        </p>
                    </article>
                </div>
            </div>
        </div>
    </aside>
</template>
