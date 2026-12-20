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
import { Input } from '@/components/ui/input';
import ProviderQueueCard from '@/components/waiting_room/ProviderQueueCard.vue';
import { useAppName } from '@/composables/useAppName';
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

const { appName } = useAppName();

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
            <!-- PANEL LATERAL CLÍNICO -->
            <aside
                class="clinical-banner-surface relative flex shrink-0 flex-col rounded-xl p-5 shadow-xs xl:w-[296px]"
                :class="
                    isFullscreen
                        ? 'xl:h-full xl:justify-between'
                        : 'xl:sticky xl:top-20 xl:self-start'
                "
            >
                <div
                    v-if="isFullscreen"
                    class="mb-5 flex items-center gap-3 border-b border-white/15 pb-4"
                >
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-white/20 bg-[rgba(var(--bs-white-rgb),0.1)]"
                    >
                        <Sparkles class="h-5 w-5 text-white" />
                    </div>
                    <div>
                        <div class="text-lg font-bold tracking-tight">
                            {{ appName }}
                        </div>
                        <div class="text-xs text-white/75">
                            Modo pantalla de sala de espera
                        </div>
                    </div>
                </div>

                <div>
                    <h2
                        class="text-lg font-semibold leading-tight tracking-tight"
                    >
                        Panel de Sala de Espera
                    </h2>
                    <p class="mt-1.5 text-xs leading-relaxed text-white/80">
                        Monitoreo en tiempo real del flujo de pacientes y estado
                        de proveedores del centro de salud.
                    </p>
                </div>

                <!-- Reloj en vivo -->
                <div
                    class="mt-4 rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] p-4"
                >
                    <div
                        class="text-3xl font-bold leading-none tracking-tight tabular-nums"
                    >
                        {{ clockTime }}
                    </div>
                    <div class="mt-1.5 text-xs font-medium text-white/80">
                        {{ clockDate }}
                    </div>
                    <div
                        class="mt-2.5 flex items-center gap-2 text-[11px] font-semibold tracking-wider text-white/90 uppercase"
                    >
                        <span class="live-dot h-2 w-2 rounded-full bg-emerald-400" />
                        <span>En vivo</span>
                    </div>
                </div>

                <!-- Estadísticas rápidas 2x2 -->
                <div class="mt-4 grid grid-cols-2 gap-2.5">
                    <div
                        class="rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] p-3"
                    >
                        <div class="text-xl font-bold leading-none tabular-nums">
                            {{ providers.length }}
                        </div>
                        <div class="mt-1 text-[11px] text-white/80">
                            Proveedores
                        </div>
                    </div>
                    <div
                        class="rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] p-3"
                    >
                        <div class="text-xl font-bold leading-none tabular-nums">
                            {{ totalPatients }}
                        </div>
                        <div class="mt-1 text-[11px] text-white/80">
                            Pacientes
                        </div>
                    </div>
                    <div
                        class="rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] p-3"
                    >
                        <div class="text-xl font-bold leading-none tabular-nums">
                            {{ totalWaiting }}
                        </div>
                        <div class="mt-1 text-[11px] text-white/80">
                            En Espera
                        </div>
                    </div>
                    <div
                        class="rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] p-3"
                    >
                        <div class="text-xl font-bold leading-none tabular-nums">
                            {{ totalActive }}
                        </div>
                        <div class="mt-1 text-[11px] text-white/80">
                            Atendiendo
                        </div>
                    </div>
                </div>

                <!-- Guía de Estados -->
                <div class="mt-5 border-t border-white/15 pt-4">
                    <div
                        class="mb-2 text-[11px] font-semibold tracking-wider text-white/75 uppercase"
                    >
                        Guía de Estados
                    </div>
                    <div class="grid grid-cols-2 gap-1.5 xl:grid-cols-1">
                        <button
                            v-for="status in WAITING_ROOM_STATUS_LIST"
                            :key="status.key"
                            type="button"
                            class="flex items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left text-xs font-medium text-white/90 transition-colors hover:bg-[rgba(var(--bs-white-rgb),0.1)]"
                            :class="
                                activeFilter === status.key ? 'bg-[rgba(var(--bs-white-rgb),0.15)]' : ''
                            "
                            @click="selectSummaryFilter(status.key)"
                        >
                            <span class="flex items-center gap-2">
                                <span
                                    class="h-2.5 w-2.5 shrink-0 rounded-full ring-2 ring-white/25"
                                    :class="status.dotClass"
                                />
                                <span>{{ status.label }}</span>
                            </span>
                            <span class="text-[11px] font-semibold text-white/80 tabular-nums">
                                {{ statusCounts[status.key] }}
                            </span>
                        </button>
                    </div>
                </div>
            </aside>

            <!-- CONTENIDO PRINCIPAL -->
            <main
                class="app-surface-card flex min-w-0 flex-1 flex-col overflow-hidden"
            >
                <!-- Cabecera y toolbar unificada -->
                <div class="border-b border-border px-5 pt-5 pb-4 sm:px-6">
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div>
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Registro de Pacientes en Sala de Espera
                            </h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                Seguimiento en tiempo real por proveedor y turno
                                de atención
                            </p>
                        </div>

                        <Button
                            v-if="isFullscreen"
                            type="button"
                            variant="default"
                            size="sm"
                            class="gap-1.5"
                            @click="toggleFullscreen"
                        >
                            <Minimize2 class="h-3.5 w-3.5" />
                            <span>Salir de pantalla completa (Esc)</span>
                        </Button>
                    </div>
                </div>

                <!-- Toolbar unificada de filtros y búsqueda -->
                <div
                    class="flex flex-col gap-3 border-b border-border bg-muted/20 px-5 py-3 sm:px-6 lg:flex-row lg:items-center lg:justify-between"
                >
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="option in filterOptions"
                            :key="option.key"
                            type="button"
                            class="inline-flex min-h-8 items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-colors"
                            :class="
                                activeFilter === option.key
                                    ? 'border-primary bg-primary text-primary-foreground shadow-2xs'
                                    : 'border-border bg-card text-muted-foreground hover:border-primary/40 hover:text-foreground'
                            "
                            @click="activeFilter = option.key"
                        >
                            <component
                                :is="FILTER_ICONS[option.key]"
                                class="h-3.5 w-3.5"
                            />
                            <span>{{ option.label }}</span>
                            <span
                                class="rounded-full px-1.5 py-0.2 text-[10px] font-semibold tabular-nums"
                                :class="
                                    activeFilter === option.key
                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                {{
                                    option.key === 'all'
                                        ? providers.length
                                        : statusCounts[option.key]
                                }}
                            </span>
                        </button>
                    </div>

                    <div
                        class="relative flex w-full items-center lg:w-[290px]"
                    >
                        <Search
                            class="pointer-events-none absolute left-3 z-10 h-3.5 w-3.5 text-muted-foreground"
                        />
                        <Input
                            id="waiting-room-search"
                            name="waiting_room_search"
                            v-model="searchQuery"
                            type="text"
                            placeholder="Buscar proveedor o paciente..."
                            aria-label="Buscar proveedor o paciente"
                            class="h-9 bg-background pr-8 pl-9 text-xs"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            class="absolute right-2 rounded p-1 text-muted-foreground hover:text-foreground"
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
                    <span class="font-bold text-primary">{{ appName }}</span>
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
.live-dot {
    animation: pulseLiveDot 2s ease-in-out infinite;
}

@keyframes pulseLiveDot {
    0%,
    100% {
        opacity: 1;
        box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.55);
    }
    50% {
        opacity: 0.72;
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

@media (prefers-reduced-motion: reduce) {
    .live-dot {
        animation: none;
    }
}
</style>
