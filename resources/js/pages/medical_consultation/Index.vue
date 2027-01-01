<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Camera,
    Check,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Columns2,
    FilePenLine,
    FileText,
    FolderOpen,
    Image as ImageIcon,
    Plus,
    PlusCircle,
    Trash2,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ConsultationResourceDialog from '@/components/medical_consultation/ConsultationResourceDialog.vue';
import HistoricalComparisonPanel from '@/components/medical_consultation/HistoricalComparisonPanel.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { RichTextEditor } from '@/components/ui/rich-text';
import { isRichTextEmpty } from '@/lib/richText';
import { useRoleRouting } from '@/composables/useRoleRouting';
import {
    CONSULTATION_PATIENT,
    CONSULTATION_RESOURCES,
    CONSULTATION_RESOURCES_MAP,
    INITIAL_HISTORICAL_CONSULTATIONS,
} from '@/data/medicalConsultationMock';
import { dashboard } from '@/routes';
import { index as medicalConsultationIndexRoute } from '@/routes/medical-consultation';
import type {
    ConsultationDiagnosis,
    ConsultationNavKey,
    ConsultationResourceKey,
    ConsultationResourceRecord,
    ConsultationVitals,
    HistoricalConsultation,
} from '@/types/medical_consultation';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Consulta Médica',
                href: medicalConsultationIndexRoute().url,
            },
        ],
    }),
});

type AuthPageProps = {
    auth?: {
        user?: {
            name?: string;
        } | null;
    };
};

type ActiveBookingProp = {
    id: number;
    code: string;
    patientName: string;
    documentId: string;
    ageLabel: string | null;
    genderLabel: string | null;
    specialtyName: string;
    modality: string;
    modalityLabel: string;
    status: string;
    statusLabel: string;
    consultationReason: string | null;
    formattedDate: string | null;
    formattedTime: string;
    roomLabel: string;
};

const props = withDefaults(
    defineProps<{
        activeBooking?: ActiveBookingProp | null;
    }>(),
    {
        activeBooking: null,
    },
);

const page = usePage<AuthPageProps>();
const { homeUrl } = useRoleRouting();

const headerPatientName = computed(
    () => props.activeBooking?.patientName || CONSULTATION_PATIENT.name,
);
const headerRecordLabel = computed(
    () => props.activeBooking?.code || CONSULTATION_PATIENT.recordNumber,
);
const headerAgeLabel = computed(
    () =>
        props.activeBooking?.ageLabel || `${CONSULTATION_PATIENT.age} años`,
);
const headerMetaExtra = computed(() =>
    props.activeBooking
        ? `${props.activeBooking.documentId} · ${props.activeBooking.specialtyName}`
        : `Grupo ${CONSULTATION_PATIENT.bloodType}`,
);

const clinicianName = computed(() => page.props.auth?.user?.name || 'Dr. Admin');
const clinicianInitials = computed(() => {
    const parts = clinicianName.value.trim().split(/\s+/).filter(Boolean);
    return parts
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
});

const RESOURCE_ICONS: Record<ConsultationResourceKey, Component> = {
    recipes: FileText,
    estudios: PlusCircle,
    fotos: Camera,
    imagenes: ImageIcon,
    archivos: FolderOpen,
    constancias: CheckCircle2,
};

const episodes = ref<HistoricalConsultation[]>(
    INITIAL_HISTORICAL_CONSULTATIONS.map((ep) => ({
        ...ep,
        vitals: { ...ep.vitals },
        diag: ep.diag.map((d) => ({ ...d })),
    })),
);

const splitMode = ref(false);
const activeMenuKey = ref<ConsultationNavKey>('historial');
const selectedEpisodeId = ref<number | null>(episodes.value[0]?.id ?? null);

const selectedEpisode = computed<HistoricalConsultation | null>(
    () =>
        episodes.value.find((ep) => ep.id === selectedEpisodeId.value) ??
        episodes.value[0] ??
        null,
);

const topNavRef = ref<HTMLElement | null>(null);

const resourceDialogOpen = ref(false);
const activeResourceKey = ref<ConsultationResourceKey | null>(null);

const resourceRecords = reactive<
    Record<ConsultationResourceKey, ConsultationResourceRecord[]>
>({
    recipes: [],
    estudios: [],
    fotos: [],
    imagenes: [],
    archivos: [],
    constancias: [],
});

const activeResourceMeta = computed(() =>
    activeResourceKey.value
        ? CONSULTATION_RESOURCES_MAP[activeResourceKey.value]
        : null,
);

const activeResourceRecords = computed(() =>
    activeResourceKey.value ? resourceRecords[activeResourceKey.value] : [],
);

// Formulario de cita actual
const vitals = reactive<ConsultationVitals>({
    peso: '',
    talla: '',
    temp: '',
    spo2: '',
    fc: '',
    fr: '',
    glic: '',
    taSis: '',
    taDia: '',
});

const form = reactive({
    motivo: props.activeBooking?.consultationReason ?? '',
    enfermedad: '',
    examen: '',
    plan: '',
});

const diagnoses = ref<ConsultationDiagnosis[]>([]);

type DiagnosisDraft = {
    id: string;
    name: string;
    code: string;
    desc: string;
};

const diagnosisDrafts = ref<DiagnosisDraft[]>([]);

const computedBmi = computed<string | null>(() => {
    const peso = Number.parseFloat(vitals.peso);
    const talla = Number.parseFloat(vitals.talla);
    if (!Number.isFinite(peso) || !Number.isFinite(talla) || peso <= 0 || talla <= 0) {
        return null;
    }
    return (peso / (talla * talla)).toFixed(1);
});

const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function showToast(message: string): void {
    toastMessage.value = message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3000);
}

function scrollMenu(direction: number): void {
    topNavRef.value?.scrollBy({
        left: direction * 170,
        behavior: 'smooth',
    });
}

function selectHistoryMenu(): void {
    activeMenuKey.value = 'historial';
    splitMode.value = true;
    if (!selectedEpisodeId.value && episodes.value.length > 0) {
        selectedEpisodeId.value = episodes.value[0].id;
    }
}

function toggleSplitMode(): void {
    if (splitMode.value) {
        splitMode.value = false;
    } else {
        selectHistoryMenu();
    }
}

function openResourceModal(key: ConsultationResourceKey): void {
    activeMenuKey.value = key;
    activeResourceKey.value = key;
    resourceDialogOpen.value = true;
}

function handleAddResourceRecord(payload: {
    key: ConsultationResourceKey;
    title: string;
    notes: string;
}): void {
    resourceRecords[payload.key].unshift({
        id: `res-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        title: payload.title,
        notes: payload.notes,
        createdAt: new Date().toLocaleTimeString('es-VE', {
            hour: '2-digit',
            minute: '2-digit',
        }),
    });
    showToast(
        `Registro agregado en ${CONSULTATION_RESOURCES_MAP[payload.key].label}`,
    );
}

function handleRemoveResourceRecord(payload: {
    key: ConsultationResourceKey;
    id: string;
}): void {
    resourceRecords[payload.key] = resourceRecords[payload.key].filter(
        (item) => item.id !== payload.id,
    );
    showToast('Registro eliminado');
}

function addDiagnosisDraft(): void {
    diagnosisDrafts.value.push({
        id: `draft-${Date.now()}-${Math.random().toString(36).slice(2, 5)}`,
        name: '',
        code: '',
        desc: '',
    });
}

function confirmDiagnosisDraft(draft: DiagnosisDraft): void {
    if (!draft.name.trim()) {
        showToast('Ingresa el nombre del diagnóstico médico');
        return;
    }

    diagnoses.value.push({
        id: `diag-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        name: draft.name.trim(),
        code: draft.code.trim().toUpperCase(),
        desc: draft.desc.trim(),
    });

    diagnosisDrafts.value = diagnosisDrafts.value.filter(
        (item) => item.id !== draft.id,
    );
}

function removeDiagnosisDraft(id: string): void {
    diagnosisDrafts.value = diagnosisDrafts.value.filter(
        (item) => item.id !== id,
    );
}

function removeDiagnosis(id: string): void {
    diagnoses.value = diagnoses.value.filter((item) => item.id !== id);
}

function clearForm(): void {
    vitals.peso = '';
    vitals.talla = '';
    vitals.temp = '';
    vitals.spo2 = '';
    vitals.fc = '';
    vitals.fr = '';
    vitals.glic = '';
    vitals.taSis = '';
    vitals.taDia = '';

    form.motivo = '';
    form.enfermedad = '';
    form.examen = '';
    form.plan = '';
    diagnoses.value = [];
    diagnosisDrafts.value = [];
    showToast('Formulario limpiado');
}

function saveConsultation(): void {
    const now = new Date();
    const months = [
        'ENE',
        'FEB',
        'MAR',
        'ABR',
        'MAY',
        'JUN',
        'JUL',
        'AGO',
        'SEP',
        'OCT',
        'NOV',
        'DIC',
    ];

    const newEpisode: HistoricalConsultation = {
        id: Date.now(),
        date: now.toISOString().split('T')[0],
        day: String(now.getDate()).padStart(2, '0'),
        month: months[now.getMonth()],
        year: String(now.getFullYear()),
        doctor: clinicianName.value,
        spec: 'Consulta Actual',
        badge: 'Nueva',
        vitals: { ...vitals },
        motivo: isRichTextEmpty(form.motivo)
            ? 'Consulta médica general.'
            : form.motivo.trim(),
        enfermedad: isRichTextEmpty(form.enfermedad)
            ? 'Sin enfermedad actual detallada.'
            : form.enfermedad.trim(),
        examen: isRichTextEmpty(form.examen)
            ? 'Examen físico dentro de parámetros esperados.'
            : form.examen.trim(),
        diag: diagnoses.value.map((d) => ({ ...d })),
        plan: isRichTextEmpty(form.plan)
            ? 'Seguimiento ambulatorio según evolución.'
            : form.plan.trim(),
    };

    episodes.value.unshift(newEpisode);
    selectedEpisodeId.value = newEpisode.id;
    showToast('Cita guardada exitosamente en el historial clínico');
}
</script>

<template>
    <div class="crud-page">
        <Head title="Consulta Médica" />

        <!-- Cabecera de Consulta (alineada con el resto de módulos) -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <div class="min-w-0">
                <Heading
                    variant="page"
                    title="Consulta Médica"
                />
                <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground tabular-nums">
                    <span>
                        Paciente:
                        <strong class="font-semibold text-foreground">
                            {{ headerPatientName }}
                        </strong>
                    </span>
                    <span aria-hidden="true">·</span>
                    <span>
                        {{ activeBooking ? 'Cita:' : 'Exp:' }}
                        <span class="font-mono font-semibold text-foreground">
                            {{ headerRecordLabel }}
                        </span>
                    </span>
                    <span aria-hidden="true">·</span>
                    <span>{{ headerAgeLabel }}</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ headerMetaExtra }}</span>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="activeBooking"
                    variant="outline"
                    class="h-9 gap-1.5"
                    as-child
                >
                    <Link :href="homeUrl">
                        <ArrowLeft class="h-4 w-4" />
                        <span>Volver al panel</span>
                    </Link>
                </Button>
                <Button
                    type="button"
                    :variant="splitMode ? 'default' : 'outline'"
                    class="h-9 gap-1.5"
                    @click="toggleSplitMode"
                >
                    <Columns2 class="h-4 w-4" />
                    <span>
                        {{
                            splitMode
                                ? 'Ocultar Historial'
                                : 'Comparar Historial'
                        }}
                    </span>
                </Button>
            </div>
        </div>

        <!-- Layout Principal: Vista Única vs Vista Dividida -->
        <div
            class="grid grid-cols-1 items-start gap-5 pb-6"
            :class="splitMode ? 'xl:grid-cols-2' : ''"
        >
            <!-- Panel Izquierdo: Historial Comparativo -->
            <HistoricalComparisonPanel
                v-if="splitMode"
                :episodes="episodes"
                :selected-episode="selectedEpisode"
                @select="selectedEpisodeId = $event.id"
                @close="splitMode = false"
            />

            <!-- Panel Derecho: Cita Actual + Carrusel de Recursos -->
            <section
                class="app-surface-card flex min-w-0 flex-col overflow-hidden"
            >
                <div
                    class="flex items-center justify-between gap-2 border-b border-border bg-muted/35 px-5 py-3.5"
                >
                    <div
                        class="flex items-center gap-2 text-sm font-semibold text-foreground"
                    >
                        <FilePenLine class="h-4 w-4 text-primary" />
                        <span>Cita Actual</span>
                        <Badge
                            v-if="splitMode"
                            variant="secondary"
                            class="bg-primary/15 text-[11px] text-primary"
                        >
                            Edición
                        </Badge>
                    </div>

                    <Badge
                        v-if="computedBmi"
                        variant="outline"
                        class="text-[11px] tabular-nums"
                    >
                        IMC: {{ computedBmi }} kg/m²
                    </Badge>
                </div>

                <!-- Carrusel Superior de Herramientas Clínicas -->
                <div
                    class="flex items-center gap-2 border-b border-border bg-muted/25 px-3 py-2"
                >
                    <button
                        type="button"
                        class="flex size-8 shrink-0 items-center justify-center rounded-md border border-border bg-card text-muted-foreground transition-colors hover:border-primary hover:bg-primary/10 hover:text-primary xl:hidden"
                        aria-label="Desplazar menú a la izquierda"
                        @click="scrollMenu(-1)"
                    >
                        <ChevronLeft class="h-4 w-4" />
                    </button>

                    <div
                        ref="topNavRef"
                        class="top-carousel flex flex-1 gap-2 overflow-x-auto py-0.5"
                    >
                        <button
                            type="button"
                            class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium whitespace-nowrap transition-colors"
                            :class="
                                splitMode || activeMenuKey === 'historial'
                                    ? 'border-primary bg-primary text-primary-foreground shadow-2xs'
                                    : 'border-border bg-card text-muted-foreground hover:border-primary hover:bg-primary/10 hover:text-primary'
                            "
                            @click="selectHistoryMenu"
                        >
                            <Clock class="h-3.5 w-3.5" />
                            <span>Historial</span>
                            <span
                                class="rounded px-1.5 py-0.5 text-[10px] font-bold"
                                :class="
                                    splitMode || activeMenuKey === 'historial'
                                        ? 'bg-primary-foreground/25 text-primary-foreground'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                HC
                            </span>
                        </button>

                        <button
                            v-for="item in CONSULTATION_RESOURCES"
                            :key="item.key"
                            type="button"
                            class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium whitespace-nowrap transition-colors"
                            :class="
                                activeMenuKey === item.key && resourceDialogOpen
                                    ? 'border-primary bg-primary text-primary-foreground shadow-2xs'
                                    : 'border-border bg-card text-muted-foreground hover:border-primary hover:bg-primary/10 hover:text-primary'
                            "
                            @click="openResourceModal(item.key)"
                        >
                            <component
                                :is="RESOURCE_ICONS[item.key]"
                                class="h-3.5 w-3.5"
                            />
                            <span>{{ item.label }}</span>
                            <span
                                v-if="item.showCount"
                                class="rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                :class="
                                    activeMenuKey === item.key &&
                                    resourceDialogOpen
                                        ? 'bg-primary-foreground/25 text-primary-foreground'
                                        : resourceRecords[item.key].length > 0
                                          ? 'bg-primary/15 text-primary'
                                          : 'bg-muted text-muted-foreground'
                                "
                            >
                                {{ resourceRecords[item.key].length }}
                            </span>
                        </button>
                    </div>

                    <button
                        type="button"
                        class="flex size-8 shrink-0 items-center justify-center rounded-md border border-border bg-card text-muted-foreground transition-colors hover:border-primary hover:bg-primary/10 hover:text-primary xl:hidden"
                        aria-label="Desplazar menú a la derecha"
                        @click="scrollMenu(1)"
                    >
                        <ChevronRight class="h-4 w-4" />
                    </button>
                </div>

                <!-- Cuerpo del Formulario -->
                <div class="space-y-5 p-5">
                    <!-- Signos Vitales -->
                    <div>
                        <div
                            class="mb-2 text-xs font-semibold text-foreground"
                        >
                            Signos Vitales
                        </div>
                        <div
                            class="grid grid-cols-2 gap-3 rounded-lg border border-border bg-muted/30 p-3.5 sm:grid-cols-4"
                        >
                            <label
                                for="consult-peso"
                                class="flex min-w-0 flex-col gap-1"
                            >
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    Peso (kg)
                                </span>
                                <input
                                    id="consult-peso"
                                    name="peso"
                                    v-model="vitals.peso"
                                    type="number"
                                    step="0.1"
                                    placeholder="0.0"
                                    class="h-9 w-full min-w-0 rounded-md border border-input bg-background px-2.5 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                            </label>

                            <label
                                for="consult-talla"
                                class="flex min-w-0 flex-col gap-1"
                            >
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    Talla (m)
                                </span>
                                <input
                                    id="consult-talla"
                                    name="talla"
                                    v-model="vitals.talla"
                                    type="number"
                                    step="0.01"
                                    placeholder="0.00"
                                    class="h-9 w-full min-w-0 rounded-md border border-input bg-background px-2.5 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                            </label>

                            <label
                                for="consult-temp"
                                class="flex min-w-0 flex-col gap-1"
                            >
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    Temp (°C)
                                </span>
                                <input
                                    id="consult-temp"
                                    name="temp"
                                    v-model="vitals.temp"
                                    type="number"
                                    step="0.1"
                                    placeholder="36.5"
                                    class="h-9 w-full min-w-0 rounded-md border border-input bg-background px-2.5 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                            </label>

                            <label
                                for="consult-spo2"
                                class="flex min-w-0 flex-col gap-1"
                            >
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    SpO2 (%)
                                </span>
                                <input
                                    id="consult-spo2"
                                    name="spo2"
                                    v-model="vitals.spo2"
                                    type="number"
                                    placeholder="98"
                                    class="h-9 w-full min-w-0 rounded-md border border-input bg-background px-2.5 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                            </label>

                            <label
                                for="consult-fc"
                                class="flex min-w-0 flex-col gap-1"
                            >
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    FC (lpm)
                                </span>
                                <input
                                    id="consult-fc"
                                    name="fc"
                                    v-model="vitals.fc"
                                    type="number"
                                    placeholder="72"
                                    class="h-9 w-full min-w-0 rounded-md border border-input bg-background px-2.5 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                            </label>

                            <label
                                for="consult-fr"
                                class="flex min-w-0 flex-col gap-1"
                            >
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    FR (rpm)
                                </span>
                                <input
                                    id="consult-fr"
                                    name="fr"
                                    v-model="vitals.fr"
                                    type="number"
                                    placeholder="16"
                                    class="h-9 w-full min-w-0 rounded-md border border-input bg-background px-2.5 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                            </label>

                            <label
                                for="consult-glic"
                                class="flex min-w-0 flex-col gap-1"
                            >
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    Glicemia (mg/dL)
                                </span>
                                <input
                                    id="consult-glic"
                                    name="glic"
                                    v-model="vitals.glic"
                                    type="number"
                                    placeholder="90"
                                    class="h-9 w-full min-w-0 rounded-md border border-input bg-background px-2.5 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                            </label>

                            <div class="col-span-2 flex min-w-0 flex-col gap-1 sm:col-span-1">
                                <span
                                    class="text-[11px] font-medium text-muted-foreground"
                                >
                                    TA (mmHg)
                                </span>
                                <div class="flex min-w-0 items-center gap-1.5">
                                    <input
                                        id="consult-ta-sis"
                                        name="ta_sis"
                                        v-model="vitals.taSis"
                                        type="number"
                                        placeholder="120"
                                        aria-label="Tensión arterial sistólica"
                                        class="h-9 w-full min-w-0 flex-1 rounded-md border border-input bg-background px-2 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                    />
                                    <span
                                        class="shrink-0 font-semibold text-muted-foreground"
                                    >
                                        /
                                    </span>
                                    <input
                                        id="consult-ta-dia"
                                        name="ta_dia"
                                        v-model="vitals.taDia"
                                        type="number"
                                        placeholder="80"
                                        aria-label="Tensión arterial diastólica"
                                        class="h-9 w-full min-w-0 flex-1 rounded-md border border-input bg-background px-2 text-xs font-semibold text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Motivo de Consulta -->
                    <div class="space-y-1.5">
                        <label
                            for="current-motivo"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Motivo de Consulta
                        </label>
                        <RichTextEditor
                            id="current-motivo"
                            name="motivo"
                            v-model="form.motivo"
                            compact
                            min-height="90px"
                            placeholder="Describa brevemente el motivo de la consulta actual..."
                        />
                    </div>

                    <!-- Enfermedad Actual -->
                    <div class="space-y-1.5">
                        <label
                            for="current-enfermedad"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Enfermedad Actual
                        </label>
                        <RichTextEditor
                            id="current-enfermedad"
                            name="enfermedad"
                            v-model="form.enfermedad"
                            compact
                            min-height="90px"
                            placeholder="Describa aquí el problema de salud actual..."
                        />
                    </div>

                    <!-- Examen Físico -->
                    <div class="space-y-1.5">
                        <label
                            for="current-examen"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Examen Físico
                        </label>
                        <RichTextEditor
                            id="current-examen"
                            name="examen"
                            v-model="form.examen"
                            compact
                            min-height="90px"
                            placeholder="Describa brevemente los hallazgos positivos del examen físico..."
                        />
                    </div>

                    <!-- Impresión Diagnóstica CIE-11 -->
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-foreground">
                                Impresión diagnóstica
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-8 gap-1.5 border-primary/40 text-xs text-primary hover:bg-primary/10 hover:text-primary"
                                @click="addDiagnosisDraft"
                            >
                                <Plus class="h-3.5 w-3.5" />
                                Agregar CIE-11
                            </Button>
                        </div>

                        <!-- Filas en edición -->
                        <div
                            v-if="diagnosisDrafts.length > 0"
                            class="space-y-2"
                        >
                            <div
                                v-for="draft in diagnosisDrafts"
                                :key="draft.id"
                                class="grid grid-cols-1 items-center gap-2 rounded-lg border border-border bg-muted/30 p-2.5 sm:grid-cols-[2fr_1fr_2fr_auto]"
                            >
                                <input
                                    :id="`diag-name-${draft.id}`"
                                    name="diag_name"
                                    v-model="draft.name"
                                    type="text"
                                    placeholder="Diagnóstico médico"
                                    aria-label="Diagnóstico médico"
                                    class="h-8 rounded-md border border-input bg-background px-2.5 text-xs text-foreground outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                                <input
                                    :id="`diag-code-${draft.id}`"
                                    name="diag_code"
                                    v-model="draft.code"
                                    type="text"
                                    placeholder="CIE-11"
                                    aria-label="Código CIE-11"
                                    class="h-8 rounded-md border border-input bg-background px-2.5 font-mono text-xs text-foreground uppercase outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                                <input
                                    :id="`diag-desc-${draft.id}`"
                                    name="diag_desc"
                                    v-model="draft.desc"
                                    type="text"
                                    placeholder="Descripción"
                                    aria-label="Descripción del diagnóstico"
                                    class="h-8 rounded-md border border-input bg-background px-2.5 text-xs text-foreground outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40"
                                />
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground transition-colors hover:bg-primary/90"
                                        title="Confirmar diagnóstico"
                                        aria-label="Confirmar diagnóstico"
                                        @click="confirmDiagnosisDraft(draft)"
                                    >
                                        <Check class="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="flex size-8 items-center justify-center rounded-md border border-border bg-card text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive"
                                        title="Cancelar fila"
                                        aria-label="Cancelar fila de diagnóstico"
                                        @click="removeDiagnosisDraft(draft.id)"
                                    >
                                        <X class="h-4 w-4" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Tarjetas móviles de diagnósticos confirmados (< 768px) -->
                        <div class="clinic-mobile-card-list d-md-none">
                            <div
                                v-if="diagnoses.length === 0"
                                class="clinic-mobile-record-empty"
                            >
                                No se han agregado diagnósticos
                            </div>
                            <article
                                v-for="diag in diagnoses"
                                :key="`diag-card-${diag.id}`"
                                class="clinic-mobile-record-card"
                            >
                                <div class="clinic-mobile-record-header">
                                    <div class="min-w-0">
                                        <span
                                            v-if="diag.code"
                                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis mb-1 font-monospace"
                                        >
                                            {{ diag.code }}
                                        </span>
                                        <div class="fw-semibold text-body clinic-text-sm">
                                            {{ diag.name }}
                                        </div>
                                        <div
                                            v-if="diag.desc"
                                            class="clinic-text-xs text-body-secondary mt-1"
                                        >
                                            {{ diag.desc }}
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-outline-danger btn-icon flex-shrink-0"
                                        title="Eliminar diagnóstico"
                                        aria-label="Eliminar diagnóstico"
                                        @click="removeDiagnosis(diag.id)"
                                    >
                                        <X :size="15" aria-hidden="true" />
                                    </button>
                                </div>
                            </article>
                        </div>

                        <!-- Tabla de diagnósticos confirmados -->
                        <div
                            class="d-none d-md-block overflow-x-auto rounded-lg border border-border"
                        >
                            <table class="w-full border-collapse text-xs">
                                <thead>
                                    <tr
                                        class="border-b border-border bg-muted/40 text-left text-muted-foreground"
                                    >
                                        <th class="w-[34%] px-3 py-2.5 font-semibold">
                                            Diagnóstico médico
                                        </th>
                                        <th class="w-[18%] px-3 py-2.5 font-semibold">
                                            Código CIE-11
                                        </th>
                                        <th class="w-[42%] px-3 py-2.5 font-semibold">
                                            Descripción
                                        </th>
                                        <th class="w-10 px-2 py-2.5" />
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border/60">
                                    <tr v-if="diagnoses.length === 0">
                                        <td
                                            colspan="4"
                                            class="px-3 py-5 text-center text-muted-foreground"
                                        >
                                            No se han agregado diagnósticos
                                        </td>
                                    </tr>
                                    <tr
                                        v-for="diag in diagnoses"
                                        :key="diag.id"
                                    >
                                        <td
                                            class="px-3 py-2.5 font-medium text-foreground"
                                        >
                                            {{ diag.name }}
                                        </td>
                                        <td
                                            class="px-3 py-2.5 font-mono text-[11px] font-semibold text-primary"
                                        >
                                            {{ diag.code || '—' }}
                                        </td>
                                        <td
                                            class="px-3 py-2.5 text-muted-foreground"
                                        >
                                            {{ diag.desc || '—' }}
                                        </td>
                                        <td class="px-2 py-2.5 text-right">
                                            <button
                                                type="button"
                                                class="rounded-md p-1 text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive"
                                                title="Eliminar diagnóstico"
                                                aria-label="Eliminar diagnóstico"
                                                @click="removeDiagnosis(diag.id)"
                                            >
                                                <X class="h-3.5 w-3.5" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Plan de Tratamiento -->
                    <div class="space-y-1.5">
                        <label
                            for="current-plan"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Plan de Tratamiento
                        </label>
                        <RichTextEditor
                            id="current-plan"
                            name="plan"
                            v-model="form.plan"
                            compact
                            min-height="90px"
                            placeholder="Describa el plan de tratamiento, medicamentos y seguimiento..."
                        />
                    </div>
                </div>

                <!-- Barra de Acciones -->
                <div
                    class="flex items-center justify-end gap-2.5 border-t border-border bg-muted/40 px-5 py-3.5"
                >
                    <Button
                        type="button"
                        variant="outline"
                        class="gap-1.5"
                        @click="clearForm"
                    >
                        <Trash2 class="h-4 w-4" />
                        Limpiar
                    </Button>
                    <Button
                        type="button"
                        class="gap-1.5"
                        @click="saveConsultation"
                    >
                        <Check class="h-4 w-4" />
                        Guardar Cita
                    </Button>
                </div>
            </section>
        </div>

        <!-- Modal de Recursos Clínicos -->
        <ConsultationResourceDialog
            v-model:open="resourceDialogOpen"
            :resource="activeResourceMeta"
            :records="activeResourceRecords"
            @add="handleAddResourceRecord"
            @remove="handleRemoveResourceRecord"
        />

        <!-- Toast flotante -->
        <Transition name="toast-slide">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="fixed right-6 bottom-6 z-50 flex items-center gap-2 rounded-xl bg-foreground px-4 py-2.5 text-xs font-semibold text-background shadow-lg"
            >
                <CheckCircle2 class="h-4 w-4 text-primary" />
                <span>{{ toastMessage }}</span>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.top-carousel {
    scrollbar-width: none;
    -ms-overflow-style: none;
}

.top-carousel::-webkit-scrollbar {
    display: none;
}

.toast-slide-enter-active,
.toast-slide-leave-active {
    transition:
        opacity 200ms ease,
        transform 200ms ease;
}

.toast-slide-enter-from,
.toast-slide-leave-to {
    opacity: 0;
    transform: translateY(14px);
}

@media (prefers-reduced-motion: reduce) {
    .toast-slide-enter-active,
    .toast-slide-leave-active {
        transition: none;
    }
}
</style>
