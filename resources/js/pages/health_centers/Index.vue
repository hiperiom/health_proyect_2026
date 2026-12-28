<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Plus, RefreshCw, Search } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import BranchFormSheet from '@/components/health_centers/BranchFormSheet.vue';
import DeleteInfrastructureDialog from '@/components/health_centers/DeleteInfrastructureDialog.vue';
import FloorFormSheet from '@/components/health_centers/FloorFormSheet.vue';
import HealthCenterFormSheet from '@/components/health_centers/HealthCenterFormSheet.vue';
import InfrastructureInspector from '@/components/health_centers/InfrastructureInspector.vue';
import InfrastructureTree from '@/components/health_centers/InfrastructureTree.vue';
import SpaceFormSheet from '@/components/health_centers/SpaceFormSheet.vue';
import { dashboard } from '@/routes';
import {
    destroy as destroyCenterRoute,
    index as healthCentersIndexRoute,
    toggleActive as toggleCenterActiveRoute,
} from '@/routes/health-centers';
import {
    destroy as destroyBranchRoute,
    toggleActive as toggleBranchActiveRoute,
} from '@/routes/health-centers/branches';
import {
    destroy as destroyFloorRoute,
    toggleActive as toggleFloorActiveRoute,
} from '@/routes/health-centers/floors';
import {
    destroy as destroySpaceRoute,
    operationalStatus as spaceOperationalStatusRoute,
    toggleActive as toggleSpaceActiveRoute,
} from '@/routes/health-centers/spaces';
import type {
    BlockingAncestor,
    BranchNode,
    DeleteTarget,
    FloorNode,
    HealthCenterNode,
    HealthCentersPageProps,
    SelectionTarget,
    SpaceNode,
    SpaceOperationalStatusValue,
    SpaceTypeValue,
} from '@/types/health_centers';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Centros de Salud', href: healthCentersIndexRoute().url },
        ],
    }),
});

const props = defineProps<HealthCentersPageProps>();

const centers = computed<HealthCenterNode[]>(
    () => props.workspace?.centers ?? [],
);
const stats = computed(() => props.workspace.stats);

const search = ref<string>(props.filters?.search ?? '');
const statusFilter = ref<string>(props.filters?.status || 'all');
const centerTypeFilter = ref<string>(props.filters?.center_type || 'all');
const spaceTypeFilter = ref<string>(props.filters?.space_type || 'all');
const activeTab = ref<string>(props.filters?.tab || 'summary');

const selectedCenterRef = ref<string>(
    props.filters?.center ||
        (props.filters?.health_center_id
            ? String(props.filters.health_center_id)
            : ''),
);
const selectedBranchRef = ref<string>(props.filters?.branch || '');
const selectedFloorRef = ref<string>(props.filters?.floor || '');

const isNavigating = ref(false);
const togglingKey = ref<string | null>(null);
const updatingStatusId = ref<number | null>(null);

// Form Sheet state
const centerSheetOpen = ref(false);
const editingCenter = ref<HealthCenterNode | null>(null);

const branchSheetOpen = ref(false);
const branchParentCenter = ref<HealthCenterNode | null>(null);
const editingBranch = ref<BranchNode | null>(null);

const floorSheetOpen = ref(false);
const floorParentCenter = ref<HealthCenterNode | null>(null);
const floorParentBranch = ref<BranchNode | null>(null);
const editingFloor = ref<FloorNode | null>(null);

const spaceSheetOpen = ref(false);
const spaceParentCenter = ref<HealthCenterNode | null>(null);
const spaceParentBranch = ref<BranchNode | null>(null);
const spaceParentFloor = ref<FloorNode | null>(null);
const editingSpace = ref<SpaceNode | null>(null);
const spacePresetType = ref<SpaceTypeValue | undefined>(undefined);

const deleteDialogOpen = ref(false);
const deleteTarget = ref<DeleteTarget | null>(null);
const isDeleting = ref(false);

const selection = computed<SelectionTarget | null>(() => {
    const list = centers.value;
    if (list.length === 0) {
        return null;
    }

    const center =
        list.find(
            (c) =>
                c.uuid === selectedCenterRef.value ||
                String(c.id) === selectedCenterRef.value,
        ) ?? list[0];

    if (selectedBranchRef.value) {
        const branch = center.branches.find(
            (b) =>
                b.uuid === selectedBranchRef.value ||
                String(b.id) === selectedBranchRef.value,
        );
        if (branch) {
            if (selectedFloorRef.value) {
                const floor = branch.floors.find(
                    (f) =>
                        f.uuid === selectedFloorRef.value ||
                        String(f.id) === selectedFloorRef.value,
                );
                if (floor) {
                    return { level: 'floor', center, branch, floor };
                }
            }
            return { level: 'branch', center, branch };
        }
    }

    // Also allow matching branch directly by UUID across all centers
    if (selectedBranchRef.value) {
        for (const c of list) {
            const b = c.branches.find(
                (br) =>
                    br.uuid === selectedBranchRef.value ||
                    String(br.id) === selectedBranchRef.value,
            );
            if (b) {
                if (selectedFloorRef.value) {
                    const f = b.floors.find(
                        (fl) =>
                            fl.uuid === selectedFloorRef.value ||
                            String(fl.id) === selectedFloorRef.value,
                    );
                    if (f) {
                        return { level: 'floor', center: c, branch: b, floor: f };
                    }
                }
                return { level: 'branch', center: c, branch: b };
            }
        }
    }

    return { level: 'center', center };
});

let searchTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
});

function buildQueryParams(): Record<string, string> {
    const params: Record<string, string> = {};
    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }
    if (statusFilter.value !== 'all') {
        params.status = statusFilter.value;
    }
    if (centerTypeFilter.value !== 'all') {
        params.center_type = centerTypeFilter.value;
    }
    if (spaceTypeFilter.value !== 'all') {
        params.space_type = spaceTypeFilter.value;
    }
    if (activeTab.value && activeTab.value !== 'summary') {
        params.tab = activeTab.value;
    }
    if (selectedCenterRef.value) {
        params.center = selectedCenterRef.value;
    }
    if (selectedBranchRef.value) {
        params.branch = selectedBranchRef.value;
    }
    if (selectedFloorRef.value) {
        params.floor = selectedFloorRef.value;
    }
    return params;
}

function reloadWorkspace(): void {
    isNavigating.value = true;
    router.get(healthCentersIndexRoute().url, buildQueryParams(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function syncUrlOnly(): void {
    const params = buildQueryParams();
    const qs = new URLSearchParams(params).toString();
    const nextUrl = qs
        ? `${healthCentersIndexRoute().url}?${qs}`
        : healthCentersIndexRoute().url;
    window.history.replaceState(window.history.state, '', nextUrl);
}

watch(search, () => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    searchTimer = setTimeout(() => reloadWorkspace(), 300);
});

watch([statusFilter, centerTypeFilter], () => {
    reloadWorkspace();
});

watch(spaceTypeFilter, () => {
    syncUrlOnly();
});

watch(activeTab, () => {
    syncUrlOnly();
});

function handleSelect(target: SelectionTarget): void {
    selectedCenterRef.value = target.center.uuid;
    if (target.level === 'center') {
        selectedBranchRef.value = '';
        selectedFloorRef.value = '';
        if (!['summary', 'branches', 'spaces'].includes(activeTab.value)) {
            activeTab.value = 'summary';
        }
    } else if (target.level === 'branch') {
        selectedBranchRef.value = target.branch.uuid;
        selectedFloorRef.value = '';
        if (!['summary', 'floors', 'spaces'].includes(activeTab.value)) {
            activeTab.value = 'floors';
        }
    } else {
        selectedBranchRef.value = target.branch.uuid;
        selectedFloorRef.value = target.floor.uuid;
        activeTab.value = 'spaces';
    }
    syncUrlOnly();
}

// Form launchers
function openCreateCenter(): void {
    editingCenter.value = null;
    centerSheetOpen.value = true;
}

function openEditCenter(center: HealthCenterNode): void {
    editingCenter.value = center;
    centerSheetOpen.value = true;
}

function openCreateBranch(center: HealthCenterNode): void {
    branchParentCenter.value = center;
    editingBranch.value = null;
    branchSheetOpen.value = true;
}

function openEditBranch(center: HealthCenterNode, branch: BranchNode): void {
    branchParentCenter.value = center;
    editingBranch.value = branch;
    branchSheetOpen.value = true;
}

function openCreateFloor(center: HealthCenterNode, branch: BranchNode): void {
    floorParentCenter.value = center;
    floorParentBranch.value = branch;
    editingFloor.value = null;
    floorSheetOpen.value = true;
}

function openEditFloor(
    center: HealthCenterNode,
    branch: BranchNode,
    floor: FloorNode,
): void {
    floorParentCenter.value = center;
    floorParentBranch.value = branch;
    editingFloor.value = floor;
    floorSheetOpen.value = true;
}

function openCreateSpace(
    center: HealthCenterNode,
    branch: BranchNode,
    floor: FloorNode,
    presetType?: SpaceTypeValue,
): void {
    spaceParentCenter.value = center;
    spaceParentBranch.value = branch;
    spaceParentFloor.value = floor;
    editingSpace.value = null;
    spacePresetType.value = presetType;
    spaceSheetOpen.value = true;
}

function openEditSpace(
    center: HealthCenterNode,
    branch: BranchNode,
    floor: FloorNode,
    space: SpaceNode,
): void {
    spaceParentCenter.value = center;
    spaceParentBranch.value = branch;
    spaceParentFloor.value = floor;
    editingSpace.value = space;
    spacePresetType.value = space.space_type;
    spaceSheetOpen.value = true;
}

// Toggle handlers
function handleToggleCenter(center: HealthCenterNode): void {
    togglingKey.value = `center:${center.id}`;
    router.patch(
        toggleCenterActiveRoute({ item: center.id }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                togglingKey.value = null;
            },
        },
    );
}

function handleToggleBranch(center: HealthCenterNode, branch: BranchNode): void {
    togglingKey.value = `branch:${branch.id}`;
    router.patch(
        toggleBranchActiveRoute({
            healthCenter: center.id,
            branch: branch.id,
        }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                togglingKey.value = null;
            },
        },
    );
}

function handleToggleFloor(
    center: HealthCenterNode,
    branch: BranchNode,
    floor: FloorNode,
): void {
    togglingKey.value = `floor:${floor.id}`;
    router.patch(
        toggleFloorActiveRoute({
            healthCenter: center.id,
            branch: branch.id,
            floor: floor.id,
        }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                togglingKey.value = null;
            },
        },
    );
}

function handleToggleSpace(
    center: HealthCenterNode,
    branch: BranchNode,
    floor: FloorNode,
    space: SpaceNode,
): void {
    togglingKey.value = `space:${space.id}`;
    router.patch(
        toggleSpaceActiveRoute({
            healthCenter: center.id,
            branch: branch.id,
            floor: floor.id,
            space: space.id,
        }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                togglingKey.value = null;
            },
        },
    );
}

function handleSpaceOperationalStatus(
    center: HealthCenterNode,
    branch: BranchNode,
    floor: FloorNode,
    space: SpaceNode,
    status: SpaceOperationalStatusValue,
): void {
    updatingStatusId.value = space.id;
    router.patch(
        spaceOperationalStatusRoute({
            healthCenter: center.id,
            branch: branch.id,
            floor: floor.id,
            space: space.id,
        }).url,
        { operational_status: status },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                updatingStatusId.value = null;
            },
        },
    );
}

function handleReactivateAncestor(ancestor: BlockingAncestor): void {
    for (const c of centers.value) {
        if (ancestor.type === 'health_center' && c.id === ancestor.id) {
            handleToggleCenter(c);
            return;
        }
        for (const b of c.branches) {
            if (ancestor.type === 'branch' && b.id === ancestor.id) {
                handleToggleBranch(c, b);
                return;
            }
            for (const f of b.floors) {
                if (ancestor.type === 'floor' && f.id === ancestor.id) {
                    handleToggleFloor(c, b, f);
                    return;
                }
            }
        }
    }
}

// Delete dialogs
function requestDeleteCenter(center: HealthCenterNode): void {
    deleteTarget.value = {
        level: 'center',
        id: center.id,
        name: center.name,
        url: destroyCenterRoute({ item: center.id }).url,
        warning:
            'Las sucursales asociadas se desvincularán de forma segura sin eliminarse.',
    };
    deleteDialogOpen.value = true;
}

function requestDeleteBranch(
    center: HealthCenterNode,
    branch: BranchNode,
): void {
    deleteTarget.value = {
        level: 'branch',
        id: branch.id,
        name: branch.name,
        url: destroyBranchRoute({
            healthCenter: center.id,
            branch: branch.id,
        }).url,
        warning:
            'Sus pisos y espacios operativos quedarán deshabilitados al eliminarse lógicamente.',
    };
    deleteDialogOpen.value = true;
}

function requestDeleteFloor(
    center: HealthCenterNode,
    branch: BranchNode,
    floor: FloorNode,
): void {
    deleteTarget.value = {
        level: 'floor',
        id: floor.id,
        name: `${floor.code} · ${floor.name}`,
        url: destroyFloorRoute({
            healthCenter: center.id,
            branch: branch.id,
            floor: floor.id,
        }).url,
        warning:
            'Solo puede eliminarse si no contiene espacios operativos ni es la única Planta Baja.',
    };
    deleteDialogOpen.value = true;
}

function requestDeleteSpace(
    center: HealthCenterNode,
    branch: BranchNode,
    floor: FloorNode,
    space: SpaceNode,
): void {
    deleteTarget.value = {
        level: 'space',
        id: space.id,
        name: `${space.code} · ${space.name}`,
        url: destroySpaceRoute({
            healthCenter: center.id,
            branch: branch.id,
            floor: floor.id,
            space: space.id,
        }).url,
        warning:
            'Dejará de aparecer disponible inmediatamente en agendas y asignaciones.',
    };
    deleteDialogOpen.value = true;
}

function confirmDelete(): void {
    if (!deleteTarget.value) {
        return;
    }
    isDeleting.value = true;
    router.delete(deleteTarget.value.url, {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogOpen.value = false;
            deleteTarget.value = null;
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}
</script>

<template>
    <div class="hc-workspace">
        <Head title="Centros de Salud" />

        <!-- Page Header -->
        <header class="hc-header">
            <Heading
                variant="page"
                title="Centros de Salud"
                description="Gestión consolidada de infraestructura hospitalaria: centros, sucursales (con Planta Baja automática), pisos y espacios operativos."
            />

            <div class="hc-header-actions">
                <button
                    type="button"
                    class="btn btn-outline-secondary d-inline-flex align-items-center gap-1"
                    :disabled="isNavigating"
                    @click="reloadWorkspace"
                >
                    <RefreshCw :size="15" aria-hidden="true" />
                    <span>Actualizar</span>
                </button>

                <button
                    v-if="can.create"
                    type="button"
                    class="btn btn-primary d-inline-flex align-items-center gap-1"
                    @click="openCreateCenter"
                >
                    <Plus :size="16" aria-hidden="true" />
                    <span>Nuevo centro</span>
                </button>
            </div>
        </header>

        <!-- Compact KPI Strip -->
        <section class="hc-kpi-grid" aria-label="Resumen de infraestructura">
            <div class="hc-kpi-tile">
                <span class="hc-kpi-label">Centros de salud</span>
                <strong class="hc-kpi-value">{{ stats.totalCenters }}</strong>
                <span class="hc-kpi-sub">{{ stats.activeCenters }} activo(s)</span>
            </div>
            <div class="hc-kpi-tile">
                <span class="hc-kpi-label">Sucursales</span>
                <strong class="hc-kpi-value">{{ stats.totalBranches }}</strong>
                <span class="hc-kpi-sub">{{ stats.activeBranches }} operativa(s)</span>
            </div>
            <div class="hc-kpi-tile">
                <span class="hc-kpi-label">Pisos / niveles</span>
                <strong class="hc-kpi-value">{{ stats.totalFloors }}</strong>
                <span class="hc-kpi-sub">Incluye Planta Baja (PB)</span>
            </div>
            <div class="hc-kpi-tile">
                <span class="hc-kpi-label">Espacios operativos</span>
                <strong class="hc-kpi-value">{{ stats.operationalSpaces }}</strong>
                <span class="hc-kpi-sub">de {{ stats.totalSpaces }} totales</span>
            </div>
            <div
                class="hc-kpi-tile"
                :class="{ 'hc-kpi-tile--warn': stats.blockedSpaces > 0 }"
            >
                <span class="hc-kpi-label">Bloqueados por padre</span>
                <strong class="hc-kpi-value">{{ stats.blockedSpaces }}</strong>
                <span class="hc-kpi-sub">
                    {{
                        stats.blockedSpaces > 0
                            ? 'Inhabilitados en cascada'
                            : 'Sin bloqueos heredados'
                    }}
                </span>
            </div>
        </section>

        <!-- Unified Filter Toolbar -->
        <section class="hc-toolbar" aria-label="Filtros de infraestructura">
            <div class="hc-search-wrap">
                <Search :size="16" class="hc-search-icon" aria-hidden="true" />
                <label for="hc-search-input" class="visually-hidden">
                    Buscar infraestructura
                </label>
                <input
                    id="hc-search-input"
                    v-model="search"
                    type="search"
                    class="form-control hc-search-input"
                    placeholder="Buscar centro, RIF, sucursal, piso o espacio..."
                />
            </div>

            <label for="hc-type-select" class="visually-hidden">
                Tipo de centro
            </label>
            <select
                id="hc-type-select"
                v-model="centerTypeFilter"
                class="form-select hc-filter-select"
            >
                <option value="all">Todos los tipos</option>
                <option
                    v-for="(label, key) in centerTypes"
                    :key="key"
                    :value="key"
                >
                    {{ label }}
                </option>
            </select>

            <label for="hc-status-select" class="visually-hidden">
                Filtrar por estado efectivo
            </label>
            <select
                id="hc-status-select"
                v-model="statusFilter"
                class="form-select hc-filter-select"
            >
                <option value="all">Todos los estados</option>
                <option value="active">Solo activos operativos</option>
                <option value="inactive">Inactivos (propio)</option>
                <option value="blocked">Bloqueados por padre</option>
                <option value="inactive_or_blocked">Inactivos o bloqueados</option>
            </select>
        </section>

        <!-- Master-Detail Workspace -->
        <main class="hc-master-detail">
            <InfrastructureTree
                :centers="centers"
                :selection="selection"
                :loading="isNavigating"
                :can="can"
                @select="handleSelect"
                @create-center="openCreateCenter"
                @create-branch="openCreateBranch"
                @create-floor="openCreateFloor"
            />

            <InfrastructureInspector
                :selection="selection"
                :active-tab="activeTab"
                :selected-space-type="spaceTypeFilter"
                :space-types="spaceTypes"
                :operational-statuses="operationalStatuses"
                :can="can"
                :toggling-key="togglingKey"
                :updating-status-id="updatingStatusId"
                @select="handleSelect"
                @update:active-tab="activeTab = $event"
                @update:selected-space-type="spaceTypeFilter = $event"
                @edit-center="openEditCenter"
                @toggle-center="handleToggleCenter"
                @delete-center="requestDeleteCenter"
                @create-branch="openCreateBranch"
                @edit-branch="openEditBranch"
                @toggle-branch="handleToggleBranch"
                @delete-branch="requestDeleteBranch"
                @create-floor="openCreateFloor"
                @edit-floor="openEditFloor"
                @toggle-floor="handleToggleFloor"
                @delete-floor="requestDeleteFloor"
                @create-space="openCreateSpace"
                @edit-space="openEditSpace"
                @toggle-space="handleToggleSpace"
                @change-space-operational-status="handleSpaceOperationalStatus"
                @delete-space="requestDeleteSpace"
                @reactivate-ancestor="handleReactivateAncestor"
            />
        </main>

        <!-- Contextual Drawers (Sheets) -->
        <HealthCenterFormSheet
            v-model:open="centerSheetOpen"
            :editing="editingCenter"
            :center-types="centerTypes"
        />

        <BranchFormSheet
            v-model:open="branchSheetOpen"
            :center="branchParentCenter"
            :editing="editingBranch"
        />

        <FloorFormSheet
            v-model:open="floorSheetOpen"
            :center="floorParentCenter"
            :branch="floorParentBranch"
            :editing="editingFloor"
        />

        <SpaceFormSheet
            v-model:open="spaceSheetOpen"
            :center="spaceParentCenter"
            :branch="spaceParentBranch"
            :floor="spaceParentFloor"
            :editing="editingSpace"
            :preset-type="spacePresetType"
            :space-types="spaceTypes"
            :operational-statuses="operationalStatuses"
            :room-types="roomTypes"
            :gender-policies="genderPolicies"
            :isolation-types="isolationTypes"
        />

        <!-- Destructive Confirmation Dialog -->
        <DeleteInfrastructureDialog
            v-model:open="deleteDialogOpen"
            :target="deleteTarget"
            :deleting="isDeleting"
            @confirm="confirmDelete"
        />
    </div>
</template>
