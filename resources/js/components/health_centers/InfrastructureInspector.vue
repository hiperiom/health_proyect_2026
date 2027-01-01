<script setup lang="ts">
import {
    Building2,
    ChevronRight,
    Clock,
    ExternalLink,
    Hospital,
    Layers,
    LayoutGrid,
    Lock,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed } from 'vue';
import FloorSpacesPanel from '@/components/health_centers/FloorSpacesPanel.vue';
import InfrastructureStatusBadge from '@/components/health_centers/InfrastructureStatusBadge.vue';
import { RichTextContent } from '@/components/ui/rich-text';
import {
    resolveGoogleMapsEmbedUrl,
    resolveGoogleMapsExternalUrl,
} from '@/lib/googleMaps';
import type {
    BlockingAncestor,
    BranchNode,
    FloorNode,
    HealthCenterNode,
    InfrastructurePermissions,
    OperationalStatusOption,
    SelectionTarget,
    SpaceNode,
    SpaceOperationalStatusValue,
    SpaceTypeOption,
    SpaceTypeValue,
} from '@/types/health_centers';

const props = defineProps<{
    selection: SelectionTarget | null;
    activeTab: string;
    selectedSpaceType: string;
    spaceTypes: SpaceTypeOption[];
    operationalStatuses: OperationalStatusOption[];
    can: InfrastructurePermissions;
    togglingKey: string | null;
    updatingStatusId: number | null;
}>();

const emit = defineEmits<{
    select: [target: SelectionTarget];
    'update:activeTab': [tab: string];
    'update:selectedSpaceType': [value: string];
    editCenter: [center: HealthCenterNode];
    toggleCenter: [center: HealthCenterNode];
    deleteCenter: [center: HealthCenterNode];
    createBranch: [center: HealthCenterNode];
    editBranch: [center: HealthCenterNode, branch: BranchNode];
    toggleBranch: [center: HealthCenterNode, branch: BranchNode];
    deleteBranch: [center: HealthCenterNode, branch: BranchNode];
    createFloor: [center: HealthCenterNode, branch: BranchNode];
    editFloor: [center: HealthCenterNode, branch: BranchNode, floor: FloorNode];
    toggleFloor: [center: HealthCenterNode, branch: BranchNode, floor: FloorNode];
    deleteFloor: [center: HealthCenterNode, branch: BranchNode, floor: FloorNode];
    createSpace: [
        center: HealthCenterNode,
        branch: BranchNode,
        floor: FloorNode,
        presetType?: SpaceTypeValue,
    ];
    editSpace: [
        center: HealthCenterNode,
        branch: BranchNode,
        floor: FloorNode,
        space: SpaceNode,
    ];
    toggleSpace: [
        center: HealthCenterNode,
        branch: BranchNode,
        floor: FloorNode,
        space: SpaceNode,
    ];
    changeSpaceOperationalStatus: [
        center: HealthCenterNode,
        branch: BranchNode,
        floor: FloorNode,
        space: SpaceNode,
        status: SpaceOperationalStatusValue,
    ];
    deleteSpace: [
        center: HealthCenterNode,
        branch: BranchNode,
        floor: FloorNode,
        space: SpaceNode,
    ];
    reactivateAncestor: [ancestor: BlockingAncestor];
}>();

const currentStatus = computed(() => {
    if (!props.selection) {
        return null;
    }
    if (props.selection.level === 'center') {
        return {
            is_active: props.selection.center.is_active,
            effectiveStatus: props.selection.center.effectiveStatus,
            blockingAncestor: props.selection.center.blockingAncestor,
            toggleKey: `center:${props.selection.center.id}`,
            name: props.selection.center.name,
            subtitle: props.selection.center.centerTypeLabel,
        };
    }
    if (props.selection.level === 'branch') {
        return {
            is_active: props.selection.branch.is_active,
            effectiveStatus: props.selection.branch.effectiveStatus,
            blockingAncestor: props.selection.branch.blockingAncestor,
            toggleKey: `branch:${props.selection.branch.id}`,
            name: props.selection.branch.name,
            subtitle: props.selection.branch.code
                ? `Sucursal · ${props.selection.branch.code}`
                : 'Sucursal',
        };
    }
    return {
        is_active: props.selection.floor.is_active,
        effectiveStatus: props.selection.floor.effectiveStatus,
        blockingAncestor: props.selection.floor.blockingAncestor,
        toggleKey: `floor:${props.selection.floor.id}`,
        name: props.selection.floor.name,
        subtitle: `Nivel ${props.selection.floor.code} · Orden ${props.selection.floor.floor_order}`,
    };
});

const allScopedSpaces = computed<SpaceNode[]>(() => {
    if (!props.selection) {
        return [];
    }
    if (props.selection.level === 'floor') {
        return props.selection.floor.spaces;
    }
    if (props.selection.level === 'branch') {
        return props.selection.branch.floors.flatMap((f) => f.spaces);
    }
    return props.selection.center.branches.flatMap((b) =>
        b.floors.flatMap((f) => f.spaces),
    );
});

const mapUrl = computed<string | null>(() => {
    if (!props.selection) {
        return null;
    }
    if (props.selection.level === 'center') {
        return props.selection.center.google_maps_url;
    }
    if (props.selection.level === 'branch') {
        return props.selection.branch.google_maps_url;
    }
    return null;
});

const mapEmbedUrl = computed(() => resolveGoogleMapsEmbedUrl(mapUrl.value));
const mapExternalUrl = computed(() => resolveGoogleMapsExternalUrl(mapUrl.value));

const availableTabs = computed(() => {
    if (!props.selection) {
        return [];
    }
    if (props.selection.level === 'center') {
        return [
            { id: 'summary', label: 'Resumen' },
            {
                id: 'branches',
                label: `Sucursales (${props.selection.center.branchesCount})`,
            },
            {
                id: 'spaces',
                label: `Espacios (${props.selection.center.spacesCount})`,
            },
        ];
    }
    if (props.selection.level === 'branch') {
        return [
            { id: 'summary', label: 'Resumen' },
            {
                id: 'floors',
                label: `Pisos (${props.selection.branch.floorsCount})`,
            },
            {
                id: 'spaces',
                label: `Espacios (${props.selection.branch.spacesCount})`,
            },
        ];
    }
    return [
        {
            id: 'spaces',
            label: `Espacios (${props.selection.floor.spacesCount})`,
        },
        { id: 'summary', label: 'Resumen del piso' },
    ];
});

const resolvedTab = computed<string>(() => {
    const ids = availableTabs.value.map((t) => t.id);
    if (ids.includes(props.activeTab)) {
        return props.activeTab;
    }
    return ids[0] ?? 'summary';
});

function ancestorTypeLabel(type: BlockingAncestor['type']): string {
    if (type === 'health_center') {
        return 'el centro de salud';
    }
    if (type === 'branch') {
        return 'la sucursal';
    }
    return 'el piso';
}

function findSpaceContext(space: SpaceNode): {
    center: HealthCenterNode;
    branch: BranchNode;
    floor: FloorNode;
} | null {
    if (!props.selection) {
        return null;
    }
    const center = props.selection.center;
    const branch = center.branches.find((b) => b.id === space.ambulatory_id);
    const floor = branch?.floors.find((f) => f.id === space.branch_floor_id);
    if (!branch || !floor) {
        return null;
    }
    return { center, branch, floor };
}

function handleToggleCurrent(): void {
    if (!props.selection) {
        return;
    }
    if (props.selection.level === 'center') {
        emit('toggleCenter', props.selection.center);
    } else if (props.selection.level === 'branch') {
        emit('toggleBranch', props.selection.center, props.selection.branch);
    } else {
        emit(
            'toggleFloor',
            props.selection.center,
            props.selection.branch,
            props.selection.floor,
        );
    }
}

function handleEditCurrent(): void {
    if (!props.selection) {
        return;
    }
    if (props.selection.level === 'center') {
        emit('editCenter', props.selection.center);
    } else if (props.selection.level === 'branch') {
        emit('editBranch', props.selection.center, props.selection.branch);
    } else {
        emit(
            'editFloor',
            props.selection.center,
            props.selection.branch,
            props.selection.floor,
        );
    }
}

function handleDeleteCurrent(): void {
    if (!props.selection) {
        return;
    }
    if (props.selection.level === 'center') {
        emit('deleteCenter', props.selection.center);
    } else if (props.selection.level === 'branch') {
        emit('deleteBranch', props.selection.center, props.selection.branch);
    } else {
        emit(
            'deleteFloor',
            props.selection.center,
            props.selection.branch,
            props.selection.floor,
        );
    }
}

function forwardCreateSpace(presetType?: SpaceTypeValue): void {
    if (!props.selection) {
        return;
    }
    if (props.selection.level === 'floor') {
        emit(
            'createSpace',
            props.selection.center,
            props.selection.branch,
            props.selection.floor,
            presetType,
        );
    } else if (
        props.selection.level === 'branch' &&
        props.selection.branch.floors.length > 0
    ) {
        emit(
            'createSpace',
            props.selection.center,
            props.selection.branch,
            props.selection.branch.floors[0],
            presetType,
        );
    }
}
</script>

<template>
    <section
        class="hc-panel hc-inspector-panel"
        aria-label="Panel inspector de infraestructura"
    >
        <!-- Empty Selection State -->
        <div v-if="!selection || !currentStatus" class="hc-empty">
            <Hospital :size="40" class="text-body-secondary" aria-hidden="true" />
            <h2 class="clinic-text-title fw-semibold text-body mb-0">
                Selecciona un nodo en el árbol
            </h2>
            <p class="clinic-text-sm mb-0" style="max-width: 28rem">
                Inspecciona un centro de salud, sucursal o piso para gestionar
                su estructura, pisos, espacios operativos y estado de bloqueo en
                cascada.
            </p>
        </div>

        <template v-else>
            <!-- Inspector Header -->
            <div class="p-3 p-md-4 border-bottom border-secondary-subtle d-flex flex-column gap-3">
                <!-- Hierarchy Breadcrumb -->
                <nav class="hc-breadcrumb" aria-label="Ruta jerárquica">
                    <button
                        type="button"
                        class="hc-breadcrumb-btn"
                        @click="
                            emit('select', {
                                level: 'center',
                                center: selection.center,
                            })
                        "
                    >
                        {{ selection.center.name }}
                    </button>

                    <template
                        v-if="
                            selection.level === 'branch' ||
                            selection.level === 'floor'
                        "
                    >
                        <ChevronRight :size="13" aria-hidden="true" />
                        <button
                            type="button"
                            class="hc-breadcrumb-btn"
                            @click="
                                emit('select', {
                                    level: 'branch',
                                    center: selection.center,
                                    branch: selection.branch,
                                })
                            "
                        >
                            {{ selection.branch.name }}
                        </button>
                    </template>

                    <template v-if="selection.level === 'floor'">
                        <ChevronRight :size="13" aria-hidden="true" />
                        <span class="fw-semibold text-body px-1">
                            {{ selection.floor.code }} ·
                            {{ selection.floor.name }}
                        </span>
                    </template>
                </nav>

                <!-- Title + Actions -->
                <div
                    class="d-flex flex-column flex-md-row align-items-md-start justify-content-between gap-3"
                >
                    <div class="d-flex flex-column gap-1 min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <h2
                                class="clinic-text-section fw-semibold text-body mb-0"
                            >
                                {{ currentStatus.name }}
                            </h2>
                            <InfrastructureStatusBadge
                                :effective-status="currentStatus.effectiveStatus"
                                :blocking-ancestor="
                                    currentStatus.blockingAncestor
                                "
                            />
                        </div>
                        <span class="clinic-text-sm text-body-secondary">
                            {{ currentStatus.subtitle }}
                        </span>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="d-flex align-items-center gap-2 px-2 py-1 rounded-3 border border-secondary-subtle">
                            <button
                                type="button"
                                role="switch"
                                class="hc-switch"
                                :class="{
                                    'hc-switch--on': currentStatus.is_active,
                                }"
                                :aria-checked="currentStatus.is_active"
                                :aria-label="
                                    currentStatus.is_active
                                        ? `Desactivar ${currentStatus.name}`
                                        : `Activar ${currentStatus.name}`
                                "
                                :disabled="
                                    !can.update ||
                                    togglingKey === currentStatus.toggleKey
                                "
                                @click="handleToggleCurrent"
                            >
                                <span class="hc-switch-thumb" />
                            </button>
                            <span class="clinic-text-xs fw-semibold text-body">
                                {{
                                    currentStatus.is_active
                                        ? 'Propio: Activo'
                                        : 'Propio: Inactivo'
                                }}
                            </span>
                        </div>

                        <button
                            v-if="can.update"
                            type="button"
                            class="hc-icon-btn"
                            :aria-label="`Editar ${currentStatus.name}`"
                            title="Editar"
                            @click="handleEditCurrent"
                        >
                            <Pencil :size="15" aria-hidden="true" />
                        </button>

                        <button
                            v-if="can.delete"
                            type="button"
                            class="hc-icon-btn hc-icon-btn--danger"
                            :aria-label="`Eliminar ${currentStatus.name}`"
                            title="Eliminar"
                            @click="handleDeleteCurrent"
                        >
                            <Trash2 :size="15" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <!-- Actionable Blocked-by-Ancestor Banner -->
                <Transition name="hc-panel">
                    <div
                        v-if="currentStatus.blockingAncestor"
                        class="hc-blocked-banner"
                        role="alert"
                    >
                        <div class="d-flex align-items-start gap-2 min-w-0">
                            <Lock
                                :size="18"
                                class="flex-shrink-0 mt-1"
                                aria-hidden="true"
                            />
                            <div class="d-flex flex-column">
                                <span class="fw-semibold clinic-text-sm">
                                    Inactivo por padre desactivado
                                </span>
                                <span class="clinic-text-xs">
                                    Este nivel y sus descendientes no pueden
                                    utilizarse ni aparecer como seleccionables
                                    porque
                                    {{
                                        ancestorTypeLabel(
                                            currentStatus.blockingAncestor.type,
                                        )
                                    }}
                                    <strong
                                        >«{{
                                            currentStatus.blockingAncestor.name
                                        }}»</strong
                                    >
                                    está desactivado. Los estados individuales
                                    se preservan intactos.
                                </span>
                            </div>
                        </div>
                        <button
                            v-if="can.update"
                            type="button"
                            class="btn btn-sm btn-warning flex-shrink-0"
                            @click="
                                emit(
                                    'reactivateAncestor',
                                    currentStatus.blockingAncestor,
                                )
                            "
                        >
                            Reactivar padre
                        </button>
                    </div>
                </Transition>

                <!-- Contextual Tabs -->
                <div class="hc-tabs" role="tablist" aria-label="Secciones del inspector">
                    <button
                        v-for="tab in availableTabs"
                        :key="tab.id"
                        type="button"
                        role="tab"
                        class="hc-tab-btn"
                        :class="{ 'hc-tab-btn--active': resolvedTab === tab.id }"
                        :aria-selected="resolvedTab === tab.id"
                        @click="emit('update:activeTab', tab.id)"
                    >
                        {{ tab.label }}
                    </button>
                </div>
            </div>

            <!-- Inspector Body -->
            <div class="p-3 p-md-4">
                <Transition name="hc-panel" mode="out-in">
                    <!-- TAB: SUMMARY -->
                    <div
                        v-if="resolvedTab === 'summary'"
                        :key="`summary-${selection.level}-${currentStatus.name}`"
                        class="d-flex flex-column gap-3"
                    >
                        <template v-if="selection.level === 'center'">
                            <img
                                v-if="selection.center.imageUrl"
                                :src="selection.center.imageUrl"
                                :alt="selection.center.name"
                                class="hc-image-preview"
                            />
                            <div
                                class="row g-3"
                            >
                                <div class="col-6 col-md-3">
                                    <div class="hc-subcard">
                                        <span class="hc-kpi-label d-block">Sucursales</span>
                                        <strong class="hc-kpi-value">{{ selection.center.branchesCount }}</strong>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="hc-subcard">
                                        <span class="hc-kpi-label d-block">Pisos</span>
                                        <strong class="hc-kpi-value">{{ selection.center.floorsCount }}</strong>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="hc-subcard">
                                        <span class="hc-kpi-label d-block">Espacios activos</span>
                                        <strong class="hc-kpi-value">{{ selection.center.operationalSpacesCount }}</strong>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="hc-subcard">
                                        <span class="hc-kpi-label d-block">Bloqueados</span>
                                        <strong class="hc-kpi-value">{{ selection.center.blockedSpacesCount }}</strong>
                                    </div>
                                </div>
                            </div>

                            <div class="hc-subcard d-flex flex-wrap gap-3 clinic-text-sm">
                                <span v-if="selection.center.tax_id" class="font-monospace">
                                    RIF: {{ selection.center.tax_id }}
                                </span>
                                <span v-if="selection.center.phone" class="d-inline-flex align-items-center gap-1 clinic-tabular">
                                    <Phone :size="14" class="text-primary" aria-hidden="true" />
                                    {{ selection.center.phone }}
                                </span>
                                <span v-if="selection.center.email" class="d-inline-flex align-items-center gap-1">
                                    <Mail :size="14" class="text-primary" aria-hidden="true" />
                                    {{ selection.center.email }}
                                </span>
                            </div>

                            <div class="hc-subcard">
                                <h3 class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-2">
                                    Descripción institucional
                                </h3>
                                <RichTextContent
                                    :content="selection.center.description"
                                    empty-text="Sin descripción registrada."
                                    compact
                                />
                            </div>
                        </template>

                        <template v-else-if="selection.level === 'branch'">
                            <img
                                v-if="selection.branch.imageUrl"
                                :src="selection.branch.imageUrl"
                                :alt="selection.branch.name"
                                class="hc-image-preview"
                            />
                            <div class="row g-3">
                                <div class="col-6 col-md-4">
                                    <div class="hc-subcard">
                                        <span class="hc-kpi-label d-block">Pisos</span>
                                        <strong class="hc-kpi-value">{{ selection.branch.floorsCount }}</strong>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4">
                                    <div class="hc-subcard">
                                        <span class="hc-kpi-label d-block">Espacios operativos</span>
                                        <strong class="hc-kpi-value">{{ selection.branch.operationalSpacesCount }}</strong>
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <div class="hc-subcard">
                                        <span class="hc-kpi-label d-block">Bloqueados por padre</span>
                                        <strong class="hc-kpi-value">{{ selection.branch.blockedSpacesCount }}</strong>
                                    </div>
                                </div>
                            </div>
                            <div
                                v-if="selection.branch.operatingHoursLabel"
                                class="hc-subcard d-flex flex-wrap align-items-center gap-2 clinic-text-sm"
                            >
                                <Clock
                                    :size="15"
                                    class="text-primary flex-shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="text-body-secondary">
                                    Horario de atención:
                                </span>
                                <strong class="text-body clinic-tabular">
                                    {{ selection.branch.operatingHoursLabel }}
                                </strong>
                            </div>
                            <div class="hc-subcard">
                                <h3 class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-2">
                                    Descripción de la sucursal
                                </h3>
                                <RichTextContent
                                    :content="selection.branch.description"
                                    empty-text="Sin descripción registrada."
                                    compact
                                />
                            </div>
                        </template>

                        <template v-else>
                            <div class="hc-subcard d-flex flex-column gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span v-if="selection.floor.is_ground_floor" class="hc-pb-badge">
                                        PB · Planta Baja automática
                                    </span>
                                    <span class="clinic-text-sm text-body-secondary clinic-tabular">
                                        Orden vertical: {{ selection.floor.floor_order }}
                                    </span>
                                </div>
                                <p class="clinic-text-sm text-body mb-0">
                                    {{
                                        selection.floor.description ||
                                        'Sin observaciones adicionales para este nivel.'
                                    }}
                                </p>
                            </div>
                        </template>

                        <!-- Map preview for center or branch -->
                        <div v-if="mapUrl" class="hc-subcard d-flex flex-column gap-2">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="clinic-text-xs fw-semibold text-uppercase text-body-secondary d-inline-flex align-items-center gap-1">
                                    <MapPin :size="14" class="text-primary" aria-hidden="true" />
                                    Ubicación geográfica
                                </span>
                                <a
                                    v-if="mapExternalUrl"
                                    :href="mapExternalUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="clinic-text-xs fw-semibold d-inline-flex align-items-center gap-1"
                                >
                                    <span>Abrir en Google Maps</span>
                                    <ExternalLink :size="13" aria-hidden="true" />
                                </a>
                            </div>
                            <iframe
                                v-if="mapEmbedUrl"
                                :src="mapEmbedUrl"
                                :title="`Mapa de ${currentStatus.name}`"
                                class="hc-map-frame"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade"
                            />
                        </div>
                    </div>

                    <!-- TAB: BRANCHES (Center level) -->
                    <div
                        v-else-if="
                            resolvedTab === 'branches' &&
                            selection.level === 'center'
                        "
                        key="branches-tab"
                        class="d-flex flex-column gap-3"
                    >
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <p class="clinic-text-sm text-body-secondary mb-0">
                                Cada sucursal nueva genera automáticamente su
                                <strong>Planta Baja (PB / orden 0)</strong>.
                            </p>
                            <button
                                v-if="can.create"
                                type="button"
                                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                                @click="emit('createBranch', selection.center)"
                            >
                                <Plus :size="15" aria-hidden="true" />
                                <span>Nueva sucursal</span>
                            </button>
                        </div>

                        <div
                            v-if="selection.center.branches.length === 0"
                            class="hc-subcard hc-empty"
                        >
                            <Building2 :size="28" class="text-body-secondary" aria-hidden="true" />
                            <p class="fw-semibold text-body mb-0">
                                Este centro opera como sede única
                            </p>
                            <p class="clinic-text-sm mb-2">
                                Crea una sucursal para habilitar sus pisos y
                                espacios operativos.
                            </p>
                            <button
                                v-if="can.create"
                                type="button"
                                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                @click="emit('createBranch', selection.center)"
                            >
                                <Plus :size="14" aria-hidden="true" />
                                <span>Crear primera sucursal</span>
                            </button>
                        </div>

                        <div v-else class="hc-space-grid">
                            <article
                                v-for="branch in selection.center.branches"
                                :key="branch.uuid"
                                class="hc-space-card"
                                :class="{
                                    'hc-space-card--blocked':
                                        branch.isBlockedByAncestor,
                                    'hc-space-card--inactive':
                                        !branch.isBlockedByAncestor &&
                                        !branch.is_active,
                                }"
                            >
                                <div class="d-flex align-items-start justify-content-between gap-2">
                                    <div class="d-flex flex-column min-w-0">
                                        <button
                                            type="button"
                                            class="btn btn-link p-0 text-start fw-semibold text-decoration-none clinic-text-base"
                                            @click="
                                                emit('select', {
                                                    level: 'branch',
                                                    center: selection.center,
                                                    branch,
                                                })
                                            "
                                        >
                                            {{ branch.name }}
                                        </button>
                                        <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                            {{ branch.floorsCount }} piso(s) ·
                                            {{ branch.spacesCount }} espacio(s)
                                        </span>
                                        <span
                                            v-if="branch.operatingHoursLabel"
                                            class="d-inline-flex align-items-center gap-1 clinic-text-xs text-body-secondary clinic-tabular mt-1"
                                        >
                                            <Clock
                                                :size="12"
                                                class="text-primary flex-shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span>{{ branch.operatingHoursLabel }}</span>
                                        </span>
                                    </div>
                                    <InfrastructureStatusBadge
                                        :effective-status="
                                            branch.effectiveStatus
                                        "
                                        :blocking-ancestor="
                                            branch.blockingAncestor
                                        "
                                        compact
                                    />
                                </div>

                                <div class="d-flex align-items-center justify-content-between gap-2 pt-2 border-top border-secondary-subtle">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary"
                                        @click="
                                            emit('select', {
                                                level: 'branch',
                                                center: selection.center,
                                                branch,
                                            })
                                        "
                                    >
                                        Abrir pisos y espacios
                                    </button>

                                    <div class="d-flex align-items-center gap-2">
                                        <button
                                            type="button"
                                            role="switch"
                                            class="hc-switch"
                                            :class="{
                                                'hc-switch--on':
                                                    branch.is_active,
                                            }"
                                            :aria-checked="branch.is_active"
                                            :aria-label="
                                                branch.is_active
                                                    ? `Desactivar ${branch.name}`
                                                    : `Activar ${branch.name}`
                                            "
                                            :disabled="
                                                !can.update ||
                                                togglingKey ===
                                                    `branch:${branch.id}`
                                            "
                                            @click="
                                                emit(
                                                    'toggleBranch',
                                                    selection.center,
                                                    branch,
                                                )
                                            "
                                        >
                                            <span class="hc-switch-thumb" />
                                        </button>
                                        <button
                                            v-if="can.update"
                                            type="button"
                                            class="hc-icon-btn"
                                            :aria-label="`Editar ${branch.name}`"
                                            @click="
                                                emit(
                                                    'editBranch',
                                                    selection.center,
                                                    branch,
                                                )
                                            "
                                        >
                                            <Pencil :size="14" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </div>

                    <!-- TAB: FLOORS (Branch level) -->
                    <div
                        v-else-if="
                            resolvedTab === 'floors' &&
                            selection.level === 'branch'
                        "
                        key="floors-tab"
                        class="d-flex flex-column gap-3"
                    >
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <p class="clinic-text-sm text-body-secondary mb-0">
                                Niveles ordenados verticalmente (sótanos con
                                orden negativo, PB en 0).
                            </p>
                            <button
                                v-if="can.create"
                                type="button"
                                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                                @click="
                                    emit(
                                        'createFloor',
                                        selection.center,
                                        selection.branch,
                                    )
                                "
                            >
                                <Plus :size="15" aria-hidden="true" />
                                <span>Nuevo piso</span>
                            </button>
                        </div>

                        <div class="hc-space-grid">
                            <article
                                v-for="floor in selection.branch.floors"
                                :key="floor.uuid"
                                class="hc-space-card"
                                :class="{
                                    'hc-space-card--blocked':
                                        floor.isBlockedByAncestor,
                                    'hc-space-card--inactive':
                                        !floor.isBlockedByAncestor &&
                                        !floor.is_active,
                                }"
                            >
                                <div class="d-flex align-items-start justify-content-between gap-2">
                                    <div class="d-flex flex-column gap-1 min-w-0">
                                        <div class="d-flex align-items-center gap-2">
                                            <span
                                                :class="
                                                    floor.is_ground_floor
                                                        ? 'hc-pb-badge'
                                                        : 'font-monospace clinic-text-xs fw-semibold text-body-secondary'
                                                "
                                            >
                                                {{ floor.code }}
                                            </span>
                                            <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                                Orden {{ floor.floor_order }}
                                            </span>
                                        </div>
                                        <button
                                            type="button"
                                            class="btn btn-link p-0 text-start fw-semibold text-decoration-none clinic-text-base"
                                            @click="
                                                emit('select', {
                                                    level: 'floor',
                                                    center: selection.center,
                                                    branch: selection.branch,
                                                    floor,
                                                })
                                            "
                                        >
                                            {{ floor.name }}
                                        </button>
                                        <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                            {{ floor.spacesCount }} espacio(s) ·
                                            {{ floor.operationalSpacesCount }}
                                            operativo(s)
                                        </span>
                                    </div>
                                    <InfrastructureStatusBadge
                                        :effective-status="
                                            floor.effectiveStatus
                                        "
                                        :blocking-ancestor="
                                            floor.blockingAncestor
                                        "
                                        compact
                                    />
                                </div>

                                <div class="d-flex align-items-center justify-content-between gap-2 pt-2 border-top border-secondary-subtle">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                        @click="
                                            emit('select', {
                                                level: 'floor',
                                                center: selection.center,
                                                branch: selection.branch,
                                                floor,
                                            })
                                        "
                                    >
                                        <LayoutGrid :size="14" aria-hidden="true" />
                                        <span>Ver espacios</span>
                                    </button>

                                    <div class="d-flex align-items-center gap-2">
                                        <button
                                            type="button"
                                            role="switch"
                                            class="hc-switch"
                                            :class="{
                                                'hc-switch--on':
                                                    floor.is_active,
                                            }"
                                            :aria-checked="floor.is_active"
                                            :aria-label="
                                                floor.is_active
                                                    ? `Desactivar ${floor.name}`
                                                    : `Activar ${floor.name}`
                                            "
                                            :disabled="
                                                !can.update ||
                                                togglingKey ===
                                                    `floor:${floor.id}`
                                            "
                                            @click="
                                                emit(
                                                    'toggleFloor',
                                                    selection.center,
                                                    selection.branch,
                                                    floor,
                                                )
                                            "
                                        >
                                            <span class="hc-switch-thumb" />
                                        </button>
                                        <button
                                            v-if="can.update"
                                            type="button"
                                            class="hc-icon-btn"
                                            :aria-label="`Editar ${floor.name}`"
                                            @click="
                                                emit(
                                                    'editFloor',
                                                    selection.center,
                                                    selection.branch,
                                                    floor,
                                                )
                                            "
                                        >
                                            <Pencil :size="14" aria-hidden="true" />
                                        </button>
                                        <button
                                            v-if="can.delete"
                                            type="button"
                                            class="hc-icon-btn hc-icon-btn--danger"
                                            :aria-label="`Eliminar ${floor.name}`"
                                            @click="
                                                emit(
                                                    'deleteFloor',
                                                    selection.center,
                                                    selection.branch,
                                                    floor,
                                                )
                                            "
                                        >
                                            <Trash2 :size="14" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </div>

                    <!-- TAB: SPACES (Center, Branch, or Floor level) -->
                    <div v-else key="spaces-tab">
                        <FloorSpacesPanel
                            :spaces="allScopedSpaces"
                            :space-types="spaceTypes"
                            :operational-statuses="operationalStatuses"
                            :selected-space-type="selectedSpaceType"
                            :can="can"
                            :toggling-key="togglingKey"
                            :updating-status-id="updatingStatusId"
                            :show-create-button="
                                selection.level === 'floor' ||
                                (selection.level === 'branch' &&
                                    selection.branch.floors.length > 0)
                            "
                            :empty-title="
                                selection.level === 'floor'
                                    ? `Sin espacios en ${selection.floor.name}`
                                    : 'Sin espacios operativos en esta selección'
                            "
                            :empty-hint="
                                selection.level === 'floor'
                                    ? 'Registra habitaciones, consultorios, quirófanos, cubículos o laboratorios en este nivel.'
                                    : 'Selecciona un piso en el árbol para agregar nuevos espacios.'
                            "
                            @update:selected-space-type="
                                emit('update:selectedSpaceType', $event)
                            "
                            @create="forwardCreateSpace"
                            @edit="
                                (space) => {
                                    const ctx = findSpaceContext(space);
                                    if (ctx) {
                                        emit(
                                            'editSpace',
                                            ctx.center,
                                            ctx.branch,
                                            ctx.floor,
                                            space,
                                        );
                                    }
                                }
                            "
                            @toggle-active="
                                (space) => {
                                    const ctx = findSpaceContext(space);
                                    if (ctx) {
                                        emit(
                                            'toggleSpace',
                                            ctx.center,
                                            ctx.branch,
                                            ctx.floor,
                                            space,
                                        );
                                    }
                                }
                            "
                            @change-operational-status="
                                (space, status) => {
                                    const ctx = findSpaceContext(space);
                                    if (ctx) {
                                        emit(
                                            'changeSpaceOperationalStatus',
                                            ctx.center,
                                            ctx.branch,
                                            ctx.floor,
                                            space,
                                            status,
                                        );
                                    }
                                }
                            "
                            @delete="
                                (space) => {
                                    const ctx = findSpaceContext(space);
                                    if (ctx) {
                                        emit(
                                            'deleteSpace',
                                            ctx.center,
                                            ctx.branch,
                                            ctx.floor,
                                            space,
                                        );
                                    }
                                }
                            "
                        />
                    </div>
                </Transition>
            </div>
        </template>
    </section>
</template>
