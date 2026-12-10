<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Check,
    ChevronDown,
    Filter,
    RotateCcw,
    Search,
    SlidersHorizontal,
    Sparkles,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import GlobalSearchModal from '@/components/general_search/GlobalSearchModal.vue';
import SearchResultCard from '@/components/general_search/SearchResultCard.vue';
import { Badge } from '@/components/ui/badge';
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
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    GENERAL_SEARCH_AREAS,
    GENERAL_SEARCH_CATEGORIES,
    GENERAL_SEARCH_RECORDS,
    GENERAL_SEARCH_STATUSES,
} from '@/data/generalSearchMock';
import { dashboard } from '@/routes';
import { index as generalSearchIndexRoute } from '@/routes/general-search';
import type {
    GeneralSearchAdvancedFilters,
    GeneralSearchCategory,
    GeneralSearchMode,
    GeneralSearchRecord,
} from '@/types/general_search';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Buscador General',
                href: generalSearchIndexRoute().url,
            },
        ],
    }),
});

const records = ref<GeneralSearchRecord[]>(GENERAL_SEARCH_RECORDS);
const searchMode = ref<GeneralSearchMode>('simple');
const simpleQuery = ref('');
const simpleCategory = ref<GeneralSearchCategory>('all');
const sortBy = ref<'recent' | 'name' | 'area'>('recent');

const QUICK_SUGGESTIONS = ['Goncalves', 'Hemograma', 'UCI', 'Cardiología'];

const advanced = reactive<GeneralSearchAdvancedFilters>({
    name: '',
    document: '',
    category: 'all',
    area: 'all',
    gender: 'all',
    status: 'all',
    dateFrom: '',
    dateTo: '',
});

const globalModalOpen = ref(false);
const detailRecord = ref<GeneralSearchRecord | null>(null);
const detailDialogOpen = computed({
    get: () => detailRecord.value !== null,
    set: (value: boolean) => {
        if (!value) {
            detailRecord.value = null;
        }
    },
});

const toastTitle = ref('');
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

function showToast(title: string, message: string): void {
    toastTitle.value = title;
    toastMessage.value = message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3200);
}

function handleGlobalShortcut(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        globalModalOpen.value = true;
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleGlobalShortcut);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleGlobalShortcut);
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

const activeAdvancedCount = computed(() => {
    let count = 0;
    if (advanced.name.trim()) count++;
    if (advanced.document.trim()) count++;
    if (advanced.category !== 'all') count++;
    if (advanced.area !== 'all') count++;
    if (advanced.gender !== 'all') count++;
    if (advanced.status !== 'all') count++;
    if (advanced.dateFrom) count++;
    if (advanced.dateTo) count++;
    return count;
});

const categoryCounts = computed<Record<GeneralSearchCategory, number>>(() => {
    const counts: Record<GeneralSearchCategory, number> = {
        all: records.value.length,
        patient: 0,
        exam: 0,
        doctor: 0,
        appointment: 0,
    };

    for (const record of records.value) {
        counts[record.category] += 1;
    }

    return counts;
});

const filteredRecords = computed<GeneralSearchRecord[]>(() => {
    let list: GeneralSearchRecord[];

    if (searchMode.value === 'simple') {
        const q = simpleQuery.value.trim().toLowerCase();
        list = records.value.filter((record) => {
            if (
                simpleCategory.value !== 'all' &&
                record.category !== simpleCategory.value
            ) {
                return false;
            }
            if (!q) {
                return true;
            }
            return (
                record.title.toLowerCase().includes(q) ||
                record.subtitle.toLowerCase().includes(q) ||
                record.document.toLowerCase().includes(q) ||
                record.area.toLowerCase().includes(q) ||
                record.metaValue.toLowerCase().includes(q) ||
                record.details.toLowerCase().includes(q)
            );
        });
    } else {
        const nameQ = advanced.name.trim().toLowerCase();
        const docQ = advanced.document.trim().toLowerCase();

        list = records.value.filter((record) => {
            if (
                nameQ &&
                !record.title.toLowerCase().includes(nameQ) &&
                !record.subtitle.toLowerCase().includes(nameQ)
            ) {
                return false;
            }
            if (docQ && !record.document.toLowerCase().includes(docQ)) {
                return false;
            }
            if (
                advanced.category !== 'all' &&
                record.category !== advanced.category
            ) {
                return false;
            }
            if (advanced.area !== 'all' && record.area !== advanced.area) {
                return false;
            }
            if (
                advanced.gender !== 'all' &&
                record.gender !== advanced.gender
            ) {
                return false;
            }
            if (
                advanced.status !== 'all' &&
                record.status !== advanced.status
            ) {
                return false;
            }
            if (advanced.dateFrom && record.date < advanced.dateFrom) {
                return false;
            }
            if (advanced.dateTo && record.date > advanced.dateTo) {
                return false;
            }
            return true;
        });
    }

    const sorted = [...list];
    if (sortBy.value === 'name') {
        sorted.sort((a, b) => a.title.localeCompare(b.title, 'es'));
    } else if (sortBy.value === 'area') {
        sorted.sort((a, b) => a.area.localeCompare(b.area, 'es'));
    } else {
        sorted.sort((a, b) => b.date.localeCompare(a.date));
    }

    return sorted;
});

function executeSimpleSearch(): void {
    showToast(
        'Búsqueda Simple',
        `Se encontraron ${filteredRecords.value.length} coincidencia(s).`,
    );
}

function executeAdvancedSearch(): void {
    showToast(
        'Búsqueda Avanzada Aplicada',
        `${filteredRecords.value.length} resultado(s) con ${activeAdvancedCount.value} filtro(s) activo(s).`,
    );
}

function resetAllFilters(): void {
    simpleQuery.value = '';
    simpleCategory.value = 'all';
    advanced.name = '';
    advanced.document = '';
    advanced.category = 'all';
    advanced.area = 'all';
    advanced.gender = 'all';
    advanced.status = 'all';
    advanced.dateFrom = '';
    advanced.dateTo = '';
    showToast('Filtros restablecidos', 'Se muestran todos los registros disponibles.');
}

function applyModalSearch(payload: { query: string; area: string }): void {
    if (payload.area !== 'all') {
        searchMode.value = 'advanced';
        advanced.name = payload.query;
        advanced.area = payload.area;
        executeAdvancedSearch();
    } else {
        searchMode.value = 'simple';
        simpleQuery.value = payload.query;
        executeSimpleSearch();
    }
}

function filterOnlyActive(): void {
    searchMode.value = 'advanced';
    advanced.status = 'Activo';
    showToast('Filtro rápido', 'Mostrando únicamente registros en estado Activo.');
}
</script>

<template>
    <div class="crud-page">
        <Head title="Buscador General" />

        <!-- Cabecera -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="page"
                title="Buscador General"
                description="Búsqueda simple y avanzada de pacientes, exámenes, doctores, citas y áreas clínicas."
            />

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    class="gap-2"
                    @click="globalModalOpen = true"
                >
                    <Search class="h-4 w-4" />
                    <span>Búsqueda Global</span>
                    <kbd
                        class="hidden rounded bg-primary-foreground/20 px-1.5 py-0.5 font-mono text-[10px] sm:inline-block"
                    >
                        Ctrl+K
                    </kbd>
                </Button>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button type="button" variant="outline" class="gap-1.5">
                            Opciones
                            <ChevronDown class="h-4 w-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-52">
                        <DropdownMenuItem @click="filterOnlyActive">
                            <Sparkles class="mr-2 h-4 w-4 text-primary" />
                            Solo registros activos
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            @click="
                                searchMode =
                                    searchMode === 'simple'
                                        ? 'advanced'
                                        : 'simple'
                            "
                        >
                            <SlidersHorizontal
                                class="mr-2 h-4 w-4 text-primary"
                            />
                            Cambiar a
                            {{
                                searchMode === 'simple'
                                    ? 'Búsqueda Avanzada'
                                    : 'Búsqueda Simple'
                            }}
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            class="text-destructive focus:text-destructive"
                            @click="resetAllFilters"
                        >
                            <RotateCcw class="mr-2 h-4 w-4" />
                            Limpiar todos los filtros
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <!-- Panel Principal con Pestañas Simple / Avanzada -->
        <section
            class="overflow-hidden rounded-2xl border border-border bg-card shadow-xs"
        >
            <!-- Tabs Header (Estilo Medical UI) -->
            <div
                role="tablist"
                aria-label="Modo de búsqueda"
                class="flex items-center justify-between border-b border-border px-5"
            >
                <div class="flex items-center">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="searchMode === 'simple'"
                        class="inline-flex items-center gap-2 border-b-2 px-5 py-3.5 text-sm font-semibold transition-colors"
                        :class="
                            searchMode === 'simple'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                        "
                        @click="searchMode = 'simple'"
                    >
                        <Search class="h-4 w-4" />
                        Simple
                    </button>

                    <button
                        type="button"
                        role="tab"
                        :aria-selected="searchMode === 'advanced'"
                        class="inline-flex items-center gap-2 border-b-2 px-5 py-3.5 text-sm font-semibold transition-colors"
                        :class="
                            searchMode === 'advanced'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                        "
                        @click="searchMode = 'advanced'"
                    >
                        <SlidersHorizontal class="h-4 w-4" />
                        Avanzada
                        <Badge
                            v-if="activeAdvancedCount > 0"
                            variant="secondary"
                            class="bg-primary/15 px-1.5 py-0 text-[10px] font-bold text-primary"
                        >
                            {{ activeAdvancedCount }}
                        </Badge>
                    </button>
                </div>

                <Button
                    v-if="
                        simpleQuery ||
                        simpleCategory !== 'all' ||
                        activeAdvancedCount > 0
                    "
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="gap-1.5 text-xs text-muted-foreground hover:text-foreground"
                    @click="resetAllFilters"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                    Limpiar
                </Button>
            </div>

            <!-- PESTAÑA 1: BÚSQUEDA SIMPLE -->
            <div v-if="searchMode === 'simple'" class="space-y-4 p-5 sm:p-6">
                <form
                    class="flex flex-col gap-3 sm:flex-row"
                    @submit.prevent="executeSimpleSearch"
                >
                    <div class="relative flex-1">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <input
                            v-model="simpleQuery"
                            type="text"
                            placeholder="Buscar paciente, cédula, doctor, examen o ubicación (Ej. Carlos Pérez, V-1.761.308)..."
                            aria-label="Término de búsqueda simple"
                            class="h-11 w-full rounded-xl border-2 border-border bg-muted/35 pr-9 pl-10 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        />
                        <button
                            v-if="simpleQuery"
                            type="button"
                            class="absolute top-1/2 right-3 -translate-y-1/2 rounded p-0.5 text-muted-foreground hover:text-foreground"
                            aria-label="Limpiar búsqueda"
                            @click="simpleQuery = ''"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <Button type="submit" class="h-11 gap-2 px-6">
                        <Search class="h-4 w-4" />
                        Buscar Paciente
                    </Button>
                </form>

                <!-- Categorías rápidas + Sugerencias -->
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            v-for="cat in GENERAL_SEARCH_CATEGORIES"
                            :key="cat.key"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition-colors"
                            :class="
                                simpleCategory === cat.key
                                    ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                                    : 'border-border bg-muted/30 text-muted-foreground hover:border-primary/40 hover:text-foreground'
                            "
                            @click="simpleCategory = cat.key"
                        >
                            <span>{{ cat.label }}</span>
                            <span
                                class="rounded-full px-1.5 py-0.2 text-[10px] tabular-nums"
                                :class="
                                    simpleCategory === cat.key
                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                        : 'bg-background text-muted-foreground'
                                "
                            >
                                {{ categoryCounts[cat.key] }}
                            </span>
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 text-xs">
                        <span class="text-muted-foreground">Sugerencias:</span>
                        <button
                            v-for="suggestion in QUICK_SUGGESTIONS"
                            :key="suggestion"
                            type="button"
                            class="rounded-md bg-muted/60 px-2 py-0.5 text-[11px] font-medium text-muted-foreground transition-colors hover:bg-primary/12 hover:text-primary"
                            @click="simpleQuery = suggestion"
                        >
                            {{ suggestion }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- PESTAÑA 2: BÚSQUEDA AVANZADA -->
            <form
                v-else
                class="space-y-5 p-5 sm:p-6"
                @submit.prevent="executeAdvancedSearch"
            >
                <div
                    class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div class="space-y-1.5">
                        <label
                            for="adv-name"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Nombre del paciente / título
                        </label>
                        <input
                            id="adv-name"
                            v-model="advanced.name"
                            type="text"
                            placeholder="Ej. Carlos Pérez"
                            class="h-10 w-full rounded-xl border-2 border-border bg-muted/35 px-3.5 text-xs font-medium text-foreground placeholder:text-muted-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="adv-doc"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Documento / Cédula
                        </label>
                        <input
                            id="adv-doc"
                            v-model="advanced.document"
                            type="text"
                            placeholder="Ej. V-1.761.308"
                            class="h-10 w-full rounded-xl border-2 border-border bg-muted/35 px-3.5 text-xs font-medium text-foreground placeholder:text-muted-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="adv-category"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Tipo de registro
                        </label>
                        <select
                            id="adv-category"
                            v-model="advanced.category"
                            class="h-10 w-full rounded-xl border-2 border-border bg-muted/35 px-3 text-xs font-medium text-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        >
                            <option
                                v-for="cat in GENERAL_SEARCH_CATEGORIES"
                                :key="cat.key"
                                :value="cat.key"
                            >
                                {{ cat.label }}
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="adv-area"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Área / Servicio
                        </label>
                        <select
                            id="adv-area"
                            v-model="advanced.area"
                            class="h-10 w-full rounded-xl border-2 border-border bg-muted/35 px-3 text-xs font-medium text-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        >
                            <option value="all">Todas las áreas</option>
                            <option
                                v-for="area in GENERAL_SEARCH_AREAS"
                                :key="area"
                                :value="area"
                            >
                                {{ area }}
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="adv-gender"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Género
                        </label>
                        <select
                            id="adv-gender"
                            v-model="advanced.gender"
                            class="h-10 w-full rounded-xl border-2 border-border bg-muted/35 px-3 text-xs font-medium text-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        >
                            <option value="all">Todos</option>
                            <option value="Masculino">Masculino</option>
                            <option value="Femenino">Femenino</option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="adv-status"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Estado
                        </label>
                        <select
                            id="adv-status"
                            v-model="advanced.status"
                            class="h-10 w-full rounded-xl border-2 border-border bg-muted/35 px-3 text-xs font-medium text-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        >
                            <option value="all">Todos los estados</option>
                            <option
                                v-for="st in GENERAL_SEARCH_STATUSES"
                                :key="st"
                                :value="st"
                            >
                                {{ st }}
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="adv-from"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Fecha desde
                        </label>
                        <input
                            id="adv-from"
                            v-model="advanced.dateFrom"
                            type="date"
                            class="h-10 w-full rounded-xl border-2 border-border bg-muted/35 px-3 text-xs font-medium text-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="adv-to"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Fecha hasta
                        </label>
                        <input
                            id="adv-to"
                            v-model="advanced.dateTo"
                            type="date"
                            class="h-10 w-full rounded-xl border-2 border-border bg-muted/35 px-3 text-xs font-medium text-foreground focus:border-primary focus:bg-background focus:ring-[3px] focus:ring-primary/15 focus:outline-none"
                        />
                    </div>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4"
                >
                    <div
                        class="flex items-center gap-2 text-xs text-muted-foreground"
                    >
                        <Filter class="h-3.5 w-3.5 text-primary" />
                        <span>
                            {{ activeAdvancedCount }}
                            {{
                                activeAdvancedCount === 1
                                    ? 'criterio activo'
                                    : 'criterios activos'
                            }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="resetAllFilters"
                        >
                            Limpiar filtros
                        </Button>
                        <Button type="submit" size="sm" class="gap-1.5">
                            <Search class="h-3.5 w-3.5" />
                            Realizar Búsqueda
                        </Button>
                    </div>
                </div>
            </form>
        </section>

        <!-- Listado de Resultados -->
        <section class="space-y-3">
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2">
                    <h2 class="text-sm font-bold text-foreground">
                        Resultados
                    </h2>
                    <Badge variant="secondary" class="text-xs tabular-nums">
                        {{ filteredRecords.length }}
                    </Badge>
                    <Badge variant="outline" class="text-[11px]">
                        {{
                            searchMode === 'simple'
                                ? 'Búsqueda Simple'
                                : 'Búsqueda Avanzada'
                        }}
                    </Badge>
                </div>

                <div class="flex items-center gap-2 text-xs">
                    <label for="sort-select" class="text-muted-foreground">
                        Ordenar por:
                    </label>
                    <select
                        id="sort-select"
                        v-model="sortBy"
                        class="h-8 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-foreground outline-none focus:border-primary"
                    >
                        <option value="recent">Más recientes</option>
                        <option value="name">Nombre (A-Z)</option>
                        <option value="area">Área / Servicio</option>
                    </select>
                </div>
            </div>

            <div
                v-if="filteredRecords.length === 0"
                class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-card py-14 text-center"
            >
                <Search class="mb-3 h-10 w-10 text-muted-foreground/35" />
                <p class="text-sm font-semibold text-foreground">
                    No se encontraron resultados con los criterios indicados
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Intenta ajustar los filtros o realizar una búsqueda más amplia.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="mt-4"
                    @click="resetAllFilters"
                >
                    Restablecer búsqueda
                </Button>
            </div>

            <div v-else class="space-y-2.5">
                <SearchResultCard
                    v-for="record in filteredRecords"
                    :key="record.id"
                    :record="record"
                    @select="detailRecord = $event"
                />
            </div>
        </section>

        <!-- Modal de Búsqueda Global -->
        <GlobalSearchModal
            v-model:open="globalModalOpen"
            :records="records"
            @apply-query="applyModalSearch"
            @select-record="detailRecord = $event"
        />

        <!-- Modal de Detalle de Resultado -->
        <Dialog v-model:open="detailDialogOpen">
            <DialogContent class="sm:max-w-[520px]">
                <DialogHeader class="border-b border-border pb-4">
                    <DialogTitle class="text-base font-bold text-foreground">
                        {{ detailRecord?.title }}
                    </DialogTitle>
                    <DialogDescription class="text-xs text-muted-foreground">
                        {{ detailRecord?.subtitle }}
                    </DialogDescription>
                </DialogHeader>

                <div v-if="detailRecord" class="space-y-4 py-2">
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div class="rounded-xl border border-border bg-muted/35 p-3">
                            <span class="block text-[10px] font-bold text-muted-foreground uppercase">
                                {{ detailRecord.metaLabel }}
                            </span>
                            <span class="mt-0.5 block font-bold text-foreground">
                                {{ detailRecord.metaValue }}
                            </span>
                        </div>
                        <div class="rounded-xl border border-border bg-muted/35 p-3">
                            <span class="block text-[10px] font-bold text-muted-foreground uppercase">
                                Área / Servicio
                            </span>
                            <span class="mt-0.5 block font-bold text-foreground">
                                {{ detailRecord.area }}
                            </span>
                        </div>
                        <div class="rounded-xl border border-border bg-muted/35 p-3">
                            <span class="block text-[10px] font-bold text-muted-foreground uppercase">
                                Estado
                            </span>
                            <span class="mt-0.5 block font-bold text-primary">
                                {{ detailRecord.status }}
                            </span>
                        </div>
                        <div class="rounded-xl border border-border bg-muted/35 p-3">
                            <span class="block text-[10px] font-bold text-muted-foreground uppercase">
                                Última actualización
                            </span>
                            <span class="mt-0.5 block font-bold text-foreground">
                                {{ detailRecord.updatedLabel }}
                            </span>
                        </div>
                    </div>

                    <div class="rounded-xl border border-border bg-muted/25 p-3.5">
                        <div class="mb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                            Resumen clínico / operativo
                        </div>
                        <p class="text-xs leading-relaxed text-foreground">
                            {{ detailRecord.details }}
                        </p>
                    </div>
                </div>

                <DialogFooter class="border-t border-border pt-4">
                    <DialogClose as-child>
                        <Button type="button" variant="outline" size="sm">
                            Cerrar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        size="sm"
                        @click="
                            showToast(
                                'Registro seleccionado',
                                `Abriendo vista de ${detailRecord?.title ?? ''}`,
                            );
                            detailDialogOpen = false;
                        "
                    >
                        Abrir expediente
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Toast estilo Medical UI (esquina superior derecha con borde izquierdo teal) -->
        <Transition name="mui-toast-slide">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="fixed top-6 right-6 z-50 flex max-w-sm items-center gap-3 rounded-xl border border-border border-l-4 border-l-primary bg-card px-5 py-3.5 shadow-lg"
            >
                <div
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/15 text-primary"
                >
                    <Check class="h-4 w-4" />
                </div>
                <div class="min-w-0">
                    <div class="text-xs font-bold text-foreground">
                        {{ toastTitle }}
                    </div>
                    <div class="mt-0.5 text-[11px] text-muted-foreground">
                        {{ toastMessage }}
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.mui-toast-slide-enter-active,
.mui-toast-slide-leave-active {
    transition:
        opacity 220ms ease,
        transform 280ms cubic-bezier(0.16, 1, 0.3, 1);
}

.mui-toast-slide-enter-from,
.mui-toast-slide-leave-to {
    opacity: 0;
    transform: translateX(40px);
}
</style>
