<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    EllipsisVertical,
    FolderOpen,
    Pencil,
    Plus,
    Search,
    Trash2,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import EditIpsSummarySheet from '@/components/medical_records/EditIpsSummarySheet.vue';
import NewMedicalRecordSheet from '@/components/medical_records/NewMedicalRecordSheet.vue';
import TableSkeletonRows, {
    type TableSkeletonColumn,
} from '@/components/TableSkeletonRows.vue';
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
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import type {
    MedicalRecordListItem,
    MedicalRecordMetrics,
} from '@/types/medical_records';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Historias Médicas', href: '/medical-records' },
        ],
    }),
});

interface PaginatedRecords {
    data: MedicalRecordListItem[];
    links?: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta?: {
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        links?: Array<{ url: string | null; label: string; active: boolean }>;
    };
}

const props = defineProps<{
    records: PaginatedRecords;
    metrics: MedicalRecordMetrics;
    filters: {
        search: string;
        status: string;
    };
}>();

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
const canDelete = computed(() =>
    userPermissions.value.includes('medical-records.delete'),
);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'two-line', widthClass: 'w-28' },
    { variant: 'two-line', widthClass: 'w-40' },
    { variant: 'badges' },
    { variant: 'badges' },
    { variant: 'badge', widthClass: 'w-20' },
    { variant: 'actions', align: 'right' },
];

const search = ref(props.filters.search ?? '');
const statusFilter = ref(props.filters.status || 'all');
const isLoading = ref(false);

const newSheetOpen = ref(false);
const editSheetOpen = ref(false);
const editingRecord = ref<MedicalRecordListItem | null>(null);
const deleteDialogOpen = ref(false);
const deletingRecord = ref<MedicalRecordListItem | null>(null);

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
});

function fetchRecords(): void {
    isLoading.value = true;
    router.get(
        '/medical-records',
        {
            search: search.value.trim() || undefined,
            status: statusFilter.value !== 'all' ? statusFilter.value : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => {
                isLoading.value = false;
            },
        },
    );
}

watch(search, () => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }

    debounceTimer = setTimeout(() => {
        fetchRecords();
    }, 320);
});

watch(statusFilter, () => {
    fetchRecords();
});

function openEditIps(item: MedicalRecordListItem): void {
    editingRecord.value = item;
    editSheetOpen.value = true;
}

function confirmDelete(item: MedicalRecordListItem): void {
    deletingRecord.value = item;
    deleteDialogOpen.value = true;
}

function executeDelete(): void {
    if (!deletingRecord.value) {
        return;
    }

    router.delete(`/medical-records/${deletingRecord.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteDialogOpen.value = false;
            deletingRecord.value = null;
        },
    });
}

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    try {
        return new Date(iso).toLocaleDateString('es-VE', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        });
    } catch {
        return iso;
    }
}

function formatPaginationLabel(rawLabel: string): string {
    return rawLabel
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/<[^>]*>/g, '')
        .trim();
}
</script>

<template>
    <div class="crud-page space-y-6">
        <Head title="Historias Médicas" />

        <!-- Header -->
        <div
            class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
        >
            <Heading
                variant="page"
                title="Historias Médicas Electrónicas"
                description="Índice Maestro de Pacientes (MRN único ISO/TS 22220 con dígito Luhn y UUID HL7 FHIR), episodios clínicos, laboratorio y derivaciones."
            />

            <div class="flex shrink-0 items-center gap-2">
                <Button
                    v-if="canCreate"
                    type="button"
                    class="gap-1.5"
                    @click="newSheetOpen = true"
                >
                    <Plus class="size-4" />
                    Nueva Historia Médica
                </Button>
            </div>
        </div>

        <!-- Riel unificado de telemetría HCE -->
        <section
            aria-label="Indicadores del Índice Maestro de Historias Médicas"
            class="app-surface-card grid grid-cols-1 divide-y divide-border sm:grid-cols-2 sm:divide-y-0 xl:grid-cols-4"
        >
            <div class="px-5 py-4 sm:border-r sm:border-b sm:border-border xl:border-b-0">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Historias Activas (MRN)
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ metrics.activeRecords }}
                    </span>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        de {{ metrics.totalRecords }} registradas
                    </span>
                </div>
            </div>

            <div class="px-5 py-4 sm:border-b sm:border-border xl:border-r xl:border-b-0">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Episodios en Curso
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ metrics.openEpisodes }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        abiertos o en seguimiento
                    </span>
                </div>
            </div>

            <div class="px-5 py-4 sm:border-r sm:border-border">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Emergencias Activas
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight tabular-nums"
                        :class="
                            metrics.activeEmergencies > 0
                                ? 'text-destructive'
                                : 'text-foreground'
                        "
                    >
                        {{ metrics.activeEmergencies }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        sin alta definitiva
                    </span>
                </div>
            </div>

            <div class="px-5 py-4">
                <p
                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Citas a Especialistas
                </p>
                <div class="mt-1.5 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-primary tabular-nums"
                    >
                        {{ metrics.specialistReferrals }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        derivadas desde episodios
                    </span>
                </div>
            </div>
        </section>

        <!-- Barra de búsqueda y tabla -->
        <div class="app-surface-card overflow-hidden">
            <div
                class="flex flex-col gap-3 border-b border-border px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="relative flex-1 sm:max-w-md">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="medical_records_search"
                        v-model="search"
                        name="medical_records_search"
                        type="search"
                        placeholder="Buscar por MRN (HCE-...), nombre, cédula o correo..."
                        class="pl-9"
                    />
                </div>

                <Select
                    v-model="statusFilter"
                    name="medical_records_status_filter"
                >
                    <SelectTrigger
                        id="medical_records_status_filter"
                        class="w-full sm:w-44"
                        aria-label="Filtrar historias por estado"
                    >
                        <SelectValue placeholder="Estado" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todas</SelectItem>
                        <SelectItem value="active">Activas</SelectItem>
                        <SelectItem value="archived">Archivadas</SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <!-- Tarjetas móviles de historias médicas (< 768px) -->
            <div class="clinic-mobile-card-list d-md-none p-3" :aria-busy="isLoading">
                <template v-if="isLoading">
                    <div
                        v-for="row in 4"
                        :key="`mr-skel-${row}`"
                        class="clinic-mobile-record-card"
                    >
                        <div class="clinic-skeleton" style="width: 45%; height: 0.9rem" />
                        <div class="clinic-skeleton" style="width: 80%; height: 1rem" />
                        <div class="clinic-skeleton" style="width: 100%; height: 2rem" />
                    </div>
                </template>

                <div
                    v-else-if="records.data.length === 0"
                    class="clinic-mobile-record-empty"
                >
                    No se encontraron historias médicas con los criterios seleccionados.
                </div>

                <template v-else>
                    <article
                        v-for="item in records.data"
                        :key="`mr-card-${item.id}`"
                        class="clinic-mobile-record-card"
                    >
                        <div class="clinic-mobile-record-header">
                            <div class="min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <Link
                                        :href="`/medical-records/${item.id}`"
                                        class="fw-semibold font-monospace clinic-text-xs text-primary text-decoration-none clinic-tabular"
                                    >
                                        {{ item.mrn }}
                                    </Link>
                                    <span class="clinic-text-xs text-body-secondary">
                                        {{ formatDate(item.opened_at) }}
                                    </span>
                                </div>
                                <div class="fw-semibold text-body clinic-text-sm text-truncate">
                                    {{ item.patient.name }}
                                </div>
                                <div class="clinic-text-xs text-body-secondary clinic-tabular">
                                    <span v-if="item.patient.dni">{{ item.patient.dni }}</span>
                                    <span v-if="item.patient.age !== null"> · {{ item.patient.age }} años</span>
                                    <span v-if="item.patient.gender"> · {{ item.patient.gender }}</span>
                                </div>
                            </div>

                            <span
                                class="badge rounded-pill flex-shrink-0"
                                :class="
                                    item.status === 'active'
                                        ? 'bg-primary-subtle text-primary-emphasis'
                                        : 'bg-secondary-subtle text-secondary-emphasis'
                                "
                            >
                                {{ item.status === 'active' ? 'Activa' : 'Archivada' }}
                            </span>
                        </div>

                        <div class="clinic-mobile-record-meta">
                            <div class="clinic-mobile-record-meta-item">
                                <span class="clinic-mobile-record-meta-label">Sangre / Alergias</span>
                                <span class="clinic-mobile-record-meta-value d-inline-flex flex-wrap align-items-center gap-1">
                                    <span class="badge bg-body-secondary text-body">{{ item.blood_type || 'N/D' }}</span>
                                    <span
                                        v-if="item.allergies_count > 0"
                                        class="badge rounded-pill bg-danger-subtle text-danger-emphasis clinic-tabular"
                                    >
                                        {{ item.allergies_count }}
                                        {{ item.allergies_count === 1 ? 'alergia' : 'alergias' }}
                                    </span>
                                    <span v-else class="clinic-text-xs text-body-secondary">Sin alergias</span>
                                </span>
                            </div>
                            <div class="clinic-mobile-record-meta-item">
                                <span class="clinic-mobile-record-meta-label">Actividad</span>
                                <span class="clinic-mobile-record-meta-value clinic-tabular">
                                    {{ item.open_episodes_count }} ep. · {{ item.activities_count }} act.
                                </span>
                            </div>
                        </div>

                        <div class="clinic-mobile-record-footer">
                            <Button as-child size="sm" variant="outline">
                                <Link :href="`/medical-records/${item.id}`">
                                    <FolderOpen :size="14" aria-hidden="true" />
                                    <span>Abrir Historia</span>
                                </Link>
                            </Button>

                            <DropdownMenu v-if="canUpdate || canDelete">
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        aria-label="Más acciones de historia médica"
                                    >
                                        <EllipsisVertical :size="16" aria-hidden="true" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem v-if="canUpdate" @select="openEditIps(item)">
                                        <Pencil :size="14" class="me-2" aria-hidden="true" />
                                        Editar resumen IPS
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator v-if="canUpdate && canDelete" />
                                    <DropdownMenuItem
                                        v-if="canDelete"
                                        class="text-danger"
                                        @select="confirmDelete(item)"
                                    >
                                        <Trash2 :size="14" class="me-2" aria-hidden="true" />
                                        Retirar historia
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </article>
                </template>
            </div>

            <div class="d-none d-md-block overflow-x-auto">
                <table
                    class="w-full border-collapse text-left text-sm"
                    :aria-busy="isLoading"
                >
                    <thead>
                        <tr
                            class="border-b border-border bg-muted/35 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            <th class="px-4 py-3">N.º Historia (MRN)</th>
                            <th class="px-4 py-3">Paciente</th>
                            <th class="px-4 py-3">IPS · Sangre / Alergias</th>
                            <th class="px-4 py-3">Episodios y Actividades</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>

                    <tbody v-if="isLoading">
                        <TableSkeletonRows :rows="5" :columns="skeletonColumns" />
                    </tbody>

                    <tbody
                        v-else-if="records.data.length === 0"
                        class="divide-y divide-border"
                    >
                        <tr>
                            <td
                                colspan="6"
                                class="px-4 py-12 text-center text-sm text-muted-foreground"
                            >
                                No se encontraron historias médicas con los
                                criterios seleccionados.
                            </td>
                        </tr>
                    </tbody>

                    <tbody v-else class="divide-y divide-border">
                        <tr
                            v-for="item in records.data"
                            :key="item.id"
                            class="transition-colors hover:bg-muted/25"
                        >
                            <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                <Link
                                    :href="`/medical-records/${item.id}`"
                                    class="inline-flex items-center gap-1.5 font-mono text-xs font-semibold whitespace-nowrap text-primary hover:underline tabular-nums"
                                >
                                    {{ item.mrn }}
                                </Link>
                                <p
                                    class="mt-0.5 text-[11px] text-muted-foreground"
                                >
                                    Apertura: {{ formatDate(item.opened_at) }}
                                </p>
                            </td>

                            <td class="px-4 py-3.5 align-top">
                                <p class="font-medium text-foreground">
                                    {{ item.patient.name }}
                                </p>
                                <p
                                    class="mt-0.5 text-xs text-muted-foreground tabular-nums"
                                >
                                    <span v-if="item.patient.dni">{{
                                        item.patient.dni
                                    }}</span>
                                    <span v-if="item.patient.age !== null">
                                        · {{ item.patient.age }} años
                                    </span>
                                    <span v-if="item.patient.gender">
                                        · {{ item.patient.gender }}
                                    </span>
                                </p>
                            </td>

                            <td class="px-4 py-3.5 align-top">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span
                                        class="rounded border border-border bg-muted/40 px-1.5 py-0.5 text-[11px] font-semibold text-foreground"
                                    >
                                        {{ item.blood_type || 'N/D' }}
                                    </span>
                                    <span
                                        v-if="item.allergies_count > 0"
                                        class="inline-flex items-center gap-1 rounded-full border border-destructive/30 bg-destructive/10 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-destructive tabular-nums"
                                    >
                                        <AlertTriangle class="size-3" />
                                        {{ item.allergies_count }}
                                        {{
                                            item.allergies_count === 1
                                                ? 'alergia'
                                                : 'alergias'
                                        }}
                                    </span>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                    >
                                        Sin alergias
                                    </span>
                                </div>
                            </td>

                            <td class="px-4 py-3.5 align-top">
                                <div
                                    class="flex flex-wrap items-center gap-1.5 text-xs tabular-nums"
                                >
                                    <span
                                        class="rounded-full border border-primary/25 bg-primary/10 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-primary"
                                    >
                                        {{ item.open_episodes_count }}
                                        {{
                                            item.open_episodes_count === 1
                                                ? 'episodio activo'
                                                : 'episodios activos'
                                        }}
                                    </span>
                                    <span class="text-muted-foreground">
                                        · {{ item.activities_count }}
                                        {{
                                            item.activities_count === 1
                                                ? 'actividad'
                                                : 'actividades'
                                        }}
                                    </span>
                                </div>
                            </td>

                            <td class="px-4 py-3.5 align-top">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="
                                        item.status === 'active'
                                            ? 'bg-primary/12 text-primary'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    <span
                                        class="size-1.5 rounded-full"
                                        :class="
                                            item.status === 'active'
                                                ? 'bg-primary'
                                                : 'bg-muted-foreground/60'
                                        "
                                    />
                                    {{
                                        item.status === 'active'
                                            ? 'Activa'
                                            : 'Archivada'
                                    }}
                                </span>
                            </td>

                            <td class="px-4 py-3.5 text-right align-top">
                                <div
                                    class="inline-flex items-center justify-end gap-1.5"
                                >
                                    <Button
                                        as-child
                                        size="sm"
                                        variant="outline"
                                        class="h-8 gap-1.5 px-2.5 text-xs"
                                    >
                                        <Link
                                            :href="`/medical-records/${item.id}`"
                                        >
                                            <FolderOpen class="size-3.5" />
                                            Abrir Historia
                                        </Link>
                                    </Button>

                                    <DropdownMenu
                                        v-if="canUpdate || canDelete"
                                    >
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                class="size-8"
                                                aria-label="Más acciones de historia médica"
                                            >
                                                <EllipsisVertical
                                                    class="size-4"
                                                />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                v-if="canUpdate"
                                                class="gap-2"
                                                @select="openEditIps(item)"
                                            >
                                                <Pencil class="size-3.5" />
                                                Editar resumen IPS
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator
                                                v-if="canUpdate && canDelete"
                                            />
                                            <DropdownMenuItem
                                                v-if="canDelete"
                                                class="gap-2 text-destructive focus:text-destructive"
                                                @select="confirmDelete(item)"
                                            >
                                                <Trash2 class="size-3.5" />
                                                Retirar historia
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Paginación -->
            <div
                v-if="records.meta && records.meta.total > 0"
                class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-xs text-muted-foreground"
            >
                <span class="tabular-nums">
                    Mostrando {{ records.meta.from }}–{{ records.meta.to }} de
                    {{ records.meta.total }} historias
                </span>
                <div class="flex items-center gap-1">
                    <template
                        v-for="(link, idx) in records.meta?.links ?? []"
                        :key="idx"
                    >
                        <Button
                            v-if="link && link.url"
                            as-child
                            size="sm"
                            :variant="link.active ? 'default' : 'outline'"
                            class="h-7 px-2.5 text-xs tabular-nums"
                        >
                            <Link :href="link.url" preserve-scroll>
                                <span>{{ formatPaginationLabel(link.label) }}</span>
                            </Link>
                        </Button>
                    </template>
                </div>
            </div>
        </div>

        <!-- Sheets y Diálogos -->
        <NewMedicalRecordSheet v-model:open="newSheetOpen" />
        <EditIpsSummarySheet
            v-model:open="editSheetOpen"
            :record="editingRecord"
        />

        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Retirar Historia Médica</DialogTitle>
                    <DialogDescription>
                        Esta acción aplicará borrado lógico sobre la historia
                        <strong class="font-mono text-foreground">{{
                            deletingRecord?.mrn
                        }}</strong>
                        ({{ deletingRecord?.patient.name }}) preservando la
                        trazabilidad legal en base de datos.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        @click="executeDelete"
                    >
                        Confirmar retiro
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
