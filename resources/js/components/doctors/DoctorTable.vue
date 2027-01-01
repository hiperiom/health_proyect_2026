<script setup lang="ts">
import {
    CalendarDays,
    Eye,
    MoreVertical,
    Pencil,
    RefreshCw,
    Trash,
} from '@lucide/vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type {
    DoctorAttentionDaySummary,
    DoctorModel,
    DoctorProfileCompletion,
} from '@/types/doctors';

type DoctorPagination = {
    data: DoctorModel[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

withDefaults(
    defineProps<{
        items: DoctorPagination;
        perPage: string;
        loading?: boolean;
        canManageAgenda?: boolean;
        canRenewAgenda?: boolean;
    }>(),
    {
        canManageAgenda: false,
        canRenewAgenda: false,
    },
);

const emit = defineEmits<{
    'update:perPage': [value: string];
    navigate: [page: number];
    view: [item: DoctorModel];
    edit: [item: DoctorModel];
    manageAgenda: [item: DoctorModel];
    renewAgenda: [item: DoctorModel];
    toggleActive: [item: DoctorModel];
    delete: [item: DoctorModel];
}>();

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'media', widthClass: 'w-75' },
    { variant: 'badges' },
    { variant: 'switch-label' },
    { variant: 'badges' },
    { variant: 'progress' },
    { variant: 'actions', align: 'right' },
];

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

function hasAttentionData(item: DoctorModel): boolean {
    const summary = item.attentionSummary;

    if (!summary) {
        return false;
    }

    return summary.hasActiveSchedule || summary.totalUpcomingBookings > 0;
}

function dayPillClass(day: DoctorAttentionDaySummary): string {
    if (day.attends && day.bookingsCount > 0) {
        return 'is-booked';
    }

    if (day.attends) {
        return 'is-open';
    }

    if (day.bookingsCount > 0) {
        return 'is-extra';
    }

    return 'is-off';
}

function dayPillLabel(day: DoctorAttentionDaySummary): string {
    if (day.attends) {
        return `${day.label}: ${day.bookingsCount} cita(s) vigente(s)`;
    }

    if (day.bookingsCount > 0) {
        return `${day.label}: sin agenda activa (${day.bookingsCount} cita(s))`;
    }

    return `${day.label}: no atiende`;
}

function dayPillValue(day: DoctorAttentionDaySummary): string {
    if (day.bookingsCount > 0) {
        return String(day.bookingsCount);
    }

    return day.attends ? '0' : '—';
}

function specialtyTooltip(item: DoctorModel): string {
    return item.specialties.map((s) => s.name).join(', ');
}

function resolvedCompletion(item: DoctorModel): DoctorProfileCompletion {
    if (item.profileCompletion) {
        return item.profileCompletion;
    }

    const checks = [
        Boolean(item.photoUrl),
        Boolean(item.dni),
        Boolean(item.phoneMobile),
        Boolean(item.stateId && item.address),
        Boolean(item.licenseNumber),
        Boolean(item.hireDate),
        item.specialties.length > 0,
        (item.practiceLocations?.length ?? 0) > 0,
        (item.titlesCount ?? 0) > 0,
        Boolean(item.signatureUrl),
        Boolean(item.stampUrl),
    ];
    const completed = checks.filter(Boolean).length;

    return {
        percentage: Math.round((completed / checks.length) * 100),
        completed,
        total: checks.length,
        hasSignature: Boolean(item.signatureUrl),
        hasStamp: Boolean(item.stampUrl),
        missingLabels: [],
    };
}

function progressToneClass(percentage: number): string {
    if (percentage >= 80) {
        return 'is-high';
    }

    if (percentage >= 40) {
        return 'is-mid';
    }

    return 'is-low';
}

function completionTooltip(item: DoctorModel): string {
    const completion = resolvedCompletion(item);
    const parts = [
        `${completion.completed}/${completion.total} criterios completados`,
        `${item.titlesCount} título(s)`,
        completion.hasSignature ? 'Firma registrada' : 'Sin firma',
        completion.hasStamp ? 'Sello registrado' : 'Sin sello',
    ];

    if (completion.missingLabels.length > 0) {
        parts.push(`Falta: ${completion.missingLabels.join(', ')}`);
    }

    return parts.join(' · ');
}
</script>

<template>
    <TooltipProvider :delay-duration="200">
        <div class="d-flex flex-column gap-3 doctors-table-shell">
        <!-- Vista móvil en tarjetas (< 768px) -->
        <div
            class="clinic-mobile-card-list d-md-none"
            :aria-busy="loading"
        >
            <template v-if="loading">
                <div
                    v-for="row in 4"
                    :key="`doc-skel-${row}`"
                    class="clinic-mobile-record-card"
                >
                    <div class="d-flex align-items-center gap-3">
                        <span
                            class="clinic-skeleton rounded-circle flex-shrink-0"
                            style="width: 2.5rem; height: 2.5rem"
                        />
                        <div class="d-flex flex-column gap-2 flex-grow-1 min-w-0">
                            <span class="clinic-skeleton" style="width: 58%; height: 0.9rem" />
                            <span class="clinic-skeleton" style="width: 78%; height: 0.75rem" />
                        </div>
                    </div>
                    <div class="clinic-skeleton" style="width: 100%; height: 1.5rem" />
                </div>
            </template>

            <div
                v-else-if="!(items?.data?.length)"
                class="clinic-mobile-record-empty"
            >
                No se encontraron doctores registrados.
            </div>

            <template v-else>
                <article
                    v-for="item in items?.data ?? []"
                    :key="`doc-card-${item.id}`"
                    class="clinic-mobile-record-card is-tappable"
                    tabindex="0"
                    :aria-label="`Ver detalles de ${item.name}`"
                    @click="emit('view', item)"
                    @keydown.enter.self="emit('view', item)"
                >
                    <div class="clinic-mobile-record-header">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <Avatar class="doctors-avatar flex-shrink-0">
                                <AvatarImage
                                    v-if="item.photoUrl"
                                    :src="item.photoUrl"
                                    :alt="item.name"
                                />
                                <AvatarFallback class="doctors-avatar-fallback">
                                    {{ initials(item.name || 'DR') }}
                                </AvatarFallback>
                            </Avatar>
                            <div class="min-w-0">
                                <p class="mb-0 fw-semibold text-body text-truncate">
                                    {{ item.name }}
                                </p>
                                <p class="mb-0 clinic-text-xs text-body-secondary text-truncate">
                                    {{ item.email }}
                                </p>
                            </div>
                        </div>

                        <span class="badge rounded-pill bg-body-secondary text-body clinic-tabular flex-shrink-0">
                            {{ resolvedCompletion(item).percentage }}%
                        </span>
                    </div>

                    <div
                        v-if="item.specialties.length > 0"
                        class="doctors-specs-wrap"
                    >
                        <span
                            v-for="spec in item.specialties.slice(0, 3)"
                            :key="spec.id"
                            class="doctors-spec-chip"
                        >
                            {{ spec.name }}
                        </span>
                        <span
                            v-if="item.specialties.length > 3"
                            class="doctors-spec-more clinic-tabular"
                        >
                            +{{ item.specialties.length - 3 }}
                        </span>
                    </div>
                    <span v-else class="clinic-text-xs text-body-secondary">
                        Sin especialidad asignada
                    </span>

                    <div
                        v-if="hasAttentionData(item)"
                        class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary clinic-tabular"
                    >
                        <CalendarDays :size="14" aria-hidden="true" />
                        <span>
                            {{ item.attentionSummary?.totalUpcomingBookings ?? 0 }} cita(s) vigente(s)
                        </span>
                    </div>
                    <div
                        v-else-if="item.hasExpiredSchedule"
                        class="d-flex align-items-center gap-2"
                    >
                        <span
                            class="doctors-expired-pill clinic-text-xs"
                            :title="
                                item.latestScheduleEndDate
                                    ? `Última agenda vencida el ${item.latestScheduleEndDate}`
                                    : 'Agenda vencida'
                            "
                        >
                            Agenda vencida
                        </span>
                    </div>

                    <div class="clinic-mobile-record-footer">
                        <div
                            class="d-inline-flex align-items-center gap-2"
                            @click.stop
                        >
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="item.isActive"
                                :aria-label="`Cambiar estatus de ${item.name}`"
                                class="status-switch"
                                :class="{ 'is-checked': item.isActive }"
                                @click="emit('toggleActive', item)"
                            >
                                <span class="status-switch-thumb" />
                            </button>
                            <span
                                class="doctors-status-pill"
                                :class="item.isActive ? 'is-active' : 'is-inactive'"
                            >
                                {{ item.isActive ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>

                        <div class="clinic-mobile-record-actions" @click.stop>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="emit('view', item)"
                            >
                                <Eye :size="14" aria-hidden="true" />
                                <span>Ver</span>
                            </Button>
                            <Tooltip v-if="canManageAgenda">
                                <TooltipTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="doctors-action-btn doctors-agenda-btn"
                                        :aria-label="`Gestionar agenda de ${item.name}`"
                                        title="Gestionar agenda"
                                        @click="emit('manageAgenda', item)"
                                    >
                                        <CalendarDays :size="16" aria-hidden="true" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    Gestionar agenda
                                </TooltipContent>
                            </Tooltip>
                            <Tooltip v-if="canRenewAgenda && item.hasRenewableSchedule">
                                <TooltipTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="doctors-action-btn doctors-renew-btn"
                                        :class="{ 'is-expired': item.hasExpiredSchedule }"
                                        :aria-label="`Renovar agenda de ${item.name}`"
                                        :title="
                                            item.hasExpiredSchedule
                                                ? 'Renovar agenda vencida'
                                                : 'Renovar agenda'
                                        "
                                        @click="emit('renewAgenda', item)"
                                    >
                                        <RefreshCw :size="16" aria-hidden="true" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    {{
                                        item.hasExpiredSchedule
                                            ? 'Renovar agenda vencida'
                                            : 'Renovar agenda'
                                    }}
                                </TooltipContent>
                            </Tooltip>
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="doctors-action-btn"
                                        :aria-label="`Acciones para ${item.name}`"
                                    >
                                        <MoreVertical :size="16" aria-hidden="true" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem @click="emit('edit', item)">
                                        <Pencil :size="15" class="me-2" aria-hidden="true" />
                                        Editar
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        class="doctors-menu-danger"
                                        @click="emit('delete', item)"
                                    >
                                        <Trash :size="15" class="me-2" aria-hidden="true" />
                                        Eliminar
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                </article>
            </template>
        </div>

        <div class="crud-table-card d-none d-md-block" :aria-busy="loading" id="tour-table">
            <table class="crud-table doctors-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th text-uppercase">Doctor</th>
                        <th class="crud-table-th text-uppercase">Especialidades</th>
                        <th class="crud-table-th text-uppercase">Estatus</th>
                        <th class="crud-table-th text-uppercase">Atención / Pacientes</th>
                        <th class="crud-table-th text-uppercase">Perfil</th>
                        <th
                            class="crud-table-th text-uppercase text-end"
                            id="tour-actions"
                        >
                            Acciones
                        </th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="loading"
                    :columns="skeletonColumns"
                    :rows="items?.data?.length || 6"
                    label="Cargando doctores..."
                />
                <tbody v-else class="crud-table-body">
                    <tr
                        v-for="item in items?.data ?? []"
                        :key="item.id"
                        class="crud-table-row doctors-row"
                    >
                        <td class="crud-table-cell">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <Avatar class="doctors-avatar flex-shrink-0">
                                    <AvatarImage
                                        v-if="item.photoUrl"
                                        :src="item.photoUrl"
                                        :alt="item.name"
                                    />
                                    <AvatarFallback class="doctors-avatar-fallback">
                                        {{ initials(item.name || 'DR') }}
                                    </AvatarFallback>
                                </Avatar>
                                <div class="min-w-0">
                                    <p class="mb-0 fw-semibold text-body text-truncate">
                                        {{ item.name }}
                                    </p>
                                    <p class="mb-0 clinic-text-xs text-body-secondary text-truncate">
                                        {{ item.email }}
                                    </p>
                                </div>
                            </div>
                        </td>

                        <td class="crud-table-cell">
                            <div
                                v-if="item.specialties.length > 0"
                                class="doctors-specs-wrap"
                                :title="specialtyTooltip(item)"
                            >
                                <span
                                    v-for="spec in item.specialties.slice(0, 2)"
                                    :key="spec.id"
                                    class="doctors-spec-chip"
                                >
                                    {{ spec.name }}
                                </span>
                                <span
                                    v-if="item.specialties.length > 2"
                                    class="doctors-spec-more clinic-tabular"
                                >
                                    +{{ item.specialties.length - 2 }}
                                </span>
                            </div>
                            <span v-else class="clinic-text-xs text-body-secondary">
                                Sin especialidad
                            </span>
                        </td>

                        <td class="crud-table-cell text-nowrap">
                            <div class="d-inline-flex align-items-center gap-2">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="item.isActive"
                                    :aria-label="`Cambiar estatus de ${item.name}`"
                                    class="status-switch"
                                    :class="{ 'is-checked': item.isActive }"
                                    @click="emit('toggleActive', item)"
                                >
                                    <span class="status-switch-thumb" />
                                </button>
                                <span
                                    class="doctors-status-pill"
                                    :class="item.isActive ? 'is-active' : 'is-inactive'"
                                >
                                    {{ item.isActive ? 'Activo' : 'Inactivo' }}
                                </span>
                            </div>
                        </td>

                        <td class="crud-table-cell text-nowrap">
                            <div
                                v-if="hasAttentionData(item)"
                                class="doctors-days-grid"
                                role="list"
                                :aria-label="`Días de atención y citas vigentes de ${item.name}`"
                            >
                                <span
                                    v-for="day in item.attentionSummary?.days ?? []"
                                    :key="day.day"
                                    role="listitem"
                                    class="doctors-day-pill clinic-tabular"
                                    :class="dayPillClass(day)"
                                    :title="dayPillLabel(day)"
                                    :aria-label="dayPillLabel(day)"
                                >
                                    <span class="doctors-day-letter">{{ day.short }}</span>
                                    <span class="doctors-day-count">{{ dayPillValue(day) }}</span>
                                </span>
                            </div>
                            <span
                                v-else-if="item.hasExpiredSchedule"
                                class="doctors-expired-pill clinic-text-xs"
                                :title="
                                    item.latestScheduleEndDate
                                        ? `Última agenda vencida el ${item.latestScheduleEndDate}`
                                        : 'Agenda vencida'
                                "
                            >
                                Agenda vencida
                            </span>
                            <span
                                v-else
                                class="clinic-text-sm text-body-secondary"
                                title="Sin agenda activa ni citas vigentes"
                            >
                                —
                            </span>
                        </td>

                        <td class="crud-table-cell text-nowrap">
                            <div
                                class="doctors-profile-meter"
                                :title="completionTooltip(item)"
                            >
                                <div
                                    class="doctors-profile-track"
                                    role="progressbar"
                                    :aria-label="`Completitud de perfil de ${item.name}`"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-valuenow="resolvedCompletion(item).percentage"
                                >
                                    <span
                                        class="doctors-profile-fill"
                                        :class="progressToneClass(resolvedCompletion(item).percentage)"
                                        :style="{ width: `${resolvedCompletion(item).percentage}%` }"
                                    />
                                </div>
                                <span class="doctors-profile-pct clinic-tabular">
                                    {{ resolvedCompletion(item).percentage }}%
                                </span>
                            </div>
                        </td>

                        <td class="crud-table-cell text-end">
                            <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                <Tooltip v-if="canManageAgenda">
                                    <TooltipTrigger as-child>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            class="doctors-action-btn doctors-agenda-btn"
                                            :aria-label="`Gestionar agenda de ${item.name}`"
                                            title="Gestionar agenda"
                                            @click="emit('manageAgenda', item)"
                                        >
                                            <CalendarDays :size="16" aria-hidden="true" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        Gestionar agenda
                                    </TooltipContent>
                                </Tooltip>
                                <Tooltip v-if="canRenewAgenda && item.hasRenewableSchedule">
                                    <TooltipTrigger as-child>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            class="doctors-action-btn doctors-renew-btn"
                                            :class="{ 'is-expired': item.hasExpiredSchedule }"
                                            :aria-label="`Renovar agenda de ${item.name}`"
                                            :title="
                                                item.hasExpiredSchedule
                                                    ? 'Renovar agenda vencida'
                                                    : 'Renovar agenda'
                                            "
                                            @click="emit('renewAgenda', item)"
                                        >
                                            <RefreshCw :size="16" aria-hidden="true" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        {{
                                            item.hasExpiredSchedule
                                                ? 'Renovar agenda vencida'
                                                : 'Renovar agenda'
                                        }}
                                    </TooltipContent>
                                </Tooltip>
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="doctors-action-btn"
                                            :aria-label="`Acciones para ${item.name}`"
                                        >
                                            <MoreVertical :size="16" aria-hidden="true" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            @click="emit('view', item)"
                                        >
                                            <Eye :size="15" class="me-2" aria-hidden="true" />
                                            Ver detalles
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @click="emit('edit', item)"
                                        >
                                            <Pencil :size="15" class="me-2" aria-hidden="true" />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="doctors-menu-danger"
                                            @click="emit('delete', item)"
                                        >
                                            <Trash :size="15" class="me-2" aria-hidden="true" />
                                            Eliminar
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!(items?.data?.length)">
                        <td colspan="6" class="crud-table-empty">
                            No se encontraron doctores registrados.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="crud-pagination" id="tour-pagination">
            <div class="clinic-text-sm text-body-secondary clinic-tabular">
                <template v-if="items.total > 0">
                    Mostrando {{ items.from }} a {{ items.to }} de
                    {{ items.total }} resultados.
                </template>
                <template v-else>Mostrando 0 resultados.</template>
            </div>
            <div class="crud-pagination-controls">
                <div class="d-flex align-items-center gap-2">
                    <span class="clinic-text-sm text-body-secondary">
                        Por página
                    </span>
                    <Select
                        :model-value="perPage"
                        @update:model-value="
                            (v) => emit('update:perPage', String(v))
                        "
                    >
                        <SelectTrigger class="doctors-per-page-trigger">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="10">10</SelectItem>
                            <SelectItem value="25">25</SelectItem>
                            <SelectItem value="50">50</SelectItem>
                            <SelectItem value="100">100</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        class="doctors-page-btn"
                        :disabled="loading || items.current_page <= 1"
                        @click="emit('navigate', items.current_page - 1)"
                    >
                        Anterior
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="doctors-page-btn"
                        :disabled="
                            loading || items.current_page >= items.last_page
                        "
                        @click="emit('navigate', items.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>
        </div>
    </TooltipProvider>
</template>

<style scoped>
.doctors-table-shell {
    min-height: 0;
    flex: 1 1 auto;
}

.doctors-table {
    min-width: 54rem;
}

:deep(.doctors-avatar) {
    width: 2.35rem;
    height: 2.35rem;
    border: 1px solid var(--bs-border-color);
}

:deep(.doctors-avatar-fallback) {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 700;
}

.doctors-specs-wrap {
    display: flex;
    flex-wrap: wrap;
    gap: 0.3rem;
    max-width: 16rem;
}

.doctors-spec-chip,
.doctors-spec-more {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.6rem;
    border-radius: 9999px;
    font-size: 0.72rem;
    font-weight: 600;
    line-height: 1.2;
}

.doctors-spec-chip {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.doctors-spec-more {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.doctors-status-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.18rem 0.55rem;
    border-radius: 9999px;
    font-size: 0.72rem;
    font-weight: 600;
    line-height: 1.2;
}

.doctors-status-pill.is-active {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.doctors-status-pill.is-inactive {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.doctors-expired-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.6rem;
    border-radius: 9999px;
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
    font-weight: 600;
    line-height: 1.2;
}

.doctors-days-grid {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.doctors-day-pill {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-width: 1.7rem;
    padding: 0.22rem 0.2rem;
    border-radius: 0.42rem;
    border: 1px solid transparent;
    line-height: 1.05;
    transition: transform var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.doctors-day-letter {
    font-size: 0.64rem;
    font-weight: 700;
    letter-spacing: 0.01em;
}

.doctors-day-count {
    font-size: 0.64rem;
    font-weight: 600;
    margin-top: 0.12rem;
}

.doctors-day-pill.is-booked {
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, #fff);
    border-color: var(--bs-primary);
}

.doctors-day-pill.is-open {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.doctors-day-pill.is-extra {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
}

.doctors-day-pill.is-off {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color-translucent);
    opacity: 0.72;
}

.doctors-profile-meter {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    min-width: 7.75rem;
}

.doctors-profile-track {
    position: relative;
    flex: 1 1 auto;
    min-width: 4.5rem;
    height: 0.42rem;
    border-radius: 9999px;
    background-color: var(--bs-tertiary-bg);
    overflow: hidden;
}

.doctors-profile-fill {
    display: block;
    height: 100%;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    transition: width var(--clinic-duration-normal, 220ms) var(--clinic-ease-out, ease-out);
}

.doctors-profile-fill.is-high {
    background-color: var(--bs-primary);
}

.doctors-profile-fill.is-mid {
    background-color: var(--bs-info);
}

.doctors-profile-fill.is-low {
    background-color: var(--bs-warning);
}

.doctors-profile-pct {
    min-width: 2.25rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--bs-body-color);
    text-align: right;
}

.doctors-action-btn {
    width: 2.25rem;
    height: 2.25rem;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.doctors-action-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.doctors-action-btn:active {
    transform: scale(0.985);
}

.doctors-agenda-btn {
    color: var(--bs-primary-text-emphasis);
    border: 1px solid transparent;
}

.doctors-agenda-btn:hover,
.doctors-agenda-btn:focus-visible {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctors-renew-btn {
    color: var(--bs-secondary-color);
    border: 1px solid transparent;
}

.doctors-renew-btn:hover,
.doctors-renew-btn:focus-visible {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doctors-renew-btn.is-expired {
    color: var(--bs-warning-text-emphasis);
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
}

.doctors-renew-btn.is-expired:hover,
.doctors-renew-btn.is-expired:focus-visible {
    background-color: color-mix(in srgb, var(--bs-warning) 22%, transparent);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

@media (max-width: 767.98px) {
    .doctors-action-btn {
        min-width: 2.75rem;
        min-height: 2.75rem;
    }
}

:deep(.doctors-menu-danger) {
    color: var(--bs-danger-text-emphasis);
}

:deep(.doctors-menu-danger:focus),
:deep(.doctors-menu-danger:hover) {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

:deep(.doctors-per-page-trigger) {
    width: 4.75rem;
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.doctors-page-btn {
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

@media (prefers-reduced-motion: reduce) {
    .doctors-day-pill,
    .doctors-profile-fill,
    .doctors-action-btn {
        transition: none;
    }

    .doctors-action-btn:active {
        transform: none;
    }
}
</style>
