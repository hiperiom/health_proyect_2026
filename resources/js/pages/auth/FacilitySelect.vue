<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    ArrowRight,
    Building2,
    Check,
    Hospital,
    Microscope,
    Stethoscope,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { useAppName } from '@/composables/useAppName';
import { logout } from '@/routes';

const { appName } = useAppName();

defineOptions({
    layout: {
        title: 'Selecciona tu centro de salud',
        description:
            'Elige el centro de salud al que deseas ingresar para operar',
    },
});

type BranchOption = {
    id: number;
    name: string;
    description: string | null;
};

type HealthCenterOption = {
    id: number;
    name: string;
    center_type: string;
    center_type_label: string;
    description: string | null;
    branches_count?: number;
    branches?: BranchOption[];
};

type CenterVisualMeta = {
    icon: Component;
    iconTileClass: string;
};

const CENTER_TYPE_META: Record<string, CenterVisualMeta> = {
    hospital: {
        icon: Hospital,
        iconTileClass: 'bg-[#e6f7f5] text-[#14b8a6]',
    },
    clinica: {
        icon: Stethoscope,
        iconTileClass: 'bg-[#e8f4fd] text-[#0284c7]',
    },
    policlinica: {
        icon: Activity,
        iconTileClass: 'bg-[#fce7ef] text-[#e11d48]',
    },
    red_ambulatoria: {
        icon: Building2,
        iconTileClass: 'bg-[#f3e8ff] text-[#9333ea]',
    },
    centro_diagnostico: {
        icon: Microscope,
        iconTileClass: 'bg-[#ffedd5] text-[#ea580c]',
    },
};

const props = defineProps<{
    healthCenters: HealthCenterOption[];
    active_health_center_id?: number | null;
    active_ambulatory_id?: number | null;
    active_role_name?: string | null;
    can_change_role?: boolean;
    missing_doctor_facility_assignment?: boolean;
}>();

const initialCenter =
    props.healthCenters.find(
        (center) => center.id === props.active_health_center_id,
    ) ??
    props.healthCenters[0] ??
    null;

const selectedCenterId = ref<number | null>(initialCenter?.id ?? null);
const submitting = ref(false);
const errorMessage = ref<string | null>(null);

const canContinue = computed<boolean>(
    () => selectedCenterId.value !== null && !submitting.value,
);

function branchCountForCenter(center: HealthCenterOption): number {
    return center.branches_count ?? center.branches?.length ?? 0;
}

function centerVisual(centerType: string): CenterVisualMeta {
    return (
        CENTER_TYPE_META[centerType] ?? {
            icon: Hospital,
            iconTileClass: 'bg-[#e6f7f5] text-[#14b8a6]',
        }
    );
}

function selectCenter(center: HealthCenterOption): void {
    errorMessage.value = null;
    selectedCenterId.value = center.id;
}

function submitSelection(): void {
    if (!canContinue.value || selectedCenterId.value === null) {
        return;
    }

    errorMessage.value = null;

    router.post(
        '/facility-selection',
        {
            health_center_id: selectedCenterId.value,
        },
        {
            preserveScroll: true,
            preserveState: false,
            onStart: () => {
                submitting.value = true;
            },
            onError: (errors) => {
                errorMessage.value =
                    errors.health_center_id ??
                    errors.ambulatory_id ??
                    'Verifica el centro de salud seleccionado para continuar.';
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

function handleCenterDoubleClick(center: HealthCenterOption): void {
    selectCenter(center);
    submitSelection();
}

function handleBack(): void {
    if (props.can_change_role) {
        router.visit('/role-selection');

        return;
    }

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
        <Head title="Selecciona tu centro de salud" />

        <!-- Decorative botanical accents matching RoleSelect -->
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
            <div class="mb-6 flex items-center gap-2.5">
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

            <!-- Title & Subtitle -->
            <div class="mb-7 text-center">
                <h1
                    class="text-3xl font-extrabold tracking-tight text-[#1e293b] sm:text-[34px]"
                >
                    Selecciona tu
                    <span class="text-[#14b8a6]">centro de salud</span>
                </h1>
                <p class="mt-2 text-sm text-[#64748b]">
                    Elige la institución
                    <template v-if="active_role_name">
                        para operar como
                        <strong class="font-semibold text-[#1e293b]">
                            {{ active_role_name }}
                        </strong>
                    </template>
                    para continuar al siguiente paso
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
                        class="flex size-7 items-center justify-center rounded-full bg-[#14b8a6] text-xs font-semibold text-white shadow-[0_4px_12px_rgba(20,184,166,0.3)]"
                    >
                        3
                    </span>
                    <span class="text-xs font-semibold text-[#1e293b]">
                        Centro
                    </span>
                </div>

                <span class="h-[1.5px] w-6 bg-[#e2e8f0]" aria-hidden="true" />

                <div class="flex items-center gap-2">
                    <span
                        class="flex size-7 items-center justify-center rounded-full bg-[#e2e8f0] text-xs font-medium text-[#94a3b8]"
                    >
                        4
                    </span>
                    <span class="text-xs font-medium text-[#94a3b8]">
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

            <!-- Blocking notice when a Doctor account lacks assigned active center & branch -->
            <div
                v-if="
                    missing_doctor_facility_assignment ||
                    healthCenters.length === 0
                "
                role="alert"
                class="w-full max-w-xl rounded-2xl border-2 border-dashed border-amber-400 bg-amber-50/90 p-6 text-center shadow-sm"
            >
                <p class="text-base font-bold text-amber-950">
                    Sin centro de salud ni sucursal asignados
                </p>
                <p class="mt-2 text-sm leading-relaxed text-amber-900">
                    Tu perfil médico debe estar asociado al menos a un centro de
                    salud y a una sucursal activos para poder acceder a tu
                    agenda y operar en el sistema. Solicita a un administrador
                    que complete esta asignación en el módulo de Doctores.
                </p>
            </div>

            <!-- Health Center Cards Grid -->
            <div
                v-else
                role="radiogroup"
                aria-label="Centros de salud disponibles"
                class="grid w-full gap-5"
                :class="
                    healthCenters.length === 1
                        ? 'max-w-sm grid-cols-1'
                        : healthCenters.length === 2
                          ? 'max-w-2xl grid-cols-1 sm:grid-cols-2'
                          : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3'
                "
            >
                <button
                    v-for="center in healthCenters"
                    :key="center.id"
                    type="button"
                    role="radio"
                    :aria-checked="selectedCenterId === center.id"
                    class="group relative flex flex-col items-center overflow-hidden rounded-2xl border bg-white px-6 py-7 text-center transition-[border-color,box-shadow,transform] duration-200 ease-out focus-visible:ring-2 focus-visible:ring-[#14b8a6] focus-visible:outline-none active:scale-[0.99]"
                    :class="
                        selectedCenterId === center.id
                            ? 'border-[#14b8a6]/40 shadow-[0_12px_32px_rgba(20,184,166,0.14)]'
                            : 'border-[#eef2f6] shadow-[0_8px_28px_rgba(15,23,42,0.04)] hover:-translate-y-0.5 hover:border-[#cbd5e1]/80 hover:shadow-[0_12px_30px_rgba(15,23,42,0.07)]'
                    "
                    @click="selectCenter(center)"
                    @dblclick="handleCenterDoubleClick(center)"
                >
                    <!-- Top teal accent bar -->
                    <span
                        class="absolute inset-x-0 top-0 h-[3px] bg-[#14b8a6] transition-opacity duration-200"
                        :class="
                            selectedCenterId === center.id
                                ? 'opacity-100'
                                : 'opacity-0 group-hover:opacity-100'
                        "
                        aria-hidden="true"
                    />

                    <!-- Centered Pastel Icon Tile -->
                    <span
                        class="mb-4 flex size-14 items-center justify-center rounded-2xl transition-transform duration-200 group-hover:scale-105"
                        :class="centerVisual(center.center_type).iconTileClass"
                    >
                        <component
                            :is="centerVisual(center.center_type).icon"
                            class="size-6 stroke-[1.9]"
                        />
                    </span>

                    <!-- Center Title -->
                    <span
                        class="mb-1 text-[15px] leading-snug font-bold text-[#1e293b]"
                    >
                        {{ center.name }}
                    </span>

                    <!-- Center Type -->
                    <span class="mb-3 text-xs font-medium text-[#14b8a6]">
                        {{ center.center_type_label }}
                    </span>

                    <!-- Description -->
                    <span
                        v-if="center.description"
                        class="mb-4 line-clamp-2 max-w-[220px] text-xs leading-relaxed text-[#64748b]"
                    >
                        {{ center.description }}
                    </span>

                    <!-- Branch Count Pill -->
                    <span
                        class="mt-auto inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-medium whitespace-nowrap tabular-nums"
                        :class="
                            branchCountForCenter(center) > 0
                                ? 'bg-[#e6f7f5] text-[#0f766e]'
                                : 'bg-[#f1f5f9] text-[#64748b]'
                        "
                    >
                        <Building2 class="size-3" />
                        {{
                            branchCountForCenter(center) === 0
                                ? 'Sede única'
                                : branchCountForCenter(center) === 1
                                  ? '1 sucursal'
                                  : `${branchCountForCenter(center)} sucursales`
                        }}
                    </span>
                </button>
            </div>

            <p
                v-if="errorMessage"
                class="mt-4 text-center text-xs font-medium text-rose-600"
            >
                {{ errorMessage }}
            </p>

            <!-- Footer CTA & Back Action -->
            <div class="mt-9 flex flex-col items-center gap-4">
                <button
                    type="button"
                    :disabled="!canContinue"
                    class="inline-flex min-w-[210px] items-center justify-center gap-2 rounded-xl px-8 py-3 text-sm font-semibold text-white transition-[background-color,box-shadow,transform] duration-150 ease-out focus-visible:ring-2 focus-visible:ring-[#14b8a6] focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                    :class="
                        !canContinue
                            ? 'cursor-not-allowed bg-[#8ad3cc]'
                            : 'cursor-pointer bg-[#14b8a6] shadow-[0_8px_20px_rgba(20,184,166,0.28)] hover:bg-[#0d9488]'
                    "
                    @click="submitSelection"
                >
                    <Spinner v-if="submitting" class="size-4" />
                    <span>Continuar</span>
                    <ArrowRight v-if="!submitting" class="size-4" />
                </button>

                <button
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-medium text-[#64748b] transition-colors hover:text-[#1e293b] focus-visible:underline focus-visible:outline-none"
                    @click="handleBack"
                >
                    <ArrowLeft class="size-3.5" />
                    <span>
                        {{
                            can_change_role
                                ? 'Cambiar de rol'
                                : 'Volver al inicio de sesión'
                        }}
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>
