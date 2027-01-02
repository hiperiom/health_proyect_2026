<script setup lang="ts">
import {
    AlertTriangle,
    Camera,
    Check,
    CheckCircle2,
    FlaskConical,
    FolderOpen,
    Image as ImageIcon,
    Loader2,
    Pill,
    Plus,
    PlusCircle,
    Printer,
    Search,
    Trash2,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, reactive, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    checkCrossAllergyWarning,
    STUDY_CATALOG,
} from '@/data/clinicalCatalogs';
import type {
    ConsultationResourceKey,
    ConsultationResourceMeta,
    ConsultationResourceRecord,
    StructuredCertificate,
    StructuredLabOrder,
    StructuredPrescription,
    StructuredPrescriptionItem,
} from '@/types/medical_consultation';

const props = withDefaults(
    defineProps<{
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
        inline?: boolean;
        resetTrigger?: number | boolean;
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
        inline: false,
        resetTrigger: false,
    },
);

const emit = defineEmits<{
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

// Genérico (fotos, imágenes, archivos)
const titleInput = ref('');
const notesInput = ref('');

// Récipes estructurados
const rxItemsDraft = ref<StructuredPrescriptionItem[]>([]);
const rxNotes = ref('');
const rxForm = reactive<StructuredPrescriptionItem>({
    drug: '',
    presentation: 'Tabletas 500 mg',
    dosage: '1 tableta',
    frequency: 'Cada 8 horas',
    duration: '5 días',
    instructions: '',
});

const allergyWarning = computed<string | null>(() =>
    checkCrossAllergyWarning(props.allergies, [
        rxForm.drug,
        ...rxItemsDraft.value.map((item) => item.drug),
    ]),
);

// Estudios diagnósticos
const labSearch = ref('');
const customStudy = ref('');
const selectedStudies = ref<string[]>([]);
const labPriority = ref<'rutina' | 'urgente'>('rutina');
const labObservations = ref('');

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

// Constancias / Reposos
const certType = ref<'attendance' | 'rest'>('attendance');
const certRestDays = ref(3);
const certStartDate = ref(new Date().toISOString().slice(0, 10));
const certCieCode = ref('');
const certDiagnosis = ref('');
const certObservations = ref('');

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

const activeCount = computed<number>(() => {
    switch (props.resource?.key) {
        case 'recipes':
            return props.prescriptions.length;
        case 'estudios':
            return props.labOrders.length;
        case 'constancias':
            return props.certificates.length;
        default:
            return props.records.length;
    }
});

function prefillCertificateDiagnosis(): void {
    if (!certCieCode.value && props.defaultDiagnosisCode) {
        certCieCode.value = props.defaultDiagnosisCode;
    }

    if (!certDiagnosis.value && props.defaultDiagnosisName) {
        certDiagnosis.value = props.defaultDiagnosisName;
    }
}

watch(
    () => props.resetTrigger,
    (isOpen) => {
        if (isOpen) {
            titleInput.value = '';
            notesInput.value = '';

            if (props.resource?.key === 'constancias') {
                prefillCertificateDiagnosis();
            }
        }
    },
);

watch(
    () => props.resource?.key,
    (nextKey) => {
        if (nextKey === 'constancias') {
            prefillCertificateDiagnosis();
        }
    },
    { immediate: true },
);

function submitRecord(): void {
    if (!props.resource || !titleInput.value.trim() || props.readonly) {
        return;
    }

    emit('add', {
        key: props.resource.key,
        title: titleInput.value.trim(),
        notes: notesInput.value.trim(),
    });

    titleInput.value = '';
    notesInput.value = '';
}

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

function submitPrescription(): void {
    if (props.readonly || props.savingRx) {
        return;
    }

    if (rxForm.drug.trim()) {
        addMedicationDraft();
    }

    if (rxItemsDraft.value.length === 0) {
        return;
    }

    emit('add-prescription', {
        notes: rxNotes.value.trim(),
        items: [...rxItemsDraft.value],
    });

    rxItemsDraft.value = [];
    rxNotes.value = '';
}

function toggleStudy(name: string): void {
    if (selectedStudies.value.includes(name)) {
        selectedStudies.value = selectedStudies.value.filter(
            (item) => item !== name,
        );
    } else {
        selectedStudies.value = [...selectedStudies.value, name];
    }
}

function addCustomStudy(): void {
    const trimmed = customStudy.value.trim();

    if (!trimmed) {
        return;
    }

    if (!selectedStudies.value.includes(trimmed)) {
        selectedStudies.value = [...selectedStudies.value, trimmed];
    }

    customStudy.value = '';
}

function submitLabOrder(): void {
    if (props.readonly || props.savingLab) {
        return;
    }

    if (customStudy.value.trim()) {
        addCustomStudy();
    }

    if (selectedStudies.value.length === 0) {
        return;
    }

    emit('add-lab-order', {
        priority: labPriority.value,
        studies: [...selectedStudies.value],
        observations: labObservations.value.trim(),
    });

    selectedStudies.value = [];
    labObservations.value = '';
    labPriority.value = 'rutina';
}

function submitCertificate(): void {
    if (props.readonly || props.savingCert) {
        return;
    }

    emit('add-certificate', {
        type: certType.value,
        rest_days: certType.value === 'rest' ? Number(certRestDays.value) : 0,
        start_date: certStartDate.value,
        cie10_code: certCieCode.value.trim().toUpperCase(),
        diagnosis: certDiagnosis.value.trim(),
        observations: certObservations.value.trim(),
    });

    certObservations.value = '';
}
</script>

<template>
    <div
        v-if="resource"
        class="mc-resource-panel"
        :class="{ 'is-inline': inline }"
    >
        <section
            class="clinic-glass-subtle mc-resource-summary"
            aria-label="Resumen del recurso"
        >
            <p class="clinic-text-xs text-body mb-0 mc-summary-copy">
                {{ resource.summary }}
            </p>
            <div class="mc-count-pill clinic-text-xs clinic-tabular">
                {{ activeCount }}
                {{
                    activeCount === 1
                        ? 'registro emitido'
                        : 'registros emitidos'
                }}
            </div>
        </section>

        <!-- 1. RÉCIPES MÉDICOS ESTRUCTURADOS -->
        <template v-if="resource.key === 'recipes'">
            <form
                v-if="!readonly"
                class="mc-resource-form"
                aria-label="Emitir récipe médico"
                @submit.prevent="submitPrescription"
            >
                <Transition name="mc-list">
                    <div
                        v-if="allergyWarning"
                        class="mc-allergy-banner clinic-text-xs"
                        role="alert"
                    >
                        <AlertTriangle
                            :size="16"
                            class="flex-shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            <strong>Alerta de alergia cruzada:</strong>
                            El paciente registra alergia a
                            <strong>{{ allergyWarning }}</strong>. Revisa la
                            prescripción antes de emitirla.
                        </span>
                    </div>
                </Transition>

                <div class="mc-field-group">
                    <label
                        for="rx-drug-input"
                        class="clinic-text-xs fw-semibold text-body"
                    >
                        Medicamento / principio activo
                    </label>
                    <Input
                        id="rx-drug-input"
                        v-model="rxForm.drug"
                        name="rx_drug"
                        type="text"
                        autocomplete="off"
                        placeholder="Ej. Acetaminofén, Losartán..."
                        class="mc-sheet-input"
                    />
                </div>

                <div class="mc-two-col">
                    <div class="mc-field-group">
                        <label
                            for="rx-presentation-input"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Presentación
                        </label>
                        <Input
                            id="rx-presentation-input"
                            v-model="rxForm.presentation"
                            name="rx_presentation"
                            type="text"
                            placeholder="Tabletas 500 mg"
                            class="mc-sheet-input"
                        />
                    </div>
                    <div class="mc-field-group">
                        <label
                            for="rx-dosage-input"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Dosis
                        </label>
                        <Input
                            id="rx-dosage-input"
                            v-model="rxForm.dosage"
                            name="rx_dosage"
                            type="text"
                            placeholder="1 tableta"
                            class="mc-sheet-input"
                        />
                    </div>
                </div>

                <div class="mc-two-col">
                    <div class="mc-field-group">
                        <label
                            for="rx-frequency-input"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Frecuencia
                        </label>
                        <Input
                            id="rx-frequency-input"
                            v-model="rxForm.frequency"
                            name="rx_frequency"
                            type="text"
                            placeholder="Cada 8 horas"
                            class="mc-sheet-input"
                        />
                    </div>
                    <div class="mc-field-group">
                        <label
                            for="rx-duration-input"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Duración
                        </label>
                        <Input
                            id="rx-duration-input"
                            v-model="rxForm.duration"
                            name="rx_duration"
                            type="text"
                            placeholder="5 días"
                            class="mc-sheet-input"
                        />
                    </div>
                </div>

                <div class="mc-field-group">
                    <label
                        for="rx-instructions-input"
                        class="clinic-text-xs fw-semibold text-body-secondary"
                    >
                        Indicaciones del medicamento (opcional)
                    </label>
                    <Input
                        id="rx-instructions-input"
                        v-model="rxForm.instructions"
                        name="rx_instructions"
                        type="text"
                        placeholder="Ej. Tomar después de las comidas"
                        class="mc-sheet-input"
                    />
                </div>

                <div class="d-flex justify-content-end">
                    <button
                        type="button"
                        class="mc-secondary-btn clinic-text-xs"
                        :disabled="!rxForm.drug.trim()"
                        @click="addMedicationDraft"
                    >
                        <Plus :size="14" aria-hidden="true" />
                        <span>Añadir a la lista</span>
                    </button>
                </div>

                <TransitionGroup
                    v-if="rxItemsDraft.length > 0"
                    name="mc-list"
                    tag="div"
                    class="mc-draft-items"
                >
                    <div
                        v-for="(item, idx) in rxItemsDraft"
                        :key="`rx-draft-${idx}-${item.drug}`"
                        class="mc-draft-chip-row"
                    >
                        <div class="mc-min-w-0 flex-grow-1">
                            <div class="clinic-text-xs fw-semibold text-body">
                                {{ item.drug }} · {{ item.presentation }}
                            </div>
                            <div class="clinic-text-xs text-body-secondary">
                                {{ item.dosage }} · {{ item.frequency }} ·
                                {{ item.duration }}
                            </div>
                        </div>
                        <button
                            type="button"
                            class="mc-icon-btn is-danger"
                            :aria-label="`Quitar ${item.drug}`"
                            @click="removeMedicationDraft(idx)"
                        >
                            <Trash2 :size="14" aria-hidden="true" />
                        </button>
                    </div>
                </TransitionGroup>

                <div class="mc-field-group">
                    <label
                        for="rx-notes-input"
                        class="clinic-text-xs fw-semibold text-body-secondary"
                    >
                        Notas generales del récipe (opcional)
                    </label>
                    <Input
                        id="rx-notes-input"
                        v-model="rxNotes"
                        name="rx_notes"
                        type="text"
                        placeholder="Ej. Control en 15 días o signos de alarma"
                        class="mc-sheet-input"
                    />
                </div>

                <div class="d-flex justify-content-end pt-1">
                    <Button
                        type="submit"
                        class="mc-submit-btn"
                        :disabled="
                            savingRx ||
                            (!rxForm.drug.trim() && rxItemsDraft.length === 0)
                        "
                    >
                        <Loader2
                            v-if="savingRx"
                            :size="16"
                            class="mc-spinner"
                            aria-hidden="true"
                        />
                        <PlusCircle v-else :size="16" aria-hidden="true" />
                        <span>
                            {{ savingRx ? 'Emitiendo...' : 'Emitir récipe' }}
                        </span>
                    </Button>
                </div>
            </form>

            <section class="mc-records-section">
                <h3 class="mc-section-label clinic-text-xs mb-0">
                    Récipes de esta consulta
                </h3>

                <div v-if="prescriptions.length === 0" class="mc-empty-state">
                    <Pill
                        :size="28"
                        class="mc-empty-icon"
                        aria-hidden="true"
                    />
                    <p class="clinic-text-sm fw-semibold text-body mb-1">
                        Sin récipes emitidos aún
                    </p>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Agrega medicamentos arriba para generar el récipe con
                        alerta de alergias y exportación PDF.
                    </p>
                </div>

                <TransitionGroup
                    v-else
                    name="mc-list"
                    tag="div"
                    class="mc-record-list"
                >
                    <article
                        v-for="rx in prescriptions"
                        :key="rx.id"
                        class="mc-record-item is-column"
                    >
                        <div class="mc-record-head">
                            <div class="mc-min-w-0">
                                <span
                                    class="mc-code-pill clinic-text-xs clinic-tabular"
                                >
                                    {{ rx.code }}
                                </span>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular mt-1"
                                >
                                    {{ rx.issued_at }} · {{ rx.items.length }}
                                    {{
                                        rx.items.length === 1
                                            ? 'medicamento'
                                            : 'medicamentos'
                                    }}
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <button
                                    type="button"
                                    class="mc-icon-btn"
                                    :aria-label="`Vista previa de récipe ${rx.code}`"
                                    title="Vista previa / PDF"
                                    @click="emit('preview-prescription', rx)"
                                >
                                    <Printer :size="16" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="!readonly"
                                    type="button"
                                    class="mc-icon-btn is-danger"
                                    :aria-label="`Eliminar récipe ${rx.code}`"
                                    title="Eliminar récipe"
                                    @click="emit('remove-prescription', rx.id)"
                                >
                                    <Trash2 :size="16" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <ul class="mc-rx-summary-list">
                            <li
                                v-for="(item, idx) in rx.items"
                                :key="`${rx.id}-${idx}`"
                                class="clinic-text-xs text-body"
                            >
                                <strong>{{ item.drug }}</strong>
                                ({{ item.presentation }}) — {{ item.dosage }},
                                {{ item.frequency }} por {{ item.duration }}
                            </li>
                        </ul>
                        <p
                            v-if="rx.notes"
                            class="clinic-text-xs text-body-secondary mb-0"
                        >
                            {{ rx.notes }}
                        </p>
                    </article>
                </TransitionGroup>
            </section>
        </template>

        <!-- 2. ESTUDIOS DIAGNÓSTICOS -->
        <template v-else-if="resource.key === 'estudios'">
            <form
                v-if="!readonly"
                class="mc-resource-form"
                aria-label="Solicitar estudios diagnósticos"
                @submit.prevent="submitLabOrder"
            >
                <div class="mc-field-group">
                    <label
                        for="lab-search-input"
                        class="clinic-text-xs fw-semibold text-body"
                    >
                        Buscar en catálogo de estudios
                    </label>
                    <div class="mc-search-wrap">
                        <Search
                            :size="15"
                            class="mc-search-icon"
                            aria-hidden="true"
                        />
                        <Input
                            id="lab-search-input"
                            v-model="labSearch"
                            name="lab_search"
                            type="search"
                            placeholder="Hematología, perfil, rayos X..."
                            class="mc-sheet-input is-search"
                        />
                    </div>
                </div>

                <div class="mc-study-chips">
                    <button
                        v-for="study in filteredStudies"
                        :key="study.name"
                        type="button"
                        class="mc-study-chip clinic-text-xs"
                        :class="{
                            'is-selected': selectedStudies.includes(
                                study.name,
                            ),
                        }"
                        @click="toggleStudy(study.name)"
                    >
                        <Check
                            v-if="selectedStudies.includes(study.name)"
                            :size="13"
                            aria-hidden="true"
                        />
                        <span>{{ study.name }}</span>
                    </button>
                </div>

                <div class="mc-two-col is-custom-study">
                    <div class="mc-field-group">
                        <label
                            for="lab-custom-input"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Otro estudio personalizado
                        </label>
                        <Input
                            id="lab-custom-input"
                            v-model="customStudy"
                            name="lab_custom"
                            type="text"
                            placeholder="Escribir estudio específico..."
                            class="mc-sheet-input"
                        />
                    </div>
                    <div class="mc-field-group">
                        <span
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Prioridad
                        </span>
                        <div
                            class="mc-segmented"
                            role="group"
                            aria-label="Prioridad de la orden"
                        >
                            <button
                                type="button"
                                class="mc-seg-btn clinic-text-xs"
                                :class="{
                                    'is-active': labPriority === 'rutina',
                                }"
                                @click="labPriority = 'rutina'"
                            >
                                Rutina
                            </button>
                            <button
                                type="button"
                                class="mc-seg-btn is-urgent clinic-text-xs"
                                :class="{
                                    'is-active': labPriority === 'urgente',
                                }"
                                @click="labPriority = 'urgente'"
                            >
                                Urgente
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mc-field-group">
                    <label
                        for="lab-observations-input"
                        class="clinic-text-xs fw-semibold text-body-secondary"
                    >
                        Observaciones o preparación (opcional)
                    </label>
                    <textarea
                        id="lab-observations-input"
                        v-model="labObservations"
                        name="lab_observations"
                        rows="2"
                        placeholder="Ej. Acudir en ayunas de 8 a 12 horas"
                        class="mc-sheet-textarea clinic-text-sm"
                    />
                </div>

                <div
                    class="d-flex align-items-center justify-content-between gap-2 pt-1"
                >
                    <span
                        class="clinic-text-xs text-body-secondary clinic-tabular"
                    >
                        {{ selectedStudies.length }} seleccionado(s)
                    </span>
                    <Button
                        type="submit"
                        class="mc-submit-btn"
                        :disabled="
                            savingLab ||
                            (selectedStudies.length === 0 &&
                                !customStudy.trim())
                        "
                    >
                        <Loader2
                            v-if="savingLab"
                            :size="16"
                            class="mc-spinner"
                            aria-hidden="true"
                        />
                        <PlusCircle v-else :size="16" aria-hidden="true" />
                        <span>
                            {{ savingLab ? 'Guardando...' : 'Emitir orden' }}
                        </span>
                    </Button>
                </div>
            </form>

            <section class="mc-records-section">
                <h3 class="mc-section-label clinic-text-xs mb-0">
                    Órdenes emitidas
                </h3>

                <div v-if="labOrders.length === 0" class="mc-empty-state">
                    <FlaskConical
                        :size="28"
                        class="mc-empty-icon"
                        aria-hidden="true"
                    />
                    <p class="clinic-text-sm fw-semibold text-body mb-1">
                        Sin órdenes de estudios aún
                    </p>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Selecciona uno o varios estudios del catálogo para
                        emitir la solicitud.
                    </p>
                </div>

                <TransitionGroup
                    v-else
                    name="mc-list"
                    tag="div"
                    class="mc-record-list"
                >
                    <article
                        v-for="order in labOrders"
                        :key="order.id"
                        class="mc-record-item is-column"
                    >
                        <div class="mc-record-head">
                            <div
                                class="d-flex flex-wrap align-items-center gap-2 mc-min-w-0"
                            >
                                <span
                                    class="mc-code-pill clinic-text-xs clinic-tabular"
                                >
                                    {{ order.code }}
                                </span>
                                <span
                                    class="mc-priority-pill clinic-text-xs"
                                    :class="{
                                        'is-urgent':
                                            order.priority === 'urgente',
                                    }"
                                >
                                    {{
                                        order.priority === 'urgente'
                                            ? 'Urgente'
                                            : 'Rutina'
                                    }}
                                </span>
                            </div>
                            <button
                                v-if="!readonly"
                                type="button"
                                class="mc-icon-btn is-danger"
                                :aria-label="`Eliminar orden ${order.code}`"
                                @click="emit('remove-lab-order', order.id)"
                            >
                                <Trash2 :size="16" aria-hidden="true" />
                            </button>
                        </div>
                        <div class="mc-ordered-tags">
                            <span
                                v-for="study in order.studies"
                                :key="`${order.id}-${study}`"
                                class="mc-tag clinic-text-xs"
                            >
                                {{ study }}
                            </span>
                        </div>
                        <p
                            v-if="order.observations"
                            class="clinic-text-xs text-body-secondary mb-0"
                        >
                            {{ order.observations }}
                        </p>
                    </article>
                </TransitionGroup>
            </section>
        </template>

        <!-- 3. CONSTANCIAS Y REPOSOS -->
        <template v-else-if="resource.key === 'constancias'">
            <form
                v-if="!readonly"
                class="mc-resource-form"
                aria-label="Emitir constancia médica o reposo"
                @submit.prevent="submitCertificate"
            >
                <div
                    class="mc-segmented"
                    role="group"
                    aria-label="Tipo de constancia"
                >
                    <button
                        type="button"
                        class="mc-seg-btn clinic-text-xs"
                        :class="{
                            'is-active': certType === 'attendance',
                        }"
                        @click="certType = 'attendance'"
                    >
                        Asistencia
                    </button>
                    <button
                        type="button"
                        class="mc-seg-btn clinic-text-xs"
                        :class="{ 'is-active': certType === 'rest' }"
                        @click="certType = 'rest'"
                    >
                        Reposo Médico
                    </button>
                </div>

                <div class="mc-two-col">
                    <div class="mc-field-group">
                        <label
                            for="cert-start-date"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Fecha de inicio
                        </label>
                        <Input
                            id="cert-start-date"
                            v-model="certStartDate"
                            name="cert_start_date"
                            type="date"
                            class="mc-sheet-input clinic-tabular"
                        />
                    </div>
                    <div v-if="certType === 'rest'" class="mc-field-group">
                        <label
                            for="cert-rest-days"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Días de reposo
                        </label>
                        <Input
                            id="cert-rest-days"
                            v-model.number="certRestDays"
                            name="cert_rest_days"
                            type="number"
                            min="1"
                            max="90"
                            class="mc-sheet-input clinic-tabular"
                        />
                    </div>
                </div>

                <div
                    v-if="certType === 'rest' && certPreviewEndDate"
                    class="mc-inline-hint clinic-text-xs clinic-tabular"
                >
                    Vigencia estimada hasta:
                    <strong>{{ certPreviewEndDate }}</strong>
                </div>

                <div class="mc-two-col">
                    <div class="mc-field-group">
                        <label
                            for="cert-cie-input"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Código CIE-11
                        </label>
                        <Input
                            id="cert-cie-input"
                            v-model="certCieCode"
                            name="cert_cie_code"
                            type="text"
                            placeholder="Ej. BA00"
                            class="mc-sheet-input is-mono"
                        />
                    </div>
                    <div class="mc-field-group">
                        <label
                            for="cert-diagnosis-input"
                            class="clinic-text-xs fw-semibold text-body-secondary"
                        >
                            Diagnóstico
                        </label>
                        <Input
                            id="cert-diagnosis-input"
                            v-model="certDiagnosis"
                            name="cert_diagnosis"
                            type="text"
                            placeholder="Descripción diagnóstica"
                            class="mc-sheet-input"
                        />
                    </div>
                </div>

                <div class="mc-field-group">
                    <label
                        for="cert-observations-input"
                        class="clinic-text-xs fw-semibold text-body-secondary"
                    >
                        Observaciones (opcional)
                    </label>
                    <textarea
                        id="cert-observations-input"
                        v-model="certObservations"
                        name="cert_observations"
                        rows="2"
                        placeholder="Indicaciones adicionales para la constancia..."
                        class="mc-sheet-textarea clinic-text-sm"
                    />
                </div>

                <div class="d-flex justify-content-end pt-1">
                    <Button
                        type="submit"
                        class="mc-submit-btn"
                        :disabled="savingCert"
                    >
                        <Loader2
                            v-if="savingCert"
                            :size="16"
                            class="mc-spinner"
                            aria-hidden="true"
                        />
                        <CheckCircle2 v-else :size="16" aria-hidden="true" />
                        <span>
                            {{
                                savingCert
                                    ? 'Emitiendo...'
                                    : certType === 'rest'
                                      ? 'Emitir reposo médico'
                                      : 'Emitir constancia'
                            }}
                        </span>
                    </Button>
                </div>
            </form>

            <section class="mc-records-section">
                <h3 class="mc-section-label clinic-text-xs mb-0">
                    Constancias emitidas
                </h3>

                <div v-if="certificates.length === 0" class="mc-empty-state">
                    <CheckCircle2
                        :size="28"
                        class="mc-empty-icon"
                        aria-hidden="true"
                    />
                    <p class="clinic-text-sm fw-semibold text-body mb-1">
                        Sin constancias emitidas aún
                    </p>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Emite constancias de asistencia o reposos médicos listos
                        para imprimir o exportar en PDF.
                    </p>
                </div>

                <TransitionGroup
                    v-else
                    name="mc-list"
                    tag="div"
                    class="mc-record-list"
                >
                    <article
                        v-for="cert in certificates"
                        :key="cert.id"
                        class="mc-record-item is-column"
                    >
                        <div class="mc-record-head">
                            <div class="mc-min-w-0">
                                <span
                                    class="mc-code-pill clinic-text-xs clinic-tabular"
                                >
                                    {{ cert.code }}
                                </span>
                                <div
                                    class="clinic-text-sm fw-semibold text-body mt-1"
                                >
                                    {{ cert.type_label }}
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{ cert.start_date }}
                                    <template v-if="cert.type === 'rest'">
                                        → {{ cert.end_date }} ({{
                                            cert.rest_days
                                        }}
                                        {{
                                            cert.rest_days === 1
                                                ? 'día'
                                                : 'días'
                                        }})
                                    </template>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <button
                                    type="button"
                                    class="mc-icon-btn"
                                    :aria-label="`Vista previa de constancia ${cert.code}`"
                                    title="Vista previa / PDF"
                                    @click="emit('preview-certificate', cert)"
                                >
                                    <Printer :size="16" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="!readonly"
                                    type="button"
                                    class="mc-icon-btn is-danger"
                                    :aria-label="`Eliminar constancia ${cert.code}`"
                                    @click="
                                        emit('remove-certificate', cert.id)
                                    "
                                >
                                    <Trash2 :size="16" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <p
                            v-if="cert.diagnosis || cert.cie10_code"
                            class="clinic-text-xs text-body-secondary mb-0"
                        >
                            <strong v-if="cert.cie10_code">
                                {{ cert.cie10_code }}
                            </strong>
                            {{ cert.diagnosis }}
                        </p>
                    </article>
                </TransitionGroup>
            </section>
        </template>

        <!-- 4. RECURSOS GENÉRICOS (Fotografías, Imágenes, Archivos) -->
        <template v-else>
            <form
                v-if="!readonly"
                class="mc-resource-form"
                aria-label="Agregar nuevo registro clínico"
                @submit.prevent="submitRecord"
            >
                <div class="mc-field-group">
                    <label
                        for="resource-title-input"
                        class="clinic-text-xs fw-semibold text-body"
                    >
                        Título o indicación
                    </label>
                    <Input
                        id="resource-title-input"
                        v-model="titleInput"
                        name="resource_title"
                        type="text"
                        autocomplete="off"
                        :placeholder="`Nuevo registro en ${resource.label.toLowerCase()}...`"
                        class="mc-sheet-input"
                    />
                </div>

                <div class="mc-field-group">
                    <label
                        for="resource-notes-input"
                        class="clinic-text-xs fw-semibold text-body-secondary"
                    >
                        Detalle u observaciones (opcional)
                    </label>
                    <Input
                        id="resource-notes-input"
                        v-model="notesInput"
                        name="resource_notes"
                        type="text"
                        autocomplete="off"
                        placeholder="Hallazgos, fecha de estudio o notas"
                        class="mc-sheet-input"
                    />
                </div>

                <div class="d-flex justify-content-end pt-1">
                    <Button
                        type="submit"
                        class="mc-submit-btn"
                        :disabled="!titleInput.trim()"
                    >
                        <Plus :size="16" aria-hidden="true" />
                        <span>Agregar registro</span>
                    </Button>
                </div>
            </form>

            <section
                class="mc-records-section"
                aria-label="Registros vinculados"
            >
                <h3 class="mc-section-label clinic-text-xs mb-0">
                    Registros de esta consulta
                </h3>

                <div v-if="records.length === 0" class="mc-empty-state">
                    <div class="mc-empty-icon" aria-hidden="true">
                        <component
                            :is="RESOURCE_ICONS[resource.key]"
                            :size="28"
                        />
                    </div>
                    <p class="clinic-text-sm fw-semibold text-body mb-1">
                        No hay {{ resource.title.toLowerCase() }} registrados
                    </p>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Usa el formulario superior para añadir elementos
                        vinculados a este encuentro.
                    </p>
                </div>

                <TransitionGroup
                    v-else
                    name="mc-list"
                    tag="div"
                    class="mc-record-list"
                >
                    <article
                        v-for="record in records"
                        :key="record.id"
                        class="mc-record-item"
                    >
                        <div class="mc-min-w-0 flex-grow-1">
                            <div
                                class="clinic-text-sm fw-semibold text-body mc-record-title"
                            >
                                {{ record.title }}
                            </div>
                            <p
                                v-if="record.notes"
                                class="clinic-text-xs text-body-secondary mb-0 mt-1 mc-record-notes"
                            >
                                {{ record.notes }}
                            </p>
                            <div
                                class="clinic-text-xs text-body-secondary clinic-tabular mt-2"
                            >
                                Registrado: {{ record.createdAt }}
                            </div>
                        </div>

                        <button
                            v-if="!readonly"
                            type="button"
                            class="mc-icon-btn is-danger flex-shrink-0"
                            :aria-label="`Eliminar ${record.title}`"
                            title="Eliminar registro"
                            @click="
                                emit('remove', {
                                    key: resource.key,
                                    id: record.id,
                                })
                            "
                        >
                            <Trash2 :size="16" aria-hidden="true" />
                        </button>
                    </article>
                </TransitionGroup>
            </section>
        </template>
    </div>
</template>

<style scoped>
.mc-min-w-0 {
    min-width: 0;
}

.mc-resource-panel {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: 1.25rem;
    overscroll-behavior: contain;
}

.mc-resource-panel.is-inline {
    flex: none;
    overflow-y: visible;
    padding: 0;
    gap: 1rem;
}

.mc-resource-summary {
    border-radius: 0.75rem;
    padding: 0.875rem 1rem;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.625rem;
}

.mc-summary-copy {
    line-height: 1.5;
    flex: 1 1 14rem;
}

.mc-count-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    font-weight: 600;
    white-space: nowrap;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.mc-resource-form {
    display: flex;
    flex-direction: column;
    gap: 0.875rem;
    padding: 1rem;
    border-radius: 0.75rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.mc-allergy-banner {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
    padding: 0.625rem 0.75rem;
    border-radius: 0.625rem;
    background-color: var(--bs-danger-bg-subtle);
    border: 1px solid var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.mc-two-col {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.75rem;
}

@media (min-width: 480px) {
    .mc-two-col {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .mc-two-col.is-custom-study {
        grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
    }
}

.mc-field-group {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    min-width: 0;
}

.mc-sheet-input {
    width: 100%;
    min-height: 2.625rem;
    border-radius: 0.5rem;
    border: 1px solid var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    padding: 0.45rem 0.75rem;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-sheet-input:focus-visible {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
    outline: none;
}

.mc-sheet-input.is-mono {
    font-family: var(--bs-font-monospace);
    text-transform: uppercase;
}

.mc-sheet-input.is-search {
    padding-inline-start: 2.25rem;
}

.mc-search-wrap {
    position: relative;
    display: flex;
    align-items: center;
}

.mc-search-icon {
    position: absolute;
    left: 0.75rem;
    color: var(--bs-secondary-color);
    pointer-events: none;
    z-index: 1;
}

.mc-sheet-textarea {
    width: 100%;
    min-height: 4.5rem;
    border-radius: 0.5rem;
    border: 1px solid var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    padding: 0.5rem 0.75rem;
    resize: vertical;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-sheet-textarea:focus-visible {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
    outline: none;
}

.mc-secondary-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.25rem;
    padding: 0.25rem 0.75rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-secondary-btn:hover:not(:disabled) {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary);
}

.mc-secondary-btn:focus-visible,
.mc-study-chip:focus-visible,
.mc-seg-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.mc-secondary-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.mc-draft-items {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.mc-draft-chip-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.5rem 0.65rem;
    border-radius: 0.5rem;
    background-color: var(--clinic-surface);
    border: 1px solid var(--bs-border-color);
}

.mc-study-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    max-height: 11rem;
    overflow-y: auto;
    padding: 0.125rem;
}

.mc-study-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    min-height: 2.15rem;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-study-chip:hover {
    border-color: var(--bs-primary);
}

.mc-study-chip.is-selected {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.mc-segmented {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.25rem;
    padding: 0.2rem;
    border-radius: 0.5rem;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
}

.mc-seg-btn {
    min-height: 2.25rem;
    border: 0;
    border-radius: 0.375rem;
    background: transparent;
    color: var(--bs-secondary-color);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-seg-btn.is-active {
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
    box-shadow: var(--clinic-shadow-2xs);
}

.mc-seg-btn.is-urgent.is-active {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.mc-inline-hint {
    padding: 0.45rem 0.7rem;
    border-radius: 0.5rem;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.mc-submit-btn {
    min-height: 2.625rem;
    padding-inline: 1.125rem;
    border-radius: 0.5rem;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.mc-submit-btn:active:not(:disabled) {
    transform: scale(0.97);
}

.mc-submit-btn:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

.mc-records-section {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.mc-section-label {
    font-weight: 600;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    color: var(--bs-secondary-color);
}

.mc-empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 1.75rem 1.25rem;
    border-radius: 0.75rem;
    border: 1px dashed rgba(var(--bs-body-color-rgb), 0.18);
    background-color: var(--clinic-glass-subtle-bg);
}

.mc-empty-icon {
    color: var(--bs-secondary-color);
    opacity: 0.55;
    margin-bottom: 0.5rem;
}

.mc-record-list {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
    position: relative;
}

.mc-record-item {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.875rem 1rem;
    border-radius: 0.75rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
}

.mc-record-item.is-column {
    flex-direction: column;
    align-items: stretch;
    gap: 0.55rem;
}

.mc-record-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.5rem;
}

.mc-code-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.1rem 0.5rem;
    border-radius: 9999px;
    font-family: var(--bs-font-monospace);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.mc-priority-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.1rem 0.5rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.mc-priority-pill.is-urgent {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border: 1px solid var(--bs-danger-border-subtle);
}

.mc-rx-summary-list {
    margin: 0;
    padding-inline-start: 1.15rem;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.mc-ordered-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.mc-tag {
    padding: 0.15rem 0.55rem;
    border-radius: 0.45rem;
    background-color: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-body-color);
    font-weight: 500;
}

.mc-record-title,
.mc-record-notes {
    overflow-wrap: anywhere;
}

.mc-icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.375rem;
    min-height: 2.375rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.mc-icon-btn:hover {
    color: var(--bs-primary-text-emphasis);
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
}

.mc-icon-btn.is-danger:hover {
    color: var(--bs-danger-text-emphasis);
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
}

.mc-icon-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.mc-icon-btn:active {
    transform: scale(0.97);
}

.mc-spinner {
    animation: mc-spin 0.8s linear infinite;
}

@keyframes mc-spin {
    to {
        transform: rotate(360deg);
    }
}

.mc-list-enter-active,
.mc-list-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.mc-list-enter-from,
.mc-list-leave-to {
    opacity: 0;
    transform: translate3d(0, -6px, 0);
}

.mc-list-move {
    transition: transform 200ms var(--clinic-ease-out);
}

@media (prefers-reduced-motion: reduce) {
    .mc-sheet-input,
    .mc-sheet-textarea,
    .mc-secondary-btn,
    .mc-study-chip,
    .mc-seg-btn,
    .mc-submit-btn,
    .mc-icon-btn,
    .mc-spinner,
    .mc-list-enter-active,
    .mc-list-leave-active,
    .mc-list-move {
        transition: none;
        animation: none;
    }
}
</style>
