<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarCheck,
    Filter,
    MapPin,
    RotateCcw,
    Search,
    Stethoscope,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DoctorDirectoryCard from '@/components/doctor_directory/DoctorDirectoryCard.vue';
import DoctorDetailSheet from '@/components/doctors/DoctorDetailSheet.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import { index } from '@/routes/doctor-directory';
import type { DoctorModel, DoctorSpecialtyItem } from '@/types/doctors';
import type {
    StateOption,
    UserGenderOption,
    UserNacionalityOption,
} from '@/types/users';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Directorio Médico', href: index().url },
        ],
    }),
});

type Props = {
    items: {
        data: DoctorModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    availableSpecialties?: DoctorSpecialtyItem[];
    availableStates?: StateOption[];
    availableNacionalities?: UserNacionalityOption[];
    availableGenders?: UserGenderOption[];
    filters?: {
        search?: string;
        specialty_id?: string;
        availability?: string;
        state_id?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableSpecialties: () => [],
    availableStates: () => [],
    availableNacionalities: () => [],
    availableGenders: () => [],
});

const search = ref<string>(props.filters?.search ?? '');
const specialtyFilter = ref<string>(
    props.filters?.specialty_id && props.filters.specialty_id !== ''
        ? String(props.filters.specialty_id)
        : 'all',
);
const availabilityFilter = ref<string>(
    props.filters?.availability &&
        ['available', 'unavailable'].includes(props.filters.availability)
        ? props.filters.availability
        : 'all',
);
const stateFilter = ref<string>(
    props.filters?.state_id && props.filters.state_id !== ''
        ? String(props.filters.state_id)
        : 'all',
);
const perPage = ref<string>(
    props.filters?.per_page &&
        [9, 12, 24, 48].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '9',
);

const isNavigating = ref(false);
const detailOpen = ref(false);
const viewingItem = ref<DoctorModel | null>(null);

const hasActiveFilters = computed<boolean>(
    () =>
        search.value.trim() !== '' ||
        specialtyFilter.value !== 'all' ||
        availabilityFilter.value !== 'all' ||
        stateFilter.value !== 'all',
);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (specialtyFilter.value !== 'all') {
        query.specialty_id = specialtyFilter.value;
    }

    if (availabilityFilter.value !== 'all') {
        query.availability = availabilityFilter.value;
    }

    if (stateFilter.value !== 'all') {
        query.state_id = stateFilter.value;
    }

    if (perPage.value !== '9') {
        query.per_page = perPage.value;
    }

    return query;
}

function applyFilters(): void {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
        searchDebounce = null;
    }

    router.get(index().url, buildQuery(1), {
        preserveState: true,
        replace: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function clearFilters(): void {
    search.value = '';
    specialtyFilter.value = 'all';
    availabilityFilter.value = 'all';
    stateFilter.value = 'all';
    applyFilters();
}

function navigateToPage(pageNumber: number): void {
    router.get(index().url, buildQuery(pageNumber), {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applyFilters(), 350);
});

watch(specialtyFilter, () => applyFilters());
watch(availabilityFilter, () => applyFilters());
watch(stateFilter, () => applyFilters());
watch(perPage, () => applyFilters());

watch(detailOpen, (isOpen) => {
    if (!isOpen) {
        viewingItem.value = null;
    }
});

function openDetailSheet(item: DoctorModel): void {
    viewingItem.value = item;
    detailOpen.value = true;
}
</script>

<template>
    <div class="crud-page">
        <Head title="Directorio Médico" />

        <div class="flex flex-col gap-1">
            <Heading
                variant="page"
                title="Directorio Médico"
                description="Encuentra y consulta especialistas médicos calificados."
            />
        </div>

        <!-- Barra horizontal de búsqueda y filtros -->
        <div
            class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3 sm:flex-row sm:flex-wrap sm:items-center"
        >
            <div class="relative min-w-[220px] flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    id="doctor-directory-search"
                    name="search"
                    v-model="search"
                    type="search"
                    placeholder="Buscar doctor, especialidad o matrícula..."
                    class="bg-background pl-8"
                    @keydown.enter.prevent="applyFilters"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Select v-model="specialtyFilter">
                    <SelectTrigger
                        class="w-full bg-background sm:w-44"
                        aria-label="Filtrar por especialidad"
                    >
                        <div class="flex items-center gap-1.5 truncate">
                            <Filter
                                class="size-3.5 shrink-0 text-muted-foreground"
                            />
                            <SelectValue placeholder="Especialidad" />
                        </div>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">
                            Todas las especialidades
                        </SelectItem>
                        <SelectItem
                            v-for="spec in availableSpecialties"
                            :key="spec.id"
                            :value="String(spec.id)"
                        >
                            {{ spec.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select v-model="availabilityFilter">
                    <SelectTrigger
                        class="w-full bg-background sm:w-40"
                        aria-label="Filtrar por disponibilidad"
                    >
                        <div class="flex items-center gap-1.5 truncate">
                            <CalendarCheck
                                class="size-3.5 shrink-0 text-muted-foreground"
                            />
                            <SelectValue placeholder="Disponibilidad" />
                        </div>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Disponibilidad</SelectItem>
                        <SelectItem value="available">Disponible</SelectItem>
                        <SelectItem value="unavailable">
                            No disponible
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select v-model="stateFilter">
                    <SelectTrigger
                        class="w-full bg-background sm:w-40"
                        aria-label="Filtrar por ubicación"
                    >
                        <div class="flex items-center gap-1.5 truncate">
                            <MapPin
                                class="size-3.5 shrink-0 text-muted-foreground"
                            />
                            <SelectValue placeholder="Ubicación" />
                        </div>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todas las ubicaciones</SelectItem>
                        <SelectItem
                            v-for="st in availableStates"
                            :key="st.id"
                            :value="String(st.id)"
                        >
                            {{ st.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Button
                    v-if="hasActiveFilters"
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="shrink-0"
                    aria-label="Limpiar filtros"
                    title="Limpiar filtros"
                    @click="clearFilters"
                >
                    <RotateCcw class="size-4" />
                </Button>

                <Button
                    type="button"
                    class="shrink-0"
                    :disabled="isNavigating"
                    @click="applyFilters"
                >
                    <Search class="size-4" />
                    Buscar
                </Button>
            </div>
        </div>

        <!-- Skeleton de tarjetas durante la carga -->
        <div
            v-if="isNavigating"
            role="status"
            aria-label="Cargando directorio médico..."
            aria-busy="true"
            class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3"
        >
            <div
                v-for="n in items.data.length || 6"
                :key="n"
                class="flex flex-col rounded-xl border border-border bg-card p-5"
            >
                <div
                    class="ml-auto h-5 w-20 animate-pulse rounded-full bg-muted"
                />
                <div
                    class="mx-auto mt-1 mb-4 size-24 animate-pulse rounded-full bg-muted"
                />
                <div class="h-5 w-2/3 animate-pulse rounded bg-muted" />
                <div class="mt-2 flex gap-1.5">
                    <div class="h-5 w-24 animate-pulse rounded-md bg-muted" />
                    <div class="h-5 w-20 animate-pulse rounded-md bg-muted" />
                </div>
                <div
                    class="mt-4 space-y-2 border-t border-border/70 pt-3"
                >
                    <div class="h-3.5 w-3/4 animate-pulse rounded bg-muted" />
                    <div class="h-3.5 w-1/2 animate-pulse rounded bg-muted" />
                </div>
                <div class="mt-4 h-9 w-full animate-pulse rounded-md bg-muted" />
            </div>
        </div>

        <!-- Grilla responsiva de tarjetas (3 columnas en escritorio) -->
        <div
            v-else-if="items.data.length > 0"
            class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3"
        >
            <DoctorDirectoryCard
                v-for="doctor in items.data"
                :key="doctor.id"
                :item="doctor"
                @view="openDetailSheet"
            />
        </div>

        <!-- Estado vacío -->
        <div
            v-else
            class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card px-6 py-14 text-center"
        >
            <span
                class="mb-3 flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground"
            >
                <Stethoscope class="size-6" />
            </span>
            <p class="text-sm font-semibold text-foreground">
                No se encontraron especialistas
            </p>
            <p class="mt-1 max-w-sm text-xs text-muted-foreground">
                Prueba ajustando el término de búsqueda, la especialidad o los
                filtros de disponibilidad y ubicación.
            </p>
            <Button
                v-if="hasActiveFilters"
                type="button"
                variant="outline"
                size="sm"
                class="mt-4"
                @click="clearFilters"
            >
                <RotateCcw class="size-3.5" />
                Limpiar filtros
            </Button>
        </div>

        <!-- Paginación en múltiplos de 3 -->
        <div class="crud-pagination">
            <div class="text-sm text-muted-foreground tabular-nums">
                <template v-if="items.total > 0">
                    Mostrando {{ items.from }} a {{ items.to }} de
                    {{ items.total }} especialistas.
                </template>
                <template v-else>Mostrando 0 especialistas.</template>
            </div>
            <div class="crud-pagination-controls">
                <div class="flex items-center gap-2">
                    <span class="text-sm text-muted-foreground">
                        Por página
                    </span>
                    <Select v-model="perPage">
                        <SelectTrigger class="w-20 bg-card">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="9">9</SelectItem>
                            <SelectItem value="12">12</SelectItem>
                            <SelectItem value="24">24</SelectItem>
                            <SelectItem value="48">48</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="isNavigating || items.current_page <= 1"
                        @click="navigateToPage(items.current_page - 1)"
                    >
                        Anterior
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="
                            isNavigating ||
                            items.current_page >= items.last_page
                        "
                        @click="navigateToPage(items.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>

        <!-- Panel lateral de solo lectura (sin botón Editar) -->
        <DoctorDetailSheet
            v-model:open="detailOpen"
            :item="viewingItem"
            :can-edit="false"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
        />
    </div>
</template>
