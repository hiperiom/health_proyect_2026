<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Ban,
    CheckCircle2,
    Clock,
    Coffee,
    Ellipsis,
    LayoutGrid,
    Maximize2,
    Minimize2,
    Search,
    Sparkles,
    Stethoscope,
    UserCheck,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import ProviderQueueCard from '@/components/waiting_room/ProviderQueueCard.vue';
import {
    WAITING_ROOM_PROVIDERS,
    WAITING_ROOM_STATUS_LIST,
} from '@/data/waitingRoomMock';
import { dashboard } from '@/routes';
import { index as waitingRoomIndexRoute } from '@/routes/waiting-room';
import type {
    WaitingRoomFilter,
    WaitingRoomProviderStatus,
} from '@/types/waiting_room';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Sala de Espera',
                href: waitingRoomIndexRoute().url,
            },
        ],
    }),
});

const FILTER_ICONS: Record<WaitingRoomFilter, Component> = {
    all: LayoutGrid,
    available: CheckCircle2,
    'with-patient': UserCheck,
    'in-surgery': Stethoscope,
    'on-break': Coffee,
    busy: Ban,
    other: Ellipsis,
};

const providers = ref(WAITING_ROOM_PROVIDERS);
const activeFilter = ref<WaitingRoomFilter>('all');
const searchQuery = ref('');

const clockTime = ref('--:--');
const clockDate = ref('--');
let clockInterval: ReturnType<typeof setInterval> | null = null;

const boardRef = ref<HTMLElement | null>(null);
const isNativeFullscreen = ref(false);
const isPseudoFullscreen = ref(false);

const isFullscreen = computed(
    () => isNativeFullscreen.value || isPseudoFullscreen.value,
);

function updateClock(): void {
    const now = new Date();
    const hours = now.getHours();
    const minutes = now.getMinutes().toString().padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    const hour12 = hours % 12 || 12;
    clockTime.value = `${hour12}:${minutes} ${ampm}`;

    const formattedDate = now.toLocaleDateString('es-ES', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
    clockDate.value =
        formattedDate.charAt(0).toUpperCase() + formattedDate.slice(1);
}

function handleFullscreenChange(): void {
    isNativeFullscreen.value = Boolean(document.fullscreenElement);
    if (!document.fullscreenElement) {
        isPseudoFullscreen.value = false;
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isPseudoFullscreen.value) {
        isPseudoFullscreen.value = false;
    }
}

async function toggleFullscreen(): Promise<void> {
    if (isNativeFullscreen.value) {
        try {
            await document.exitFullscreen();
        } catch {
            isNativeFullscreen.value = false;
        }
        return;
    }

    if (isPseudoFullscreen.value) {
        isPseudoFullscreen.value = false;
        return;
    }

    const element = boardRef.value;
    if (element && typeof element.requestFullscreen === 'function') {
        try {
            await element.requestFullscreen();
            return;
        } catch {
            isPseudoFullscreen.value = true;
            return;
        }
    }

    isPseudoFullscreen.value = true;
}

onMounted(() => {
    updateClock();
    clockInterval = setInterval(updateClock, 1000);
    document.addEventListener('fullscreenchange', handleFullscreenChange);
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    if (clockInterval) {
        clearInterval(clockInterval);
    }
    document.removeEventListener('fullscreenchange', handleFullscreenChange);
    window.removeEventListener('keydown', handleKeydown);
});

const statusCounts = computed<Record<WaitingRoomProviderStatus, number>>(() => {
    const counts: Record<WaitingRoomProviderStatus, number> = {
        available: 0,
        'with-patient': 0,
        'in-surgery': 0,
        'on-break': 0,
        busy: 0,
        other: 0,
    };

    for (const provider of providers.value) {
        counts[provider.status] = (counts[provider.status] ?? 0) + 1;
    }

    return counts;
});

const totalPatients = computed(() =>
    providers.value.reduce(
        (sum, provider) => sum + provider.patients.length + provider.extra,
        0,
    ),
);

const totalWaiting = computed(() => {
    let count = 0;
    for (const provider of providers.value) {
        for (const patient of provider.patients) {
            if (patient.status === 'waiting' || patient.status === 'next-up') {
                count++;
            }
        }
    }
    return count;
});

const totalActive = computed(() => {
    let count = 0;
    for (const provider of providers.value) {
        for (const patient of provider.patients) {
            if (patient.status === 'with-provider') {
                count++;
            }
        }
    }
    return count;
});

const filterOptions = computed<
    Array<{ key: WaitingRoomFilter; label: string }>
>(() => [
    { key: 'all', label: 'Todos' },
    ...WAITING_ROOM_STATUS_LIST.map((item) => ({
        key: item.key,
        label: item.filterLabel,
    })),
]);

const filteredProviders = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();

    return providers.value.filter((provider) => {
        if (
            activeFilter.value !== 'all' &&
            provider.status !== activeFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        return (
            provider.name.toLowerCase().includes(query) ||
            provider.specialty.toLowerCase().includes(query) ||
            provider.patients.some((patient) =>
                patient.id.toString().includes(query),
            )
        );
    });
});

function selectSummaryFilter(status: WaitingRoomProviderStatus): void {
    activeFilter.value = activeFilter.value === status ? 'all' : status;
}
</script>

<template>
    <div class="crud-page">
        <Head title="Sala de Espera" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="page"
                title="Sala de Espera"
                description="Panel de monitoreo en tiempo real del flujo de pacientes y estado de proveedores, listo para pantalla completa."
            />

            <div class="flex items-center gap-2">
                <Button
                    type="button"
                    class="gap-2"
                    @click="toggleFullscreen"
                >
                    <Maximize2 class="h-4 w-4" />
                    Pantalla completa
                </Button>
            </div>
        </div>

        <!-- Contenedor principal que entra en Pantalla Completa -->
        <div
            ref="boardRef"
            class="waiting-room-shell flex flex-col gap-5 xl:flex-row xl:items-stretch"
            :class="[
                isPseudoFullscreen
                    ? 'fixed inset-0 z-50 h-screen w-screen overflow-hidden bg-background p-4 sm:p-6'
                    : '',
                isNativeFullscreen
                    ? 'h-screen w-screen overflow-hidden bg-background p-4 sm:p-6'
                    : '',
            ]"
        >
            <!-- PANEL LATERAL TEAL -->
            <aside
                class="waiting-sidebar relative flex shrink-0 flex-col overflow-hidden rounded-2xl p-6 text-white shadow-lg xl:w-[310px]"
            >
                <div class="relative z-10 flex items-center gap-3">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-white/25 bg-white/15 backdrop-blur-md"
                    >
                        <Sparkles class="h-5 w-5 text-white" />
                    </div>
                    <div>
                        <div class="text-xl font-extrabold tracking-tight">
                            MedicalApp
                        </div>
                        <div class="text-xs text-white/75">
                            Tu salud, nuestra prioridad
                        </div>
                    </div>
                </div>

                <div class="relative z-10 mt-6">
                    <h2
                        class="text-2xl font-extrabold leading-tight tracking-tight"
                    >
                        Panel de Sala de Espera
                    </h2>
                    <p class="mt-2 text-xs leading-relaxed text-white/80">
                        Monitoreo en tiempo real del flujo de pacientes y estado
                        de proveedores del centro de salud.
                    </p>
                </div>

                <!-- Reloj en vivo -->
                <div
                    class="relative z-10 mt-5 rounded-xl border border-white/15 bg-white/12 p-4 backdrop-blur-md"
                >
                    <div
                        class="text-4xl font-extrabold leading-none tracking-tight tabular-nums"
                    >
                        {{ clockTime }}
                    </div>
                    <div class="mt-1.5 text-xs font-medium text-white/80">
                        {{ clockDate }}
                    </div>
                    <div
                        class="mt-2.5 flex items-center gap-2 text-[11px] font-semibold tracking-wider text-teal-100 uppercase"
                    >
                        <span class="live-dot h-2 w-2 rounded-full bg-emerald-400" />
                        <span>En vivo</span>
                    </div>
                </div>

                <!-- Guía de Estados -->
                <div class="relative z-10 mt-5 flex-1">
                    <div
                        class="mb-2.5 text-[11px] font-bold tracking-widest text-white/65 uppercase"
                    >
                        Guía de Estados
                    </div>
                    <div class="grid grid-cols-2 gap-2 xl:grid-cols-1">
                        <button
                            v-for="status in WAITING_ROOM_STATUS_LIST"
                            :key="status.key"
                            type="button"
                            class="flex items-center gap-2.5 rounded-lg px-2 py-1 text-left text-xs font-medium text-white/90 transition-colors hover:bg-white/10"
                            :class="
                                activeFilter === status.key ? 'bg-white/15' : ''
                            "
                            @click="selectSummaryFilter(status.key)"
                        >
                            <span
                                class="h-3 w-3 shrink-0 rounded-full ring-2 ring-white/30"
                                :class="status.dotClass"
                            />
                            <span>{{ status.label }}</span>
                        </button>
                    </div>
                </div>

                <!-- Estadísticas rápidas 2x2 -->
                <div class="relative z-10 mt-5 grid grid-cols-2 gap-2.5">
                    <div
                        class="rounded-xl border border-white/15 bg-white/10 p-3"
                    >
                        <div class="text-xl font-extrabold leading-none tabular-nums">
                            {{ providers.length }}
                        </div>
                        <div class="mt-1 text-[11px] text-white/70">
                            Proveedores
                        </div>
                    </div>
                    <div
                        class="rounded-xl border border-white/15 bg-white/10 p-3"
                    >
                        <div class="text-xl font-extrabold leading-none tabular-nums">
                            {{ totalPatients }}
                        </div>
                        <div class="mt-1 text-[11px] text-white/70">
                            Pacientes
                        </div>
                    </div>
                    <div
                        class="rounded-xl border border-white/15 bg-white/10 p-3"
                    >
                        <div class="text-xl font-extrabold leading-none tabular-nums">
                            {{ totalWaiting }}
                        </div>
                        <div class="mt-1 text-[11px] text-white/70">
                            En Espera
                        </div>
                    </div>
                    <div
                        class="rounded-xl border border-white/15 bg-white/10 p-3"
                    >
                        <div class="text-xl font-extrabold leading-none tabular-nums">
                            {{ totalActive }}
                        </div>
                        <div class="mt-1 text-[11px] text-white/70">
                            Atendiendo
                        </div>
                    </div>
                </div>
            </aside>

            <!-- CONTENIDO PRINCIPAL -->
            <main
                class="flex min-w-0 flex-1 flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-xs"
            >
                <!-- Cabecera y Chips Resumen -->
                <div class="border-b border-border px-5 pt-5 pb-4 sm:px-6">
                    <div
                        class="mb-4 flex flex-wrap items-start justify-between gap-3"
                    >
                        <div>
                            <h2
                                class="text-xl font-extrabold tracking-tight text-foreground"
                            >
                                Registro de Pacientes en Sala de Espera
                            </h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                Completa el seguimiento de todos los pacientes en
                                tiempo real
                            </p>
                        </div>

                        <Button
                            type="button"
                            :variant="isFullscreen ? 'default' : 'outline'"
                            size="sm"
                            class="gap-1.5"
                            @click="toggleFullscreen"
                        >
                            <Minimize2
                                v-if="isFullscreen"
                                class="h-3.5 w-3.5"
                            />
                            <Maximize2 v-else class="h-3.5 w-3.5" />
                            <span>
                                {{
                                    isFullscreen
                                        ? 'Salir de pantalla completa (Esc)'
                                        : 'Pantalla completa'
                                }}
                            </span>
                        </Button>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="status in WAITING_ROOM_STATUS_LIST"
                            :key="status.key"
                            type="button"
                            class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors"
                            :class="
                                activeFilter === status.key
                                    ? 'border-primary bg-primary/10 text-foreground'
                                    : 'border-border bg-muted/40 text-muted-foreground hover:border-primary/40 hover:bg-muted/70'
                            "
                            @click="selectSummaryFilter(status.key)"
                        >
                            <span
                                class="h-2 w-2 rounded-full"
                                :class="status.dotClass"
                            />
                            <span class="font-extrabold text-foreground tabular-nums">
                                {{ statusCounts[status.key] }}
                            </span>
                            <span>{{ status.label }}</span>
                        </button>
                    </div>
                </div>

                <!-- Toolbar de filtros y búsqueda -->
                <div
                    class="flex flex-col gap-3 border-b border-border px-5 py-3 sm:px-6 lg:flex-row lg:items-center lg:justify-between"
                >
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="option in filterOptions"
                            :key="option.key"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition-colors"
                            :class="
                                activeFilter === option.key
                                    ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                                    : 'border-border bg-transparent text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                            "
                            @click="activeFilter = option.key"
                        >
                            <component
                                :is="FILTER_ICONS[option.key]"
                                class="h-3.5 w-3.5"
                            />
                            <span>{{ option.label }}</span>
                        </button>
                    </div>

                    <div
                        class="relative flex w-full items-center lg:w-[260px]"
                    >
                        <Search
                            class="pointer-events-none absolute left-3 h-3.5 w-3.5 text-muted-foreground"
                        />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Buscar proveedor o paciente..."
                            aria-label="Buscar proveedor o paciente"
                            class="h-9 w-full rounded-lg border border-input bg-background pr-8 pl-9 text-xs text-foreground placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            class="absolute right-2.5 rounded p-0.5 text-muted-foreground hover:text-foreground"
                            aria-label="Limpiar búsqueda"
                            @click="searchQuery = ''"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <!-- Grid de Proveedores -->
                <div
                    class="waiting-grid grid flex-1 content-start grid-cols-1 gap-4 overflow-y-auto p-5 sm:px-6 md:grid-cols-2 2xl:grid-cols-3"
                >
                    <template v-if="filteredProviders.length > 0">
                        <ProviderQueueCard
                            v-for="(provider, index) in filteredProviders"
                            :key="provider.id"
                            :provider="provider"
                            :index="index"
                        />
                    </template>

                    <div
                        v-else
                        class="col-span-full flex flex-col items-center justify-center py-16 text-center text-muted-foreground"
                    >
                        <Search class="mb-3 h-9 w-9 text-primary/35" />
                        <p class="text-sm font-medium text-foreground">
                            No se encontraron proveedores con los criterios
                            seleccionados.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="mt-3"
                            @click="
                                activeFilter = 'all';
                                searchQuery = '';
                            "
                        >
                            Restablecer filtros
                        </Button>
                    </div>
                </div>

                <!-- Pie del panel -->
                <footer
                    class="flex flex-wrap items-center justify-center gap-x-2 gap-y-1 border-t border-border bg-muted/40 px-5 py-3 text-center text-[11px] text-muted-foreground"
                >
                    <span>Powered by</span>
                    <span class="font-bold text-primary">MedicalApp</span>
                    <span class="opacity-40">|</span>
                    <span>© {{ new Date().getFullYear() }} Todos los derechos reservados</span>
                    <span class="opacity-40">|</span>
                    <span class="inline-flex items-center gap-1">
                        <Clock class="h-3 w-3 text-primary" />
                        Family HealthCare Network
                    </span>
                </footer>
            </main>
        </div>
    </div>
</template>

<style scoped>
.waiting-sidebar {
    background: linear-gradient(
        160deg,
        var(--primary) 0%,
        color-mix(in oklab, var(--primary) 78%, #0f172a) 55%,
        color-mix(in oklab, var(--primary) 62%, #0f172a) 100%
    );
}

.waiting-sidebar::before {
    content: '';
    position: absolute;
    top: -80px;
    right: -80px;
    width: 240px;
    height: 240px;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.07);
    pointer-events: none;
}

.waiting-sidebar::after {
    content: '';
    position: absolute;
    bottom: -60px;
    left: -60px;
    width: 190px;
    height: 190px;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.05);
    pointer-events: none;
}

.live-dot {
    animation: pulseLiveDot 2s ease-in-out infinite;
}

@keyframes pulseLiveDot {
    0%,
    100% {
        opacity: 1;
        box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.6);
    }
    50% {
        opacity: 0.7;
        box-shadow: 0 0 0 5px rgba(52, 211, 153, 0);
    }
}

.waiting-grid::-webkit-scrollbar {
    width: 6px;
}

.waiting-grid::-webkit-scrollbar-thumb {
    background: var(--border);
    border-radius: 4px;
}
</style>
