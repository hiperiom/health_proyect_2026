<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    ArrowLeft,
    BedDouble,
    Calendar,
    CheckCircle2,
    Clock,
    HeartPulse,
    Info,
    Lock,
    Pencil,
    Pill,
    Plus,
    Scissors,
    ShieldAlert,
    Trash2,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dashboard } from '@/routes';
import { index as patientDashboardIndexRoute } from '@/routes/patient-dashboard';
import {
    destroy as destroyAntecedentRoute,
    index as medicalHistoryIndexRoute,
    store as storeAntecedentRoute,
    update as updateAntecedentRoute,
} from '@/routes/patient-dashboard/medical-history';
import type {
    PatientAllergyItem,
    PatientAntecedentType,
    PatientAntecedentsPayload,
    PatientConditionItem,
    PatientHistoryItem,
} from '@/types/patient_medical_history';
import type { BookingBeneficiaryOption } from '@/types/patient_relatives';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Pacientes',
                href: patientDashboardIndexRoute().url,
            },
            {
                title: 'Mis Antecedentes Médicos',
                href: medicalHistoryIndexRoute().url,
            },
        ],
    }),
});

const props = defineProps<{
    antecedents: PatientAntecedentsPayload;
    selectedBeneficiaryId: number;
    selectedBeneficiaryName: string;
    isViewingSelf: boolean;
    eligibleBeneficiaries: BookingBeneficiaryOption[];
    today: string;
}>();

type TabMeta = {
    type: PatientAntecedentType;
    label: string;
    singular: string;
    icon: Component;
    tone: 'danger' | 'primary' | 'info' | 'warning' | 'success';
    emptyTitle: string;
    emptyDescription: string;
    addLabel: string;
    count: number;
};

const activeTab = ref<PatientAntecedentType>('allergy');
const formSheetOpen = ref(false);
const editingId = ref<number | null>(null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<{
    type: PatientAntecedentType;
    id: number;
    label: string;
} | null>(null);
const isDeleting = ref(false);

const tabs = computed<TabMeta[]>(() => [
    {
        type: 'allergy',
        label: 'Alergias',
        singular: 'alergia',
        icon: ShieldAlert,
        tone: 'danger',
        emptyTitle: 'Sin alergias registradas',
        emptyDescription:
            'Indica si eres alérgico a algún medicamento, alimento, látex u otra sustancia para alertar al médico.',
        addLabel: 'Registrar alergia',
        count: props.antecedents.summary.allergies,
    },
    {
        type: 'condition',
        label: 'Condiciones',
        singular: 'condición médica',
        icon: HeartPulse,
        tone: 'primary',
        emptyTitle: 'Sin condiciones preexistentes',
        emptyDescription:
            'Agrega diagnósticos previos como hipertensión, diabetes, asma o enfermedades crónicas.',
        addLabel: 'Registrar condición',
        count: props.antecedents.summary.conditions,
    },
    {
        type: 'surgery',
        label: 'Cirugías',
        singular: 'cirugía previa',
        icon: Scissors,
        tone: 'info',
        emptyTitle: 'Sin cirugías registradas',
        emptyDescription:
            'Documenta operaciones anteriores con fecha aproximada y detalles relevantes.',
        addLabel: 'Registrar cirugía',
        count: props.antecedents.summary.surgeries,
    },
    {
        type: 'hospitalization',
        label: 'Hospitalizaciones',
        singular: 'hospitalización previa',
        icon: BedDouble,
        tone: 'warning',
        emptyTitle: 'Sin hospitalizaciones registradas',
        emptyDescription:
            'Registra ingresos hospitalarios previos, motivo y duración aproximada.',
        addLabel: 'Registrar hospitalización',
        count: props.antecedents.summary.hospitalizations,
    },
    {
        type: 'medication',
        label: 'Medicamentos',
        singular: 'medicamento permanente',
        icon: Pill,
        tone: 'success',
        emptyTitle: 'Sin medicamentos permanentes',
        emptyDescription:
            'Lista los tratamientos de uso continuo con su dosis y frecuencia habitual.',
        addLabel: 'Registrar medicamento',
        count: props.antecedents.summary.medications,
    },
]);

const currentTabMeta = computed<TabMeta>(
    () => tabs.value.find((tab) => tab.type === activeTab.value) ?? tabs.value[0],
);

const form = useForm({
    beneficiary_user_id: props.selectedBeneficiaryId,
    type: 'allergy' as PatientAntecedentType,
    substance: '',
    category: 'medication',
    criticality: 'high',
    reaction: '',
    display_name: '',
    severity: 'moderate',
    onset_date: '',
    notes: '',
    title: '',
    description: '',
    event_date: '',
});

const sheetTitle = computed(() => {
    const meta =
        tabs.value.find((tab) => tab.type === form.type) ?? currentTabMeta.value;
    return editingId.value === null
        ? `Registrar ${meta.singular}`
        : `Editar ${meta.singular}`;
});

function selectBeneficiary(event: Event): void {
    const target = event.target as HTMLSelectElement | null;
    const beneficiaryId = target ? Number(target.value) : props.selectedBeneficiaryId;
    if (!Number.isFinite(beneficiaryId) || beneficiaryId <= 0) {
        return;
    }

    router.get(
        medicalHistoryIndexRoute().url,
        { beneficiary_user_id: beneficiaryId },
        { preserveScroll: true, preserveState: false },
    );
}

function resetFormFields(type: PatientAntecedentType): void {
    form.clearErrors();
    form.beneficiary_user_id = props.selectedBeneficiaryId;
    form.type = type;
    form.substance = '';
    form.category = type === 'allergy' ? 'medication' : 'chronic';
    form.criticality = 'high';
    form.reaction = '';
    form.display_name = '';
    form.severity = 'moderate';
    form.onset_date = '';
    form.notes = '';
    form.title = '';
    form.description = '';
    form.event_date = '';
}

function openCreateSheet(type: PatientAntecedentType = activeTab.value): void {
    editingId.value = null;
    resetFormFields(type);
    formSheetOpen.value = true;
}

function openEditAllergy(item: PatientAllergyItem): void {
    editingId.value = item.id;
    resetFormFields('allergy');
    form.substance = item.substance;
    form.category = item.category;
    form.criticality = item.criticality;
    form.reaction = item.reaction ?? '';
    formSheetOpen.value = true;
}

function openEditCondition(item: PatientConditionItem): void {
    editingId.value = item.id;
    resetFormFields('condition');
    form.display_name = item.display_name;
    form.category = item.category;
    form.severity = item.severity ?? '';
    form.onset_date = item.onset_date ?? '';
    form.notes = item.notes ?? '';
    formSheetOpen.value = true;
}

function openEditHistory(
    type: 'surgery' | 'hospitalization' | 'medication',
    item: PatientHistoryItem,
): void {
    editingId.value = item.id;
    resetFormFields(type);
    form.title = item.title;
    form.description = item.description ?? '';
    form.event_date = item.event_date ?? '';
    formSheetOpen.value = true;
}

function submitForm(): void {
    form.beneficiary_user_id = props.selectedBeneficiaryId;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            formSheetOpen.value = false;
            editingId.value = null;
            form.clearErrors();
        },
    };

    if (editingId.value === null) {
        form.post(storeAntecedentRoute().url, options);
        return;
    }

    form.patch(
        updateAntecedentRoute({
            type: form.type,
            id: editingId.value,
        }).url,
        options,
    );
}

function confirmDelete(
    type: PatientAntecedentType,
    id: number,
    label: string,
): void {
    itemToDelete.value = { type, id, label };
    deleteDialogOpen.value = true;
}

function executeDelete(): void {
    if (!itemToDelete.value) {
        return;
    }

    isDeleting.value = true;
    router.delete(
        destroyAntecedentRoute({
            type: itemToDelete.value.type,
            id: itemToDelete.value.id,
        }).url,
        {
            data: { beneficiary_user_id: props.selectedBeneficiaryId },
            preserveScroll: true,
            onFinish: () => {
                isDeleting.value = false;
                deleteDialogOpen.value = false;
                itemToDelete.value = null;
            },
        },
    );
}

function criticalityBadgeClass(criticality: string): string {
    if (criticality === 'high') {
        return 'pmh-pill--danger';
    }
    if (criticality === 'medium') {
        return 'pmh-pill--warning';
    }
    return 'pmh-pill--neutral';
}

const formErrorMap = computed(() => form.errors as Record<string, string>);
</script>

<template>
    <div class="pmh-page container-fluid py-3 py-md-4 px-3 px-md-4">
        <Head title="Mis Antecedentes Médicos" />

        <!-- Encabezado principal -->
        <header
            class="pmh-header d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4"
        >
            <div class="d-flex align-items-start gap-3 min-w-0">
                <div class="pmh-header-icon flex-shrink-0" aria-hidden="true">
                    <Activity :size="22" />
                </div>
                <div class="min-w-0">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h1 class="pmh-title mb-0">Mis Antecedentes Médicos</h1>
                        <span
                            v-if="antecedents.mrn"
                            class="pmh-pill pmh-pill--neutral clinic-tabular"
                        >
                            HC: {{ antecedents.mrn }}
                        </span>
                    </div>
                    <p class="pmh-subtitle mb-0">
                        <template v-if="isViewingSelf">
                            Registra tus alergias, condiciones, cirugías,
                            hospitalizaciones y medicación permanente para una
                            mejor evaluación médica.
                        </template>
                        <template v-else>
                            Gestionando antecedentes médicos de
                            <strong>{{ selectedBeneficiaryName }}</strong>.
                        </template>
                    </p>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <div
                    v-if="eligibleBeneficiaries.length > 1"
                    class="pmh-beneficiary-wrap d-flex align-items-center gap-2"
                >
                    <label
                        for="pmh-beneficiary-select"
                        class="pmh-beneficiary-label mb-0 d-inline-flex align-items-center gap-1"
                    >
                        <Users :size="14" aria-hidden="true" />
                        <span>Paciente:</span>
                    </label>
                    <select
                        id="pmh-beneficiary-select"
                        name="beneficiary_user_id"
                        class="form-select form-select-sm pmh-beneficiary-select"
                        :value="selectedBeneficiaryId"
                        @change="selectBeneficiary"
                    >
                        <option
                            v-for="option in eligibleBeneficiaries"
                            :key="option.userId"
                            :value="option.userId"
                        >
                            {{ option.fullName }}
                            {{ option.isSelf ? '(Titular)' : `(${option.relationshipLabel})` }}
                        </option>
                    </select>
                </div>

                <Link
                    :href="patientDashboardIndexRoute().url"
                    class="btn btn-outline-secondary pmh-btn-touch d-inline-flex align-items-center gap-2"
                >
                    <ArrowLeft :size="16" aria-hidden="true" />
                    <span>Volver al panel</span>
                </Link>

                <button
                    type="button"
                    class="btn pmh-btn-primary pmh-btn-touch d-inline-flex align-items-center gap-2"
                    @click="openCreateSheet(activeTab)"
                >
                    <Plus :size="16" aria-hidden="true" />
                    <span>{{ currentTabMeta.addLabel }}</span>
                </button>
            </div>
        </header>

        <!-- Aviso informativo clínico -->
        <div
            class="pmh-info-banner d-flex align-items-start gap-2 gap-md-3 mb-4"
            role="note"
        >
            <Info
                :size="18"
                class="pmh-info-icon flex-shrink-0 mt-1"
                aria-hidden="true"
            />
            <div class="clinic-text-sm">
                <strong>Sincronización automática con tu equipo médico.</strong>
                Los antecedentes que registres aparecen al instante en la
                consulta presencial y en la videoconsulta del doctor. Una vez
                que un médico verifica o firma un registro, queda bloqueado por
                integridad clínica.
                <span
                    v-if="antecedents.summary.pendingValidation > 0"
                    class="pmh-pending-inline clinic-tabular ms-1"
                >
                    ({{ antecedents.summary.pendingValidation }} pendiente(s) de
                    validación médica)
                </span>
            </div>
        </div>

        <!-- 5 Tarjetas KPI interactivas (actúan como pestañas) -->
        <section
            aria-label="Resumen de antecedentes médicos"
            class="mb-4"
        >
            <div
                class="row g-2 g-md-3"
                role="tablist"
                aria-label="Categorías de antecedentes"
            >
                <div
                    v-for="tab in tabs"
                    :key="`kpi-${tab.type}`"
                    class="col-6 col-md-4 col-xl"
                    role="presentation"
                >
                    <button
                        :id="`pmh-tab-${tab.type}`"
                        type="button"
                        role="tab"
                        class="pmh-kpi-card w-100 text-start"
                        :class="[
                            `pmh-kpi-card--${tab.tone}`,
                            { 'is-active': activeTab === tab.type },
                        ]"
                        :aria-selected="activeTab === tab.type"
                        :aria-controls="`pmh-panel-${tab.type}`"
                        @click="activeTab = tab.type"
                    >
                        <div
                            class="d-flex align-items-center justify-content-between gap-2 mb-2"
                        >
                            <span class="pmh-kpi-label">{{ tab.label }}</span>
                            <span class="pmh-kpi-icon" aria-hidden="true">
                                <component :is="tab.icon" :size="16" />
                            </span>
                        </div>
                        <div class="pmh-kpi-value clinic-tabular">
                            {{ tab.count }}
                        </div>
                        <div class="pmh-kpi-hint">
                            {{ tab.count === 1 ? 'registro activo' : 'registros activos' }}
                        </div>
                    </button>
                </div>
            </div>
        </section>

        <!-- Panel Principal con el listado de la categoría seleccionada -->
        <section class="pmh-card">
            <div class="p-3 p-md-4">
                <!-- TAB 1: ALERGIAS -->
                <div
                    v-if="activeTab === 'allergy'"
                    id="pmh-panel-allergy"
                    role="tabpanel"
                    aria-labelledby="pmh-tab-allergy"
                >
                    <div
                        v-if="antecedents.allergies.length === 0"
                        class="pmh-empty"
                    >
                        <div class="pmh-empty-icon pmh-empty-icon--danger" aria-hidden="true">
                            <ShieldAlert :size="24" />
                        </div>
                        <h2 class="pmh-empty-title">
                            {{ currentTabMeta.emptyTitle }}
                        </h2>
                        <p class="pmh-empty-desc">
                            {{ currentTabMeta.emptyDescription }}
                        </p>
                        <button
                            type="button"
                            class="btn pmh-btn-primary pmh-btn-touch d-inline-flex align-items-center gap-2"
                            @click="openCreateSheet('allergy')"
                        >
                            <Plus :size="16" aria-hidden="true" />
                            <span>Registrar alergia</span>
                        </button>
                    </div>

                    <div v-else class="pmh-list">
                        <article
                            v-for="item in antecedents.allergies"
                            :key="item.id"
                            class="pmh-item"
                        >
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h3 class="pmh-item-title mb-0">
                                        {{ item.substance }}
                                    </h3>
                                    <span
                                        class="pmh-pill"
                                        :class="criticalityBadgeClass(item.criticality)"
                                    >
                                        <AlertTriangle :size="12" aria-hidden="true" />
                                        {{ item.criticality_label }}
                                    </span>
                                    <span class="pmh-pill pmh-pill--neutral">
                                        {{ item.category_label }}
                                    </span>
                                    <span
                                        v-if="item.is_verified_by_doctor"
                                        class="pmh-pill pmh-pill--success"
                                    >
                                        <CheckCircle2 :size="12" aria-hidden="true" />
                                        Verificado por médico
                                    </span>
                                    <span
                                        v-else
                                        class="pmh-pill pmh-pill--warning"
                                    >
                                        <Clock :size="12" aria-hidden="true" />
                                        Declarado por paciente
                                    </span>
                                </div>
                                <p v-if="item.reaction" class="pmh-item-desc mb-0">
                                    Reacción: {{ item.reaction }}
                                </p>
                            </div>

                            <div class="pmh-item-actions flex-shrink-0">
                                <template v-if="item.can_patient_manage">
                                    <button
                                        type="button"
                                        class="btn btn-outline-secondary btn-sm pmh-icon-btn"
                                        :aria-label="`Editar alergia ${item.substance}`"
                                        @click="openEditAllergy(item)"
                                    >
                                        <Pencil :size="15" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-outline-danger btn-sm pmh-icon-btn"
                                        :aria-label="`Eliminar alergia ${item.substance}`"
                                        @click="
                                            confirmDelete(
                                                'allergy',
                                                item.id,
                                                item.substance,
                                            )
                                        "
                                    >
                                        <Trash2 :size="15" aria-hidden="true" />
                                    </button>
                                </template>
                                <span
                                    v-else
                                    class="pmh-locked-note d-inline-flex align-items-center gap-1"
                                >
                                    <Lock :size="13" aria-hidden="true" />
                                    <span>Protegido</span>
                                </span>
                            </div>
                        </article>
                    </div>
                </div>

                <!-- TAB 2: CONDICIONES -->
                <div
                    v-if="activeTab === 'condition'"
                    id="pmh-panel-condition"
                    role="tabpanel"
                    aria-labelledby="pmh-tab-condition"
                >
                    <div
                        v-if="antecedents.conditions.length === 0"
                        class="pmh-empty"
                    >
                        <div class="pmh-empty-icon pmh-empty-icon--primary" aria-hidden="true">
                            <HeartPulse :size="24" />
                        </div>
                        <h2 class="pmh-empty-title">
                            {{ currentTabMeta.emptyTitle }}
                        </h2>
                        <p class="pmh-empty-desc">
                            {{ currentTabMeta.emptyDescription }}
                        </p>
                        <button
                            type="button"
                            class="btn pmh-btn-primary pmh-btn-touch d-inline-flex align-items-center gap-2"
                            @click="openCreateSheet('condition')"
                        >
                            <Plus :size="16" aria-hidden="true" />
                            <span>Registrar condición</span>
                        </button>
                    </div>

                    <div v-else class="pmh-list">
                        <article
                            v-for="item in antecedents.conditions"
                            :key="item.id"
                            class="pmh-item"
                        >
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h3 class="pmh-item-title mb-0">
                                        {{ item.display_name }}
                                    </h3>
                                    <span class="pmh-pill pmh-pill--neutral">
                                        {{ item.category_label }}
                                    </span>
                                    <span
                                        v-if="item.severity_label"
                                        class="pmh-pill pmh-pill--info"
                                    >
                                        {{ item.severity_label }}
                                    </span>
                                    <span
                                        v-if="item.is_verified_by_doctor"
                                        class="pmh-pill pmh-pill--success"
                                    >
                                        <CheckCircle2 :size="12" aria-hidden="true" />
                                        Verificado por médico
                                    </span>
                                    <span
                                        v-else
                                        class="pmh-pill pmh-pill--warning"
                                    >
                                        <Clock :size="12" aria-hidden="true" />
                                        Declarado por paciente
                                    </span>
                                </div>
                                <div
                                    v-if="item.onset_date_formatted || item.notes"
                                    class="pmh-item-desc d-flex flex-wrap gap-2"
                                >
                                    <span
                                        v-if="item.onset_date_formatted"
                                        class="d-inline-flex align-items-center gap-1"
                                    >
                                        <Calendar :size="13" aria-hidden="true" />
                                        Desde {{ item.onset_date_formatted }}
                                    </span>
                                    <span v-if="item.notes">{{ item.notes }}</span>
                                </div>
                            </div>

                            <div class="pmh-item-actions flex-shrink-0">
                                <template v-if="item.can_patient_manage">
                                    <button
                                        type="button"
                                        class="btn btn-outline-secondary btn-sm pmh-icon-btn"
                                        :aria-label="`Editar condición ${item.display_name}`"
                                        @click="openEditCondition(item)"
                                    >
                                        <Pencil :size="15" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-outline-danger btn-sm pmh-icon-btn"
                                        :aria-label="`Eliminar condición ${item.display_name}`"
                                        @click="
                                            confirmDelete(
                                                'condition',
                                                item.id,
                                                item.display_name,
                                            )
                                        "
                                    >
                                        <Trash2 :size="15" aria-hidden="true" />
                                    </button>
                                </template>
                                <span
                                    v-else
                                    class="pmh-locked-note d-inline-flex align-items-center gap-1"
                                >
                                    <Lock :size="13" aria-hidden="true" />
                                    <span>Protegido</span>
                                </span>
                            </div>
                        </article>
                    </div>
                </div>

                <!-- TABS 3, 4, 5: CIRUGÍAS, HOSPITALIZACIONES, MEDICAMENTOS -->
                <div
                    v-if="
                        activeTab === 'surgery' ||
                        activeTab === 'hospitalization' ||
                        activeTab === 'medication'
                    "
                    :id="`pmh-panel-${activeTab}`"
                    role="tabpanel"
                    :aria-labelledby="`pmh-tab-${activeTab}`"
                >
                    <div
                        v-if="
                            (activeTab === 'surgery'
                                ? antecedents.surgeries
                                : activeTab === 'hospitalization'
                                  ? antecedents.hospitalizations
                                  : antecedents.medications
                            ).length === 0
                        "
                        class="pmh-empty"
                    >
                        <div
                            class="pmh-empty-icon"
                            :class="`pmh-empty-icon--${currentTabMeta.tone}`"
                            aria-hidden="true"
                        >
                            <component :is="currentTabMeta.icon" :size="24" />
                        </div>
                        <h2 class="pmh-empty-title">
                            {{ currentTabMeta.emptyTitle }}
                        </h2>
                        <p class="pmh-empty-desc">
                            {{ currentTabMeta.emptyDescription }}
                        </p>
                        <button
                            type="button"
                            class="btn pmh-btn-primary pmh-btn-touch d-inline-flex align-items-center gap-2"
                            @click="openCreateSheet(activeTab)"
                        >
                            <Plus :size="16" aria-hidden="true" />
                            <span>{{ currentTabMeta.addLabel }}</span>
                        </button>
                    </div>

                    <div v-else class="pmh-list">
                        <article
                            v-for="item in activeTab === 'surgery'
                                ? antecedents.surgeries
                                : activeTab === 'hospitalization'
                                  ? antecedents.hospitalizations
                                  : antecedents.medications"
                            :key="item.id"
                            class="pmh-item"
                        >
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h3 class="pmh-item-title mb-0">
                                        {{ item.title }}
                                    </h3>
                                    <span
                                        v-if="item.event_date_formatted"
                                        class="pmh-pill pmh-pill--neutral"
                                    >
                                        <Calendar :size="12" aria-hidden="true" />
                                        {{ item.event_date_formatted }}
                                    </span>
                                    <span
                                        v-if="item.is_verified_by_doctor"
                                        class="pmh-pill pmh-pill--success"
                                    >
                                        <CheckCircle2 :size="12" aria-hidden="true" />
                                        Verificado por médico
                                    </span>
                                    <span
                                        v-else
                                        class="pmh-pill pmh-pill--warning"
                                    >
                                        <Clock :size="12" aria-hidden="true" />
                                        Declarado por paciente
                                    </span>
                                </div>
                                <p
                                    v-if="item.description"
                                    class="pmh-item-desc mb-0"
                                >
                                    {{ item.description }}
                                </p>
                            </div>

                            <div class="pmh-item-actions flex-shrink-0">
                                <template v-if="item.can_patient_manage">
                                    <button
                                        type="button"
                                        class="btn btn-outline-secondary btn-sm pmh-icon-btn"
                                        :aria-label="`Editar ${item.title}`"
                                        @click="openEditHistory(activeTab, item)"
                                    >
                                        <Pencil :size="15" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-outline-danger btn-sm pmh-icon-btn"
                                        :aria-label="`Eliminar ${item.title}`"
                                        @click="
                                            confirmDelete(
                                                activeTab,
                                                item.id,
                                                item.title,
                                            )
                                        "
                                    >
                                        <Trash2 :size="15" aria-hidden="true" />
                                    </button>
                                </template>
                                <span
                                    v-else
                                    class="pmh-locked-note d-inline-flex align-items-center gap-1"
                                >
                                    <Lock :size="13" aria-hidden="true" />
                                    <span>Protegido</span>
                                </span>
                            </div>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <!-- Sheet de creación / edición -->
        <Sheet v-model:open="formSheetOpen">
            <SheetContent side="right" class="p-0 pmh-sheet">
                <form
                    class="d-flex flex-column h-100"
                    @submit.prevent="submitForm"
                >
                    <SheetHeader class="p-4 border-bottom border-secondary-subtle">
                        <SheetTitle class="fw-semibold mb-1">
                            {{ sheetTitle }}
                        </SheetTitle>
                        <SheetDescription class="clinic-text-sm text-body-secondary mb-0">
                            Este registro quedará disponible inmediatamente para
                            tus médicos como antecedente declarado por el
                            paciente.
                        </SheetDescription>
                    </SheetHeader>

                    <div class="p-4 flex-grow-1 overflow-y-auto d-flex flex-column gap-3">
                        <div v-if="editingId === null">
                            <label for="pmh-form-type" class="form-label fw-semibold clinic-text-sm">
                                Tipo de antecedente
                            </label>
                            <select
                                id="pmh-form-type"
                                v-model="form.type"
                                name="type"
                                class="form-select"
                            >
                                <option value="allergy">Alergia</option>
                                <option value="condition">Condición médica preexistente</option>
                                <option value="surgery">Cirugía previa</option>
                                <option value="hospitalization">Hospitalización previa</option>
                                <option value="medication">Medicamento permanente</option>
                            </select>
                        </div>

                        <!-- Campos de Alergia -->
                        <template v-if="form.type === 'allergy'">
                            <div>
                                <label for="pmh-substance" class="form-label fw-semibold clinic-text-sm">
                                    Sustancia o medicamento *
                                </label>
                                <input
                                    id="pmh-substance"
                                    v-model="form.substance"
                                    name="substance"
                                    type="text"
                                    maxlength="160"
                                    placeholder="Ej. Penicilina, Ibuprofeno, Maní, Látex"
                                    class="form-control"
                                    :class="{ 'is-invalid': formErrorMap.substance }"
                                />
                                <div v-if="formErrorMap.substance" class="invalid-feedback">
                                    {{ formErrorMap.substance }}
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-12 col-sm-6">
                                    <label for="pmh-allergy-category" class="form-label fw-semibold clinic-text-sm">
                                        Categoría *
                                    </label>
                                    <select
                                        id="pmh-allergy-category"
                                        v-model="form.category"
                                        name="category"
                                        class="form-select"
                                    >
                                        <option value="medication">Medicamento</option>
                                        <option value="food">Alimento</option>
                                        <option value="environment">Ambiental</option>
                                        <option value="latex">Látex</option>
                                        <option value="other">Otra</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="pmh-criticality" class="form-label fw-semibold clinic-text-sm">
                                        Severidad *
                                    </label>
                                    <select
                                        id="pmh-criticality"
                                        v-model="form.criticality"
                                        name="criticality"
                                        class="form-select"
                                    >
                                        <option value="high">Alta / Severa</option>
                                        <option value="medium">Moderada</option>
                                        <option value="low">Leve</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label for="pmh-reaction" class="form-label fw-semibold clinic-text-sm">
                                    Reacción observada (opcional)
                                </label>
                                <textarea
                                    id="pmh-reaction"
                                    v-model="form.reaction"
                                    name="reaction"
                                    rows="3"
                                    maxlength="255"
                                    placeholder="Ej. Erupción cutánea, hinchazón, dificultad respiratoria"
                                    class="form-control"
                                    :class="{ 'is-invalid': formErrorMap.reaction }"
                                ></textarea>
                                <div v-if="formErrorMap.reaction" class="invalid-feedback">
                                    {{ formErrorMap.reaction }}
                                </div>
                            </div>
                        </template>

                        <!-- Campos de Condición -->
                        <template v-else-if="form.type === 'condition'">
                            <div>
                                <label for="pmh-display-name" class="form-label fw-semibold clinic-text-sm">
                                    Condición o enfermedad *
                                </label>
                                <input
                                    id="pmh-display-name"
                                    v-model="form.display_name"
                                    name="display_name"
                                    type="text"
                                    maxlength="191"
                                    placeholder="Ej. Hipertensión arterial, Diabetes tipo 2, Asma"
                                    class="form-control"
                                    :class="{ 'is-invalid': formErrorMap.display_name }"
                                />
                                <div v-if="formErrorMap.display_name" class="invalid-feedback">
                                    {{ formErrorMap.display_name }}
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-12 col-sm-6">
                                    <label for="pmh-condition-category" class="form-label fw-semibold clinic-text-sm">
                                        Tipo *
                                    </label>
                                    <select
                                        id="pmh-condition-category"
                                        v-model="form.category"
                                        name="category"
                                        class="form-select"
                                    >
                                        <option value="chronic">Crónica</option>
                                        <option value="preexisting">Preexistente</option>
                                        <option value="genetic">Hereditaria / Genética</option>
                                        <option value="other">Otra</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="pmh-severity" class="form-label fw-semibold clinic-text-sm">
                                        Severidad
                                    </label>
                                    <select
                                        id="pmh-severity"
                                        v-model="form.severity"
                                        name="severity"
                                        class="form-select"
                                    >
                                        <option value="">No especificada</option>
                                        <option value="mild">Leve</option>
                                        <option value="moderate">Moderada</option>
                                        <option value="severe">Severa</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label for="pmh-onset-date" class="form-label fw-semibold clinic-text-sm">
                                    Fecha aproximada de diagnóstico
                                </label>
                                <input
                                    id="pmh-onset-date"
                                    v-model="form.onset_date"
                                    name="onset_date"
                                    type="date"
                                    :max="today"
                                    class="form-control"
                                    :class="{ 'is-invalid': formErrorMap.onset_date }"
                                />
                                <div v-if="formErrorMap.onset_date" class="invalid-feedback">
                                    {{ formErrorMap.onset_date }}
                                </div>
                            </div>

                            <div>
                                <label for="pmh-notes" class="form-label fw-semibold clinic-text-sm">
                                    Notas adicionales
                                </label>
                                <textarea
                                    id="pmh-notes"
                                    v-model="form.notes"
                                    name="notes"
                                    rows="3"
                                    maxlength="1000"
                                    placeholder="Tratamiento actual, controles o detalles útiles para el médico"
                                    class="form-control"
                                ></textarea>
                            </div>
                        </template>

                        <!-- Campos de Cirugía, Hospitalización o Medicamento -->
                        <template v-else>
                            <div>
                                <label for="pmh-title" class="form-label fw-semibold clinic-text-sm">
                                    {{
                                        form.type === 'surgery'
                                            ? 'Nombre de la cirugía *'
                                            : form.type === 'hospitalization'
                                              ? 'Motivo de la hospitalización *'
                                              : 'Nombre del medicamento *'
                                    }}
                                </label>
                                <input
                                    id="pmh-title"
                                    v-model="form.title"
                                    name="title"
                                    type="text"
                                    maxlength="191"
                                    :placeholder="
                                        form.type === 'surgery'
                                            ? 'Ej. Apendicectomía, Cesárea'
                                            : form.type === 'hospitalization'
                                              ? 'Ej. Neumonía comunitaria'
                                              : 'Ej. Losartán 50 mg'
                                    "
                                    class="form-control"
                                    :class="{ 'is-invalid': formErrorMap.title }"
                                />
                                <div v-if="formErrorMap.title" class="invalid-feedback">
                                    {{ formErrorMap.title }}
                                </div>
                            </div>

                            <div>
                                <label for="pmh-event-date" class="form-label fw-semibold clinic-text-sm">
                                    {{
                                        form.type === 'medication'
                                            ? 'Fecha de inicio (aproximada)'
                                            : 'Fecha aproximada'
                                    }}
                                </label>
                                <input
                                    id="pmh-event-date"
                                    v-model="form.event_date"
                                    name="event_date"
                                    type="date"
                                    :max="today"
                                    class="form-control"
                                    :class="{ 'is-invalid': formErrorMap.event_date }"
                                />
                                <div v-if="formErrorMap.event_date" class="invalid-feedback">
                                    {{ formErrorMap.event_date }}
                                </div>
                            </div>

                            <div>
                                <label for="pmh-description" class="form-label fw-semibold clinic-text-sm">
                                    {{
                                        form.type === 'medication'
                                            ? 'Dosis y frecuencia habitual'
                                            : 'Detalles adicionales (opcional)'
                                    }}
                                </label>
                                <textarea
                                    id="pmh-description"
                                    v-model="form.description"
                                    name="description"
                                    rows="3"
                                    maxlength="1000"
                                    :placeholder="
                                        form.type === 'medication'
                                            ? 'Ej. 1 tableta cada 12 horas en la mañana y noche'
                                            : 'Ej. Hospital o clínica, duración, observaciones relevantes'
                                    "
                                    class="form-control"
                                ></textarea>
                            </div>
                        </template>
                    </div>

                    <div class="crud-sheet-footer d-flex justify-content-end gap-2 p-3 border-top border-secondary-subtle">
                        <Button
                            type="button"
                            variant="outline"
                            @click="formSheetOpen = false"
                        >
                            Cancelar
                        </Button>
                        <button
                            type="submit"
                            class="btn pmh-btn-primary pmh-btn-touch"
                            :disabled="form.processing"
                        >
                            {{
                                form.processing
                                    ? 'Guardando...'
                                    : editingId === null
                                      ? 'Guardar antecedente'
                                      : 'Guardar cambios'
                            }}
                        </button>
                    </div>
                </form>
            </SheetContent>
        </Sheet>

        <!-- Confirmación de eliminación -->
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Retirar antecedente médico</DialogTitle>
                    <DialogDescription>
                        ¿Confirmas que deseas retirar
                        <strong>{{ itemToDelete?.label }}</strong> de los
                        antecedentes activos?
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <button
                        type="button"
                        class="btn btn-danger pmh-btn-touch"
                        :disabled="isDeleting"
                        @click="executeDelete"
                    >
                        {{ isDeleting ? 'Retirando...' : 'Sí, retirar' }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.pmh-page {
    --pmh-accent: #1e9e89;
    --pmh-accent-hover: #178573;
    --pmh-accent-soft: #e6f6f3;
    --pmh-accent-border: #bfe5de;
    --pmh-surface: var(--bs-body-bg);
    --pmh-card-bg: #ffffff;
    --pmh-border: #d8e5e2;
    --pmh-muted: #51616b;
}

:global([data-bs-theme='dark']) .pmh-page {
    --pmh-accent: #2ec4ac;
    --pmh-accent-hover: #25a994;
    --pmh-accent-soft: rgba(46, 196, 172, 0.14);
    --pmh-accent-border: rgba(46, 196, 172, 0.34);
    --pmh-card-bg: var(--bs-tertiary-bg);
    --pmh-border: rgba(255, 255, 255, 0.12);
    --pmh-muted: rgba(226, 232, 240, 0.72);
}

.pmh-header-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: var(--pmh-accent-soft);
    border: 1px solid var(--pmh-accent-border);
    color: var(--pmh-accent);
}

.pmh-title {
    font-size: clamp(1.25rem, 2vw, 1.55rem);
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--bs-body-color);
}

.pmh-subtitle {
    font-size: 0.9rem;
    color: var(--pmh-muted);
    max-width: 68ch;
}

.pmh-beneficiary-label {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--pmh-muted);
    white-space: nowrap;
}

.pmh-beneficiary-select {
    min-width: 190px;
    min-height: 40px;
    border-radius: 10px;
}

.pmh-btn-touch {
    min-height: 42px;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.88rem;
}

.pmh-btn-primary {
    background: var(--pmh-accent);
    border-color: var(--pmh-accent);
    color: #ffffff;
}

.pmh-btn-primary:hover,
.pmh-btn-primary:focus-visible {
    background: var(--pmh-accent-hover);
    border-color: var(--pmh-accent-hover);
    color: #ffffff;
}

.pmh-info-banner {
    background: var(--pmh-accent-soft);
    border: 1px solid var(--pmh-accent-border);
    border-radius: 14px;
    padding: 0.85rem 1rem;
    color: var(--bs-body-color);
}

.pmh-info-icon {
    color: var(--pmh-accent);
}

.pmh-pending-inline {
    font-weight: 600;
    color: #92400e;
}

:global([data-bs-theme='dark']) .pmh-pending-inline {
    color: #fcd34d;
}

.pmh-kpi-card {
    background: var(--pmh-card-bg);
    border: 1.5px solid var(--pmh-border);
    border-radius: 14px;
    padding: 0.9rem 1rem;
    transition:
        background-color 0.16s ease,
        border-color 0.16s ease,
        box-shadow 0.16s ease,
        transform 0.16s ease;
    cursor: pointer;
}

.pmh-kpi-card:hover {
    transform: translateY(-1px);
    border-color: var(--pmh-accent);
}

.pmh-kpi-card:focus-visible {
    outline: 2px solid var(--pmh-accent);
    outline-offset: 2px;
}

.pmh-kpi-card.is-active {
    background: var(--pmh-accent-soft);
    border-color: var(--pmh-accent);
    box-shadow:
        0 0 0 2px var(--pmh-accent-soft),
        0 6px 16px -8px rgba(30, 158, 137, 0.35);
}

:global([data-bs-theme='dark']) .pmh-kpi-card.is-active {
    box-shadow:
        0 0 0 2px var(--pmh-accent-border),
        0 8px 20px -10px rgba(0, 0, 0, 0.6);
}

.pmh-kpi-label {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--pmh-muted);
}

.pmh-kpi-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: var(--pmh-accent-soft);
    color: var(--pmh-accent);
}

.pmh-kpi-card--danger .pmh-kpi-icon {
    background: rgba(220, 38, 38, 0.1);
    color: #dc2626;
}

.pmh-kpi-card--warning .pmh-kpi-icon {
    background: rgba(217, 119, 6, 0.12);
    color: #b45309;
}

.pmh-kpi-card--info .pmh-kpi-icon {
    background: rgba(2, 132, 199, 0.1);
    color: #0284c7;
}

.pmh-kpi-card--success .pmh-kpi-icon {
    background: rgba(5, 150, 105, 0.1);
    color: #059669;
}

.pmh-kpi-value {
    font-size: 1.55rem;
    font-weight: 700;
    line-height: 1.1;
    color: var(--bs-body-color);
}

.pmh-kpi-hint {
    font-size: 0.75rem;
    color: var(--pmh-muted);
    margin-top: 0.15rem;
}

.pmh-card {
    background: var(--pmh-card-bg);
    border: 1px solid var(--pmh-border);
    border-radius: 16px;
    overflow: hidden;
}

.pmh-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.pmh-item {
    border: 1px solid var(--pmh-border);
    border-radius: 12px;
    padding: 0.9rem 1rem;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    background: var(--pmh-card-bg);
}

.pmh-item-title {
    font-size: 0.96rem;
    font-weight: 650;
    color: var(--bs-body-color);
}

.pmh-item-desc {
    font-size: 0.84rem;
    color: var(--pmh-muted);
}

.pmh-item-actions {
    display: flex;
    align-items: center;
    gap: 0.45rem;
}

.pmh-icon-btn {
    min-width: 38px;
    min-height: 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
}

.pmh-locked-note {
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--pmh-muted);
    padding: 0.35rem 0.65rem;
    border-radius: 999px;
    background: rgba(100, 116, 139, 0.1);
}

.pmh-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.2rem 0.55rem;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 600;
    line-height: 1.25;
}

.pmh-pill--neutral {
    background: rgba(100, 116, 139, 0.12);
    color: var(--bs-body-color);
}

.pmh-pill--info {
    background: rgba(2, 132, 199, 0.12);
    color: #0369a1;
}

.pmh-pill--success {
    background: #d1fae5;
    color: #065f46;
}

.pmh-pill--warning {
    background: #fef3c7;
    color: #92400e;
}

.pmh-pill--danger {
    background: #fee2e2;
    color: #991b1b;
}

:global([data-bs-theme='dark']) .pmh-pill--info {
    background: rgba(56, 189, 248, 0.16);
    color: #7dd3fc;
}

:global([data-bs-theme='dark']) .pmh-pill--success {
    background: rgba(16, 185, 129, 0.18);
    color: #6ee7b7;
}

:global([data-bs-theme='dark']) .pmh-pill--warning {
    background: rgba(245, 158, 11, 0.18);
    color: #fcd34d;
}

:global([data-bs-theme='dark']) .pmh-pill--danger {
    background: rgba(239, 68, 68, 0.18);
    color: #fca5a5;
}

.pmh-empty {
    border: 1px dashed var(--pmh-border);
    border-radius: 14px;
    padding: 2.25rem 1.25rem;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
}

.pmh-empty-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: var(--pmh-accent-soft);
    color: var(--pmh-accent);
    margin-bottom: 0.25rem;
}

.pmh-empty-icon--danger {
    background: rgba(220, 38, 38, 0.1);
    color: #dc2626;
}

.pmh-empty-icon--warning {
    background: rgba(217, 119, 6, 0.12);
    color: #b45309;
}

.pmh-empty-icon--info {
    background: rgba(2, 132, 199, 0.1);
    color: #0284c7;
}

.pmh-empty-icon--success {
    background: rgba(5, 150, 105, 0.1);
    color: #059669;
}

.pmh-empty-title {
    font-size: 1.02rem;
    font-weight: 700;
    margin: 0;
}

.pmh-empty-desc {
    font-size: 0.88rem;
    color: var(--pmh-muted);
    max-width: 48ch;
    margin: 0 0 0.75rem;
}

.pmh-sheet {
    max-width: 460px;
    width: 100%;
}
</style>
