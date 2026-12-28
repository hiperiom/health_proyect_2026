<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRightLeft,
    CalendarClock,
    CheckCircle2,
    Clock,
    HeartPulse,
    Pencil,
    Play,
    Plus,
    Search,
    Stethoscope,
    Trash2,
    UserCheck,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import StaffShiftFormDialog from '@/components/staff_shifts/StaffShiftFormDialog.vue';
import StaffShiftHandoverDialog from '@/components/staff_shifts/StaffShiftHandoverDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { RichTextContent } from '@/components/ui/rich-text';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import { index as nursingCareIndexRoute } from '@/routes/nursing-care';
import {
    destroy as destroyShiftRoute,
    index as staffShiftsIndexRoute,
    status as updateShiftStatusRoute,
} from '@/routes/staff-shifts';
import type {
    StaffShiftHandoverTarget,
    StaffShiftItem,
    StaffShiftMetrics,
} from '@/types/staff_shifts';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Guardias Asistenciales',
                href: staffShiftsIndexRoute().url,
            },
        ],
    }),
});

const props = defineProps<{
    shifts: StaffShiftItem[];
    handoverTargets: StaffShiftHandoverTarget[];
    metrics: StaffShiftMetrics;
    serviceAreas: string[];
    filters: {
        date: string;
        shift_type: string;
        category: string;
        service: string;
        search: string;
    };
    today: string;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        accessNursingCare: boolean;
    };
}>();

const searchTerm = ref(props.filters.search ?? '');
const filterShiftType = ref(props.filters.shift_type ?? 'all');
const filterCategory = ref(props.filters.category ?? 'all');
const filterService = ref(props.filters.service ?? 'all');

const formOpen = ref(false);
const editingShift = ref<StaffShiftItem | null>(null);
const handoverOpen = ref(false);
const handoverShift = ref<StaffShiftItem | null>(null);

const filteredShifts = computed(() => {
    const q = searchTerm.value.trim().toLowerCase();

    return props.shifts.filter((shift) => {
        if (
            filterShiftType.value !== 'all' &&
            shift.shift_type !== filterShiftType.value
        ) {
            return false;
        }
        if (
            filterCategory.value !== 'all' &&
            shift.staff_category !== filterCategory.value
        ) {
            return false;
        }
        if (
            filterService.value !== 'all' &&
            shift.service_area !== filterService.value
        ) {
            return false;
        }
        if (!q) {
            return true;
        }

        return (
            shift.staff_name.toLowerCase().includes(q) ||
            shift.code.toLowerCase().includes(q) ||
            shift.service_area.toLowerCase().includes(q) ||
            shift.role_label.toLowerCase().includes(q)
        );
    });
});

function openCreateDialog(): void {
    editingShift.value = null;
    formOpen.value = true;
}

function openEditDialog(shift: StaffShiftItem): void {
    editingShift.value = shift;
    formOpen.value = true;
}

function openHandoverDialog(shift: StaffShiftItem): void {
    handoverShift.value = shift;
    handoverOpen.value = true;
}

function activateShift(shift: StaffShiftItem): void {
    router.patch(
        updateShiftStatusRoute.url({ staffShift: shift.id }),
        { status: 'active' },
        { preserveScroll: true },
    );
}

function deleteShift(shift: StaffShiftItem): void {
    router.delete(destroyShiftRoute.url({ staffShift: shift.id }), { preserveScroll: true });
}

function statusBadgeVariant(
    status: StaffShiftItem['status'],
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'active') {
        return 'default';
    }
    if (status === 'absent') {
        return 'destructive';
    }
    if (status === 'handover') {
        return 'secondary';
    }
    return 'outline';
}
</script>

<template>
    <div class="crud-page pb-10">
        <Head title="Guardias Asistenciales" />

        <!-- Cabecera + acceso directo a Control de Enfermería -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <Heading
                variant="page"
                title="Guardias Asistenciales"
                description="Planificación y cobertura de turnos del personal médico, de enfermería y asistencial concatenada al Control de Enfermería."
            />

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="can.accessNursingCare"
                    as-child
                    variant="outline"
                    size="sm"
                    class="h-9 gap-1.5 text-xs"
                >
                    <Link :href="nursingCareIndexRoute().url">
                        <HeartPulse class="size-3.5 text-primary" />
                        <span>Control de Enfermería</span>
                    </Link>
                </Button>

                <Button
                    v-if="can.create"
                    type="button"
                    size="sm"
                    class="h-9 gap-1.5 text-xs"
                    @click="openCreateDialog"
                >
                    <Plus class="size-4" />
                    <span>Nueva Guardia</span>
                </Button>
            </div>
        </div>

        <!-- KPIs Operativos -->
        <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
            <div class="app-surface-card p-4">
                <div class="flex items-center justify-between text-xs text-muted-foreground">
                    <span>En guardia activa</span>
                    <CheckCircle2 class="size-4 text-primary" />
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground tabular-nums">
                    {{ metrics.active_count }}
                </p>
                <p class="mt-1 text-[11px] text-muted-foreground tabular-nums">
                    {{ metrics.scheduled_count }} programadas ·
                    {{ metrics.handover_count }} en relevo
                </p>
            </div>

            <div class="app-surface-card p-4">
                <div class="flex items-center justify-between text-xs text-muted-foreground">
                    <span>Médicos en guardia</span>
                    <Stethoscope class="size-4 text-primary" />
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground tabular-nums">
                    {{ metrics.doctors_on_duty }}
                </p>
                <p class="mt-1 text-[11px] text-muted-foreground">
                    Cobertura clínica e interconsulta
                </p>
            </div>

            <div class="app-surface-card p-4">
                <div class="flex items-center justify-between text-xs text-muted-foreground">
                    <span>Enfermería / Asistencial</span>
                    <Users class="size-4 text-primary" />
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground tabular-nums">
                    {{ metrics.nurses_on_duty }} /
                    {{ metrics.assistance_on_duty }}
                </p>
                <p class="mt-1 text-[11px] text-muted-foreground">
                    Rondas de piso y logística de carros
                </p>
            </div>

            <div class="app-surface-card p-4">
                <div class="flex items-center justify-between text-xs text-muted-foreground">
                    <span>Alertas de enfermería</span>
                    <AlertTriangle class="size-4 text-destructive" />
                </div>
                <p
                    class="mt-2 text-2xl font-bold tabular-nums"
                    :class="
                        metrics.open_nursing_alerts > 0
                            ? 'text-destructive'
                            : 'text-foreground'
                    "
                >
                    {{ metrics.open_nursing_alerts }}
                </p>
                <p class="mt-1 text-[11px] text-muted-foreground">
                    Sincronizadas desde Control de Enfermería
                </p>
            </div>
        </div>

        <!-- Barra de filtros -->
        <div
            class="app-surface-card grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4"
        >
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    id="ss-filter-search"
                    name="shift_search"
                    v-model="searchTerm"
                    type="search"
                    placeholder="Buscar profesional, código o área..."
                    class="h-9 bg-muted/35 pl-8 text-xs"
                />
            </div>

            <Select v-model="filterCategory">
                <SelectTrigger
                    id="ss-filter-category"
                    aria-label="Filtrar por categoría"
                    class="h-9 w-full bg-card text-xs"
                >
                    <SelectValue placeholder="Categoría" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todas las categorías</SelectItem>
                    <SelectItem value="nurse">Enfermería</SelectItem>
                    <SelectItem value="doctor">Médico</SelectItem>
                    <SelectItem value="assistance">
                        Personal Asistencial
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="filterShiftType">
                <SelectTrigger
                    id="ss-filter-type"
                    aria-label="Filtrar por turno"
                    class="h-9 w-full bg-card text-xs"
                >
                    <SelectValue placeholder="Turno" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todos los turnos</SelectItem>
                    <SelectItem value="morning">Turno Mañana</SelectItem>
                    <SelectItem value="afternoon">Turno Tarde</SelectItem>
                    <SelectItem value="night">Turno Noche</SelectItem>
                    <SelectItem value="24h">Guardia 24h</SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="filterService">
                <SelectTrigger
                    id="ss-filter-service"
                    aria-label="Filtrar por servicio"
                    class="h-9 w-full bg-card text-xs"
                >
                    <SelectValue placeholder="Servicio" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todos los servicios</SelectItem>
                    <SelectItem
                        v-for="area in serviceAreas"
                        :key="area"
                        :value="area"
                    >
                        {{ area }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <!-- Cuadrante de Guardias (Tarjetas concatenadas con Control de Enfermería) -->
        <div
            v-if="filteredShifts.length === 0"
            class="app-surface-card px-6 py-14 text-center text-xs text-muted-foreground"
        >
            No se encontraron guardias para los filtros seleccionados.
        </div>

        <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <article
                v-for="shift in filteredShifts"
                :key="shift.id"
                class="app-surface-card flex flex-col justify-between gap-4 p-5"
            >
                <div class="space-y-3">
                    <!-- Cabecera de tarjeta -->
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="font-mono text-xs font-bold text-primary"
                                >
                                    {{ shift.code }}
                                </span>
                                <Badge
                                    :variant="statusBadgeVariant(shift.status)"
                                    class="text-[10px]"
                                >
                                    {{ shift.status_label }}
                                </Badge>
                                <Badge
                                    v-if="shift.is_on_call"
                                    variant="outline"
                                    class="text-[10px]"
                                >
                                    Retén
                                </Badge>
                            </div>
                            <h2
                                class="mt-1 truncate text-base font-bold text-foreground"
                            >
                                {{ shift.staff_name }}
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                {{ shift.staff_category_label }}
                                <span v-if="shift.role_label">
                                    · {{ shift.role_label }}
                                </span>
                            </p>
                        </div>

                        <div
                            class="shrink-0 text-right text-xs text-muted-foreground tabular-nums"
                        >
                            <p class="font-semibold text-foreground">
                                {{ shift.shift_type_label }}
                            </p>
                            <p class="inline-flex items-center gap-1">
                                <Clock class="size-3 text-primary" />
                                {{ shift.start_time }} – {{ shift.end_time }}
                            </p>
                        </div>
                    </div>

                    <!-- Servicio y camas asignadas -->
                    <div
                        class="flex flex-wrap items-center gap-1.5 text-[11px]"
                    >
                        <Badge variant="secondary" class="text-[11px]">
                            {{ shift.service_area }}
                        </Badge>
                        <span
                            v-for="bed in shift.assigned_beds"
                            :key="bed"
                            class="rounded-md border border-border bg-muted/40 px-2 py-0.5 text-muted-foreground"
                        >
                            {{ bed }}
                        </span>
                    </div>

                    <!-- Resumen concatenado de Control de Enfermería -->
                    <div
                        v-if="
                            shift.staff_category === 'nurse' ||
                            shift.nursing_summary.rounds_count > 0
                        "
                        class="rounded-xl border border-primary/20 bg-primary/5 p-3 text-xs"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 font-semibold text-foreground"
                            >
                                <HeartPulse class="size-3.5 text-primary" />
                                Vinculado a Control de Enfermería
                            </span>
                            <span
                                class="text-[11px] font-medium text-muted-foreground tabular-nums"
                            >
                                {{ shift.nursing_summary.rounds_count }} rondas ·
                                {{ shift.nursing_summary.critical_beds_count }}
                                críticas ·
                                {{ shift.nursing_summary.open_alerts_count }}
                                alertas
                            </span>
                        </div>

                        <div
                            v-if="shift.handover_notes"
                            class="mt-2 border-t border-primary/15 pt-2 text-[11px] text-muted-foreground"
                        >
                            <strong class="mb-0.5 block text-foreground"
                                >Nota SBAR:</strong
                            >
                            <RichTextContent
                                :content="shift.handover_notes"
                                compact
                            />
                        </div>
                    </div>

                    <div
                        v-else-if="shift.handover_notes"
                        class="rounded-lg border border-border bg-muted/30 p-2.5 text-[11px] text-muted-foreground"
                    >
                        <strong class="mb-0.5 block text-foreground"
                            >Consigna:</strong
                        >
                        <RichTextContent
                            :content="shift.handover_notes"
                            compact
                        />
                    </div>

                    <p
                        v-if="shift.next_shift"
                        class="inline-flex items-center gap-1.5 text-[11px] text-muted-foreground"
                    >
                        <UserCheck class="size-3.5 text-primary" />
                        Relevo asignado:
                        <strong class="text-foreground">
                            {{ shift.next_shift.staff_name }} ({{
                                shift.next_shift.code
                            }}
                            · {{ shift.next_shift.schedule }})
                        </strong>
                    </p>
                </div>

                <!-- Acciones de la guardia -->
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3"
                >
                    <div class="flex flex-wrap items-center gap-1.5">
                        <Button
                            v-if="
                                can.accessNursingCare &&
                                shift.staff_category === 'nurse'
                            "
                            as-child
                            size="sm"
                            class="h-8 gap-1.5 text-xs"
                        >
                            <Link
                                :href="
                                    nursingCareIndexRoute.url(undefined, {
                                        query: { shift_id: shift.id },
                                    })
                                "
                            >
                                <HeartPulse class="size-3.5" />
                                <span>Abrir Panel Enfermería</span>
                            </Link>
                        </Button>

                        <Button
                            v-if="can.update && shift.status === 'scheduled'"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-8 gap-1 text-xs"
                            @click="activateShift(shift)"
                        >
                            <Play class="size-3 text-primary" />
                            <span>Iniciar guardia</span>
                        </Button>

                        <Button
                            v-if="
                                can.update &&
                                (shift.status === 'active' ||
                                    shift.status === 'handover')
                            "
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-8 gap-1 text-xs"
                            @click="openHandoverDialog(shift)"
                        >
                            <ArrowRightLeft class="size-3 text-primary" />
                            <span>Relevo SBAR</span>
                        </Button>
                    </div>

                    <div class="flex items-center gap-1">
                        <Button
                            v-if="can.update"
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :aria-label="`Editar guardia ${shift.code}`"
                            @click="openEditDialog(shift)"
                        >
                            <Pencil class="size-3.5" />
                        </Button>
                        <Button
                            v-if="can.delete"
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-8 text-muted-foreground hover:text-destructive"
                            :aria-label="`Eliminar guardia ${shift.code}`"
                            @click="deleteShift(shift)"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>
                </div>
            </article>
        </div>

        <!-- Modales -->
        <StaffShiftFormDialog
            v-model:open="formOpen"
            :editing-shift="editingShift"
            :service-areas="serviceAreas"
            :today="today"
        />

        <StaffShiftHandoverDialog
            v-model:open="handoverOpen"
            :shift="handoverShift"
            :handover-targets="handoverTargets"
        />
    </div>
</template>
