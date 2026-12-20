<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    Building2,
    Calendar,
    Check,
    ChevronDown,
    ClipboardList,
    Download,
    FileDown,
    FilePlus2,
    FileText,
    Filter,
    FlaskConical,
    Paperclip,
    Pill,
    Plus,
    Printer,
    Radio,
    Search,
    Stethoscope,
    Target,
    User,
    X,
} from '@lucide/vue';
import { reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import NewEvolutionEntryDialog from '@/components/patient_evolution/NewEvolutionEntryDialog.vue';
import { RichTextContent } from '@/components/ui/rich-text';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    EVOLUTION_PATIENT_BANNER,
    INITIAL_EVOLUTION_EPISODES,
} from '@/data/patientEvolutionMock';
import { dashboard } from '@/routes';
import { index as patientEvolutionIndexRoute } from '@/routes/patient-evolution';
import type {
    EvolutionDayGroup,
    EvolutionEntry,
    EvolutionEntryType,
    EvolutionEpisode,
} from '@/types/patient_evolution';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Evolución del Paciente',
                href: patientEvolutionIndexRoute().url,
            },
        ],
    }),
});

const patientBanner = EVOLUTION_PATIENT_BANNER;

const episodes = ref<EvolutionEpisode[]>(
    INITIAL_EVOLUTION_EPISODES.map((ep) => ({
        ...ep,
        days: ep.days.map((d) => ({
            ...d,
            entries: d.entries.map((e) => ({
                ...e,
                content: {
                    ...e.content,
                    signosVitales: e.content.signosVitales
                        ? { ...e.content.signosVitales }
                        : undefined,
                    attachments: e.content.attachments
                        ? [...e.content.attachments]
                        : undefined,
                },
            })),
        })),
    })),
);

// Open episode 1 by default, collapse historical episodes
const collapsedEpisodes = reactive<Record<number, boolean>>({
    1: false,
    2: true,
    3: true,
});

const collapsedDays = reactive<Record<string, boolean>>({});
const openFilters = reactive<Record<number, boolean>>({});

const episodeFilters = reactive<
    Record<number, { role: string; type: string }>
>({
    1: { role: 'all', type: 'all' },
    2: { role: 'all', type: 'all' },
    3: { role: 'all', type: 'all' },
});

const newEntryOpen = ref(false);
const toast = ref<{ title: string; message: string } | null>(null);
let toastTimer: ReturnType<typeof setTimeout> | null = null;
let nextEntryId = 500;

const SHORT_MONTHS = [
    'Ene',
    'Feb',
    'Mar',
    'Abr',
    'May',
    'Jun',
    'Jul',
    'Ago',
    'Sep',
    'Oct',
    'Nov',
    'Dic',
];

function showToast(title: string, message: string): void {
    toast.value = { title, message };
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toast.value = null;
    }, 3200);
}

function formatDate(dateStr: string): string {
    const [year, month, day] = dateStr.split('-').map(Number);

    return `${day} de ${SHORT_MONTHS[(month || 1) - 1]} de ${year}`;
}

function formatDateRange(start: string, end: string): string {
    if (start === end) {
        return formatDate(start);
    }
    const [sYear, sMonth, sDay] = start.split('-').map(Number);
    const [, eMonth, eDay] = end.split('-').map(Number);

    return `${sDay} ${SHORT_MONTHS[(sMonth || 1) - 1]} - ${eDay} ${SHORT_MONTHS[(eMonth || 1) - 1]} ${sYear}`;
}

function ensureFilterState(episodeId: number): { role: string; type: string } {
    if (!episodeFilters[episodeId]) {
        episodeFilters[episodeId] = { role: 'all', type: 'all' };
    }

    return episodeFilters[episodeId];
}

function activeFilterCount(episodeId: number): number {
    const f = ensureFilterState(episodeId);
    let count = 0;
    if (f.role !== 'all') count++;
    if (f.type !== 'all') count++;

    return count;
}

function filteredDayEntries(
    episodeId: number,
    day: EvolutionDayGroup,
): EvolutionEntry[] {
    const f = ensureFilterState(episodeId);

    return day.entries.filter((entry) => {
        const matchesRole = f.role === 'all' || entry.role === f.role;
        const matchesType = f.type === 'all' || entry.type === f.type;

        return matchesRole && matchesType;
    });
}

function visibleDaysForEpisode(episode: EvolutionEpisode): EvolutionDayGroup[] {
    return episode.days.filter(
        (day) => filteredDayEntries(episode.id, day).length > 0,
    );
}

function visibleEntriesCount(episode: EvolutionEpisode): number {
    return episode.days.reduce(
        (sum, day) => sum + filteredDayEntries(episode.id, day).length,
        0,
    );
}

function clearEpisodeFilters(episodeId: number): void {
    episodeFilters[episodeId] = { role: 'all', type: 'all' };
}

function toggleEpisode(episodeId: number): void {
    collapsedEpisodes[episodeId] = !collapsedEpisodes[episodeId];
}

function toggleDay(episodeId: number, dayDate: string): void {
    const key = `${episodeId}-${dayDate}`;
    collapsedDays[key] = !collapsedDays[key];
}

function isDayCollapsed(episodeId: number, dayDate: string): boolean {
    return Boolean(collapsedDays[`${episodeId}-${dayDate}`]);
}

function entryBorderClass(type: EvolutionEntryType): string {
    switch (type) {
        case 'evolucion':
            return 'border-primary/35';
        case 'receta':
            return 'border-rose-500/25';
        default:
            return 'border-border';
    }
}

function entryBadgeClass(type: EvolutionEntryType): string {
    switch (type) {
        case 'historia_inicial':
            return 'bg-primary/10 text-primary';
        case 'evolucion':
            return 'bg-primary/12 text-primary';
        case 'laboratorio':
            return 'bg-sky-500/12 text-sky-700 dark:bg-sky-500/18 dark:text-sky-300';
        case 'imagenes':
            return 'bg-sky-500/12 text-sky-700 dark:bg-sky-500/18 dark:text-sky-300';
        case 'plan':
            return 'bg-amber-500/12 text-amber-700 dark:bg-amber-500/18 dark:text-amber-300';
        case 'receta':
            return 'bg-muted text-foreground';
        default:
            return 'bg-primary/12 text-primary';
    }
}

function handlePrintPage(): void {
    window.print();
}

function handleExportHistory(): void {
    showToast(
        'Exportar historia clínica',
        'Preparando documento clínico consolidado de Ana Rita Chacón.',
    );
    window.print();
}

function handleExportEntry(entry: EvolutionEntry): void {
    showToast(
        'Exportar entrada',
        `Generando PDF de "${entry.typeLabel}" (${entry.author}).`,
    );
    window.print();
}

function handleNewEntryCreated(
    payload: Omit<EvolutionEntry, 'id' | 'date' | 'time'>,
): void {
    const activeEpisode =
        episodes.value.find((e) => e.status === 'open') ?? episodes.value[0];
    if (!activeEpisode) {
        return;
    }

    const now = new Date();
    const todayIso = now.toISOString().slice(0, 10);
    const dayNames = [
        'Domingo',
        'Lunes',
        'Martes',
        'Miércoles',
        'Jueves',
        'Viernes',
        'Sábado',
    ];
    const displayDate = `${now.getDate()} ${SHORT_MONTHS[now.getMonth()]} ${now.getFullYear()}`;
    const hours = now.getHours();
    const mins = String(now.getMinutes()).padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    const displayTime = `${String(hours % 12 || 12).padStart(2, '0')}:${mins} ${ampm}`;

    const newEntry: EvolutionEntry = {
        id: ++nextEntryId,
        ...payload,
        date: displayDate,
        time: displayTime,
    };

    let targetDay = activeEpisode.days.find((d) => d.date === todayIso);
    if (!targetDay) {
        targetDay = {
            date: todayIso,
            dayName: dayNames[now.getDay()],
            entries: [],
        };
        activeEpisode.days.push(targetDay);
        activeEpisode.dateEnd = todayIso;
    }

    targetDay.entries.push(newEntry);
    collapsedEpisodes[activeEpisode.id] = false;
    collapsedDays[`${activeEpisode.id}-${todayIso}`] = false;

    showToast(
        'Entrada guardada',
        `"${newEntry.typeLabel}" registrada en ${activeEpisode.title}.`,
    );
}
</script>

<template>
    <div class="crud-page">
        <Head title="Evolución del Paciente" />

        <!-- Page Header -->
        <div class="crud-header">
            <Heading
                variant="page"
                title="Evolución del Paciente"
                description="Historia clínica cronológica por episodios, días y registros asistenciales"
            />
        </div>

        <!-- Aligned Clinical Timeline Container (Banner + Episodes share exact column edges) -->
        <div class="mx-auto w-full max-w-5xl space-y-5 pb-6">
            <!-- Patient Hero Header Bar -->
            <section
                class="clinical-banner-surface flex flex-col gap-4 rounded-xl px-6 py-5 shadow-xs lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[rgba(var(--bs-white-rgb),0.15)] text-white ring-1 ring-white/25"
                    >
                        <User class="size-6 stroke-[1.75]" />
                    </div>
                    <div class="min-w-0">
                        <h2 class="truncate text-lg font-semibold tracking-tight sm:text-xl">
                            {{ patientBanner.fullName }}
                        </h2>
                        <p
                            class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-white/85 tabular-nums"
                        >
                            <span>Cédula: {{ patientBanner.documentId }}</span>
                            <span>·</span>
                            <span>Edad: {{ patientBanner.age }} años</span>
                            <span>·</span>
                            <span>
                                Nac: {{ patientBanner.birthDate }}
                            </span>
                            <span>·</span>
                            <span>Grupo: {{ patientBanner.bloodType }}</span>
                            <span>·</span>
                            <span>Última visita: {{ patientBanner.lastVisit }}</span>
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2 lg:flex-nowrap">
                    <button
                        type="button"
                        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg border border-white/25 bg-[rgba(var(--bs-white-rgb),0.1)] px-3 text-xs font-semibold text-white transition-colors hover:bg-[rgba(var(--bs-white-rgb),0.2)] active:scale-[0.98]"
                        @click="handlePrintPage"
                    >
                        <Printer class="size-3.5" />
                        Imprimir
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg border border-white/25 bg-[rgba(var(--bs-white-rgb),0.1)] px-3 text-xs font-semibold text-white transition-colors hover:bg-[rgba(var(--bs-white-rgb),0.2)] active:scale-[0.98]"
                        @click="handleExportHistory"
                    >
                        <Download class="size-3.5" />
                        Exportar
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg bg-card px-3.5 text-xs font-semibold text-primary shadow-xs transition-colors hover:bg-card/90 active:scale-[0.98]"
                        @click="newEntryOpen = true"
                    >
                        <Plus class="size-4 stroke-[2.5]" />
                        Nueva Entrada
                    </button>
                </div>
            </section>

            <!-- Episode Timeline -->
            <div class="space-y-5">
            <article
                v-for="episode in episodes"
                :key="episode.id"
                class="app-surface-card overflow-hidden transition-colors"
                :class="
                    episode.status === 'open'
                        ? 'border-primary/40 ring-1 ring-primary/15'
                        : collapsedEpisodes[episode.id]
                          ? 'opacity-90'
                          : ''
                "
            >
                <!-- Episode Header -->
                <div
                    role="button"
                    tabindex="0"
                    class="flex flex-wrap items-center justify-between gap-4 px-5 py-4 transition-colors hover:bg-muted/30"
                    @click="toggleEpisode(episode.id)"
                    @keydown.enter.prevent="toggleEpisode(episode.id)"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-3.5">
                        <div
                            class="flex size-12 shrink-0 items-center justify-center rounded-xl"
                            :class="
                                episode.type === 'hospitalization'
                                    ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                    : 'bg-sky-500/15 text-sky-700 dark:text-sky-300'
                            "
                        >
                            <Building2
                                v-if="episode.type === 'hospitalization'"
                                class="size-6"
                            />
                            <Stethoscope v-else class="size-6" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <h3
                                class="truncate text-base font-bold text-foreground"
                            >
                                {{ episode.title }}
                            </h3>
                            <div
                                class="mt-1.5 flex flex-wrap items-center gap-2.5 text-xs text-muted-foreground"
                            >
                                <span
                                    class="inline-flex items-center gap-1.5 tabular-nums"
                                >
                                    <Calendar class="size-3.5" />
                                    {{
                                        formatDateRange(
                                            episode.dateStart,
                                            episode.dateEnd,
                                        )
                                    }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full bg-muted/70 px-2.5 py-0.5 text-[11px] font-medium tabular-nums"
                                >
                                    <FileText class="size-3" />
                                    {{ episode.days.length }}
                                    {{
                                        episode.days.length === 1
                                            ? 'día'
                                            : 'días'
                                    }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full bg-muted/70 px-2.5 py-0.5 text-[11px] font-medium tabular-nums"
                                >
                                    <ClipboardList class="size-3" />
                                    {{ visibleEntriesCount(episode) }}
                                    {{
                                        visibleEntriesCount(episode) === 1
                                            ? 'registro'
                                            : 'registros'
                                    }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2.5">
                        <!-- Status Pill -->
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-[11px] font-bold"
                            :class="
                                episode.status === 'open'
                                    ? 'border-emerald-500/35 bg-emerald-500/12 text-emerald-700 dark:text-emerald-300'
                                    : 'border-border bg-muted text-muted-foreground'
                            "
                        >
                            <span
                                class="size-2 rounded-full"
                                :class="
                                    episode.status === 'open'
                                        ? 'animate-pulse bg-emerald-500'
                                        : 'bg-muted-foreground/50'
                                "
                            />
                            {{
                                episode.status === 'open'
                                    ? 'Abierto'
                                    : 'Cerrado'
                            }}
                        </span>

                        <!-- Per-Episode Filter Toggle -->
                        <button
                            type="button"
                            aria-label="Filtrar entradas del episodio"
                            class="relative flex size-9 items-center justify-center rounded-lg border transition-colors"
                            :class="
                                openFilters[episode.id] ||
                                activeFilterCount(episode.id) > 0
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-card text-muted-foreground hover:border-primary/50 hover:text-primary'
                            "
                            @click.stop="
                                openFilters[episode.id] =
                                    !openFilters[episode.id]
                            "
                        >
                            <Filter class="size-4" />
                            <span
                                v-if="activeFilterCount(episode.id) > 0"
                                class="absolute -top-1.5 -right-1.5 flex size-4 items-center justify-center rounded-full bg-primary text-[10px] font-bold text-primary-foreground tabular-nums"
                            >
                                {{ activeFilterCount(episode.id) }}
                            </span>
                        </button>

                        <ChevronDown
                            class="size-5 text-muted-foreground transition-transform duration-200"
                            :class="{
                                '-rotate-90': collapsedEpisodes[episode.id],
                            }"
                        />
                    </div>
                </div>

                <!-- Collapsible Episode Filter Bar -->
                <div
                    v-if="openFilters[episode.id]"
                    class="flex flex-wrap items-end gap-3 border-t border-b border-border bg-muted/25 px-5 py-3.5"
                >
                    <div class="grid gap-1">
                        <span
                            class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Personal
                        </span>
                        <Select v-model="ensureFilterState(episode.id).role">
                            <SelectTrigger class="h-8 w-[150px] bg-card text-xs">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="doctor">Médicos</SelectItem>
                                <SelectItem value="enfermeria">
                                    Enfermería
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-1">
                        <span
                            class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Tipo de entrada
                        </span>
                        <Select v-model="ensureFilterState(episode.id).type">
                            <SelectTrigger class="h-8 w-[170px] bg-card text-xs">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="historia_inicial">
                                    Historia Inicial
                                </SelectItem>
                                <SelectItem value="evolucion">
                                    Evolución
                                </SelectItem>
                                <SelectItem value="laboratorio">
                                    Laboratorio
                                </SelectItem>
                                <SelectItem value="imagenes">
                                    Imágenes
                                </SelectItem>
                                <SelectItem value="plan">Plan</SelectItem>
                                <SelectItem value="receta">Récipe</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <Button
                        v-if="activeFilterCount(episode.id) > 0"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-8 bg-card text-xs"
                        @click="clearEpisodeFilters(episode.id)"
                    >
                        <X class="size-3.5" />
                        Limpiar filtros
                    </Button>
                </div>

                <!-- Episode Body: Day Groups Timeline -->
                <div
                    v-show="!collapsedEpisodes[episode.id]"
                    class="border-t border-border/70 px-5 pt-4 pb-6"
                >
                    <div
                        v-if="visibleDaysForEpisode(episode).length === 0"
                        class="rounded-xl border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-xs text-muted-foreground"
                    >
                        No hay registros que coincidan con los filtros
                        seleccionados en este episodio.
                    </div>

                    <div v-else class="space-y-6">
                        <div
                            v-for="day in visibleDaysForEpisode(episode)"
                            :key="day.date"
                            class="relative pl-7"
                        >
                            <!-- Vertical Timeline Track -->
                            <div
                                class="absolute top-2 bottom-0 left-[7px] w-0.5 bg-border"
                            />
                            <!-- Hollow Primary Ring Dot -->
                            <div
                                class="absolute top-2 left-[1px] size-3.5 rounded-full border-[3px] border-primary bg-card"
                            />

                            <!-- Day Header -->
                            <button
                                type="button"
                                class="mb-3 flex w-full items-center gap-2.5 py-0.5 text-left"
                                @click="toggleDay(episode.id, day.date)"
                            >
                                <span
                                    class="text-sm font-semibold text-foreground transition-colors hover:text-primary"
                                >
                                    {{ formatDate(day.date) }}
                                </span>
                                <span class="text-xs text-muted-foreground">
                                    {{ day.dayName }}
                                </span>
                                <span
                                    class="rounded-full bg-primary/12 px-2.5 py-0.5 text-[11px] font-semibold text-primary tabular-nums"
                                >
                                    {{
                                        filteredDayEntries(episode.id, day)
                                            .length
                                    }}
                                    {{
                                        filteredDayEntries(episode.id, day)
                                            .length === 1
                                            ? 'registro'
                                            : 'registros'
                                    }}
                                </span>
                                <ChevronDown
                                    class="size-4 text-muted-foreground transition-transform duration-200"
                                    :class="{
                                        '-rotate-90': isDayCollapsed(
                                            episode.id,
                                            day.date,
                                        ),
                                    }"
                                />
                            </button>

                            <!-- Day Entries -->
                            <div
                                v-show="!isDayCollapsed(episode.id, day.date)"
                                class="space-y-3"
                            >
                                <div
                                    v-for="entry in filteredDayEntries(
                                        episode.id,
                                        day,
                                    )"
                                    :key="entry.id"
                                    class="overflow-hidden rounded-xl border bg-card shadow-2xs transition-shadow hover:shadow-xs"
                                    :class="entryBorderClass(entry.type)"
                                >
                                    <!-- Entry Header -->
                                    <div
                                        class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 bg-muted/25 px-4 py-2.5"
                                    >
                                        <div class="flex items-center gap-2.5">
                                            <span
                                                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/12 text-primary"
                                            >
                                                <FlaskConical
                                                    v-if="
                                                        entry.type ===
                                                        'laboratorio'
                                                    "
                                                    class="size-4"
                                                />
                                                <Radio
                                                    v-else-if="
                                                        entry.type ===
                                                        'imagenes'
                                                    "
                                                    class="size-4"
                                                />
                                                <Pill
                                                    v-else-if="
                                                        entry.type === 'receta'
                                                    "
                                                    class="size-4"
                                                />
                                                <FilePlus2
                                                    v-else-if="
                                                        entry.type === 'plan'
                                                    "
                                                    class="size-4"
                                                />
                                                <Stethoscope
                                                    v-else
                                                    class="size-4"
                                                />
                                            </span>
                                            <div>
                                                <p
                                                    class="text-xs font-semibold text-foreground"
                                                >
                                                    {{ entry.author }}
                                                </p>
                                                <p
                                                    class="text-[11px] text-muted-foreground"
                                                >
                                                    {{ entry.roleLabel }}
                                                </p>
                                            </div>
                                        </div>

                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <span
                                                class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold"
                                                :class="
                                                    entryBadgeClass(entry.type)
                                                "
                                            >
                                                {{ entry.typeLabel }}
                                            </span>
                                            <span
                                                class="text-[11px] font-medium text-muted-foreground tabular-nums"
                                            >
                                                {{ entry.date }} ·
                                                {{ entry.time }}
                                            </span>
                                            <button
                                                type="button"
                                                :aria-label="`Exportar ${entry.typeLabel} a PDF`"
                                                title="Exportar entrada a PDF"
                                                class="flex size-7 items-center justify-center rounded-md border border-border bg-card text-muted-foreground transition-colors hover:border-primary/50 hover:text-primary"
                                                @click="
                                                    handleExportEntry(entry)
                                                "
                                            >
                                                <FileDown class="size-3.5" />
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Entry Body -->
                                    <div class="space-y-3 p-4">
                                        <!-- Signos Vitales Grid -->
                                        <div
                                            v-if="entry.content.signosVitales"
                                            class="space-y-2"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <Activity
                                                    class="size-3.5 text-primary"
                                                />
                                                Signos Vitales
                                            </p>
                                            <div
                                                class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-6"
                                            >
                                                <div
                                                    v-if="
                                                        entry.content
                                                            .signosVitales.ta
                                                    "
                                                    class="rounded-lg border border-border bg-muted/20 px-2.5 py-2 text-center"
                                                >
                                                    <p
                                                        class="text-[10px] text-muted-foreground"
                                                    >
                                                        Tensión Arterial
                                                    </p>
                                                    <p
                                                        class="mt-0.5 text-xs font-bold text-foreground tabular-nums"
                                                    >
                                                        {{
                                                            entry.content
                                                                .signosVitales
                                                                .ta
                                                        }}
                                                    </p>
                                                </div>
                                                <div
                                                    v-if="
                                                        entry.content
                                                            .signosVitales.fc
                                                    "
                                                    class="rounded-lg border border-border bg-muted/20 px-2.5 py-2 text-center"
                                                >
                                                    <p
                                                        class="text-[10px] text-muted-foreground"
                                                    >
                                                        Frecuencia Cardíaca
                                                    </p>
                                                    <p
                                                        class="mt-0.5 text-xs font-bold text-foreground tabular-nums"
                                                    >
                                                        {{
                                                            entry.content
                                                                .signosVitales
                                                                .fc
                                                        }}
                                                    </p>
                                                </div>
                                                <div
                                                    v-if="
                                                        entry.content
                                                            .signosVitales.temp
                                                    "
                                                    class="rounded-lg border border-border bg-muted/20 px-2.5 py-2 text-center"
                                                >
                                                    <p
                                                        class="text-[10px] text-muted-foreground"
                                                    >
                                                        Temperatura
                                                    </p>
                                                    <p
                                                        class="mt-0.5 text-xs font-bold text-foreground tabular-nums"
                                                    >
                                                        {{
                                                            entry.content
                                                                .signosVitales
                                                                .temp
                                                        }}
                                                    </p>
                                                </div>
                                                <div
                                                    v-if="
                                                        entry.content
                                                            .signosVitales.spo2
                                                    "
                                                    class="rounded-lg border border-border bg-muted/20 px-2.5 py-2 text-center"
                                                >
                                                    <p
                                                        class="text-[10px] text-muted-foreground"
                                                    >
                                                        Saturación O2
                                                    </p>
                                                    <p
                                                        class="mt-0.5 text-xs font-bold text-foreground tabular-nums"
                                                    >
                                                        {{
                                                            entry.content
                                                                .signosVitales
                                                                .spo2
                                                        }}
                                                    </p>
                                                </div>
                                                <div
                                                    v-if="
                                                        entry.content
                                                            .signosVitales.peso
                                                    "
                                                    class="rounded-lg border border-border bg-muted/20 px-2.5 py-2 text-center"
                                                >
                                                    <p
                                                        class="text-[10px] text-muted-foreground"
                                                    >
                                                        Peso
                                                    </p>
                                                    <p
                                                        class="mt-0.5 text-xs font-bold text-foreground tabular-nums"
                                                    >
                                                        {{
                                                            entry.content
                                                                .signosVitales
                                                                .peso
                                                        }}
                                                    </p>
                                                </div>
                                                <div
                                                    v-if="
                                                        entry.content
                                                            .signosVitales.talla
                                                    "
                                                    class="rounded-lg border border-border bg-muted/20 px-2.5 py-2 text-center"
                                                >
                                                    <p
                                                        class="text-[10px] text-muted-foreground"
                                                    >
                                                        Talla
                                                    </p>
                                                    <p
                                                        class="mt-0.5 text-xs font-bold text-foreground tabular-nums"
                                                    >
                                                        {{
                                                            entry.content
                                                                .signosVitales
                                                                .talla
                                                        }}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Motivo de Consulta -->
                                        <div
                                            v-if="entry.content.motivoConsulta"
                                            class="space-y-1.5"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <Target
                                                    class="size-3.5 text-rose-500"
                                                />
                                                Motivo de Consulta
                                            </p>
                                            <div
                                                class="rounded-lg bg-muted/45 px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                <RichTextContent
                                                    :content="
                                                        entry.content
                                                            .motivoConsulta
                                                    "
                                                    compact
                                                />
                                            </div>
                                        </div>

                                        <!-- Antecedentes -->
                                        <div
                                            v-if="entry.content.antecedentes"
                                            class="space-y-1.5"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <ClipboardList
                                                    class="size-3.5 text-amber-500"
                                                />
                                                Antecedentes
                                            </p>
                                            <div
                                                class="rounded-lg bg-muted/45 px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                <RichTextContent
                                                    :content="
                                                        entry.content
                                                            .antecedentes
                                                    "
                                                    compact
                                                />
                                            </div>
                                        </div>

                                        <!-- Enfermedad Actual -->
                                        <div
                                            v-if="
                                                entry.content.enfermedadActual
                                            "
                                            class="space-y-1.5"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <Activity
                                                    class="size-3.5 text-orange-500"
                                                />
                                                Enfermedad Actual
                                            </p>
                                            <div
                                                class="rounded-lg bg-muted/45 px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                <RichTextContent
                                                    :content="
                                                        entry.content
                                                            .enfermedadActual
                                                    "
                                                    compact
                                                />
                                            </div>
                                        </div>

                                        <!-- Examen Físico -->
                                        <div
                                            v-if="entry.content.examenFisico"
                                            class="space-y-1.5"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <Search
                                                    class="size-3.5 text-sky-500"
                                                />
                                                Examen Físico
                                            </p>
                                            <div
                                                class="rounded-lg bg-muted/45 px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                <RichTextContent
                                                    :content="
                                                        entry.content
                                                            .examenFisico
                                                    "
                                                    compact
                                                />
                                            </div>
                                        </div>

                                        <!-- Problema de Ingreso -->
                                        <div
                                            v-if="entry.content.problemaIngreso"
                                            class="space-y-1.5"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <AlertTriangle
                                                    class="size-3.5 text-amber-500"
                                                />
                                                Problema de Ingreso
                                            </p>
                                            <p
                                                class="rounded-lg bg-muted/45 px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                {{
                                                    entry.content
                                                        .problemaIngreso
                                                }}
                                            </p>
                                        </div>

                                        <!-- Resumen -->
                                        <div
                                            v-if="entry.content.summary"
                                            class="space-y-1.5"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <FileText
                                                    class="size-3.5 text-primary"
                                                />
                                                Resumen
                                            </p>
                                            <div
                                                class="rounded-lg bg-muted/45 px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                <RichTextContent
                                                    :content="
                                                        entry.content.summary
                                                    "
                                                    compact
                                                />
                                            </div>
                                        </div>

                                        <!-- Nota de Evolución / Plan -->
                                        <div
                                            v-if="entry.content.text"
                                            class="space-y-1.5"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <FileText
                                                    class="size-3.5 text-primary"
                                                />
                                                {{
                                                    entry.type === 'plan'
                                                        ? 'Plan de Tratamiento'
                                                        : 'Nota de Evolución'
                                                }}
                                            </p>
                                            <div
                                                class="rounded-lg bg-muted/45 px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                <RichTextContent
                                                    :content="
                                                        entry.content.text
                                                    "
                                                    compact
                                                />
                                            </div>
                                        </div>

                                        <!-- Archivos Adjuntos -->
                                        <div
                                            v-if="
                                                entry.content.attachments &&
                                                entry.content.attachments
                                                    .length > 0
                                            "
                                            class="space-y-1.5"
                                        >
                                            <p
                                                class="flex items-center gap-1.5 text-xs font-bold text-foreground"
                                            >
                                                <Paperclip
                                                    class="size-3.5 text-muted-foreground"
                                                />
                                                Archivos Adjuntos
                                            </p>
                                            <div class="flex flex-wrap gap-2">
                                                <span
                                                    v-for="(
                                                        att, idx
                                                    ) in entry.content
                                                        .attachments"
                                                    :key="idx"
                                                    class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1.5 text-[11px] font-medium text-foreground shadow-2xs"
                                                >
                                                    <FileText
                                                        class="size-3.5 text-primary"
                                                    />
                                                    {{ att.name }}
                                                    <span
                                                        class="text-muted-foreground tabular-nums"
                                                    >
                                                        ({{ att.size }})
                                                    </span>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </article>
            </div>
        </div>

        <!-- New Entry Modal -->
        <NewEvolutionEntryDialog
            v-model:open="newEntryOpen"
            @created="handleNewEntryCreated"
        />

        <!-- Floating Confirmation Toast -->
        <div
            v-if="toast"
            role="status"
            aria-live="polite"
            class="fixed right-5 bottom-5 z-50 flex max-w-sm items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-lg"
        >
            <span
                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/15 text-primary"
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
