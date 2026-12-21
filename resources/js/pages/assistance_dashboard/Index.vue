<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Building2,
    CalendarPlus,
    Check,
    CheckCircle2,
    ClipboardList,
    Clock,
    Monitor,
    Search,
    Ticket,
    Truck,
    UserCheck,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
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
import {
    INITIAL_ASSISTANCE_CHECKINS,
    INITIAL_ASSISTANCE_LOGISTICS,
    INITIAL_ASSISTANCE_ROOMS,
} from '@/data/assistanceDashboardMock';
import { dashboard } from '@/routes';
import { index as assistanceDashboardIndexRoute } from '@/routes/assistance-dashboard';
import type {
    AdmissionCheckinStatus,
    AssistanceCheckinItem,
    AssistanceLogisticsTask,
    AssistanceRoomStatusItem,
    ConsultingRoomOperationalStatus,
} from '@/types/assistance_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Personal Asistencial',
                href: assistanceDashboardIndexRoute().url,
            },
        ],
    }),
});

type AuthProps = {
    auth?: {
        user?: {
            name?: string;
        } | null;
    };
};

const page = usePage<AuthProps>();
const staffName = computed(
    () => page.props.auth?.user?.name || 'Coordinación de Admisiones',
);

const checkins = ref<AssistanceCheckinItem[]>(
    INITIAL_ASSISTANCE_CHECKINS.map((item) => ({ ...item })),
);
const rooms = ref<AssistanceRoomStatusItem[]>(
    INITIAL_ASSISTANCE_ROOMS.map((item) => ({ ...item })),
);
const logisticsTasks = ref<AssistanceLogisticsTask[]>(
    INITIAL_ASSISTANCE_LOGISTICS.map((item) => ({ ...item })),
);

const checkinFilter = ref<'all' | AdmissionCheckinStatus>('all');
const checkinSearch = ref('');

const toastTitle = ref('');
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function showToast(title: string, message: string): void {
    toastTitle.value = title;
    toastMessage.value = message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3000);
}

const pendingCheckinsCount = computed(
    () =>
        checkins.value.filter(
            (c) => c.status === 'pending_arrival' || c.status === 'pending_docs',
        ).length,
);

const waitingTriageCount = computed(
    () =>
        checkins.value.filter(
            (c) => c.status === 'checked_in' || c.status === 'in_triage',
        ).length,
);

const availableRoomsCount = computed(
    () => rooms.value.filter((r) => r.status === 'available').length,
);

const activeLogisticsCount = computed(
    () => logisticsTasks.value.filter((t) => t.status !== 'completed').length,
);

const filteredCheckins = computed(() => {
    const query = checkinSearch.value.trim().toLowerCase();

    return checkins.value.filter((item) => {
        if (
            checkinFilter.value !== 'all' &&
            item.status !== checkinFilter.value
        ) {
            return false;
        }
        if (!query) {
            return true;
        }
        return (
            item.patientName.toLowerCase().includes(query) ||
            item.documentId.toLowerCase().includes(query) ||
            item.specialty.toLowerCase().includes(query)
        );
    });
});

function checkinStatusLabel(status: AdmissionCheckinStatus): string {
    switch (status) {
        case 'pending_arrival':
            return 'Por confirmar';
        case 'pending_docs':
            return 'Validar seguro';
        case 'checked_in':
            return 'Admitido';
        case 'in_triage':
            return 'En triaje';
    }
}

function checkinStatusClass(status: AdmissionCheckinStatus): string {
    switch (status) {
        case 'pending_docs':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
        case 'checked_in':
            return 'bg-primary/12 text-primary';
        case 'in_triage':
            return 'bg-muted text-muted-foreground';
        default:
            return 'bg-muted/70 text-foreground/80';
    }
}

function roomStatusLabel(status: ConsultingRoomOperationalStatus): string {
    switch (status) {
        case 'available':
            return 'Disponible';
        case 'occupied':
            return 'En consulta';
        case 'cleaning':
            return 'En limpieza';
    }
}

function roomStatusClass(status: ConsultingRoomOperationalStatus): string {
    switch (status) {
        case 'available':
            return 'bg-primary/12 text-primary';
        case 'cleaning':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
        default:
            return 'bg-muted text-muted-foreground';
    }
}

function advanceCheckin(item: AssistanceCheckinItem): void {
    if (item.status === 'pending_arrival' || item.status === 'pending_docs') {
        item.status = 'checked_in';
        item.note = 'Check-in confirmado · Listo para triaje';
        showToast(
            'Check-in completado',
            `${item.patientName} admitido para ${item.specialty} (${item.room}).`,
        );
        return;
    }

    if (item.status === 'checked_in') {
        item.status = 'in_triage';
        item.note = 'Enviado a estación de triaje';
        showToast(
            'Enviado a triaje',
            `${item.patientName} transferido a enfermería de preconsulta.`,
        );
    }
}

function cycleRoomStatus(room: AssistanceRoomStatusItem): void {
    if (room.status === 'cleaning') {
        room.status = 'available';
        showToast(
            `${room.name} habilitado`,
            'Limpieza confirmada y consultorio disponible para atención.',
        );
        return;
    }

    if (room.status === 'available') {
        room.status = 'occupied';
        showToast(
            `${room.name} en consulta`,
            `Estado actualizado con ${room.assignedDoctor}.`,
        );
        return;
    }

    room.status = 'cleaning';
    showToast(
        `${room.name} en limpieza`,
        'Se solicitó higienización antes del siguiente paciente.',
    );
}

function advanceLogistics(task: AssistanceLogisticsTask): void {
    if (task.status === 'pending') {
        task.status = 'in_progress';
        showToast('Solicitud tomada', `${task.title} marcada en curso.`);
        return;
    }

    if (task.status === 'in_progress') {
        task.status = 'completed';
        showToast(
            'Logística completada',
            `${task.title} finalizada correctamente.`,
        );
    }
}

const ASSISTANCE_SHORTCUTS = [
    {
        title: 'Turnero Digital',
        description: 'Llamado de turnos por servicio y Pantalla TV',
        href: '/digital-queue',
        icon: Ticket,
    },
    {
        title: 'Sala de Espera',
        description: 'Monitoreo en vivo por médico y especialidad',
        href: '/waiting-room',
        icon: Monitor,
    },
    {
        title: 'Nueva Cita',
        description: 'Registro guiado de citas ambulatorias',
        href: '/new-appointment',
        icon: CalendarPlus,
    },
    {
        title: 'Consultorios',
        description: 'Catálogo físico y disponibilidad por piso',
        href: '/health-centers?tab=spaces&space_type=office',
        icon: Building2,
    },
    {
        title: 'Buscador General',
        description: 'Consulta rápida de pacientes y citas',
        href: '/general-search',
        icon: Search,
    },
];
</script>

<template>
    <div class="crud-page pb-6">
        <Head title="Dashboard Personal Asistencial" />

        <!-- Cabecera de página -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="page"
                title="Dashboard Personal Asistencial"
                description="Admisiones, check-in de pacientes, disponibilidad de consultorios y coordinación de traslados y logística clínica."
            />

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" class="gap-1.5 bg-card" as-child>
                    <Link href="/new-appointment">
                        <CalendarPlus class="size-4 text-primary" />
                        Nueva cita
                    </Link>
                </Button>
                <Button class="gap-1.5" as-child>
                    <Link href="/digital-queue">
                        <Ticket class="size-4" />
                        Abrir turnero
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Banner operativo de admisión y logística -->
        <section
            class="clinical-banner-surface rounded-xl px-6 py-5 shadow-xs sm:px-7"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="min-w-0">
                    <h2
                        class="truncate text-lg font-semibold tracking-tight text-white sm:text-xl"
                    >
                        Centro Operativo · {{ staffName }}
                    </h2>
                    <p class="mt-1 text-xs text-white/85 sm:text-sm">
                        Admisión Central, Recepción de Seguros y Coordinación
                        Logística Hospitalaria
                    </p>
                </div>

                <div
                    class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] px-3 py-1.5 text-xs font-medium text-white/90 tabular-nums sm:self-center"
                >
                    <Clock class="size-3.5" />
                    <span>Operación continua · Planta Baja</span>
                </div>
            </div>
        </section>

        <!-- Barra de pulso logístico -->
        <section
            aria-label="Resumen operativo de admisión y logística"
            class="app-surface-card grid grid-cols-2 divide-y divide-border sm:grid-cols-4 sm:divide-x sm:divide-y-0"
        >
            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Check-ins pendientes
                </span>
                <span class="text-lg font-bold text-primary tabular-nums">
                    {{ pendingCheckinsCount }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    En sala / triaje
                </span>
                <span class="text-lg font-bold text-foreground tabular-nums">
                    {{ waitingTriageCount }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Consultorios libres
                </span>
                <span class="text-lg font-bold text-foreground tabular-nums">
                    {{ availableRoomsCount }}/{{ rooms.length }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Logística activa
                </span>
                <span class="text-lg font-bold text-foreground tabular-nums">
                    {{ activeLogisticsCount }}
                </span>
            </div>
        </section>

        <!-- Área operativa 8 / 4 -->
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
            <!-- Columna Principal: Admisión / Check-in + Disponibilidad de Consultorios -->
            <div class="flex flex-col gap-6 lg:col-span-8">
                <!-- Cola de Admisión y Check-in -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex items-center gap-2">
                            <UserCheck class="size-4 text-primary" />
                            <div>
                                <h2
                                    class="text-sm font-semibold tracking-tight text-foreground"
                                >
                                    Cola de admisión y check-in
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Validación de cobertura, recepción y
                                    derivación a triaje
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative w-full sm:w-48">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 z-10 size-3.5 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="assistance-checkin-search"
                                    name="assistance_checkin_search"
                                    v-model="checkinSearch"
                                    type="text"
                                    placeholder="Buscar paciente..."
                                    aria-label="Buscar paciente en admisión"
                                    class="h-8 bg-background pl-8 text-xs"
                                />
                            </div>

                            <Select v-model="checkinFilter">
                                <SelectTrigger
                                    id="assistance-checkin-filter"
                                    aria-label="Filtrar admisiones por estado"
                                    class="h-8 w-[150px] bg-background text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos</SelectItem>
                                    <SelectItem value="pending_arrival">
                                        Por confirmar
                                    </SelectItem>
                                    <SelectItem value="pending_docs">
                                        Validar seguro
                                    </SelectItem>
                                    <SelectItem value="checked_in">
                                        Admitidos
                                    </SelectItem>
                                    <SelectItem value="in_triage">
                                        En triaje
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div
                        v-if="filteredCheckins.length === 0"
                        class="px-5 py-10 text-center text-xs text-muted-foreground"
                    >
                        No hay pacientes en admisión con los criterios
                        seleccionados.
                    </div>

                    <div v-else class="divide-y divide-border">
                        <div
                            v-for="item in filteredCheckins"
                            :key="item.id"
                            class="flex flex-col gap-3 px-5 py-4 transition-colors hover:bg-muted/30 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="flex min-w-0 items-start gap-3.5">
                                <div
                                    class="min-w-[68px] shrink-0 pt-0.5 text-xs font-bold text-foreground tabular-nums"
                                >
                                    {{ item.appointmentTime }}
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            class="text-sm font-semibold text-foreground"
                                        >
                                            {{ item.patientName }}
                                        </span>
                                        <span
                                            class="text-xs text-muted-foreground tabular-nums"
                                        >
                                            {{ item.documentId }}
                                        </span>
                                        <span
                                            class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                            :class="
                                                checkinStatusClass(item.status)
                                            "
                                        >
                                            {{
                                                checkinStatusLabel(item.status)
                                            }}
                                        </span>
                                    </div>

                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ item.specialty }} ·
                                        {{ item.doctorName }} ·
                                        <strong
                                            class="font-medium text-foreground"
                                        >
                                            {{ item.room }}
                                        </strong>
                                    </p>

                                    <p
                                        class="mt-0.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ item.coverage }}
                                        <template v-if="item.note">
                                            · {{ item.note }}
                                        </template>
                                    </p>
                                </div>
                            </div>

                            <Button
                                v-if="item.status !== 'in_triage'"
                                type="button"
                                :variant="
                                    item.status === 'checked_in'
                                        ? 'outline'
                                        : 'default'
                                "
                                size="sm"
                                class="h-8 shrink-0 text-xs"
                                @click="advanceCheckin(item)"
                            >
                                {{
                                    item.status === 'checked_in'
                                        ? 'Enviar a triaje'
                                        : 'Hacer check-in'
                                }}
                            </Button>
                        </div>
                    </div>
                </section>

                <!-- Estado Operativo de Consultorios -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div class="flex items-center gap-2">
                            <Building2 class="size-4 text-primary" />
                            <div>
                                <h2
                                    class="text-sm font-semibold tracking-tight text-foreground"
                                >
                                    Estado de consultorios
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Control rápido de disponibilidad y
                                    higienización entre citas
                                </p>
                            </div>
                        </div>

                        <Button variant="ghost" size="sm" as-child>
                            <Link href="/health-centers?tab=spaces&space_type=office">
                                Gestionar
                                <ArrowUpRight class="size-3.5" />
                            </Link>
                        </Button>
                    </div>

                    <div class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2">
                        <div
                            v-for="room in rooms"
                            :key="room.id"
                            class="flex flex-col justify-between gap-3 rounded-lg border border-border bg-muted/20 p-4"
                        >
                            <div
                                class="flex items-start justify-between gap-2"
                            >
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="text-sm font-semibold text-foreground"
                                        >
                                            {{ room.name }}
                                        </span>
                                        <span
                                            class="text-[11px] text-muted-foreground"
                                        >
                                            {{ room.floor }}
                                        </span>
                                    </div>
                                    <p
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{ room.assignedDoctor }} · Próx.
                                        <span class="tabular-nums">
                                            {{ room.nextSlot }}
                                        </span>
                                    </p>
                                </div>

                                <span
                                    class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-medium"
                                    :class="roomStatusClass(room.status)"
                                >
                                    {{ roomStatusLabel(room.status) }}
                                </span>
                            </div>

                            <div class="flex justify-end">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="h-8 bg-card text-xs"
                                    @click="cycleRoomStatus(room)"
                                >
                                    {{
                                        room.status === 'cleaning'
                                            ? 'Marcar disponible'
                                            : room.status === 'available'
                                              ? 'Marcar ocupado'
                                              : 'Enviar a limpieza'
                                    }}
                                </Button>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Columna Lateral: Logística y Traslados + Accesos Operativos -->
            <aside class="flex flex-col gap-6 lg:col-span-4">
                <!-- Solicitudes de Logística y Traslados -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div class="flex items-center gap-2">
                            <Truck class="size-4 text-primary" />
                            <h2
                                class="text-sm font-semibold tracking-tight text-foreground"
                            >
                                Traslados y logística
                            </h2>
                        </div>
                        <span
                            class="text-xs font-semibold text-muted-foreground tabular-nums"
                        >
                            {{ activeLogisticsCount }} activos
                        </span>
                    </div>

                    <div class="divide-y divide-border">
                        <div
                            v-for="task in logisticsTasks"
                            :key="task.id"
                            class="space-y-2.5 px-5 py-3.5"
                            :class="
                                task.status === 'completed' ? 'opacity-60' : ''
                            "
                        >
                            <div
                                class="flex items-start justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <div
                                        class="flex flex-wrap items-center gap-1.5"
                                    >
                                        <span
                                            v-if="task.priority === 'urgente'"
                                            class="rounded-full bg-rose-500/15 px-2 py-0.5 text-[10px] font-semibold text-rose-700 dark:text-rose-300"
                                        >
                                            Urgente
                                        </span>
                                        <span
                                            class="text-[11px] text-muted-foreground"
                                        >
                                            {{ task.elapsed }}
                                        </span>
                                    </div>
                                    <p
                                        class="mt-1 text-xs font-semibold leading-snug text-foreground"
                                    >
                                        {{ task.title }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ task.location }} ·
                                        {{ task.requestedBy }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex justify-end">
                                <Button
                                    type="button"
                                    :variant="
                                        task.status === 'in_progress'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    size="sm"
                                    class="h-8 gap-1.5 text-xs"
                                    :disabled="task.status === 'completed'"
                                    @click="advanceLogistics(task)"
                                >
                                    <Check
                                        v-if="task.status === 'completed'"
                                        class="size-3.5"
                                    />
                                    {{
                                        task.status === 'pending'
                                            ? 'Tomar solicitud'
                                            : task.status === 'in_progress'
                                              ? 'Marcar completada'
                                              : 'Completada'
                                    }}
                                </Button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Accesos Operativos -->
                <section class="app-surface-card overflow-hidden">
                    <div class="border-b border-border px-5 py-4">
                        <div class="flex items-center gap-2">
                            <ClipboardList class="size-4 text-primary" />
                            <h2
                                class="text-sm font-semibold tracking-tight text-foreground"
                            >
                                Accesos operativos
                            </h2>
                        </div>
                    </div>

                    <div class="divide-y divide-border">
                        <Link
                            v-for="shortcut in ASSISTANCE_SHORTCUTS"
                            :key="shortcut.href"
                            :href="shortcut.href"
                            class="group flex items-center gap-3 px-5 py-3 transition-colors hover:bg-muted/35"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                            >
                                <component
                                    :is="shortcut.icon"
                                    class="size-4"
                                />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-xs font-semibold text-foreground"
                                >
                                    {{ shortcut.title }}
                                </p>
                                <p
                                    class="text-[11px] leading-snug text-muted-foreground"
                                >
                                    {{ shortcut.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                            />
                        </Link>
                    </div>
                </section>
            </aside>
        </div>

        <!-- Toast flotante -->
        <Transition name="dash-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="fixed right-5 bottom-5 z-50 flex max-w-sm items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-lg"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/12 text-primary"
                >
                    <CheckCircle2 class="size-4" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-foreground">
                        {{ toastTitle }}
                    </p>
                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                        {{ toastMessage }}
                    </p>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.dash-toast-enter-active,
.dash-toast-leave-active {
    transition:
        opacity 180ms ease-out,
        transform 180ms ease-out;
}

.dash-toast-enter-from,
.dash-toast-leave-to {
    opacity: 0;
    transform: translateY(12px);
}

@media (prefers-reduced-motion: reduce) {
    .dash-toast-enter-active,
    .dash-toast-leave-active {
        transition: none;
    }
}
</style>
