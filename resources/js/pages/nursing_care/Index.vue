<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRightLeft,
    CalendarClock,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Clock,
    Package,
    PackagePlus,
    Pill,
    Plus,
    Search,
    Stethoscope,
    Thermometer,
    Trash2,
    UserCheck,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import NursingCareActionDialogs, {
    type ActiveNursingModal,
} from '@/components/nursing_care/NursingCareActionDialogs.vue';
import { Badge } from '@/components/ui/badge';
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
import {
    destroy as destroyCareRoute,
    index as nursingCareIndexRoute,
    toggleTask as toggleTaskRoute,
} from '@/routes/nursing-care';
import { resolve as resolveAlertRoute } from '@/routes/nursing-care/alerts';
import { restock as restockInventoryRoute } from '@/routes/nursing-care/inventory';
import { index as staffShiftsIndexRoute } from '@/routes/staff-shifts';
import type {
    DutyTeamMember,
    NursingAlertItem,
    NursingCareRecordItem,
    NursingInventoryItemDto,
    ShiftHeaderSummary,
} from '@/types/nursing_care';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Control de Enfermería', href: nursingCareIndexRoute().url },
        ],
    }),
});

const props = defineProps<{
    activeShift: ShiftHeaderSummary | null;
    nursingShifts: ShiftHeaderSummary[];
    teamOnDuty: DutyTeamMember[];
    careRecords: NursingCareRecordItem[];
    criticalBeds: NursingCareRecordItem[];
    alerts: NursingAlertItem[];
    inventoryItems: NursingInventoryItemDto[];
    search: string;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        accessStaffShifts: boolean;
        manageHandover: boolean;
    };
}>();

const searchInput = ref(props.search ?? '');
const activeModal = ref<ActiveNursingModal>(null);
const selectedRecord = ref<NursingCareRecordItem | null>(null);

const selectedShiftId = computed({
    get: () => (props.activeShift ? String(props.activeShift.id) : ''),
    set: (val: string) => {
        if (!val) {
            return;
        }
        router.get(
            nursingCareIndexRoute.url(),
            { shift_id: val, search: searchInput.value || undefined },
            { preserveScroll: true },
        );
    },
});

const filteredRecords = computed(() => {
    const q = searchInput.value.trim().toLowerCase();
    if (!q) {
        return props.careRecords;
    }

    return props.careRecords.filter(
        (rec) =>
            rec.patient_name.toLowerCase().includes(q) ||
            rec.bed_code.toLowerCase().includes(q) ||
            rec.care_tasks.some((t) => t.label.toLowerCase().includes(q)),
    );
});

const openAlerts = computed(() =>
    props.alerts.filter((a) => a.status === 'open'),
);

const resolvedAlertsCount = computed(
    () => props.alerts.filter((a) => a.status === 'resolved').length,
);

const inventoryByCart = computed(() => {
    const map: Record<string, NursingInventoryItemDto[]> = {};
    for (const item of props.inventoryItems) {
        if (!map[item.cart_name]) {
            map[item.cart_name] = [];
        }
        map[item.cart_name].push(item);
    }
    return map;
});

const currentShiftIndex = computed(() =>
    props.nursingShifts.findIndex((s) => s.id === props.activeShift?.id),
);

function navigateShift(offset: -1 | 1): void {
    const target = props.nursingShifts[currentShiftIndex.value + offset];
    if (!target) {
        return;
    }
    selectedShiftId.value = String(target.id);
}

function openToolModal(
    modal: ActiveNursingModal,
    record: NursingCareRecordItem | null = null,
): void {
    selectedRecord.value = record ?? props.careRecords[0] ?? null;
    activeModal.value = modal;
}

function handleToggleTask(
    record: NursingCareRecordItem,
    taskId: string,
): void {
    if (!props.can.update) {
        return;
    }
    router.patch(
        toggleTaskRoute.url({ nursingCareRecord: record.id }),
        { task_id: taskId },
        { preserveScroll: true },
    );
}

function handleAlertAction(alert: NursingAlertItem): void {
    if (alert.action_type === 'handover') {
        openToolModal('handover');
        return;
    }

    if (!props.can.update) {
        return;
    }

    const noteByType: Record<NursingAlertItem['action_type'], string> = {
        review: 'Revisado en cama y vía permeabilizada.',
        notify_doctor: 'Médico de guardia notificado por alteración clínica.',
        confirm_med: 'Administración de medicación confirmada en horario.',
        handover: 'Transferencia iniciada.',
    };

    router.patch(
        resolveAlertRoute.url({ nursingAlert: alert.id }),
        { resolution_note: noteByType[alert.action_type] },
        { preserveScroll: true },
    );
}

function handleQuickRestock(item: NursingInventoryItemDto): void {
    if (!props.can.create) {
        return;
    }
    router.post(
        restockInventoryRoute.url(),
        { inventory_item_id: item.id },
        { preserveScroll: true },
    );
}

function handleDeleteRecord(record: NursingCareRecordItem): void {
    if (!props.can.delete) {
        return;
    }
    router.delete(destroyCareRoute.url({ nursingCareRecord: record.id }), { preserveScroll: true });
}

function severityBarWidth(value: number | undefined, max: number): string {
    if (!value || max <= 0) {
        return '35%';
    }
    const pct = Math.min(100, Math.max(25, Math.round((value / max) * 100)));
    return `${pct}%`;
}

function formatRoundTime(time: string): string {
    return `Ronda ${time}`;
}
</script>

<template>
    <div class="crud-page pb-10">
        <Head title="Control de Enfermería" />

        <!-- =============================================================== -->
        <!-- CABECERA PERSONALIZADA + GUARDIA ACTIVA CONCATENADA             -->
        <!-- =============================================================== -->
        <div
            class="app-surface-card flex flex-col gap-4 p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between"
        >
            <div class="flex items-start gap-3.5">
                <div
                    class="flex size-12 shrink-0 items-center justify-center rounded-full border-2 border-primary/30 bg-primary/12 text-sm font-bold text-primary"
                >
                    {{
                        activeShift
                            ? activeShift.staff_name
                                  .replace(/^(Enf\.|Dr\.|Dra\.|Téc\.)\s+/i, '')
                                  .slice(0, 2)
                                  .toUpperCase()
                            : 'EN'
                    }}
                </div>
                <div class="min-w-0 space-y-1">
                    <Heading
                        variant="page"
                        :title="
                            activeShift
                                ? `Bienvenida de nuevo, ${activeShift.staff_name}`
                                : 'Control de Enfermería'
                        "
                        :description="
                            activeShift
                                ? `${activeShift.service_area} · ${activeShift.shift_type_label} (${activeShift.start_time} – ${activeShift.end_time}) · Guardia ${activeShift.code}`
                                : 'Gestión de rondas de cuidados, constantes vitales, alertas e inventario de medicación.'
                        "
                    />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- Buscador rápido (Quick search de la imagen) -->
                <div class="relative w-full sm:w-52">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="nc-quick-search"
                        name="quick_search"
                        v-model="searchInput"
                        type="search"
                        placeholder="Buscar cama o paciente..."
                        class="h-9 bg-muted/40 pl-8 text-xs"
                    />
                </div>

                <!-- Selector de Guardia Activa -->
                <div v-if="nursingShifts.length > 0" class="w-full sm:w-56">
                    <Select v-model="selectedShiftId">
                        <SelectTrigger
                            id="nc-shift-selector"
                            aria-label="Cambiar guardia de enfermería"
                            class="h-9 w-full bg-card text-xs"
                        >
                            <SelectValue placeholder="Seleccionar guardia" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="shift in nursingShifts"
                                :key="shift.id"
                                :value="String(shift.id)"
                            >
                                {{ shift.code }} · {{ shift.shift_type_label }}
                                ({{ shift.staff_name }})
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <!-- Botón concatenado hacia Guardias Asistenciales -->
                <Button
                    v-if="can.accessStaffShifts"
                    as-child
                    variant="outline"
                    size="sm"
                    class="h-9 gap-1.5 text-xs"
                >
                    <Link :href="staffShiftsIndexRoute().url">
                        <CalendarClock class="size-3.5 text-primary" />
                        <span>Guardias Asistenciales</span>
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Franja del equipo médico-asistencial de guardia concatenado -->
        <div
            v-if="teamOnDuty.length > 0"
            class="flex flex-wrap items-center gap-2 rounded-xl border border-border bg-muted/30 px-4 py-2.5 text-xs"
        >
            <span
                class="inline-flex items-center gap-1.5 font-semibold text-foreground"
            >
                <UserCheck class="size-3.5 text-primary" />
                Equipo en guardia ({{ activeShift?.service_area }}):
            </span>

            <div
                v-for="member in teamOnDuty"
                :key="member.id"
                class="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-1 text-[11px]"
            >
                <Stethoscope
                    v-if="member.staff_category === 'doctor'"
                    class="size-3 text-primary"
                />
                <Package
                    v-else-if="member.staff_category === 'assistance'"
                    class="size-3 text-amber-600 dark:text-amber-400"
                />
                <Clock v-else class="size-3 text-sky-600 dark:text-sky-400" />
                <span class="font-semibold text-foreground">
                    {{ member.staff_name }}
                </span>
                <span class="text-muted-foreground">
                    · {{ member.staff_category_label }}
                </span>
                <span class="text-muted-foreground tabular-nums">
                    ({{ member.schedule }})
                </span>
            </div>

            <button
                v-if="can.manageHandover && activeShift"
                type="button"
                class="ml-auto inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                @click="openToolModal('handover')"
            >
                <ArrowRightLeft class="size-3.5" />
                <span>Entrega SBAR</span>
            </button>
        </div>

        <!-- =============================================================== -->
        <!-- CUERPO PRINCIPAL: 8 COL IZQUIERDA | 4 COL DERECHA               -->
        <!-- =============================================================== -->
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
            <!-- COLUMNA IZQUIERDA (8 col): Ronda de Cuidados + Camas Críticas + Inventario -->
            <div class="space-y-5 lg:col-span-8">
                <!-- 1. PANEL DE CUIDADOS · RONDA DE CUIDADOS -->
                <section class="app-surface-card overflow-hidden">
                    <header
                        class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-4"
                    >
                        <div class="space-y-0.5">
                            <h2 class="text-base font-bold text-foreground">
                                Panel de Cuidados -
                                {{
                                    activeShift?.shift_type_label ??
                                    'Turno Mañana'
                                }}
                            </h2>
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <ClipboardList class="size-3.5 text-primary" />
                                <span>Ronda de Cuidados</span>
                                <span class="tabular-nums">
                                    · {{ filteredRecords.length }} pacientes en
                                    seguimiento
                                </span>
                            </p>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                class="size-8"
                                :disabled="currentShiftIndex <= 0"
                                aria-label="Guardia anterior"
                                @click="navigateShift(-1)"
                            >
                                <ChevronLeft class="size-4" />
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                class="size-8"
                                :disabled="
                                    currentShiftIndex < 0 ||
                                    currentShiftIndex >=
                                        nursingShifts.length - 1
                                "
                                aria-label="Guardia siguiente"
                                @click="navigateShift(1)"
                            >
                                <ChevronRight class="size-4" />
                            </Button>
                        </div>
                    </header>

                    <!-- Encabezado de columnas estilo imagen -->
                    <div
                        class="hidden grid-cols-12 border-b border-border/70 bg-muted/25 px-5 py-2 text-[11px] font-semibold text-muted-foreground sm:grid"
                    >
                        <span class="col-span-2">Hora</span>
                        <span class="col-span-10">Pacientes y Cuidados</span>
                    </div>

                    <!-- Timeline de rondas -->
                    <div
                        v-if="filteredRecords.length === 0"
                        class="px-5 py-12 text-center text-xs text-muted-foreground"
                    >
                        No hay pacientes registrados en esta guardia. Pulsa
                        <strong>+ Nuevo Registro de Cuidados</strong> para
                        comenzar la ronda.
                    </div>

                    <div v-else class="divide-y divide-border/70">
                        <article
                            v-for="record in filteredRecords"
                            :key="record.id"
                            class="grid grid-cols-1 gap-3 px-5 py-4 transition-colors hover:bg-muted/20 sm:grid-cols-12 sm:items-start"
                        >
                            <!-- Columna Hora -->
                            <div
                                class="flex items-center gap-2 sm:col-span-2 sm:flex-col sm:items-start sm:pt-1"
                            >
                                <span
                                    class="inline-flex items-center rounded-md bg-primary/10 px-2 py-0.5 text-xs font-bold text-primary tabular-nums"
                                >
                                    {{ formatRoundTime(record.round_time) }}
                                </span>
                                <span
                                    class="text-[11px] text-muted-foreground tabular-nums"
                                >
                                    {{ record.completed_tasks }}/{{
                                        record.total_tasks
                                    }}
                                    listas
                                </span>
                            </div>

                            <!-- Tarjeta del Paciente + Checklist -->
                            <div
                                class="rounded-xl border border-border bg-card p-3.5 shadow-2xs sm:col-span-10"
                                :class="
                                    record.is_critical
                                        ? 'border-destructive/40'
                                        : ''
                                "
                            >
                                <div
                                    class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between"
                                >
                                    <!-- Identidad paciente y cama -->
                                    <div
                                        class="flex min-w-0 items-center gap-3 md:w-[220px] md:shrink-0"
                                    >
                                        <div
                                            class="flex size-10 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                                            :class="
                                                record.is_critical
                                                    ? 'bg-destructive/15 text-destructive'
                                                    : 'bg-primary/12 text-primary'
                                            "
                                        >
                                            {{ record.patient_initials }}
                                        </div>
                                        <div class="min-w-0">
                                            <p
                                                class="truncate text-sm font-bold text-foreground"
                                            >
                                                {{ record.patient_name }}
                                            </p>
                                            <div
                                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                                            >
                                                <span>({{ record.bed_code }})</span>
                                                <Badge
                                                    v-if="record.is_critical"
                                                    variant="destructive"
                                                    class="h-4 px-1.5 text-[10px]"
                                                >
                                                    Crítica
                                                </Badge>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Checklist de tareas interactivas -->
                                    <div class="flex-1 space-y-1.5">
                                        <button
                                            v-for="task in record.care_tasks"
                                            :key="task.id"
                                            type="button"
                                            :disabled="!can.update"
                                            class="flex w-full items-center gap-2 rounded-md px-2 py-1 text-left text-xs transition-colors hover:bg-muted/60"
                                            @click="
                                                handleToggleTask(
                                                    record,
                                                    task.id,
                                                )
                                            "
                                        >
                                            <span
                                                class="size-2 shrink-0 rounded-full"
                                                :class="
                                                    task.completed
                                                        ? 'bg-emerald-500'
                                                        : 'bg-primary'
                                                "
                                            />
                                            <span
                                                class="flex-1 font-medium"
                                                :class="
                                                    task.completed
                                                        ? 'text-muted-foreground line-through'
                                                        : 'text-foreground'
                                                "
                                            >
                                                {{ task.label }}
                                            </span>
                                            <CheckCircle2
                                                v-if="task.completed"
                                                class="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400"
                                            />
                                            <span
                                                v-if="task.completed_at"
                                                class="text-[10px] text-muted-foreground tabular-nums"
                                            >
                                                {{ task.completed_at }}
                                            </span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Pie de acciones rápidas por paciente -->
                                <div
                                    class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-2.5 text-[11px]"
                                >
                                    <div
                                        class="flex flex-wrap items-center gap-2 text-muted-foreground tabular-nums"
                                    >
                                        <span>
                                            PA:
                                            <strong class="text-foreground">{{
                                                record.vitals.bp ?? '--'
                                            }}</strong>
                                        </span>
                                        <span>·</span>
                                        <span>
                                            FC:
                                            <strong class="text-foreground"
                                                >{{
                                                    record.vitals.hr ?? '--'
                                                }}
                                                lpm</strong
                                            >
                                        </span>
                                        <span>·</span>
                                        <span>
                                            Temp:
                                            <strong class="text-foreground"
                                                >{{
                                                    record.vitals.temp ?? '--'
                                                }}
                                                °C</strong
                                            >
                                        </span>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-7 gap-1 px-2 text-[11px]"
                                            @click="
                                                openToolModal('vitals', record)
                                            "
                                        >
                                            <Thermometer class="size-3 text-primary" />
                                            Constantes
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-7 gap-1 px-2 text-[11px]"
                                            @click="
                                                openToolModal(
                                                    'medication',
                                                    record,
                                                )
                                            "
                                        >
                                            <Pill class="size-3 text-primary" />
                                            Medicación
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-7 gap-1 px-2 text-[11px]"
                                            @click="
                                                openToolModal(
                                                    'evolution',
                                                    record,
                                                )
                                            "
                                        >
                                            <ClipboardList
                                                class="size-3 text-primary"
                                            />
                                            Evolución ({{
                                                record.evolution_notes.length
                                            }})
                                        </Button>
                                        <Button
                                            v-if="can.delete"
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            class="size-7 text-muted-foreground hover:text-destructive"
                                            :aria-label="`Eliminar ronda de ${record.patient_name}`"
                                            @click="handleDeleteRecord(record)"
                                        >
                                            <Trash2 class="size-3.5" />
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </div>
                </section>

                <!-- 2. CAMAS CRÍTICAS / MONITOREO + INVENTARIO DE MEDICACIÓN -->
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <!-- Camas Críticas / Monitoreo (exacto del diseño inferior izquierdo) -->
                    <section class="app-surface-card flex flex-col p-5">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="text-sm font-bold text-foreground">
                                Camas Críticas / Monitoreo
                            </h3>
                            <Badge
                                variant="destructive"
                                class="text-[11px] tabular-nums"
                            >
                                {{ criticalBeds.length }} activas
                            </Badge>
                        </div>

                        <div
                            v-if="criticalBeds.length === 0"
                            class="flex flex-1 items-center justify-center rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground"
                        >
                            Sin camas en estado crítico en esta guardia.
                        </div>

                        <div v-else class="space-y-3.5">
                            <div
                                v-for="bed in criticalBeds"
                                :key="bed.id"
                                class="rounded-xl border border-border bg-muted/30 p-3.5"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <div>
                                        <p
                                            class="text-sm font-bold text-foreground"
                                        >
                                            {{ bed.bed_code }}
                                        </p>
                                        <p
                                            class="text-[11px] text-muted-foreground"
                                        >
                                            {{ bed.patient_name }}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        class="h-7 px-3 text-xs"
                                        @click="openToolModal('vitals', bed)"
                                    >
                                        {{
                                            (bed.vitals.glucose ?? 0) >= 180
                                                ? 'Revisar'
                                                : 'Alerta'
                                        }}
                                    </Button>
                                </div>

                                <!-- Barras de constantes vitales estilo imagen -->
                                <div
                                    v-if="(bed.vitals.glucose ?? 0) >= 180"
                                    class="mt-3 space-y-1.5 text-xs tabular-nums"
                                >
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <span class="text-muted-foreground"
                                            >Glu:</span
                                        >
                                        <span
                                            class="font-bold text-destructive"
                                        >
                                            {{ bed.vitals.glucose }} mg/dL
                                        </span>
                                    </div>
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <span class="text-muted-foreground"
                                            >Cetonas:</span
                                        >
                                        <span class="font-semibold text-foreground">
                                            {{ bed.vitals.ketones ?? 'Neg' }}
                                        </span>
                                    </div>
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <span class="text-muted-foreground"
                                            >Insulina:</span
                                        >
                                        <span
                                            class="font-semibold text-emerald-600 dark:text-emerald-400"
                                        >
                                            {{ bed.vitals.insulin ?? 'Ok' }}
                                        </span>
                                    </div>
                                </div>

                                <div
                                    v-else
                                    class="mt-3 space-y-2 text-xs tabular-nums"
                                >
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="w-24 shrink-0 text-muted-foreground"
                                        >
                                            PA:
                                            <strong class="text-foreground">{{
                                                bed.vitals.bp
                                            }}</strong>
                                        </span>
                                        <div
                                            class="h-2 flex-1 overflow-hidden rounded-full bg-border"
                                        >
                                            <div
                                                class="h-full rounded-full bg-destructive"
                                                style="width: 82%"
                                            />
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="w-24 shrink-0 text-muted-foreground"
                                        >
                                            FC:
                                            <strong class="text-foreground"
                                                >{{ bed.vitals.hr }} lpm</strong
                                            >
                                        </span>
                                        <div
                                            class="h-2 flex-1 overflow-hidden rounded-full bg-border"
                                        >
                                            <div
                                                class="h-full rounded-full bg-amber-500"
                                                :style="{
                                                    width: severityBarWidth(
                                                        bed.vitals.hr,
                                                        140,
                                                    ),
                                                }"
                                            />
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="w-24 shrink-0 text-muted-foreground"
                                        >
                                            Temp:
                                            <strong class="text-foreground"
                                                >{{
                                                    bed.vitals.temp
                                                }}
                                                °C</strong
                                            >
                                        </span>
                                        <div
                                            class="h-2 flex-1 overflow-hidden rounded-full bg-border"
                                        >
                                            <div
                                                class="h-full rounded-full bg-amber-500"
                                                style="width: 72%"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Ronda Siguiente -->
                        <div
                            class="mt-4 flex items-center justify-between gap-2 rounded-lg border border-border bg-muted/40 px-3 py-2.5 text-xs"
                        >
                            <div class="min-w-0">
                                <p class="font-bold text-foreground">
                                    Ronda Siguiente
                                </p>
                                <p
                                    class="truncate text-[11px] text-muted-foreground"
                                >
                                    {{
                                        activeShift?.assigned_beds.join(', ') ||
                                        'Cama 210, 202, 203...'
                                    }}
                                </p>
                            </div>
                            <Badge
                                variant="secondary"
                                class="shrink-0 text-[11px] tabular-nums"
                            >
                                En 30 min
                            </Badge>
                        </div>
                    </section>

                    <!-- Inventario de Medicación (Carro A / Carro B) -->
                    <section class="app-surface-card flex flex-col p-5">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="text-sm font-bold text-foreground">
                                Inventario de Medicación
                            </h3>
                            <Button
                                v-if="can.create"
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-7 gap-1 px-2.5 text-[11px]"
                                @click="openToolModal('restock')"
                            >
                                <PackagePlus class="size-3" />
                                Solicitar
                            </Button>
                        </div>

                        <div class="space-y-3.5">
                            <div
                                v-for="(items, cartName) in inventoryByCart"
                                :key="cartName"
                                class="space-y-2 rounded-xl border border-border bg-muted/25 p-3"
                            >
                                <p
                                    class="text-xs font-bold tracking-wide text-primary uppercase"
                                >
                                    {{ cartName }}
                                </p>

                                <div class="divide-y divide-border/60">
                                    <div
                                        v-for="item in items"
                                        :key="item.id"
                                        class="flex items-center justify-between gap-2 py-1.5 text-xs first:pt-0 last:pb-0"
                                    >
                                        <div class="min-w-0">
                                            <p
                                                class="truncate font-medium text-foreground"
                                            >
                                                {{ item.item_name }}
                                            </p>
                                            <p
                                                class="text-[10px] text-muted-foreground tabular-nums"
                                            >
                                                Stock: {{ item.quantity }}
                                                {{ item.unit }}
                                            </p>
                                        </div>

                                        <div class="flex shrink-0 items-center gap-1.5">
                                            <Badge
                                                :variant="
                                                    item.restock_status ===
                                                    'requested'
                                                        ? 'default'
                                                        : item.restock_status ===
                                                            'waiting'
                                                          ? 'secondary'
                                                          : 'outline'
                                                "
                                                class="text-[10px]"
                                            >
                                                {{
                                                    item.restock_status ===
                                                    'requested'
                                                        ? 'Solicitado'
                                                        : item.restock_status ===
                                                            'waiting'
                                                          ? 'En espera'
                                                          : 'Disponible'
                                                }}
                                            </Badge>
                                            <button
                                                v-if="
                                                    can.create &&
                                                    item.restock_status === 'ok'
                                                "
                                                type="button"
                                                class="text-[11px] font-semibold text-primary hover:underline"
                                                @click="
                                                    handleQuickRestock(item)
                                                "
                                            >
                                                Pedir
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <!-- COLUMNA DERECHA (4 col): Alertas y Pendientes + Herramientas de Enfermería -->
            <div class="space-y-5 lg:col-span-4">
                <!-- 1. ALERTAS Y PENDIENTES (exacto del panel derecho de la imagen) -->
                <section class="app-surface-card p-5">
                    <div class="mb-4 flex items-center justify-between gap-2">
                        <h2 class="text-base font-bold text-foreground">
                            Alertas y Pendientes
                        </h2>
                        <Badge
                            variant="outline"
                            class="text-[11px] tabular-nums"
                        >
                            {{ openAlerts.length }} abiertas
                        </Badge>
                    </div>

                    <div
                        v-if="openAlerts.length === 0"
                        class="rounded-xl border border-dashed border-border p-5 text-center text-xs text-muted-foreground"
                    >
                        Todas las alertas y pendientes de la guardia fueron
                        gestionadas.
                    </div>

                    <div v-else class="space-y-3">
                        <div
                            v-for="alert in openAlerts"
                            :key="alert.id"
                            class="rounded-xl border p-3.5 transition-colors"
                            :class="
                                alert.severity === 'alert'
                                    ? 'border-destructive/30 bg-destructive/5'
                                    : 'border-border bg-muted/30'
                            "
                        >
                            <div
                                class="flex items-start justify-between gap-2"
                            >
                                <p class="text-xs font-bold text-foreground">
                                    {{ alert.bed_or_scope }}
                                </p>
                                <span
                                    class="inline-flex items-center gap-1 text-[11px] font-semibold"
                                    :class="
                                        alert.severity === 'alert'
                                            ? 'text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    <AlertTriangle
                                        v-if="alert.severity === 'alert'"
                                        class="size-3"
                                    />
                                    {{
                                        alert.severity === 'alert'
                                            ? 'Alerta'
                                            : 'Pendiente'
                                    }}
                                </span>
                            </div>

                            <div
                                class="mt-2 flex items-center justify-between gap-2"
                            >
                                <p
                                    class="min-w-0 text-xs text-muted-foreground"
                                >
                                    {{ alert.title }}
                                </p>
                                <Button
                                    type="button"
                                    size="sm"
                                    class="h-7 shrink-0 px-3 text-[11px]"
                                    @click="handleAlertAction(alert)"
                                >
                                    {{ alert.action_label }}
                                </Button>
                            </div>
                        </div>
                    </div>

                    <p
                        v-if="resolvedAlertsCount > 0"
                        class="mt-3 text-right text-[11px] text-muted-foreground tabular-nums"
                    >
                        {{ resolvedAlertsCount }} atendidas en esta guardia
                    </p>

                    <!-- Botón CTA inferior "+ Nuevo Registro de Cuidados" -->
                    <Button
                        v-if="can.create && activeShift"
                        type="button"
                        class="mt-4 h-10 w-full gap-1.5 text-xs font-semibold"
                        @click="openToolModal('new-round')"
                    >
                        <Plus class="size-4" />
                        <span>Nuevo Registro de Cuidados</span>
                    </Button>
                </section>

                <!-- 2. HERRAMIENTAS DE ENFERMERÍA (Grilla 2×2 exacta de la imagen) -->
                <section class="app-surface-card p-5">
                    <h3 class="mb-4 text-sm font-bold text-foreground">
                        Herramientas de Enfermería
                    </h3>

                    <div class="grid grid-cols-2 gap-3">
                        <button
                            type="button"
                            class="flex flex-col items-center justify-center gap-2 rounded-xl border border-border bg-muted/30 px-3 py-4 text-center transition-colors hover:border-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="openToolModal('vitals')"
                        >
                            <span
                                class="flex size-10 items-center justify-center rounded-full bg-primary/15 text-primary"
                            >
                                <Thermometer class="size-5" />
                            </span>
                            <span class="text-xs font-semibold text-foreground">
                                Registrar Constantes
                            </span>
                        </button>

                        <button
                            type="button"
                            class="flex flex-col items-center justify-center gap-2 rounded-xl border border-border bg-muted/30 px-3 py-4 text-center transition-colors hover:border-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="openToolModal('medication')"
                        >
                            <span
                                class="flex size-10 items-center justify-center rounded-full bg-primary/15 text-primary"
                            >
                                <Pill class="size-5" />
                            </span>
                            <span class="text-xs font-semibold text-foreground">
                                Administrar Medicación
                            </span>
                        </button>

                        <button
                            type="button"
                            class="flex flex-col items-center justify-center gap-2 rounded-xl border border-border bg-muted/30 px-3 py-4 text-center transition-colors hover:border-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="openToolModal('evolution')"
                        >
                            <span
                                class="flex size-10 items-center justify-center rounded-full bg-primary/15 text-primary"
                            >
                                <ClipboardList class="size-5" />
                            </span>
                            <span class="text-xs font-semibold text-foreground">
                                Hoja de Evolución
                            </span>
                        </button>

                        <button
                            type="button"
                            class="flex flex-col items-center justify-center gap-2 rounded-xl border border-border bg-muted/30 px-3 py-4 text-center transition-colors hover:border-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="openToolModal('restock')"
                        >
                            <span
                                class="flex size-10 items-center justify-center rounded-full bg-primary/15 text-primary"
                            >
                                <PackagePlus class="size-5" />
                            </span>
                            <span class="text-xs font-semibold text-foreground">
                                Solicitud Almacén
                            </span>
                        </button>
                    </div>
                </section>
            </div>
        </div>

        <!-- Modales interactivos de herramientas y relevo SBAR -->
        <NursingCareActionDialogs
            :active-modal="activeModal"
            :active-shift="activeShift"
            :nursing-shifts="nursingShifts"
            :care-records="careRecords"
            :selected-record="selectedRecord"
            :inventory-items="inventoryItems"
            @close="activeModal = null"
        />
    </div>
</template>
