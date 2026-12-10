<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    ChevronDown,
    MessageCircle,
    Plus,
    User,
    X,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index as patientTrackingIndexRoute } from '@/routes/patient-tracking';
import { index as triageIndexRoute } from '@/routes/preconsultation-triage';
import type {
    ClinicalListItem,
    DailyMedicationItem,
    TriagePatientProfile,
    TriageVitalSigns,
} from '@/types/preconsultation_triage';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Triaje Preconsulta', href: triageIndexRoute().url },
        ],
    }),
});

const patient = reactive<TriagePatientProfile>({
    fullName: 'ANA RITA CHACON DE ALIANO',
    documentId: 'V4700188',
    email: 'ANALIANO@HOTMAIL.COM',
    age: 56,
    gender: 'Femenino',
    phone: '+584125483323',
    photoUrl: null,
});

const photoInputRef = ref<HTMLInputElement | null>(null);

const collapsed = reactive({
    patient: false,
    antecedentes: false,
    condicion: false,
    alergias: false,
    medicamentos: false,
    vitals: false,
});

const antecedentes = ref<ClinicalListItem[]>([
    {
        id: 1,
        text: 'HIPERTENSION ARTERIAL',
        date: '23 de Septiembre, 2025',
    },
]);

const condiciones = ref<ClinicalListItem[]>([
    {
        id: 1,
        text: 'IQX MANGUITO ROTADOR (2015)',
        date: '07 de Octubre, 2025',
    },
]);

const alergias = ref<ClinicalListItem[]>([
    {
        id: 1,
        text: 'PENICILINA',
        date: '06 de Marzo, 2025',
    },
]);

const medicamentos = ref<DailyMedicationItem[]>([]);

const drafts = reactive({
    antecedentes: '',
    condicion: '',
    alergias: '',
    medName: '',
    medDosage: '',
    medIndications: '',
});

const vitals = reactive<TriageVitalSigns>({
    weight: '',
    height: '',
    temperature: '',
    spo2: '',
    heartRate: '',
    respiratoryRate: '',
    glycemia: '',
    systolicBp: '',
    diastolicBp: '',
});

const toast = ref<{ title: string; message: string } | null>(null);
let toastTimer: ReturnType<typeof setTimeout> | null = null;
let nextEntryId = 100;

function showToast(title: string, message: string): void {
    toast.value = { title, message };
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toast.value = null;
    }, 3200);
}

function formatTodayEs(): string {
    const raw = new Date().toLocaleDateString('es-ES', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    });

    // Match reference format: "23 de Septiembre, 2025"
    const match = raw.match(/^(\d{2}) de ([a-záéíóúñ]+) de (\d{4})$/i);
    if (!match) {
        return raw;
    }

    const monthCap = match[2].charAt(0).toUpperCase() + match[2].slice(1);

    return `${match[1]} de ${monthCap}, ${match[3]}`;
}

function addClinicalItem(
    section: 'antecedentes' | 'condicion' | 'alergias',
): void {
    const raw = drafts[section].trim();
    if (raw === '') {
        return;
    }

    const entry: ClinicalListItem = {
        id: ++nextEntryId,
        text: raw.toUpperCase(),
        date: formatTodayEs(),
    };

    if (section === 'antecedentes') {
        antecedentes.value.push(entry);
    } else if (section === 'condicion') {
        condiciones.value.push(entry);
    } else {
        alergias.value.push(entry);
    }

    drafts[section] = '';
    showToast('Agregado', `${raw} agregado correctamente`);
}

function removeClinicalItem(
    section: 'antecedentes' | 'condicion' | 'alergias',
    id: number,
): void {
    if (section === 'antecedentes') {
        antecedentes.value = antecedentes.value.filter((i) => i.id !== id);
    } else if (section === 'condicion') {
        condiciones.value = condiciones.value.filter((i) => i.id !== id);
    } else {
        alergias.value = alergias.value.filter((i) => i.id !== id);
    }
}

function addMedication(): void {
    const name = drafts.medName.trim();
    if (name === '') {
        return;
    }

    medicamentos.value.push({
        id: ++nextEntryId,
        name: name.toUpperCase(),
        dosage: drafts.medDosage.trim() || 'Sin dosis especificada',
        indications: drafts.medIndications.trim(),
    });

    drafts.medName = '';
    drafts.medDosage = '';
    drafts.medIndications = '';
    showToast('Medicamento agregado', `${name} registrado`);
}

function removeMedication(id: number): void {
    medicamentos.value = medicamentos.value.filter((m) => m.id !== id);
}

function triggerPhotoPicker(): void {
    photoInputRef.value?.click();
}

function onPhotoSelected(event: Event): void {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    if (!file) {
        return;
    }

    const reader = new FileReader();
    reader.onload = () => {
        if (typeof reader.result === 'string') {
            patient.photoUrl = reader.result;
            showToast('Foto actualizada', 'Fotografía del paciente cargada.');
        }
    };
    reader.readAsDataURL(file);
}

const computedBmi = computed<string | null>(() => {
    const w = Number(vitals.weight);
    const h = Number(vitals.height);
    if (!Number.isFinite(w) || !Number.isFinite(h) || w <= 0 || h <= 0) {
        return null;
    }

    const meters = h > 3 ? h / 100 : h;
    const bmi = w / (meters * meters);
    if (!Number.isFinite(bmi) || bmi <= 0) {
        return null;
    }

    return bmi.toFixed(1);
});

function completeTriage(): void {
    const filledVitals = [
        vitals.weight,
        vitals.height,
        vitals.temperature,
        vitals.spo2,
        vitals.heartRate,
        vitals.respiratoryRate,
        vitals.glycemia,
        vitals.systolicBp,
        vitals.diastolicBp,
    ].filter((v) => String(v).trim() !== '').length;

    showToast(
        '¡Triaje completado!',
        `${antecedentes.value.length + condiciones.value.length + alergias.value.length} registro(s) clínicos, ${medicamentos.value.length} medicamento(s) y ${filledVitals} signo(s) vitales listos para consulta.`,
    );
}
</script>

<template>
    <div class="crud-page">
        <Head title="Triaje Preconsulta" />

        <!-- Page Header with Back Button -->
        <div class="flex items-center gap-3.5">
            <Link
                :href="patientTrackingIndexRoute().url"
                aria-label="Volver al seguimiento de pacientes"
                class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground shadow-2xs transition-colors hover:border-primary/50 hover:bg-primary/10 hover:text-primary"
            >
                <ArrowLeft class="size-4" />
            </Link>
            <Heading
                variant="page"
                title="Triaje Preconsulta"
                description="Complete los antecedentes y signos vitales"
            />
        </div>

        <!-- 3-Column Clinical Intake Layout -->
        <div
            class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2 xl:grid-cols-[280px_minmax(0,1fr)_280px]"
        >
            <!-- Column 1: Datos del Paciente (Sticky Desktop) -->
            <aside class="lg:col-span-2 xl:sticky xl:top-20 xl:col-span-1">
                <section class="app-surface-card overflow-hidden">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between border-b border-border bg-muted/30 px-5 py-3.5 text-left transition-colors hover:bg-muted/50"
                        :aria-expanded="!collapsed.patient"
                        @click="collapsed.patient = !collapsed.patient"
                    >
                        <span class="text-sm font-semibold text-foreground">
                            Datos del paciente
                        </span>
                        <ChevronDown
                            class="size-4 text-muted-foreground transition-transform duration-200"
                            :class="{ '-rotate-90': collapsed.patient }"
                        />
                    </button>

                    <div v-show="!collapsed.patient" class="p-5">
                        <!-- Avatar & Full Name -->
                        <div
                            class="mb-4 flex flex-col items-center border-b border-border/70 pb-5"
                        >
                            <div class="relative mb-3">
                                <div
                                    class="flex size-[74px] items-center justify-center overflow-hidden rounded-full bg-muted text-muted-foreground"
                                >
                                    <img
                                        v-if="patient.photoUrl"
                                        :src="patient.photoUrl"
                                        :alt="patient.fullName"
                                        class="size-full object-cover"
                                    />
                                    <User
                                        v-else
                                        class="size-9 stroke-[1.6]"
                                    />
                                </div>
                                <button
                                    type="button"
                                    aria-label="Cambiar fotografía del paciente"
                                    class="absolute right-0 bottom-0 flex size-6 items-center justify-center rounded-full border-2 border-card bg-primary text-primary-foreground shadow-xs transition-colors hover:bg-primary/90"
                                    @click="triggerPhotoPicker"
                                >
                                    <Plus class="size-3.5 stroke-[2.5]" />
                                </button>
                                <input
                                    ref="photoInputRef"
                                    type="file"
                                    accept="image/*"
                                    class="hidden"
                                    @change="onPhotoSelected"
                                />
                            </div>

                            <p
                                class="text-center text-sm leading-snug font-semibold text-foreground"
                            >
                                {{ patient.fullName }}
                            </p>
                        </div>

                        <!-- Patient Metadata Rows -->
                        <dl class="divide-y divide-border/70 text-xs">
                            <div
                                class="flex items-center justify-between gap-2 py-2.5"
                            >
                                <dt class="font-medium text-muted-foreground">
                                    Cédula
                                </dt>
                                <dd
                                    class="font-semibold text-foreground tabular-nums"
                                >
                                    {{ patient.documentId }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-2 py-2.5"
                            >
                                <dt class="font-medium text-muted-foreground">
                                    Correo
                                </dt>
                                <dd
                                    class="max-w-[165px] truncate font-semibold text-foreground uppercase"
                                    :title="patient.email"
                                >
                                    {{ patient.email }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-2 py-2.5"
                            >
                                <dt class="font-medium text-muted-foreground">
                                    Edad
                                </dt>
                                <dd
                                    class="font-semibold text-foreground tabular-nums"
                                >
                                    {{ patient.age }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-2 py-2.5"
                            >
                                <dt class="font-medium text-muted-foreground">
                                    Género
                                </dt>
                                <dd class="font-semibold text-foreground">
                                    {{ patient.gender }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-2 pt-2.5"
                            >
                                <dt class="font-medium text-muted-foreground">
                                    Teléfono
                                </dt>
                                <dd
                                    class="inline-flex items-center gap-1.5 font-semibold text-foreground tabular-nums"
                                >
                                    <MessageCircle
                                        class="size-4 text-emerald-500"
                                    />
                                    {{ patient.phone }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>
            </aside>

            <!-- Column 2: Antecedentes, Condición Preexistente, Alergias y Medicamentos -->
            <div class="flex flex-col gap-4">
                <!-- 1. Antecedentes -->
                <section class="app-surface-card overflow-hidden">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between border-b border-border bg-muted/30 px-5 py-3.5 text-left transition-colors hover:bg-muted/50"
                        :aria-expanded="!collapsed.antecedentes"
                        @click="
                            collapsed.antecedentes = !collapsed.antecedentes
                        "
                    >
                        <span
                            class="flex items-center gap-2 text-sm font-semibold text-foreground"
                        >
                            Antecedentes
                            <span
                                class="inline-flex size-5 items-center justify-center rounded-md text-[11px] font-bold tabular-nums"
                                :class="
                                    antecedentes.length > 0
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                {{ antecedentes.length }}
                            </span>
                        </span>
                        <ChevronDown
                            class="size-4 text-muted-foreground transition-transform duration-200"
                            :class="{ '-rotate-90': collapsed.antecedentes }"
                        />
                    </button>

                    <div
                        v-show="!collapsed.antecedentes"
                        class="space-y-3 p-4 sm:px-5"
                    >
                        <div class="flex items-center gap-2">
                            <Input
                                id="triage-antecedentes"
                                name="antecedentes"
                                v-model="drafts.antecedentes"
                                placeholder="Escribe un texto ..."
                                class="h-10"
                                @keydown.enter.prevent="
                                    addClinicalItem('antecedentes')
                                "
                            />
                            <button
                                type="button"
                                aria-label="Agregar antecedente"
                                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground transition-colors hover:bg-primary/90 active:scale-[0.98]"
                                @click="addClinicalItem('antecedentes')"
                            >
                                <Plus class="size-4 stroke-[2.5]" />
                            </button>
                        </div>

                        <div
                            v-if="antecedentes.length === 0"
                            class="rounded-lg bg-muted/40 py-4 text-center text-xs text-muted-foreground"
                        >
                            Sin registros
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="entry in antecedentes"
                                :key="entry.id"
                                class="flex items-center justify-between gap-3 rounded-lg bg-muted/70 px-3.5 py-2.5 transition-colors hover:bg-muted"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-xs font-semibold text-foreground"
                                    >
                                        {{ entry.text }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ entry.date }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    :aria-label="`Eliminar antecedente ${entry.text}`"
                                    class="rounded-md p-1 text-muted-foreground transition-colors hover:text-destructive"
                                    @click="
                                        removeClinicalItem(
                                            'antecedentes',
                                            entry.id,
                                        )
                                    "
                                >
                                    <X class="size-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 2. Condición Médica Preexistente -->
                <section class="app-surface-card overflow-hidden">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between border-b border-border bg-muted/30 px-5 py-3.5 text-left transition-colors hover:bg-muted/50"
                        :aria-expanded="!collapsed.condicion"
                        @click="collapsed.condicion = !collapsed.condicion"
                    >
                        <span
                            class="flex items-center gap-2 text-sm font-semibold text-foreground"
                        >
                            Condición Médica Preexistente
                            <span
                                class="inline-flex size-5 items-center justify-center rounded-md text-[11px] font-bold tabular-nums"
                                :class="
                                    condiciones.length > 0
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                {{ condiciones.length }}
                            </span>
                        </span>
                        <ChevronDown
                            class="size-4 text-muted-foreground transition-transform duration-200"
                            :class="{ '-rotate-90': collapsed.condicion }"
                        />
                    </button>

                    <div
                        v-show="!collapsed.condicion"
                        class="space-y-3 p-4 sm:px-5"
                    >
                        <div class="flex items-center gap-2">
                            <Input
                                id="triage-condicion"
                                name="condicion"
                                v-model="drafts.condicion"
                                placeholder="Escribe un texto ..."
                                class="h-10"
                                @keydown.enter.prevent="
                                    addClinicalItem('condicion')
                                "
                            />
                            <button
                                type="button"
                                aria-label="Agregar condición médica preexistente"
                                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground transition-colors hover:bg-primary/90 active:scale-[0.98]"
                                @click="addClinicalItem('condicion')"
                            >
                                <Plus class="size-4 stroke-[2.5]" />
                            </button>
                        </div>

                        <div
                            v-if="condiciones.length === 0"
                            class="rounded-lg bg-muted/40 py-4 text-center text-xs text-muted-foreground"
                        >
                            Sin registros
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="entry in condiciones"
                                :key="entry.id"
                                class="flex items-center justify-between gap-3 rounded-lg bg-muted/70 px-3.5 py-2.5 transition-colors hover:bg-muted"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-xs font-semibold text-foreground"
                                    >
                                        {{ entry.text }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ entry.date }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    :aria-label="`Eliminar condición ${entry.text}`"
                                    class="rounded-md p-1 text-muted-foreground transition-colors hover:text-destructive"
                                    @click="
                                        removeClinicalItem(
                                            'condicion',
                                            entry.id,
                                        )
                                    "
                                >
                                    <X class="size-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 3. Alergias -->
                <section class="app-surface-card overflow-hidden">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between border-b border-border bg-muted/30 px-5 py-3.5 text-left transition-colors hover:bg-muted/50"
                        :aria-expanded="!collapsed.alergias"
                        @click="collapsed.alergias = !collapsed.alergias"
                    >
                        <span
                            class="flex items-center gap-2 text-sm font-semibold text-foreground"
                        >
                            Alergias
                            <span
                                class="inline-flex size-5 items-center justify-center rounded-md text-[11px] font-bold tabular-nums"
                                :class="
                                    alergias.length > 0
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                {{ alergias.length }}
                            </span>
                        </span>
                        <ChevronDown
                            class="size-4 text-muted-foreground transition-transform duration-200"
                            :class="{ '-rotate-90': collapsed.alergias }"
                        />
                    </button>

                    <div
                        v-show="!collapsed.alergias"
                        class="space-y-3 p-4 sm:px-5"
                    >
                        <div class="flex items-center gap-2">
                            <Input
                                id="triage-alergias"
                                name="alergias"
                                v-model="drafts.alergias"
                                placeholder="Escribe un texto ..."
                                class="h-10"
                                @keydown.enter.prevent="
                                    addClinicalItem('alergias')
                                "
                            />
                            <button
                                type="button"
                                aria-label="Agregar alergia"
                                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground transition-colors hover:bg-primary/90 active:scale-[0.98]"
                                @click="addClinicalItem('alergias')"
                            >
                                <Plus class="size-4 stroke-[2.5]" />
                            </button>
                        </div>

                        <div
                            v-if="alergias.length === 0"
                            class="rounded-lg bg-muted/40 py-4 text-center text-xs text-muted-foreground"
                        >
                            Sin registros
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="entry in alergias"
                                :key="entry.id"
                                class="flex items-center justify-between gap-3 rounded-lg bg-muted/70 px-3.5 py-2.5 transition-colors hover:bg-muted"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-xs font-semibold text-foreground"
                                    >
                                        {{ entry.text }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ entry.date }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    :aria-label="`Eliminar alergia ${entry.text}`"
                                    class="rounded-md p-1 text-muted-foreground transition-colors hover:text-destructive"
                                    @click="
                                        removeClinicalItem('alergias', entry.id)
                                    "
                                >
                                    <X class="size-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 4. Medicamentos de uso diario -->
                <section class="app-surface-card overflow-hidden">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between border-b border-border bg-muted/30 px-5 py-3.5 text-left transition-colors hover:bg-muted/50"
                        :aria-expanded="!collapsed.medicamentos"
                        @click="
                            collapsed.medicamentos = !collapsed.medicamentos
                        "
                    >
                        <span
                            class="flex items-center gap-2 text-sm font-semibold text-foreground"
                        >
                            Medicamentos de uso diario
                            <span
                                class="inline-flex size-5 items-center justify-center rounded-md text-[11px] font-bold tabular-nums"
                                :class="
                                    medicamentos.length > 0
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                {{ medicamentos.length }}
                            </span>
                        </span>
                        <ChevronDown
                            class="size-4 text-muted-foreground transition-transform duration-200"
                            :class="{ '-rotate-90': collapsed.medicamentos }"
                        />
                    </button>

                    <div
                        v-show="!collapsed.medicamentos"
                        class="space-y-3 p-4 sm:px-5"
                    >
                        <div class="grid gap-2 sm:grid-cols-2">
                            <Input
                                id="triage-med-name"
                                name="med_name"
                                v-model="drafts.medName"
                                placeholder="Escriba el principio activo"
                                class="h-9 text-xs"
                                @keydown.enter.prevent="addMedication"
                            />
                            <Input
                                id="triage-med-dosage"
                                name="med_dosage"
                                v-model="drafts.medDosage"
                                placeholder="Cantidad de uso diario"
                                class="h-9 text-xs"
                                @keydown.enter.prevent="addMedication"
                            />
                            <Input
                                id="triage-med-indications"
                                name="med_indications"
                                v-model="drafts.medIndications"
                                placeholder="Indicaciones..."
                                class="h-9 text-xs sm:col-span-2"
                                @keydown.enter.prevent="addMedication"
                            />
                        </div>

                        <div class="flex justify-end">
                            <button
                                type="button"
                                aria-label="Agregar medicamento de uso diario"
                                class="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground transition-colors hover:bg-primary/90 active:scale-[0.98]"
                                @click="addMedication"
                            >
                                <Plus class="size-4 stroke-[2.5]" />
                            </button>
                        </div>

                        <div
                            v-if="medicamentos.length === 0"
                            class="rounded-lg bg-muted/40 py-4 text-center text-xs text-muted-foreground"
                        >
                            Sin registros
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="med in medicamentos"
                                :key="med.id"
                                class="flex items-start justify-between gap-3 rounded-lg bg-muted/70 px-3.5 py-2.5 transition-colors hover:bg-muted"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-xs font-semibold text-foreground"
                                    >
                                        {{ med.name }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ med.dosage }}
                                    </p>
                                    <p
                                        v-if="med.indications"
                                        class="mt-0.5 text-[11px] text-muted-foreground italic"
                                    >
                                        "{{ med.indications }}"
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    :aria-label="`Eliminar medicamento ${med.name}`"
                                    class="rounded-md p-1 text-muted-foreground transition-colors hover:text-destructive"
                                    @click="removeMedication(med.id)"
                                >
                                    <X class="size-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Column 3: Signos Vitales (Sticky Desktop) -->
            <aside class="xl:sticky xl:top-20">
                <section class="app-surface-card overflow-hidden">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between border-b border-border bg-muted/30 px-5 py-3.5 text-left transition-colors hover:bg-muted/50"
                        :aria-expanded="!collapsed.vitals"
                        @click="collapsed.vitals = !collapsed.vitals"
                    >
                        <span class="text-sm font-semibold text-foreground">
                            Signos Vitales
                        </span>
                        <ChevronDown
                            class="size-4 text-muted-foreground transition-transform duration-200"
                            :class="{ '-rotate-90': collapsed.vitals }"
                        />
                    </button>

                    <div v-show="!collapsed.vitals">
                        <table class="w-full border-collapse text-xs">
                            <tbody class="divide-y divide-border/70">
                                <tr>
                                    <td
                                        class="w-[58px] py-2.5 pr-2 pl-4 font-medium text-muted-foreground"
                                    >
                                        Peso
                                    </td>
                                    <td class="py-2">
                                        <Input
                                            id="vital-weight"
                                            name="weight"
                                            v-model="vitals.weight"
                                            type="number"
                                            step="0.1"
                                            placeholder="0.0"
                                            class="h-8 px-2.5 text-xs tabular-nums"
                                        />
                                    </td>
                                    <td
                                        class="w-[62px] py-2.5 pr-4 pl-2 text-right text-[11px] text-muted-foreground"
                                    >
                                        Kg.
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        class="py-2.5 pr-2 pl-4 font-medium text-muted-foreground"
                                    >
                                        Altura
                                    </td>
                                    <td class="py-2">
                                        <Input
                                            id="vital-height"
                                            name="height"
                                            v-model="vitals.height"
                                            type="number"
                                            step="0.01"
                                            placeholder="0.00"
                                            class="h-8 px-2.5 text-xs tabular-nums"
                                        />
                                    </td>
                                    <td
                                        class="py-2.5 pr-4 pl-2 text-right text-[11px] text-muted-foreground"
                                    >
                                        Mts.
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        class="py-2.5 pr-2 pl-4 font-medium text-muted-foreground"
                                    >
                                        Temp
                                    </td>
                                    <td class="py-2">
                                        <Input
                                            id="vital-temp"
                                            name="temperature"
                                            v-model="vitals.temperature"
                                            type="number"
                                            step="0.1"
                                            placeholder="36.5"
                                            class="h-8 px-2.5 text-xs tabular-nums"
                                        />
                                    </td>
                                    <td
                                        class="py-2.5 pr-4 pl-2 text-right text-[11px] text-muted-foreground"
                                    >
                                        °C
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        class="py-2.5 pr-2 pl-4 font-medium text-muted-foreground"
                                    >
                                        SpO2
                                    </td>
                                    <td class="py-2">
                                        <Input
                                            id="vital-spo2"
                                            name="spo2"
                                            v-model="vitals.spo2"
                                            type="number"
                                            placeholder="98"
                                            class="h-8 px-2.5 text-xs tabular-nums"
                                        />
                                    </td>
                                    <td
                                        class="py-2.5 pr-4 pl-2 text-right text-[11px] text-muted-foreground"
                                    >
                                        %
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        class="py-2.5 pr-2 pl-4 font-medium text-muted-foreground"
                                    >
                                        Fc
                                    </td>
                                    <td class="py-2">
                                        <Input
                                            id="vital-fc"
                                            name="heart_rate"
                                            v-model="vitals.heartRate"
                                            type="number"
                                            placeholder="72"
                                            class="h-8 px-2.5 text-xs tabular-nums"
                                        />
                                    </td>
                                    <td
                                        class="py-2.5 pr-4 pl-2 text-right text-[11px] text-muted-foreground"
                                    >
                                        lat./min.
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        class="py-2.5 pr-2 pl-4 font-medium text-muted-foreground"
                                    >
                                        Fr
                                    </td>
                                    <td class="py-2">
                                        <Input
                                            id="vital-fr"
                                            name="respiratory_rate"
                                            v-model="vitals.respiratoryRate"
                                            type="number"
                                            placeholder="16"
                                            class="h-8 px-2.5 text-xs tabular-nums"
                                        />
                                    </td>
                                    <td
                                        class="py-2.5 pr-4 pl-2 text-right text-[11px] text-muted-foreground"
                                    >
                                        resp./min.
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        class="py-2.5 pr-2 pl-4 font-medium text-muted-foreground"
                                    >
                                        Glic.
                                    </td>
                                    <td class="py-2">
                                        <Input
                                            id="vital-glic"
                                            name="glycemia"
                                            v-model="vitals.glycemia"
                                            type="number"
                                            placeholder="90"
                                            class="h-8 px-2.5 text-xs tabular-nums"
                                        />
                                    </td>
                                    <td
                                        class="py-2.5 pr-4 pl-2 text-right text-[11px] text-muted-foreground"
                                    >
                                        mg/dL
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        class="py-2.5 pr-2 pl-4 font-medium text-muted-foreground"
                                    >
                                        Ta
                                    </td>
                                    <td class="py-2">
                                        <div class="flex items-center gap-1.5">
                                            <Input
                                                id="vital-ta-sys"
                                                name="systolic_bp"
                                                v-model="vitals.systolicBp"
                                                type="number"
                                                placeholder="120"
                                                aria-label="Presión arterial sistólica"
                                                class="h-8 px-2 text-xs tabular-nums"
                                            />
                                            <span
                                                class="text-xs text-muted-foreground"
                                            >
                                                /
                                            </span>
                                            <Input
                                                id="vital-ta-dia"
                                                name="diastolic_bp"
                                                v-model="vitals.diastolicBp"
                                                type="number"
                                                placeholder="80"
                                                aria-label="Presión arterial diastólica"
                                                class="h-8 px-2 text-xs tabular-nums"
                                            />
                                        </div>
                                    </td>
                                    <td
                                        class="py-2.5 pr-4 pl-2 text-right text-[11px] text-muted-foreground"
                                    >
                                        mmHg
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div
                            v-if="computedBmi"
                            class="flex items-center justify-between border-t border-border bg-primary/5 px-4 py-2.5 text-xs"
                        >
                            <span class="font-medium text-muted-foreground">
                                IMC estimado
                            </span>
                            <span
                                class="font-semibold text-primary tabular-nums"
                            >
                                {{ computedBmi }} kg/m²
                            </span>
                        </div>
                    </div>
                </section>
            </aside>

            <!-- Full-Width Submit Action (Spans all 3 columns) -->
            <div class="pt-1 lg:col-span-2 xl:col-span-3">
                <button
                    type="button"
                    class="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-6 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-emerald-700 active:scale-[0.99] dark:bg-emerald-600/95 dark:hover:bg-emerald-600"
                    @click="completeTriage"
                >
                    <Check class="size-4 stroke-[2.5]" />
                    Completar y pasar a consulta
                </button>
            </div>
        </div>

        <!-- Inline Floating Feedback Toast -->
        <div
            v-if="toast"
            role="status"
            aria-live="polite"
            class="fixed right-5 bottom-5 z-50 flex max-w-sm items-center gap-3 rounded-xl border border-border border-l-4 border-l-emerald-600 bg-card px-4 py-3 shadow-lg"
        >
            <span
                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400"
            >
                <Check class="size-4 stroke-[2.5]" />
            </span>
            <div class="min-w-0">
                <p class="text-xs font-semibold text-foreground">
                    {{ toast.title }}
                </p>
                <p class="mt-0.5 text-[11px] text-muted-foreground">
                    {{ toast.message }}
                </p>
            </div>
        </div>
    </div>
</template>
