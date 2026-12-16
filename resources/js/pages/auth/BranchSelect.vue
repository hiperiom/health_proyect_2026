<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    MapPin,
} from '@lucide/vue';
import { ref } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { useAppName } from '@/composables/useAppName';
import { logout } from '@/routes';

const { appName } = useAppName();

defineOptions({
    layout: {
        title: 'Selecciona tu sucursal',
        description: 'Elige la sucursal operativa donde trabajarás durante esta sesión',
    },
});

type BranchOption = {
    id: number;
    name: string;
    description: string | null;
};

type HealthCenterSummary = {
    id: number;
    name: string;
    center_type: string;
    center_type_label: string;
    description: string | null;
};

const props = withDefaults(
    defineProps<{
        healthCenter: HealthCenterSummary;
        branches: BranchOption[];
        active_ambulatory_id?: number | null;
        active_role_name?: string | null;
        can_change_center?: boolean;
        can_change_role?: boolean;
    }>(),
    {
        can_change_center: true,
        can_change_role: false,
    },
);

const initialBranch =
    props.branches.find((branch) => branch.id === props.active_ambulatory_id) ??
    props.branches[0] ??
    null;

const selectedBranchId = ref<number | null>(initialBranch?.id ?? null);
const submitting = ref(false);
const errorMessage = ref<string | null>(null);

function selectBranch(branchId: number): void {
    if (submitting.value) {
        return;
    }

    errorMessage.value = null;
    selectedBranchId.value = branchId;

    router.post(
        '/branch-selection',
        {
            health_center_id: props.healthCenter.id,
            ambulatory_id: branchId,
        },
        {
            preserveScroll: true,
            preserveState: false,
            onStart: () => {
                submitting.value = true;
            },
            onError: (errors) => {
                errorMessage.value =
                    errors.ambulatory_id ??
                    errors.health_center_id ??
                    'Verifica la sucursal seleccionada para continuar.';
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

function handleBackToCenter(): void {
    router.visit('/facility-selection');
}

function handleBackToRole(): void {
    router.visit('/role-selection');
}

function handleBackToLogin(): void {
    router.post(
        logout().url,
        {},
        {
            preserveScroll: true,
            preserveState: false,
        },
    );
}
</script>

<template>
    <div
        class="relative flex min-h-svh w-full flex-col items-center justify-center overflow-hidden bg-[#f6fbfb] px-4 py-12 text-[#1e293b]"
    >
        <Head title="Selecciona tu sucursal" />

        <!-- Decorative botanical accents matching RoleSelect & FacilitySelect -->
        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            <svg
                class="absolute -top-12 -left-16 h-72 w-72 text-[#d7f1ee]/70"
                viewBox="0 0 200 200"
                fill="currentColor"
                aria-hidden="true"
            >
                <path
                    d="M35 15C95 15 155 60 165 145C100 155 30 110 35 15Z"
                />
            </svg>
            <div
                class="absolute top-56 left-[14%] h-24 w-24 rounded-full bg-[#e4f5f3]/70"
                aria-hidden="true"
            />
            <div
                class="absolute -top-24 -right-24 h-80 w-80 rounded-full bg-[#dff3f1]/60"
                aria-hidden="true"
            />
            <svg
                class="absolute top-48 right-0 h-28 w-28 text-[#f5ece2]/70"
                viewBox="0 0 120 120"
                fill="currentColor"
                aria-hidden="true"
            >
                <path d="M110 10C60 20 20 55 15 110C70 105 105 65 110 10Z" />
            </svg>
            <div
                class="absolute -bottom-24 -left-16 h-72 w-72 rounded-full bg-[#f5ede3]/70"
                aria-hidden="true"
            />
            <svg
                class="absolute -right-12 -bottom-16 h-72 w-72 text-[#d7f1ee]/60"
                viewBox="0 0 200 200"
                fill="currentColor"
                aria-hidden="true"
            >
                <path
                    d="M165 185C105 185 45 140 35 55C100 45 170 90 165 185Z"
                />
            </svg>
        </div>

        <div
            class="relative z-10 flex w-full max-w-[860px] flex-col items-center"
        >
            <!-- Brand Header -->
            <div class="mb-6 grid w-full grid-cols-[1fr_auto_1fr] items-center gap-2">
                <button
                    v-if="props.can_change_center"
                    type="button"
                    :disabled="submitting"
                    class="justify-self-start inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-transparent px-2.5 py-2 text-xs font-medium text-[#64748b] transition-colors hover:border-[#e2e8f0] hover:bg-white/80 hover:text-[#1e293b] focus-visible:ring-2 focus-visible:ring-[#14b8a6] focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                    @click="handleBackToCenter"
                >
                    <ArrowLeft class="size-4 shrink-0" />
                    <span class="hidden sm:inline">Cambiar centro de salud</span>
                    <span class="sm:hidden">Volver</span>
                </button>

                <button
                    v-else-if="props.can_change_role"
                    type="button"
                    :disabled="submitting"
                    class="justify-self-start inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-transparent px-2.5 py-2 text-xs font-medium text-[#64748b] transition-colors hover:border-[#e2e8f0] hover:bg-white/80 hover:text-[#1e293b] focus-visible:ring-2 focus-visible:ring-[#14b8a6] focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                    @click="handleBackToRole"
                >
                    <ArrowLeft class="size-4 shrink-0" />
                    <span class="hidden sm:inline">Cambiar rol</span>
                    <span class="sm:hidden">Volver</span>
                </button>

                <button
                    v-else
                    type="button"
                    :disabled="submitting"
                    class="justify-self-start inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-transparent px-2.5 py-2 text-xs font-medium text-[#64748b] transition-colors hover:border-[#e2e8f0] hover:bg-white/80 hover:text-[#1e293b] focus-visible:ring-2 focus-visible:ring-[#14b8a6] focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                    @click="handleBackToLogin"
                >
                    <ArrowLeft class="size-4 shrink-0" />
                    <span class="hidden sm:inline">Volver al inicio de sesión</span>
                    <span class="sm:hidden">Volver</span>
                </button>

                <div class="flex items-center gap-2.5">
                    <span
                        class="flex size-10 items-center justify-center rounded-xl bg-[#20b2aa] text-white shadow-[0_6px_16px_rgba(32,178,170,0.25)]"
                    >
                        <svg
                            class="size-5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <polygon
                                points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"
                            />
                        </svg>
                    </span>
                    <span class="text-lg font-bold tracking-tight text-[#1e293b]">
                        {{ appName }}
                    </span>
                </div>

                <div aria-hidden="true" />
            </div>

            <!-- Title & Subtitle -->
            <div class="mb-7 text-center">
                <h1
                    class="text-3xl font-extrabold tracking-tight text-[#1e293b] sm:text-[34px]"
                >
                    Selecciona tu <span class="text-[#14b8a6]">sucursal</span>
                </h1>
                <p class="mt-2 text-sm text-[#64748b]">
                    Elige la sede operativa de
                    <strong class="font-semibold text-[#1e293b]">
                        {{ healthCenter.name }}
                    </strong>
                    <template v-if="active_role_name">
                        para trabajar como
                        <strong class="font-semibold text-[#1e293b]">
                            {{ active_role_name }}
                        </strong>
                    </template>
                </p>
            </div>

            <!-- Horizontal 5-Step Stepper -->
            <nav
                aria-label="Progreso de inicio de sesión"
                class="mb-10 flex flex-wrap items-center justify-center gap-2 sm:gap-2.5"
            >
                <div class="flex items-center gap-2">
                    <span
                        class="flex size-7 items-center justify-center rounded-full bg-[#e6f7f5] text-[#14b8a6]"
                    >
                        <Check class="size-3.5 stroke-[2.5]" />
                    </span>
                    <span class="text-xs font-medium text-[#64748b]">
                        Login
                    </span>
                </div>

                <span class="h-[1.5px] w-6 bg-[#14b8a6]" aria-hidden="true" />

                <div class="flex items-center gap-2">
                    <span
                        class="flex size-7 items-center justify-center rounded-full bg-[#e6f7f5] text-[#14b8a6]"
                    >
                        <Check class="size-3.5 stroke-[2.5]" />
                    </span>
                    <span class="text-xs font-medium text-[#64748b]">
                        Rol
                    </span>
                </div>

                <span class="h-[1.5px] w-6 bg-[#14b8a6]" aria-hidden="true" />

                <div class="flex items-center gap-2">
                    <span
                        class="flex size-7 items-center justify-center rounded-full bg-[#e6f7f5] text-[#14b8a6]"
                    >
                        <Check class="size-3.5 stroke-[2.5]" />
                    </span>
                    <span class="text-xs font-medium text-[#64748b]">
                        Centro
                    </span>
                </div>

                <span class="h-[1.5px] w-6 bg-[#14b8a6]" aria-hidden="true" />

                <div class="flex items-center gap-2">
                    <span
                        class="flex size-7 items-center justify-center rounded-full bg-[#14b8a6] text-xs font-semibold text-white shadow-[0_4px_12px_rgba(20,184,166,0.3)]"
                    >
                        4
                    </span>
                    <span class="text-xs font-semibold text-[#1e293b]">
                        Sucursal
                    </span>
                </div>

                <span class="h-[1.5px] w-6 bg-[#e2e8f0]" aria-hidden="true" />

                <div class="flex items-center gap-2">
                    <span
                        class="flex size-7 items-center justify-center rounded-full bg-[#e2e8f0] text-xs font-medium text-[#94a3b8]"
                    >
                        5
                    </span>
                    <span class="text-xs font-medium text-[#94a3b8]">
                        Dashboard
                    </span>
                </div>
            </nav>

            <!-- Branch Cards Grid -->
            <div
                role="radiogroup"
                aria-label="Sucursales disponibles"
                class="grid w-full gap-5"
                :class="
                    branches.length === 1
                        ? 'max-w-sm grid-cols-1'
                        : branches.length === 2
                          ? 'max-w-2xl grid-cols-1 sm:grid-cols-2'
                          : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3'
                "
            >
                <button
                    v-for="branch in branches"
                    :key="branch.id"
                    type="button"
                    role="radio"
                    :aria-checked="selectedBranchId === branch.id"
                    :disabled="submitting"
                    class="group relative flex cursor-pointer flex-col items-center overflow-hidden rounded-2xl border bg-white px-6 py-7 text-center transition-[border-color,box-shadow,transform] duration-200 ease-out focus-visible:ring-2 focus-visible:ring-[#14b8a6] focus-visible:outline-none active:scale-[0.99] disabled:cursor-wait disabled:opacity-70"
                    :class="
                        selectedBranchId === branch.id
                            ? 'border-[#14b8a6]/40 shadow-[0_12px_32px_rgba(20,184,166,0.14)]'
                            : 'border-[#eef2f6] shadow-[0_8px_28px_rgba(15,23,42,0.04)] hover:-translate-y-0.5 hover:border-[#cbd5e1]/80 hover:shadow-[0_12px_30px_rgba(15,23,42,0.07)]'
                    "
                    @click="selectBranch(branch.id)"
                >
                    <!-- Top teal accent bar -->
                    <span
                        class="absolute inset-x-0 top-0 h-[3px] bg-[#14b8a6] transition-opacity duration-200"
                        :class="
                            selectedBranchId === branch.id
                                ? 'opacity-100'
                                : 'opacity-0 group-hover:opacity-100'
                        "
                        aria-hidden="true"
                    />

                    <!-- Centered Pastel Icon Tile -->
                    <span
                        class="mb-4 flex size-14 items-center justify-center rounded-2xl transition-transform duration-200 group-hover:scale-105"
                        :class="
                            selectedBranchId === branch.id
                                ? 'bg-[#14b8a6] text-white'
                                : 'bg-[#e6f7f5] text-[#14b8a6]'
                        "
                    >
                        <Spinner
                            v-if="submitting && selectedBranchId === branch.id"
                            class="size-5"
                        />
                        <Check
                            v-else-if="selectedBranchId === branch.id"
                            class="size-6 stroke-[2.3]"
                        />
                        <MapPin v-else class="size-6 stroke-[1.9]" />
                    </span>

                    <!-- Branch Title -->
                    <span
                        class="mb-1 text-[15px] leading-snug font-bold text-[#1e293b]"
                    >
                        {{ branch.name }}
                    </span>

                    <!-- Center label -->
                    <span class="mb-3 text-xs font-medium text-[#14b8a6]">
                        {{ healthCenter.center_type_label }}
                    </span>

                    <!-- Description -->
                    <span
                        v-if="branch.description"
                        class="mb-1 line-clamp-2 max-w-[220px] text-xs leading-relaxed text-[#64748b]"
                    >
                        {{ branch.description }}
                    </span>
                </button>
            </div>

            <p
                v-if="errorMessage"
                class="mt-4 text-center text-xs font-medium text-rose-600"
            >
                {{ errorMessage }}
            </p>
        </div>
    </div>
</template>
