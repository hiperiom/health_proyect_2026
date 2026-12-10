<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    BookOpenText,
    Check,
    Cloud,
    Copy,
    Database,
    ExternalLink,
    FileSpreadsheet,
    Layers,
    Search,
    Server,
    Star,
    Terminal,
    Upload,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    Icd11ChapterItem,
    Icd11CodeItem,
    Icd11Filters,
    Icd11SearchResult,
    Icd11Status,
} from '@/types/icd11';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Catálogo CIE-11', href: '/icd11' },
        ],
    }),
});

const props = defineProps<{
    status: Icd11Status;
    chapters: Icd11ChapterItem[];
    results: Icd11SearchResult;
    selected: Icd11CodeItem | null;
    filters: Icd11Filters;
    canImport: boolean;
}>();

const search = ref(props.filters.search ?? '');
const chapter = ref(props.filters.chapter || 'all');
const frequentOnly = ref(Boolean(props.filters.frequent));
const selectedItem = ref<Icd11CodeItem | null>(
    props.selected ?? props.results.items[0] ?? null,
);

const copiedKey = ref<string | null>(null);
const importDialogOpen = ref(false);
const isSearching = ref(false);

const importForm = useForm<{ catalog_file: File | null }>({
    catalog_file: null,
});

const DOCKER_COMMAND = 'docker compose --profile icd11 up -d icd11-api';
const ARTISAN_COMMAND =
    'php artisan icd11:import storage/app/SimpleTabulation-ICD-11-MMS-es.txt';

let searchTimer: ReturnType<typeof setTimeout> | null = null;
let copyTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.results.items,
    (items) => {
        if (!selectedItem.value) {
            selectedItem.value = props.selected ?? items[0] ?? null;
            return;
        }

        const stillPresent = items.find(
            (i) => i.code === selectedItem.value?.code,
        );
        if (stillPresent) {
            selectedItem.value = stillPresent;
        } else {
            selectedItem.value = props.selected ?? items[0] ?? null;
        }
    },
);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        chapter.value !== 'all' ||
        frequentOnly.value,
);

const selectedChapterLabel = computed(() => {
    if (chapter.value === 'all') {
        return 'Todos los capítulos (01–26)';
    }

    const found = props.chapters.find((ch) => ch.code === chapter.value);

    return found
        ? `Cap. ${found.code} · ${found.title}`
        : `Capítulo ${chapter.value}`;
});

const activeSourceMeta = computed(() => {
    switch (props.status.active_source) {
        case 'docker':
            return {
                icon: Server,
                dotClass: 'bg-emerald-500',
                badgeClass:
                    'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
                hint: 'Contenedor oficial OMS local conectado (sin OAuth)',
            };
        case 'cloud':
            return {
                icon: Cloud,
                dotClass: 'bg-sky-500',
                badgeClass: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
                hint: 'API Cloud OMS OAuth2 con caché Redis activa',
            };
        default:
            return {
                icon: Database,
                dotClass: 'bg-primary',
                badgeClass: 'bg-primary/10 text-primary',
                hint: 'Catálogo PostgreSQL local (100% operativo offline)',
            };
    }
});

function executeSearch(): void {
    isSearching.value = true;

    const params: Record<string, string | number> = {};

    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }

    if (chapter.value !== 'all') {
        params.chapter = chapter.value;
    }

    if (frequentOnly.value) {
        params.frequent = 1;
    }

    router.get('/icd11', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isSearching.value = false;
        },
    });
}

watch(search, () => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    searchTimer = setTimeout(() => {
        executeSearch();
    }, 260);
});

function handleChapterChange(value: string): void {
    chapter.value = value;
    executeSearch();
}

function toggleFrequent(nextValue: boolean): void {
    if (frequentOnly.value === nextValue) {
        return;
    }
    frequentOnly.value = nextValue;
    executeSearch();
}

function selectChapterFromExplorer(chapterCode: string): void {
    chapter.value = chapter.value === chapterCode ? 'all' : chapterCode;
    executeSearch();
}

function clearFilters(): void {
    search.value = '';
    chapter.value = 'all';
    frequentOnly.value = false;
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    executeSearch();
}

async function copyText(text: string, key: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        copiedKey.value = key;
        if (copyTimer) {
            clearTimeout(copyTimer);
        }
        copyTimer = setTimeout(() => {
            copiedKey.value = null;
        }, 1800);
    } catch {
        // Clipboard permission unavailable
    }
}

function handleFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    importForm.catalog_file = input.files?.[0] ?? null;
    importForm.clearErrors('catalog_file');
}

function submitImport(): void {
    if (!importForm.catalog_file) {
        return;
    }

    importForm.post('/icd11/import', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            importForm.reset();
            importDialogOpen.value = false;
        },
    });
}

function formatSourceOrigin(source: string): string {
    switch (source) {
        case 'docker':
            return 'OMS Docker Local';
        case 'cloud':
            return 'OMS API Cloud';
        case 'who_tsv':
            return 'Importación oficial OMS (TSV/CSV)';
        case 'curated':
            return 'Catálogo clínico curado OMS (ES)';
        default:
            return 'Catálogo Local';
    }
}

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    if (copyTimer) {
        clearTimeout(copyTimer);
    }
});
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 px-4 py-6 sm:px-6">
        <Head title="Catálogo CIE-11" />

        <!-- Encabezado principal -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
        >
            <Heading
                variant="page"
                title="Catálogo CIE-11"
                description="Buscador híbrido de la Clasificación Internacional de Enfermedades 11.ª Revisión (OMS · MMS en español) conectado a Historias Médicas."
            />

            <div class="flex flex-wrap items-center gap-2">
                <span
                    class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-medium whitespace-nowrap text-foreground"
                >
                    <span
                        class="size-2 rounded-full"
                        :class="activeSourceMeta.dotClass"
                    />
                    {{ status.active_source_label }}
                    <span class="text-muted-foreground tabular-nums">
                        · {{ status.release }}
                    </span>
                </span>

                <Button
                    type="button"
                    variant="outline"
                    class="bg-card"
                    @click="importDialogOpen = true"
                >
                    <Upload class="size-4" />
                    Motor OMS e Importación
                </Button>
            </div>
        </div>

        <!-- Franja de telemetría unificada -->
        <section
            aria-label="Resumen del catálogo CIE-11"
            class="app-surface-card grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4"
        >
            <div
                class="border-b border-border p-4 sm:border-r xl:border-b-0"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-muted-foreground">
                        Motor activo
                    </span>
                    <component
                        :is="activeSourceMeta.icon"
                        class="size-4 text-primary"
                    />
                </div>
                <p
                    class="mt-2 truncate text-lg font-semibold tracking-tight text-foreground"
                >
                    {{ status.active_source_label }}
                </p>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Modo <span class="font-mono">{{ status.driver }}</span> ·
                    {{ status.language.toUpperCase() }}
                </p>
            </div>

            <div
                class="border-b border-border p-4 xl:border-r xl:border-b-0"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-muted-foreground">
                        Códigos locales indexados
                    </span>
                    <Database class="size-4 text-primary" />
                </div>
                <p
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                >
                    {{ status.local_count.toLocaleString('es-VE') }}
                </p>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Disponibles sin conexión a Internet
                </p>
            </div>

            <div
                class="border-b border-border p-4 sm:border-r sm:border-b-0"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-muted-foreground">
                        Diagnósticos frecuentes
                    </span>
                    <Star class="size-4 text-amber-600 dark:text-amber-400" />
                </div>
                <p
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                >
                    {{ status.frequent_count }}
                </p>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Priorizados en autocompletado HCE
                </p>
            </div>

            <div class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-muted-foreground">
                        Capítulos oficiales OMS
                    </span>
                    <Layers class="size-4 text-primary" />
                </div>
                <p
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                >
                    {{ chapters.length }}
                </p>
                <p class="mt-0.5 text-xs text-muted-foreground tabular-nums">
                    Edición MMS {{ status.release }}
                </p>
            </div>
        </section>

        <!-- Espacio de trabajo dividido 8 / 4 -->
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">
            <!-- Columna principal: Buscador + resultados -->
            <section
                class="app-surface-card flex flex-col overflow-hidden xl:col-span-8"
            >
                <!-- Barra de búsqueda y filtros -->
                <div class="space-y-3 border-b border-border p-4">
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
                        <div class="relative md:col-span-6">
                            <Label for="icd11_search" class="sr-only">
                                Buscar código o diagnóstico CIE-11
                            </Label>
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                id="icd11_search"
                                v-model="search"
                                name="search"
                                type="search"
                                placeholder="Buscar por código (BA00, 5A11, CA40) o término clínico..."
                                class="pl-9"
                            />
                        </div>

                        <div class="md:col-span-4">
                            <Label for="icd11_chapter" class="sr-only">
                                Filtrar por capítulo OMS
                            </Label>
                            <Select
                                :model-value="chapter"
                                name="chapter"
                                @update:model-value="
                                    handleChapterChange(String($event))
                                "
                            >
                                <SelectTrigger id="icd11_chapter" class="w-full">
                                    <SelectValue
                                        placeholder="Todos los capítulos"
                                    >
                                        {{ selectedChapterLabel }}
                                    </SelectValue>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los capítulos (01–26)
                                    </SelectItem>
                                    <SelectItem
                                        v-for="ch in chapters"
                                        :key="ch.code"
                                        :value="ch.code"
                                    >
                                        Cap. {{ ch.code }} · {{ ch.title }} ({{
                                            ch.local_count
                                        }})
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div
                            class="grid grid-cols-2 rounded-lg border border-border bg-muted/40 p-0.5 md:col-span-2"
                        >
                            <button
                                type="button"
                                class="rounded-md px-2 py-1.5 text-xs font-medium transition-colors"
                                :class="
                                    !frequentOnly
                                        ? 'bg-card text-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="toggleFrequent(false)"
                            >
                                Todos
                            </button>
                            <button
                                type="button"
                                class="rounded-md px-2 py-1.5 text-xs font-medium transition-colors"
                                :class="
                                    frequentOnly
                                        ? 'bg-card text-primary shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="toggleFrequent(true)"
                            >
                                Frecuentes
                            </button>
                        </div>
                    </div>

                    <!-- Aviso de fallback automático si el motor remoto no respondió -->
                    <div
                        v-if="results.fallback_used"
                        class="flex items-start gap-2 rounded-lg bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-300"
                    >
                        <AlertCircle class="mt-0.5 size-3.5 shrink-0" />
                        <span>
                            El motor remoto OMS no respondió a tiempo; se
                            mostraron resultados automáticamente desde el
                            <strong>Catálogo Local PostgreSQL</strong>.
                        </span>
                    </div>
                </div>

                <!-- Sub-barra de conteo y origen -->
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-2 text-xs text-muted-foreground"
                >
                    <div class="flex items-center gap-2 tabular-nums">
                        <span>
                            Mostrando
                            <strong class="font-medium text-foreground">
                                {{ results.items.length }}
                            </strong>
                            de
                            <strong class="font-medium text-foreground">
                                {{ results.total }}
                            </strong>
                            diagnósticos
                        </span>
                        <span v-if="isSearching" class="text-primary">
                            · Actualizando...
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <span
                            class="rounded px-2 py-0.5 text-[11px] font-medium whitespace-nowrap"
                            :class="activeSourceMeta.badgeClass"
                        >
                            Fuente: {{ results.source_label }}
                        </span>
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                            @click="clearFilters"
                        >
                            <X class="size-3" />
                            Limpiar
                        </button>
                    </div>
                </div>

                <!-- Listado de resultados -->
                <div
                    v-if="results.items.length > 0"
                    class="divide-y divide-border"
                >
                    <div
                        v-for="item in results.items"
                        :key="item.code"
                        role="button"
                        tabindex="0"
                        class="group flex items-start justify-between gap-3 px-4 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:ring-primary/50 focus-visible:outline-none"
                        :class="
                            selectedItem?.code === item.code
                                ? 'bg-primary/5'
                                : 'hover:bg-muted/40'
                        "
                        @click="selectedItem = item"
                        @keydown.enter.prevent="selectedItem = item"
                        @keydown.space.prevent="selectedItem = item"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <span
                                class="mt-0.5 inline-flex shrink-0 items-center rounded-md px-2 py-0.5 font-mono text-xs font-semibold whitespace-nowrap tabular-nums"
                                :class="
                                    selectedItem?.code === item.code
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-primary/10 text-primary'
                                "
                            >
                                {{ item.code }}
                            </span>

                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p
                                        class="text-sm font-medium text-foreground"
                                    >
                                        {{ item.title }}
                                    </p>
                                    <span
                                        v-if="item.is_frequent"
                                        class="inline-flex items-center gap-1 rounded bg-amber-500/10 px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap text-amber-700 dark:text-amber-300"
                                    >
                                        <Star class="size-2.5" />
                                        Frecuente
                                    </span>
                                </div>
                                <p
                                    class="mt-0.5 truncate text-xs text-muted-foreground"
                                >
                                    Cap. {{ item.chapter_code }} ·
                                    {{ item.chapter_title }}
                                </p>
                            </div>
                        </div>

                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-8 shrink-0 px-2 text-xs text-muted-foreground hover:text-foreground"
                            :aria-label="`Copiar código ${item.code}`"
                            @click.stop="
                                copyText(
                                    `${item.code} - ${item.title}`,
                                    item.code,
                                )
                            "
                        >
                            <Check
                                v-if="copiedKey === item.code"
                                class="size-3.5 text-emerald-600 dark:text-emerald-400"
                            />
                            <Copy v-else class="size-3.5" />
                            <span class="hidden sm:inline">
                                {{
                                    copiedKey === item.code
                                        ? 'Copiado'
                                        : 'Copiar'
                                }}
                            </span>
                        </Button>
                    </div>
                </div>

                <!-- Estado vacío -->
                <div
                    v-else
                    class="flex flex-col items-center justify-center gap-3 px-6 py-12 text-center"
                >
                    <BookOpenText class="size-8 text-muted-foreground/60" />
                    <div class="space-y-1">
                        <p class="text-sm font-medium text-foreground">
                            No se encontraron diagnósticos CIE-11
                        </p>
                        <p class="max-w-md text-xs text-muted-foreground">
                            Intenta con otro código o término clínico, o importa
                            el archivo oficial TSV completo de la OMS para
                            ampliar el catálogo local a más de 17.000 códigos.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            v-if="hasActiveFilters"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="clearFilters"
                        >
                            Limpiar filtros
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            @click="importDialogOpen = true"
                        >
                            <Upload class="size-3.5" />
                            Importar catálogo oficial
                        </Button>
                    </div>
                </div>
            </section>

            <!-- Columna lateral: Ficha clínica + explorador de 26 capítulos -->
            <div class="space-y-6 xl:col-span-4">
                <!-- Ficha de detalle clínico -->
                <section class="app-surface-card overflow-hidden">
                    <div class="border-b border-border px-4 py-3">
                        <h2
                            class="text-sm font-semibold tracking-tight text-foreground"
                        >
                            Ficha Clínica CIE-11
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Detalle del diagnóstico seleccionado
                        </p>
                    </div>

                    <div v-if="selectedItem" class="space-y-4 p-4">
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <span
                                    class="inline-flex items-center rounded-md bg-primary/10 px-2.5 py-1 font-mono text-sm font-semibold whitespace-nowrap text-primary tabular-nums"
                                >
                                    {{ selectedItem.code }}
                                </span>
                                <span
                                    class="rounded bg-muted px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        selectedItem.is_leaf
                                            ? 'Código codificable'
                                            : 'Categoría padre'
                                    }}
                                </span>
                            </div>

                            <h3
                                class="pt-1 text-base leading-snug font-semibold text-foreground"
                            >
                                {{ selectedItem.title }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                Capítulo {{ selectedItem.chapter_code }} ·
                                {{ selectedItem.chapter_title }}
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="flex-1"
                                @click="
                                    copyText(selectedItem.code, 'detail-code')
                                "
                            >
                                <Check
                                    v-if="copiedKey === 'detail-code'"
                                    class="size-3.5 text-emerald-600"
                                />
                                <Copy v-else class="size-3.5" />
                                {{
                                    copiedKey === 'detail-code'
                                        ? 'Código copiado'
                                        : 'Copiar código'
                                }}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                class="flex-1"
                                @click="
                                    copyText(
                                        `${selectedItem.code} - ${selectedItem.title}`,
                                        'detail-full',
                                    )
                                "
                            >
                                <Check
                                    v-if="copiedKey === 'detail-full'"
                                    class="size-3.5"
                                />
                                <Copy v-else class="size-3.5" />
                                {{
                                    copiedKey === 'detail-full'
                                        ? 'Copiado'
                                        : 'Copiar diagnóstico'
                                }}
                            </Button>
                        </div>

                        <div
                            v-if="selectedItem.definition"
                            class="space-y-1 rounded-lg bg-muted/35 p-3"
                        >
                            <p
                                class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                Definición clínica
                            </p>
                            <p
                                class="text-xs leading-relaxed text-foreground/90"
                            >
                                {{ selectedItem.definition }}
                            </p>
                        </div>

                        <div
                            v-if="selectedItem.inclusions.length > 0"
                            class="space-y-1.5"
                        >
                            <p
                                class="text-[11px] font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-300"
                            >
                                Incluye
                            </p>
                            <ul class="space-y-1 text-xs text-foreground/90">
                                <li
                                    v-for="inc in selectedItem.inclusions"
                                    :key="inc"
                                    class="flex items-start gap-2"
                                >
                                    <span
                                        class="mt-1.5 size-1.5 shrink-0 rounded-full bg-emerald-500"
                                    />
                                    <span>{{ inc }}</span>
                                </li>
                            </ul>
                        </div>

                        <div
                            v-if="selectedItem.exclusions.length > 0"
                            class="space-y-1.5"
                        >
                            <p
                                class="text-[11px] font-semibold tracking-wide text-amber-700 uppercase dark:text-amber-300"
                            >
                                Excluye
                            </p>
                            <ul class="space-y-1 text-xs text-foreground/90">
                                <li
                                    v-for="exc in selectedItem.exclusions"
                                    :key="exc"
                                    class="flex items-start gap-2"
                                >
                                    <span
                                        class="mt-1.5 size-1.5 shrink-0 rounded-full bg-amber-500"
                                    />
                                    <span>{{ exc }}</span>
                                </li>
                            </ul>
                        </div>

                        <div
                            class="flex items-center justify-between gap-2 border-t border-border pt-3 text-[11px] text-muted-foreground"
                        >
                            <span>
                                {{ formatSourceOrigin(selectedItem.source) }}
                            </span>
                            <a
                                v-if="selectedItem.linearization_uri"
                                :href="selectedItem.linearization_uri"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                            >
                                Ver en OMS
                                <ExternalLink class="size-3" />
                            </a>
                        </div>
                    </div>

                    <div
                        v-else
                        class="px-4 py-8 text-center text-xs text-muted-foreground"
                    >
                        Selecciona un diagnóstico del listado para ver su ficha
                        clínica y definiciones.
                    </div>
                </section>

                <!-- Explorador de 26 capítulos OMS -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-4 py-3"
                    >
                        <div>
                            <h2
                                class="text-sm font-semibold tracking-tight text-foreground"
                            >
                                Capítulos OMS (01–26)
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Haz clic para filtrar por capítulo
                            </p>
                        </div>
                        <button
                            v-if="chapter !== 'all'"
                            type="button"
                            class="text-xs font-medium text-primary hover:underline"
                            @click="handleChapterChange('all')"
                        >
                            Ver todos
                        </button>
                    </div>

                    <div
                        class="max-h-[380px] divide-y divide-border overflow-y-auto"
                    >
                        <button
                            v-for="ch in chapters"
                            :key="ch.code"
                            type="button"
                            class="flex w-full items-center justify-between gap-2.5 px-4 py-2.5 text-left text-xs transition-colors"
                            :class="
                                chapter === ch.code
                                    ? 'bg-primary/10 font-medium text-primary'
                                    : 'text-foreground hover:bg-muted/40'
                            "
                            @click="selectChapterFromExplorer(ch.code)"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    class="inline-flex size-6 shrink-0 items-center justify-center rounded font-mono text-[11px] font-semibold tabular-nums"
                                    :class="
                                        chapter === ch.code
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    {{ ch.code }}
                                </span>
                                <span class="truncate">{{ ch.title }}</span>
                            </div>
                            <span
                                class="shrink-0 rounded bg-muted px-1.5 py-0.5 text-[11px] text-muted-foreground tabular-nums"
                            >
                                {{ ch.local_count }}
                            </span>
                        </button>
                    </div>
                </section>
            </div>
        </div>

        <!-- Diálogo de Motor OMS e Importación Oficial -->
        <Dialog v-model:open="importDialogOpen">
            <DialogContent class="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle class="text-base font-semibold text-foreground">
                        Motor Híbrido OMS CIE-11 e Importación
                    </DialogTitle>
                    <DialogDescription class="text-xs text-muted-foreground">
                        MedicalApp soporta 3 modos de operación: contenedor
                        Docker oficial de la OMS, API Cloud OAuth2 y catálogo
                        local en PostgreSQL.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4 py-1">
                    <!-- Diagnóstico del motor -->
                    <div
                        class="grid grid-cols-1 gap-2 rounded-lg bg-muted/40 p-3 text-xs sm:grid-cols-3"
                    >
                        <div>
                            <p class="text-[11px] text-muted-foreground">
                                OMS Docker Local
                            </p>
                            <p
                                class="mt-0.5 font-medium"
                                :class="
                                    status.docker_reachable
                                        ? 'text-emerald-700 dark:text-emerald-300'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{
                                    status.docker_reachable
                                        ? 'En línea'
                                        : 'Apagado (perfil icd11)'
                                }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] text-muted-foreground">
                                OMS API Cloud
                            </p>
                            <p
                                class="mt-0.5 font-medium"
                                :class="
                                    status.cloud_configured
                                        ? 'text-sky-700 dark:text-sky-300'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{
                                    status.cloud_configured
                                        ? 'Credenciales listas'
                                        : 'Sin credenciales'
                                }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] text-muted-foreground">
                                PostgreSQL Local
                            </p>
                            <p
                                class="mt-0.5 font-medium text-primary tabular-nums"
                            >
                                {{ status.local_count }} códigos activos
                            </p>
                        </div>
                    </div>

                    <!-- Formulario de importación oficial TSV/CSV -->
                    <form
                        v-if="canImport"
                        id="icd11-import-form"
                        class="space-y-2.5 rounded-lg bg-muted/25 p-3.5"
                        @submit.prevent="submitImport"
                    >
                        <div class="flex items-center gap-2">
                            <FileSpreadsheet class="size-4 text-primary" />
                            <Label
                                for="icd11_catalog_file"
                                class="text-xs font-semibold text-foreground"
                            >
                                Importar archivo oficial OMS MMS (.tsv / .csv)
                            </Label>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Acepta la tabulación oficial
                            <span class="font-mono">
                                SimpleTabulation-ICD-11-MMS-es.txt
                            </span>
                            de la OMS (columnas
                            <span class="font-mono">Code</span>,
                            <span class="font-mono">Title</span>,
                            <span class="font-mono">ChapterNo</span>).
                        </p>
                        <input
                            id="icd11_catalog_file"
                            name="catalog_file"
                            type="file"
                            accept=".tsv,.csv,.txt"
                            class="block w-full cursor-pointer rounded-md border border-border bg-card px-3 py-2 text-xs text-foreground file:mr-3 file:rounded file:border-0 file:bg-primary/10 file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-primary"
                            @change="handleFileChange"
                        />
                        <InputError :message="importForm.errors.catalog_file" />
                    </form>

                    <!-- Comandos de despliegue oficial OMS -->
                    <div class="space-y-2.5 text-xs">
                        <p
                            class="flex items-center gap-1.5 font-semibold text-foreground"
                        >
                            <Terminal class="size-3.5 text-primary" />
                            Opciones de despliegue oficial (100% catálogo OMS)
                        </p>

                        <div class="space-y-1.5">
                            <p class="text-[11px] text-muted-foreground">
                                1. Encender contenedor oficial OMS en Docker
                                (sin claves OAuth):
                            </p>
                            <div
                                class="flex items-center justify-between gap-2 rounded-lg bg-muted/50 px-3 py-2 font-mono text-[11px] text-foreground"
                            >
                                <span class="truncate">
                                    {{ DOCKER_COMMAND }}
                                </span>
                                <button
                                    type="button"
                                    class="shrink-0 text-primary hover:underline"
                                    @click="copyText(DOCKER_COMMAND, 'cmd-doc')"
                                >
                                    {{
                                        copiedKey === 'cmd-doc'
                                            ? 'Copiado'
                                            : 'Copiar'
                                    }}
                                </button>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <p class="text-[11px] text-muted-foreground">
                                2. Importar catálogo completo por consola
                                Artisan:
                            </p>
                            <div
                                class="flex items-center justify-between gap-2 rounded-lg bg-muted/50 px-3 py-2 font-mono text-[11px] text-foreground"
                            >
                                <span class="truncate">
                                    {{ ARTISAN_COMMAND }}
                                </span>
                                <button
                                    type="button"
                                    class="shrink-0 text-primary hover:underline"
                                    @click="
                                        copyText(ARTISAN_COMMAND, 'cmd-art')
                                    "
                                >
                                    {{
                                        copiedKey === 'cmd-art'
                                            ? 'Copiado'
                                            : 'Copiar'
                                    }}
                                </button>
                            </div>
                        </div>

                        <a
                            href="https://icd.who.int/icdapi"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                        >
                            Portal oficial OMS ICD-API y descargas MMS
                            <ExternalLink class="size-3" />
                        </a>
                    </div>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cerrar</Button>
                    </DialogClose>
                    <Button
                        v-if="canImport"
                        type="submit"
                        form="icd11-import-form"
                        :disabled="
                            importForm.processing || !importForm.catalog_file
                        "
                    >
                        {{
                            importForm.processing
                                ? 'Importando...'
                                : 'Importar archivo'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
