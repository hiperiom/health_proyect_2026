<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    ArrowRight,
    Check,
    Crosshair,
    Crown,
    FileText,
    Settings,
    User,
} from '@lucide/vue';
import type { Component } from 'vue';
import { ref } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { useAppName } from '@/composables/useAppName';
import { logout } from '@/routes';
import { store as roleSelectionStore } from '@/routes/role/selection';

const { appName } = useAppName();

defineOptions({
    layout: {
        title: 'Selecciona tu rol',
        description:
            'Elige cómo accederás al sistema para personalizar tu experiencia',
    },
});

type Role = {
    id: number;
    name: string;
    slug: string;
    color_class: string | null;
    text_class: string | null;
    icon_svg: string | null;
};

type RoleMeta = {
    title: string;
    description: string;
    icon: Component;
    iconTileClass: string;
};

const ROLE_META: Record<string, RoleMeta> = {
    paciente: {
        title: 'Paciente',
        description:
            'Accede a tu historial médico, agenda citas y consulta resultados de exámenes',
        icon: User,
        iconTileClass: 'bg-[#e6f7f5] text-[#14b8a6]',
    },
    doctor: {
        title: 'Doctor',
        description:
            'Gestiona pacientes, consulta historiales clínicos y prescribe tratamientos',
        icon: Activity,
        iconTileClass: 'bg-[#e8f4fd] text-[#0284c7]',
    },
    enfermeria: {
        title: 'Personal de Enfermería',
        description:
            'Registra signos vitales, administra medicamentos y documenta cuidados',
        icon: Crosshair,
        iconTileClass: 'bg-[#fce7ef] text-[#e11d48]',
    },
    asistencial: {
        title: 'Personal Asistencial',
        description:
            'Coordina servicios, gestiona admisiones y apoya la logística hospitalaria',
        icon: FileText,
        iconTileClass: 'bg-[#f3e8ff] text-[#9333ea]',
    },
    administrador: {
        title: 'Administrador',
        description:
            'Configura el sistema, gestiona usuarios y supervisa la operación general',
        icon: Settings,
        iconTileClass: 'bg-[#ffedd5] text-[#ea580c]',
    },
    superusuario: {
        title: 'Superusuario',
        description:
            'Control total del sistema, gestión de roles, permisos y configuración avanzada',
        icon: Crown,
        iconTileClass: 'bg-[#fef3c7] text-[#d97706]',
    },
};

const props = defineProps<{
    roles: Role[];
    active_role_id?: number | null;
}>();

const initialRole =
    props.roles.find((role) => role.id === props.active_role_id) ??
    props.roles[0] ??
    null;

const selectedRoleId = ref<number | null>(initialRole?.id ?? null);
const submitting = ref(false);

function roleMeta(role: Role): RoleMeta {
    return (
        ROLE_META[role.slug] ?? {
            title: role.name,
            description: `Accede al sistema con el perfil de ${role.name}`,
            icon: User,
            iconTileClass: 'bg-[#e6f7f5] text-[#14b8a6]',
        }
    );
}

function selectRole(roleId: number): void {
    selectedRoleId.value = roleId;
}

function submitSelection(): void {
    if (selectedRoleId.value === null || submitting.value) {
        return;
    }

    router.post(
        roleSelectionStore().url,
        { role_id: selectedRoleId.value },
        {
            preserveScroll: true,
            preserveState: false,
            onStart: () => {
                submitting.value = true;
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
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
    <Head title="Selecciona tu rol" />

    <div
        class="relative flex min-h-svh w-full flex-col items-center justify-center overflow-hidden bg-[#f6fbfb] px-4 py-12 text-[#1e293b]"
    >
        <!-- Decorative botanical accents matching reference design -->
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
                class="absolute right-0 top-48 h-28 w-28 text-[#f5ece2]/70"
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
            class="relative z-10 flex w-full max-w-[820px] flex-col items-center"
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
                    Selecciona tu <span class="text-[#14b8a6]">rol</span>
                </h1>
                <p class="mt-2 text-sm text-[#64748b]">
                    Elige cómo accederás al sistema para personalizar tu
                    experiencia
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
                        class="flex size-7 items-center justify-center rounded-full bg-[#14b8a6] text-xs font-semibold text-white shadow-[0_4px_12px_rgba(20,184,166,0.3)]"
                    >
                        2
                    </span>
                    <span class="text-xs font-semibold text-[#1e293b]">
                        Rol
                    </span>
                </div>

                <span class="h-[1.5px] w-6 bg-[#e2e8f0]" aria-hidden="true" />

                <div class="flex items-center gap-2">
                    <span
                        class="flex size-7 items-center justify-center rounded-full bg-[#e2e8f0] text-xs font-medium text-[#94a3b8]"
                    >
                        3
                    </span>
                    <span class="text-xs font-medium text-[#94a3b8]">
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

            <!-- Role Cards Grid -->
            <div
                role="radiogroup"
                aria-label="Roles disponibles"
                class="grid w-full grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3"
            >
                <button
                    v-for="role in roles"
                    :key="role.id"
                    type="button"
                    role="radio"
                    :aria-checked="selectedRoleId === role.id"
                    class="group relative flex flex-col items-center overflow-hidden rounded-2xl border bg-white px-6 py-8 text-center transition-[border-color,box-shadow,transform] duration-200 ease-out focus-visible:ring-2 focus-visible:ring-[#14b8a6] focus-visible:outline-none active:scale-[0.99]"
                    :class="
                        selectedRoleId === role.id
                            ? 'border-[#14b8a6]/35 shadow-[0_12px_32px_rgba(20,184,166,0.12)]'
                            : 'border-[#eef2f6] shadow-[0_8px_28px_rgba(15,23,42,0.04)] hover:-translate-y-0.5 hover:border-[#cbd5e1]/80 hover:shadow-[0_12px_30px_rgba(15,23,42,0.07)]'
                    "
                    @click="selectRole(role.id)"
                    @dblclick="
                        selectRole(role.id);
                        submitSelection();
                    "
                >
                    <!-- Top teal accent line shown on hover and when selected -->
                    <span
                        class="absolute inset-x-0 top-0 h-[3px] bg-[#14b8a6] transition-opacity duration-200"
                        :class="
                            selectedRoleId === role.id
                                ? 'opacity-100'
                                : 'opacity-0 group-hover:opacity-100'
                        "
                        aria-hidden="true"
                    />

                    <!-- Centered Pastel Icon Tile -->
                    <span
                        class="mb-5 flex size-14 items-center justify-center rounded-2xl transition-transform duration-200 group-hover:scale-105"
                        :class="roleMeta(role).iconTileClass"
                    >
                        <component
                            :is="roleMeta(role).icon"
                            class="size-6 stroke-[1.9]"
                        />
                    </span>

                    <!-- Role Title -->
                    <span class="mb-2 text-[15px] font-bold text-[#1e293b]">
                        {{ roleMeta(role).title }}
                    </span>

                    <!-- Role Description -->
                    <span
                        class="max-w-[210px] text-xs leading-relaxed text-[#64748b]"
                    >
                        {{ roleMeta(role).description }}
                    </span>
                </button>
            </div>

            <!-- Footer CTA & Back to Login -->
            <div class="mt-9 flex flex-col items-center gap-4">
                <button
                    type="button"
                    :disabled="selectedRoleId === null || submitting"
                    class="inline-flex min-w-[200px] items-center justify-center gap-2 rounded-xl px-8 py-3 text-sm font-semibold text-white transition-[background-color,box-shadow,transform] duration-150 ease-out focus-visible:ring-2 focus-visible:ring-[#14b8a6] focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                    :class="
                        selectedRoleId === null || submitting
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
                    @click="handleBackToLogin"
                >
                    <ArrowLeft class="size-3.5" />
                    <span>Volver al inicio de sesión</span>
                </button>
            </div>
        </div>
    </div>
</template>
