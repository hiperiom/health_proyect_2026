<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    ArrowLeft,
    CalendarCheck,
    CalendarPlus,
    Check,
    ClipboardList,
    Copy,
    FileHeart,
    FlaskConical,
    GitCommitVertical,
    HeartPulse,
    Pencil,
    Phone,
    Plus,
    ShieldCheck,
    Stethoscope,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ClinicalActivitySheet from '@/components/medical_records/ClinicalActivitySheet.vue';
import ClinicalEpisodeSheet from '@/components/medical_records/ClinicalEpisodeSheet.vue';
import EditIpsSummarySheet from '@/components/medical_records/EditIpsSummarySheet.vue';
import EpisodeStatusDialog from '@/components/medical_records/EpisodeStatusDialog.vue';
import SpecialistReferralDialog from '@/components/medical_records/SpecialistReferralDialog.vue';
import { Button } from '@/components/ui/button';
import { RichTextContent } from '@/components/ui/rich-text';
import { richTextToPlainText } from '@/lib/richText';
import { dashboard } from '@/routes';
import type {
    ClinicalActivityItem,
    ClinicalActivityTypeValue,
    ClinicalEpisodeItem,
    ClinicalEpisodeStatusValue,
    ClinicalEpisodeTypeValue,
    MedicalRecordCatalogs,
    MedicalRecordDetail,
} from '@/types/medical_records';

const props = defineProps<{
    record: MedicalRecordDetail;
    episodes: ClinicalEpisodeItem[];
    activities: ClinicalActivityItem[];
    labExams: ClinicalActivityItem[];
    referrals: ClinicalActivityItem[];
    catalogs: MedicalRecordCatalogs;
}>();

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Historias Médicas', href: '/medical-records' },
            { title: 'Ficha Longitudinal', href: '#' },
        ],
    }),
});

const page = usePage();
const userPermissions = computed<string[]>(() => {
    const auth = page.props.auth as { user?: { permissions?: string[] } } | undefined;
    return auth?.user?.permissions ?? [];
});

const canCreate = computed(() =>
    userPermissions.value.includes('medical-records.create'),
);
const canUpdate = computed(() =>
    userPermissions.value.includes('medical-records.update'),
);

type TabKey = 'ips' | 'episodes' | 'activities' | 'labs' | 'referrals';
const activeTab = ref<TabKey>('episodes');

const episodeTypeFilter = ref<'all' | ClinicalEpisodeTypeValue>('all');
const activityTypeFilter = ref<'all' | ClinicalActivityTypeValue>('all');

const copiedMrn = ref(false);

// Sheets & dialogs state
const editIpsOpen = ref(false);
const episodeSheetOpen = ref(false);
const episodeInitialType = ref<ClinicalEpisodeTypeValue>('emergency');

const activitySheetOpen = ref(false);
const activityInitialType = ref<
    Exclude<ClinicalActivityTypeValue, 'specialist_referral'>
>('planned_consultation');
const activityInitialEpisodeId = ref<number | null>(null);

const referralDialogOpen = ref(false);
const referralEpisode = ref<ClinicalEpisodeItem | null>(null);

const statusDialogOpen = ref(false);
const statusEpisode = ref<ClinicalEpisodeItem | null>(null);

const filteredEpisodes = computed(() => {
    if (episodeTypeFilter.value === 'all') {
        return props.episodes;
    }
    return props.episodes.filter(
        (ep) => ep.episode_type === episodeTypeFilter.value,
    );
});

const filteredActivities = computed(() => {
    if (activityTypeFilter.value === 'all') {
        return props.activities;
    }
    return props.activities.filter(
        (act) => act.activity_type === activityTypeFilter.value,
    );
});

const openEpisodesCount = computed(
    () => props.episodes.filter((e) => e.status !== 'resolved').length,
);

function copyMrn(): void {
    if (typeof navigator !== 'undefined' && navigator.clipboard) {
        navigator.clipboard.writeText(props.record.mrn).catch(() => {});
        copiedMrn.value = true;
        setTimeout(() => {
            copiedMrn.value = false;
        }, 1800);
    }
}

function openNewEpisode(type: ClinicalEpisodeTypeValue): void {
    episodeInitialType.value = type;
    episodeSheetOpen.value = true;
}

function openNewActivity(
    type: Exclude<ClinicalActivityTypeValue, 'specialist_referral'>,
    episodeId: number | null = null,
): void {
    activityInitialType.value = type;
    activityInitialEpisodeId.value = episodeId;
    activitySheetOpen.value = true;
}

function openReferralForEpisode(ep: ClinicalEpisodeItem): void {
    referralEpisode.value = ep;
    referralDialogOpen.value = true;
}

function openStatusDialog(ep: ClinicalEpisodeItem): void {
    statusEpisode.value = ep;
    statusDialogOpen.value = true;
}

function episodeStatusClass(status: ClinicalEpisodeStatusValue): string {
    if (status === 'open') {
        return 'border-amber-500/35 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    if (status === 'in_followup') {
        return 'border-border bg-muted/60 text-foreground';
    }
    if (status === 'referred') {
        return 'border-primary/30 bg-primary/10 text-primary';
    }
    return 'border-border bg-muted/40 text-muted-foreground';
}

function triageBadgeClass(level: string | null): string {
    if (level === 'I' || level === 'II') {
        return 'border-destructive/35 bg-destructive/10 text-destructive';
    }
    if (level === 'III') {
        return 'border-amber-500/35 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    return 'border-sky-500/35 bg-sky-500/10 text-sky-700 dark:text-sky-300';
}

function labFlagClass(flag: string | null): string {
    if (flag === 'critical') {
        return 'border-destructive/35 bg-destructive/10 text-destructive';
    }
    if (flag === 'abnormal') {
        return 'border-amber-500/35 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    return 'border-primary/30 bg-primary/10 text-primary';
}

function labFlagLabel(flag: string | null): string {
    if (flag === 'critical') {
        return 'Crítico';
    }
    if (flag === 'abnormal') {
        return 'Alterado';
    }
    return 'Normal';
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }
    try {
        return new Date(iso).toLocaleString('es-VE', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return iso;
    }
}
</script>

<template>
    <div class="crud-page space-y-6">
        <Head :title="`${record.mrn} · ${record.patient.name}`" />

        <!-- Barra superior de regreso y acciones rápidas -->
        <div
            class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
        >
            <div class="flex items-center gap-2">
                <Button as-child variant="outline" size="sm" class="gap-1.5">
                    <Link href="/medical-records">
                        <ArrowLeft class="size-3.5" />
                        Índice de Historias
                    </Link>
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button as-child variant="outline" size="sm" class="gap-1.5">
                    <Link :href="`/clinical-timeline?record=${record.id}`">
                        <GitCommitVertical class="size-3.5 text-primary" />
                        Línea de Tiempo
                    </Link>
                </Button>
                <Button
                    v-if="canUpdate"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="gap-1.5"
                    @click="editIpsOpen = true"
                >
                    <Pencil class="size-3.5" />
                    Editar IPS
                </Button>
                <Button
                    v-if="canCreate"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="gap-1.5"
                    @click="openNewActivity('planned_consultation', null)"
                >
                    <Plus class="size-3.5" />
                    Registrar Actividad
                </Button>
                <Button
                    v-if="canCreate"
                    type="button"
                    size="sm"
                    class="gap-1.5"
                    @click="openNewEpisode('emergency')"
                >
                    <Activity class="size-3.5" />
                    Nuevo Episodio
                </Button>
            </div>
        </div>

        <!-- Cabecera Longitudinal del Paciente + MRN -->
        <section class="app-surface-card p-5">
            <div
                class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between"
            >
                <div class="min-w-0 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-primary/30 bg-primary/10 px-2.5 py-1 font-mono text-xs font-semibold text-primary transition-colors hover:bg-primary/15 tabular-nums"
                            title="Copiar número único de historia clínica"
                            @click="copyMrn"
                        >
                            <ShieldCheck class="size-3.5" />
                            {{ record.mrn }}
                            <Check v-if="copiedMrn" class="size-3" />
                            <Copy v-else class="size-3 opacity-70" />
                        </button>
                        <span
                            class="rounded-full border border-border bg-muted/40 px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                        >
                            Grupo:
                            <strong class="text-foreground">{{
                                record.blood_type || 'N/D'
                            }}</strong>
                        </span>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-[11px] font-medium"
                            :class="
                                record.status === 'active'
                                    ? 'bg-primary/12 text-primary'
                                    : 'bg-muted text-muted-foreground'
                            "
                        >
                            {{
                                record.status === 'active'
                                    ? 'Historia Activa'
                                    : 'Archivada'
                            }}
                        </span>
                    </div>

                    <Heading
                        variant="page"
                        :title="record.patient.name"
                        :description="`${record.patient.dni || 'Sin DNI'} · ${record.patient.age !== null ? record.patient.age + ' años' : 'Edad N/D'} · ${record.patient.gender || 'Sexo N/D'} · ${record.patient.email || ''}`"
                    />

                    <div
                        class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
                    >
                        <span
                            v-if="record.patient.phone"
                            class="inline-flex items-center gap-1 tabular-nums"
                        >
                            <Phone class="size-3 text-primary" />
                            {{ record.patient.phone }}
                        </span>
                        <span class="font-mono text-[11px]">
                            FHIR UUID: {{ record.fhir_uuid }}
                        </span>
                    </div>
                </div>

                <!-- Contadores rápidos del paciente -->
                <div class="grid shrink-0 grid-cols-3 gap-2.5 text-center">
                    <div
                        class="rounded-xl border border-border bg-muted/25 px-3.5 py-2.5"
                    >
                        <p
                            class="text-lg font-semibold text-foreground tabular-nums"
                        >
                            {{ episodes.length }}
                        </p>
                        <p class="text-[11px] text-muted-foreground">
                            Episodios ({{ openEpisodesCount }} act.)
                        </p>
                    </div>
                    <div
                        class="rounded-xl border border-border bg-muted/25 px-3.5 py-2.5"
                    >
                        <p
                            class="text-lg font-semibold text-foreground tabular-nums"
                        >
                            {{ labExams.length }}
                        </p>
                        <p class="text-[11px] text-muted-foreground">
                            Laboratorios
                        </p>
                    </div>
                    <div
                        class="rounded-xl border border-border bg-muted/25 px-3.5 py-2.5"
                    >
                        <p
                            class="text-lg font-semibold text-primary tabular-nums"
                        >
                            {{ referrals.length }}
                        </p>
                        <p class="text-[11px] text-muted-foreground">
                            Citas Espec.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Banda de alerta de alergias (IPS) -->
            <div
                v-if="record.allergies.length > 0"
                class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-destructive/30 bg-destructive/8 px-3.5 py-2.5 text-xs"
            >
                <span
                    class="inline-flex items-center gap-1.5 font-semibold text-destructive"
                >
                    <AlertTriangle class="size-4 shrink-0" />
                    Alergias registradas:
                </span>
                <span
                    v-for="(allergy, idx) in record.allergies"
                    :key="idx"
                    class="rounded-full border border-destructive/30 bg-card px-2.5 py-0.5 font-medium text-destructive"
                >
                    {{ allergy }}
                </span>
            </div>
        </section>

        <!-- Barra de Pestañas Longitudinales -->
        <div
            class="flex flex-wrap items-center gap-1.5 rounded-xl border border-border bg-muted/35 p-1.5"
            role="tablist"
            aria-label="Secciones de la Historia Médica Electrónica"
        >
            <button
                v-for="tab in [
                    {
                        key: 'episodes',
                        label: 'Episodios',
                        count: episodes.length,
                        icon: Activity,
                    },
                    {
                        key: 'activities',
                        label: 'Actividades',
                        count: activities.length,
                        icon: ClipboardList,
                    },
                    {
                        key: 'labs',
                        label: 'Laboratorio',
                        count: labExams.length,
                        icon: FlaskConical,
                    },
                    {
                        key: 'referrals',
                        label: 'Citas Especialistas',
                        count: referrals.length,
                        icon: CalendarCheck,
                    },
                    {
                        key: 'ips',
                        label: 'Resumen IPS',
                        count: null,
                        icon: FileHeart,
                    },
                ] as const"
                :key="tab.key"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.key"
                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-medium transition-[color,background-color,transform] duration-150 ease-out active:scale-[0.98] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="
                    activeTab === tab.key
                        ? 'bg-card text-foreground shadow-2xs'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="activeTab = tab.key"
            >
                <component :is="tab.icon" class="size-3.5 text-primary" />
                {{ tab.label }}
                <span
                    v-if="tab.count !== null"
                    class="rounded-full bg-muted px-1.5 py-0.2 text-[10px] font-semibold tabular-nums"
                >
                    {{ tab.count }}
                </span>
            </button>
        </div>

        <!-- TAB 1: EPISODIOS (Emergencia + Consulta con Seguimiento y Derivación) -->
        <section v-if="activeTab === 'episodes'" class="space-y-4">
            <div
                class="flex flex-wrap items-center justify-between gap-3"
            >
                <div
                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-muted/40 p-1"
                >
                    <button
                        v-for="opt in [
                            { value: 'all', label: 'Todos los episodios' },
                            { value: 'emergency', label: 'Emergencias' },
                            {
                                value: 'outpatient_consultation',
                                label: 'Consultas Médicas',
                            },
                        ] as const"
                        :key="opt.value"
                        type="button"
                        class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                        :class="
                            episodeTypeFilter === opt.value
                                ? 'bg-card text-foreground shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="episodeTypeFilter = opt.value"
                    >
                        {{ opt.label }}
                    </button>
                </div>

                <div v-if="canCreate" class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="gap-1.5 text-xs"
                        @click="openNewEpisode('outpatient_consultation')"
                    >
                        <Stethoscope class="size-3.5 text-primary" />
                        Episodio de Consulta
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="gap-1.5 text-xs"
                        @click="openNewEpisode('emergency')"
                    >
                        <AlertTriangle class="size-3.5 text-destructive" />
                        Episodio de Emergencia
                    </Button>
                </div>
            </div>

            <div
                v-if="filteredEpisodes.length === 0"
                class="app-surface-card p-10 text-center text-sm text-muted-foreground"
            >
                Aún no se han registrado episodios clínicos de este tipo en la
                historia.
            </div>

            <div v-else class="space-y-4">
                <article
                    v-for="ep in filteredEpisodes"
                    :key="ep.id"
                    class="app-surface-card overflow-hidden"
                >
                    <!-- Encabezado del episodio -->
                    <div
                        class="flex flex-col gap-3 border-b border-border px-5 py-4 lg:flex-row lg:items-start lg:justify-between"
                    >
                        <div class="min-w-0 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="font-mono text-xs font-semibold text-foreground tabular-nums"
                                >
                                    {{ ep.episode_code }}
                                </span>
                                <span
                                    class="rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                    :class="
                                        ep.episode_type === 'emergency'
                                            ? 'border-destructive/35 bg-destructive/10 text-destructive'
                                            : 'border-primary/30 bg-primary/10 text-primary'
                                    "
                                >
                                    {{ ep.episode_type_label }}
                                </span>
                                <span
                                    v-if="ep.triage_level"
                                    class="rounded-full border px-2 py-0.5 text-[11px] font-semibold"
                                    :class="triageBadgeClass(ep.triage_level)"
                                >
                                    Triaje {{ ep.triage_level }}
                                </span>
                                <span
                                    class="rounded-full border px-2.5 py-0.5 text-[11px] font-medium"
                                    :class="episodeStatusClass(ep.status)"
                                >
                                    {{ ep.status_label }}
                                </span>
                            </div>

                            <h3 class="text-sm font-semibold text-foreground">
                                {{ ep.chief_complaint }}
                            </h3>

                            <div
                                class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                            >
                                <span>
                                    Apertura: {{ formatDateTime(ep.opened_at) }}
                                </span>
                                <span v-if="ep.specialty_name">
                                    · {{ ep.specialty_name }}
                                </span>
                                <span v-if="ep.doctor_name">
                                    · {{ ep.doctor_name }}
                                </span>
                                <span v-if="ep.ambulatory_name">
                                    · {{ ep.ambulatory_name }}
                                </span>
                            </div>

                            <p
                                v-if="
                                    ep.primary_diagnosis_code ||
                                    ep.primary_diagnosis_name
                                "
                                class="text-xs text-foreground"
                            >
                                <span class="font-semibold text-muted-foreground"
                                    >Diagnóstico CIE-11:</span
                                >
                                <span
                                    v-if="ep.primary_diagnosis_code"
                                    class="mx-1 rounded border border-border bg-muted/40 px-1.5 py-0.5 font-mono text-[11px] font-semibold"
                                >
                                    {{ ep.primary_diagnosis_code }}
                                </span>
                                {{ ep.primary_diagnosis_name }}
                            </p>
                        </div>

                        <!-- Acciones del episodio -->
                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <Button
                                v-if="canCreate"
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-8 gap-1.5 px-2.5 text-xs"
                                @click="
                                    openNewActivity('episode_followup', ep.id)
                                "
                            >
                                <Plus class="size-3.5" />
                                Seguimiento
                            </Button>

                            <Button
                                v-if="canCreate"
                                type="button"
                                size="sm"
                                :variant="
                                    ep.episode_type === 'emergency'
                                        ? 'default'
                                        : 'outline'
                                "
                                class="h-8 gap-1.5 px-2.5 text-xs"
                                @click="openReferralForEpisode(ep)"
                            >
                                <CalendarPlus class="size-3.5" />
                                Cita a Especialista
                            </Button>

                            <Button
                                v-if="canUpdate"
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-8 gap-1.5 px-2.5 text-xs"
                                @click="openStatusDialog(ep)"
                            >
                                <Check class="size-3.5 text-primary" />
                                Estado / Alta
                            </Button>
                        </div>
                    </div>

                    <!-- Epicrisis si existe -->
                    <div
                        v-if="ep.discharge_summary"
                        class="border-b border-border bg-primary/5 px-5 py-3 text-xs"
                    >
                        <p class="font-semibold text-primary">
                            Epicrisis / Resumen de egreso:
                        </p>
                        <div class="mt-0.5 text-foreground">
                            <RichTextContent :content="ep.discharge_summary" compact />
                        </div>
                    </div>

                    <!-- Evoluciones y actividades del episodio -->
                    <div class="bg-muted/20">
                        <div class="border-b border-border/70 px-5 py-2.5">
                            <p
                                class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                Evolución y actividades vinculadas ({{
                                    ep.activities.length
                                }})
                            </p>
                        </div>
                        <div
                            v-if="ep.activities.length === 0"
                            class="px-5 py-4 text-xs text-muted-foreground"
                        >
                            Sin notas adicionales registradas en este episodio.
                        </div>
                        <ul v-else class="divide-y divide-border/70">
                            <li
                                v-for="act in ep.activities"
                                :key="act.id"
                                class="px-5 py-3.5 text-xs"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span
                                            class="rounded-md border border-border bg-muted/40 px-2 py-0.5 text-[10px] font-semibold text-foreground"
                                        >
                                            {{ act.activity_type_label }}
                                        </span>
                                        <span
                                            class="font-semibold text-foreground"
                                        >
                                            {{ act.title }}
                                        </span>
                                    </div>
                                    <span
                                        class="text-[11px] text-muted-foreground tabular-nums"
                                    >
                                        {{ formatDateTime(act.occurred_at) }}
                                    </span>
                                </div>

                                <!-- Signos vitales -->
                                <div
                                    v-if="act.vitals"
                                    class="mt-2 flex flex-wrap gap-2 text-[11px] tabular-nums"
                                >
                                    <span
                                        v-if="act.vitals.blood_pressure"
                                        class="rounded border border-border bg-muted/30 px-2 py-0.5"
                                    >
                                        PA:
                                        <strong>{{
                                            act.vitals.blood_pressure
                                        }}</strong>
                                    </span>
                                    <span
                                        v-if="act.vitals.heart_rate"
                                        class="rounded border border-border bg-muted/30 px-2 py-0.5"
                                    >
                                        FC:
                                        <strong
                                            >{{ act.vitals.heart_rate }}
                                            lpm</strong
                                        >
                                    </span>
                                    <span
                                        v-if="act.vitals.temperature"
                                        class="rounded border border-border bg-muted/30 px-2 py-0.5"
                                    >
                                        T°:
                                        <strong
                                            >{{ act.vitals.temperature }}
                                            °C</strong
                                        >
                                    </span>
                                    <span
                                        v-if="act.vitals.spo2"
                                        class="rounded border border-border bg-muted/30 px-2 py-0.5"
                                    >
                                        SpO2:
                                        <strong>{{ act.vitals.spo2 }}%</strong>
                                    </span>
                                </div>

                                <!-- Detalle Laboratorio -->
                                <div
                                    v-if="act.activity_type === 'lab_exam'"
                                    class="mt-2 rounded-lg border border-border bg-muted/25 p-2.5"
                                >
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <span class="font-semibold text-foreground">
                                            {{ act.lab_test_name }}
                                        </span>
                                        <span
                                            class="rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                            :class="labFlagClass(act.lab_flag)"
                                        >
                                            {{ labFlagLabel(act.lab_flag) }}
                                        </span>
                                    </div>
                                    <div class="mt-1 text-foreground">
                                        <RichTextContent :content="act.lab_result_summary" compact />
                                    </div>
                                    <p
                                        v-if="act.lab_reference_range"
                                        class="mt-0.5 text-[11px] text-muted-foreground"
                                    >
                                        Ref: {{ act.lab_reference_range }}
                                    </p>
                                </div>

                                <!-- Detalle Cita a Especialista vinculada -->
                                <div
                                    v-else-if="act.appointment_booking"
                                    class="mt-2 rounded-lg border border-primary/25 bg-primary/5 p-2.5"
                                >
                                    <p class="font-semibold text-primary">
                                        Cita confirmada
                                        <span class="font-mono">{{
                                            act.appointment_booking.code
                                        }}</span>
                                        ·
                                        {{
                                            act.appointment_booking
                                                .specialty_name
                                        }}
                                    </p>
                                    <p class="mt-0.5 text-foreground">
                                        {{ act.appointment_booking.doctor_name }}
                                        ·
                                        {{
                                            act.appointment_booking
                                                .outpatient_center
                                        }}
                                        ·
                                        <span class="tabular-nums">
                                            {{
                                                act.appointment_booking
                                                    .appointment_date
                                            }}
                                            {{
                                                act.appointment_booking
                                                    .appointment_time
                                            }}
                                        </span>
                                    </p>
                                </div>

                                <!-- SOAP -->
                                <div
                                    v-else-if="
                                        act.subjective ||
                                        act.objective ||
                                        act.assessment ||
                                        act.plan
                                    "
                                    class="mt-2 grid grid-cols-1 gap-1.5 text-muted-foreground sm:grid-cols-2"
                                >
                                    <div v-if="act.subjective" class="space-y-0.5">
                                        <strong class="text-foreground">S:</strong>
                                        <RichTextContent :content="act.subjective" compact />
                                    </div>
                                    <div v-if="act.objective" class="space-y-0.5">
                                        <strong class="text-foreground">O:</strong>
                                        <RichTextContent :content="act.objective" compact />
                                    </div>
                                    <div v-if="act.assessment" class="space-y-0.5">
                                        <strong class="text-foreground">A:</strong>
                                        <RichTextContent :content="act.assessment" compact />
                                    </div>
                                    <div v-if="act.plan" class="space-y-0.5">
                                        <strong class="text-foreground">P:</strong>
                                        <RichTextContent :content="act.plan" compact />
                                    </div>
                                </div>
                            </li>
                        </ul>
                    </div>
                </article>
            </div>
        </section>

        <!-- TAB 2: LÍNEA DE TIEMPO COMPLETA DE ACTIVIDADES -->
        <section v-if="activeTab === 'activities'" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div
                    class="inline-flex flex-wrap items-center gap-1 rounded-lg border border-border bg-muted/40 p-1"
                >
                    <button
                        v-for="opt in [
                            { value: 'all', label: 'Todas' },
                            {
                                value: 'planned_consultation',
                                label: 'Consultas Planificadas',
                            },
                            {
                                value: 'episode_followup',
                                label: 'Seguimientos',
                            },
                            {
                                value: 'emergency_attention',
                                label: 'Emergencia',
                            },
                            { value: 'lab_exam', label: 'Laboratorio' },
                            {
                                value: 'specialist_referral',
                                label: 'Derivaciones',
                            },
                        ] as const"
                        :key="opt.value"
                        type="button"
                        class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                        :class="
                            activityTypeFilter === opt.value
                                ? 'bg-card text-foreground shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="activityTypeFilter = opt.value"
                    >
                        {{ opt.label }}
                    </button>
                </div>

                <Button
                    v-if="canCreate"
                    type="button"
                    size="sm"
                    class="gap-1.5 text-xs"
                    @click="openNewActivity('planned_consultation', null)"
                >
                    <Plus class="size-3.5" />
                    Nueva Actividad
                </Button>
            </div>

            <div
                v-if="filteredActivities.length === 0"
                class="app-surface-card p-10 text-center text-sm text-muted-foreground"
            >
                No hay actividades registradas bajo este filtro.
            </div>

            <div v-else class="space-y-3">
                <div
                    v-for="act in filteredActivities"
                    :key="act.id"
                    class="app-surface-card p-4 text-xs"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="font-mono text-[11px] font-semibold text-muted-foreground"
                            >
                                {{ act.activity_code }}
                            </span>
                            <span
                                class="rounded-full border border-primary/25 bg-primary/10 px-2.5 py-0.5 text-[11px] font-medium text-primary"
                            >
                                {{ act.activity_type_label }}
                            </span>
                            <span
                                v-if="act.episode_code"
                                class="rounded border border-border bg-muted/40 px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground"
                            >
                                {{ act.episode_code }}
                            </span>
                        </div>
                        <span class="text-muted-foreground tabular-nums">
                            {{ formatDateTime(act.occurred_at) }}
                        </span>
                    </div>

                    <h3 class="mt-2 text-sm font-semibold text-foreground">
                        {{ act.title }}
                    </h3>

                    <p
                        v-if="act.lab_result_summary"
                        class="mt-1.5 text-foreground"
                    >
                        {{ richTextToPlainText(act.lab_result_summary) }}
                    </p>
                    <p
                        v-else-if="act.assessment || act.plan"
                        class="mt-1.5 text-muted-foreground"
                    >
                        {{ richTextToPlainText(act.assessment) }}
                        <span v-if="act.plan">
                            · Plan: {{ richTextToPlainText(act.plan) }}</span
                        >
                    </p>
                </div>
            </div>
        </section>

        <!-- TAB 3: EXÁMENES DE LABORATORIO -->
        <section v-if="activeTab === 'labs'" class="space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-foreground">
                    Resultados de Laboratorio y Estudios Diagnósticos
                </h2>
                <Button
                    v-if="canCreate"
                    type="button"
                    size="sm"
                    class="gap-1.5 text-xs"
                    @click="openNewActivity('lab_exam', null)"
                >
                    <FlaskConical class="size-3.5" />
                    Registrar Examen
                </Button>
            </div>

            <div
                v-if="labExams.length === 0"
                class="app-surface-card p-10 text-center text-sm text-muted-foreground"
            >
                Sin exámenes de laboratorio registrados en esta historia.
            </div>

            <div v-else class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                <article
                    v-for="lab in labExams"
                    :key="lab.id"
                    class="app-surface-card space-y-2 p-4 text-xs"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-foreground">
                                {{ lab.lab_test_name || lab.title }}
                            </p>
                            <p
                                class="text-[11px] text-muted-foreground tabular-nums"
                            >
                                {{ formatDateTime(lab.occurred_at) }}
                                <span v-if="lab.episode_code">
                                    · Episodio {{ lab.episode_code }}
                                </span>
                            </p>
                        </div>
                        <span
                            class="shrink-0 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                            :class="labFlagClass(lab.lab_flag)"
                        >
                            {{ labFlagLabel(lab.lab_flag) }}
                        </span>
                    </div>
                    <div
                        class="rounded-lg border border-border bg-muted/25 p-2.5 text-foreground"
                    >
                        <RichTextContent :content="lab.lab_result_summary" compact />
                    </div>
                    <p
                        v-if="lab.lab_reference_range"
                        class="text-[11px] text-muted-foreground"
                    >
                        Valores de referencia: {{ lab.lab_reference_range }}
                    </p>
                </article>
            </div>
        </section>

        <!-- TAB 4: CITAS Y DERIVACIONES A ESPECIALISTAS -->
        <section v-if="activeTab === 'referrals'" class="space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-foreground">
                        Citas a Especialistas Generadas desde la Historia
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Cada derivación desde emergencia o consulta crea una
                        cita real confirmada en agenda.
                    </p>
                </div>
            </div>

            <div
                v-if="referrals.length === 0"
                class="app-surface-card p-10 text-center text-sm text-muted-foreground"
            >
                No hay citas a especialistas generadas todavía. Puedes agendar
                una directamente desde cualquier episodio de Emergencia o
                Consulta.
            </div>

            <div v-else class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                <article
                    v-for="refItem in referrals"
                    :key="refItem.id"
                    class="app-surface-card space-y-2.5 p-4 text-xs"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span
                                v-if="refItem.appointment_booking"
                                class="rounded-md border border-primary/30 bg-primary/10 px-2 py-0.5 font-mono text-[11px] font-semibold text-primary"
                            >
                                {{ refItem.appointment_booking.code }}
                            </span>
                            <h3
                                class="mt-1.5 text-sm font-semibold text-foreground"
                            >
                                {{
                                    refItem.appointment_booking
                                        ?.specialty_name ||
                                    refItem.specialty_name
                                }}
                            </h3>
                            <p class="text-muted-foreground">
                                {{
                                    refItem.appointment_booking?.doctor_name ||
                                    refItem.doctor_name
                                }}
                            </p>
                        </div>
                        <span
                            v-if="refItem.episode_code"
                            class="rounded-full border border-border bg-muted/40 px-2 py-0.5 font-mono text-[10px] text-muted-foreground"
                        >
                            Origen: {{ refItem.episode_code }}
                        </span>
                    </div>

                    <div
                        v-if="refItem.appointment_booking"
                        class="grid grid-cols-2 gap-2 rounded-lg border border-border bg-muted/25 p-2.5"
                    >
                        <div>
                            <span class="text-[10px] text-muted-foreground"
                                >Fecha y hora</span
                            >
                            <p
                                class="font-semibold text-foreground tabular-nums"
                            >
                                {{
                                    refItem.appointment_booking.appointment_date
                                }}
                                ·
                                {{
                                    refItem.appointment_booking.appointment_time
                                }}
                            </p>
                        </div>
                        <div>
                            <span class="text-[10px] text-muted-foreground"
                                >Sucursal</span
                            >
                            <p class="font-semibold text-foreground">
                                {{
                                    refItem.appointment_booking
                                        .outpatient_center
                                }}
                            </p>
                        </div>
                    </div>

                    <div class="leading-relaxed text-muted-foreground">
                        <RichTextContent
                            :content="refItem.assessment || refItem.plan"
                            compact
                        />
                    </div>
                </article>
            </div>
        </section>

        <!-- TAB 5: RESUMEN IPS (ISO 27269) -->
        <section
            v-if="activeTab === 'ips'"
            class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12"
        >
            <div class="space-y-5 lg:col-span-8">
                <div class="app-surface-card space-y-4 p-5 text-sm">
                    <h2 class="text-base font-semibold text-foreground">
                        Antecedentes Clínicos Longitudinales (IPS)
                    </h2>
                    <div class="space-y-3">
                        <div>
                            <h3
                                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                Antecedentes personales patológicos
                            </h3>
                            <div
                                class="mt-1 rounded-lg bg-muted/35 p-3 text-sm text-foreground"
                            >
                                <RichTextContent
                                    :content="record.medical_history"
                                    empty-text="Sin antecedentes patológicos registrados."
                                    compact
                                />
                            </div>
                        </div>
                        <div>
                            <h3
                                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                Antecedentes quirúrgicos
                            </h3>
                            <div
                                class="mt-1 rounded-lg bg-muted/35 p-3 text-sm text-foreground"
                            >
                                <RichTextContent
                                    :content="record.surgical_history"
                                    empty-text="Sin antecedentes quirúrgicos registrados."
                                    compact
                                />
                            </div>
                        </div>
                        <div>
                            <h3
                                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                Antecedentes familiares
                            </h3>
                            <div
                                class="mt-1 rounded-lg bg-muted/35 p-3 text-sm text-foreground"
                            >
                                <RichTextContent
                                    :content="record.family_history"
                                    empty-text="Sin antecedentes familiares registrados."
                                    compact
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="space-y-5 lg:col-span-4">
                <div class="app-surface-card space-y-3 p-5 text-xs">
                    <h2 class="text-base font-semibold text-foreground">
                        Medicación Crónica
                    </h2>
                    <div
                        v-if="record.chronic_medications.length === 0"
                        class="text-muted-foreground"
                    >
                        Sin medicación crónica registrada.
                    </div>
                    <ul v-else class="space-y-1.5">
                        <li
                            v-for="(med, idx) in record.chronic_medications"
                            :key="idx"
                            class="rounded-lg border border-primary/25 bg-primary/5 px-3 py-2 font-medium text-foreground"
                        >
                            {{ med }}
                        </li>
                    </ul>
                </div>

                <div
                    v-if="record.latest_vitals"
                    class="app-surface-card space-y-3 p-5 text-xs"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2
                            class="flex items-center gap-1.5 text-base font-semibold text-foreground"
                        >
                            <HeartPulse class="size-4 text-primary" />
                            Últimos Signos Vitales
                        </h2>
                    </div>
                    <div class="grid grid-cols-2 gap-2 tabular-nums">
                        <div
                            v-if="record.latest_vitals.blood_pressure"
                            class="rounded-lg border border-border bg-muted/25 p-2.5"
                        >
                            <span class="text-[10px] text-muted-foreground"
                                >Presión Arterial</span
                            >
                            <p class="text-sm font-semibold text-foreground">
                                {{ record.latest_vitals.blood_pressure }} mmHg
                            </p>
                        </div>
                        <div
                            v-if="record.latest_vitals.heart_rate"
                            class="rounded-lg border border-border bg-muted/25 p-2.5"
                        >
                            <span class="text-[10px] text-muted-foreground"
                                >Frec. Cardíaca</span
                            >
                            <p class="text-sm font-semibold text-foreground">
                                {{ record.latest_vitals.heart_rate }} lpm
                            </p>
                        </div>
                        <div
                            v-if="record.latest_vitals.temperature"
                            class="rounded-lg border border-border bg-muted/25 p-2.5"
                        >
                            <span class="text-[10px] text-muted-foreground"
                                >Temperatura</span
                            >
                            <p class="text-sm font-semibold text-foreground">
                                {{ record.latest_vitals.temperature }} °C
                            </p>
                        </div>
                        <div
                            v-if="record.latest_vitals.spo2"
                            class="rounded-lg border border-border bg-muted/25 p-2.5"
                        >
                            <span class="text-[10px] text-muted-foreground"
                                >Saturación O2</span
                            >
                            <p class="text-sm font-semibold text-foreground">
                                {{ record.latest_vitals.spo2 }}%
                            </p>
                        </div>
                    </div>
                </div>

                <div class="app-surface-card space-y-2 p-5 text-xs">
                    <h2 class="text-base font-semibold text-foreground">
                        Contacto de Emergencia
                    </h2>
                    <p class="font-medium text-foreground">
                        {{ record.emergency_contact_name || 'No registrado' }}
                        <span
                            v-if="record.emergency_contact_relationship"
                            class="text-muted-foreground"
                        >
                            ({{ record.emergency_contact_relationship }})
                        </span>
                    </p>
                    <p
                        v-if="record.emergency_contact_phone"
                        class="text-muted-foreground tabular-nums"
                    >
                        {{ record.emergency_contact_phone }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Sheets y Diálogos Interactivos -->
        <EditIpsSummarySheet v-model:open="editIpsOpen" :record="record" />
        <ClinicalEpisodeSheet
            v-model:open="episodeSheetOpen"
            :record-id="record.id"
            :catalogs="catalogs"
            :initial-type="episodeInitialType"
        />
        <ClinicalActivitySheet
            v-model:open="activitySheetOpen"
            :record-id="record.id"
            :episodes="episodes"
            :catalogs="catalogs"
            :initial-activity-type="activityInitialType"
            :initial-episode-id="activityInitialEpisodeId"
        />
        <SpecialistReferralDialog
            v-model:open="referralDialogOpen"
            :record-id="record.id"
            :episode="referralEpisode"
            :catalogs="catalogs"
        />
        <EpisodeStatusDialog
            v-model:open="statusDialogOpen"
            :record-id="record.id"
            :episode="statusEpisode"
        />
    </div>
</template>
