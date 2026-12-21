<script setup lang="ts">
import {
    BedDouble,
    CalendarCheck,
    FlaskConical,
    LayoutGrid,
    Pencil,
    Plus,
    Scissors,
    Stethoscope,
    Trash2,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import InfrastructureStatusBadge from '@/components/health_centers/InfrastructureStatusBadge.vue';
import type {
    InfrastructurePermissions,
    OperationalStatusOption,
    SpaceNode,
    SpaceOperationalStatusValue,
    SpaceTypeOption,
    SpaceTypeValue,
} from '@/types/health_centers';

const props = defineProps<{
    spaces: SpaceNode[];
    spaceTypes: SpaceTypeOption[];
    operationalStatuses: OperationalStatusOption[];
    selectedSpaceType: string;
    can: InfrastructurePermissions;
    togglingKey: string | null;
    updatingStatusId: number | null;
    emptyTitle?: string;
    emptyHint?: string;
    showCreateButton?: boolean;
}>();

const emit = defineEmits<{
    'update:selectedSpaceType': [value: string];
    create: [presetType?: SpaceTypeValue];
    edit: [space: SpaceNode];
    toggleActive: [space: SpaceNode];
    changeOperationalStatus: [space: SpaceNode, status: SpaceOperationalStatusValue];
    delete: [space: SpaceNode];
}>();

const TYPE_ICON_MAP: Record<SpaceTypeValue, Component> = {
    room: BedDouble,
    office: Stethoscope,
    operating_room: Scissors,
    cubicle: LayoutGrid,
    laboratory: FlaskConical,
};

const filteredSpaces = computed<SpaceNode[]>(() => {
    if (
        !props.selectedSpaceType ||
        props.selectedSpaceType === 'all'
    ) {
        return props.spaces;
    }

    return props.spaces.filter(
        (space) => space.space_type === props.selectedSpaceType,
    );
});

const countsByType = computed<Record<string, number>>(() => {
    const counts: Record<string, number> = { all: props.spaces.length };
    for (const type of props.spaceTypes) {
        counts[type.value] = 0;
    }
    for (const space of props.spaces) {
        counts[space.space_type] = (counts[space.space_type] ?? 0) + 1;
    }
    return counts;
});

function spaceAttributeChips(space: SpaceNode): string[] {
    const attrs = space.attributes ?? {};
    const chips: string[] = [];

    if (space.space_type === 'room') {
        if (attrs.bed_capacity) {
            chips.push(`${attrs.bed_capacity} cama(s)`);
        }
        if (attrs.has_oxygen) {
            chips.push('Oxígeno');
        }
        if (attrs.has_monitor) {
            chips.push('Monitor');
        }
        if (attrs.has_private_bathroom) {
            chips.push('Baño privado');
        }
        if (attrs.isolation_type && attrs.isolation_type !== 'none') {
            chips.push(`Aislamiento: ${attrs.isolation_type}`);
        }
    } else if (space.space_type === 'office') {
        if (attrs.specialty_focus) {
            chips.push(String(attrs.specialty_focus));
        }
        if (attrs.has_exam_table) {
            chips.push('Camilla');
        }
        if (attrs.has_telemedicine_kit) {
            chips.push('Telemedicina');
        }
    } else if (space.space_type === 'operating_room') {
        if (attrs.sterilization_status) {
            chips.push(`Esterilización: ${sterilizationLabel(String(attrs.sterilization_status))}`);
        }
        if (attrs.has_laminar_flow) {
            chips.push('Flujo laminar');
        }
        if (attrs.has_anesthesia_machine) {
            chips.push('Anestesia');
        }
        if (attrs.has_c_arm) {
            chips.push('Arco en C');
        }
    } else if (space.space_type === 'cubicle') {
        if (attrs.cleaning_status) {
            chips.push(`Limpieza: ${cleaningLabel(String(attrs.cleaning_status))}`);
        }
        if (attrs.has_oxygen) {
            chips.push('Oxígeno');
        }
        if (attrs.has_monitor) {
            chips.push('Monitor');
        }
    } else if (space.space_type === 'laboratory') {
        if (attrs.biosafety_level) {
            chips.push(String(attrs.biosafety_level).toUpperCase());
        }
        if (attrs.sterilization_status) {
            chips.push(`Esterilización: ${sterilizationLabel(String(attrs.sterilization_status))}`);
        }
        if (attrs.has_biosafety_cabinet) {
            chips.push('Cabina bioseg.');
        }
        if (attrs.has_cold_storage) {
            chips.push('Cadena de frío');
        }
    }

    return chips;
}

function sterilizationLabel(val: string): string {
    switch (val) {
        case 'sterile':
            return 'Estéril';
        case 'in_sterilization':
            return 'En proceso';
        case 'pending_sterilization':
            return 'Pendiente';
        case 'contaminated':
            return 'Contaminado';
        default:
            return val;
    }
}

function cleaningLabel(val: string): string {
    switch (val) {
        case 'clean':
            return 'Limpio';
        case 'in_cleaning':
            return 'En limpieza';
        case 'pending_cleaning':
            return 'Pendiente';
        default:
            return val;
    }
}

function allowedStatusesForSpace(
    space: SpaceNode,
): OperationalStatusOption[] {
    if (
        space.space_type === 'operating_room' ||
        space.space_type === 'laboratory'
    ) {
        return props.operationalStatuses;
    }

    return props.operationalStatuses.filter(
        (status) => status.value !== 'sterilizing',
    );
}

function onOperationalStatusChange(space: SpaceNode, event: Event): void {
    const select = event.target as HTMLSelectElement;
    emit(
        'changeOperationalStatus',
        space,
        select.value as SpaceOperationalStatusValue,
    );
}
</script>

<template>
    <div class="d-flex flex-column gap-3">
        <!-- Filter chips by space type -->
        <div
            class="d-flex flex-wrap align-items-center justify-content-between gap-2"
        >
            <div class="d-flex flex-wrap gap-2" role="group" aria-label="Filtrar por tipo de espacio">
                <button
                    type="button"
                    class="hc-chip-btn"
                    :class="{
                        'hc-chip-btn--active':
                            !selectedSpaceType || selectedSpaceType === 'all',
                    }"
                    @click="emit('update:selectedSpaceType', 'all')"
                >
                    <span>Todos</span>
                    <span class="clinic-tabular">({{ countsByType.all }})</span>
                </button>

                <button
                    v-for="type in spaceTypes"
                    :key="type.value"
                    type="button"
                    class="hc-chip-btn"
                    :class="{
                        'hc-chip-btn--active': selectedSpaceType === type.value,
                    }"
                    @click="emit('update:selectedSpaceType', type.value)"
                >
                    <component
                        :is="TYPE_ICON_MAP[type.value]"
                        :size="14"
                        aria-hidden="true"
                    />
                    <span>{{ type.pluralLabel }}</span>
                    <span class="clinic-tabular"
                        >({{ countsByType[type.value] ?? 0 }})</span
                    >
                </button>
            </div>

            <button
                v-if="showCreateButton && can.create"
                type="button"
                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                @click="
                    emit(
                        'create',
                        selectedSpaceType !== 'all'
                            ? (selectedSpaceType as SpaceTypeValue)
                            : undefined,
                    )
                "
            >
                <Plus :size="15" aria-hidden="true" />
                <span>Nuevo espacio</span>
            </button>
        </div>

        <!-- Empty state -->
        <div v-if="filteredSpaces.length === 0" class="hc-subcard hc-empty">
            <LayoutGrid
                :size="28"
                class="text-body-secondary"
                aria-hidden="true"
            />
            <p class="fw-semibold text-body mb-0">
                {{ emptyTitle ?? 'No hay espacios operativos registrados.' }}
            </p>
            <p class="clinic-text-sm mb-2">
                {{
                    emptyHint ??
                    'Agrega habitaciones, oficinas/consultorios, quirófanos, cubículos o laboratorios.'
                }}
            </p>
            <button
                v-if="showCreateButton && can.create"
                type="button"
                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                @click="emit('create')"
            >
                <Plus :size="14" aria-hidden="true" />
                <span>Agregar espacio</span>
            </button>
        </div>

        <!-- Spaces grid -->
        <TransitionGroup
            v-else
            tag="div"
            name="hc-collapse"
            class="hc-space-grid"
        >
            <article
                v-for="space in filteredSpaces"
                :key="space.uuid"
                class="hc-space-card"
                :class="{
                    'hc-space-card--blocked': space.isBlockedByAncestor,
                    'hc-space-card--inactive':
                        !space.isBlockedByAncestor && !space.is_active,
                }"
            >
                <div
                    class="d-flex align-items-start justify-content-between gap-2"
                >
                    <div class="d-flex align-items-start gap-2 min-w-0">
                        <span
                            class="hc-tree-node-icon"
                            :class="{
                                'hc-tree-node-icon--blocked':
                                    space.isBlockedByAncestor,
                                'hc-tree-node-icon--inactive':
                                    !space.isBlockedByAncestor &&
                                    !space.is_active,
                            }"
                        >
                            <component
                                :is="TYPE_ICON_MAP[space.space_type]"
                                :size="16"
                                aria-hidden="true"
                            />
                        </span>
                        <div class="d-flex flex-column min-w-0">
                            <div
                                class="d-flex flex-wrap align-items-center gap-1"
                            >
                                <span
                                    class="font-monospace clinic-text-xs fw-semibold text-primary-emphasis"
                                >
                                    {{ space.code }}
                                </span>
                                <span class="clinic-text-xs text-body-secondary">
                                    · {{ space.spaceTypeShortLabel }}
                                </span>
                            </div>
                            <h4
                                class="clinic-text-base fw-semibold text-body mb-0 text-truncate"
                            >
                                {{ space.name }}
                            </h4>
                            <span class="clinic-text-xs text-body-secondary">
                                {{ space.floorCode }} · {{ space.floorName }}
                                <template v-if="space.wing">
                                    · {{ space.wing }}
                                </template>
                            </span>
                        </div>
                    </div>

                    <InfrastructureStatusBadge
                        :effective-status="space.effectiveStatus"
                        :blocking-ancestor="space.blockingAncestor"
                    />
                </div>

                <!-- Attributes & Bookable flag -->
                <div class="hc-attr-list">
                    <span
                        v-if="space.is_bookable"
                        class="hc-bookable-badge"
                        title="Disponible para agendamiento médico (con control anti-choque)"
                    >
                        <CalendarCheck :size="12" aria-hidden="true" />
                        <span>Agendable</span>
                    </span>
                    <span class="hc-attr-pill clinic-tabular">
                        Cap.: {{ space.capacity }}
                    </span>
                    <span
                        v-for="(chip, idx) in spaceAttributeChips(space)"
                        :key="idx"
                        class="hc-attr-pill"
                    >
                        {{ chip }}
                    </span>
                </div>

                <!-- Footer Controls: Operational status + Own active toggle + Actions -->
                <div
                    class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top border-secondary-subtle"
                >
                    <div class="d-flex align-items-center gap-2 flex-grow-1 min-w-0">
                        <label
                            :for="`space-op-${space.id}`"
                            class="visually-hidden"
                        >
                            Estado operativo de {{ space.name }}
                        </label>
                        <select
                            :id="`space-op-${space.id}`"
                            class="form-select form-select-sm"
                            style="max-width: 11rem"
                            :value="space.operational_status"
                            :disabled="
                                !can.update ||
                                !space.isEffectivelyActive ||
                                updatingStatusId === space.id
                            "
                            :title="
                                !space.isEffectivelyActive
                                    ? 'No disponible para asignación mientras esté inactivo o bloqueado por padre desactivado.'
                                    : 'Cambiar estado operativo'
                            "
                            @change="onOperationalStatusChange(space, $event)"
                        >
                            <option
                                v-for="op in allowedStatusesForSpace(space)"
                                :key="op.value"
                                :value="op.value"
                            >
                                {{ op.label }}
                            </option>
                        </select>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <div class="d-flex align-items-center gap-1">
                            <button
                                type="button"
                                role="switch"
                                class="hc-switch"
                                :class="{ 'hc-switch--on': space.is_active }"
                                :aria-checked="space.is_active"
                                :aria-label="
                                    space.is_active
                                        ? `Desactivar estado propio de ${space.name}`
                                        : `Activar estado propio de ${space.name}`
                                "
                                :disabled="
                                    !can.update ||
                                    togglingKey === `space:${space.id}`
                                "
                                :title="
                                    space.isBlockedByAncestor
                                        ? 'Configuración individual preservada. Reactiva el ancestro para habilitar su uso.'
                                        : space.is_active
                                          ? 'Desactivar espacio'
                                          : 'Activar espacio'
                                "
                                @click="emit('toggleActive', space)"
                            >
                                <span class="hc-switch-thumb" />
                            </button>
                        </div>

                        <button
                            v-if="can.update"
                            type="button"
                            class="hc-icon-btn"
                            :aria-label="`Editar ${space.name}`"
                            title="Editar"
                            @click="emit('edit', space)"
                        >
                            <Pencil :size="14" aria-hidden="true" />
                        </button>

                        <button
                            v-if="can.delete"
                            type="button"
                            class="hc-icon-btn hc-icon-btn--danger"
                            :aria-label="`Eliminar ${space.name}`"
                            title="Eliminar"
                            @click="emit('delete', space)"
                        >
                            <Trash2 :size="14" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </article>
        </TransitionGroup>
    </div>
</template>
