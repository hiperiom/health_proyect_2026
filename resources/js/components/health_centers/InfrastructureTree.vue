<script setup lang="ts">
import {
    Building2,
    ChevronRight,
    Hospital,
    Layers,
    Plus,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import InfrastructureStatusBadge from '@/components/health_centers/InfrastructureStatusBadge.vue';
import type {
    BranchNode,
    FloorNode,
    HealthCenterNode,
    InfrastructurePermissions,
    SelectionTarget,
} from '@/types/health_centers';

const props = defineProps<{
    centers: HealthCenterNode[];
    selection: SelectionTarget | null;
    loading: boolean;
    can: InfrastructurePermissions;
}>();

const emit = defineEmits<{
    select: [target: SelectionTarget];
    createCenter: [];
    createBranch: [center: HealthCenterNode];
    createFloor: [center: HealthCenterNode, branch: BranchNode];
}>();

const expandedCenters = ref<Set<number>>(new Set());
const expandedBranches = ref<Set<number>>(new Set());

watch(
    () => props.centers,
    (list) => {
        // Expand centers with branches on first load or when current selection needs visibility
        if (expandedCenters.value.size === 0 && list.length > 0) {
            for (const c of list.slice(0, 3)) {
                expandedCenters.value.add(c.id);
                if (c.branches.length > 0) {
                    expandedBranches.value.add(c.branches[0].id);
                }
            }
        }
    },
    { immediate: true },
);

watch(
    () => props.selection,
    (target) => {
        if (!target) {
            return;
        }
        expandedCenters.value.add(target.center.id);
        if (target.level === 'branch' || target.level === 'floor') {
            expandedBranches.value.add(target.branch.id);
        }
    },
    { immediate: true },
);

function toggleCenter(id: number): void {
    const next = new Set(expandedCenters.value);
    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }
    expandedCenters.value = next;
}

function toggleBranch(id: number): void {
    const next = new Set(expandedBranches.value);
    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }
    expandedBranches.value = next;
}

function isCenterSelected(center: HealthCenterNode): boolean {
    return (
        props.selection?.level === 'center' &&
        props.selection.center.id === center.id
    );
}

function isBranchSelected(branch: BranchNode): boolean {
    return (
        props.selection?.level === 'branch' &&
        props.selection.branch.id === branch.id
    );
}

function isFloorSelected(floor: FloorNode): boolean {
    return (
        props.selection?.level === 'floor' &&
        props.selection.floor.id === floor.id
    );
}

function rowStateClass(
    selected: boolean,
    isActive: boolean,
    isBlocked: boolean,
): string[] {
    const classes: string[] = [];
    if (selected) {
        classes.push('hc-tree-row--selected');
    }
    if (isBlocked) {
        classes.push('hc-tree-row--blocked');
    } else if (!isActive) {
        classes.push('hc-tree-row--inactive');
    }
    return classes;
}

function iconStateClass(isActive: boolean, isBlocked: boolean): string {
    if (isBlocked) {
        return 'hc-tree-node-icon--blocked';
    }
    if (!isActive) {
        return 'hc-tree-node-icon--inactive';
    }
    return '';
}
</script>

<template>
    <aside
        class="hc-panel hc-tree-panel"
        aria-label="Árbol jerárquico de infraestructura"
    >
        <div class="hc-panel-head">
            <div class="d-flex flex-column">
                <h2 class="clinic-text-title fw-semibold mb-0">
                    Estructura jerárquica
                </h2>
                <span class="clinic-text-xs text-body-secondary">
                    Centro → Sucursal → Piso
                </span>
            </div>
            <button
                v-if="can.create"
                type="button"
                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                @click="emit('createCenter')"
            >
                <Plus :size="15" aria-hidden="true" />
                <span>Centro</span>
            </button>
        </div>

        <div class="hc-tree-scroll" :aria-busy="loading">
            <!-- Loading Skeleton -->
            <div v-if="loading" class="d-flex flex-column gap-2 p-2">
                <div
                    v-for="idx in 5"
                    :key="idx"
                    class="hc-skeleton"
                    style="height: 2.75rem; width: 100%"
                />
            </div>

            <!-- Empty State -->
            <div v-else-if="centers.length === 0" class="hc-empty">
                <Hospital :size="32" class="text-body-secondary" aria-hidden="true" />
                <p class="fw-semibold mb-0 text-body">
                    Sin centros coincidentes
                </p>
                <p class="clinic-text-sm mb-2">
                    Ajusta la búsqueda o filtros, o registra un nuevo centro de
                    salud raíz.
                </p>
                <button
                    v-if="can.create"
                    type="button"
                    class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                    @click="emit('createCenter')"
                >
                    <Plus :size="15" aria-hidden="true" />
                    <span>Crear centro de salud</span>
                </button>
            </div>

            <!-- Hierarchy Tree -->
            <div v-else class="d-flex flex-column gap-2">
                <div
                    v-for="center in centers"
                    :key="center.uuid"
                    class="hc-tree-group"
                >
                    <!-- Level 1: Health Center -->
                    <div
                        class="hc-tree-row"
                        :class="
                            rowStateClass(
                                isCenterSelected(center),
                                center.is_active,
                                center.isBlockedByAncestor,
                            )
                        "
                    >
                        <button
                            type="button"
                            class="hc-tree-expand-btn"
                            :aria-expanded="expandedCenters.has(center.id)"
                            :aria-label="
                                expandedCenters.has(center.id)
                                    ? `Contraer ${center.name}`
                                    : `Expandir ${center.name}`
                            "
                            @click="toggleCenter(center.id)"
                        >
                            <ChevronRight
                                :size="16"
                                class="hc-tree-chevron"
                                :class="{
                                    'hc-tree-chevron--open':
                                        expandedCenters.has(center.id),
                                }"
                                aria-hidden="true"
                            />
                        </button>

                        <button
                            type="button"
                            class="hc-tree-select-btn"
                            :aria-current="
                                isCenterSelected(center) ? 'true' : undefined
                            "
                            @click="emit('select', { level: 'center', center })"
                        >
                            <span
                                class="hc-tree-node-icon"
                                :class="
                                    iconStateClass(
                                        center.is_active,
                                        center.isBlockedByAncestor,
                                    )
                                "
                            >
                                <Hospital :size="16" aria-hidden="true" />
                            </span>
                            <span class="hc-tree-node-copy">
                                <span class="hc-tree-node-title">{{
                                    center.name
                                }}</span>
                                <span class="hc-tree-node-meta">
                                    <span>{{ center.branchesCount }} suc.</span>
                                    <span>·</span>
                                    <span>{{ center.spacesCount }} esp.</span>
                                    <InfrastructureStatusBadge
                                        v-if="
                                            center.effectiveStatus !== 'active'
                                        "
                                        :effective-status="
                                            center.effectiveStatus
                                        "
                                        :blocking-ancestor="
                                            center.blockingAncestor
                                        "
                                        compact
                                    />
                                </span>
                            </span>
                        </button>

                        <button
                            v-if="can.create"
                            type="button"
                            class="hc-icon-btn"
                            :title="`Nueva sucursal en ${center.name}`"
                            :aria-label="`Nueva sucursal en ${center.name}`"
                            @click.stop="emit('createBranch', center)"
                        >
                            <Plus :size="15" aria-hidden="true" />
                        </button>
                    </div>

                    <!-- Level 2: Branches -->
                    <Transition name="hc-collapse">
                        <div
                            v-if="expandedCenters.has(center.id)"
                            class="hc-tree-children"
                        >
                            <p
                                v-if="center.branches.length === 0"
                                class="clinic-text-xs text-body-secondary mb-0 px-2 py-1"
                            >
                                Sede única (sin sucursales registradas).
                            </p>

                            <div
                                v-for="branch in center.branches"
                                :key="branch.uuid"
                                class="hc-tree-group"
                            >
                                <div
                                    class="hc-tree-row"
                                    :class="
                                        rowStateClass(
                                            isBranchSelected(branch),
                                            branch.is_active,
                                            branch.isBlockedByAncestor,
                                        )
                                    "
                                >
                                    <button
                                        type="button"
                                        class="hc-tree-expand-btn"
                                        :aria-expanded="
                                            expandedBranches.has(branch.id)
                                        "
                                        :aria-label="
                                            expandedBranches.has(branch.id)
                                                ? `Contraer ${branch.name}`
                                                : `Expandir ${branch.name}`
                                        "
                                        @click="toggleBranch(branch.id)"
                                    >
                                        <ChevronRight
                                            :size="15"
                                            class="hc-tree-chevron"
                                            :class="{
                                                'hc-tree-chevron--open':
                                                    expandedBranches.has(
                                                        branch.id,
                                                    ),
                                            }"
                                            aria-hidden="true"
                                        />
                                    </button>

                                    <button
                                        type="button"
                                        class="hc-tree-select-btn"
                                        :aria-current="
                                            isBranchSelected(branch)
                                                ? 'true'
                                                : undefined
                                        "
                                        @click="
                                            emit('select', {
                                                level: 'branch',
                                                center,
                                                branch,
                                            })
                                        "
                                    >
                                        <span
                                            class="hc-tree-node-icon"
                                            :class="
                                                iconStateClass(
                                                    branch.is_active,
                                                    branch.isBlockedByAncestor,
                                                )
                                            "
                                        >
                                            <Building2
                                                :size="15"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <span class="hc-tree-node-copy">
                                            <span class="hc-tree-node-title">{{
                                                branch.name
                                            }}</span>
                                            <span class="hc-tree-node-meta">
                                                <span
                                                    >{{
                                                        branch.floorsCount
                                                    }}
                                                    pisos</span
                                                >
                                                <span>·</span>
                                                <span
                                                    >{{
                                                        branch.spacesCount
                                                    }}
                                                    esp.</span
                                                >
                                                <InfrastructureStatusBadge
                                                    v-if="
                                                        branch.effectiveStatus !==
                                                        'active'
                                                    "
                                                    :effective-status="
                                                        branch.effectiveStatus
                                                    "
                                                    :blocking-ancestor="
                                                        branch.blockingAncestor
                                                    "
                                                    compact
                                                />
                                            </span>
                                        </span>
                                    </button>

                                    <button
                                        v-if="can.create"
                                        type="button"
                                        class="hc-icon-btn"
                                        :title="`Nuevo piso en ${branch.name}`"
                                        :aria-label="`Nuevo piso en ${branch.name}`"
                                        @click.stop="
                                            emit('createFloor', center, branch)
                                        "
                                    >
                                        <Plus :size="14" aria-hidden="true" />
                                    </button>
                                </div>

                                <!-- Level 3: Floors -->
                                <Transition name="hc-collapse">
                                    <div
                                        v-if="expandedBranches.has(branch.id)"
                                        class="hc-tree-children"
                                    >
                                        <div
                                            v-for="floor in branch.floors"
                                            :key="floor.uuid"
                                            class="hc-tree-row"
                                            :class="
                                                rowStateClass(
                                                    isFloorSelected(floor),
                                                    floor.is_active,
                                                    floor.isBlockedByAncestor,
                                                )
                                            "
                                        >
                                            <button
                                                type="button"
                                                class="hc-tree-select-btn"
                                                :aria-current="
                                                    isFloorSelected(floor)
                                                        ? 'true'
                                                        : undefined
                                                "
                                                @click="
                                                    emit('select', {
                                                        level: 'floor',
                                                        center,
                                                        branch,
                                                        floor,
                                                    })
                                                "
                                            >
                                                <span
                                                    class="hc-tree-node-icon"
                                                    :class="
                                                        iconStateClass(
                                                            floor.is_active,
                                                            floor.isBlockedByAncestor,
                                                        )
                                                    "
                                                >
                                                    <Layers
                                                        :size="14"
                                                        aria-hidden="true"
                                                    />
                                                </span>
                                                <span class="hc-tree-node-copy">
                                                    <span
                                                        class="d-flex align-items-center gap-1 min-w-0"
                                                    >
                                                        <span
                                                            :class="
                                                                floor.is_ground_floor
                                                                    ? 'hc-pb-badge'
                                                                    : 'font-monospace clinic-text-xs text-body-secondary'
                                                            "
                                                        >
                                                            {{ floor.code }}
                                                        </span>
                                                        <span
                                                            class="hc-tree-node-title"
                                                        >
                                                            {{ floor.name }}
                                                        </span>
                                                    </span>
                                                    <span
                                                        class="hc-tree-node-meta"
                                                    >
                                                        <span
                                                            >Orden
                                                            {{
                                                                floor.floor_order
                                                            }}</span
                                                        >
                                                        <span>·</span>
                                                        <span
                                                            >{{
                                                                floor.spacesCount
                                                            }}
                                                            esp.</span
                                                        >
                                                        <InfrastructureStatusBadge
                                                            v-if="
                                                                floor.effectiveStatus !==
                                                                'active'
                                                            "
                                                            :effective-status="
                                                                floor.effectiveStatus
                                                            "
                                                            :blocking-ancestor="
                                                                floor.blockingAncestor
                                                            "
                                                            compact
                                                        />
                                                    </span>
                                                </span>
                                            </button>
                                        </div>
                                    </div>
                                </Transition>
                            </div>
                        </div>
                    </Transition>
                </div>
            </div>
        </div>
    </aside>
</template>
