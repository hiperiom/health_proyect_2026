<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    ArrowDownUp,
    ArrowUpRight,
    Building2,
    CalendarCheck,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Clock,
    FileHeart,
    FlaskConical,
    FolderOpen,
    HeartPulse,
    Phone,
    Search,
    ShieldCheck,
    Stethoscope,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { RichTextContent } from '@/components/ui/rich-text';
import { richTextToPlainText } from '@/lib/richText';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import type {
    TimelineCategory,
    TimelineEpisodeSummary,
    TimelineEventItem,
    TimelinePatientOption,
    TimelineSelectedRecord,
    TimelineStats,
} from '@/types/clinical_timeline';

const props = defineProps<{
    patients: TimelinePatientOption[];
    selectedRecord: TimelineSelectedRecord | null;
    episodes: TimelineEpisodeSummary[];
    events: TimelineEventItem[];
    stats: TimelineStats;
}>();

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Línea de Tiempo Clínica', href: '/clinical-timeline' },
        ],
    }),
});

const categoryFilter = ref<'all' | TimelineCategory>('all');
const selectedEpisodeId = ref<number | null>(null);
const searchQuery = ref('');
const sortOrder = ref<'desc' | 'asc'>('desc');
const compactMode = ref(false);
const collapsedMap = ref<Record<string, boolean>>({});

const selectedRecordIdStr = computed({
    get: () => (props.selectedRecord ? String(props.selectedRecord.id) : ''),
    set: (val: string) => {
        if (!val || (props.selectedRecord && String(props.selectedRecord.id) === val)) {
            return;
        }
        selectedEpisodeId.value = null;
        categoryFilter.value = 'all';
        searchQuery.value = '';
        router.get(
            '/clinical-timeline',
            { record: Number(val) },
            { preserveScroll: true },
        );
    },
});

const selectedEpisodeObj = computed(
    () => props.episodes.find((e) => e.id === selectedEpisodeId.value) ?? null,
);

const filteredEvents = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    const list = props.events.filter((ev) => {
        if (
            categoryFilter.value !== 'all' &&
            ev.category !== categoryFilter.value
        ) {
            return false;
        }
        if (
            selectedEpisodeId.value !== null &&
            ev.episode_id !== selectedEpisodeId.value
        ) {
            return false;
        }
        if (!q) {
            return true;
        }
        return (
            ev.title.toLowerCase().includes(q) ||
            ev.code.toLowerCase().includes(q) ||
            (ev.episode_code?.toLowerCase().includes(q) ?? false) ||
            (ev.diagnosis_code?.toLowerCase().includes(q) ?? false) ||
            (ev.diagnosis_name?.toLowerCase().includes(q) ?? false) ||
            (ev.doctor_name?.toLowerCase().includes(q) ?? false) ||
            (ev.specialty_name?.toLowerCase().includes(q) ?? false) ||
            (richTextToPlainText(ev.subjective).toLowerCase().includes(q)) ||
            (richTextToPlainText(ev.objective).toLowerCase().includes(q)) ||
            (richTextToPlainText(ev.assessment).toLowerCase().includes(q)) ||
            (richTextToPlainText(ev.plan).toLowerCase().includes(q)) ||
            (ev.lab?.test_name?.toLowerCase().includes(q) ?? false) ||
            (richTextToPlainText(ev.lab?.result_summary).toLowerCase().includes(q))
        );
    });

    const sorted = [...list].sort((a, b) => {
        const cmp = (a.occurred_at ?? '').localeCompare(b.occurred_at ?? '');
        return sortOrder.value === 'desc' ? -cmp : cmp;
    });

    return sorted;
});

const groupedEvents = computed(() => {
    const groups: Array<{
        dateKey: string;
        dateLabel: string;
        items: TimelineEventItem[];
    }> = [];
    const indexByDate = new Map<string, number>();

    for (const ev of filteredEvents.value) {
        const existingIdx = indexByDate.get(ev.date_key);
        if (existingIdx !== undefined) {
            groups[existingIdx].items.push(ev);
        } else {
            indexByDate.set(ev.date_key, groups.length);
            groups.push({
                dateKey: ev.date_key,
                dateLabel: formatDateHeading(ev.occurred_at ?? ev.date_key),
                items: [ev],
            });
        }
    }

    return groups;
});

function formatDateHeading(iso: string): string {
    try {
        const raw = new Date(iso).toLocaleDateString('es-ES', {
            weekday: 'short',
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        });
        return raw.charAt(0).toUpperCase() + raw.slice(1);
    } catch {
        return iso;
    }
}

function formatLocalTime(iso: string | null, fallback: string): string {
    if (!iso) {
        return fallback;
    }
    try {
        return new Date(iso).toLocaleTimeString('es-VE', {
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return fallback;
    }
}

function isExpanded(eventId: string): boolean {
    if (eventId in collapsedMap.value) {
        return !collapsedMap.value[eventId];
    }
    return !compactMode.value;
}

function toggleEvent(eventId: string): void {
    const currentlyExpanded = isExpanded(eventId);
    collapsedMap.value = {
        ...collapsedMap.value,
        [eventId]: currentlyExpanded,
    };
}

function toggleCompactMode(): void {
    compactMode.value = !compactMode.value;
    collapsedMap.value = {};
}

function toggleEpisodeFilter(episodeId: number): void {
    selectedEpisodeId.value =
        selectedEpisodeId.value === episodeId ? null : episodeId;
}

function nodeClass(category: TimelineCategory): string {
    if (category === 'emergency') {
        return 'border-destructive/40 bg-destructive/12 text-destructive';
    }
    if (category === 'consultation' || category === 'referral') {
        return 'border-primary/40 bg-primary/12 text-primary';
    }
    if (category === 'lab') {
        return 'border-amber-500/40 bg-amber-500/12 text-amber-700 dark:text-amber-300';
    }
    return 'border-border bg-muted text-foreground';
}

function badgeClass(category: TimelineCategory): string {
    if (category === 'emergency') {
        return 'border-destructive/30 bg-destructive/10 text-destructive';
    }
    if (category === 'consultation' || category === 'referral') {
        return 'border-primary/25 bg-primary/10 text-primary';
    }
    if (category === 'lab') {
        return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    return 'border-border bg-muted/60 text-muted-foreground';
}

function labFlagClass(flag: string): string {
    if (flag === 'critical') {
        return 'border-destructive/35 bg-destructive/10 text-destructive';
    }
    if (flag === 'abnormal') {
        return 'border-amber-500/35 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    return 'border-primary/30 bg-primary/10 text-primary';
}

function labFlagLabel(flag: string): string {
    if (flag === 'critical') {
        return 'Crítico';
    }
    if (flag === 'abnormal') {
        return 'Alterado';
    }
    return 'Normal';
}

function hasDetailedBody(ev: TimelineEventItem): boolean {
    return Boolean(
        ev.subjective ||
            ev.objective ||
            ev.assessment ||
            ev.plan ||
            ev.lab ||
            ev.appointment_booking,
    );
}
</script>

<template>
    <div class="crud-page space-y-6">
        <Head title="Línea de Tiempo Clínica" />

        <!-- Encabezado y selector de paciente -->
        <div
            class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
        >
            <Heading
                variant="page"
                title="Línea de Tiempo Clínica"
                description="Recorrido cronológico vertical completo de la historia médica: apertura MRN, emergencias, consultas, seguimientos SOAP, laboratorio y citas."
            />

            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <div v-if="patients.length > 0" class="w-full sm:w-80">
                    <Select
                        v-model="selectedRecordIdStr"
                        name="timeline_patient_select"
                    >
                        <SelectTrigger
                            id="timeline_patient_select"
                            class="w-full"
                            aria-label="Seleccionar paciente con historia médica"
                        >
                            <SelectValue placeholder="Seleccionar paciente" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="p in patients"
                                :key="p.id"
                                :value="String(p.id)"
                            >
                                {{ p.mrn }} · {{ p.patient_name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <Button
                    v-if="selectedRecord"
                    as-child
                    variant="outline"
                    class="gap-1.5"
                >
                    <Link :href="`/medical-records/${selectedRecord.id}`">
                        <FolderOpen class="size-4 text-primary" />
                        Gestionar Historia
                        <ArrowUpRight class="size-3.5" />
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Estado vacío cuando no existen historias registradas -->
        <div
            v-if="!selectedRecord"
            class="app-surface-card flex flex-col items-center justify-center gap-3 px-6 py-16 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <FileHeart class="size-6" />
            </div>
            <h2 class="text-base font-semibold text-foreground">
                No hay historias médicas registradas
            </h2>
            <p class="max-w-md text-xs text-muted-foreground">
                Abre primero una Historia Médica Electrónica para visualizar su
                línea de tiempo longitudinal vertical.
            </p>
            <Button as-child size="sm" class="mt-1">
                <Link href="/medical-records">Ir a Historias Médicas</Link>
            </Button>
        </div>

        <template v-else>
            <!-- Tarjeta Resumen del Paciente (IPS) + Métricas de Eventos -->
            <section class="app-surface-card p-5">
                <div
                    class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between"
                >
                    <div class="min-w-0 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-md border border-primary/30 bg-primary/10 px-2.5 py-0.5 font-mono text-xs font-semibold text-primary tabular-nums"
                            >
                                <ShieldCheck class="size-3.5" />
                                {{ selectedRecord.mrn }}
                            </span>
                            <span
                                class="rounded-full border border-border bg-muted/40 px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                            >
                                Grupo:
                                <strong class="text-foreground">{{
                                    selectedRecord.blood_type || 'N/D'
                                }}</strong>
                            </span>
                            <span
                                v-for="(
                                    allergy, idx
                                ) in selectedRecord.allergies"
                                :key="idx"
                                class="inline-flex items-center gap-1 rounded-full border border-destructive/30 bg-destructive/10 px-2 py-0.5 text-[11px] font-medium text-destructive"
                            >
                                <AlertTriangle class="size-3" />
                                {{ allergy }}
                            </span>
                        </div>

                        <h2
                            class="text-lg font-semibold tracking-tight text-foreground"
                        >
                            {{ selectedRecord.patient.name }}
                        </h2>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            {{ selectedRecord.patient.dni || 'Sin DNI' }}
                            <span v-if="selectedRecord.patient.age !== null">
                                · {{ selectedRecord.patient.age }} años
                            </span>
                            <span v-if="selectedRecord.patient.gender">
                                · {{ selectedRecord.patient.gender }}
                            </span>
                            <span v-if="selectedRecord.patient.phone">
                                · {{ selectedRecord.patient.phone }}
                            </span>
                        </p>
                    </div>

                    <div
                        class="grid shrink-0 grid-cols-2 divide-x divide-border rounded-xl border border-border bg-muted/25 sm:grid-cols-5"
                    >
                        <div class="px-3 py-2 text-center">
                            <p
                                class="text-base font-semibold text-foreground tabular-nums"
                            >
                                {{ stats.totalEvents }}
                            </p>
                            <p class="text-[10px] text-muted-foreground">
                                Eventos
                            </p>
                        </div>
                        <div class="px-3 py-2 text-center">
                            <p
                                class="text-base font-semibold text-destructive tabular-nums"
                            >
                                {{ stats.emergencies }}
                            </p>
                            <p class="text-[10px] text-muted-foreground">
                                Emergencias
                            </p>
                        </div>
                        <div class="px-3 py-2 text-center">
                            <p
                                class="text-base font-semibold text-primary tabular-nums"
                            >
                                {{ stats.consultations }}
                            </p>
                            <p class="text-[10px] text-muted-foreground">
                                Consultas
                            </p>
                        </div>
                        <div class="px-3 py-2 text-center">
                            <p
                                class="text-base font-semibold text-amber-700 tabular-nums dark:text-amber-300"
                            >
                                {{ stats.labs }}
                            </p>
                            <p class="text-[10px] text-muted-foreground">
                                Laboratorio
                            </p>
                        </div>
                        <div
                            class="col-span-2 border-t border-border px-3 py-2 text-center sm:col-span-1 sm:border-t-0"
                        >
                            <p
                                class="text-base font-semibold text-primary tabular-nums"
                            >
                                {{ stats.referrals }}
                            </p>
                            <p class="text-[10px] text-muted-foreground">
                                Citas Esp.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Cuadrícula principal: Línea de Tiempo (8 cols) + Navegador lateral de Episodios & IPS (4 cols) -->
            <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">
                <!-- Columna Principal: Barra de Filtros + Espina Vertical -->
                <div class="space-y-5 xl:col-span-8">
                    <!-- Barra de herramientas de la línea de tiempo -->
                    <div class="app-surface-card space-y-3 p-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div
                                class="inline-flex flex-wrap items-center gap-1 rounded-lg border border-border bg-muted/40 p-1"
                                role="group"
                                aria-label="Filtrar línea de tiempo por categoría"
                            >
                                <button
                                    v-for="opt in [
                                        { value: 'all', label: 'Todos' },
                                        {
                                            value: 'emergency',
                                            label: 'Emergencias',
                                        },
                                        {
                                            value: 'consultation',
                                            label: 'Consultas',
                                        },
                                        { value: 'lab', label: 'Laboratorio' },
                                        {
                                            value: 'referral',
                                            label: 'Citas Esp.',
                                        },
                                        { value: 'milestone', label: 'Hitos' },
                                    ] as const"
                                    :key="opt.value"
                                    type="button"
                                    class="rounded-md px-2.5 py-1 text-xs font-medium transition-[color,background-color,transform] duration-150 ease-out active:scale-[0.98] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="
                                        categoryFilter === opt.value
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="categoryFilter = opt.value"
                                >
                                    {{ opt.label }}
                                </button>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    class="h-8 gap-1.5 px-2.5 text-xs"
                                    @click="
                                        sortOrder =
                                            sortOrder === 'desc'
                                                ? 'asc'
                                                : 'desc'
                                    "
                                >
                                    <ArrowDownUp class="size-3.5 text-primary" />
                                    {{
                                        sortOrder === 'desc'
                                            ? 'Reciente primero'
                                            : 'Cronológico'
                                    }}
                                </Button>

                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    class="h-8 px-2.5 text-xs"
                                    @click="toggleCompactMode"
                                >
                                    {{
                                        compactMode
                                            ? 'Expandir todo'
                                            : 'Compactar'
                                    }}
                                </Button>
                            </div>
                        </div>

                        <div
                            class="flex flex-col gap-2 sm:flex-row sm:items-center"
                        >
                            <div class="relative flex-1">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="timeline_search_input"
                                    v-model="searchQuery"
                                    name="timeline_search_input"
                                    type="search"
                                    placeholder="Buscar diagnóstico CIE-11, médico, examen, episodio o nota SOAP..."
                                    class="pl-9"
                                />
                            </div>

                            <div
                                v-if="selectedEpisodeObj"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-primary/35 bg-primary/10 px-2.5 py-1.5 text-xs font-medium text-primary"
                            >
                                <span class="font-mono">{{
                                    selectedEpisodeObj.episode_code
                                }}</span>
                                <button
                                    type="button"
                                    aria-label="Quitar filtro de episodio"
                                    @click="selectedEpisodeId = null"
                                >
                                    <X class="size-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Estado vacío de filtros -->
                    <div
                        v-if="groupedEvents.length === 0"
                        class="app-surface-card p-10 text-center text-sm text-muted-foreground"
                    >
                        No hay eventos clínicos que coincidan con el filtro
                        seleccionado.
                    </div>

                    <!-- LÍNEA DE TIEMPO VERTICAL MODERNA -->
                    <div v-else class="space-y-8">
                        <div
                            v-for="group in groupedEvents"
                            :key="group.dateKey"
                            class="space-y-4"
                        >
                            <!-- Separador de Fecha -->
                            <div class="flex items-center gap-3">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-foreground shadow-2xs tabular-nums"
                                >
                                    <Clock class="size-3.5 text-primary" />
                                    {{ group.dateLabel }}
                                </span>
                                <div class="h-px flex-1 bg-border" />
                                <span
                                    class="text-[11px] text-muted-foreground tabular-nums"
                                >
                                    {{ group.items.length }}
                                    {{
                                        group.items.length === 1
                                            ? 'evento'
                                            : 'eventos'
                                    }}
                                </span>
                            </div>

                            <!-- Riel vertical de eventos del día -->
                            <div class="relative pl-10 sm:pl-12">
                                <!-- Espina vertical continua -->
                                <div
                                    class="pointer-events-none absolute top-2 bottom-2 left-4 w-px bg-border sm:left-5"
                                    aria-hidden="true"
                                />

                                <ol class="space-y-4">
                                    <li
                                        v-for="ev in group.items"
                                        :key="ev.id"
                                        class="relative"
                                    >
                                        <!-- Nodo circular en la espina -->
                                        <div
                                            class="absolute top-3 -left-10 flex size-8 items-center justify-center rounded-full border ring-4 ring-background sm:-left-12 sm:size-10"
                                            :class="nodeClass(ev.category)"
                                            aria-hidden="true"
                                        >
                                            <AlertTriangle
                                                v-if="
                                                    ev.category === 'emergency'
                                                "
                                                class="size-4"
                                            />
                                            <FlaskConical
                                                v-else-if="
                                                    ev.category === 'lab'
                                                "
                                                class="size-4"
                                            />
                                            <CalendarCheck
                                                v-else-if="
                                                    ev.category === 'referral'
                                                "
                                                class="size-4"
                                            />
                                            <ShieldCheck
                                                v-else-if="
                                                    ev.kind === 'record_opened'
                                                "
                                                class="size-4"
                                            />
                                            <CheckCircle2
                                                v-else-if="
                                                    ev.category === 'milestone'
                                                "
                                                class="size-4"
                                            />
                                            <Activity
                                                v-else-if="
                                                    ev.kind ===
                                                    'episode_followup'
                                                "
                                                class="size-4"
                                            />
                                            <Stethoscope
                                                v-else
                                                class="size-4"
                                            />
                                        </div>

                                        <!-- Tarjeta del Evento -->
                                        <article
                                            class="app-surface-card overflow-hidden"
                                        >
                                            <div class="p-4">
                                                <!-- Fila superior metadatos -->
                                                <div
                                                    class="flex flex-wrap items-start justify-between gap-2"
                                                >
                                                    <div
                                                        class="flex flex-wrap items-center gap-1.5"
                                                    >
                                                        <span
                                                            class="rounded-md bg-muted/50 px-1.5 py-0.5 text-[11px] font-semibold text-foreground tabular-nums"
                                                        >
                                                            {{
                                                                formatLocalTime(
                                                                    ev.occurred_at,
                                                                    ev.time_label,
                                                                )
                                                            }}
                                                        </span>
                                                        <span
                                                            class="rounded-full border px-2 py-0.5 text-[11px] font-semibold"
                                                            :class="
                                                                badgeClass(
                                                                    ev.category,
                                                                )
                                                            "
                                                        >
                                                            {{
                                                                ev.category_label
                                                            }}
                                                        </span>
                                                        <span
                                                            v-if="
                                                                ev.triage_level &&
                                                                ev.category ===
                                                                    'emergency'
                                                            "
                                                            class="rounded-full border border-destructive/30 bg-destructive/10 px-2 py-0.5 text-[10px] font-semibold text-destructive"
                                                        >
                                                            Triaje
                                                            {{
                                                                ev.triage_level
                                                            }}
                                                        </span>
                                                        <button
                                                            v-if="
                                                                ev.episode_id &&
                                                                ev.episode_code
                                                            "
                                                            type="button"
                                                            class="rounded border border-border bg-muted/35 px-1.5 py-0.5 font-mono text-[10px] font-medium text-muted-foreground transition-colors hover:border-primary/40 hover:text-primary"
                                                            @click="
                                                                toggleEpisodeFilter(
                                                                    ev.episode_id,
                                                                )
                                                            "
                                                        >
                                                            {{
                                                                ev.episode_code
                                                            }}
                                                        </button>
                                                        <span
                                                            v-if="
                                                                ev.diagnosis_code
                                                            "
                                                            class="rounded border border-border bg-card px-1.5 py-0.5 font-mono text-[10px] font-semibold text-foreground"
                                                        >
                                                            CIE-11:
                                                            {{
                                                                ev.diagnosis_code
                                                            }}
                                                        </span>
                                                    </div>

                                                    <div
                                                        class="flex items-center gap-1.5"
                                                    >
                                                        <span
                                                            class="font-mono text-[10px] text-muted-foreground"
                                                        >
                                                            {{ ev.code }}
                                                        </span>
                                                        <button
                                                            v-if="
                                                                hasDetailedBody(
                                                                    ev,
                                                                )
                                                            "
                                                            type="button"
                                                            class="rounded-md p-1 text-muted-foreground transition-colors hover:bg-muted/50 hover:text-foreground"
                                                            :aria-label="
                                                                isExpanded(
                                                                    ev.id,
                                                                )
                                                                    ? 'Colapsar detalles del evento'
                                                                    : 'Expandir detalles del evento'
                                                            "
                                                            @click="
                                                                toggleEvent(
                                                                    ev.id,
                                                                )
                                                            "
                                                        >
                                                            <ChevronUp
                                                                v-if="
                                                                    isExpanded(
                                                                        ev.id,
                                                                    )
                                                                "
                                                                class="size-4"
                                                            />
                                                            <ChevronDown
                                                                v-else
                                                                class="size-4"
                                                            />
                                                        </button>
                                                    </div>
                                                </div>

                                                <!-- Título y metadatos del clínico -->
                                                <h3
                                                    class="mt-2 text-sm font-semibold text-foreground"
                                                >
                                                    {{ ev.title }}
                                                </h3>

                                                <div
                                                    class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                                                >
                                                    <span v-if="ev.doctor_name">
                                                        {{ ev.doctor_name }}
                                                    </span>
                                                    <span
                                                        v-if="ev.specialty_name"
                                                    >
                                                        ·
                                                        {{ ev.specialty_name }}
                                                    </span>
                                                    <span
                                                        v-if="
                                                            ev.ambulatory_name
                                                        "
                                                        class="inline-flex items-center gap-1"
                                                    >
                                                        <Building2
                                                            class="size-3"
                                                        />
                                                        {{ ev.ambulatory_name }}
                                                    </span>
                                                    <span
                                                        v-if="ev.diagnosis_name"
                                                        class="text-foreground/85"
                                                    >
                                                        ·
                                                        {{ ev.diagnosis_name }}
                                                    </span>
                                                </div>

                                                <!-- Signos vitales en línea -->
                                                <div
                                                    v-if="ev.vitals"
                                                    class="mt-2.5 flex flex-wrap gap-1.5 text-[11px] tabular-nums"
                                                >
                                                    <span
                                                        v-if="
                                                            ev.vitals
                                                                .blood_pressure
                                                        "
                                                        class="rounded-md border border-border bg-muted/30 px-2 py-0.5 text-foreground"
                                                    >
                                                        PA
                                                        <strong>{{
                                                            ev.vitals
                                                                .blood_pressure
                                                        }}</strong>
                                                    </span>
                                                    <span
                                                        v-if="
                                                            ev.vitals.heart_rate
                                                        "
                                                        class="rounded-md border border-border bg-muted/30 px-2 py-0.5 text-foreground"
                                                    >
                                                        FC
                                                        <strong
                                                            >{{
                                                                ev.vitals
                                                                    .heart_rate
                                                            }}
                                                            lpm</strong
                                                        >
                                                    </span>
                                                    <span
                                                        v-if="
                                                            ev.vitals.resp_rate
                                                        "
                                                        class="rounded-md border border-border bg-muted/30 px-2 py-0.5 text-foreground"
                                                    >
                                                        FR
                                                        <strong
                                                            >{{
                                                                ev.vitals
                                                                    .resp_rate
                                                            }}
                                                            rpm</strong
                                                        >
                                                    </span>
                                                    <span
                                                        v-if="
                                                            ev.vitals
                                                                .temperature
                                                        "
                                                        class="rounded-md border border-border bg-muted/30 px-2 py-0.5 text-foreground"
                                                    >
                                                        T°
                                                        <strong
                                                            >{{
                                                                ev.vitals
                                                                    .temperature
                                                            }}
                                                            °C</strong
                                                        >
                                                    </span>
                                                    <span
                                                        v-if="ev.vitals.spo2"
                                                        class="rounded-md border border-border bg-muted/30 px-2 py-0.5 text-foreground"
                                                    >
                                                        SpO2
                                                        <strong
                                                            >{{
                                                                ev.vitals.spo2
                                                            }}%</strong
                                                        >
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- Cuerpo clínico expandible -->
                                            <div
                                                v-if="
                                                    hasDetailedBody(ev) &&
                                                    isExpanded(ev.id)
                                                "
                                                class="border-t border-border bg-muted/15 px-4 py-3 text-xs"
                                            >
                                                <!-- Bloque Laboratorio -->
                                                <div
                                                    v-if="ev.lab"
                                                    class="space-y-1.5"
                                                >
                                                    <div
                                                        class="flex items-center justify-between gap-2"
                                                    >
                                                        <span
                                                            class="font-semibold text-foreground"
                                                        >
                                                            {{
                                                                ev.lab.test_name
                                                            }}
                                                        </span>
                                                        <span
                                                            class="rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                                            :class="
                                                                labFlagClass(
                                                                    ev.lab.flag,
                                                                )
                                                            "
                                                        >
                                                            {{
                                                                labFlagLabel(
                                                                    ev.lab.flag,
                                                                )
                                                            }}
                                                        </span>
                                                    </div>
                                                    <RichTextContent
                                                        :content="
                                                            ev.lab
                                                                .result_summary
                                                        "
                                                        compact
                                                        class="text-foreground"
                                                    />
                                                    <p
                                                        v-if="
                                                            ev.lab
                                                                .reference_range
                                                        "
                                                        class="text-[11px] text-muted-foreground"
                                                    >
                                                        Referencia:
                                                        {{
                                                            ev.lab
                                                                .reference_range
                                                        }}
                                                    </p>
                                                </div>

                                                <!-- Bloque Cita Especialista confirmada -->
                                                <div
                                                    v-else-if="
                                                        ev.appointment_booking
                                                    "
                                                    class="space-y-2"
                                                >
                                                    <div
                                                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-primary/25 bg-primary/5 px-3 py-2"
                                                    >
                                                        <div>
                                                            <p
                                                                class="font-semibold text-primary"
                                                            >
                                                                Cita
                                                                <span
                                                                    class="font-mono"
                                                                    >{{
                                                                        ev
                                                                            .appointment_booking
                                                                            .code
                                                                    }}</span
                                                                >
                                                                ·
                                                                {{
                                                                    ev
                                                                        .appointment_booking
                                                                        .specialty_name
                                                                }}
                                                            </p>
                                                            <p
                                                                class="mt-0.5 text-foreground"
                                                            >
                                                                {{
                                                                    ev
                                                                        .appointment_booking
                                                                        .doctor_name
                                                                }}
                                                                ·
                                                                {{
                                                                    ev
                                                                        .appointment_booking
                                                                        .outpatient_center
                                                                }}
                                                            </p>
                                                        </div>
                                                        <span
                                                            class="rounded-md border border-border bg-card px-2 py-1 font-semibold text-foreground tabular-nums"
                                                        >
                                                            {{
                                                                ev
                                                                    .appointment_booking
                                                                    .appointment_date
                                                            }}
                                                            ·
                                                            {{
                                                                ev
                                                                    .appointment_booking
                                                                    .appointment_time
                                                            }}
                                                        </span>
                                                    </div>
                                                    <RichTextContent
                                                        v-if="ev.assessment"
                                                        :content="ev.assessment"
                                                        compact
                                                        class="text-muted-foreground"
                                                    />
                                                </div>

                                                <!-- Bloque SOAP / Evolución -->
                                                <div
                                                    v-else
                                                    class="grid grid-cols-1 gap-x-5 gap-y-2.5 sm:grid-cols-2"
                                                >
                                                    <div v-if="ev.subjective">
                                                        <p
                                                            class="text-[10px] font-semibold tracking-wide text-muted-foreground uppercase"
                                                        >
                                                            Subjetivo (S)
                                                        </p>
                                                        <RichTextContent
                                                            :content="ev.subjective"
                                                            compact
                                                            class="mt-0.5 leading-relaxed text-foreground"
                                                        />
                                                    </div>
                                                    <div v-if="ev.objective">
                                                        <p
                                                            class="text-[10px] font-semibold tracking-wide text-muted-foreground uppercase"
                                                        >
                                                            Objetivo (O)
                                                        </p>
                                                        <RichTextContent
                                                            :content="ev.objective"
                                                            compact
                                                            class="mt-0.5 leading-relaxed text-foreground"
                                                        />
                                                    </div>
                                                    <div v-if="ev.assessment">
                                                        <p
                                                            class="text-[10px] font-semibold tracking-wide text-muted-foreground uppercase"
                                                        >
                                                            Evaluación (A)
                                                        </p>
                                                        <RichTextContent
                                                            :content="ev.assessment"
                                                            compact
                                                            class="mt-0.5 leading-relaxed text-foreground"
                                                        />
                                                    </div>
                                                    <div v-if="ev.plan">
                                                        <p
                                                            class="text-[10px] font-semibold tracking-wide text-muted-foreground uppercase"
                                                        >
                                                            Plan / Conducta (P)
                                                        </p>
                                                        <RichTextContent
                                                            :content="ev.plan"
                                                            compact
                                                            class="mt-0.5 leading-relaxed text-foreground"
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                        </article>
                                    </li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Columna Lateral (4 cols): Navegador de Episodios + Signos Vitales + IPS -->
                <aside class="space-y-5 xl:col-span-4">
                    <!-- Navegador de Episodios -->
                    <section class="app-surface-card overflow-hidden">
                        <div
                            class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
                        >
                            <div class="flex items-center gap-2">
                                <Activity class="size-4 text-primary" />
                                <h2
                                    class="text-base font-semibold tracking-tight text-foreground"
                                >
                                    Episodios Clínicos
                                </h2>
                            </div>
                            <button
                                v-if="selectedEpisodeId !== null"
                                type="button"
                                class="rounded px-1 text-xs font-semibold text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                @click="selectedEpisodeId = null"
                            >
                                Ver todos
                            </button>
                        </div>

                        <div
                            v-if="episodes.length === 0"
                            class="px-5 py-6 text-center text-xs text-muted-foreground"
                        >
                            Sin episodios abiertos.
                        </div>

                        <div v-else class="divide-y divide-border">
                            <button
                                v-for="ep in episodes"
                                :key="ep.id"
                                type="button"
                                class="w-full px-5 py-3.5 text-left transition-[color,background-color] duration-150 ease-out focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                                :class="
                                    selectedEpisodeId === ep.id
                                        ? 'bg-primary/8'
                                        : 'hover:bg-muted/35'
                                "
                                @click="toggleEpisodeFilter(ep.id)"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span
                                        class="font-mono text-[11px] font-semibold"
                                        :class="
                                            selectedEpisodeId === ep.id
                                                ? 'text-primary'
                                                : 'text-foreground'
                                        "
                                    >
                                        {{ ep.episode_code }}
                                    </span>
                                    <span
                                        class="rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                        :class="
                                            ep.episode_type === 'emergency'
                                                ? 'border-destructive/30 bg-destructive/10 text-destructive'
                                                : 'border-primary/25 bg-primary/10 text-primary'
                                        "
                                    >
                                        {{ ep.episode_type_label }}
                                    </span>
                                </div>
                                <p
                                    class="mt-1.5 text-xs font-medium text-foreground"
                                >
                                    {{ ep.chief_complaint }}
                                </p>
                                <div
                                    class="mt-1.5 flex items-center justify-between text-[11px] text-muted-foreground"
                                >
                                    <span>{{ ep.status_label }}</span>
                                    <span class="tabular-nums">
                                        {{ ep.activities_count }}
                                        {{
                                            ep.activities_count === 1
                                                ? 'evento'
                                                : 'eventos'
                                        }}
                                    </span>
                                </div>
                            </button>
                        </div>
                    </section>

                    <!-- Últimos Signos Vitales -->
                    <section
                        v-if="selectedRecord.latest_vitals"
                        class="app-surface-card p-5 text-xs"
                    >
                        <div class="mb-3 flex items-center gap-2">
                            <HeartPulse class="size-4 text-primary" />
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Últimos Signos Vitales
                            </h2>
                        </div>
                        <div class="grid grid-cols-2 gap-2 tabular-nums">
                            <div
                                v-if="
                                    selectedRecord.latest_vitals.blood_pressure
                                "
                                class="rounded-lg border border-border bg-muted/25 p-2.5"
                            >
                                <span class="text-[10px] text-muted-foreground"
                                    >Presión Arterial</span
                                >
                                <p
                                    class="mt-0.5 text-sm font-semibold text-foreground"
                                >
                                    {{
                                        selectedRecord.latest_vitals
                                            .blood_pressure
                                    }}
                                    mmHg
                                </p>
                            </div>
                            <div
                                v-if="selectedRecord.latest_vitals.heart_rate"
                                class="rounded-lg border border-border bg-muted/25 p-2.5"
                            >
                                <span class="text-[10px] text-muted-foreground"
                                    >Frec. Cardíaca</span
                                >
                                <p
                                    class="mt-0.5 text-sm font-semibold text-foreground"
                                >
                                    {{
                                        selectedRecord.latest_vitals.heart_rate
                                    }}
                                    lpm
                                </p>
                            </div>
                            <div
                                v-if="selectedRecord.latest_vitals.temperature"
                                class="rounded-lg border border-border bg-muted/25 p-2.5"
                            >
                                <span class="text-[10px] text-muted-foreground"
                                    >Temperatura</span
                                >
                                <p
                                    class="mt-0.5 text-sm font-semibold text-foreground"
                                >
                                    {{
                                        selectedRecord.latest_vitals.temperature
                                    }}
                                    °C
                                </p>
                            </div>
                            <div
                                v-if="selectedRecord.latest_vitals.spo2"
                                class="rounded-lg border border-border bg-muted/25 p-2.5"
                            >
                                <span class="text-[10px] text-muted-foreground"
                                    >SpO2</span
                                >
                                <p
                                    class="mt-0.5 text-sm font-semibold text-foreground"
                                >
                                    {{ selectedRecord.latest_vitals.spo2 }}%
                                </p>
                            </div>
                        </div>
                    </section>

                    <!-- Medicación crónica y contacto -->
                    <section class="app-surface-card space-y-3 p-5 text-xs">
                        <h2
                            class="text-base font-semibold tracking-tight text-foreground"
                        >
                            Medicación y Contacto
                        </h2>
                        <div class="space-y-1.5">
                            <p
                                class="text-[11px] font-semibold text-muted-foreground uppercase"
                            >
                                Medicación crónica
                            </p>
                            <div
                                v-if="
                                    selectedRecord.chronic_medications
                                        .length === 0
                                "
                                class="text-muted-foreground"
                            >
                                Sin medicación crónica registrada.
                            </div>
                            <ul v-else class="space-y-1">
                                <li
                                    v-for="(
                                        med, idx
                                    ) in selectedRecord.chronic_medications"
                                    :key="idx"
                                    class="rounded-lg border border-border bg-muted/25 px-2.5 py-1.5 font-medium text-foreground"
                                >
                                    {{ med }}
                                </li>
                            </ul>
                        </div>

                        <div
                            v-if="selectedRecord.emergency_contact_name"
                            class="border-t border-border pt-3"
                        >
                            <p
                                class="text-[11px] font-semibold text-muted-foreground uppercase"
                            >
                                Contacto de emergencia
                            </p>
                            <p class="mt-1 font-medium text-foreground">
                                {{ selectedRecord.emergency_contact_name }}
                            </p>
                            <p
                                v-if="selectedRecord.emergency_contact_phone"
                                class="mt-0.5 flex items-center gap-1 text-muted-foreground tabular-nums"
                            >
                                <Phone class="size-3 text-primary" />
                                {{ selectedRecord.emergency_contact_phone }}
                            </p>
                        </div>
                    </section>
                </aside>
            </div>
        </template>
    </div>
</template>
