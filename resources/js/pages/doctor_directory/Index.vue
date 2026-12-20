<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    Building2,
    ChevronLeft,
    ChevronRight,
    Hospital,
    RotateCcw,
    Search,
    Stethoscope,
    Users,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import DoctorDirectoryCard from '@/components/doctor_directory/DoctorDirectoryCard.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { richTextToPlainText } from '@/lib/richText';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import { index } from '@/routes/doctor-directory';
import { index as newAppointmentIndexRoute } from '@/routes/new-appointment';
import type {
    DoctorDirectoryBranchOption,
    DoctorDirectoryCenterOption,
    DoctorModel,
} from '@/types/doctors';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Directorio Red de Salud',
                href: index().url,
            },
        ],
    }),
});

type DirectoryLevel = 'centers' | 'branches' | 'doctors' | 'doctor';
type DirectoryQuery = Record<string, string | number>;

type Props = {
    directoryLevel: DirectoryLevel;
    healthCenters: DoctorDirectoryCenterOption[];
    branches: DoctorDirectoryBranchOption[];
    selectedHealthCenter: DoctorDirectoryCenterOption | null;
    selectedBranch: DoctorDirectoryBranchOption | null;
    items?: {
        data: DoctorModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    } | null;
    canCreateAppointment: boolean;
    filters: {
        health_center_id: number | null;
        ambulatory_id: number | null;
        doctor_id: number | null;
        search: string;
        per_page: number;
    };
};

const props = defineProps<Props>();
const search = ref(props.filters.search);
const perPage = ref(String(props.filters.per_page));
const isNavigating = ref(false);
const doctors = computed<DoctorModel[]>(() => props.items?.data ?? []);
const selectedDoctor = computed<DoctorModel | null>(
    () => doctors.value[0] ?? null,
);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function directoryHref(query: DirectoryQuery = {}): string {
    return index.url(Object.keys(query).length > 0 ? { query } : undefined);
}

function buildDoctorQuery(page = 1): DirectoryQuery {
    const query: DirectoryQuery = {
        health_center_id: props.filters.health_center_id ?? 0,
        ambulatory_id: props.filters.ambulatory_id ?? 0,
        page,
    };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (perPage.value !== '9') {
        query.per_page = perPage.value;
    }

    return query;
}

function visitDirectory(query: DirectoryQuery, replace = false): void {
    router.get(index().url, query, {
        preserveState: false,
        preserveScroll: false,
        replace,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function applySearch(replace = true): void {
    if (props.directoryLevel !== 'doctors') {
        return;
    }

    if (searchDebounce) {
        clearTimeout(searchDebounce);
        searchDebounce = null;
    }

    visitDirectory(buildDoctorQuery(), replace);
}

function clearSearch(): void {
    search.value = '';
    perPage.value = '9';
    applySearch();
}

function navigateToPage(page: number): void {
    visitDirectory(buildDoctorQuery(page));
}

function appointmentHref(doctor: DoctorModel): string | undefined {
    if (
        props.selectedHealthCenter === null ||
        props.selectedBranch === null ||
        doctor.bookableSpecialtyId === null
    ) {
        return undefined;
    }

    return newAppointmentIndexRoute.url({
        query: {
            health_center_id: props.selectedHealthCenter.id,
            ambulatory_id: props.selectedBranch.id,
            medical_specialty_id: doctor.bookableSpecialtyId,
            doctor_id: doctor.id,
        },
    });
}

function doctorHref(doctor: DoctorModel): string {
    if (props.selectedHealthCenter === null || props.selectedBranch === null) {
        return index().url;
    }

    return directoryHref({
        health_center_id: props.selectedHealthCenter.id,
        ambulatory_id: props.selectedBranch.id,
        doctor_id: doctor.id,
    });
}

const branchLevelHref = computed<string>(() =>
    props.selectedHealthCenter
        ? directoryHref({
              health_center_id: props.selectedHealthCenter.id,
          })
        : index().url,
);
const doctorListHref = computed<string>(() =>
    props.selectedHealthCenter && props.selectedBranch
        ? directoryHref({
              health_center_id: props.selectedHealthCenter.id,
              ambulatory_id: props.selectedBranch.id,
          })
        : branchLevelHref.value,
);

const centerLevelHref = computed<string>(() => index().url);

watch(search, () => {
    if (props.directoryLevel !== 'doctors') {
        return;
    }

    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applySearch(), 350);
});

watch(perPage, () => applySearch());

onBeforeUnmount(() => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }
});
</script>

<template>
    <div class="crud-page">
        <Head title="Dashboard Directorio Red de Salud" />

        <Heading
            variant="page"
            title="Dashboard Directorio Red de Salud"
            description="Explora la red de salud desde sus centros hasta los médicos y sus agendas."
        />

        <nav
            aria-label="Ruta del directorio"
            class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
        >
            <Link
                :href="centerLevelHref"
                class="transition-colors hover:text-foreground"
            >
                Centros de salud
            </Link>
            <template v-if="selectedHealthCenter">
                <ChevronRight class="size-4" />
                <Link
                    :href="branchLevelHref"
                    class="transition-colors hover:text-foreground"
                >
                    {{ selectedHealthCenter.name }}
                </Link>
            </template>
            <template v-if="selectedBranch">
                <ChevronRight class="size-4" />
                <Link
                    :href="
                        directoryHref({
                            health_center_id: selectedHealthCenter!.id,
                            ambulatory_id: selectedBranch.id,
                        })
                    "
                    class="transition-colors hover:text-foreground"
                >
                    {{ selectedBranch.name }}
                </Link>
            </template>
            <template v-if="directoryLevel === 'doctor' && selectedDoctor">
                <ChevronRight class="size-4" />
                <span class="font-medium text-foreground">
                    {{ selectedDoctor.name }}
                </span>
            </template>
        </nav>

        <section
            v-if="directoryLevel === 'centers'"
            aria-labelledby="health-centers-heading"
            class="space-y-4"
        >
            <div>
                <h2
                    id="health-centers-heading"
                    class="text-lg font-semibold text-foreground"
                >
                    Centros de salud
                </h2>
                <p class="text-sm text-muted-foreground">
                    Selecciona un centro para consultar sus sucursales.
                </p>
            </div>

            <div
                v-if="healthCenters.length > 0"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3"
            >
                <Link
                    v-for="center in healthCenters"
                    :key="center.id"
                    :href="directoryHref({ health_center_id: center.id })"
                    class="group flex min-h-48 flex-col overflow-hidden rounded-xl border border-border bg-card transition-[transform,border-color,box-shadow] hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <div
                        class="flex h-28 items-center justify-center overflow-hidden bg-muted/50"
                    >
                        <img
                            v-if="center.image"
                            :src="center.image"
                            :alt="center.name"
                            loading="lazy"
                            class="size-full object-cover transition-transform group-hover:scale-[1.02]"
                        />
                        <Hospital
                            v-else
                            class="size-10 text-primary/70"
                            aria-hidden="true"
                        />
                    </div>
                    <div
                        class="flex flex-1 items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <h3 class="truncate font-semibold text-foreground">
                                {{ center.name }}
                            </h3>
                            <p
                                v-if="center.description"
                                class="mt-1 line-clamp-2 text-sm text-muted-foreground"
                            >
                                {{ richTextToPlainText(center.description) }}
                            </p>
                            <p class="mt-2 text-xs text-muted-foreground">
                                {{ center.branches_count }}
                                {{
                                    center.branches_count === 1
                                        ? 'sucursal'
                                        : 'sucursales'
                                }}
                            </p>
                        </div>
                        <ArrowRight
                            class="size-5 shrink-0 text-primary transition-transform group-hover:translate-x-1"
                            aria-hidden="true"
                        />
                    </div>
                </Link>
            </div>

            <div
                v-else
                class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center"
            >
                <Hospital
                    class="mx-auto mb-3 size-8 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="font-medium text-foreground">
                    No hay centros de salud activos.
                </p>
            </div>
        </section>

        <section
            v-else-if="directoryLevel === 'branches'"
            aria-labelledby="branches-heading"
            class="space-y-4"
        >
            <div>
                <h2
                    id="branches-heading"
                    class="text-lg font-semibold text-foreground"
                >
                    Sucursales de {{ selectedHealthCenter?.name }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    Selecciona una sucursal para ver los médicos asignados.
                </p>
            </div>

            <div
                v-if="branches.length > 0"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3"
            >
                <Link
                    v-for="branch in branches"
                    :key="branch.id"
                    :href="
                        directoryHref({
                            health_center_id: selectedHealthCenter!.id,
                            ambulatory_id: branch.id,
                        })
                    "
                    class="group flex min-h-48 flex-col overflow-hidden rounded-xl border border-border bg-card transition-[transform,border-color,box-shadow] hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <div
                        class="flex h-28 items-center justify-center overflow-hidden bg-muted/50"
                    >
                        <img
                            v-if="branch.image"
                            :src="branch.image"
                            :alt="branch.name"
                            loading="lazy"
                            class="size-full object-cover transition-transform group-hover:scale-[1.02]"
                        />
                        <Building2
                            v-else
                            class="size-10 text-primary/70"
                            aria-hidden="true"
                        />
                    </div>
                    <div
                        class="flex flex-1 items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <h3 class="truncate font-semibold text-foreground">
                                {{ branch.name }}
                            </h3>
                            <p
                                v-if="branch.description"
                                class="mt-1 line-clamp-2 text-sm text-muted-foreground"
                            >
                                {{ richTextToPlainText(branch.description) }}
                            </p>
                            <p
                                class="mt-2 flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Users class="size-3.5" aria-hidden="true" />
                                {{ branch.doctors_count }}
                                {{
                                    branch.doctors_count === 1
                                        ? 'médico'
                                        : 'médicos'
                                }}
                            </p>
                        </div>
                        <ArrowRight
                            class="size-5 shrink-0 text-primary transition-transform group-hover:translate-x-1"
                            aria-hidden="true"
                        />
                    </div>
                </Link>
            </div>

            <div
                v-else
                class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center"
            >
                <Building2
                    class="mx-auto mb-3 size-8 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="font-medium text-foreground">
                    Este centro aún no tiene sucursales activas.
                </p>
            </div>
        </section>

        <section v-else aria-labelledby="doctors-heading" class="space-y-4">
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
            >
                <div>
                    <h2
                        id="doctors-heading"
                        class="text-lg font-semibold text-foreground"
                    >
                        Médicos de {{ selectedBranch?.name }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Selecciona un médico para consultar su disponibilidad y
                        continuar con la cita.
                    </p>
                </div>
                <Button
                    v-if="directoryLevel === 'doctor'"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="doctorListHref">
                        <ChevronLeft class="size-4" />
                        Volver a médicos
                    </Link>
                </Button>
            </div>

            <div
                v-if="directoryLevel === 'doctors'"
                class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3 sm:flex-row sm:items-center"
            >
                <div class="relative min-w-0 flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="doctor-directory-search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar médico o especialidad..."
                        class="bg-background pl-8"
                        @keydown.enter.prevent="applySearch(false)"
                    />
                </div>
                <Button
                    v-if="search.trim() !== ''"
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label="Limpiar búsqueda"
                    title="Limpiar búsqueda"
                    @click="clearSearch"
                >
                    <RotateCcw class="size-4" />
                </Button>
                <Button
                    type="button"
                    :disabled="isNavigating"
                    @click="applySearch(false)"
                >
                    <Search class="size-4" />
                    Buscar
                </Button>
            </div>

            <div
                v-if="isNavigating"
                role="status"
                aria-label="Cargando médicos..."
                aria-busy="true"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                <div
                    v-for="n in 6"
                    :key="n"
                    class="flex min-h-64 flex-col items-center rounded-xl border border-border bg-card p-4"
                >
                    <div
                        class="mb-3 size-14 animate-pulse rounded-full bg-muted"
                    />
                    <div class="h-4 w-2/3 animate-pulse rounded bg-muted" />
                    <div
                        class="mt-2 h-3.5 w-1/2 animate-pulse rounded bg-muted"
                    />
                    <div
                        class="mt-4 h-8 w-full animate-pulse rounded bg-muted"
                    />
                    <div
                        class="mt-auto h-8 w-full animate-pulse rounded-md bg-muted"
                    />
                </div>
            </div>

            <div
                v-else-if="doctors.length > 0"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                <DoctorDirectoryCard
                    v-for="doctor in doctors"
                    :key="doctor.id"
                    :item="doctor"
                    :selected="directoryLevel === 'doctor'"
                    :selection-href="doctorHref(doctor)"
                    :appointment-href="
                        directoryLevel === 'doctor'
                            ? appointmentHref(doctor)
                            : undefined
                    "
                    :can-create-appointment="canCreateAppointment"
                />
            </div>

            <div
                v-else
                class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center"
            >
                <Stethoscope
                    class="mb-3 size-9 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="font-semibold text-foreground">
                    {{
                        directoryLevel === 'doctor'
                            ? 'El médico ya no está disponible en esta sucursal.'
                            : 'No hay médicos activos en esta sucursal.'
                    }}
                </p>
                <p class="mt-1 max-w-md text-sm text-muted-foreground">
                    {{
                        directoryLevel === 'doctor'
                            ? 'Vuelve al listado para elegir otro médico.'
                            : 'Puedes volver a las sucursales o probar con otra ubicación.'
                    }}
                </p>
                <Button
                    v-if="directoryLevel === 'doctor'"
                    as-child
                    variant="outline"
                    size="sm"
                    class="mt-4"
                >
                    <Link :href="doctorListHref">
                        <ChevronLeft class="size-4" />
                        Volver a médicos
                    </Link>
                </Button>
            </div>

            <div
                v-if="
                    directoryLevel === 'doctors' &&
                    !isNavigating &&
                    items &&
                    items.total > 0
                "
                class="flex flex-col gap-3 border-t border-border pt-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="text-sm text-muted-foreground tabular-nums">
                    Mostrando {{ items.from }} a {{ items.to }} de
                    {{ items.total }} médicos.
                </p>
                <div class="flex flex-wrap items-center gap-3">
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
                            :disabled="isNavigating || items.current_page <= 1"
                            @click="navigateToPage(items.current_page - 1)"
                        >
                            Anterior
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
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
        </section>
    </div>
</template>
